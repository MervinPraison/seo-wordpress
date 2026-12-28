<?php
/**
 * AISEO Helper Functions
 *
 * Utility functions used across the plugin
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Helpers {
    
    /** Require a public address even when older WordPress versions accept the host. */
    public static function is_public_http_url($url) {
        if (!is_string($url) || !in_array(strtolower((string) wp_parse_url($url, PHP_URL_SCHEME)), array('http', 'https'), true)
            || !wp_http_validate_url($url)) {
            return false;
        }
        $host = trim((string) wp_parse_url($url, PHP_URL_HOST), '.');
        if ($host === '') {
            return false;
        }
        $unbracketed = trim($host, '[]');
        if (filter_var($unbracketed, FILTER_VALIDATE_IP, FILTER_FLAG_IPV6)) {
            return (bool) filter_var(
                $unbracketed,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }
        if (filter_var($host, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4)) {
            return (bool) filter_var(
                $host,
                FILTER_VALIDATE_IP,
                FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE
            );
        }
        $has_public_ip = false;
        $ipv4_records = gethostbynamel($host);
        if (is_array($ipv4_records)) {
            foreach ($ipv4_records as $ipv4) {
                if (!filter_var($ipv4, FILTER_VALIDATE_IP, FILTER_FLAG_IPV4 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                    return false;
                }
                $has_public_ip = true;
            }
        }
        if (function_exists('dns_get_record')) {
            $ipv6_records = dns_get_record($host, DNS_AAAA);
            if (is_array($ipv6_records)) {
                foreach ($ipv6_records as $record) {
                    if (!isset($record['ipv6']) || !is_string($record['ipv6'])) {
                        continue;
                    }
                    if (!filter_var($record['ipv6'], FILTER_VALIDATE_IP, FILTER_FLAG_IPV6 | FILTER_FLAG_NO_PRIV_RANGE | FILTER_FLAG_NO_RES_RANGE)) {
                        return false;
                    }
                    $has_public_ip = true;
                }
            }
        }
        return $has_public_ip;
    }

    /**
     * Safely decode JSON or legacy PHP-serialized values without instantiating objects.
     *
     * @param mixed $value Stored option or column value.
     * @return mixed
     */
    public static function safe_unserialize($value) {
        if (!is_string($value) || $value === '') {
            return $value;
        }
        $trimmed = trim($value);
        if ($trimmed !== '' && ($trimmed[0] === '[' || $trimmed[0] === '{')) {
            $decoded = json_decode($trimmed, true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $decoded;
            }
        }
        if (is_serialized($value)) {
            // phpcs:ignore WordPress.PHP.DiscouragedPHPFunctions.serialize_unserialize -- Legacy serialized data decoded with allowed_classes disabled to prevent PHP Object Injection.
            return unserialize($trimmed, array('allowed_classes' => false));
        }
        return $value;
    }

    /** Fetch a public page and apply the same URL check to each redirect. */
    public static function get_public_http_page($url, $args) {
        $args['redirection'] = 0;
        $args['timeout'] = min(15, max(1, (int) ($args['timeout'] ?? 10)));
        $max_bytes = min(2097152, max(1, (int) ($args['limit_response_size'] ?? 2097152)));
        $args['limit_response_size'] = $max_bytes + 1;
        for ($remaining = 3; $remaining >= 0; --$remaining) {
            if (!self::is_public_http_url($url)) {
                return new WP_Error('invalid_url', __('The destination URL is invalid or unsafe.', 'seo-wordpress'));
            }
            $response = wp_safe_remote_get($url, $args);
            if (is_wp_error($response)) {
                return $response;
            }
            if (strlen(wp_remote_retrieve_body($response)) > $max_bytes) {
                return new WP_Error('response_too_large', __('The page exceeds the analysis size limit.', 'seo-wordpress'));
            }
            $location = wp_remote_retrieve_header($response, 'location');
            if (!is_string($location) || $location === ''
                || !in_array(wp_remote_retrieve_response_code($response), array(301, 302, 303, 307, 308), true)) {
                return $response;
            }
            $url = WP_Http::make_absolute_url($location, $url);
        }
        return new WP_Error('too_many_redirects', __('The destination returned too many redirects.', 'seo-wordpress'));
    }

    /**
     * Generate encryption keys in options. Never write wp-config.php.
     */
    public static function generate_encryption_keys() {
        if (self::encryption_key() !== '') {
            return true;
        }
        try {
            add_option('aiseo_encryption_key', bin2hex(random_bytes(32)), '', 'no');
        } catch (Throwable $error) {
            return false;
        }
        // Read the winning key back in case two requests initialized it at once.
        return self::encryption_key() !== '';
    }

    /**
     * @return string
     */
    private static function encryption_key() {
        if (defined('AISEO_ENCRYPTION_KEY') && is_string(AISEO_ENCRYPTION_KEY) && AISEO_ENCRYPTION_KEY !== '') {
            return AISEO_ENCRYPTION_KEY;
        }
        $key = get_option('aiseo_encryption_key', '');
        return is_string($key) ? $key : '';
    }
    
    private const CREDENTIAL_PREFIX = 'aiseo:v2:';

    /** Derive a full-length key or fail closed on restricted PHP hosts. */
    private static function credential_key($secret) {
        if ($secret === '' || !function_exists('hash_hkdf')) {
            return '';
        }
        $key = hash_hkdf('sha256', $secret, 32, self::CREDENTIAL_PREFIX);
        return is_string($key) && strlen($key) === 32 ? $key : '';
    }

    /** Never fall back to saving a plaintext credential. */
    public static function encrypt_api_key($key) {
        if (!is_string($key) || $key === '' || !function_exists('openssl_encrypt')
            || !function_exists('openssl_decrypt') || !function_exists('openssl_get_cipher_methods')
            || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)
            || !self::generate_encryption_keys()) {
            return '';
        }
        try {
            $nonce = random_bytes(12);
            $secret = self::credential_key(self::encryption_key());
            if ($secret === '') {
                return '';
            }
            $ciphertext = openssl_encrypt($key, 'aes-256-gcm', $secret, OPENSSL_RAW_DATA, $nonce, $tag, self::CREDENTIAL_PREFIX, 16);
            if ($ciphertext === false || strlen($tag) !== 16) {
                return '';
            }
            $stored = self::CREDENTIAL_PREFIX . base64_encode($nonce . $tag . $ciphertext);
            return self::decrypt_api_key($stored) === $key ? $stored : '';
        } catch (Throwable $error) {
            return '';
        }
    }

    /** Read old credentials in place. Only an explicit save upgrades the format. */
    public static function decrypt_api_key($encrypted_key, $allow_legacy = true) {
        if (!is_string($encrypted_key) || $encrypted_key === '') {
            return '';
        }
        $secret = self::encryption_key();
        if (strpos($encrypted_key, 'aiseo:') === 0) {
            if (strpos($encrypted_key, self::CREDENTIAL_PREFIX) !== 0 || $secret === ''
                || !function_exists('openssl_decrypt') || !function_exists('openssl_get_cipher_methods')
                || !in_array('aes-256-gcm', openssl_get_cipher_methods(), true)) {
                return '';
            }
            $encoded = substr($encrypted_key, strlen(self::CREDENTIAL_PREFIX));
            $payload = base64_decode($encoded, true);
            if ($payload === false || strlen($payload) <= 28 || base64_encode($payload) !== $encoded) {
                return '';
            }
            $key = self::credential_key($secret);
            if ($key === '') {
                return '';
            }
            return (string) openssl_decrypt(substr($payload, 28), 'aes-256-gcm', $key, OPENSSL_RAW_DATA,
                substr($payload, 0, 12), substr($payload, 12, 16), self::CREDENTIAL_PREFIX);
        }

        if (!$allow_legacy) {
            return '';
        }
        // Legacy AES-CBC used a fixed 16-byte IV and a binary separator.
        $decoded = base64_decode($encrypted_key, true);
        $separator = $decoded === false ? 0 : strlen($decoded) - 18;
        if ($separator < 16 || $separator % 16 !== 0 || substr($decoded, $separator, 2) !== '::') {
            return $encrypted_key;
        }
        if ($secret === '' || !function_exists('openssl_decrypt')) {
            return '';
        }
        return (string) openssl_decrypt(substr($decoded, 0, $separator), 'aes-256-cbc', $secret, OPENSSL_RAW_DATA, substr($decoded, -16));
    }

    /**
     * Sanitize API key
     *
     * @param string $key API key
     * @return string Sanitized key
     */
    public static function sanitize_api_key($key) {
        return sanitize_text_field(trim($key));
    }
    
    /**
     * Calculate reading time
     *
     * @param string $content Post content
     * @return int Reading time in minutes
     */
    public static function calculate_reading_time($content) {
        $word_count = self::count_words($content);
        $reading_time = ceil($word_count / 200); // Average reading speed: 200 words/minute
        
        return max(1, $reading_time);
    }
    
    /**
     * Truncate text smartly
     *
     * @param string $text Text to truncate
     * @param int $length Maximum length
     * @param string $suffix Suffix to add
     * @return string Truncated text
     */
    public static function truncate_text($text, $length = 160, $suffix = '...') {
        $text = wp_strip_all_tags($text);
        
        $length = max(0, (int) $length);
        if (mb_strlen($text, 'UTF-8') <= $length) {
            return $text;
        }
        $budget = $length - mb_strlen($suffix, 'UTF-8');
        if ($budget < 1) {
            return mb_substr($text, 0, $length, 'UTF-8');
        }
        $truncated = mb_substr($text, 0, $budget, 'UTF-8');

        // Try to break at word boundary
        $last_space = strrpos($truncated, ' ');
        if ($last_space !== false) {
            $truncated = substr($truncated, 0, $last_space);
        }
        
        return $truncated . $suffix;
    }

    /** Normalize visible text without rendering blocks, shortcodes or embeds. */
    public static function html_to_plain_text($html) {
        $html = (string) $html;
        $attributes = '(?:[^"\'<>]++|"[^"]*"|\'[^\']*\')*';
        $html = preg_replace('~<(script|style|noscript|svg)\b' . $attributes . '>.*?</\1\s*>~is', ' ', $html) ?? $html;
        $html = preg_replace(
            '~</?(?:address|article|aside|blockquote|br|caption|dd|div|dl|dt|figcaption|figure|footer|h[1-6]|header|hr|li|main|nav|ol|p|pre|section|table|tbody|td|tfoot|th|thead|tr|ul)(?=[\s/>])' . $attributes . '>~i',
            ' ',
            $html
        ) ?? $html;
        $text = html_entity_decode(wp_strip_all_tags($html), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        // Keep literal angle brackets through callers that strip tags again before output.
        $text = strtr($text, array('<' => '&lt;', '>' => '&gt;'));
        return trim(preg_replace('/[\p{Z}\s]+/u', ' ', $text) ?? $text);
    }

    /** Count Unicode words for schema and estimated reading time. */
    public static function count_words($content) {
        $text = html_entity_decode(self::strip_shortcodes_and_tags($content), ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return (int) preg_match_all("/[\p{L}\p{N}][\p{L}\p{M}\p{N}]*(?:['\x{2019}-][\p{L}\p{N}][\p{L}\p{M}\p{N}]*)*/u", $text);
    }
    
    /**
     * Strip shortcodes and tags from content
     *
     * @param string $content Content to clean
     * @return string Cleaned content
     */
    public static function strip_shortcodes_and_tags($content) {
        $content = strip_shortcodes($content);

        // WordPress only recognises active shortcodes. Remove abandoned builder
        // tags too, keeping their readable contents and ordinary text like [SEO].
        if (strpos($content, '[') !== false) {
            preg_match_all('~\[/([a-zA-Z][\w-]*)\]~', $content, $closed);
            $pairs = array_fill_keys($closed[1], true);
            $content = preg_replace_callback(
                '~\[(/?)([a-zA-Z][\w-]*)(\s+[^\[\]]*|/?)\]~',
                static function ($match) use ($pairs) {
                    $name = $match[2];
                    if (isset($pairs[$name]) || strpos($match[3], '=') !== false
                        || substr(rtrim($match[3]), -1) === '/' || strpos($name, '_') !== false) {
                        return ' ';
                    }
                    return $match[0];
                },
                $content
            );
        }

        // Standalone video embed URLs are media, so leave them out of the content summary.
        $video = 'https?://(?:(?:www\.|m\.)?youtube(?:-nocookie)?\.com/(?:watch\?|embed/|shorts/)|youtu\.be/|(?:www\.|player\.)?vimeo\.com/(?:video/)?[0-9])[^\s<>"\']+';
        $content = preg_replace('~^[ \t]*' . $video . '[ \t]*\r?$|<p(?:\s[^>]*)?>\s*' . $video . '\s*</p>~mi', ' ', $content) ?? $content;
        return self::html_to_plain_text($content);
    }
    
    /**
     * Get focus keyword for a post
     *
     * @param int $post_id Post ID
     * @return string Focus keyword
     */
    public static function get_focus_keyword($post_id) {
        return get_post_meta($post_id, '_aiseo_focus_keyword', true);
    }

    /**
     * Extra focus keywords, Rank Math-style. Maximum four besides the primary.
     *
     * @param int $post_id Post ID.
     * @return string[]
     */
    public static function get_additional_keywords($post_id) {
        return self::parse_additional_keywords(get_post_meta($post_id, '_aiseo_additional_keywords', true), self::get_focus_keyword($post_id));
    }

    /**
     * @param mixed  $raw     Stored or posted value.
     * @param string $primary Primary keyword to exclude.
     * @return string[]
     */
    public static function parse_additional_keywords($raw, $primary = '') {
        if (is_array($raw)) {
            $parts = $raw;
        } else {
            $parts = preg_split('/[\n,]+/', is_string($raw) ? $raw : '');
        }
        $primary = strtolower(trim((string) $primary));
        $keywords = array();
        foreach ($parts as $part) {
            $part = sanitize_text_field($part);
            $part = trim($part);
            if ($part === '') {
                continue;
            }
            $key = strtolower($part);
            if ($primary !== '' && $key === $primary) {
                continue;
            }
            if (!isset($keywords[$key])) {
                $keywords[$key] = $part;
            }
            if (count($keywords) >= 4) {
                break;
            }
        }
        return array_values($keywords);
    }
    
    /**
     * Calculate Flesch-Kincaid readability score
     *
     * @param string $content Content to analyze
     * @return float Readability score
     */
    public static function calculate_flesch_kincaid($content) {
        $content = self::strip_shortcodes_and_tags($content);
        
        // Count sentences
        $sentences = preg_split('/[.!?]+/', $content, -1, PREG_SPLIT_NO_EMPTY);
        $sentence_count = count($sentences);
        
        if ($sentence_count === 0) {
            return 0;
        }
        
        // Count words
        $words = str_word_count($content);
        
        if ($words === 0) {
            return 0;
        }
        
        // Count syllables
        $syllables = self::count_syllables_in_text($content);
        
        // Flesch Reading Ease formula
        // 206.835 - 1.015 * (words/sentences) - 84.6 * (syllables/words)
        $score = 206.835 - 1.015 * ($words / $sentence_count) - 84.6 * ($syllables / $words);
        
        return max(0, min(100, $score));
    }
    
    /**
     * Count syllables in text
     *
     * @param string $text Text to analyze
     * @return int Syllable count
     */
    public static function count_syllables_in_text($text) {
        $words = str_word_count($text, 1);
        $syllables = 0;
        
        foreach ($words as $word) {
            $syllables += self::count_syllables($word);
        }
        
        return $syllables;
    }
    
    /**
     * Count syllables in a word
     *
     * @param string $word Word to analyze
     * @return int Syllable count
     */
    public static function count_syllables($word) {
        $word = strtolower($word);
        $word = preg_replace('/[^a-z]/', '', $word);
        
        if (strlen($word) <= 3) {
            return 1;
        }
        
        // Remove silent 'e' at the end
        $word = preg_replace('/e$/', '', $word);
        
        // Count vowel groups
        $vowels = array('a', 'e', 'i', 'o', 'u', 'y');
        $syllables = 0;
        $previous_was_vowel = false;
        
        for ($i = 0; $i < strlen($word); $i++) {
            $is_vowel = in_array($word[$i], $vowels);
            
            if ($is_vowel && !$previous_was_vowel) {
                $syllables++;
            }
            
            $previous_was_vowel = $is_vowel;
        }
        
        return max(1, $syllables);
    }
    
    /**
     * Log message to PHP error log when debugging is enabled.
     *
     * @param string   $level    Log level (DEBUG, INFO, WARNING, ERROR, CRITICAL).
     * @param string   $category Category (api_request, cache, security, performance).
     * @param string   $message  Log message.
     * @param array    $context  Additional context data.
     * @param int|null $user_id  User ID.
     * @param int|null $post_id  Post ID.
     */
    public static function log($level, $category, $message, $context = array(), $user_id = null, $post_id = null) {
        $level = strtoupper((string) $level);
        $is_aiseo_debug = defined('AISEO_DEBUG') && AISEO_DEBUG;
        $is_wp_debug_log = defined('WP_DEBUG_LOG') && WP_DEBUG_LOG;

        // Check if debug mode is enabled for DEBUG level
        if ($level === 'DEBUG' && !$is_aiseo_debug) {
            return;
        }

        if (!$is_wp_debug_log && !$is_aiseo_debug) {
            return;
        }

        if (!is_array($context)) {
            $context = array();
        }
        if ($user_id !== null) {
            $context['user_id'] = absint($user_id);
        }
        if ($post_id !== null) {
            $context['post_id'] = absint($post_id);
        }

        $entry = sprintf('[AISEO %s] %s: %s', $level, (string) $category, (string) $message);
        if (!empty($context)) {
            $encoded = wp_json_encode($context);
            if (is_string($encoded) && $encoded !== '') {
                $entry .= ' ' . $encoded;
            }
        }

        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Opt-in debug logging when WP_DEBUG_LOG or AISEO_DEBUG is enabled.
        error_log($entry);
    }

    /**
     * Escape a value for safe CSV export, neutralizing spreadsheet formula injection.
     *
     * @param mixed $value Raw cell value.
     * @return string Quoted and escaped CSV cell.
     */
    public static function escape_csv_cell($value) {
        $value = (string) $value;
        if (preg_match('/^[\t\r ]*[=+\-@]/', $value)) {
            $value = "'" . $value;
        }
        return '"' . str_replace('"', '""', $value) . '"';
    }
    
    /**
     * Generate unique trace ID
     *
     * @return string Trace ID
     */
    public static function generate_trace_id() {
        return sprintf(
            '%04x%04x-%04x-%04x-%04x-%04x%04x%04x',
            wp_rand(0, 0xffff),
            wp_rand(0, 0xffff),
            wp_rand(0, 0xffff),
            wp_rand(0, 0x0fff) | 0x4000,
            wp_rand(0, 0x3fff) | 0x8000,
            wp_rand(0, 0xffff),
            wp_rand(0, 0xffff),
            wp_rand(0, 0xffff)
        );
    }
    
    /**
     * Check whether any AI backend is configured (WordPress 7.0+ Connectors or OpenAI API key).
     *
     * @return bool
     */
    public static function is_ai_ready() {
        if (function_exists('wp_supports_ai') && !wp_supports_ai()) {
            return false;
        }
        return (class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready()) || !empty(self::get_api_key());
    }

    /**
     * Get API key from options or environment
     *
     * @return string API key
     */
    public static function get_api_key() {
        // First check environment variable
        if (defined('OPENAI_API_KEY')) {
            return OPENAI_API_KEY;
        }
        
        // Then check .env file
        $env_key = getenv('OPENAI_API_KEY');
        if ($env_key) {
            return $env_key;
        }
        
        // Finally check database
        $encrypted_key = get_option('aiseo_openai_api_key');
        if ($encrypted_key) {
            return self::decrypt_api_key($encrypted_key);
        }
        
        return '';
    }
    
    /**
     * Save API key to database (encrypted)
     *
     * @param string $key API key
     * @return bool Success
     */
    public static function save_api_key($key) {
        if (!is_string($key)) {
            return false;
        }
        $key = self::sanitize_api_key($key);
        
        if (empty($key)) {
            return delete_option('aiseo_openai_api_key');
        }
        
        $encrypted = self::encrypt_api_key($key);
        return $encrypted !== '' && update_option('aiseo_openai_api_key', $encrypted, false);
    }
    
    /**
     * Get content hash for caching
     *
     * @param string $content Content to hash
     * @param string $keyword Focus keyword
     * @return string MD5 hash
     */
    public static function get_content_hash($content, $keyword = '') {
        $content = substr($content, 0, 1000); // First 1000 chars
        return md5($content . $keyword . get_option('aiseo_version'));
    }
    /** Format the price using the store's tax display settings. */
    public static function displayed_price($product, $price = null) {
        if (!is_object($product) || !method_exists($product, 'get_price')) {
            return '';
        }
        if ($price === null) {
            $price = $product->get_price();
        }
        if ($price === '' || $price === null) {
            return '';
        }
        if (function_exists('wc_get_price_to_display')) {
            $price = wc_get_price_to_display($product, array(
                'qty' => 1,
                'price' => $price,
            ));
        }
        if ($price === '' || $price === null) {
            return '';
        }
        if (function_exists('wc_format_decimal') && function_exists('wc_get_price_decimals')) {
            return wc_format_decimal($price, wc_get_price_decimals());
        }
        return (string) $price;
    }
}

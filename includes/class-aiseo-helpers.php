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

    /**
     * Plain text already built during this request, keyed by post ID and content length.
     *
     * @var array<string, string>
     */
    private static $plain_text_cache = array();

    /**
     * Builder text already walked during this request.
     *
     * @var array<int, string>
     */
    private static $builder_text_cache = array();

    /**
     * First builder image already found during this request.
     *
     * @var array<int, string>
     */
    private static $builder_image_cache = array();
    
    /**
     * Generate encryption keys in options. Never write wp-config.php.
     */
    public static function generate_encryption_keys() {
        if (self::encryption_key() !== '') {
            return true;
        }
        add_option('aiseo_encryption_key', bin2hex(random_bytes(32)), '', 'no');
        add_option('aiseo_encryption_salt', bin2hex(random_bytes(32)), '', 'no');
        return true;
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
    
    /**
     * Encrypt API key
     *
     * @param string $key API key to encrypt
     * @return string Encrypted key
     */
    public static function encrypt_api_key($key) {
        if (empty($key)) {
            return '';
        }
        
        $secret = self::encryption_key();
        if ($secret === '') {
            return $key; // Return unencrypted if no key available
        }
        
        $cipher = 'AES-256-CBC';
        $iv_length = openssl_cipher_iv_length($cipher);
        $iv = openssl_random_pseudo_bytes($iv_length);
        
        $encrypted = openssl_encrypt(
            $key,
            $cipher,
            $secret,
            OPENSSL_RAW_DATA,
            $iv
        );
        
        return base64_encode($encrypted . '::' . $iv);
    }
    
    /**
     * Decrypt API key
     *
     * @param string $encrypted_key Encrypted API key
     * @return string Decrypted key
     */
    public static function decrypt_api_key($encrypted_key) {
        if (empty($encrypted_key)) {
            return '';
        }
        
        $secret = self::encryption_key();
        if ($secret === '') {
            return $encrypted_key; // Return as-is if no key available
        }
        
        $cipher = 'AES-256-CBC';
        $decoded = base64_decode($encrypted_key);
        
        if (strpos($decoded, '::') === false) {
            return $encrypted_key; // Not encrypted, return as-is
        }
        
        list($encrypted_data, $iv) = explode('::', $decoded, 2);
        
        return openssl_decrypt(
            $encrypted_data,
            $cipher,
            $secret,
            OPENSSL_RAW_DATA,
            $iv
        );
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
        $word_count = str_word_count(wp_strip_all_tags($content));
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
        $multibyte = function_exists('mb_strlen') && function_exists('mb_substr');
        $text_length = $multibyte ? mb_strlen($text) : strlen($text);

        if ($text_length <= $length) {
            return $text;
        }

        $truncated = $multibyte ? mb_substr($text, 0, $length) : substr($text, 0, $length);

        // Try to break at word boundary
        $last_space = strrpos($truncated, ' ');
        if ($last_space !== false) {
            $truncated = substr($truncated, 0, $last_space);
        }

        return $truncated . $suffix;
    }
    
    /**
     * Strip shortcodes and tags from content
     *
     * @param string $content Content to clean
     * @return string Cleaned content
     */
    public static function strip_shortcodes_and_tags($content) {
        $content = (string) $content;
        $alts = array();
        if (preg_match_all('/<img\b[^>]*\balt\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                $value = self::visible_attribute_text(isset($match[1]) && $match[1] !== '' ? $match[1] : (isset($match[2]) ? $match[2] : ''));
                if ($value !== '') {
                    $alts[] = $value;
                }
            }
        }
        $content = preg_replace_callback('/\[\/?[^\]]*\]/', function ($match) {
            $label = self::visible_attribute_text_from_tag($match[0]);
            return $label === '' ? ' ' : ' ' . $label . ' ';
        }, $content);
        $content = wp_strip_all_tags(is_string($content) ? $content : '');
        if ($alts) {
            $content .= ' ' . implode(' ', $alts);
        }
        $content = preg_replace('/\s+/', ' ', (string) $content);
        return trim(is_string($content) ? $content : '');
    }

    /**
     * Title, alt, or button text stored on a shortcode.
     *
     * @param string $tag Shortcode tag.
     * @return string
     */
    private static function visible_attribute_text_from_tag($tag) {
        if (!preg_match('/\b(?:title|alt|button_text)\s*=\s*(?:"([^"]*)"|\'([^\']*)\')/i', (string) $tag, $match)) {
            return '';
        }
        return self::visible_attribute_text(isset($match[1]) && $match[1] !== '' ? $match[1] : (isset($match[2]) ? $match[2] : ''));
    }

    /**
     * @param string $value Attribute value.
     * @return string
     */
    private static function visible_attribute_text($value) {
        $value = trim(html_entity_decode((string) $value));
        if ($value === '' || preg_match('#^(https?:)?//|^\#|^[0-9]+$#', $value)) {
            return '';
        }
        return $value;
    }

    /**
     * Plain text of a post, including Elementor, Divi, and Bricks body text.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    public static function post_plain_text($post) {
        if (!$post instanceof WP_Post) {
            return '';
        }
        $content = (string) $post->post_content;
        $cache_key = (int) $post->ID . ':' . strlen($content);
        if (isset(self::$plain_text_cache[$cache_key])) {
            return self::$plain_text_cache[$cache_key];
        }
        $text = self::merge_plain_text(self::strip_shortcodes_and_tags($content), self::builder_plain_text((int) $post->ID));
        if (function_exists('mb_strlen') && function_exists('mb_substr')) {
            if (mb_strlen($text) > 20000) {
                $text = mb_substr($text, 0, 20000);
            }
        } elseif (strlen($text) > 20000) {
            $text = substr($text, 0, 20000);
        }
        self::$plain_text_cache[$cache_key] = $text;
        return $text;
    }

    /**
     * One copy of the body. Builder text that is already in the post is not added again.
     *
     * @param string $text    Plain text from the post body.
     * @param string $builder Plain text from Elementor or Bricks.
     * @return string
     */
    private static function merge_plain_text($text, $builder) {
        $text = trim((string) preg_replace('/\s+/', ' ', (string) $text));
        $builder = trim((string) preg_replace('/\s+/', ' ', (string) $builder));
        if ($builder === '') {
            return $text;
        }
        if ($text === '' || strpos($builder, $text) !== false) {
            return $builder;
        }
        if (strpos($text, $builder) !== false) {
            return $text;
        }
        return trim($text . ' ' . $builder);
    }

    /**
     * Text stored outside post_content by Elementor or Bricks.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    public static function builder_plain_text($post_id) {
        $post_id = (int) $post_id;
        if (isset(self::$builder_text_cache[$post_id])) {
            return self::$builder_text_cache[$post_id];
        }
        $chunks = array();
        $elementor = get_post_meta($post_id, '_elementor_data', true);
        if (is_string($elementor) && $elementor !== '') {
            $decoded = json_decode($elementor, true);
            if (is_array($decoded)) {
                self::collect_builder_strings($decoded, $chunks);
            }
        }
        $bricks = get_post_meta($post_id, '_bricks_page_content_2', true);
        if (is_string($bricks) && $bricks !== '') {
            $decoded = json_decode($bricks, true);
            if (is_array($decoded)) {
                self::collect_builder_strings($decoded, $chunks);
            }
        } elseif (is_array($bricks)) {
            self::collect_builder_strings($bricks, $chunks);
        }
        $text = trim(preg_replace('/\s+/', ' ', implode(' ', $chunks)));
        if (!is_string($text)) {
            $text = '';
        }
        self::$builder_text_cache[$post_id] = $text;
        return $text;
    }

    /**
     * The first paragraph stored in Elementor or Bricks.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    public static function builder_first_paragraph($post_id) {
        $post_id = (int) $post_id;
        foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
            $raw = get_post_meta($post_id, $key, true);
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (!is_array($decoded)) {
                continue;
            }
            $text = self::first_html_paragraph($decoded);
            if ($text !== '') {
                return $text;
            }
        }
        return '';
    }

    /**
     * @param mixed $value HTML or builder JSON.
     * @return string
     */
    private static function first_html_paragraph($value) {
        if (is_string($value)) {
            if (stripos($value, '<p') === false || !preg_match('/<p\b[^>]*>(.*?)<\/p>/is', $value, $match)) {
                return '';
            }
            $text = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags($match[1])));
            return trim(str_replace("\xc2\xa0", ' ', $text));
        }
        if (!is_array($value)) {
            return '';
        }
        foreach ($value as $child) {
            $text = self::first_html_paragraph($child);
            if ($text !== '') {
                return $text;
            }
        }
        return '';
    }

    /**
     * First content image stored in Elementor or Bricks data.
     *
     * @param int $post_id Post ID.
     * @return string Image URL, or empty.
     */
    public static function builder_image_url($post_id) {
        $post_id = (int) $post_id;
        if (isset(self::$builder_image_cache[$post_id])) {
            return self::$builder_image_cache[$post_id];
        }
        $url = '';
        $sources = array(
            get_post_meta($post_id, '_elementor_data', true),
            get_post_meta($post_id, '_bricks_page_content_2', true),
        );
        foreach ($sources as $raw) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (!is_array($decoded)) {
                continue;
            }
            $found = self::find_builder_image($decoded);
            if ($found !== '') {
                $url = $found;
                break;
            }
        }
        self::$builder_image_cache[$post_id] = $url;
        return $url;
    }

    /**
     * Alt text for each image stored in Elementor or Bricks.
     * An empty string means that image has no stored alt.
     *
     * @param int $post_id Post ID.
     * @return array<int,string>
     */
    public static function builder_image_alts($post_id) {
        $post_id = (int) $post_id;
        $alts = array();
        $sources = array(
            get_post_meta($post_id, '_elementor_data', true),
            get_post_meta($post_id, '_bricks_page_content_2', true),
        );
        foreach ($sources as $raw) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded)) {
                self::collect_builder_images($decoded, $alts, '');
            }
        }
        return $alts;
    }

    /**
     * Alt text for each Divi image or gallery attachment that is not already listed.
     * An empty string means that image has no alt.
     *
     * @param string $content Post content.
     * @return array<int,string>
     */
    public static function divi_image_alts($content) {
        $content = (string) $content;
        $alts = array();
        $seen = array();
        if (preg_match_all('/\[et_pb_(?:fullwidth_)?image\b([^\]]*)\]/i', $content, $matches)) {
            foreach ($matches[1] as $attrs) {
                if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $attrs, $src) || $src[1] === '') {
                    continue;
                }
                if (isset($seen[$src[1]]) || preg_match('/<img\b[^>]*\bsrc=["\']' . preg_quote($src[1], '/') . '["\']/i', $content)) {
                    continue;
                }
                $seen[$src[1]] = true;
                $alt = '';
                if (preg_match('/\balt=["\']([^"\']*)["\']/i', $attrs, $alt_match)) {
                    $alt = trim(html_entity_decode($alt_match[1]));
                }
                $alts[] = $alt;
            }
        }
        if (preg_match_all('/\[et_pb_gallery\b([^\]]*)\]/i', $content, $galleries)) {
            foreach ($galleries[1] as $attrs) {
                if (!preg_match('/\bgallery_ids=["\']([0-9,\s]+)["\']/i', $attrs, $ids)) {
                    continue;
                }
                foreach (preg_split('/\s*,\s*/', $ids[1]) as $raw_id) {
                    $id = (int) $raw_id;
                    if ($id < 1 || isset($seen['id:' . $id])) {
                        continue;
                    }
                    $url = wp_get_attachment_url($id);
                    if (!is_string($url) || $url === '' || isset($seen[$url]) || preg_match('/<img\b[^>]*\bsrc=["\']' . preg_quote($url, '/') . '["\']/i', $content)) {
                        continue;
                    }
                    $seen['id:' . $id] = true;
                    $seen[$url] = true;
                    $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
                    $alts[] = is_string($stored) ? trim(wp_strip_all_tags($stored)) : '';
                }
            }
        }
        return $alts;
    }

    /**
     * Alt text for each WordPress gallery attachment that is not already listed.
     * An empty string means that image has no alt.
     *
     * @param string $content Post content.
     * @return array<int,string>
     */
    public static function gallery_image_alts($content) {
        $content = (string) $content;
        $alts = array();
        $seen = array();
        if (!preg_match_all('/\[gallery\b([^\]]*)\]/i', $content, $galleries)) {
            return $alts;
        }
        foreach ($galleries[1] as $attrs) {
            if (!preg_match('/\bids=["\']([0-9,\s]+)["\']/i', $attrs, $ids)) {
                continue;
            }
            foreach (preg_split('/\s*,\s*/', $ids[1]) as $raw_id) {
                $id = (int) $raw_id;
                if ($id < 1 || isset($seen[$id])) {
                    continue;
                }
                $url = wp_get_attachment_url($id);
                if (!is_string($url) || $url === '' || preg_match('/<img\b[^>]*\bsrc=["\']' . preg_quote($url, '/') . '["\']/i', $content)) {
                    continue;
                }
                $seen[$id] = true;
                $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
                $alts[] = is_string($stored) ? trim(wp_strip_all_tags($stored)) : '';
            }
        }
        return $alts;
    }

    /**
     * Alt text for WooCommerce gallery and variation images that are not the
     * featured image and are not already in the content. An empty string means no alt.
     *
     * @param int    $post_id Post ID.
     * @param string $content Post content.
     * @return array<int,string>
     */
    public static function product_gallery_alts($post_id, $content = '') {
        $post_id = (int) $post_id;
        if ($post_id < 1 || !function_exists('wc_get_product')) {
            return array();
        }
        $product = wc_get_product($post_id);
        if (!$product || !method_exists($product, 'get_gallery_image_ids')) {
            return array();
        }
        $content = (string) $content;
        $thumb = (int) get_post_thumbnail_id($post_id);
        $ids = $product->get_gallery_image_ids();
        if ($product->is_type('variable') && method_exists($product, 'get_children')) {
            foreach ($product->get_children() as $child_id) {
                $child = wc_get_product($child_id);
                if ($child && method_exists($child, 'get_image_id')) {
                    $ids[] = (int) $child->get_image_id();
                }
            }
        }
        $alts = array();
        $seen = array();
        foreach ($ids as $id) {
            $id = (int) $id;
            if ($id < 1 || $id === $thumb || isset($seen[$id])) {
                continue;
            }
            $seen[$id] = true;
            $url = wp_get_attachment_url($id);
            if (is_string($url) && $url !== '' && $content !== '' && strpos($content, $url) !== false) {
                continue;
            }
            $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
            $alts[] = is_string($stored) ? trim(wp_strip_all_tags($stored)) : '';
        }
        return $alts;
    }

    /**
     * @param mixed  $value      Builder JSON.
     * @param array  $alts       Alt text for each image found.
     * @param string $parent_alt Alt stored beside this value.
     */
    private static function collect_builder_images($value, &$alts, $parent_alt) {
        if (is_string($value)) {
            if (self::builder_image_file_url($value) !== '') {
                $alts[] = $parent_alt;
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        $local_alt = '';
        foreach (array('alt', 'altText', 'alt_text') as $key) {
            if (isset($value[$key]) && is_string($value[$key]) && trim(wp_strip_all_tags($value[$key])) !== '') {
                $local_alt = trim(wp_strip_all_tags($value[$key]));
                break;
            }
        }
        $url = '';
        foreach (array('url', 'full', 'src') as $key) {
            if (isset($value[$key]) && is_string($value[$key])) {
                $url = self::builder_image_file_url($value[$key]);
                if ($url !== '') {
                    break;
                }
            }
        }
        $id = (isset($value['id']) && is_numeric($value['id'])) ? (int) $value['id'] : 0;
        $is_image = $url !== '' || ($id > 0 && (isset($value['filename']) || isset($value['size']) || isset($value['source'])));
        if ($is_image) {
            $own_alt = $local_alt !== '' ? $local_alt : $parent_alt;
            if ($own_alt === '' && $id > 0) {
                $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
                if (is_string($stored)) {
                    $own_alt = trim(wp_strip_all_tags($stored));
                }
            }
            $alts[] = $own_alt;
            $skip = array('url', 'full', 'src', 'id', 'alt', 'altText', 'alt_text', 'source', 'size', 'filename', 'width', 'height', 'sizes', 'mime', 'mime_type');
            foreach ($value as $key => $child) {
                if (is_string($key) && in_array($key, $skip, true)) {
                    continue;
                }
                self::collect_builder_images($child, $alts, '');
            }
            return;
        }
        foreach ($value as $child) {
            self::collect_builder_images($child, $alts, $local_alt);
        }
    }

    /**
     * @param string $value Possible image address.
     * @return string
     */
    private static function builder_image_file_url($value) {
        if (!is_string($value)) {
            return '';
        }
        $value = trim(str_replace('\\/', '/', $value));
        if (preg_match('#^https?://#i', $value) && preg_match('#\.(jpe?g|png|gif|webp)(\?|$)#i', $value)) {
            return $value;
        }
        return '';
    }

    /**
     * HTML lists stored in Elementor or Bricks, for schema that needs ingredients or steps.
     *
     * @param int $post_id Post ID.
     * @return string
     */
    public static function builder_list_markup($post_id) {
        $post_id = (int) $post_id;
        $chunks = array();
        $sources = array(
            get_post_meta($post_id, '_elementor_data', true),
            get_post_meta($post_id, '_bricks_page_content_2', true),
        );
        foreach ($sources as $raw) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded)) {
                self::collect_builder_lists($decoded, $chunks);
            }
        }
        return implode("\n", $chunks);
    }

    /**
     * H2–H4 headings stored in Elementor or Bricks.
     *
     * @param int $post_id Post ID.
     * @return array<int,array{tag:string,text:string}>
     */
    public static function builder_headings($post_id) {
        $post_id = (int) $post_id;
        $headings = array();
        $sources = array(
            get_post_meta($post_id, '_elementor_data', true),
            get_post_meta($post_id, '_bricks_page_content_2', true),
        );
        foreach ($sources as $raw) {
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (is_array($decoded)) {
                self::collect_builder_headings($decoded, $headings);
            }
        }
        return $headings;
    }

    /**
     * @param mixed $value    Builder JSON.
     * @param array $headings Heading tag and text pairs.
     */
    private static function collect_builder_headings($value, &$headings) {
        if (is_string($value)) {
            if (preg_match_all('/<h([2-4])\b[^>]*>(.*?)<\/h\1>/is', $value, $matches, PREG_SET_ORDER)) {
                foreach ($matches as $match) {
                    $headings[] = array(
                        'tag' => 'h' . $match[1],
                        'text' => trim(wp_strip_all_tags($match[2])),
                    );
                }
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        $type = '';
        if (isset($value['widgetType']) && is_string($value['widgetType'])) {
            $type = $value['widgetType'];
        } elseif (isset($value['name']) && is_string($value['name'])) {
            $type = $value['name'];
        }
        if ($type === 'heading') {
            $settings = (isset($value['settings']) && is_array($value['settings'])) ? $value['settings'] : array();
            $tag = 'h2';
            foreach (array('header_size', 'tag', 'html_tag') as $key) {
                if (isset($settings[$key]) && is_string($settings[$key]) && preg_match('/^h[1-6]$/i', $settings[$key])) {
                    $tag = strtolower($settings[$key]);
                    break;
                }
            }
            if (in_array($tag, array('h2', 'h3', 'h4'), true)) {
                $text = '';
                foreach (array('title', 'text', 'heading') as $key) {
                    if (isset($settings[$key]) && is_string($settings[$key]) && trim(wp_strip_all_tags($settings[$key])) !== '') {
                        $text = trim(wp_strip_all_tags($settings[$key]));
                        break;
                    }
                }
                $headings[] = array(
                    'tag' => $tag,
                    'text' => $text,
                );
            }
        }
        foreach ($value as $child) {
            self::collect_builder_headings($child, $headings);
        }
    }

    /**
     * @param mixed $value  Builder JSON.
     * @param array $chunks HTML fragments that contain a list.
     */
    private static function collect_builder_lists($value, &$chunks) {
        if (is_string($value)) {
            if (stripos($value, '<ul') !== false || stripos($value, '<ol') !== false) {
                $chunks[] = $value;
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        foreach ($value as $child) {
            self::collect_builder_lists($child, $chunks);
        }
    }

    /**
     * @param mixed $value Builder JSON.
     * @return string
     */
    private static function find_builder_image($value) {
        if (is_string($value)) {
            $value = trim($value);
            if (preg_match('#^https?://#i', $value) && preg_match('#\.(jpe?g|png|gif|webp)(\?|$)#i', $value)) {
                return $value;
            }
            return '';
        }
        if (!is_array($value)) {
            return '';
        }
        foreach ($value as $child) {
            $found = self::find_builder_image($child);
            if ($found !== '') {
                return $found;
            }
        }
        return '';
    }

    /**
     * Collect readable strings from builder JSON. Skips URLs and style keys.
     *
     * @param mixed  $value  JSON value.
     * @param array  $chunks Collected strings.
     * @param string $key    Current key.
     */
    private static function collect_builder_strings($value, &$chunks, $key = '') {
        $skip = array('id', 'url', 'href', 'src', 'css', 'class', 'html_id', 'custom_css', 'background_image', 'link', 'elType', 'widgetType', 'isInner');
        if (is_string($value)) {
            $text = trim(wp_strip_all_tags($value));
            if ($text === '' || in_array($key, $skip, true) || preg_match('#^(https?:)?//#', $text) || strlen($text) < 2) {
                return;
            }
            $chunks[] = $text;
            return;
        }
        if (!is_array($value)) {
            return;
        }
        foreach ($value as $child_key => $child) {
            $name = is_string($child_key) ? $child_key : '';
            if (in_array($name, $skip, true)) {
                continue;
            }
            self::collect_builder_strings($child, $chunks, $name);
        }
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
     * Log message to database
     *
     * @param string $level Log level (DEBUG, INFO, WARNING, ERROR, CRITICAL)
     * @param string $category Category (api_request, cache, security, performance)
     * @param string $message Log message
     * @param array $context Additional context data
     * @param int $user_id User ID
     * @param int $post_id Post ID
     */
    public static function log($level, $category, $message, $context = array(), $user_id = null, $post_id = null) {
        global $wpdb;
        
        // Check if debug mode is enabled for DEBUG level
        if ($level === 'DEBUG' && !defined('AISEO_DEBUG')) {
            return;
        }
        
        $table_name = $wpdb->prefix . 'aiseo_logs';
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery -- Necessary for database optimization
        $wpdb->insert(
            $table_name,
            array(
                'timestamp' => current_time('mysql'),
                'level' => $level,
                'category' => $category,
                'message' => $message,
                'context' => json_encode($context),
                'user_id' => $user_id ?: get_current_user_id(),
                'post_id' => $post_id,
                'trace_id' => self::generate_trace_id(),
            ),
            array('%s', '%s', '%s', '%s', '%s', '%d', '%d', '%s')
        );
        
        // Also log to error_log for critical errors
        if (in_array($level, array('ERROR', 'CRITICAL'))) {
        // phpcs:ignore WordPress.PHP.DevelopmentFunctions.error_log_error_log -- Used for debugging, can be disabled in production
            error_log(sprintf('[AISEO %s] %s: %s', $level, $category, $message));
        }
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
        $key = self::sanitize_api_key($key);
        
        if (empty($key)) {
            return delete_option('aiseo_openai_api_key');
        }
        
        $encrypted = self::encrypt_api_key($key);
        return update_option('aiseo_openai_api_key', $encrypted);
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
}

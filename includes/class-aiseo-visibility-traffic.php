<?php
/** Optional anonymous daily aggregates. No raw URL, IP, referrer or user agent is retained. */
if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Visibility_Traffic {
    const LISTS = array('OAI-SearchBot' => 'searchbot', 'GPTBot' => 'gptbot', 'ChatGPT-User' => 'chatgpt-user');

    public static function refresh() {
        $lists = array();
        foreach (self::LISTS as $bot => $file) {
            $r = wp_safe_remote_get('https://openai.com/' . $file . '.json', array('redirection' => 0, 'timeout' => 5, 'limit_response_size' => 256000));
            $json = json_decode(wp_remote_retrieve_body($r), true);
            if ((int) wp_remote_retrieve_response_code($r) !== 200 || empty($json['prefixes']) || !is_array($json['prefixes'])) {
                return new WP_Error('ranges', __('Could not refresh all three OpenAI lists. Existing ranges expire after 24 hours.', 'seo-wordpress'));
            }
            foreach (array_slice($json['prefixes'], 0, 2000) as $entry) {
                $range = $entry['ipv4Prefix'] ?? $entry['ipv6Prefix'] ?? '';
                if (is_string($range) && strpos($range, '/') !== false) {
                    $lists[$bot][] = $range;
                }
            }
            if (empty($lists[$bot])) {
                return new WP_Error('ranges', __('No valid IP ranges were found.', 'seo-wordpress'));
            }
        }
        set_transient('aiseo_visibility_ranges', $lists, DAY_IN_SECONDS);
        return true;
    }

    public static function verified($ip, $ranges) {
        if (!filter_var($ip, FILTER_VALIDATE_IP)) {
            return false;
        }
        $address = inet_pton($ip);
        foreach ($ranges as $range) {
            list($network, $bits) = explode('/', $range, 2);
            if (!filter_var($network, FILTER_VALIDATE_IP) || !ctype_digit($bits)) {
                continue;
            }
            $bytes = inet_pton($network);
            $bits = (int) $bits;
            if (strlen($bytes) !== strlen($address) || !$bits || $bits > strlen($bytes) * 8) {
                continue;
            }
            $prefix = intdiv($bits, 8);
            $remain = $bits % 8;
            if (substr($address, 0, $prefix) === substr($bytes, 0, $prefix)
                && (!$remain || (ord($bytes[$prefix]) >> (8 - $remain)) === (ord($address[$prefix]) >> (8 - $remain)))) {
                return true;
            }
        }
        return false;
    }

    public static function classify($ua, $ref, $address) {
        foreach ((new AISEO_Robots())->get_known_ai_crawlers() as $name) {
            if (in_array($name, array('Google-Extended', 'Applebot-Extended'), true)) {
                continue;
            }
            if (preg_match('~(?<![\w-])' . preg_quote($name, '~') . '(?![\w-])~i', $ua)) {
                $ranges = get_transient('aiseo_visibility_ranges');
                $verified = isset($ranges[$name]) && self::verified($address, $ranges[$name]);
                return array($verified ? 'matched' : 'claimed', $name);
            }
        }
        if ($ref === '' || preg_match('~bot|spider|crawl|preview~i', $ua)) {
            return null;
        }
        $host = strtolower((string) wp_parse_url($ref, PHP_URL_HOST));
        foreach (array('chatgpt.com', 'chat.openai.com', 'perplexity.ai', 'claude.ai', 'gemini.google.com', 'copilot.microsoft.com', 'grok.com') as $domain) {
            if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) {
                return array('referral', $domain);
            }
        }
        return null;
    }

    public static function record() {
        if (!get_option('aiseo_visibility_counting') || is_user_logged_in() || is_preview() || is_feed() || is_404()
            || (!is_singular() && !is_front_page()) || (is_singular() && !AISEO_Agent_Discovery::is_post_publicly_exposable(get_queried_object()))
            || !AISEO_Agent_Discovery::is_site_public() || sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'] ?? '')) !== 'GET'
            || !empty($_SERVER['HTTP_DNT']) || !empty($_SERVER['HTTP_SEC_GPC'])) {
            return;
        }
        $hit = self::classify(
            sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'] ?? '')),
            esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'] ?? '')),
            sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'] ?? ''))
        );
        if (!$hit) {
            return;
        }
        list($type, $source) = $hit;
        $key = 'aiseo_visibility_hits_' . gmdate('Ymd');
        $rows = get_transient($key) ?: array();
        $id = is_singular() ? get_queried_object_id() : 0;
        if (!isset($rows[$id]) && count($rows) >= 100) {
            $id = -1;
        }
        $rows[$id][$type][$source] = ($rows[$id][$type][$source] ?? 0) + 1;
        set_transient($key, $rows, 14 * DAY_IN_SECONDS);
    }

    public static function days($clear = false) {
        $days = array();
        for ($i = 0; $i < 14; ++$i) {
            $date = gmdate('Ymd', time() - $i * DAY_IN_SECONDS);
            $key = 'aiseo_visibility_hits_' . $date;
            if ($clear) {
                delete_transient($key);
            } else {
                $rows = get_transient($key);
                if ($rows) {
                    $days[$date] = $rows;
                }
            }
        }
        if ($clear) {
            delete_transient('aiseo_visibility_ranges');
        }
        return $days;
    }
}

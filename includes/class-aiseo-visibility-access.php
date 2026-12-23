<?php
/** Read-only comparisons of crawler settings with anonymous HTTP output. */
if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Visibility_Access {
    /** Only request public WordPress permalinks on this origin, never admin-provided destinations. */
    public static function target($input) {
        $input = trim($input);
        $home = home_url('/');
        if (!self::same_origin($input) || strpos($input, '#') !== false) {
            return false;
        }
        $front = get_option('show_on_front') === 'page' ? (int) get_option('page_on_front') : 0;
        $id = untrailingslashit($input) === untrailingslashit($home) ? $front : url_to_postid($input);
        if (!$id && untrailingslashit($input) === untrailingslashit($home)) {
            return array('url' => $home, 'post' => null, 'template' => 'home', 'exposable' => AISEO_Agent_Discovery::is_site_public());
        }
        $post = $id ? get_post($id) : null;
        if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_type_viewable($post->post_type)
            || !self::same_origin(get_permalink($post))) {
            return false;
        }
        return array(
            'url' => get_permalink($post),
            'post' => $post,
            'template' => get_page_template_slug($post) ?: $post->post_type,
            'exposable' => AISEO_Agent_Discovery::is_post_publicly_exposable($post),
        );
    }

    private static function same_origin($url) {
        $parts = wp_parse_url($url);
        $home = wp_parse_url(home_url('/'));
        return isset($parts['scheme'], $parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && strtolower($parts['host']) === strtolower($home['host']) && $parts['scheme'] === $home['scheme']
            && ($parts['port'] ?? null) === ($home['port'] ?? null);
    }

    /** Merge repeated matching groups, using * only if no specific group matches. */
    public static function rules($body) {
        $groups = array();
        $agents = array();
        $started = false;
        foreach (preg_split('/\r\n|\r|\n/', ltrim($body, "\xEF\xBB\xBF")) as $line) {
            $line = trim(explode('#', $line, 2)[0]);
            if (strpos($line, ':') === false) {
                continue;
            }
            list($name, $value) = array_map('trim', explode(':', $line, 2));
            $name = strtolower($name);
            if ($name === 'user-agent') {
                if ($started) {
                    $agents = array();
                    $started = false;
                }
                $token = strtolower($value);
                $agents[$token] = true;
                if (!isset($groups[$token])) {
                    $groups[$token] = array();
                }
            } elseif ($name === 'allow' || $name === 'disallow') {
                $started = true;
                if ($value === '' || $value[0] !== '/') {
                    continue;
                }
                foreach ($agents as $agent => $_) {
                    $groups[$agent][] = array($value, $name === 'allow');
                }
            }
        }
        return $groups;
    }

    /** Longest matching path wins. A tie permits access. */
    public static function permitted($groups, $agent, $path) {
        if (!is_array($groups)) {
            return null;
        }
        $rules = $groups[strtolower($agent)] ?? $groups['*'] ?? array();
        $best = -1;
        $allow = true;
        foreach ($rules as list($pattern, $permit)) {
            if (strlen($pattern) > 2048 || substr_count($pattern, '*') > 16) {
                return null;
            }
            $literal = rtrim($pattern, '$');
            $expression = str_replace('\*', '.*', preg_quote($literal, '~'));
            $matched = preg_match('~^' . $expression . ($literal !== $pattern ? '$' : '') . '~D', $path);
            if ($matched === false) {
                return null;
            }
            $length = strlen(str_replace('*', '', $literal));
            if ($matched && ($length > $best || ($length === $best && $permit))) {
                $best = $length;
                $allow = $permit;
            }
        }
        return $allow;
    }

    private static function get($url, $timeout = 4) {
        if (!self::same_origin($url)) {
            return array(0, '', '', '');
        }
        $response = wp_safe_remote_get($url, array(
            'redirection' => 0, 'timeout' => $timeout, 'limit_response_size' => 512001,
            'headers' => array('Cache-Control' => 'no-cache'),
        ));
        if (is_wp_error($response)) {
            return array(0, '', '', '');
        }
        $body = wp_remote_retrieve_body($response);
        return array(
            (int) wp_remote_retrieve_response_code($response),
            strlen($body) > 512000 ? null : $body,
            strtolower(implode(', ', (array) wp_remote_retrieve_header($response, 'content-type'))),
            implode(', ', (array) wp_remote_retrieve_header($response, 'x-robots-tag')),
        );
    }

    public static function inspect($target) {
        $url = $target['url'];
        $parts = wp_parse_url($url);
        $origin = $parts['scheme'] . '://' . $parts['host'] . (isset($parts['port']) ? ':' . $parts['port'] : '');
        $path = ($parts['path'] ?? '/') . (isset($parts['query']) ? '?' . $parts['query'] : '');
        list($http, $body, $mime, $header) = self::get($url);
        list($code, $robots, $type) = self::get($origin . '/robots.txt');
        $groups = null;
        if ($code === 200 && $robots !== null && strpos($type, 'text/plain') === 0) {
            $groups = self::rules($robots);
        } elseif ($code === 404 || $code === 410) {
            $groups = array();
        }
        $directives = array();
        if ($http === 200 && $body !== null && strpos($mime, 'text/html') === 0) {
            preg_match_all('~<meta\s+[^>]+>~i', $body, $matches);
            foreach ($matches[0] as $tag) {
                if (preg_match('~\bname\s*=\s*["\']?(robots|googlebot|bingbot)\b~i', $tag, $key)
                    && preg_match('~\bcontent\s*=\s*(["\'])(.*?)\1~is', $tag, $value)) {
                    $directives[] = sanitize_text_field($key[1] . ': ' . $value[2]);
                }
            }
            if (preg_match('~\sdata-nosnippet\b~i', $body)) {
                $directives[] = 'data-nosnippet';
            }
        } else {
            $directives[] = __('HTML unavailable or over 500 KB', 'seo-wordpress');
        }
        $settings = new AISEO_Robots();
        $blocked = !empty($settings->get_settings()['block_ai_crawlers']) ? $settings->get_blocked_ai_crawlers() : array();
        $agents = array();
        $names = array('Googlebot' => __('Google Search', 'seo-wordpress'), 'bingbot' => __('Bing Search', 'seo-wordpress')) + $settings->get_known_ai_crawler_labels();
        foreach ($names as $name => $label) {
            $agents[$name] = array('label' => $label, 'blocked' => in_array($name, $blocked, true), 'allowed' => self::permitted($groups, $name, $path));
        }
        $llms = new AISEO_LLMS();
        $markdown = $target['post'] ? AISEO_Agent_Discovery::markdown_url_for_post($target['post']) : home_url('/index.md');
        $discovery = AISEO_Agent_Discovery::get_settings();
        $files = array();
        foreach (array(
            'llms.txt' => array(home_url('/llms.txt'), $llms->is_enabled()),
            'llms-full.txt' => array(home_url('/llms-full.txt'), $llms->full_is_enabled()),
            'Markdown' => array($markdown, $discovery['markdown_twins'] === '1'),
        ) as $name => list($link, $enabled)) {
            list($status, $data, $file_type) = self::get($link);
            $readable = $status === 200 && $data !== null && preg_match('~^text/(plain|markdown)~', $file_type);
            $present = null;
            if ($readable) {
                $present = $name === 'Markdown' ? trim($data) !== '' :
                    (strpos($data, '](' . $url . ')') !== false || ($markdown && strpos($data, '](' . $markdown . ')') !== false));
            }
            $files[$name] = array('enabled' => $enabled, 'status' => $status, 'present' => $present);
        }
        $well_known = array();
        foreach (array(
            'mcp' => array('/.well-known/mcp/server-card.json', 'serverInfo',
                $discovery['mcp_server_card'] === '1' && AISEO_Agent_Discovery::is_site_public()
                && AISEO_Agent_Discovery::active_mcp_endpoint($discovery) !== ''),
            'skills' => array(AISEO_Public_Skills::BASE, 'skills', AISEO_Public_Skills::enabled()),
        ) as $name => list($endpoint, $required_key, $enabled)) {
            list($status, $data, $type) = self::get(home_url($endpoint), 2);
            $document = $status === 200 && is_string($data) && trim(explode(';', $type, 2)[0]) === 'application/json'
                ? json_decode($data, true)
                : null;
            $well_known[$name] = array(
                'enabled' => $enabled,
                'status' => $status,
                'valid' => $status > 0 ? isset($document[$required_key]) && is_array($document[$required_key]) : null,
            );
        }
        return array(
            'url' => $url, 'time' => time(), 'http' => $http, 'robots' => $code, 'agents' => $agents,
            'directives' => substr(implode(' · ', $directives), 0, 1000), 'header' => substr(sanitize_text_field($header), 0, 500),
            'files' => $files, 'well_known' => $well_known, 'eligible' => $target['exposable'],
        );
    }
}

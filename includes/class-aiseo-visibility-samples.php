<?php
/** Explicit observations from provider reports and sampled answers. */
if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Visibility_Samples {
    public static function bing($data) {
        $start = $data['start'];
        $end = $data['end'];
        $kind = $data['kind'];
        $value = $data['value'];
        foreach (array($start, $end) as $date) {
            if (!preg_match('/^(\d{4})-(\d{2})-(\d{2})$/D', $date, $parts) || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
                return new WP_Error('date', __('Use valid dates from the Bing report.', 'seo-wordpress'));
            }
        }
        if ($start > $end || $end > wp_date('Y-m-d') || !in_array($kind, array('total', 'page', 'query'), true)) {
            return new WP_Error('range', __('Check the selected date range and metric.', 'seo-wordpress'));
        }
        if ($kind === 'total') {
            $value = '';
        } elseif ($kind === 'page') {
            $parts = wp_parse_url($value);
            if (empty($parts['host']) || strtolower($parts['host']) !== strtolower(wp_parse_url(home_url(), PHP_URL_HOST))
                || !in_array($parts['scheme'] ?? '', array('http', 'https'), true) || isset($parts['user']) || isset($parts['pass']) || strlen($value) > 1500) {
                return new WP_Error('page', __('Enter the full cited URL on this site.', 'seo-wordpress'));
            }
            $value = esc_url_raw(explode('#', $value)[0]);
        } elseif ($value === '' || strlen($value) > 400) {
            return new WP_Error('query', __('Enter one sampled grounding phrase.', 'seo-wordpress'));
        }
        if ($kind !== 'query' && !preg_match('/^\d{1,12}$/D', $data['count'])) {
            return new WP_Error('count', __('Enter the citation count shown by Bing.', 'seo-wordpress'));
        }
        $count = $kind === 'query' ? null : (int) $data['count'];
        $rows = get_option('aiseo_visibility_bing', array());
        $key = md5(wp_json_encode(array($start, $end, $kind, $value)));
        unset($rows[$key]);
        $rows = array($key => compact('start', 'end', 'kind', 'value', 'count')) + $rows;
        update_option('aiseo_visibility_bing', array_slice($rows, 0, 100, true), false);
        return true;
    }

    /** Match complete domains and explicit text mentions independently. Never fetch generated URLs. */
    public static function evidence($answer, $aliases) {
        $brands = array(strtolower(wp_parse_url(home_url(), PHP_URL_HOST)) => $aliases);
        foreach (array_slice((new AISEO_Competitor())->get_competitors(), 0, 10) as $other) {
            if (!empty($other['domain'])) {
                $brands += array(strtolower($other['domain']) => array($other['name'] ?? $other['domain']));
            }
        }
        preg_match_all('~https?://[^\s<>"\x27\]\)]+~i', $answer, $matches);
        $links = array();
        foreach (array_slice($matches[0], 0, 30) as $link) {
            $parts = wp_parse_url(rtrim($link, '.,!;:'));
            if (!empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])) {
                $links[] = esc_url_raw($parts['scheme'] . '://' . strtolower($parts['host']) . ($parts['path'] ?? '/'));
            }
        }
        $links = array_unique(array_filter($links));
        $text = preg_replace('~https?://[^\s<>"\x27\]\)]+~i', '', $answer);
        $results = array();
        foreach ($brands as $domain => $names) {
            $domain = preg_replace('/^www\./i', '', $domain);
            $mentioned = false;
            foreach ($names as $name) {
                if ($name !== '' && preg_match('/(?<![\pL\pN_.-])' . preg_quote($name, '/') . '(?![\pL\pN_-]|\.[\pL\pN])/iu', $text)) {
                    $mentioned = true;
                    break;
                }
            }
            $linked = false;
            foreach ($links as $link) {
                $host = wp_parse_url($link, PHP_URL_HOST);
                if ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain) {
                    $linked = true;
                    break;
                }
            }
            $results[$domain] = compact('linked', 'mentioned');
        }
        return compact('links', 'results');
    }

    /** Reserve a site-wide sample before invoking the existing provider, even when it fails. */
    public static function reserve() {
        $limit = min(20, max(0, (int) get_option('aiseo_visibility_budget', 0)));
        $month = gmdate('Ym');
        // Fixed slots avoid races on parallel submissions. Recycle only a previous month's reservation.
        for ($i = 0; $i < $limit; ++$i) {
            $name = 'aiseo_visibility_sample_' . $i;
            $old = get_option($name, '');
            if ($old === $month) {
                continue;
            }
            if ($old !== '') {
                global $wpdb;
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic compare-and-swap for rollover.
                $renewed = $wpdb->update($wpdb->options, array('option_value' => $month), array('option_name' => $name, 'option_value' => $old));
                wp_cache_delete($name, 'options');
                if ($renewed === 1) {
                    return true;
                }
            } elseif (add_option($name, $month, '', false)) {
                return true;
            }
        }
        return false;
    }

    public static function sample($data) {
        $question = $data['question'];
        $locale = $data['locale'];
        $model = $data['model'];
        $aliases = array_values(array_filter(array_map('trim', explode(',', $data['aliases'])), 'strlen'));
        if (!$question || strlen($question) > 500 || !$aliases || strlen($data['aliases']) > 240 || count($aliases) > 6
            || !preg_match('/^[a-z]{2,3}(?:[-_][a-z0-9]{2,8}){0,2}$/iD', $locale)) {
            return new WP_Error('question', __('Enter a question, one to six brand names and a locale such as en-GB.', 'seo-wordpress'));
        }
        $answer = $data['answer'];
        $automatic = $answer === '';
        if ($automatic) {
            if (empty($data['consent']) || !self::reserve()) {
                return new WP_Error('budget', __('Confirm the provider request and check the monthly sample limit.', 'seo-wordpress'));
            }
            $model = AISEO_WP_AI::is_ready() ? __('WordPress connector (model undisclosed)', 'seo-wordpress') : 'OpenAI / ' . get_option('aiseo_api_model', 'gpt-4o-mini');
            $answer = (new AISEO_API())->make_request($question, array(
                'max_tokens' => 500, 'temperature' => 0.2,
                'system_instruction' => 'Respond in ' . $locale . '. Answer the question directly. Include supporting URLs only where known. Never invent sources.',
            ));
            if (is_wp_error($answer) || !is_string($answer) || trim($answer) === '') {
                return new WP_Error('provider', __('The configured AI provider did not return an answer. This attempt used one sample slot.', 'seo-wordpress'));
            }
        } elseif (!$model || strlen($model) > 120) {
            return new WP_Error('model', __('Identify the engine and model of the pasted answer.', 'seo-wordpress'));
        }
        $answer = sanitize_textarea_field(wp_html_excerpt($answer, 6000, ''));
        $sample = compact('question', 'locale', 'model', 'aliases', 'answer', 'automatic') + self::evidence($answer, $aliases) + array('time' => time());
        $rows = get_option('aiseo_visibility_samples', array());
        array_unshift($rows, $sample);
        update_option('aiseo_visibility_samples', array_slice($rows, 0, 40), false);
        return true;
    }
}

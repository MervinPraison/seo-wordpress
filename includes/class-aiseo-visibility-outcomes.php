<?php
/** Explicit, read-only reports. Credentials are used for this request only. */
if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Visibility_Outcomes {
    private static function request($endpoint, $headers, $body) {
        $response = wp_safe_remote_post($endpoint, array(
            'redirection' => 0, 'timeout' => 12, 'limit_response_size' => 512000,
            'headers' => $headers + array('Content-Type' => 'application/json'),
            'body' => wp_json_encode($body),
        ));
        $status = (int) wp_remote_retrieve_response_code($response);
        $data = json_decode(wp_remote_retrieve_body($response), true);
        if ($status !== 200 || !is_array($data)) {
            return new WP_Error('provider', $status === 404 && isset($body['url'])
                ? __('No field data for this URL. Try another published page with more visits.', 'seo-wordpress')
                /* translators: %d: HTTP response code, or zero if the request failed. */
                : sprintf(__('Google report unavailable (HTTP %d). Check the credentials, quotas and property access.', 'seo-wordpress'), $status));
        }
        return $data;
    }

    /** Separate periods avoid inferring a zero from absence in a top-N list. */
    public static function analytics($property, $token) {
        if (!preg_match('/^[1-9][0-9]{0,18}$/D', $property) || !preg_match('/^[a-zA-Z0-9_.~+\/=-]{10,4096}$/D', $token)) {
            return new WP_Error('credentials', __('Enter a numeric GA4 property ID and a valid short-lived read-only OAuth token.', 'seo-wordpress'));
        }
        $rows = array();
        $limited = false;
        $meta = null;
        $windows = array('now' => array('28daysAgo', 'yesterday'), 'prior' => array('56daysAgo', '29daysAgo'));
        foreach ($windows as $window => list($start, $end)) {
            $body = array(
                'dateRanges' => array(array('startDate' => $start, 'endDate' => $end)),
                'dimensions' => array(array('name' => 'landingPage')),
                'metrics' => array(array('name' => 'sessions'), array('name' => 'keyEvents'), array('name' => 'totalRevenue')),
                'dimensionFilter' => array('filter' => array(
                    'fieldName' => 'sessionDefaultChannelGroup',
                    'stringFilter' => array('matchType' => 'EXACT', 'value' => 'Organic Search'),
                )),
                'orderBys' => array(array('metric' => array('metricName' => 'sessions'), 'desc' => true)),
                'limit' => '100',
            );
            $data = self::request('https://analyticsdata.googleapis.com/v1beta/properties/' . $property . ':runReport', array('Authorization' => 'Bearer ' . $token), $body);
            if (is_wp_error($data)) {
                return $data;
            }
            $metadata = $data['metadata'] ?? array();
            $current = array('currency' => sanitize_text_field($metadata['currencyCode'] ?? ''), 'zone' => sanitize_text_field($metadata['timeZone'] ?? ''));
            if (($meta && $current !== $meta) || empty($current['zone']) || !preg_match('/^[A-Z]{3}$/D', $current['currency']) || !is_array($data['rows'] ?? array())) {
                return new WP_Error('metadata', __('Missing or inconsistent GA4 timezone, currency or report rows.', 'seo-wordpress'));
            }
            $meta = $current;
            $limited = $limited || ($data['rowCount'] ?? 0) > 100 || !empty($metadata['subjectToThresholding'])
                || !empty($metadata['samplingMetadatas']) || !empty($metadata['dataLossFromOtherRow']) || !empty($metadata['schemaRestrictionResponse']['activeMetricRestrictions']);
            foreach (($data['rows'] ?? array()) as $row) {
                $path = $row['dimensionValues'][0]['value'] ?? '';
                $metrics = $row['metricValues'] ?? array();
                if (!is_string($path) || !preg_match('~^/(?!/)~', $path) || strlen($path) > 1500 || !is_array($metrics) || count($metrics) !== 3) {
                    $limited = true;
                    continue;
                }
                // Preserve percent-encoded paths. sanitize_text_field strips encoded bytes and can merge unrelated URLs.
                $path = explode('?', explode('#', $path, 2)[0], 2)[0];
                if (preg_match('/[<>\x00-\x1f]/', $path)) {
                    $limited = true;
                    continue;
                }
                if (!$path || isset($rows[$path][$window])) {
                    $limited = true;
                    continue;
                }
                foreach (array('sessions', 'events', 'revenue') as $i => $field) {
                    $v = $metrics[$i]['value'] ?? null;
                    $rows[$path][$window][$field] = is_numeric($v) && is_finite((float) $v) ? (float) $v : null;
                    foreach ($metadata['schemaRestrictionResponse']['activeMetricRestrictions'] ?? array() as $restriction) {
                        if (($restriction['metricName'] ?? '') === $body['metrics'][$i]['name']) {
                            $rows[$path][$window][$field] = null;
                        }
                    }
                }
            }
        }
        if (!$rows) {
            return new WP_Error('empty', __('GA4 did not return organic landing pages for these dates.', 'seo-wordpress'));
        }
        return compact('property', 'rows', 'limited', 'meta') + array('time' => time());
    }

    public static function crux($target, $key) {
        if (!$target || !$target['exposable'] || !preg_match('/^[A-Za-z0-9_-]{12,128}$/D', $key)) {
            return new WP_Error('credentials', __('Choose an eligible public page and enter a Chrome UX Report API key.', 'seo-wordpress'));
        }
        $fields = array('largest_contentful_paint' => 'LCP', 'interaction_to_next_paint' => 'INP', 'cumulative_layout_shift' => 'CLS');
        $data = self::request('https://chromeuxreport.googleapis.com/v1/records:queryRecord', array('X-Goog-Api-Key' => $key),
            array('url' => $target['url'], 'metrics' => array_keys($fields), 'formFactor' => 'PHONE'));
        if (is_wp_error($data)) {
            return $data;
        }
        $record = $data['record'] ?? array();
        if (empty($record['key']['url']) || ($record['key']['formFactor'] ?? '') !== 'PHONE') {
            return new WP_Error('url', __('No mobile URL-level field data was returned.', 'seo-wordpress'));
        }
        $values = array();
        foreach ($fields as $field => $label) {
            $v = $record['metrics'][$field]['percentiles']['p75'] ?? null;
            if (is_numeric($v) && is_finite((float) $v) && $v >= 0) {
                $values[$label] = (float) $v;
            }
        }
        if (!$values) {
            return new WP_Error('metrics', __('No Core Web Vitals available for this page.', 'seo-wordpress'));
        }
        $dates = array();
        foreach (array('firstDate', 'lastDate') as $field) {
            $d = $record['collectionPeriod'][$field] ?? array();
            if (checkdate((int) ($d['month'] ?? 0), (int) ($d['day'] ?? 0), (int) ($d['year'] ?? 0))) {
                $dates[] = sprintf('%04d-%02d-%02d', $d['year'], $d['month'], $d['day']);
            }
        }
        return array('url' => esc_url_raw($record['key']['url']), 'template' => $target['template'], 'values' => $values, 'period' => implode(' – ', $dates), 'time' => time());
    }
}

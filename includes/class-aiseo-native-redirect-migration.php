<?php
/**
 * Read and migrate redirect rules that another plugin left in the current site's database.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Native_Redirect_Migration {
    private const BATCH_SIZE = 50;

    private $redirects;

    public function __construct() {
        $this->redirects = new AISEO_Redirects();
    }

    /**
     * Report or insert one batch. Existing rules are always preserved.
     *
     * @return array|WP_Error
     */
    public function run($source, $cursor = '', $apply = false, $expected_preview = '') {
        if (!current_user_can('manage_options') && !current_user_can('aiseo_manage_settings')) {
            return new WP_Error('forbidden', __('You do not have permission to migrate database redirects.', 'seo-wordpress'));
        }

        if ($source !== 'yoast' && $source !== 'redirection') {
            return new WP_Error('invalid_source', __('Select Yoast SEO or Redirection.', 'seo-wordpress'));
        }
        if ($source === 'yoast') {
            $settings = get_option('wpseo_redirect', array());
            if ((defined('WPSEO_DISABLE_PHP_REDIRECTS') && WPSEO_DISABLE_PHP_REDIRECTS === true)
                || ($settings['disable_php_redirect'] ?? '') === 'on') {
                return new WP_Error('server_redirects', __('Yoast uses web-server redirects on this site. Review the server configuration and use its redirect export before switching.', 'seo-wordpress'));
            }
        }
        if (!is_string($cursor) || ($cursor !== '' && !preg_match('/\A(?:option|posts|items):[0-9]{1,16}\z/D', $cursor))) {
            return new WP_Error('invalid_cursor', __('Start a new redirect migration preview.', 'seo-wordpress'));
        }

        if (!$apply) {
            return $this->run_batch($source, $cursor, false, '');
        }

        require_once __DIR__ . '/class-aiseo-migration-write-lock.php';
        $result = AISEO_Migration_Write_Lock::run('redirects', function () use ($source, $cursor, $expected_preview) {
            return $this->run_batch($source, $cursor, true, $expected_preview);
        });
        return $result ?? new WP_Error('migration_locked', __('Another redirect migration is running. Retry this batch.', 'seo-wordpress'));
    }

    private function run_batch($source, $cursor, $apply, $expected_preview) {
        list($phase, $offset) = explode(':', $cursor ?: ($source === 'yoast' ? 'option:0' : 'items:0'));
        if ($source === 'yoast' && $phase === 'option') {
            $batch = $this->yoast_options_batch((int) $offset);
        } elseif ($source === 'yoast' && $phase === 'posts') {
            $batch = $this->yoast_legacy_posts_batch((int) $offset);
        } elseif ($source === 'redirection' && $phase === 'items') {
            $batch = $this->redirection_batch((int) $offset);
        } else {
            return new WP_Error('invalid_cursor', __('Start a new redirect migration preview.', 'seo-wordpress'));
        }
        if (is_wp_error($batch)) {
            return $batch;
        }

        $result = array(
            'source' => $source,
            'cursor' => $cursor,
            'next_cursor' => $batch['next'],
            'preview' => !$apply,
            'ready' => 0,
            'imported' => 0,
            'preserved' => 0,
            'review' => 0,
            'failed' => 0,
            'rows' => array(),
        );
        $seen = array();
        $ready = array();
        foreach ($batch['rules'] as $entry) {
            $rule = $entry['rule'];
            $index = count($result['rows']);
            $row = array(
                'record' => $entry['record'],
                'source' => $entry['source'],
                'target' => is_wp_error($rule) ? '' : $rule[1],
                'code' => is_wp_error($rule) ? '' : $rule[2],
                'status' => 'ready',
                'message' => '',
            );
            $validated = is_wp_error($rule) ? $rule : $this->redirects->preview_migration_rule($rule);
            if (!is_wp_error($validated)) {
                $key = strtolower(remove_accents($validated[0]));
                if (isset($seen[$key])) {
                    $validated = new WP_Error('redirect_exists', __('A prior rule uses this source path.', 'seo-wordpress'));
                } else {
                    $seen[$key] = true;
                    $row['target'] = $validated[1];
                    $ready[$index] = $rule;
                }
            }
            if (is_wp_error($validated)) {
                $row['status'] = $validated->get_error_code() === 'redirect_exists' ? 'preserved' : 'review';
                $row['message'] = $validated->get_error_message();
                if (!is_wp_error($rule) && $row['status'] === 'review') {
                    $row['target'] = '';
                }
            }
            $result[$row['status']]++;
            $result['rows'][] = $row;
        }

        // Include matching constraints, not only the display columns.
        $fingerprint = hash('sha256', (string) wp_json_encode(array($source, $cursor, $batch['next'], $result['rows'], $ready)));
        if (!$apply) {
            $result['fingerprint'] = $fingerprint;
            return $result;
        }
        if ($expected_preview !== '' && !hash_equals($fingerprint, $expected_preview)) {
            return new WP_Error('stale_preview', __('Redirects changed since the preview. Refresh this batch before applying it.', 'seo-wordpress'));
        }

        foreach ($ready as $index => $rule) {
            $created = $this->redirects->create_redirect($rule[0], $rule[1], $rule[2], $rule[3]);
            $status = 'imported';
            if (is_wp_error($created)) {
                $status = $created->get_error_code() === 'redirect_exists' ? 'preserved' : 'failed';
                $result['rows'][$index]['message'] = $created->get_error_message();
            }
            $result['rows'][$index]['status'] = $status;
            $result['ready']--;
            $result[$status]++;
        }
        if ($result['failed']) {
            // Successful rows are preserved on retry. Retain the current cursor until failures are reviewed.
            $result['next_cursor'] = $cursor;
        }
        return $result;
    }

    /** Use Yoast's base option first, then its documented PHP lookup options if the base no longer exists. */
    private function yoast_options_batch($offset) {
        $rows = get_option('wpseo-premium-redirects-base', false);
        if ($rows === false) {
            $rows = array();
            foreach (array('plain', 'regex') as $format) {
                $cached = get_option('wpseo-premium-redirects-export-' . $format, false);
                if ($cached === false) {
                    $cached = get_option('wpseo-premium-redirects' . ($format === 'regex' ? '-regex' : ''), array());
                }
                if (!is_array($cached)) {
                    return new WP_Error('source_data', __('The saved Yoast redirect data could not be read.', 'seo-wordpress'));
                }
                foreach ($cached as $origin => $entry) {
                    $rows[] = is_array($entry) ? array('origin' => (string) $origin, 'format' => $format) + $entry : $entry;
                }
            }
        }
        if (!is_array($rows)) {
            return new WP_Error('source_data', __('The saved Yoast redirect data could not be read.', 'seo-wordpress'));
        }

        $rules = array();
        $page = array_values(array_slice($rows, $offset, self::BATCH_SIZE));
        $paths = array();
        foreach ($page as $index => $row) {
            $paths[$index] = $this->redirects->yoast_import_path_key($row['origin'] ?? null, $row['format'] ?? '');
        }
        $counts = array_fill_keys(array_filter($paths), 0);
        foreach ($rows as $row) {
            $key = $this->redirects->yoast_import_path_key($row['origin'] ?? null, $row['format'] ?? '');
            if (isset($counts[$key])) {
                $counts[$key]++;
            }
        }
        foreach ($page as $index => $row) {
            if (($counts[$paths[$index]] ?? 0) > 1) {
                $rule = new WP_Error('complex_rule', __('Multiple Yoast redirects use this source path. Review their query conditions and order manually.', 'seo-wordpress'));
            } else {
                $rule = is_array($row)
                    ? $this->redirects->yoast_import_rule($row['origin'] ?? null, $row['url'] ?? null, $row['type'] ?? null, $row['format'] ?? '')
                    : new WP_Error('invalid_rule', __('Invalid redirect record.', 'seo-wordpress'));
            }
            $rules[] = $this->entry('option:' . ($offset + $index + 1), $row['origin'] ?? '', $rule);
        }
        $next = $offset + count($rules);
        if ($next < count($rows)) {
            return array('rules' => $rules, 'next' => 'option:' . $next);
        }

        // Older Yoast installations can still have the post meta that Yoast's own upgrader consumed.
        if (!$rules) {
            return $this->yoast_legacy_posts_batch(0);
        }
        $legacy = $this->yoast_legacy_posts_batch(0, 1);
        if (is_wp_error($legacy)) {
            return $legacy;
        }
        return array('rules' => $rules, 'next' => $legacy['rules'] ? 'posts:0' : null);
    }

    /** Save the original legacy slug rule; do not remove the source post metadata. */
    private function yoast_legacy_posts_batch($after, $limit = self::BATCH_SIZE) {
        global $wpdb;
        $types = array_keys(get_post_types(array('public' => true)));
        $types = array_values(array_diff($types, array('attachment')));
        if (!$types) {
            return array('rules' => array(), 'next' => null);
        }
        $placeholders = implode(',', array_fill(0, count($types), '%s'));
        $arguments = array_merge(array($after), $types, array($limit + 1));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Read cursor-paginated published legacy rows. IN placeholder count comes from registered types, each value is bound.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT p.ID, p.post_name FROM {$wpdb->posts} AS p
             WHERE p.ID > %d AND p.post_status = 'publish' AND p.post_type IN ($placeholders)
                  AND EXISTS (SELECT 1 FROM {$wpdb->postmeta} AS pm WHERE pm.post_id = p.ID AND pm.meta_key = '_yoast_wpseo_redirect')
             ORDER BY p.ID LIMIT %d",
            ...$arguments
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber, PluginCheck.Security.DirectDB.UnescapedDBParameter
        if ($wpdb->last_error) {
            return new WP_Error('source_data', __('The saved Yoast redirect data could not be read.', 'seo-wordpress'));
        }

        $rules = array();
        foreach (array_slice($rows, 0, $limit) as $row) {
            $after = (int) $row['ID'];
            $source = '/' . $row['post_name'] . '/';
            $rule = $row['post_name'] === '' ? new WP_Error('invalid_source', __('This post has no public slug.', 'seo-wordpress'))
                : $this->redirects->yoast_import_rule($source, get_post_meta($after, '_yoast_wpseo_redirect', true), '301', 'plain');
            $rules[] = $this->entry('post:' . $after, $source, $rule);
        }
        return array('rules' => $rules, 'next' => count($rows) > $limit ? 'posts:' . $after : null);
    }

    /** Redirection uses prefixed item/group tables and inherits matching flags from its site settings. */
    private function redirection_batch($after) {
        global $wpdb;
        if (!$this->redirection_tables_exist()) {
            return new WP_Error('source_missing', __('Redirection’s database tables are unavailable on this site.', 'seo-wordpress'));
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Validate the source schema once per batch before reading its match keys.
        if (!$wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}redirection_items LIKE 'match_url'")) {
            return new WP_Error('source_schema', __('Update Redirection or use a Redirection JSON export before migrating its rules.', 'seo-wordpress'));
        }

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keyset pagination from the source tables. Read only columns used in the translation.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT r.id, r.url, r.status, r.regex, r.match_url, r.match_data, r.match_type,
                    r.action_type, r.action_code, r.action_data, r.group_id, r.position,
                    g.status AS group_status, g.module_id AS group_module
             FROM {$wpdb->prefix}redirection_items AS r
             LEFT JOIN {$wpdb->prefix}redirection_groups AS g ON g.id = r.group_id
             WHERE r.id > %d ORDER BY r.id LIMIT %d",
            $after, self::BATCH_SIZE + 1
        ), ARRAY_A);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        if ($wpdb->last_error) {
            return new WP_Error('source_data', __('The Redirection rules could not be read.', 'seo-wordpress'));
        }
        $options = get_option('redirection_options', false);
        $defaults = array('flag_case' => $options === false, 'flag_trailing' => $options === false, 'flag_query' => 'exact');
        $defaults = array_replace($defaults, array_intersect_key((array) $options, $defaults));
        $rules = array();
        foreach (array_slice($rows, 0, self::BATCH_SIZE) as $row) {
            $after = (int) $row['id'];
            $rule = $this->redirection_rule($row, $defaults);
            $rules[] = $this->entry('item:' . $after, $row['url'], $rule);
        }
        return array('rules' => $rules, 'next' => count($rows) > self::BATCH_SIZE ? 'items:' . $after : null);
    }

    private function redirection_rule($row, $defaults) {
        $match_data = empty($row['match_data']) ? array() : json_decode($row['match_data'], true);
        if (!is_array($match_data) || !is_array($match_data['source'] ?? array())) {
            return new WP_Error('invalid_rule', __('A Redirection matching rule could not be read.', 'seo-wordpress'));
        }
        $match_data['source'] = array_replace($defaults, $match_data['source'] ?? array());
        $row['match_data'] = $match_data;
        $row['enabled'] = $row['status'] === 'enabled' && $row['group_status'] === 'enabled';
        $groups = array($row['group_id'] => array('status' => $row['group_status'], 'module_id' => $row['group_module']));
        $rule = $this->redirects->redirection_import_rule($row, $groups, true);
        if (is_wp_error($rule)) {
            return $rule;
        }
        $is_regex = $row['match_url'] === 'regex';
        $match_url = $is_regex ? AISEO_Redirects::normalize_path($rule[0]) : $row['match_url'];
        if (!$match_url || $this->redirection_has_alternative($row, $match_url, $is_regex)) {
            return new WP_Error('complex_rule', __('Another source rule shares this path, or its matching order cannot be preserved. Review this rule manually.', 'seo-wordpress'));
        }
        return $rule;
    }

    private function redirection_has_alternative($row, $match_url, $is_regex) {
        global $wpdb;
        $path = explode('?', $match_url, 2)[0];
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Match the source plugin's indexed path before deciding whether evaluation order can be preserved.
        $other = $wpdb->get_var($wpdb->prepare(
            "SELECT r.id FROM {$wpdb->prefix}redirection_items AS r
             INNER JOIN {$wpdb->prefix}redirection_groups AS g ON g.id = r.group_id
             WHERE g.module_id = 1 AND g.status = 'enabled' AND r.status = 'enabled' AND r.id <> %d
               AND (r.match_url = %s OR r.match_url LIKE %s OR (r.match_url = 'regex'
                    AND (%d = 1 OR r.position < %d OR (r.position = %d AND r.id < %d)))) LIMIT 1",
            $row['id'], $path, $wpdb->esc_like($path) . '?%', (int) $is_regex,
            $row['position'], $row['position'], $row['id']
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        return $other !== null || (bool) $wpdb->last_error;
    }

    private function redirection_tables_exist() {
        global $wpdb;
        foreach (array('redirection_items', 'redirection_groups') as $suffix) {
            $table = $wpdb->prefix . $suffix;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- This site's source tables may be added or removed independently.
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                return false;
            }
        }
        return true;
    }

    private function entry($record, $source, $rule) {
        return array('record' => $record, 'source' => is_string($source) ? substr($source, 0, 500) : '', 'rule' => $rule);
    }
}

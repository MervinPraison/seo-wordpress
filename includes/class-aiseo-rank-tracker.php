<?php
/**
 * AISEO Rank Tracking Class
 * 
 * Track keyword rankings and monitor SERP positions
 *
 * @package AISEO
 * @since 1.6.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Rank_Tracker {

    const PROVIDER_OPTION = 'aiseo_dataforseo_credentials';
    const LANGUAGES = array('en', 'fr', 'es', 'de', 'it', 'pt', 'nl', 'hi', 'ja', 'ar', 'zh-CN');
    const LOCATIONS = array('AU' => 2036, 'CA' => 2124, 'UK' => 2826, 'US' => 2840);

    /** Store or remove the whole connection so a credential rotation is atomic. */
    public static function save_provider($login, $password, $remove = false) {
        if (!current_user_can('manage_options')) {
            return false;
        }
        if ($remove) {
            delete_option(self::PROVIDER_OPTION);
            return true;
        }
        if (!is_string($login) || !is_email($login) || !is_string($password)
            || preg_match('/[\x00-\x1f\x7f]/', $password) || $password === '' || strlen($password) > 256) {
            return false;
        }
        AISEO_Helpers::generate_encryption_keys();
        $credentials = wp_json_encode(array('login' => $login, 'password' => $password));
        $encrypted = AISEO_Helpers::encrypt_api_key($credentials);
        if ($encrypted === '' || $encrypted === $credentials || AISEO_Helpers::decrypt_api_key($encrypted) !== $credentials) {
            return false;
        }
        update_option(self::PROVIDER_OPTION, $encrypted, false);
        return hash_equals($encrypted, (string) get_option(self::PROVIDER_OPTION));
    }

    /** Show connection state without decoding credentials in the settings view. */
    public static function has_provider() {
        return (bool) get_option(self::PROVIDER_OPTION, '');
    }

    /**
     * Per-request memoized table existence flag.
     *
     * @var bool|null
     */
    private $table_exists_cache = null;

    /**
     * Check whether the rank tracking table exists (memoized per request).
     *
     * @return bool
     */
    private function table_exists() {
        if ($this->table_exists_cache !== null) {
            return $this->table_exists_cache;
        }
        global $wpdb;
        $table_name = $wpdb->prefix . 'aiseo_rank_tracking';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Memoized per request in $this->table_exists_cache.
        $found = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_name)));
        $this->table_exists_cache = ($found === $table_name);
        return $this->table_exists_cache;
    }

    /**
     * Lazily create the rank tracking table on first write.
     */
    private function ensure_table() {
        if ($this->table_exists()) {
            return;
        }
        global $wpdb;
        $table_name = $wpdb->prefix . 'aiseo_rank_tracking';
        $charset_collate = $wpdb->get_charset_collate();
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        $sql = "CREATE TABLE {$table_name} (
            id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
            post_id BIGINT(20) UNSIGNED DEFAULT 0,
            keyword VARCHAR(255) NOT NULL,
            position INT(11) DEFAULT 0,
            url VARCHAR(500) DEFAULT '',
            date DATETIME NOT NULL,
            location VARCHAR(50) DEFAULT 'US',
            serp_features LONGTEXT,
            PRIMARY KEY (id),
            KEY post_id (post_id),
            KEY keyword (keyword(191)),
            KEY date (date)
        ) {$charset_collate};";
        dbDelta($sql);
        $this->table_exists_cache = null;
        $this->table_exists();
    }
    
    /**
     * Track keyword rank
     *
     * @param string $keyword Keyword to track
     * @param int $post_id Post ID (optional)
     * @param string $location Location code (e.g., 'US', 'UK')
     * @param bool   $confirm_cost Explicit approval for this live lookup.
     * @return array|WP_Error Tracking result or error
     */
    public function track_keyword($keyword, $post_id = 0, $location = 'US', $confirm_cost = false, $settings = array()) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'aiseo_rank_tracking';

        $keyword = sanitize_text_field($keyword);
        $location = strtoupper(sanitize_text_field($location));
        $location = $location === 'GB' ? 'UK' : $location;
        if ($keyword === '' || strlen($keyword) > 255 || strpos($keyword, ':') !== false) {
            return new WP_Error('invalid_keyword', __('Enter a plain search phrase of up to 255 bytes. Search operators are unavailable for rank checks.', 'seo-wordpress'));
        }
        if (!isset(self::LOCATIONS[$location])) {
            return new WP_Error('aiseo_rank_location', __('Choose AU, CA, UK or US for a rank check.', 'seo-wordpress'));
        }
        $page = '';
        if ($post_id) {
            $post = get_post($post_id);
            if (!$post || $post->post_status !== 'publish' || $post->post_password !== ''
                || !is_post_type_viewable($post->post_type) || !current_user_can('edit_post', $post->ID)) {
                return new WP_Error('aiseo_rank_post', __('Choose a public, published post you can edit.', 'seo-wordpress'));
            }
            $page = AISEO_Meta::canonical_url_raw($post);
            if (!AISEO_Meta::is_site_url($page)) {
                return new WP_Error('aiseo_rank_post', __('This post needs a canonical URL on this site to track its rank.', 'seo-wordpress'));
            }
        }

        $language = $settings['language'] ?? 'en';
        $device = $settings['device'] ?? 'desktop';
        if (!in_array($language, self::LANGUAGES, true) || !in_array($device, array('desktop', 'mobile'), true)) {
            return new WP_Error('aiseo_rank_market', __('Choose a supported language and device.', 'seo-wordpress'));
        }
        $rank_data = $this->check_serp_position($keyword, $page, $location, $confirm_cost, $device, $language, sanitize_text_field($settings['group'] ?? ''), absint($post_id));
        
        if (is_wp_error($rank_data)) {
            return $rank_data;
        }

        $this->ensure_table();
        
        // Insert tracking record
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, no WP equivalent
        $result = $wpdb->insert(
            $table_name,
            [
                'post_id' => absint($post_id),
                'keyword' => sanitize_text_field($keyword),
                'position' => $rank_data['position'],
                'url' => esc_url_raw($rank_data['url']),
                'date' => current_time('mysql', true),
                'location' => $language === 'en' && $device === 'desktop' ? $location : $location . '/' . $language . '/' . $device,
                'serp_features' => wp_json_encode($rank_data['serp_features'])
            ],
            ['%d', '%s', '%d', '%s', '%s', '%s', '%s']
        );
        
        if ($result === false) {
            return new WP_Error('db_error', 'Failed to save rank tracking data');
        }
        
        return [
            'id' => $wpdb->insert_id,
            'keyword' => $keyword,
            'position' => $rank_data['position'],
            'url' => $rank_data['url'],
            'location' => $location,
            'serp_features' => $rank_data['serp_features'],
            'competitors' => $rank_data['competitors'],
            'device' => $device,
            'language' => $language,
            'tracked_at' => current_time('mysql')
        ];
    }
    
    /** Fetch one paid Google organic snapshot after explicit administrator approval. */
    private function check_serp_position($keyword, $page, $location, $confirm_cost, $device, $language, $group, $target) {
        if (!self::has_provider()) {
            return new WP_Error('aiseo_rank_unavailable', __('Connect DataForSEO in AISEO → Settings → Connections before tracking ranks.', 'seo-wordpress'));
        }
        if (!current_user_can('manage_options')) {
            return new WP_Error('aiseo_rank_permission', __('An administrator must request paid rank checks.', 'seo-wordpress'), array('status' => 403));
        }
        if ($confirm_cost !== true) {
            return new WP_Error('aiseo_rank_confirmation', __('Confirm the DataForSEO charge before running a lookup.', 'seo-wordpress'));
        }
        $credentials = json_decode((string) AISEO_Helpers::decrypt_api_key(get_option(self::PROVIDER_OPTION)), true);
        if (empty($credentials['login']) || empty($credentials['password'])) {
            return new WP_Error('aiseo_rank_credentials', __('Save the DataForSEO credentials again to restore the connection.', 'seo-wordpress'));
        }

        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if (!WP_Upgrader::create_lock('aiseo_dataforseo_rank', MINUTE_IN_SECONDS)) {
            return new WP_Error('aiseo_rank_busy', __('A rank check is already in progress.', 'seo-wordpress'), array('status' => 429));
        }
        $dispatched = false;
        try {
            if (get_transient('aiseo_dataforseo_rank_cooldown')) {
                return new WP_Error('aiseo_rank_busy', __('Wait a few seconds before requesting another paid rank check.', 'seo-wordpress'), array('status' => 429));
            }
            $dispatched = true;
            $response = wp_remote_post('https://api.dataforseo.com/v3/serp/google/organic/live/regular', array(
                'timeout' => 20,
                'redirection' => 0,
                'headers' => array(
                    'Authorization' => 'Basic ' . base64_encode($credentials['login'] . ':' . $credentials['password']),
                    'Content-Type' => 'application/json',
                ),
                'body' => wp_json_encode(array(array(
                    'keyword' => rawurlencode($keyword),
                    'location_code' => self::LOCATIONS[$location],
                    'language_code' => $language,
                    'device' => $device,
                    'depth' => 10,
                    'resolve_poisoned_results' => false,
                ))),
            ));
        } finally {
            if ($dispatched) {
                set_transient('aiseo_dataforseo_rank_cooldown', 1, 10);
            }
            WP_Upgrader::release_lock('aiseo_dataforseo_rank');
        }

        $body = json_decode(wp_remote_retrieve_body($response), true);
        $task = $body['tasks'][0] ?? array();
        $items = $task['result'][0]['items'] ?? null;
        if ((int) wp_remote_retrieve_response_code($response) !== 200 || (int) ($body['status_code'] ?? 0) !== 20000
            || (int) ($task['status_code'] ?? 0) !== 20000 || !is_array($items)) {
            return new WP_Error('aiseo_rank_provider', __('DataForSEO did not return a usable report. Check the connection and provider task history before retrying.', 'seo-wordpress'), array('status' => 502));
        }

        $match = null;
        $hosts = array();
        $types = array_merge((array) ($task['result'][0]['item_types'] ?? array()), array_column($items, 'type'));
        $features = array_values(array_diff(array_unique(array_map('sanitize_key', array_filter($types, 'is_string'))), array('organic', '')));
        foreach ($items as $item) {
            $url = $item['url'] ?? '';
            $position = filter_var($item['rank_group'] ?? null, FILTER_VALIDATE_INT, array('options' => array('min_range' => 1, 'max_range' => 10)));
            if (($item['type'] ?? '') !== 'organic' || !$position || !is_string($url)) {
                continue;
            }
            $host = self::result_domain($url);
            if ($host && !AISEO_Meta::is_site_url($url)) {
                $hosts[$host] = min($hosts[$host] ?? 11, $position);
            }
            if (!AISEO_Meta::is_site_url($url)) {
                continue;
            }
            if ($page !== '' && untrailingslashit($url) !== untrailingslashit($page)) {
                continue;
            }
            if ($match === null || $position < $match['position']) {
                $match = array('position' => $position, 'url' => $url);
            }
        }
        asort($hosts);
        $snapshot = array(
            'keyword' => $keyword, 'location' => $location, 'device' => $device, 'language' => $language,
            'group' => $group, 'post_id' => $target,
            'position' => $match['position'] ?? null, 'page' => $page, 'checked' => time(),
            'competitors' => array_slice($hosts, 0, 10, true), 'serp_features' => array_slice($features, 0, 30),
        );
        $history = (array) get_option('aiseo_rank_snapshots', array());
        array_unshift($history, $snapshot);
        update_option('aiseo_rank_snapshots', array_slice($history, 0, 100), false);
        if (!$match) {
            return new WP_Error('aiseo_rank_not_found', __('The site or selected page did not appear in the returned organic results.', 'seo-wordpress'));
        }
        return $match + $snapshot;
    }
    
    /**
     * Get position history for a keyword
     *
     * @param string $keyword Keyword to get history for
     * @param int $days Number of days to look back
     * @param string $location Optional country code.
     * @return array Position history
     */
    public function get_position_history($keyword, $days = 30, $location = '') {
        if (!$this->table_exists()) {
            return [];
        }

        global $wpdb;
        
        $days = max(1, min(3650, absint($days)));
        $date_from = gmdate('Y-m-d', strtotime("-{$days} days"));
        $location = strtoupper(sanitize_text_field($location));
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT position, url, date, location, serp_features
                 FROM {$wpdb->prefix}aiseo_rank_tracking
                 WHERE keyword = %s
                     AND DATE(date) >= %s
                     AND (%s = '' OR location = %s OR SUBSTRING_INDEX(location, '/', 1) = %s)
                 ORDER BY date ASC, id ASC",
                $keyword,
                $date_from,
                $location,
                $location === 'GB' ? 'UK' : $location,
                $location === 'GB' ? 'UK' : $location
            ),
            ARRAY_A
        );
        
        if (empty($results)) {
            return [];
        }
        
        // Safely decode SERP features (JSON or legacy serialized) without PHP object instantiation.
        foreach ($results as &$result) {
            $decoded_features = AISEO_Helpers::safe_unserialize($result['serp_features']);
            $result['serp_features'] = is_array($decoded_features) ? $decoded_features : [];
        }
        
        return $results;
    }
    
    /**
     * Get ranking keywords for a post
     *
     * @param int $post_id Post ID
     * @return array List of keywords
     */
    public function get_ranking_keywords($post_id) {
        return $post_id ? $this->get_all_keywords(array('post_id' => $post_id)) : array();
    }

    /**
     * Compare ranking with competitor
     *
     * @param string $keyword Keyword to compare
     * @param string $competitor_url Competitor URL
     * @return array|WP_Error Comparison data or error
     */
    public function compare_with_competitor($keyword, $competitor_url) {
        $domain = self::result_domain($competitor_url);
        if (!$keyword || !$domain) {
            return new WP_Error('invalid_params', __('Enter a keyword and a competitor URL.', 'seo-wordpress'));
        }
        $snapshot = $this->latest_snapshot($keyword);
        $ours = $snapshot['position'] ?? null;
        $theirs = $snapshot['competitors'][$domain] ?? null;
        $delta = $ours && $theirs ? $theirs - $ours : null;
        return array(
            'keyword' => $keyword, 'our_position' => $ours, 'competitor_position' => $theirs,
            'competitor_url' => $competitor_url, 'difference' => $delta,
            'status' => $delta === null ? 'unavailable' : ($delta > 0 ? 'ahead' : ($delta < 0 ? 'behind' : 'equal')),
            'checked' => $snapshot['checked'] ?? null, 'location' => $snapshot['location'] ?? '',
            'device' => $snapshot['device'] ?? '', 'language' => $snapshot['language'] ?? '',
        );
    }

    private static function result_domain($url) {
        if (!is_string($url) || !in_array(wp_parse_url($url, PHP_URL_SCHEME), array('http', 'https'), true)) {
            return '';
        }
        return preg_replace('/^www\./', '', strtolower((string) wp_parse_url($url, PHP_URL_HOST)));
    }

    private function latest_snapshot($keyword) {
        foreach ((array) get_option('aiseo_rank_snapshots', array()) as $snapshot) {
            if ($snapshot['keyword'] === $keyword) {
                return $snapshot;
            }
        }
        return array();
    }

    public function detect_serp_features($keyword) {
        $snapshot = $this->latest_snapshot($keyword);
        if (!$snapshot) {
            return new WP_Error('aiseo_serp_unavailable', __('Run a rank check first to obtain search result features.', 'seo-wordpress'));
        }
        return array('keyword' => $keyword, 'features' => $snapshot['serp_features'], 'checked' => $snapshot['checked']);
    }

    /**
     * Get all tracked keywords
     *
     * @param array $filters Filter options
     * @return array List of keywords
     */
    public function get_all_keywords($filters = []) {
        if (!$this->table_exists()) {
            return [];
        }

        global $wpdb;
        
        $post_id_filter = !empty($filters['post_id']) ? absint($filters['post_id']) : 0;
        $market = strtoupper(sanitize_text_field($filters['location'] ?? ''));
        $market = $market === 'GB' ? 'UK' : $market;
        // Keep language, device and target separate so a mobile check cannot replace a desktop rank.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT recent.keyword, recent.post_id, recent.location, recent.position AS current_position,
                        recent.date AS last_checked, totals.tracking_count
                 FROM {$wpdb->prefix}aiseo_rank_tracking recent
                 INNER JOIN (
                    SELECT MAX(id) AS latest_id, COUNT(*) AS tracking_count
                    FROM {$wpdb->prefix}aiseo_rank_tracking
                    WHERE (%d = 0 OR post_id = %d)
                      AND (%s = '' OR location = %s OR SUBSTRING_INDEX(location, '/', 1) = %s)
                    GROUP BY keyword, post_id, location
                 ) totals ON totals.latest_id = recent.id
                 ORDER BY recent.date DESC, recent.id DESC",
                $post_id_filter, $post_id_filter, $market, $market, $market
            ),
            ARRAY_A
        );

        return $results ?: [];
    }
    
    /**
     * Delete tracking data for a keyword
     *
     * @param string $keyword Keyword to delete
     * @param int $post_id Optional post ID filter
     * @return bool|WP_Error True on success, error on failure
     */
    public function delete_keyword($keyword, $post_id = 0) {
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if (!WP_Upgrader::create_lock(AISEO_Rank_Monitor::LOCK, MINUTE_IN_SECONDS)) {
            return new WP_Error('busy', __('A rank check is running. Try deleting this keyword again shortly.', 'seo-wordpress'));
        }
        try {
            return $this->delete_tracking($keyword, absint($post_id));
        } finally {
            WP_Upgrader::release_lock(AISEO_Rank_Monitor::LOCK);
        }
    }

    private function delete_tracking($keyword, $post_id) {
        global $wpdb;
        $table_name = $wpdb->prefix . 'aiseo_rank_tracking';
        
        if (empty($keyword)) {
            return new WP_Error('invalid_keyword', 'Keyword is required');
        }

        $retain = static function ($row) use ($keyword, $post_id) {
            return strcasecmp($row['keyword'], $keyword) !== 0 || ($post_id && (int) $row['post_id'] !== (int) $post_id);
        };
        $jobs = (array) get_option(AISEO_Rank_Monitor::SCHEDULES, array());
        $remaining = array_filter($jobs, $retain);
        if ($remaining !== $jobs) {
            if (!current_user_can('manage_options')) {
                return new WP_Error('schedule_permission', __('An administrator must cancel the paid schedule first.', 'seo-wordpress'));
            }
            if (!update_option(AISEO_Rank_Monitor::SCHEDULES, $remaining, false)) {
                return new WP_Error('schedule_failed', __('The paid schedule could not be cancelled. Check the schedule and retry.', 'seo-wordpress'));
            }
            if (!$remaining) {
                wp_clear_scheduled_hook(AISEO_Rank_Monitor::HOOK);
            }
        }
        $snapshots = (array) get_option('aiseo_rank_snapshots', array());
        $keep = array_filter($snapshots, $retain);
        if ($keep !== $snapshots) {
            update_option('aiseo_rank_snapshots', array_values($keep), false);
        }
        if (!$this->table_exists()) {
            return $remaining !== $jobs || $keep !== $snapshots;
        }

        $where = ['keyword' => $keyword];
        $where_format = ['%s'];
        
        if ($post_id > 0) {
            $where['post_id'] = $post_id;
            $where_format[] = '%d';
        }
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, no WP equivalent
        $result = $wpdb->delete($table_name, $where, $where_format);
        
        if ($result === false) {
            return new WP_Error('db_error', 'Failed to delete tracking data');
        }
        
        return true;
    }
    
    /**
     * Get rank tracking summary
     *
     * @return array Summary statistics
     */
    public function get_summary() {
        global $wpdb;
        
        $summary = [
            'total_keywords' => 0,
            'total_tracking_records' => 0,
            'average_position' => 0,
            'top_10_keywords' => 0,
            'top_3_keywords' => 0,
            'position_1_keywords' => 0,
            'tracked_posts' => 0,
            'locations' => []
        ];

        if (!$this->table_exists()) {
            return $summary;
        }
        
        // Total tracking records
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table summary.
        $summary['total_tracking_records'] = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_rank_tracking");
        
        // Total unique keywords
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table summary.
        $summary['total_keywords'] = $wpdb->get_var("SELECT COUNT(DISTINCT keyword) FROM {$wpdb->prefix}aiseo_rank_tracking");
        
        // Tracked posts
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table summary.
        $summary['tracked_posts'] = $wpdb->get_var("SELECT COUNT(DISTINCT post_id) FROM {$wpdb->prefix}aiseo_rank_tracking WHERE post_id > 0");
        
        // Get latest positions for all keywords
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table summary.
        $latest_positions = $wpdb->get_results(
            "SELECT DISTINCT keyword,
             (SELECT position FROM {$wpdb->prefix}aiseo_rank_tracking rt2
              WHERE rt2.keyword = rt1.keyword
              ORDER BY date DESC LIMIT 1) as position
             FROM {$wpdb->prefix}aiseo_rank_tracking rt1",
            ARRAY_A
        );
        
        if (!empty($latest_positions)) {
            $total_position = 0;
            foreach ($latest_positions as $kw) {
                $position = absint($kw['position']);
                $total_position += $position;
                
                if ($position <= 10) {
                    $summary['top_10_keywords']++;
                }
                if ($position <= 3) {
                    $summary['top_3_keywords']++;
                }
                if ($position === 1) {
                    $summary['position_1_keywords']++;
                }
            }
            
            $summary['average_position'] = round($total_position / count($latest_positions), 1);
        }
        
        // Get locations
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table summary.
        $locations = $wpdb->get_col("SELECT DISTINCT location FROM {$wpdb->prefix}aiseo_rank_tracking");
        $summary['locations'] = $locations ?: [];
        
        return $summary;
    }
}

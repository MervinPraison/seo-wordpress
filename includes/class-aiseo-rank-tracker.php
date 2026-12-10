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
     * @return array|WP_Error Tracking result or error
     */
    public function track_keyword($keyword, $post_id = 0, $location = 'US') {
        global $wpdb;
        $table_name = $wpdb->prefix . 'aiseo_rank_tracking';
        
        if (empty($keyword)) {
            return new WP_Error('invalid_keyword', 'Keyword is required');
        }
        
        // Get site URL
        $site_url = get_site_url();
        
        $rank_data = $this->check_serp_position($keyword, $site_url, $location);
        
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
                'location' => sanitize_text_field($location),
                'serp_features' => maybe_serialize($rank_data['serp_features'])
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
            'tracked_at' => current_time('mysql')
        ];
    }
    
    /**
     * Search position. Returns an error until a real provider is connected.
     *
     * @param string $keyword Keyword to check
     * @param string $site_url Site URL to find
     * @param string $location Location code
     * @return array|WP_Error Position data or error
     */
    private function check_serp_position($keyword, $site_url, $location) {
        return new WP_Error(
            'aiseo_rank_unavailable',
            __('A search position is not available. Connect a search results provider before tracking ranks.', 'seo-wordpress')
        );
    }
    
    /**
     * Get position history for a keyword
     *
     * @param string $keyword Keyword to get history for
     * @param int $days Number of days to look back
     * @return array Position history
     */
    public function get_position_history($keyword, $days = 30) {
        if (!$this->table_exists()) {
            return [];
        }

        global $wpdb;
        
        $date_from = gmdate('Y-m-d', strtotime("-{$days} days"));
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT position, url, date, location, serp_features
                 FROM {$wpdb->prefix}aiseo_rank_tracking
                 WHERE keyword = %s
                 AND DATE(date) >= %s
                 ORDER BY date ASC",
                $keyword,
                $date_from
            ),
            ARRAY_A
        );
        
        if (empty($results)) {
            return [];
        }
        
        // Unserialize SERP features
        foreach ($results as &$result) {
            $result['serp_features'] = maybe_unserialize($result['serp_features']);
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
        if (!$this->table_exists()) {
            return [];
        }

        global $wpdb;
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT DISTINCT keyword,
                        (SELECT position FROM {$wpdb->prefix}aiseo_rank_tracking rt2
                         WHERE rt2.keyword = rt1.keyword
                         AND rt2.post_id = %d
                         ORDER BY date DESC LIMIT 1) as current_position,
                        (SELECT date FROM {$wpdb->prefix}aiseo_rank_tracking rt3
                         WHERE rt3.keyword = rt1.keyword
                         AND rt3.post_id = %d
                         ORDER BY date DESC LIMIT 1) as last_checked
                 FROM {$wpdb->prefix}aiseo_rank_tracking rt1
                 WHERE post_id = %d
                 GROUP BY keyword",
                $post_id,
                $post_id,
                $post_id
            ),
            ARRAY_A
        );
        
        return $results ?: [];
    }
    
    /**
     * Compare ranking with competitor
     *
     * @param string $keyword Keyword to compare
     * @param string $competitor_url Competitor URL
     * @return array|WP_Error Comparison data or error
     */
    public function compare_with_competitor($keyword, $competitor_url) {
        global $wpdb;
        
        if (empty($keyword) || empty($competitor_url)) {
            return new WP_Error('invalid_params', 'Keyword and competitor URL are required');
        }
        
        // Get our latest position
        $our_position = null;
        if ($this->table_exists()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table.
            $our_position = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT position FROM {$wpdb->prefix}aiseo_rank_tracking
                     WHERE keyword = %s
                     ORDER BY date DESC LIMIT 1",
                    $keyword
                )
            );
        }
        
        // Simulate competitor position check (in production, use real SERP API)
        $competitor_position = $this->check_competitor_position($keyword, $competitor_url);
        
        if ($competitor_position === null) {
            return [
                'keyword' => $keyword,
                'our_position' => $our_position ? absint($our_position) : null,
                'competitor_position' => null,
                'competitor_url' => $competitor_url,
                'difference' => null,
                'status' => 'unavailable',
            ];
        }
    }
    
    /**
     * Competitor position. Null until a real provider is connected.
     *
     * @param string $keyword Keyword
     * @param string $competitor_url Competitor URL
     * @return int Position
     */
    private function check_competitor_position($keyword, $competitor_url) {
        return null;
    }
    
    /**
     * Detect SERP features for a keyword
     *
     * @param string $keyword Keyword to analyze
     * @return array|WP_Error SERP features or error
     */
    public function detect_serp_features($keyword) {
        if (empty($keyword)) {
            return new WP_Error('invalid_keyword', 'Keyword is required');
        }

        return new WP_Error(
            'aiseo_serp_unavailable',
            __('Search result features are not available. Connect a search results provider before requesting them.', 'seo-wordpress')
        );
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
        $location_filter = !empty($filters['location']) ? sanitize_text_field($filters['location']) : '';

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom rank tracking table queries using $wpdb->prepare().
        if ($post_id_filter > 0 && $location_filter !== '') {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT DISTINCT keyword,
                            (SELECT position FROM {$wpdb->prefix}aiseo_rank_tracking rt2
                             WHERE rt2.keyword = rt1.keyword AND rt2.post_id = %d
                             ORDER BY date DESC LIMIT 1) as current_position,
                            (SELECT date FROM {$wpdb->prefix}aiseo_rank_tracking rt3
                             WHERE rt3.keyword = rt1.keyword AND rt3.post_id = %d
                             ORDER BY date DESC LIMIT 1) as last_checked,
                            COUNT(*) as tracking_count
                     FROM {$wpdb->prefix}aiseo_rank_tracking rt1
                     WHERE post_id = %d AND location = %s
                     GROUP BY keyword
                     ORDER BY last_checked DESC",
                    $post_id_filter,
                    $post_id_filter,
                    $post_id_filter,
                    $location_filter
                ),
                ARRAY_A
            );
        } elseif ($post_id_filter > 0) {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT DISTINCT keyword,
                            (SELECT position FROM {$wpdb->prefix}aiseo_rank_tracking rt2
                             WHERE rt2.keyword = rt1.keyword AND rt2.post_id = %d
                             ORDER BY date DESC LIMIT 1) as current_position,
                            (SELECT date FROM {$wpdb->prefix}aiseo_rank_tracking rt3
                             WHERE rt3.keyword = rt1.keyword AND rt3.post_id = %d
                             ORDER BY date DESC LIMIT 1) as last_checked,
                            COUNT(*) as tracking_count
                     FROM {$wpdb->prefix}aiseo_rank_tracking rt1
                     WHERE post_id = %d
                     GROUP BY keyword
                     ORDER BY last_checked DESC",
                    $post_id_filter,
                    $post_id_filter,
                    $post_id_filter
                ),
                ARRAY_A
            );
        } elseif ($location_filter !== '') {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT DISTINCT keyword,
                            (SELECT position FROM {$wpdb->prefix}aiseo_rank_tracking rt2
                             WHERE rt2.keyword = rt1.keyword
                             ORDER BY date DESC LIMIT 1) as current_position,
                            (SELECT date FROM {$wpdb->prefix}aiseo_rank_tracking rt3
                             WHERE rt3.keyword = rt1.keyword
                             ORDER BY date DESC LIMIT 1) as last_checked,
                            COUNT(*) as tracking_count
                     FROM {$wpdb->prefix}aiseo_rank_tracking rt1
                     WHERE location = %s
                     GROUP BY keyword
                     ORDER BY last_checked DESC",
                    $location_filter
                ),
                ARRAY_A
            );
        } else {
            $results = $wpdb->get_results(
                "SELECT DISTINCT keyword,
                        (SELECT position FROM {$wpdb->prefix}aiseo_rank_tracking rt2
                         WHERE rt2.keyword = rt1.keyword
                         ORDER BY date DESC LIMIT 1) as current_position,
                        (SELECT date FROM {$wpdb->prefix}aiseo_rank_tracking rt3
                         WHERE rt3.keyword = rt1.keyword
                         ORDER BY date DESC LIMIT 1) as last_checked,
                        COUNT(*) as tracking_count
                 FROM {$wpdb->prefix}aiseo_rank_tracking rt1
                 GROUP BY keyword
                 ORDER BY last_checked DESC",
                ARRAY_A
            );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
        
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
        global $wpdb;
        $table_name = $wpdb->prefix . 'aiseo_rank_tracking';
        
        if (empty($keyword)) {
            return new WP_Error('invalid_keyword', 'Keyword is required');
        }

        if (!$this->table_exists()) {
            return false;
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

<?php
/**
 * AISEO 404 Monitor & Redirection Manager
 *
 * @package AISEO
 * @since 1.9.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * 404 Monitor & Redirection Manager Class
 */
class AISEO_Redirects {

    private $old_post_urls = array();
    private $old_term_urls = array();
    private $case_insensitive_lookup;
    private $sitemap_exact_paths = array();
    private $sitemap_regex_rules;
    private $sitemap_generation;

    /**
     * Apply stored redirects on the front end and record 404s.
     */
    public function init() {
        add_action('template_redirect', array($this, 'maybe_redirect'), 0);
        add_action('template_redirect', array($this, 'maybe_log_404'), 99);
        add_action('pre_post_update', array($this, 'remember_post_urls'), 10, 2);
        add_action('before_delete_post', array($this, 'remember_post_urls'));
        add_action('after_delete_post', array($this, 'finish_post_deletion'));
        add_action('transition_post_status', array($this, 'newly_published'), 10, 3);
        add_action('edit_terms', array($this, 'remember_term_urls'), 10, 2);
        add_action('pre_delete_term', array($this, 'remember_term_urls'), 10, 2);
        add_action('edited_term', array($this, 'finish_term_change'), 20, 3);
        add_action('delete_term', array($this, 'finish_term_change'), 20, 3);
        add_action('created_term', array($this, 'new_term'), 20, 3);
        add_action('post_updated', array($this, 'redirect_changed_slug'), 10, 3);
    }

    /**
     * Create or upgrade the redirect tables when an older install does not have them.
     */
    public function ensure_tables() {
        if (get_option('aiseo_db_version') === '4') {
            return;
        }
        if (function_exists('aiseo_create_tables')) {
            aiseo_create_tables();
        }
    }

    /**
     * Sync the autoloaded redirect count option with the redirects table.
     *
     * @return int Total redirect rows.
     */
    public function sync_redirects_count() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Syncs autoloaded count after redirect mutations.
        $count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_redirects");
        update_option('aiseo_redirects_count', $count, true);
        return $count;
    }

    /**
     * Return cached regex redirect rules.
     *
     * @return array
     */
    private function get_regex_redirects() {
        $cached = get_transient('aiseo_regex_redirects');
        if (is_array($cached)) {
            return $cached;
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in aiseo_regex_redirects transient below.
        $rows = $wpdb->get_results(
            "SELECT * FROM {$wpdb->prefix}aiseo_redirects WHERE is_regex = 1",
            ARRAY_A
        );
        $rows = is_array($rows) ? $rows : array();
        set_transient('aiseo_regex_redirects', $rows, DAY_IN_SECONDS);
        return $rows;
    }

    /**
     * Whether a 404 request path is static-asset or scanner noise that should be skipped.
     *
     * @param string $path Normalized request path.
     * @return bool
     */
    public static function should_ignore_404_path($path) {
        $lower = strtolower((string) $path);
        if ($lower === '' || $lower === '/') {
            return true;
        }
        if (preg_match('/\.(?:map|ico|png|jpe?g|gif|webp|svg|css|js|woff2?|ttf|eot|otf|php)$/i', $lower)) {
            return true;
        }
        if (preg_match('#/(?:\.env|\.git|wp-login\.php|xmlrpc\.php|apple-touch-icon)#i', $lower)) {
            return true;
        }
        return false;
    }

    /**
     * Path-only form of a redirect source, with a leading slash.
     *
     * @param string $url Path or URL.
     * @return string
     */
    public static function normalize_path($url) {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        $path = wp_parse_url($url, PHP_URL_PATH);
        if (!is_string($path) || $path === '') {
            $path = $url;
        }
        if ($path[0] !== '/') {
            $path = '/' . $path;
        }
        return $path === '/' ? '/' : untrailingslashit($path);
    }

    /**
     * Delimit a stored redirect pattern for preg_match.
     *
     * @param string $source Pattern.
     * @return string
     */
    public static function regex_pattern($source) {
        $source = (string) $source;
        if ($source === '') {
            return '';
        }
        return '~' . str_replace('~', '\~', $source) . '~';
    }

    /**
     * Allow a local path or an http(s) URL.
     *
     * @param string $target Target entered by an administrator.
     * @return string
     */
    public static function sanitize_target($target) {
        $target = trim((string) $target);
        if ($target === '') {
            return '';
        }
        if (preg_match('#^[a-z][a-z0-9+.-]*:#i', $target) && !preg_match('#^https?://#i', $target)) {
            return '';
        }
        if (strpos($target, '//') === 0) {
            return '';
        }
        if ($target[0] === '/') {
            return esc_url_raw($target);
        }
        return esc_url_raw($target);
    }

    /**
     * Redirect the current request when a rule matches.
     */
    public function maybe_redirect() {
        if (is_admin() || AISEO_Migration_Standby::active()) {
            return;
        }
        if (is_singular()) {
            $this->maybe_redirect_singular();
        }
        $redirect_count = get_option('aiseo_redirects_count', false);
        if ($redirect_count === false) {
            $this->ensure_tables();
            $redirect_count = $this->sync_redirects_count();
        }
        if (0 === (int) $redirect_count) {
            return;
        }
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '/';
        $path = self::normalize_path($requested);
        if ($path === '') {
            return;
        }
        $this->process_redirect($path, $requested);
    }

    /**
     * Per-post redirect from the editor Advanced tab.
     */
    public function maybe_redirect_singular() {
        if (is_preview()) {
            return;
        }
        $rule = self::resolve_post_redirect(get_queried_object_id());
        if (!$rule) {
            return;
        }
        if ($rule['status'] === 410) {
            $this->send_gone();
        }
        $target = wp_validate_redirect($rule['target'], '');
        if ($target !== '' && wp_safe_redirect($target, $rule['status'])) {
            exit;
        }
    }

    /**
     * Resolve a post's editor redirect without sending a response.
     *
     * @param int               $post_id   Post ID.
     * @param string|false|null $permalink Current permalink when already available.
     * @return array{status: int, target: string}|array
     */
    public static function resolve_post_redirect($post_id, $permalink = null) {
        if (!$post_id) {
            return array();
        }
        $type = get_post_meta($post_id, '_aiseo_redirect_type', true);
        if (!in_array($type, array('301', '302', '307', '308', '410'), true)) {
            return array();
        }
        if ($type === '410') {
            return array('status' => 410, 'target' => '');
        }
        $target = get_post_meta($post_id, '_aiseo_redirect_to', true);
        $target = is_string($target) ? self::sanitize_target($target) : '';
        if ($target === '') {
            return array();
        }
        if ($target[0] === '/') {
            $target = home_url($target);
        }
        if ($permalink === null) {
            $permalink = get_permalink($post_id);
        }
        if (is_string($permalink) && untrailingslashit($permalink) === untrailingslashit($target)) {
            return array();
        }
        return array('status' => (int) $type, 'target' => $target);
    }

    /**
     * Record a front-end 404 after redirects have had a chance to run.
     */
    public function maybe_log_404() {
        if (is_admin() || !is_404() || AISEO_Migration_Standby::active()) {
            return;
        }
        if (get_option('aiseo_enable_404_logging', '1') !== '1') {
            return;
        }
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = self::normalize_path($requested);
        if ($path !== '' && !self::should_ignore_404_path($path)) {
            $this->log_404_error($path);
        }
    }
    
    /**
     * Log 404 error
     *
     * @param string $url Requested URL
     * @param array $options Additional options
     * @return bool Success status
     */
    public function log_404_error($url, $options = []) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'aiseo_404_log';
        
        // Get request details
        $referrer = isset($_SERVER['HTTP_REFERER']) ? esc_url_raw(wp_unslash($_SERVER['HTTP_REFERER'])) : '';
        $user_agent = isset($_SERVER['HTTP_USER_AGENT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_USER_AGENT'])) : '';
        $ip_address = $this->get_client_ip();
        
        // Insert log entry
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared , WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, no WP equivalent
        $result = $wpdb->insert(
            $table_name,
            [
                'url' => esc_url_raw($url),
                'referrer' => $referrer,
                'user_agent' => $user_agent,
                'ip_address' => $ip_address,
                'timestamp' => current_time('mysql')
            ],
            ['%s', '%s', '%s', '%s', '%s']
        );
        
        return $result !== false;
    }
    
    /**
     * Get client IP address
     *
     * @return string IP address
     */
    private function get_client_ip() {
        $ip = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        if ($ip === '' || !filter_var($ip, FILTER_VALIDATE_IP)) {
            return '';
        }
        return substr(hash('sha256', $ip . wp_salt('auth')), 0, 45);
    }
    
    /**
     * Get 404 errors
     *
     * @param array $args Query arguments
     * @return array 404 errors
     */
    public function get_404_errors($args = []) {
        global $wpdb;
        
        $defaults = [
            'limit' => 100,
            'offset' => 0,
            'orderby' => 'timestamp',
            'order' => 'DESC',
            'date_from' => '',
            'date_to' => ''
        ];
        
        $args = wp_parse_args($args, $defaults);
        
        // Whitelist allowed orderby columns and order direction
        $allowed_orderby = array(
            'timestamp' => 'last_hit',
            'last_hit' => 'last_hit',
            'url' => 'url',
            'hits' => 'hits',
            'referrer' => 'referrer',
        );
        $orderby_key = is_string($args['orderby']) ? $args['orderby'] : 'timestamp';
        $orderby = isset($allowed_orderby[$orderby_key]) ? $allowed_orderby[$orderby_key] : 'last_hit';
        $order = strtoupper((string) $args['order']) === 'ASC' ? 'ASC' : 'DESC';
        $date_from = !empty($args['date_from']) ? sanitize_text_field($args['date_from']) : '';
        $date_to = !empty($args['date_to']) ? sanitize_text_field($args['date_to']) : '';
        $limit = absint($args['limit']);
        $offset = absint($args['offset']);
        
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom 404 table; $orderby/$order are strictly whitelisted above.
        if ($date_from !== '' && $date_to !== '') {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT url, COUNT(*) as hits, MAX(timestamp) as last_hit, MAX(referrer) AS referrer
                     FROM {$wpdb->prefix}aiseo_404_log
                     WHERE timestamp >= %s AND timestamp <= %s
                     GROUP BY url
                     ORDER BY {$orderby} {$order}
                     LIMIT %d OFFSET %d",
                    $date_from,
                    $date_to,
                    $limit,
                    $offset
                ),
                ARRAY_A
            );
        } elseif ($date_from !== '') {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT url, COUNT(*) as hits, MAX(timestamp) as last_hit, MAX(referrer) AS referrer
                     FROM {$wpdb->prefix}aiseo_404_log
                     WHERE timestamp >= %s
                     GROUP BY url
                     ORDER BY {$orderby} {$order}
                     LIMIT %d OFFSET %d",
                    $date_from,
                    $limit,
                    $offset
                ),
                ARRAY_A
            );
        } elseif ($date_to !== '') {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT url, COUNT(*) as hits, MAX(timestamp) as last_hit, MAX(referrer) AS referrer
                     FROM {$wpdb->prefix}aiseo_404_log
                     WHERE timestamp <= %s
                     GROUP BY url
                     ORDER BY {$orderby} {$order}
                     LIMIT %d OFFSET %d",
                    $date_to,
                    $limit,
                    $offset
                ),
                ARRAY_A
            );
        } else {
            $results = $wpdb->get_results(
                $wpdb->prepare(
                    "SELECT url, COUNT(*) as hits, MAX(timestamp) as last_hit, MAX(referrer) AS referrer
                     FROM {$wpdb->prefix}aiseo_404_log
                     GROUP BY url
                     ORDER BY {$orderby} {$order}
                     LIMIT %d OFFSET %d",
                    $limit,
                    $offset
                ),
                ARRAY_A
            );
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        $results = is_array($results) ? $results : array();

        return [
            'errors' => $results,
            'total' => count($results)
        ];
    }
    
    /**
     * Suggest redirect based on URL similarity
     *
     * @param string $url 404 URL
     * @return array|WP_Error Redirect suggestions
     */
    public function suggest_redirect($url) {
        // Get existing posts/pages
        $posts = get_posts([
            'post_type' => ['post', 'page'],
            'post_status' => 'publish',
            'posts_per_page' => 100,
            'orderby' => 'date',
            'order' => 'DESC'
        ]);
        
        if (empty($posts)) {
            return new WP_Error('no_posts', __('No published posts or pages found', 'seo-wordpress'));
        }
        
        // Extract slug from URL
        $url_slug = basename(wp_parse_url($url, PHP_URL_PATH));
        
        // Find similar URLs based on slug matching
        $matches = [];
        foreach ($posts as $post) {
            if (!AISEO_Agent_Discovery::is_post_publicly_exposable($post)) {
                continue;
            }
            $post_slug = $post->post_name;
            $post_url = AISEO_Meta::local_canonical_url($post);
            if ($post_url === '') {
                continue;
            }
            
            // Calculate similarity
            similar_text($url_slug, $post_slug, $percent);
            
            if ($percent > 30) { // At least 30% similar
                $matches[] = [
                    'url' => $post_url,
                    'title' => $post->post_title,
                    'slug' => $post_slug,
                    'similarity' => $percent
                ];
            }
        }
        
        // Sort by similarity
        usort($matches, function($a, $b) {
            return $b['similarity'] <=> $a['similarity'];
        });
        
        if (empty($matches)) {
            return new WP_Error('no_matches', __('No similar URLs found', 'seo-wordpress'));
        }
        
        // Build suggestion response
        $best_match = $matches[0];
        $alternatives = array_slice(array_column($matches, 'url'), 1, 3);
        
        return [
            'suggested_url' => $best_match['url'],
            'confidence' => $best_match['similarity'] > 70 ? 'high' : ($best_match['similarity'] > 50 ? 'medium' : 'low'),
            'reason' => sprintf(
                'URL slug "%s" is %.1f%% similar to "%s"',
                $url_slug,
                $best_match['similarity'],
                $best_match['slug']
            ),
            'alternatives' => $alternatives
        ];
    }
    
    /**
     * Parse AI response
     *
     * @param string $response AI response
     * @return array|false Parsed suggestion
     */
    private function parse_ai_response($response) {
        // Try to extract JSON from response
        if (preg_match('/\{[\s\S]*\}/', $response, $matches)) {
            $json = json_decode($matches[0], true);
            if (json_last_error() === JSON_ERROR_NONE) {
                return $json;
            }
        }
        
        return false;
    }

    /**
     * Send a stored redirect without using an unsanitised Location header.
     *
     * @param string $target Stored target.
     * @param int    $status HTTP status.
     */
    private function send_redirect($target, $status, $site_relative = true) {
        if (!in_array($status, array(301, 302, 307, 308, 410), true)) {
            $status = 301;
        }
        if ($status === 410) {
            $this->send_gone();
        }
        if (is_string($target) && isset($target[0]) && $target[0] === '/') {
            wp_safe_redirect($site_relative ? home_url($target) : $target, $status);
            return;
        }
        if (AISEO_Meta::is_site_url($target)) {
            wp_safe_redirect($target, $status);
            return;
        }
        if (!is_string($target) || !wp_http_validate_url($target)) {
            return;
        }
        $local = wp_validate_redirect($target, false);
        if ($local) {
            wp_safe_redirect($local, $status);
            return;
        }
        if (preg_match('#^https?://#i', $target)) {
            $target_host = wp_parse_url($target, PHP_URL_HOST);
            if (is_string($target_host) && $target_host !== '') {
                $allow_host = static function ($hosts) use ($target_host) {
                    $hosts[] = $target_host;
                    return $hosts;
                };
                add_filter('allowed_redirect_hosts', $allow_host);
                wp_safe_redirect(esc_url_raw($target), $status);
                remove_filter('allowed_redirect_hosts', $allow_host);
            }
        }
    }

    /** Return Gone with the theme's missing-content template when one is available. */
    private function send_gone() {
        $GLOBALS['wp_query']->set_404();
        status_header(410);
        nocache_headers();
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if ($method !== 'head') {
            $template = get_query_template('404');
            if (is_string($template) && $template !== '' && is_readable($template)) {
                include $template;
            } else {
                echo '<main><h1>' . esc_html__('Content removed', 'seo-wordpress') . '</h1><p>'
                    . esc_html__('This address is no longer available.', 'seo-wordpress') . '</p></main>';
            }
        }
        exit;
    }

    /** Capture hierarchical addresses while the old parent and slug still resolve. */
    public function remember_post_urls($id, $changes = null) {
        $post = get_post($id);
        if (!$post || $post->post_status !== 'publish' || $post->post_password !== '' || !is_post_type_viewable($post->post_type) || $post->post_type === 'attachment') {
            return;
        }
        $urls = array($id => get_permalink($post));
        $hierarchy_changes = $changes === null || $post->post_name !== ($changes['post_name'] ?? $post->post_name)
            || $post->post_parent !== (int) ($changes['post_parent'] ?? $post->post_parent);
        if ($hierarchy_changes && is_post_type_hierarchical($post->post_type)) {
            $children = get_pages(array('post_type' => $post->post_type, 'child_of' => $id, 'post_status' => 'publish'));
            foreach ($children as $child) {
                if ($child->post_password === '') {
                    $urls[$child->ID] = get_permalink($child);
                }
            }
        }
        $this->old_post_urls[$id] = $urls;
    }

    public function redirect_changed_slug($id, $after, $before) {
        if ($after->post_status === 'publish' && $before->post_status === 'publish' && $before->post_password !== '' && $after->post_password === '') {
            $this->newly_published('publish', 'private', $after);
        }
        $this->finish_post_change($id);
    }

    public function finish_post_change($id) {
        $urls = $this->old_post_urls[$id] ?? array();
        unset($this->old_post_urls[$id]);
        foreach ($urls as $post_id => $url) {
            $post = get_post($post_id);
            if (!$post || ($post->post_status === 'publish' && $post->post_password === '')) {
                $this->record_move('post-' . $post_id, $url, $post ? get_permalink($post) : '');
            }
        }
    }

    /** Permanent deletion retires established routes, including those from earlier slug changes. */
    public function finish_post_deletion($id) {
        if (!isset($this->old_post_urls[$id][$id]) && get_option('aiseo_redirects_count')) {
            $this->update_managed_redirects('post-' . $id, '', '410');
        }
        $this->finish_post_change($id);
    }

    public function newly_published($new, $old, $post) {
        if ($new === 'publish' && $old !== 'publish' && $post->post_password === '' && $post->post_type !== 'attachment' && is_post_type_viewable($post->post_type)) {
            $this->record_move('post-' . $post->ID, '', get_permalink($post));
        }
    }

    public function remember_term_urls($id, $taxonomy) {
        $type = get_taxonomy($taxonomy);
        if (!$type || !is_taxonomy_viewable($type)) {
            return;
        }
        $children = $type->hierarchical ? get_term_children($id, $taxonomy) : array();
        $urls = array();
        foreach (array_merge(array($id), is_array($children) ? $children : array()) as $child) {
            $urls[$child] = get_term_link((int) $child, $taxonomy);
        }
        $this->old_term_urls[$taxonomy][$id] = $urls;
    }

    public function finish_term_change($id, $tt_id, $taxonomy) {
        $urls = $this->old_term_urls[$taxonomy][$id] ?? array();
        unset($this->old_term_urls[$taxonomy][$id]);
        foreach ($urls as $child => $old) {
            $new = get_term_link((int) $child, $taxonomy);
            $this->record_move('term-' . $child, $old, is_wp_error($new) ? '' : $new);
        }
    }

    public function new_term($id, $tt_id, $taxonomy) {
        if (is_taxonomy_viewable($taxonomy)) {
            $this->record_move('term-' . $id, '', get_term_link((int) $id, $taxonomy));
        }
    }

    /** Only change rules generated for this object. An empty owner identifies an administrator's rule. */
    private function record_move($owner, $old, $new) {
        global $wpdb;
        if ($old === $new || !get_option('permalink_structure')) {
            return;
        }
        // A query-only address has no distinct path in the redirects table.
        $home_path = self::normalize_path(home_url('/'));
        $old_path = AISEO_Meta::is_site_url($old) && !wp_parse_url($old, PHP_URL_QUERY) ? self::normalize_path($old) : '';
        $new_path = AISEO_Meta::is_site_url($new) && !wp_parse_url($new, PHP_URL_QUERY) ? self::normalize_path($new) : '';
        if ($old_path === $new_path || ($new !== '' && $new_path === '')) {
            return;
        }
        $this->ensure_tables();
        if ($new_path !== '') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A republished or reclaimed address must be reachable.
            $removed = $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s AND managed_object <> ''", $new_path));
            if ($removed) {
                $this->sync_redirects_count();
                $this->invalidate_rule_caches();
            }
        }
        $kind = $new_path !== '' ? '301' : '410';
        $this->update_managed_redirects($owner, $new, $kind);
        if ($old_path !== '' && $old_path !== $home_path && $old_path !== '/') {
            $this->insert_redirect($old_path, $new, $kind, array(), $owner);
        }
    }

    private function update_managed_redirects($owner, $target, $type) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Keep the owner's historical routes in sync.
        $changed = $wpdb->update($wpdb->prefix . 'aiseo_redirects', array('target_url' => $target, 'redirect_type' => $type), array('managed_object' => $owner));
        if ($changed) {
            $this->invalidate_rule_caches();
        }
    }

    /**
     * Create redirect
     *
     * @param string $source Source URL
     * @param string $target Target URL
     * @param string $type Redirect type (301, 302, 307)
     * @param array $options Additional options
     * @return int|WP_Error Redirect ID or error
     */
    public function create_redirect($source, $target, $type = '301', $options = []) {
        return $this->insert_redirect($source, $target, $type, $options, '');
    }

    /** Preview a translated migration rule without creating tables or writing rows. */
    public function preview_migration_rule($rule) {
        $validated = $this->validated_redirect($rule[0], $rule[1], $rule[2], $rule[3]);
        if (is_wp_error($validated)) {
            return $validated;
        }
        if ($this->existing_source($validated[0])) {
            return new WP_Error('redirect_exists', __('Redirect already exists for this URL', 'seo-wordpress'));
        }
        return $validated;
    }

    /** Validate the same values for preview, file import, and database insertion. */
    private function validated_redirect($source, $target, $type, $options) {
        if (!in_array($type, array('301', '302', '307', '308', '410'), true)) {
            return new WP_Error('invalid_type', __('Invalid redirect type', 'seo-wordpress'));
        }
        $is_regex = !empty($options['is_regex']);
        if ($is_regex) {
            $source = trim((string) $source);
            if ($source === '' || strlen($source) > 200) {
                return new WP_Error('invalid_regex', __('Regular expression must be 1 to 200 characters', 'seo-wordpress'));
            }
            // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Invalid user patterns return a validation error.
            if (@preg_match(self::regex_pattern($source), '') === false) {
                return new WP_Error('invalid_regex', __('Invalid regular expression', 'seo-wordpress'));
            }
        } else {
            $source = self::normalize_path($source);
        }
        $target = ($type === '410') ? '' : self::sanitize_target($target);
        if ($source === '' || ($type !== '410' && ($target === '' || (!$is_regex && $source === self::normalize_path($target))))) {
            return new WP_Error('invalid_urls', __('Source and target URLs are required', 'seo-wordpress'));
        }
        return array($source, $target);
    }

    /** Use the same indexed and collated lookup in preview and apply. */
    private function existing_source($source) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirects table lookup.
        return $wpdb->get_var($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s LIMIT 1",
            $source
        ));
    }

    private function insert_redirect($source, $target, $type, $options, $owner) {
        $validated = $this->validated_redirect($source, $target, $type, $options);
        if (is_wp_error($validated)) {
            return $validated;
        }
        list($source, $target) = $validated;
        $is_regex = !empty($options['is_regex']);
        $source_match = $options['source_match'] ?? array();

        $this->ensure_tables();
        if ($source_match && get_option('aiseo_db_version') !== '4') {
            return new WP_Error('db_upgrade', __('The database update is required to preserve this matching rule.', 'seo-wordpress'));
        }
        $data = [
                'source_url' => $source,
                'target_url' => $target,
                'redirect_type' => $type,
                'managed_object' => $owner,
                'is_regex' => $is_regex ? 1 : 0,
                'hits' => 0,
                'created_at' => current_time('mysql')
        ];
        $formats = ['%s', '%s', '%s', '%s', '%d', '%d', '%s'];
        if ($source_match) {
            $data['source_match'] = wp_json_encode($source_match, JSON_UNESCAPED_SLASHES);
            $formats[] = '%s';
        }
        $insert_id = $this->store_redirect_row($source, $data, $formats);
        if (is_wp_error($insert_id)) {
            return $insert_id;
        }
        if (!$is_regex && $owner === '') {
            do_action('aiseo_redirect_created', $source);
        }
        $this->sync_redirects_count();
        $this->invalidate_rule_caches();
        
        return $insert_id;
    }
    
    /** Serialize the indexed duplicate check and insert for every redirect writer. */
    private function store_redirect_row($source, $data, $formats) {
        require_once __DIR__ . '/class-aiseo-migration-write-lock.php';
        $id = AISEO_Migration_Write_Lock::run('redirect-insert', function () use ($source, $data, $formats) {
            global $wpdb;

            if ($this->existing_source($source)) {
                return new WP_Error('redirect_exists', __('Redirect already exists for this URL', 'seo-wordpress'));
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom redirect table.
            $inserted = $wpdb->insert($wpdb->prefix . 'aiseo_redirects', $data, $formats);
            if ($inserted === false) {
                return new WP_Error('db_error', __('Failed to create redirect', 'seo-wordpress'));
            }
            return $wpdb->insert_id;
        });
        return $id ?? new WP_Error('redirect_busy', __('Another request is saving a redirect. Try again.', 'seo-wordpress'));
    }

    /**
     * Get redirects
     *
     * @param array $args Query arguments
     * @return array Redirects
     */
    public function get_redirects($args = []) {
        global $wpdb;
        
        $defaults = [
            'limit' => 100,
            'offset' => 0,
            'search' => '',
            'orderby' => 'created_at',
            'order' => 'DESC'
        ];
        
        $args = wp_parse_args($args, $defaults);
        
        $search = is_string($args['search']) ? trim($args['search']) : '';
        $contains = '%' . $wpdb->esc_like($search) . '%';

        // Whitelist allowed orderby columns and order direction
        $allowed_orderby = array( 'created_at', 'source_url', 'target_url', 'hits', 'redirect_type' );
        $orderby = in_array( $args['orderby'], $allowed_orderby, true ) ? $args['orderby'] : 'created_at';
        $order = strtoupper( (string) $args['order'] ) === 'ASC' ? 'ASC' : 'DESC';
        
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Custom redirects table; $orderby/$order are strictly whitelisted above.
        $results = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT * FROM {$wpdb->prefix}aiseo_redirects
                 WHERE (%s = '' OR source_url LIKE %s OR target_url LIKE %s)
                 ORDER BY {$orderby} {$order}, id {$order}
                 LIMIT %d OFFSET %d",
                $search, $contains, $contains,
                absint($args['limit']),
                absint($args['offset'])
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter
        
        $results = is_array($results) ? $results : array();

        return [
            'redirects' => $results,
            'total' => count($results)
        ];
    }
    
    /**
     * Delete redirect
     *
     * @param int $redirect_id Redirect ID
     * @return bool Success status
     */
    public function delete_redirect($redirect_id) {
        global $wpdb;
        
        $table_name = $wpdb->prefix . 'aiseo_redirects';
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared , WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Custom table, no WP equivalent
        $result = $wpdb->delete(
            $table_name,
            ['id' => absint($redirect_id)],
            ['%d']
        );

        if ($result > 0) {
            $this->sync_redirects_count();
            $this->invalidate_rule_caches();
        }
        
        return $result > 0;
    }
    
    /**
     * Read Praison or vendor CSV, or a native Redirection JSON export.
     *
     * @param string $contents Uploaded file contents.
     * @return array Import results.
     */
    public function import_redirect_file($contents, $format = 'auto') {
        $contents = ltrim((string) preg_replace('/^\xEF\xBB\xBF/', '', $contents));
        if (substr($contents, 0, 1) !== '{') {
            return $this->bulk_import_redirects($contents, $format);
        }
        $data = json_decode($contents, true);
        if (!is_array($data['redirects'] ?? null)) {
            return array(
                'imported' => 0,
                'total_lines' => 0,
                'errors' => array(__('This JSON file does not contain a Redirection redirects export.', 'seo-wordpress')),
            );
        }

        $groups = array_column((array) ($data['groups'] ?? array()), null, 'id');
        $result = array('imported' => 0, 'total_lines' => count($data['redirects']), 'errors' => array());
        foreach (array_values($data['redirects']) as $index => $row) {
            $values = $this->redirection_import_rule($row, $groups);
            $imported = is_wp_error($values) ? $values : $this->create_redirect($values[0], $values[1], $values[2], $values[3]);
            if (is_wp_error($imported)) {
                $result['errors'][] = sprintf(
                    /* translators: 1: rule number in the export, 2: reason it was skipped. */
                    __('Rule %1$d: %2$s', 'seo-wordpress'),
                    $index + 1,
                    $imported->get_error_message()
                );
            } else {
                $result['imported']++;
            }
        }
        return $result;
    }

    /** Translate active, unconditional path redirects and leave other rules for review. */
    public function redirection_import_rule($row, $groups, $native = false) {
        if (!is_array($row)) {
            return new WP_Error('invalid_rule', __('Invalid redirect record.', 'seo-wordpress'));
        }
        $group_id = absint($row['group_id'] ?? 0);
        $group = $groups[$group_id] ?? array();
        $flags = $row['match_data']['source'] ?? array();
        $group_enabled = $group_id === 0 || ($group['enabled'] ?? (($group['status'] ?? '') === 'enabled')) === true;
        if (($row['enabled'] ?? false) !== true || !$group_enabled || (isset($group['status']) && $group['status'] !== 'enabled')
            || absint($group['module_id'] ?? 1) !== 1) {
            return new WP_Error('inactive_rule', __('The redirect is disabled, its group is missing, or its group uses a different redirect module.', 'seo-wordpress'));
        }
        if (!is_array($flags) || ($row['match_type'] ?? '') !== 'url'
            || !empty($row['match_data']['options'])
            || !in_array($flags['flag_query'] ?? 'exact', array('exact', 'ignore'), true)) {
            return new WP_Error('complex_rule', __('The redirect uses a regular expression or matching condition that needs manual review.', 'seo-wordpress'));
        }
        foreach (array('flag_case', 'flag_trailing', 'flag_regex') as $flag) {
            if (isset($flags[$flag]) && !is_bool($flags[$flag])) {
                return new WP_Error('invalid_rule', __('A source matching flag is invalid.', 'seo-wordpress'));
            }
        }
        $type = (string) absint($row['action_code'] ?? 0);
        $action = $row['action_type'] ?? '';
        $target = $row['action_data']['url'] ?? $row['action_data'] ?? '';
        if ($action === 'error' && $type === '410') {
            $target = '';
        } elseif ($action !== 'url' || !in_array($type, array('301', '302', '307', '308'), true) || !is_string($target)) {
            return new WP_Error('invalid_action', __('This action or status code needs manual review.', 'seo-wordpress'));
        }
        $source = $row['url'] ?? '';
        if (!empty($row['regex']) || !empty($flags['flag_regex'])) {
            return $this->imported_literal_regex($source, $target, $type, $flags['flag_case'] ?? false);
        }
        $query_mode = $flags['flag_query'] ?? 'exact';
        if ($native || (is_string($source) && strpos($source, '?') !== false)) {
            $query_mode = 'redirection-' . $query_mode;
        }
        return $this->imported_path_rule($source, $target, $type, $query_mode, $flags['flag_case'] ?? false, $flags['flag_trailing'] ?? false, true);
    }

    /**
     * Bulk import redirects from CSV
     *
     * @param string $csv_data CSV data
     * @return array Import results
     */
    public function bulk_import_redirects($csv_data, $format = 'auto') {
        $result = array('imported' => 0, 'errors' => array(), 'total_lines' => 0);
        if (!in_array($format, array('auto', 'seopress'), true)) {
            $result['errors'][] = __('Unknown redirect file format.', 'seo-wordpress');
            return $result;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fopen -- Parse quoted and multiline CSV fields in an in-memory stream.
        $stream = fopen('php://memory', 'r+');
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fwrite -- In-memory CSV data only.
        fwrite($stream, ltrim((string) preg_replace('/^\xEF\xBB\xBF/', '', $csv_data)));
        rewind($stream);
        $first_line = fgets($stream);
        $separator = $format === 'seopress' && is_string($first_line) && count(str_getcsv($first_line, ';', '"', '\\')) >= 5 ? ';' : ',';
        rewind($stream);
        $first = fgetcsv($stream, 0, $separator, '"', '\\');
        if (!is_array($first)) {
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory CSV stream.
            fclose($stream);
            return $result;
        }
        $header = array_map('strtolower', array_map('trim', $first));
        if ($format === 'auto') {
            $praison_headers = array(
                array('source url', 'target url'), array('source url', 'target url', 'type'),
                array('source', 'target', 'type'), array('source_url', 'target_url', 'type'),
                array('source url', 'target url', 'type', 'hits', 'created'),
                array('source url', 'target url', 'type', 'hits', 'created', 'regex', 'source match'),
            );
            $rankmath_required = array('source', 'destination', 'matching', 'status');
            $rankmath_columns = array_merge($rankmath_required, array('id', 'type', 'category', 'ignore'));
            if (in_array($header, $praison_headers, true)) {
                $format = 'praison';
            } elseif ($header === array('origin', 'target', 'type', 'format')) {
                $format = 'yoast';
            } elseif (count(array_unique($header)) === count($header)
                && !array_diff($rankmath_required, $header) && !array_diff($header, $rankmath_columns)) {
                $format = 'rankmath';
            } elseif (array_intersect($header, array('source', 'source url', 'source_url', 'origin', 'matching', 'destination'))) {
                // An unknown vendor header must not be interpreted as unheaded rows.
                // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory CSV stream.
                fclose($stream);
                $result['errors'][] = __('The CSV headers do not match a supported format.', 'seo-wordpress');
                return $result;
            }
        }
        if ($format === 'auto' || $format === 'seopress') {
            rewind($stream);
        }
        while (($row = fgetcsv($stream, 0, $separator, '"', '\\')) !== false) {
            if (!array_filter($row, static function ($cell) { return trim((string) $cell) !== ''; })) {
                continue;
            }
            $result['total_lines']++;
            $values = $this->csv_redirect_rule(array_map('trim', $row), $format, $header);
            $created = is_wp_error($values) ? $values : $this->create_redirect($values[0], $values[1], $values[2], $values[3]);
            if (is_wp_error($created)) {
                $result['errors'][] = sprintf(
                    /* translators: 1: CSV record number, 2: reason it was skipped. */
                    __('Record %1$d: %2$s', 'seo-wordpress'),
                    $result['total_lines'],
                    $created->get_error_message()
                );
            } else {
                $result['imported']++;
            }
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_fclose -- In-memory CSV stream.
        fclose($stream);
        return $result;
    }

    /** Map supported rules from known formats without dropping matching options. */
    private function csv_redirect_rule($row, $format, $header) {
        $unsupported = new WP_Error('unsupported_row', __('The record is disabled, uses unsupported matching, or has an unrecognized format.', 'seo-wordpress'));
        if ($format === 'rankmath') {
            if (count($row) !== count($header)) {
                return $unsupported;
            }
            $row = array_combine($header, $row);
            if ($row['status'] !== 'active' || $row['matching'] !== 'exact' || strtoupper($row['destination']) === 'DELETE'
                || !in_array($row['ignore'] ?? '', array('', 'case'), true)) {
                return $unsupported;
            }
            $source = $row['source'];
            if ($source !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:|^//#i', $source)) {
                $source = wp_parse_url(home_url('/'), PHP_URL_PATH) . ltrim($source, '/');
            }
            return $this->imported_path_rule($source, $row['destination'], ($row['type'] ?? '') ?: '301', 'rankmath-pass', ($row['ignore'] ?? '') === 'case', true, true);
        }
        if ($format === 'yoast') {
            if (count($row) !== 4) {
                return $unsupported;
            }
            if ($row[3] === 'regex' || ($row[3] === 'plain' && strpos($row[0], '?') !== false)) {
                return $this->yoast_import_rule($row[0], $row[1], $row[2], $row[3]);
            }
            return $row[3] === 'plain' ? $this->imported_path_rule($row[0], $row[1], $row[2], 'exact', false, false) : $unsupported;
        }
        if ($format === 'seopress') {
            $modes = array('exact_match' => 'exact', 'without_param' => 'ignore', 'with_ignored_param' => 'pass');
            if (count($row) !== 9 || $row[3] !== 'yes' || !isset($modes[$row[4]]) || $row[7] !== '' || $row[8] !== 'both') {
                return $unsupported;
            }
            $source = $row[0] !== '' && $row[0][0] !== '/' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $row[0])
                ? wp_parse_url(home_url('/'), PHP_URL_PATH) . $row[0]
                : $row[0];
            return $this->imported_path_rule($source, $row[1], $row[2], $modes[$row[4]], false, false);
        }
        if (count($row) < 2 || ($format === 'auto' && count($row) > 3) || ($format === 'praison' && count($row) > count($header))) {
            return $unsupported;
        }
        $options = array();
        if ($format === 'praison') {
            $constraint = array_search('source match', $header, true);
            $regex = array_search('regex', $header, true);
            if ($constraint !== false && !empty($row[$constraint])) {
                $match = json_decode($row[$constraint], true);
                if (!is_array($match) || !isset($match['path'], $match['query'], $match['ignore_case'], $match['ignore_slash'])
                    || !is_string($match['path']) || !is_bool($match['ignore_case']) || !is_bool($match['ignore_slash'])
                    || (isset($match['decode_path']) && !is_bool($match['decode_path']))
                    || !empty($row[$regex])
                    || self::normalize_path($match['path']) !== self::normalize_path($row[0])) {
                    return $unsupported;
                }
                if (isset($match['source_query']) && !is_string($match['source_query'])) {
                    return $unsupported;
                }
                $source = $match['path'] . (empty($match['source_query']) ? '' : '?' . $match['source_query']);
                return $this->imported_path_rule($source, $row[1], $row[2], $match['query'], $match['ignore_case'], $match['ignore_slash'], $match['decode_path'] ?? false);
            }
            $options['is_regex'] = $regex !== false && ($row[$regex] ?? '') === '1';
        }
        return array($row[0], $row[1], $row[2] ?? '301', $options);
    }

    /** Translate Yoast's saved current or legacy option format. */
    public function yoast_import_rule($source, $target, $type, $format) {
        if (!is_string($source) || !is_string($target) || !is_scalar($type)) {
            return new WP_Error('invalid_rule', __('Invalid redirect record.', 'seo-wordpress'));
        }
        if ($target !== '' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $target) && strpos($target, '//') !== 0) {
            $target_path = wp_parse_url($target, PHP_URL_PATH);
            if (is_string($target_path) && $target_path !== '' && $target_path !== '/'
                && strpos($target, '?') === false && strpos($target, '#') === false
                && substr((string) get_option('permalink_structure'), -1) === '/'
                && strpos($target_path, '.') === false) {
                $target = trailingslashit($target);
            }
            $target = $this->yoast_site_path($target, true);
        }
        if ($format === 'regex') {
            $home_path = wp_parse_url(home_url('/'), PHP_URL_PATH);
            if (is_string($home_path) && trim($home_path, '/') !== '') {
                return new WP_Error('regex_subsite', __('Review this Yoast regular expression on a site in a subdirectory.', 'seo-wordpress'));
            }
            return $this->imported_literal_regex($source, $target, (string) $type, false);
        }
        if ($format !== 'plain' || $source === '' || strpos($source, '//') === 0) {
            return new WP_Error('invalid_rule', __('Invalid redirect record.', 'seo-wordpress'));
        }
        if (!preg_match('#^[a-z][a-z0-9+.-]*:#i', $source)) {
            $source = $this->yoast_site_path($source);
        }
        $ignore_slash = strpos($source, '?') === false;
        return $this->imported_path_rule($source, $target, (string) $type, 'yoast-exact', false, $ignore_slash, true);
    }

    /** Group Yoast rules that compete for a single indexed Praison path. */
    public function yoast_import_path_key($source, $format) {
        if (!is_string($source) || $source === '') {
            return '';
        }
        if ($format === 'regex') {
            $match = self::literal_regex_path($source);
            $source = $match[1] ?? '';
        } elseif ($format === 'plain' && !preg_match('#^[a-z][a-z0-9+.-]*:#i', $source)) {
            $source = $this->yoast_site_path($source);
        }
        return self::lower_imported_path(self::normalize_path(rawurldecode($source)));
    }

    /** Resolve a Yoast site-relative URL against the current site's path. */
    private function yoast_site_path($url, $is_target = false) {
        $home_path = '/' . trim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        $path = '/' . ltrim($url, '/');
        if ($home_path === '/' || ($is_target && ($path === $home_path || strpos($path, $home_path . '/') === 0
            || strpos($path, $home_path . '?') === 0 || strpos($path, $home_path . '#') === 0))) {
            return $path;
        }
        return $home_path . $path;
    }

    /** An anchored literal regular expression maps to the indexed exact matcher. */
    private function imported_literal_regex($source, $target, $type, $ignore_case) {
        $match = self::literal_regex_path($source);
        if (!$match || !is_string($target) || strpbrk($target, '$' . chr(92)) !== false) {
            return new WP_Error('complex_rule', __('This regular expression has dynamic matching or a dynamic destination and needs manual review.', 'seo-wordpress'));
        }
        return $this->imported_path_rule($match[1], $target, $type, 'exact', $ignore_case, !empty($match[2]), true);
    }

    private static function literal_regex_path($source) {
        return is_string($source) && preg_match('#\A\^(/[a-zA-Z0-9_/-]*)(/\?)?\$\z#D', $source, $match)
            ? $match : null;
    }

    /** Restrict migration to paths that can use the unchanged indexed lookup. */
    private function imported_path_rule($source, $target, $type, $query_mode, $ignore_case, $ignore_slash, $decode_path = false) {
        $source = is_string($source) ? self::encode_unicode_url($source) : '';
        $external = preg_match('#^[a-z][a-z0-9+.-]*:#i', $source);
        if ($external && !AISEO_Meta::is_site_url($source)) {
            return new WP_Error('invalid_source', __('The source must be on this site.', 'seo-wordpress'));
        }
        $url = wp_parse_url($source);
        $path = isset($url['path']) && $url['path'] !== '' ? '/' . ltrim($url['path'], '/') : ($external ? '/' : '');
        $native_query = in_array($query_mode, array('yoast-exact', 'redirection-exact', 'redirection-ignore'), true);
        $source_query = $url['query'] ?? '';
        if ($native_query && $decode_path) {
            $path = $query_mode === 'yoast-exact' ? rawurldecode($path) : urldecode($path);
        }
        $path = self::imported_matching_path($path, !$decode_path);
        if (strpos($source, '//') === 0
            || (isset($url['query']) && (!$native_query || self::migration_query_pairs($source_query) === null))
            || isset($url['fragment']) || isset($url['user']) || isset($url['pass'])
            || $path === '' || strlen($path) > 500
            || (!$native_query && !in_array($query_mode, array('exact', 'ignore', 'pass', 'rankmath-pass'), true))) {
            return new WP_Error('invalid_source', __('This source path or query matching needs manual review.', 'seo-wordpress'));
        }
        if ($type !== '410' && (!is_string($target) || strlen($target) > 500 || trim($target) !== $target
            || (!preg_match('#^https?://#i', $target) && strpos($target, '/') !== 0)
            || (in_array($query_mode, array('pass', 'rankmath-pass'), true) && strpos($target, '#') !== false))) {
            return new WP_Error('invalid_target', __('This destination or its query forwarding needs manual review.', 'seo-wordpress'));
        }
        if ($type !== '410' && ($target[0] === '/' || AISEO_Meta::is_site_url($target))) {
            $target_path = self::imported_matching_path(self::normalize_path(self::encode_unicode_url($target)), !$decode_path);
            $source_path = self::normalize_path($path);
            if ($target_path !== '' && ($ignore_case ? strcasecmp($source_path, $target_path) === 0 : $source_path === $target_path)) {
                return new WP_Error('redirect_loop', __('The destination matches the source.', 'seo-wordpress'));
            }
        }
        if ($ignore_case && !$this->has_case_insensitive_source_lookup()) {
            return new WP_Error('source_collation', __('This database uses a case-sensitive redirect lookup. Review this case-insensitive rule manually.', 'seo-wordpress'));
        }
        $source_match = array(
            'path' => $path,
            'query' => $query_mode,
            'ignore_case' => $ignore_case,
            'ignore_slash' => $ignore_slash,
            'decode_path' => $decode_path,
        );
        if ($source_query !== '') {
            $source_match['source_query'] = $source_query;
        }
        if (strlen(wp_json_encode($source_match, JSON_UNESCAPED_SLASHES)) > 650) {
            return new WP_Error('invalid_source', __('The source matching rule is too long to preserve.', 'seo-wordpress'));
        }
        return array($path, $target, $type, array('source_match' => $source_match));
    }

    /** Map explicit scalar source parameters without reinterpreting complex keys or overlapping values. */
    private static function migration_query_pairs($query) {
        if (!is_string($query) || strlen($query) > 250 || !preg_match('/\A(?:[a-zA-Z0-9_-]+=[a-zA-Z0-9_.~-]*(?:&[a-zA-Z0-9_-]+=[a-zA-Z0-9_.~-]*)*)?\z/D', $query)) {
            return null;
        }
        if ($query === '') {
            return array();
        }
        $pairs = array();
        foreach (explode('&', $query) as $pair) {
            list($name, $value) = explode('=', $pair, 2);
            if (array_key_exists($name, $pairs)) {
                return null;
            }
            $pairs[$name] = $value;
        }
        return $pairs;
    }

    /** Encode non-ASCII bytes before PHP URL parsing can replace them with underscores. */
    private static function encode_unicode_url($url) {
        return preg_replace_callback('/[^\x00-\x7f]+/', static function ($match) {
            return rawurlencode($match[0]);
        }, $url);
    }

    /**
     * Normalize percent-encoded UTF-8 bytes without decoding delimiters.
     * Vendors that match decoded paths keep their decoded database keys.
     */
    private static function imported_matching_path($path, $encoded) {
        $path = preg_replace_callback('/(?:%[89a-f][0-9a-f])+/i', static function ($match) {
            return rawurldecode($match[0]);
        }, $path);
        if ($encoded) {
            $path = str_ireplace('%20', ' ', $path);
        }
        if (!preg_match('#^/(?:[A-Za-z0-9._/!~@+ -]|(?=[^\x00-\x7f])[\p{L}\p{M}\p{N}\p{S}\p{P}])*$#uD', $path)
            || preg_match('#//|/\.{1,2}(?:/|$)#', $path)) {
            return '';
        }
        if ($encoded) {
            $path = self::encode_unicode_url(str_replace(' ', '%20', $path));
        }
        return $path;
    }

    /** An indexed database lookup must include all case variants before PHP checks the source. */
    private function has_case_insensitive_source_lookup() {
        global $wpdb;
        if ($this->case_insensitive_lookup === null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Inspect the custom redirect table once during a file import.
            $column = $wpdb->get_row("SHOW FULL COLUMNS FROM {$wpdb->prefix}aiseo_redirects LIKE 'source_url'", ARRAY_A);
            $this->case_insensitive_lookup = substr($column['Collation'] ?? '', -3) === '_ci';
        }
        return $this->case_insensitive_lookup;
    }
    
    /**
     * Export redirects to CSV
     *
     * @return string CSV data
     */
    public function export_redirects() {
        $redirects = $this->get_redirects(['limit' => 9999]);
        
        $csv = "Source URL,Target URL,Type,Hits,Created,Regex,Source Match\n";
        
        foreach ($redirects['redirects'] as $redirect) {
            $csv .= implode(',', array(
                AISEO_Helpers::escape_csv_cell(isset($redirect['source_url']) ? $redirect['source_url'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($redirect['target_url']) ? $redirect['target_url'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($redirect['redirect_type']) ? $redirect['redirect_type'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($redirect['hits']) ? (int) $redirect['hits'] : 0),
                AISEO_Helpers::escape_csv_cell(isset($redirect['created_at']) ? $redirect['created_at'] : ''),
                AISEO_Helpers::escape_csv_cell($redirect['is_regex'] ?? '0'),
                AISEO_Helpers::escape_csv_cell($redirect['source_match'] ?? ''),
            )) . "\n";
        }
        
        return $csv;
    }
    
    /**
     * Process redirect
     *
     * @param string $requested_url Normalized lookup path.
     * @param string $original_url Unnormalized request URI, including query and trailing slash.
     * @return bool Whether redirect was processed
     */
    public function process_redirect($requested_url, $original_url = '') {
        $redirect_count = get_option('aiseo_redirects_count', false);
        if ($redirect_count === false) {
            $this->ensure_tables();
            $redirect_count = $this->sync_redirects_count();
        }
        if (0 === (int) $redirect_count) {
            return false;
        }

        $request = $original_url !== '' ? $original_url : $requested_url;
        $redirect = $this->matching_redirect($requested_url, $request);
        if (!$redirect) {
            return false;
        }
        $redirect = $this->active_redirect($redirect, $requested_url, is_preview());
        if (!$redirect) {
            return false;
        }

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Record a served redirect in the custom table.
        $wpdb->update(
            $wpdb->prefix . 'aiseo_redirects',
            array('hits' => $redirect['hits'] + 1),
            array('id' => $redirect['id']),
            array('%d'),
            array('%d')
        );
        $this->send_redirect($redirect['target_url'], (int) $redirect['redirect_type'], empty($redirect['source_match']));
        exit;
    }

    /** Resolve the same rule as a public request without issuing headers or updating hits. */
    public function permanent_sitemap_redirect($url) {
        if (!$this->has_sitemap_redirects()) {
            return false;
        }
        $request = self::sitemap_request_uri($url);
        if ($request === '') {
            return false;
        }
        $path = self::normalize_path($request);
        $rule = $this->matching_redirect($path, $request, true);
        return $rule && in_array((int) $rule['redirect_type'], array(301, 308, 410), true)
            && (bool) $this->active_redirect($rule, $path, false);
    }

    /** Read indexed source paths in batches, preserving the database's exact comparison rules. */
    public function prime_sitemap_redirects($urls) {
        if (!$urls || !$this->has_sitemap_redirects()) {
            return;
        }
        // Retain a few adjacent batches without keeping every lookup from a large sitemap index.
        if (count($this->sitemap_exact_paths) + count($urls) > 5000) {
            $this->sitemap_exact_paths = array();
        }
        $paths = array();
        foreach ($urls as $url) {
            $request = self::sitemap_request_uri($url);
            if ($request !== '') {
                $path = self::normalize_path($request);
                foreach (array_merge(array($path), self::alternate_lookup_paths($path, $request)) as $candidate) {
                    if (!array_key_exists($candidate, $this->sitemap_exact_paths)) {
                        $paths[$candidate] = true;
                    }
                }
            }
        }
        global $wpdb;
        // Using a bounded UNION preserves the indexed collation of each lookup and maps aliases back to the requested path.
        $select = "(SELECT %s AS sitemap_lookup_path, r.* FROM {$wpdb->prefix}aiseo_redirects AS r
                   WHERE r.is_regex = 0 AND r.source_url = %s LIMIT 1)";
        foreach (array_chunk(array_keys($paths), 100) as $batch) {
            $params = array();
            foreach ($batch as $path) {
                $params[] = $path;
                $params[] = $path;
            }
            $sql = implode(' UNION ALL ', array_fill(0, count($batch), $select));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Fixed SELECT shape with prepared path values; matches and misses are cached below.
            $rows = $wpdb->get_results($wpdb->prepare($sql, $params), ARRAY_A);
            if ($wpdb->last_error !== '') {
                continue;
            }
            foreach ($batch as $path) {
                $this->sitemap_exact_paths[$path] = null;
            }
            foreach ($rows as $row) {
                $this->sitemap_exact_paths[$row['sitemap_lookup_path']] = $row;
            }
        }
    }

    private static function sitemap_request_uri($url) {
        if (!AISEO_Meta::is_site_url($url)) {
            return '';
        }
        $query = wp_parse_url($url, PHP_URL_QUERY);
        return esc_url_raw((wp_parse_url($url, PHP_URL_PATH) ?: '/') . ($query !== null ? '?' . $query : ''));
    }

    public function has_sitemap_redirects() {
        if (AISEO_Migration_Standby::active()) {
            return false;
        }
        $generation = get_option('aiseo_sitemap_generation', 'v2');
        if ($this->sitemap_generation !== $generation) {
            $this->sitemap_exact_paths = array();
            $this->sitemap_regex_rules = null;
            $this->sitemap_generation = $generation;
        }
        $count = get_option('aiseo_redirects_count', false);
        if ($count === false) {
            $this->ensure_tables();
            $count = $this->sync_redirects_count();
        }
        return (int) $count > 0;
    }

    private static function alternate_lookup_paths($path, $request) {
        if (!preg_match('/[%\x80-\xff]/', $request)) {
            return array();
        }
        $encoded_path = self::normalize_path(self::encode_unicode_url($request));
        return array_diff(array_unique(array(
            self::imported_matching_path($encoded_path, true),
            self::imported_matching_path(urldecode($encoded_path), false),
        )), array('', $path));
    }

    private function matching_redirect($requested_url, $request, $sitemap = false) {
        $redirect = $this->find_exact_redirect($requested_url, $sitemap);
        // Keep historical rules available if the taxonomy later stops using this path.
        if (!empty($redirect['managed_object']) && AISEO_Taxonomy_Base::resolves_short_path($requested_url)) {
            $redirect = null;
        }
        if ($redirect && !empty($redirect['source_match'])) {
            $redirect = self::match_imported_request($redirect, $request);
        }
        if (!$redirect) {
            foreach (self::alternate_lookup_paths($requested_url, $request) as $path) {
                $candidate = $this->find_exact_redirect($path, $sitemap);
                if (!empty($candidate['source_match'])) {
                    $redirect = self::match_imported_request($candidate, $request);
                    if ($redirect) {
                        break;
                    }
                }
            }
        }

        if (!$redirect) {
            $regex_redirects = $sitemap
                ? ($this->sitemap_regex_rules ?? ($this->sitemap_regex_rules = $this->get_regex_redirects()))
                : $this->get_regex_redirects();
            foreach ($regex_redirects as $regex_redirect) {
                $pattern = self::regex_pattern($regex_redirect['source_url']);
                // phpcs:ignore WordPress.PHP.NoSilencedErrors.Discouraged -- Skip invalid historical patterns.
                if ($pattern !== '' && @preg_match($pattern, $requested_url)) {
                    $redirect = $regex_redirect;
                    break;
                }
            }
        }
        return $redirect;
    }

    private function active_redirect($redirect, $requested_url, $preview) {
        if (preg_match('/^post-([0-9]+)$/D', $redirect['managed_object'] ?? '', $post_owner)) {
            $post = get_post((int) $post_owner[1]);
            if ($post && ((int) $redirect['redirect_type'] === 410 || $post->post_status !== 'publish'
                || $post->post_password !== '' || $preview)) {
                return null;
            }
        }
        // A short taxonomy address can be reclaimed by a page without the term itself being edited.
        if ((int) $redirect['redirect_type'] === 301 && preg_match('/^term-([0-9]+)$/D', $redirect['managed_object'] ?? '', $owner)) {
            $target = get_term_link((int) $owner[1]);
            if (is_wp_error($target) || !AISEO_Meta::is_site_url($target) || self::normalize_path($target) === $requested_url) {
                return null;
            }
            $redirect['target_url'] = $target;
        }
        return $redirect;
    }

    private function find_exact_redirect($path, $use_sitemap_cache = false) {
        if ($use_sitemap_cache && array_key_exists($path, $this->sitemap_exact_paths)) {
            return $this->sitemap_exact_paths[$path];
        }
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uses the composite redirect lookup index for each frontend request.
        return $wpdb->get_row($wpdb->prepare(
            "SELECT * FROM {$wpdb->prefix}aiseo_redirects WHERE is_regex = 0 AND source_url = %s",
            $path
        ), ARRAY_A);
    }

    /** Validate the conditions that cannot be enforced by the indexed path lookup. */
    private static function match_imported_request($redirect, $request) {
        $match = json_decode($redirect['source_match'], true);
        if (!is_array($match) || !isset($match['path'], $match['query'], $match['ignore_case'], $match['ignore_slash'])
            || !in_array($match['query'], array('exact', 'ignore', 'pass', 'rankmath-pass', 'yoast-exact', 'redirection-exact', 'redirection-ignore'), true)
            || !is_bool($match['ignore_case']) || !is_bool($match['ignore_slash'])) {
            return null;
        }
        if ($match['query'] === 'rankmath-pass') {
            $parts = explode('?', urldecode($request), 3);
            $path = '/' . trim($parts[0], '/');
            $query = $parts[1] ?? '';
        } else {
            $path = wp_parse_url(self::encode_unicode_url($request), PHP_URL_PATH);
            $query = wp_parse_url($request, PHP_URL_QUERY);
            if (is_string($path) && !empty($match['decode_path'])) {
                $path = $match['query'] === 'yoast-exact' ? rawurldecode($path) : urldecode($path);
            }
        }
        $source = $match['path'];
        if (!is_string($path) || !is_string($source)
            || ($match['query'] === 'yoast-exact' && !isset($match['source_query']) && strpos($request, '?') !== false)) {
            return null;
        }
        // Rank Math collapses the outer slashes before judging whether the path matches.
        $rankmath_slashes = $match['ignore_slash'] && $match['query'] === 'rankmath-pass';
        if ($rankmath_slashes) {
            $path = '/' . trim($path, '/');
            $source = '/' . trim($source, '/');
        }
        $path = self::imported_matching_path($path, empty($match['decode_path']));
        if ($path === '') {
            return null;
        }
        if ($match['ignore_slash'] && !$rankmath_slashes) {
            $path = $path === '/' ? '/' : preg_replace('#/$#D', '', $path);
            $source = $source === '/' ? '/' : preg_replace('#/$#D', '', $source);
        }
        if ($match['ignore_case']) {
            $path = self::lower_imported_path($path);
            $source = self::lower_imported_path($source);
        }
        if ($path !== $source || !self::match_imported_query($match, is_string($query) ? $query : '')) {
            return null;
        }
        if (in_array($match['query'], array('pass', 'rankmath-pass'), true) && (int) $redirect['redirect_type'] !== 410 && is_string($query) && $query !== '') {
            $redirect['target_url'] = esc_url_raw($redirect['target_url'] . (strpos($redirect['target_url'], '?') === false ? '?' : '&') . $query);
        }
        return $redirect;
    }

    /** Redirection uses Unicode case folding when the PHP extension is available. */
    private static function lower_imported_path($value) {
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /** Check stored parameters with the vendor's supported matching policy. */
    private static function match_imported_query($match, $query) {
        if ($match['query'] === 'exact') {
            return $query === '';
        }
        if ($match['query'] === 'yoast-exact') {
            return rtrim(rawurldecode($query), '/') === ($match['source_query'] ?? '');
        }
        if (!in_array($match['query'], array('redirection-exact', 'redirection-ignore'), true)) {
            return true;
        }
        $expected = self::migration_query_pairs($match['source_query'] ?? '');
        if ($expected === null) {
            return false;
        }
        if (!$expected) {
            return $match['query'] === 'redirection-ignore' || $query === '';
        }
        if (strlen($query) > 2048) {
            return false;
        }
        if ($match['ignore_case']) {
            $expected = self::migration_query_pairs(strtolower($match['source_query']));
            if ($expected === null) {
                return false;
            }
            $query = strtolower($query);
        }
        // Inspect the actual parameter names before comparing so PHP never aliases dots, spaces or brackets.
        $actual = array();
        foreach (explode('&', $query) as $pair) {
            $parts = explode('=', $pair, 2);
            $name = urldecode($parts[0]);
            if ($match['ignore_case']) {
                $name = strtolower($name);
            }
            if (array_key_exists($name, $actual)) {
                return false;
            }
            $value = isset($parts[1]) ? urldecode($parts[1]) : null;
            $actual[$name] = $match['ignore_case'] && $value !== null ? strtolower($value) : $value;
        }
        foreach ($expected as $name => $value) {
            if (($actual[$name] ?? null) !== $value) {
                return false;
            }
        }
        return $match['query'] === 'redirection-ignore' || count($actual) === count($expected);
    }

    /**
     * Get redirect statistics
     *
     * @return array Statistics
     */
    public function get_statistics() {
        $cached = get_transient('aiseo_redirect_stats');
        if (is_array($cached) && isset($cached['total_redirects'], $cached['total_404_errors'])) {
            return $cached;
        }

        global $wpdb;
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in aiseo_redirect_stats transient below.
        $total_redirects = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_redirects");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in aiseo_redirect_stats transient below.
        $total_404s = $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_404_log");
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in aiseo_redirect_stats transient below.
        $total_hits = $wpdb->get_var("SELECT SUM(hits) FROM {$wpdb->prefix}aiseo_redirects");
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in aiseo_redirect_stats transient below.
        $top_404s = $wpdb->get_results(
            "SELECT url, COUNT(*) as hits, MAX(timestamp) as last_hit
             FROM {$wpdb->prefix}aiseo_404_log
             GROUP BY url
             ORDER BY hits DESC
             LIMIT 10",
            ARRAY_A
        );
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in aiseo_redirect_stats transient below.
        $top_redirects = $wpdb->get_results(
            "SELECT source_url, target_url, hits
             FROM {$wpdb->prefix}aiseo_redirects
             ORDER BY hits DESC
             LIMIT 10",
            ARRAY_A
        );
        
        $stats = [
            'total_redirects' => (int) $total_redirects,
            'total_404_errors' => (int) $total_404s,
            'total_redirect_hits' => (int) $total_hits,
            'top_404s' => is_array($top_404s) ? $top_404s : [],
            'top_redirects' => is_array($top_redirects) ? $top_redirects : []
        ];

        set_transient('aiseo_redirect_stats', $stats, 5 * MINUTE_IN_SECONDS);

        return $stats;
    }

    /**
     * Clear all recorded 404 log entries.
     *
     * @return bool Success status
     */
    public function clear_404_log() {
        global $wpdb;

        $this->ensure_tables();
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clears custom 404 log table.
        $result = $wpdb->query("TRUNCATE TABLE {$wpdb->prefix}aiseo_404_log");
        if ($result === false) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fallback clear if TRUNCATE privilege is unavailable.
            $result = $wpdb->query("DELETE FROM {$wpdb->prefix}aiseo_404_log");
        }
        $this->clear_cache();

        return $result !== false;
    }
    
    /**
     * Clear cache
     *
     * @param string $type Cache type to clear
     * @return bool Success status
     */
    public function clear_cache($type = 'all') {
        delete_transient('aiseo_redirect_stats');
        delete_transient('aiseo_404_summary');
        delete_transient('aiseo_regex_redirects');
        
        return true;
    }

    /** A rule mutation changes both runtime matches and cached sitemap eligibility. */
    private function invalidate_rule_caches() {
        $this->sitemap_exact_paths = array();
        $this->sitemap_regex_rules = null;
        $this->clear_cache();
        (new AISEO_Sitemap())->clear_cache();
    }
}

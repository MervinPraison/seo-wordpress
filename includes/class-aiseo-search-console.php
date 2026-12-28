<?php
/**
 * Google Search Console OAuth and Search Analytics.
 *
 * Shows Google's numbers only. Does not invent ranks.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Search_Console {

    const TRANSIENT = 'aiseo_gsc_summary';

    /** Record partial sample requests separately from usable rows. */
    private $sample_incomplete = false;
    const SCOPE = 'https://www.googleapis.com/auth/webmasters.readonly';
    const PAGE_LIMIT = 500;
    const QUERY_COMPARISON_LIMIT = 25;
    const WATCH_HOOK = 'aiseo_gsc_inspect_watched';
    const WATCH_OPTION = 'aiseo_gsc_inspection_watch';
    const GENERATION_OPTION = 'aiseo_gsc_connection_generation';
    const INSPECTION_LOCK = 'aiseo_gsc_inspection_lock';
    const WATCH_LIMIT = 100;
    const WATCH_BATCH = 3;
    const INSPECTION_HOURLY_LIMIT = 16;
    const INSPECTION_STALE_AFTER = 3 * DAY_IN_SECONDS;

    /**
     * Register admin-post handlers.
     */
    public function init() {
        add_action('admin_post_aiseo_gsc_connect', array($this, 'handle_connect'));
        add_action('admin_post_aiseo_gsc_callback', array($this, 'handle_callback'));
        add_action('admin_post_aiseo_gsc_disconnect', array($this, 'handle_disconnect'));
        add_action('admin_post_aiseo_gsc_refresh', array($this, 'handle_refresh'));
        add_action('admin_post_aiseo_gsc_report', array($this, 'handle_report'));
        add_action('admin_post_aiseo_gsc_export', array($this, 'handle_report_export'));
        add_action('admin_post_aiseo_gsc_inspect', array($this, 'handle_inspection'));
        add_action('admin_post_aiseo_gsc_brief', array('AISEO_Search_Opportunities', 'handle_brief'));
        add_action('admin_post_aiseo_gsc_watch', array($this, 'handle_watch'));
    }

    /**
     * @return bool
     */
    public function is_connected() {
        $token = $this->refresh_token();
        return $token !== '';
    }

    /**
     * @return string
     */
    public function redirect_uri() {
        return admin_url('admin-post.php?action=aiseo_gsc_callback');
    }

    /**
     * @return string
     */
    public function client_id() {
        $id = get_option('aiseo_gsc_client_id', '');
        return is_string($id) ? trim($id) : '';
    }

    /**
     * @return string
     */
    public function property_url() {
        $url = get_option('aiseo_gsc_property', '');
        if (is_string($url) && $url !== '') {
            return $url;
        }
        return home_url('/');
    }

    /**
     * Return cached Search Analytics summary without triggering remote HTTP calls.
     *
     * @return array|null
     */
    public function get_cached_summary() {
        $cached = get_transient(self::TRANSIENT);
        if ($this->is_connected() && $this->matches_connection($cached)
            && isset($cached['clicks'], $cached['impressions'], $cached['queries'], $cached['pages'])) {
            return $cached;
        }
        return null;
    }

    /**
     * Fetch fresh Search Analytics from Google and update the transient cache.
     *
     * @return array|WP_Error
     */
    public function refresh() {
        $generation = $this->connection_generation();
        $connection = $this->connection_id();
        $fetched = $this->fetch_summary(array(), '', $generation);
        if (is_wp_error($fetched)) {
            return $fetched;
        }
        $fetched['connection'] = $connection;
        if (!$this->generation_is_current($generation) || !$this->matches_connection($fetched)) {
            return $this->changed_connection_error();
        }
        set_transient(self::TRANSIENT, $fetched, 6 * HOUR_IN_SECONDS);
        return $fetched;
    }

    /**
     * Totals from Google Search Analytics, or a WP_Error.
     *
     * Defaults to returning cached transient data without blocking HTML renders
     * on synchronous remote API calls. Pass $allow_remote = true (or call
     * refresh()) for explicit refresh / AJAX / cron sync.
     *
     * @param bool $allow_remote Whether to make synchronous remote API calls on cache miss.
     * @return array|WP_Error
     */
    public function summary($allow_remote = false) {
        $cached = $this->get_cached_summary();
        if ($cached !== null) {
            return $cached;
        }
        if (!$allow_remote) {
            if ($this->is_connected() && !wp_next_scheduled('aiseo_gsc_refresh_cache')) {
                wp_schedule_single_event(time() + 5, 'aiseo_gsc_refresh_cache');
            }
            return new WP_Error(
                'aiseo_gsc_not_cached',
                __('Search Console metrics are syncing in the background. Click Refresh to fetch now.', 'seo-wordpress')
            );
        }
        return $this->refresh();
    }

    /**
     * Start OAuth.
     */
    public function handle_connect() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'));
        }
        check_admin_referer('aiseo_gsc_connect');
        $client_id = $this->client_id();
        if ($client_id === '' || $this->client_secret() === '') {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=missing_client'));
            exit;
        }
        $state = $this->begin_oauth_state();
        if ($state === '') {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=token_error'));
            exit;
        }
        $url = add_query_arg(
            array(
                'client_id' => $client_id,
                'redirect_uri' => $this->redirect_uri(),
                'response_type' => 'code',
                'scope' => self::SCOPE,
                'access_type' => 'offline',
                'prompt' => 'consent',
                'state' => $state,
            ),
            'https://accounts.google.com/o/oauth2/v2/auth'
        );
        wp_redirect($url); // phpcs:ignore WordPress.Security.SafeRedirect.wp_redirect_wp_redirect -- Google accounts host.
        exit;
    }

    /**
     * Exchange the code for tokens.
     */
    public function handle_callback() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'));
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth2 callback verified via per-user cryptographic state transient below.
        $state = isset($_GET['state']) ? sanitize_text_field(wp_unslash($_GET['state'])) : '';
        $generation = $this->consume_oauth_state($state);
        if ($generation === null) {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=bad_state'));
            exit;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth2 state verified above.
        if (!empty($_GET['error'])) {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=denied'));
            exit;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- OAuth2 state verified above.
        $code = isset($_GET['code']) ? sanitize_text_field(wp_unslash($_GET['code'])) : '';
        if ($code === '') {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=missing_code'));
            exit;
        }
        $response = wp_remote_post(
            'https://oauth2.googleapis.com/token',
            array(
                'timeout' => 20,
                'redirection' => 0,
                'body' => array(
                    'code' => $code,
                    'client_id' => $this->client_id(),
                    'client_secret' => $this->client_secret(),
                    'redirect_uri' => $this->redirect_uri(),
                    'grant_type' => 'authorization_code',
                ),
            )
        );
        if (is_wp_error($response) || (int) wp_remote_retrieve_response_code($response) !== 200
            || !$this->generation_is_current($generation)) {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=token_error'));
            exit;
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if (!is_array($body) || empty($body['refresh_token'])) {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=no_refresh'));
            exit;
        }
        $refresh = sanitize_text_field($body['refresh_token']);
        if ($refresh === '') {
            wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=no_refresh'));
            exit;
        }
        $encrypted = AISEO_Helpers::encrypt_api_key($refresh);
        if ($encrypted === '' || !update_option('aiseo_gsc_refresh_token', $encrypted, false)) {
            if ($this->refresh_token() !== $refresh) {
                wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=token_error'));
                exit;
            }
            self::invalidate_connection();
        }
        if (!empty($body['access_token'])) {
            $expires = isset($body['expires_in']) ? absint($body['expires_in']) : 3500;
            $this->cache_access_token(sanitize_text_field($body['access_token']), $expires, $this->connection_id(), $this->connection_generation());
        }
        wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=connected'));
        exit;
    }

    /** Use one pending, short-lived authorization per WordPress login session. */
    private function begin_oauth_state() {
        $session = wp_get_session_token();
        if ($session === '') {
            return '';
        }
        $state = wp_generate_password(48, false, false);
        $saved = set_transient('aiseo_gsc_oauth_state_' . hash('sha256', $session), array(
            'state' => $state,
            'generation' => $this->connection_generation(),
        ), 10 * MINUTE_IN_SECONDS);
        return $saved ? $state : '';
    }

    /** Reject expired, superseded or unrelated callbacks before exchanging a code. */
    private function consume_oauth_state($state) {
        $session = wp_get_session_token();
        if ($session === '' || $state === '') {
            return null;
        }
        $key = 'aiseo_gsc_oauth_state_' . hash('sha256', $session);
        $pending = get_transient($key);
        if (!is_array($pending) || !hash_equals($pending['state'], $state) || !delete_transient($key)
            || !$this->generation_is_current($pending['generation'])) {
            return null;
        }
        return $pending['generation'];
    }

    /**
     * Drop tokens.
     */
    public function handle_disconnect() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'));
        }
        check_admin_referer('aiseo_gsc_disconnect');
        if (!delete_option('aiseo_gsc_refresh_token')) {
            self::invalidate_connection();
        }
        wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=settings&aiseo_gsc=disconnected'));
        exit;
    }

    /**
     * Refresh cached Search Analytics and redirect back to the originating page.
     */
    public function handle_refresh() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'));
        }
        check_admin_referer('aiseo_gsc_refresh');
        $result = $this->refresh();
        $default_redirect = admin_url('admin.php?page=aiseo&tab=monitoring');
        $referer = wp_get_referer();
        $redirect = $referer ? wp_validate_redirect($referer, $default_redirect) : $default_redirect;
        $status = is_wp_error($result) ? 'refresh_failed' : 'refreshed';
        $redirect = add_query_arg('aiseo_gsc', $status, remove_query_arg('aiseo_gsc', $redirect));
        wp_safe_redirect($redirect);
        exit;
    }

    /** Normalize the report controls and Google Search Analytics filter values. */
    public static function report_filters($input) {
        $device = sanitize_key($input['device'] ?? '');
        $country = $input['country'] ?? '';
        $country = is_string($country) ? strtolower(trim($country)) : '';
        return array(
            'scope' => in_array($input['scope'] ?? '', array('generativeAi', 'BRANDED', 'NON_BRANDED'), true) ? $input['scope'] : 'web',
            'expanded' => !empty($input['expanded']),
            'days' => in_array($input['days'] ?? '', array(90, '90'), true) ? 90 : 28,
            'device' => in_array($device, array('desktop', 'mobile', 'tablet'), true) ? $device : '',
            'country' => preg_match('/^[a-z]{3}$/D', $country) ? $country : '',
            'page' => is_string($input['page'] ?? null) ? esc_url_raw($input['page'], array('http', 'https')) : '',
        );
    }

    /** Invalidate prior reports and scheduled consent after a connection setting changes. */
    public static function invalidate_connection() {
        update_option(self::GENERATION_OPTION, wp_generate_uuid4(), false);
        delete_transient('aiseo_gsc_access_token');
        delete_transient(self::TRANSIENT);
        delete_option(self::WATCH_OPTION);
        wp_clear_scheduled_hook(self::WATCH_HOOK);
    }

    /** Fetch a detailed report on request or read the current administrator's last report. */
    public function detailed_report($input = null, $site = false, $site_query = '') {
        if (!current_user_can('manage_options') || !$this->is_connected()) {
            return null;
        }
        $key = 'aiseo_gsc_detailed_' . get_current_user_id();
        $slot = $key . ($site ? '_site' : '');
        if ($input === null) {
            $saved = $this->read_private_report($slot . (string) get_transient($slot . '_segment'));
            $page = $saved['filters']['page'] ?? '';
            return $page === '' || $this->inspectable_post($page, get_current_user_id()) ? $saved : null;
        }

        $end = '';
        if ($site_query !== '') {
            $source = $this->detailed_report(null, true);
            if (($source['report_id'] ?? '') !== $site_query || empty($input['page'])) {
                return new WP_Error('aiseo_gsc_report_expired', __('Run the site report again to use its query filters.', 'seo-wordpress'));
            }
            $input = array_merge($source['filters'], array('page' => $input['page']));
            $end = $source['end'];
        }
        $filters = self::report_filters($input);
        if (!empty($input['country']) && $filters['country'] === '') {
            return new WP_Error('aiseo_gsc_country', __('Enter a three-letter country code.', 'seo-wordpress'));
        }
        if (!empty($input['page'])) {
            if (!$this->inspectable_post($filters['page'], get_current_user_id())) {
                return new WP_Error('aiseo_gsc_inspection_url', __('Enter the permalink of a published page you can edit on this site.', 'seo-wordpress'));
            }
        }
        $generation = $this->connection_generation();
        $connection = $this->connection_id();
        $report = $this->fetch_summary($filters, $end, $generation);
        if (!is_wp_error($report)) {
            $report['connection'] = $connection;
            if (!$this->generation_is_current($generation) || !$this->matches_connection($report)) {
                return $this->changed_connection_error();
            }
            $report['report_id'] = wp_generate_uuid4();
            $segment = $filters['scope'] === 'web' ? '' : '_' . $filters['scope'];
            foreach ($filters['page'] === '' ? array($key, $key . '_site') : array($key) as $slot) {
                set_transient($slot . $segment, $report, 6 * HOUR_IN_SECONDS);
                if ($segment === '') {
                    delete_transient($slot . '_segment');
                } else {
                    set_transient($slot . '_segment', $segment, 7 * HOUR_IN_SECONDS);
                }
            }
        }
        return $report;
    }

    /** Run the selected report from Monitoring and return to the same screen. */
    public function handle_report() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'));
        }
        check_admin_referer('aiseo_gsc_report');
        $input = array(
            'scope' => isset($_POST['scope']) ? sanitize_text_field(wp_unslash($_POST['scope'])) : '',
            'expanded' => !empty($_POST['expanded']),
            'days' => isset($_POST['days']) ? sanitize_text_field(wp_unslash($_POST['days'])) : '',
            'device' => isset($_POST['device']) ? sanitize_key(wp_unslash($_POST['device'])) : '',
            'country' => isset($_POST['country']) ? sanitize_text_field(wp_unslash($_POST['country'])) : '',
            'page' => isset($_POST['page_url']) && is_string($_POST['page_url'])
                ? esc_url_raw(wp_unslash($_POST['page_url']), array('http', 'https')) : '',
        );
        if (!empty($_POST['page_url']) && $input['page'] === '') {
            $this->return_to_monitoring('report_invalid', true);
        }
        $site_query = isset($_POST['site_query']) ? sanitize_key(wp_unslash($_POST['site_query'])) : '';
        $report = $this->detailed_report($input, false, $site_query);
        $notice = is_array($report) ? 'report_ready' : 'report_failed';
        if (is_wp_error($report) && in_array($report->get_error_code(), array('aiseo_gsc_scope_empty', 'aiseo_gsc_scope_period'), true)) {
            $notice = 'scope_unavailable';
        }
        if (is_wp_error($report) && $report->get_error_code() === 'aiseo_gsc_inspection_url') {
            $notice = 'report_invalid';
        } elseif (is_wp_error($report) && $report->get_error_code() === 'aiseo_gsc_country') {
            $notice = 'report_country';
        } elseif (is_wp_error($report) && $report->get_error_code() === 'aiseo_gsc_report_expired') {
            $notice = 'report_expired';
        }
        $this->return_to_monitoring($notice, true);
    }

    /** Link a download to the exact cached report shown on screen. */
    public static function report_export_url($report_id, $section, $site, $sort = '') {
        return wp_nonce_url(add_query_arg(array(
            'action' => 'aiseo_gsc_export',
            'report_id' => $report_id,
            'section' => $section,
            'scope' => $site ? 'site' : 'latest',
            'sort' => $sort,
        ), admin_url('admin-post.php')), 'aiseo_gsc_export');
    }

    /** Download the administrator's saved report without requesting more data from Google. */
    public function handle_report_export() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'), '', array('response' => 403));
        }
        check_admin_referer('aiseo_gsc_export');
        $report_id = isset($_GET['report_id']) ? sanitize_key(wp_unslash($_GET['report_id'])) : '';
        $section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';
        $site = isset($_GET['scope']) && sanitize_key(wp_unslash($_GET['scope'])) === 'site';
        $sort = isset($_GET['sort']) ? sanitize_key(wp_unslash($_GET['sort'])) : '';
        $csv = $this->report_csv($report_id, $section, $site, $sort);
        if ($csv === null) {
            wp_die(esc_html__('This report is no longer available for download. Run the detailed report again.', 'seo-wordpress'), '', array('response' => 404));
        }
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Content-Disposition: attachment; filename="aiseo-search-console-' . $section . '.csv"');
        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The CSV fields are escaped when serialized.
        exit;
    }

    /** Format the saved comparison or query table as CSV, retaining its dates and filters. */
    public function report_csv($report_id, $section, $site = false, $sort = '') {
        $report = $this->detailed_report(null, $site);
        if ($report_id === '' || ($report['report_id'] ?? '') !== $report_id) {
            return null;
        }

        $filters = $report['filters'];
        $context = array($report['start'], $report['end'], $filters['device'], $filters['country']);
        $context_columns = array('Period start', 'Period end', 'Device filter', 'Country filter');
        if (($filters['scope'] ?? 'web') !== 'web') {
            $context_columns[] = 'Search scope';
            $context[] = $filters['scope'];
        }
        $comparison_sections = array('page-changes' => 'page_changes', 'query-changes' => 'query_changes');
        $comparison = $comparison_sections[$section] ?? '';
        if ($comparison !== '' && !empty($report[$comparison])) {
            $label = $section === 'page-changes' ? 'url' : 'query';
            $columns = array($label === 'url' ? 'Page URL' : 'Query', 'Current clicks', 'Previous clicks', 'Click change', 'Current impressions', 'Previous impressions', 'Impression change');
            $days = (int) $filters['days'];
            $period_end = new DateTimeImmutable($report['end'], new DateTimeZone('America/Los_Angeles'));
            $context_columns = array_merge($context_columns, array('Previous period start', 'Previous period end'));
            $context[] = $period_end->modify('-' . (2 * $days - 1) . ' days')->format('Y-m-d');
            $context[] = $period_end->modify('-' . $days . ' days')->format('Y-m-d');
            if ($label === 'query') {
                $context_columns[] = 'Page URL filter';
                $context[] = $filters['page'];
            }
            $rows = array_map(static function ($row) use ($label) {
                return array($row[$label], $row['clicks'], $row['previous_clicks'], $row['click_change'],
                    $row['impressions'], $row['previous_impressions'], $row['impression_change']);
            }, self::sort_changes($report[$comparison], $label, $sort));
        } elseif (in_array($section, array('date', 'country', 'device'), true) && !empty($report[$section])) {
            $columns = array(ucfirst($section), 'Clicks', 'Impressions', 'CTR (fraction)');
            $context_columns[] = 'Page URL filter';
            $context[] = $filters['page'];
            $rows = array_map(static function ($row) {
                return array($row['label'], $row['clicks'], $row['impressions'], $row['ctr']);
            }, $report[$section]);
        } elseif ($section === 'queries' && !empty($report['queries'])) {
            $columns = array('Query', 'Clicks', 'Impressions', 'Average position');
            $context_columns[] = 'Page URL filter';
            $context[] = $filters['page'];
            $rows = array_map(static function ($row) {
                return array($row['label'], $row['clicks'], $row['impressions'], $row['position']);
            }, $report['queries']);
        } else {
            return null;
        }

        $csv = implode(',', array_map(array('AISEO_Helpers', 'escape_csv_cell'), array_merge($columns, $context_columns))) . "\r\n";
        foreach ($rows as $row) {
            $cells = array_map(static function ($cell) {
                // Counts and differences are already numbers. Keep negative deltas numeric.
                return is_int($cell) || is_float($cell) ? (string) $cell : AISEO_Helpers::escape_csv_cell($cell ?? '');
            }, array_merge($row, $context));
            $csv .= implode(',', $cells) . "\r\n";
        }
        return $csv;
    }

    /** Read or request the index status of a public page editable by this administrator. */
    public function inspect_page($url = null) {
        if (!current_user_can('manage_options') || !$this->is_connected()) {
            return null;
        }
        $user = get_current_user_id();
        $key = 'aiseo_gsc_inspection_' . $user;
        if ($url === null) {
            $saved = $this->read_private_report($key);
            $saved_url = $saved['url'] ?? '';
            $post = $saved_url !== '' ? $this->inspectable_post($saved_url, $user) : null;
            return $post && get_permalink($post) === $saved_url ? $saved : null;
        }
        $post = $this->inspectable_post($url, $user);
        $permalink = $post ? $this->inspectable_permalink($post, $user) : '';
        if ($permalink === '') {
            return new WP_Error('aiseo_gsc_inspection_url', __('Enter the permalink of a published page you can edit on this site.', 'seo-wordpress'));
        }
        return $this->with_inspection_lock(function () use ($key, $permalink, $post, $user) {
            $generation = $this->connection_generation();
            $report = $this->request_inspection($permalink, $generation, $post->ID, $user);
            if (is_wp_error($report)) {
                return $report;
            }
            if (!$this->generation_is_current($generation) || !$this->matches_connection($report)) {
                return $this->changed_connection_error();
            }
            set_transient($key, $report, HOUR_IN_SECONDS);
            return $report;
        });
    }

    /** Recheck authority and the current permalink before dispatching an inspection. */
    private function request_inspection($url, $generation, $post_id, $owner, $claim = null) {
        $property = $this->property_url();
        $connection = $this->connection_id();
        if (!$this->generation_is_current($generation)) {
            return $this->changed_connection_error();
        }
        if (!$this->is_connected() || !$this->url_belongs_to_property($url, $property)) {
            return new WP_Error('aiseo_gsc_inspection_url', __('The URL is outside the connected Search Console property.', 'seo-wordpress'));
        }
        $budget_key = 'aiseo_gsc_limit_' . md5($property);
        if (get_transient($budget_key . '_pause')) {
            return new WP_Error('aiseo_gsc_inspection_quota', __('Google rate-limited URL Inspection. Try again later.', 'seo-wordpress'));
        }
        $hour_key = $budget_key . '_' . (string) floor(time() / HOUR_IN_SECONDS);
        $attempts = (int) get_transient($hour_key);
        if ($attempts >= self::INSPECTION_HOURLY_LIMIT) {
            return new WP_Error('aiseo_gsc_inspection_quota', __('This site reached its hourly URL Inspection limit.', 'seo-wordpress'));
        }
        $access = $this->access_token($generation);
        if (is_wp_error($access)) {
            return $access;
        }
        if (!$this->generation_is_current($generation)) {
            return $this->changed_connection_error();
        }
        // An OAuth refresh or an earlier check in this batch can outlast a status or role change.
        wp_cache_delete($post_id, 'posts');
        wp_cache_delete($owner, 'user_meta');
        if (!user_can($owner, 'manage_options') || $this->inspectable_permalink(get_post($post_id), $owner) !== $url) {
            return new WP_Error('aiseo_gsc_inspection_url', __('This page is no longer eligible for URL Inspection.', 'seo-wordpress'));
        }
        if (!set_transient($hour_key, $attempts + 1, HOUR_IN_SECONDS)) {
            return new WP_Error('aiseo_gsc_inspection_quota', __('The URL Inspection limit could not be updated. Try again later.', 'seo-wordpress'));
        }
        if ($claim && !$claim()) {
            if ($this->generation_is_current($generation)) {
                set_transient($hour_key, $attempts, HOUR_IN_SECONDS);
            }
            return new WP_Error('watch_failed', __('WordPress could not start this scheduled check.', 'seo-wordpress'));
        }
        if (!$this->generation_is_current($generation)) {
            return $this->changed_connection_error();
        }
        $response = $this->google_json($access, 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect', array(
            'inspectionUrl' => $url,
            'siteUrl' => $property,
        ));
        if (is_wp_error($response)) {
            $error = $response->get_error_data();
            if (is_array($error) && (($error['status'] ?? 0) === 429 || !empty($error['quota']))) {
                set_transient($budget_key . '_pause', true, max(15 * MINUTE_IN_SECONDS, (int) ($error['retry_after'] ?? 0)));
                return new WP_Error('aiseo_gsc_inspection_quota', __('Google rate-limited URL Inspection. Try again later.', 'seo-wordpress'));
            }
            return $response;
        }
        $data = $response['inspectionResult']['indexStatusResult'] ?? null;
        if (!is_array($data)) {
            return new WP_Error('aiseo_gsc_inspection_empty', __('Google returned no index status data for this URL.', 'seo-wordpress'));
        }
        return array(
            'url' => $url,
            'property' => $property,
            'connection' => $connection,
            'checked' => time(),
            'fetch' => sanitize_text_field($data['pageFetchState'] ?? ''),
            'robots' => sanitize_text_field($data['robotsTxtState'] ?? ''),
            'indexing' => sanitize_text_field($data['indexingState'] ?? ''),
            'coverage' => sanitize_text_field($data['coverageState'] ?? ''),
            'verdict' => sanitize_key($data['verdict'] ?? ''),
            'last_crawl' => sanitize_text_field($data['lastCrawlTime'] ?? ''),
            'google_canonical' => $this->report_url($data['googleCanonical'] ?? ''),
            'user_canonical' => $this->report_url($data['userCanonical'] ?? ''),
            'result_url' => $this->report_url($response['inspectionResult']['inspectionResultLink'] ?? ''),
        );
    }

    /** Submit a read-only inspection through WordPress admin-post. */
    public function handle_inspection() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'));
        }
        check_admin_referer('aiseo_gsc_inspect');
        $url = isset($_POST['page_url']) && is_string($_POST['page_url'])
            ? esc_url_raw(wp_unslash($_POST['page_url']), array('http', 'https')) : '';
        $report = $this->inspect_page($url);
        $notice = is_array($report) ? 'inspection_ready' : 'inspection_failed';
        if (is_wp_error($report) && $report->get_error_code() === 'aiseo_gsc_inspection_url') {
            $notice = 'inspection_invalid';
        } elseif (is_wp_error($report) && $report->get_error_code() === 'aiseo_gsc_inspection_quota') {
            $notice = 'inspection_quota';
        }
        $this->return_to_monitoring($notice, !empty($_POST['detailed']), '#aiseo-gsc-inspection');
    }

    /** Add or remove a page from recurring, read-only URL checks. */
    public function handle_watch() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'));
        }
        check_admin_referer('aiseo_gsc_watch');
        $url = isset($_POST['page_url']) && is_string($_POST['page_url'])
            ? esc_url_raw(wp_unslash($_POST['page_url']), array('http', 'https')) : '';
        $remove = isset($_POST['remove_id']) && is_string($_POST['remove_id']) ? absint(wp_unslash($_POST['remove_id'])) : 0;
        $updated = $this->change_watch($url, $remove, !empty($_POST['priority']));
        $notice = is_wp_error($updated) ? $updated->get_error_code() : 'watch_saved';
        $this->return_to_monitoring($notice, !empty($_POST['detailed']), '#aiseo-gsc-watch');
    }

    /** The watchlist stores IDs and authorizers, so cron never trusts a saved URL. */
    public function change_watch($url, $remove = 0, $priority = true) {
        if (!current_user_can('manage_options') || !$this->is_connected()) {
            return new WP_Error('watch_failed', __('Connect Search Console as an administrator to schedule checks.', 'seo-wordpress'));
        }
        $user = get_current_user_id();
        $post = !$remove ? $this->inspectable_post($url, $user) : null;
        if (!$post && !$remove) {
            return new WP_Error('watch_invalid', __('Enter a published page permalink within this property.', 'seo-wordpress'));
        }
        return $this->with_inspection_lock(function () use ($post, $remove, $user, $priority) {
            $generation = $this->connection_generation();
            $existing = $this->get_watch();
            $watch = $this->active_watch_entries($existing ?: array(
                'property' => $this->property_url(),
                'connection' => $this->connection_id(),
                'posts' => array(),
            ));
            $removed_key = '';
            if ($remove) {
                if (isset($watch['posts'][$remove]) || isset($watch['once'][$remove])) {
                    $permalink = get_permalink($remove);
                    $removed_key = $this->watch_result_key($watch, $remove, $permalink);
                    unset($watch['posts'][$remove], $watch['priority'][$remove], $watch['once'][$remove]);
                }
            } else {
                if (!isset($watch['posts'][$post->ID]) && !isset($watch['once'][$post->ID])
                    && count($this->watch_owners($watch)) >= self::WATCH_LIMIT) {
                    return new WP_Error('watch_limit', __('Remove a page before adding another scheduled check.', 'seo-wordpress'));
                }
                $watch['posts'][$post->ID] = $user;
                $watch['priority'][$post->ID] = (bool) $priority;
                unset($watch['once'][$post->ID]);
            }
            $saved = $this->save_watch($existing, $watch, $generation);
            if ($saved === true && $removed_key !== '') {
                delete_transient($removed_key);
            }
            return $saved;
        });
    }

    /** Queue selected posts for one-time or recurring checks without calling Google. */
    public function add_watch_posts(array $ids, $once = false) {
        if (!current_user_can('manage_options') || !$this->is_connected()) {
            return new WP_Error('watch_failed', __('Connect Search Console as an administrator to schedule checks.', 'seo-wordpress'));
        }
        $ids = array_values(array_unique(array_filter(array_map('absint', $ids))));
        return $this->with_inspection_lock(function () use ($ids, $once) {
            $generation = $this->connection_generation();
            $existing = $this->get_watch();
            $watch = $this->active_watch_entries($existing ?: array(
                'property' => $this->property_url(),
                'connection' => $this->connection_id(),
                'posts' => array(),
            ));
            $user = get_current_user_id();
            $added = 0;
            $count = count($this->watch_owners($watch));
            foreach ($ids as $id) {
                $previous = $watch['once'][$id] ?? null;
                if (isset($watch['posts'][$id]) || ($once && $previous && empty($previous['attempted']))
                    || (!$previous && $count >= self::WATCH_LIMIT)) {
                    continue;
                }
                if ($this->inspectable_permalink(get_post($id), $user) === '') {
                    continue;
                }
                if ($once) {
                    // An older plugin version must never treat a one-time job as a recurring subscription.
                    $watch['once'][$id] = array('owner' => $user, 'queued' => time());
                } else {
                    $watch['posts'][$id] = $user;
                    $watch['priority'][$id] = false;
                    unset($watch['once'][$id]);
                }
                if (!$previous) {
                    ++$count;
                }
                ++$added;
            }
            if ($added || ($this->has_pending_checks($watch) && !wp_next_scheduled(self::WATCH_HOOK))) {
                $saved = $this->save_watch($existing, $watch, $generation);
                if (is_wp_error($saved)) {
                    return $saved;
                }
            }
            return array('added' => $added, 'skipped' => count($ids) - $added);
        });
    }

    /** Persist one watchlist update under the inspection lock. */
    private function save_watch($existing, $watch, $generation) {
        if (!$this->generation_is_current($generation)) {
            return new WP_Error('watch_failed', __('The Search Console connection changed. Try again.', 'seo-wordpress'));
        }
        if (!$watch['posts'] && empty($watch['once'])) {
            if ($existing && !delete_option(self::WATCH_OPTION)) {
                return new WP_Error('watch_failed', __('WordPress could not save the scheduled URL checks.', 'seo-wordpress'));
            }
            wp_clear_scheduled_hook(self::WATCH_HOOK);
            return true;
        }
        $pending = $this->has_pending_checks($watch);
        $schedule = $pending && !wp_next_scheduled(self::WATCH_HOOK);
        if ($schedule && !wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::WATCH_HOOK)) {
            return new WP_Error('watch_failed', __('WordPress could not schedule URL Inspection.', 'seo-wordpress'));
        }
        if ($existing !== $watch && !update_option(self::WATCH_OPTION, $watch, false)) {
            if ($schedule) {
                wp_clear_scheduled_hook(self::WATCH_HOOK);
            }
            return new WP_Error('watch_failed', __('WordPress could not save the scheduled URL checks.', 'seo-wordpress'));
        }
        if (!$pending) {
            wp_clear_scheduled_hook(self::WATCH_HOOK);
        }
        return true;
    }

    private function get_watch($post_id = 0) {
        $watch = get_option(self::WATCH_OPTION);
        if ($post_id && !isset($watch['posts'][$post_id]) && !isset($watch['once'][$post_id])) {
            return null;
        }
        return $this->matches_connection($watch) && is_array($watch['posts'] ?? null)
            && ($watch['posts'] || !empty($watch['once'])) ? $watch : null;
    }

    private function watch_owners($watch) {
        return ($watch['posts'] ?? array()) + array_map(static function ($entry) {
            return $entry['owner'];
        }, $watch['once'] ?? array());
    }

    /** Expire one-time rows after a week, including jobs WordPress never ran. */
    private function active_watch_entries($watch) {
        $cutoff = time() - WEEK_IN_SECONDS;
        foreach ($watch['once'] ?? array() as $id => $entry) {
            if (($entry['attempted'] ?? $entry['queued']) <= $cutoff) {
                unset($watch['once'][$id]);
            }
        }
        return $watch;
    }

    private function has_pending_checks($watch) {
        if ($watch['posts']) {
            return true;
        }
        foreach ($watch['once'] ?? array() as $entry) {
            if (empty($entry['attempted'])) {
                return true;
            }
        }
        return false;
    }

    /** Resume previously authorized work after activation without contacting Google. */
    public function resume_watch() {
        if (!get_option(self::WATCH_OPTION) || wp_next_scheduled(self::WATCH_HOOK) || !$this->is_connected()) {
            return;
        }
        $watch = $this->get_watch();
        if ($watch && $this->has_pending_checks($this->active_watch_entries($watch))) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::WATCH_HOOK);
        }
    }

    private function watch_result_key($watch, $post_id, $url) {
        return 'aiseo_gsc_watch_' . hash('sha256', $watch['connection'] . "\n" . $watch['property'] . "\n" . $post_id . "\n" . $url);
    }

    /** Resolve a watched page for a viewer while the administrator who queued it retains access. */
    private function watch_page_permalink($post_id, $owner) {
        if (!$owner || !user_can($owner, 'manage_options') || !user_can($owner, 'edit_post', $post_id)) {
            return '';
        }
        return $this->inspectable_permalink(get_post($post_id), get_current_user_id());
    }

    /** Read a saved background inspection for one row without contacting Google or scheduling work. */
    public function cached_watch_status($post_id) {
        if (!$post_id || !current_user_can('manage_options')) {
            return null;
        }
        $watch = $this->get_watch($post_id);
        $once = $watch['once'][$post_id] ?? array();
        $owner = $watch['posts'][$post_id] ?? 0;
        if (!$owner && ($once['attempted'] ?? $once['queued'] ?? 0) > time() - WEEK_IN_SECONDS) {
            $owner = $once['owner'] ?? 0;
        }
        if (!$owner || !$this->is_connected()) {
            return null;
        }
        $url = $this->watch_page_permalink($post_id, $owner);
        $saved = $url !== '' ? get_transient($this->watch_result_key($watch, $post_id, $url)) : false;
        $report = $saved['report'] ?? null;
        if (!is_array($report) || ($report['url'] ?? '') !== $url || ($report['property'] ?? '') !== $watch['property']
            || ($report['connection'] ?? '') !== $watch['connection'] || empty($report['checked'])) {
            return null;
        }
        return array(
            'coverage' => $report['coverage'] ?? '',
            'checked' => $report['checked'],
            'failed' => !empty($saved['failed']),
        );
    }

    /** Read the watchlist and valid cached checks without making HTTP requests. */
    public function watched_pages() {
        if (!current_user_can('manage_options') || !$this->is_connected()) {
            return array();
        }
        $watch = $this->active_watch_entries($this->get_watch() ?: array());
        $rows = array();
        foreach ($this->watch_owners($watch) as $post_id => $owner) {
            $url = $this->watch_page_permalink($post_id, $owner);
            $saved = $url !== '' ? get_transient($this->watch_result_key($watch, $post_id, $url)) : false;
            $rows[] = array('id' => $post_id, 'priority' => $watch['priority'][$post_id] ?? true,
                'once' => $watch['once'][$post_id] ?? null, 'url' => $url, 'saved' => is_array($saved) ? $saved : array());
        }
        return $rows;
    }

    /** Keep recurring batches small and use the same lock and quota as manual inspection. */
    public function run_watch() {
        $this->with_inspection_lock(function () {
            $generation = $this->connection_generation();
            $existing = $this->is_connected() ? $this->get_watch() : null;
            if (!$existing) {
                if ($this->generation_is_current($generation)) {
                    wp_clear_scheduled_hook(self::WATCH_HOOK);
                }
                return;
            }
            $watch = $this->active_watch_entries($existing);
            if ($existing !== $watch && $this->generation_is_current($generation)) {
                if ($watch['posts'] || !empty($watch['once'])) {
                    update_option(self::WATCH_OPTION, $watch, false);
                } else {
                    delete_option(self::WATCH_OPTION);
                }
            }
            $due = array();
            foreach ($this->watch_owners($watch) as $post_id => $owner) {
                $once = $watch['once'][$post_id] ?? null;
                if (!empty($once['attempted']) || !user_can($owner, 'manage_options')) {
                    continue;
                }
                $url = $this->inspectable_permalink(get_post($post_id), $owner);
                if ($url === '') {
                    continue;
                }
                $key = $this->watch_result_key($watch, $post_id, $url);
                $saved = (array) get_transient($key);
                $attempted = (int) ($saved['attempted'] ?? 0);
                $interval = !empty($watch['priority'][$post_id]) ? DAY_IN_SECONDS : 2 * DAY_IN_SECONDS;
                if (!empty($saved['failed'])) {
                    $interval = min(3, 1 + (int) ($saved['failures'] ?? 0)) * DAY_IN_SECONDS;
                }
                // A legacy watch retains its original daily interval.
                if (!isset($watch['priority'][$post_id]) && empty($saved['failed'])) {
                    $interval = DAY_IN_SECONDS;
                }
                if ($once || !$attempted || $attempted <= time() - $interval) {
                    $due[] = array('id' => $post_id, 'owner' => $owner, 'key' => $key, 'url' => $url, 'saved' => $saved,
                        'due' => $once['queued'] ?? ($attempted + $interval));
                }
            }
            usort($due, static function ($first, $second) { return $first['due'] <=> $second['due']; });
            foreach (array_slice($due, 0, self::WATCH_BATCH) as $item) {
                if (!$this->generation_is_current($generation) || !$this->matches_connection($watch)) {
                    break;
                }
                $post_id = $item['id'];
                $claim = null;
                if (isset($watch['once'][$post_id])) {
                    $claim = function () use (&$watch, $post_id, $generation) {
                        if (!$this->generation_is_current($generation)) {
                            return false;
                        }
                        // Persist the attempt before sending. Result-cache eviction or a worker crash must not send it twice.
                        $claimed = $watch;
                        $claimed['once'][$post_id]['attempted'] = time();
                        if (!update_option(self::WATCH_OPTION, $claimed, false)) {
                            return false;
                        }
                        $watch = $claimed;
                        return true;
                    };
                }
                $report = $this->request_inspection($item['url'], $generation, $post_id, $item['owner'], $claim);
                if (!$this->generation_is_current($generation)) {
                    break;
                }
                if (is_wp_error($report)) {
                    if ($report->get_error_code() === 'aiseo_gsc_inspection_url') {
                        continue;
                    }
                    if ((!$claim && $report->get_error_code() !== 'aiseo_gsc_inspection_quota')
                        || ($claim && !empty($watch['once'][$post_id]['attempted']))) {
                        $previous = $item['saved']['report'] ?? null;
                        set_transient($item['key'], array('attempted' => time(), 'report' => $previous, 'failed' => true,
                            'failures' => min(3, 1 + (int) ($item['saved']['failures'] ?? 0)),
                            'changes' => $item['saved']['changes'] ?? array()), WEEK_IN_SECONDS);
                    }
                    $details = (array) $report->get_error_data();
                    if (in_array($report->get_error_code(), array('aiseo_gsc_inspection_quota', 'aiseo_gsc_refresh'), true)
                        || in_array($details['status'] ?? 0, array(401, 403), true)) {
                        break;
                    }
                } elseif ($this->matches_connection($report)) {
                    $changes = $item['saved']['changes'] ?? array();
                    $prior = $item['saved']['report'] ?? array();
                    foreach (array('coverage', 'verdict', 'fetch', 'robots', 'indexing', 'google_canonical', 'user_canonical') as $field) {
                        if (isset($prior[$field]) && $prior[$field] !== $report[$field]) {
                            array_unshift($changes, array('time' => time(), 'field' => $field, 'from' => $prior[$field], 'to' => $report[$field]));
                        }
                    }
                    set_transient($item['key'], array('attempted' => time(), 'report' => $report,
                        'failed' => false, 'changes' => array_slice($changes, 0, 10)), WEEK_IN_SECONDS);
                }
            }
            if ($this->generation_is_current($generation) && !$this->has_pending_checks($watch)) {
                wp_clear_scheduled_hook(self::WATCH_HOOK);
            }
        });
    }

    /** Serialize budget updates and batch dispatch, including without a persistent object cache. */
    private function with_inspection_lock($callback) {
        global $wpdb;
        $lock = array('owner' => wp_generate_uuid4(), 'expires' => time() + 3 * MINUTE_IN_SECONDS);
        if (!$this->insert_inspection_lock($lock)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Read the lock without stale option caches.
            $raw_old = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::INSPECTION_LOCK));
            $old = AISEO_Helpers::safe_unserialize($raw_old);
            if (is_array($old) && ($old['expires'] ?? 0) <= time()) {
                $this->release_inspection_lock($old, is_string($raw_old) ? $raw_old : null);
            }
            if (!$this->insert_inspection_lock($lock)) {
                return new WP_Error('watch_busy', __('Another URL Inspection operation is running. Try again shortly.', 'seo-wordpress'));
            }
        }
        try {
            return $callback();
        } finally {
            $this->release_inspection_lock($lock);
        }
    }

    private function insert_inspection_lock($lock) {
        global $wpdb;
        // add_option() uses an upsert and can replace a concurrent owner.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic insert for the mutex.
        return (bool) $wpdb->query($wpdb->prepare(
            "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %s, 'no')",
            self::INSPECTION_LOCK,
            wp_json_encode($lock)
        ));
    }

    private function release_inspection_lock($lock, $raw_value = null) {
        global $wpdb;
        $option_value = is_string($raw_value) ? $raw_value : wp_json_encode($lock);
        // Delete only this owner so an expired worker cannot clear its replacement.
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Compare-and-delete for the mutex.
        $wpdb->delete($wpdb->options, array('option_name' => self::INSPECTION_LOCK, 'option_value' => $option_value), array('%s', '%s'));
        wp_cache_delete(self::INSPECTION_LOCK, 'options');
    }

    private function return_to_monitoring($notice, $detailed, $anchor = '') {
        $args = array('page' => 'aiseo', 'tab' => 'monitoring', 'aiseo_gsc' => $notice);
        if ($detailed) {
            $args['gsc_report'] = 'detailed';
        }
        wp_safe_redirect(add_query_arg($args, admin_url('admin.php')) . $anchor);
        exit;
    }

    private function read_private_report($key) {
        $saved = get_transient($key);
        return $this->matches_connection($saved) ? $saved : null;
    }

    private function inspectable_post($url, $user_id) {
        if (!AISEO_Meta::is_site_url($url) || !$this->url_belongs_to_property($url, $this->property_url())) {
            return null;
        }
        $post_id = url_to_postid($url);
        $post = $post_id ? get_post($post_id) : null;
        return $this->inspectable_permalink($post, $user_id) !== '' ? $post : null;
    }

    private function inspectable_permalink($post, $user_id) {
        if (!$post || $post->post_status !== 'publish' || $post->post_password !== ''
            || !is_post_type_viewable($post->post_type) || !user_can($user_id, 'edit_post', $post->ID)) {
            return '';
        }
        $url = get_permalink($post);
        return AISEO_Meta::is_site_url($url) && $this->url_belongs_to_property($url, $this->property_url()) ? $url : '';
    }

    private function url_belongs_to_property($url, $property) {
        $parts = wp_parse_url($url);
        if (!$this->report_url($url) || isset($parts['fragment'])) {
            return false;
        }
        $host = strtolower(rtrim($parts['host'], '.'));
        if (strpos($property, 'sc-domain:') === 0) {
            $domain = strtolower(rtrim(substr($property, 10), '.'));
            return $domain !== '' && ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain);
        }
        $prefix = wp_parse_url($property);
        if (empty($prefix['scheme']) || empty($prefix['host']) || isset($prefix['query']) || isset($prefix['fragment'])
            || $host !== strtolower(rtrim($prefix['host'], '.')) || strcasecmp($parts['scheme'], $prefix['scheme']) !== 0) {
            return false;
        }
        $default_port = strtolower($parts['scheme']) === 'https' ? 443 : 80;
        $path = $parts['path'] ?? '/';
        $prefix_path = $prefix['path'] ?? '/';
        $folder = trailingslashit($prefix_path);
        return ($parts['port'] ?? $default_port) === ($prefix['port'] ?? $default_port)
            && ($path === $prefix_path || strpos($path, $folder) === 0);
    }

    private function connection_generation() {
        return (string) get_option(self::GENERATION_OPTION, '');
    }

    private function generation_is_current($expected) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- A running request can have a stale options cache after an admin disconnects elsewhere.
        $latest = $wpdb->get_var($wpdb->prepare("SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", self::GENERATION_OPTION));
        return (string) $latest === $expected;
    }

    private function changed_connection_error() {
        return new WP_Error('aiseo_gsc_connection_changed', __('The Search Console connection changed. Try again.', 'seo-wordpress'));
    }

    private function connection_id() {
        return hash('sha256', $this->client_id() . "\n" . $this->client_secret() . "\n" . $this->refresh_token() . "\n" . $this->connection_generation());
    }

    private function matches_connection($data) {
        return is_array($data) && ($data['property'] ?? '') === $this->property_url()
            && ($data['connection'] ?? '') === $this->connection_id();
    }

    /**
     * @return array|WP_Error
     */
    private function fetch_summary($filters, $end, $generation) {
        if (!$this->is_connected()) {
            return new WP_Error('aiseo_gsc_disconnected', __('Google Search Console is not connected.', 'seo-wordpress'));
        }
        $access = $this->access_token($generation);
        if (is_wp_error($access)) {
            return $access;
        }
        if (!$this->generation_is_current($generation)) {
            return $this->changed_connection_error();
        }
        $this->sample_incomplete = false;
        $days = $filters['days'] ?? 28;
        $timezone = new DateTimeZone('America/Los_Angeles');
        $end_date = $end === '' ? new DateTimeImmutable('-2 days', $timezone) : DateTimeImmutable::createFromFormat('!Y-m-d', $end, $timezone);
        if (!$end_date) {
            return new WP_Error('aiseo_gsc_report_expired', __('Run the site report again to use its query filters.', 'seo-wordpress'));
        }
        $end = $end_date->format('Y-m-d');
        $start = $end_date->modify('-' . ($days - 1) . ' days')->format('Y-m-d');
        $property = $this->property_url();
        $scope = $filters['scope'] ?? 'web';
        if ($scope !== 'web') {
            $first = $scope === 'generativeAi' ? '2026-05-18' : '2026-02-21';
            if ($end_date->modify('-' . (2 * $days - 1) . ' days')->format('Y-m-d') < $first) {
                return new WP_Error('aiseo_gsc_scope_period', __('Both periods must fall within the available search segment. Choose a shorter period.', 'seo-wordpress'));
            }
        }
        $totals = $this->query_search_analytics($access, $property, $start, $end, array(), 1, $filters);
        if (is_wp_error($totals)) {
            return $totals;
        }
        if ($scope !== 'web' && empty($totals[0])) {
            return new WP_Error('aiseo_gsc_scope_empty', __('Google returned no data for this search segment.', 'seo-wordpress'));
        }
        $queries = $scope === 'web' ? $this->query_search_analytics($access, $property, $start, $end, array('query'), $filters ? self::QUERY_COMPARISON_LIMIT : 10, $filters) : array();
        if (is_wp_error($queries)) {
            return $queries;
        }
        $pages = $this->query_search_analytics($access, $property, $start, $end, array('page'), self::PAGE_LIMIT, $filters);
        if (is_wp_error($pages)) {
            return $pages;
        }
        $pages = $this->map_analytics_rows($pages, 'page');
        $queries = $this->map_analytics_rows($queries, 'query');
        $report = $this->analytics_metrics($totals[0] ?? array()) + array(
            'start' => $start,
            'end' => $end,
            'property' => $property,
            'queries' => array_slice($queries, 0, 10),
            'pages' => array_slice($pages, 0, 10),
            'snippet_opportunities' => $scope === 'generativeAi' ? array() : $this->snippet_opportunities($pages),
        );
        if ($filters) {
            $report['filters'] = $filters;
            $report += $this->report_breakdowns($access, $property, $start, $end, $end_date, $filters, $pages, $queries);
            $report['sample_incomplete'] = $this->sample_incomplete;
        }
        return $report;
    }

    private function report_breakdowns($access, $property, $start, $end, $end_date, $filters, $pages, $queries) {
        $days = $filters['days'];
        $previous_end = $end_date->modify('-' . $days . ' days')->format('Y-m-d');
        $previous_start = $end_date->modify('-' . (2 * $days - 1) . ' days')->format('Y-m-d');
        $previous = $this->query_search_analytics($access, $property, $previous_start, $previous_end, array(), 1, $filters);
        $sections = array(
            'previous' => is_wp_error($previous) || empty($previous[0]) ? null : $this->analytics_metrics($previous[0] ?? array()) + array(
                'start' => $previous_start, 'end' => $previous_end,
            ),
        );
        // One date query covers both periods with the same page, country and device filters.
        $daily = $this->query_search_analytics($access, $property, $previous_start, $end, array('date'), 2 * $days, $filters);
        $sections['date'] = is_wp_error($daily) ? null : array();
        $sections['previous_date'] = $sections['date'];
        $sections['previous_date_start'] = $previous_start;
        if (!is_wp_error($daily)) {
            $by_date = array_column($this->map_analytics_rows($daily, 'date'), null, 'label');
            for ($day = $end_date->modify('-' . (2 * $days - 1) . ' days'); $day <= $end_date; $day = $day->modify('+1 day')) {
                $label = $day->format('Y-m-d');
                if (isset($by_date[$label])) {
                    $sections[$label < $start ? 'previous_date' : 'date'][] = $by_date[$label];
                }
            }
        }
        foreach (array('device' => 3, 'country' => 30) as $dimension => $limit) {
            $rows = $this->query_search_analytics($access, $property, $start, $end, array($dimension), $limit, $filters);
            $sections[$dimension] = is_wp_error($rows) ? null : $this->map_analytics_rows($rows, $dimension);
        }
        $sections['sitemaps'] = $this->sitemap_status($access, $property);
        if ($filters['page'] === '') {
            $previous_pages = $this->query_search_analytics($access, $property, $previous_start, $previous_end, array('page'), self::PAGE_LIMIT, $filters);
            $sections['page_changes'] = is_wp_error($previous_pages) ? null : $this->compare_rows($pages, $this->map_analytics_rows($previous_pages, 'page'), 'url');
        }
        if ($filters['scope'] !== 'generativeAi' && !empty($sections['page_changes'])) {
            $sections['opportunities'] = AISEO_Search_Opportunities::declines($sections['page_changes']);
        }
        if ($filters['scope'] !== 'web') {
            return $sections;
        }
        if ($filters['expanded'] && !$filters['page']) {
            $pairs = $this->query_search_analytics($access, $property, $start, $end, array('query', 'page'), 1000, $filters);
            $prior_pairs = $this->query_search_analytics($access, $property, $previous_start, $previous_end, array('query', 'page'), 1000, $filters);
            $sections['overlap'] = is_wp_error($pairs) || is_wp_error($prior_pairs) ? null : AISEO_Search_Opportunities::overlap($pairs, $prior_pairs);
        }
        $previous_queries = $this->query_search_analytics($access, $property, $previous_start, $previous_end, array('query'), self::QUERY_COMPARISON_LIMIT, $filters);
        $sections['query_changes'] = is_wp_error($previous_queries) ? null : $this->compare_rows($queries, $this->map_analytics_rows($previous_queries, 'query'), 'query');
        return $sections;
    }

    private function compare_rows($current, $previous, $label) {
        $new = array_column($current, null, 'label');
        $old = array_column($previous, null, 'label');
        $changes = array();
        foreach (array_keys($new + $old) as $key) {
            $clicks = $new[$key]['clicks'] ?? null;
            $prior_clicks = $old[$key]['clicks'] ?? null;
            $impressions = $new[$key]['impressions'] ?? null;
            $prior_impressions = $old[$key]['impressions'] ?? null;
            $changes[] = array(
                $label => (string) $key,
                'position' => $new[$key]['position'] ?? null,
                'previous_position' => $old[$key]['position'] ?? null,
                'clicks' => $clicks,
                'previous_clicks' => $prior_clicks,
                'click_change' => $clicks !== null && $prior_clicks !== null ? $clicks - $prior_clicks : null,
                'impressions' => $impressions,
                'previous_impressions' => $prior_impressions,
                'impression_change' => $impressions !== null && $prior_impressions !== null ? $impressions - $prior_impressions : null,
            );
        }
        return $changes;
    }

    /** Keep comparison sorting and pagination bounded and independent of Google. */
    public static function sort_page_changes($rows, $sort) {
        return self::sort_changes($rows, 'url', $sort);
    }

    public static function sort_changes($rows, $label, $sort) {
        $options = array(
            'gains' => array('click_change', -1),
            'losses' => array('click_change', 1),
            'impression-gains' => array('impression_change', -1),
            'impression-losses' => array('impression_change', 1),
            'clicks' => array('clicks', -1),
            'movement' => array('click_change', -1),
        );
        list($metric, $direction) = $options[$sort] ?? $options['gains'];
        usort($rows, static function ($first, $second) use ($metric, $direction, $label, $sort) {
            $a = $first[$metric];
            $b = $second[$metric];
            if ($a === null || $b === null) {
                return (($a === null) <=> ($b === null)) ?: strcmp($first[$label], $second[$label]);
            }
            if ($sort === 'movement') {
                return (abs($b) <=> abs($a)) ?: strcmp($first[$label], $second[$label]);
            }
            return ($a <=> $b) * $direction ?: strcmp($first[$label], $second[$label]);
        });
        return $rows;
    }

    /** Administrator-only cached actions. A dashboard read never makes an API call. */
    public function dashboard_opportunities() {
        $report = $this->detailed_report(null, true);
        $actions = array();
        foreach ($report['opportunities'] ?? array() as $action) {
            $post = $this->inspectable_post($action['url'], get_current_user_id());
            if ($post && !AISEO_Meta::post_is_noindex($post->ID)) {
                $actions[] = array('post_id' => $post->ID) + $action;
                if (count($actions) >= 5) {
                    break;
                }
            }
        }
        return $actions;
    }

    public function can_query_page($url) {
        return current_user_can('manage_options') && $this->inspectable_post($url, get_current_user_id()) !== null;
    }

    private function sitemap_status($access, $property) {
        $response = $this->google_json($access, 'https://www.googleapis.com/webmasters/v3/sites/' . rawurlencode($property) . '/sitemaps');
        if (is_wp_error($response)) {
            return null;
        }
        $sitemaps = array();
        foreach (array_slice((array) ($response['sitemap'] ?? array()), 0, 50) as $row) {
            $url = $this->report_url($row['path'] ?? '');
            if ($url !== '') {
                $sitemaps[] = array(
                    'url' => $url,
                    'pending' => ($row['isPending'] ?? false) === true,
                    'last_downloaded' => sanitize_text_field($row['lastDownloaded'] ?? ''),
                    'errors' => absint($row['errors'] ?? 0),
                    'warnings' => absint($row['warnings'] ?? 0),
                );
            }
        }
        return $sitemaps;
    }

    /**
     * @param string   $access Bearer token.
     * @param string   $property Search Console property identifier.
     * @param string   $start  Start date.
     * @param string   $end    End date.
     * @param string[] $dimensions Search Analytics dimensions.
     * @param int      $row_limit  Row cap.
     * @return array|WP_Error
     */
    private function query_search_analytics($access, $property, $start, $end, $dimensions, $row_limit, $filters = array()) {
        $site = rawurlencode($property);
        $body = array(
            'startDate' => $start,
            'endDate' => $end,
            'rowLimit' => absint($row_limit),
            'type' => 'web',
            'dataState' => 'final',
        );
        if (($filters['scope'] ?? '') === 'generativeAi') {
            $body['scope'] = 'generativeAi';
        }
        if ($dimensions) {
            $body['dimensions'] = $dimensions;
        }
        $rules = array();
        foreach (array('device', 'country', 'page') as $dimension) {
            if (!empty($filters[$dimension])) {
                $value = $dimension === 'device' ? strtoupper($filters[$dimension]) : $filters[$dimension];
                $rules[] = array('dimension' => $dimension, 'operator' => 'equals', 'expression' => $value);
            }
        }
        if (in_array($filters['scope'] ?? '', array('BRANDED', 'NON_BRANDED'), true)) {
            $rules[] = array('dimension' => 'brandedClassification', 'operator' => 'equals', 'expression' => $filters['scope']);
        }
        if ($rules) {
            $body['dimensionFilterGroups'] = array(array('groupType' => 'and', 'filters' => $rules));
        }
        $endpoint = 'https://www.googleapis.com/webmasters/v3/sites/' . $site . '/searchAnalytics/query';
        $decoded = $this->google_json($access, $endpoint, $body);
        if (is_wp_error($decoded)) {
            return $decoded;
        }
        $rows = array_slice((array) ($decoded['rows'] ?? array()), 0, $row_limit);
        // A second bounded request only when an administrator asks for more coverage.
        if (!empty($filters['expanded']) && count($rows) === $row_limit && count($dimensions) === 1
            && in_array($dimensions[0], array('page', 'query'), true)) {
            $body['startRow'] = $row_limit;
            $body['rowLimit'] = $dimensions[0] === 'page' ? 500 : 175;
            $more = $this->google_json($access, $endpoint, $body);
            if (!is_wp_error($more)) {
                $rows = array_merge($rows, array_slice((array) ($more['rows'] ?? array()), 0, $body['rowLimit']));
            } else {
                $this->sample_incomplete = true;
            }
        }
        if (isset($body['scope'])) {
            foreach ($rows as &$row) {
                unset($row['position']);
            }
            unset($row);
        }
        return $rows;
    }

    /** Read JSON from a fixed Google API endpoint. */
    private function google_json($access, $url, $body = null) {
        $args = array(
            'method' => $body === null ? 'GET' : 'POST',
            'timeout' => 10,
            'redirection' => 0,
            'headers' => array('Authorization' => 'Bearer ' . $access),
        );
        if ($body !== null) {
            $args['headers']['Content-Type'] = 'application/json';
            $args['body'] = wp_json_encode($body);
        }
        $response = wp_remote_request($url, $args);
        if (is_wp_error($response)) {
            return $response;
        }
        $code = wp_remote_retrieve_response_code($response);
        $decoded = json_decode(wp_remote_retrieve_body($response), true);
        if ($code < 200 || $code >= 300 || !is_array($decoded)) {
            $message = $decoded['error']['message'] ?? __('Google Search Console did not return data.', 'seo-wordpress');
            $reasons = is_array($decoded['error']['errors'] ?? null) ? array_column($decoded['error']['errors'], 'reason') : array();
            $delay = wp_remote_retrieve_header($response, 'retry-after');
            $retry = is_numeric($delay) ? (int) $delay : (is_string($delay) && $delay !== '' ? (int) strtotime($delay) - time() : 0);
            return new WP_Error('aiseo_gsc_api', sanitize_text_field($message), array(
                'status' => (int) $code,
                'quota' => ($decoded['error']['status'] ?? '') === 'RESOURCE_EXHAUSTED'
                    || (bool) array_intersect($reasons, array('quotaExceeded', 'dailyLimitExceeded', 'rateLimitExceeded', 'userRateLimitExceeded')),
                'retry_after' => max(0, min(DAY_IN_SECONDS, $retry)),
            ));
        }
        return $decoded;
    }

    private function analytics_metrics($row) {
        return array(
            'clicks' => is_numeric($row['clicks'] ?? null) ? max(0, (int) round((float) $row['clicks'])) : 0,
            'impressions' => is_numeric($row['impressions'] ?? null) ? max(0, (int) round((float) $row['impressions'])) : 0,
            'ctr' => is_numeric($row['ctr'] ?? null) ? min(1, max(0, (float) $row['ctr'])) : 0,
            'position' => is_numeric($row['position'] ?? null) ? max(0, (float) $row['position']) : null,
        );
    }

    /**
     * @param array  $rows Raw Google rows.
     * @param string $key  Search Analytics dimension.
     * @return array<int,array{label:string,clicks:int,impressions:int,ctr:float,position:float}>
     */
    private function map_analytics_rows($rows, $key) {
        $out = array();
        foreach ($rows as $row) {
            $value = $row['keys'][0] ?? '';
            if (!is_string($value) || $value === '') {
                continue;
            }
            if ($key === 'page') {
                $label = $this->report_url($value);
            } elseif ($key === 'query') {
                $label = preg_replace('/[\x00-\x1f\x7f]/', ' ', wp_check_invalid_utf8($value));
            } else {
                $label = sanitize_text_field($value);
            }
            if ($label === '') {
                continue;
            }
            $metrics = $this->analytics_metrics($row);
            if ($key === 'page' || $key === 'query') {
                unset($metrics['ctr']);
            }
            $out[] = array('label' => $label) + $metrics;
        }
        return $out;
    }

    private function report_url($value) {
        $parts = is_string($value) ? wp_parse_url($value) : false;
        return !empty($parts['host']) && !empty($parts['scheme']) && !isset($parts['user']) && !isset($parts['pass'])
            ? esc_url_raw($value, array('http', 'https')) : '';
    }

    /** Find high-impression, low-CTR pages that can be reviewed in the WordPress editor. */
    private function snippet_opportunities($pages) {
        $groups = array();
        $candidates = array();
        foreach (array_column($pages, null, 'label') as $row) {
            if ($row['impressions'] < 50 || !AISEO_Meta::is_site_url($row['label'])) {
                continue;
            }
            $position = $row['position'] ?? 0;
            $band = $position > 0 && $position <= 20 ? (int) ceil($position / 2) : 0;
            $groups[$band][] = $row;
        }
        foreach ($groups as $band => $group) {
            $clicks = array_sum(array_column($group, 'clicks'));
            $impressions = array_sum(array_column($group, 'impressions'));
            foreach ($group as $row) {
                $others = $impressions - $row['impressions'];
                // Exclude the page itself from its comparison set. Use the existing screen for sparse data.
                $peer = $band && count($group) >= 6 && $others >= 500
                    ? ($clicks - $row['clicks']) / $others : null;
                if ($row['clicks'] / $row['impressions'] < ($peer === null ? 0.02 : $peer * 0.75)) {
                    $candidates[] = array('peer_ctr' => $peer) + $row;
                }
            }
        }
        usort($candidates, static function ($first, $second) {
            return ($second['impressions'] <=> $first['impressions']) ?: strcmp($first['label'], $second['label']);
        });
        $opportunities = array();
        // Bound permalink resolution on large properties. Cache the result along with the report.
        foreach (array_slice($candidates, 0, 50) as $row) {
            $post_id = url_to_postid($row['label']);
            if (!$post_id || isset($opportunities[$post_id])) {
                continue;
            }
            $post = get_post($post_id);
            if (!$post || $post->post_status !== 'publish' || $post->post_password !== ''
                || !is_post_type_viewable($post->post_type) || AISEO_Meta::post_is_noindex($post_id)) {
                continue;
            }
            $row['post_id'] = $post_id;
            $row['ctr'] = $row['clicks'] / $row['impressions'];
            $opportunities[$post_id] = $row;
            if (count($opportunities) === 10) {
                break;
            }
        }
        return array_values($opportunities);
    }

    /**
     * @return string
     */
    private function client_secret() {
        $stored = get_option('aiseo_gsc_client_secret', '');
        if (!is_string($stored) || $stored === '') {
            return '';
        }
        return (string) AISEO_Helpers::decrypt_api_key($stored);
    }

    /**
     * @return string
     */
    private function refresh_token() {
        $stored = get_option('aiseo_gsc_refresh_token', '');
        if (!is_string($stored) || $stored === '') {
            return '';
        }
        return (string) AISEO_Helpers::decrypt_api_key($stored);
    }

    /**
     * @return string|WP_Error
     */
    private function access_token($generation) {
        $connection = $this->connection_id();
        $cached = get_transient('aiseo_gsc_access_token');
        if (is_array($cached) && ($cached['connection'] ?? '') === $connection && !empty($cached['token'])) {
            $token = AISEO_Helpers::decrypt_api_key($cached['token'], false);
            if ($token !== '') {
                return $token;
            }
        }
        $refresh = $this->refresh_token();
        if ($refresh === '') {
            return new WP_Error('aiseo_gsc_disconnected', __('Google Search Console is not connected.', 'seo-wordpress'));
        }
        $response = wp_remote_post(
            'https://oauth2.googleapis.com/token',
            array(
                'timeout' => 20,
                'redirection' => 0,
                'body' => array(
                    'client_id' => $this->client_id(),
                    'client_secret' => $this->client_secret(),
                    'refresh_token' => $refresh,
                    'grant_type' => 'refresh_token',
                ),
            )
        );
        if (is_wp_error($response)) {
            return $response;
        }
        $body = json_decode(wp_remote_retrieve_body($response), true);
        if ((int) wp_remote_retrieve_response_code($response) !== 200 || !is_array($body) || empty($body['access_token'])) {
            return new WP_Error('aiseo_gsc_refresh', __('Could not refresh the Search Console token.', 'seo-wordpress'));
        }
        $token = sanitize_text_field($body['access_token']);
        $expires = isset($body['expires_in']) ? absint($body['expires_in']) : 3500;
        $this->cache_access_token($token, $expires, $connection, $generation);
        return $token;
    }

    private function cache_access_token($token, $expires, $connection, $generation) {
        if ($token !== '' && $this->generation_is_current($generation) && $connection === $this->connection_id()) {
            $encrypted = AISEO_Helpers::encrypt_api_key($token);
            if ($encrypted !== '') {
                set_transient('aiseo_gsc_access_token', array('token' => $encrypted, 'connection' => $connection), max(1, $expires - 60));
            }
        }
    }
}

<?php
/**
 * Search Console movement, query drill-down, and background URL Inspection.
 *
 * Run with WP-CLI eval-file on a disposable WordPress installation as an administrator.
 * Google requests are intercepted before the WordPress HTTP client uses the network.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

$admin = get_current_user_id();
if (!current_user_can('manage_options') || !get_option('permalink_structure')) {
    WP_CLI::error('Run this test as an administrator on a disposable WordPress site with pretty permalinks.');
}

$pass = 0;
$check = static function ($condition, $description) use (&$pass) {
    if (!$condition) {
        throw new RuntimeException($description);
    }
    WP_CLI::log('PASS ' . ++$pass . ' ' . $description);
};
$gsc = new AISEO_Search_Console();
$hook = AISEO_Search_Console::WATCH_HOOK;
$watch_option = AISEO_Search_Console::WATCH_OPTION;
$generation_option = AISEO_Search_Console::GENERATION_OPTION;
$lock_option = AISEO_Search_Console::INSPECTION_LOCK;
$property = home_url('/');
$budget = 'aiseo_gsc_limit_' . md5($property);
$hour = $budget . '_' . (string) floor(time() / HOUR_IN_SECONDS);
$pause = $budget . '_pause';
$detail = 'aiseo_gsc_detailed_' . $admin;
$access = 'aiseo_gsc_access_token';
$transients = array(AISEO_Search_Console::TRANSIENT, $detail, $detail . '_site', 'aiseo_gsc_inspection_' . $admin, $access, $hour, $pause);
$options = array($watch_option, $generation_option, $lock_option);
$saved_options = array_map('get_option', $options);
$saved_transients = array_map('get_transient', $transients);
$saved_hook = wp_next_scheduled($hook);
$requests = array();
$inspections = array();
$auth = array();
$posts = array();
$checked_keys = array();
$refresh = 'test-google-account';
$nonce = substr(wp_generate_uuid4(), 0, 8);
$editor = 0;
$failure = '';
$fail_previous = false;
$fail_previous_queries = false;
$saved_cookie = $_COOKIE[LOGGED_IN_COOKIE] ?? null;
$session_a = wp_generate_password(43, false, false);
$session_b = wp_generate_password(43, false, false);
$oauth_key = 'aiseo_gsc_oauth_state_' . hash('sha256', $session_a);

try {
    $secret = defined('AISEO_ENCRYPTION_KEY') && AISEO_ENCRYPTION_KEY !== '' ? AISEO_ENCRYPTION_KEY : get_option('aiseo_encryption_key');
    $plaintext = 'example-key-1234';
    $first_block = str_pad('::', 16, 'a');
    $iv = openssl_decrypt($first_block, 'AES-256-ECB', $secret, OPENSSL_RAW_DATA | OPENSSL_ZERO_PADDING) ^ $plaintext;
    $encrypted = openssl_encrypt($plaintext, 'AES-256-CBC', $secret, OPENSSL_RAW_DATA, $iv);
    $check(substr($encrypted, 0, 2) === '::' && AISEO_Helpers::decrypt_api_key(base64_encode($encrypted . '::' . $iv)) === $plaintext
        && AISEO_Helpers::decrypt_api_key($plaintext) === $plaintext, 'Legacy credentials decrypt when their binary ciphertext includes the separator, and plaintext keys still work.');
    foreach ($transients as $key) {
        delete_transient($key);
    }
    wp_clear_scheduled_hook($hook);
    delete_option($watch_option);
    delete_option($lock_option);
    update_option($generation_option, 'qa-' . $nonce, false);
    $begin_oauth = new ReflectionMethod($gsc, 'begin_oauth_state');
    $consume_oauth = new ReflectionMethod($gsc, 'consume_oauth_state');
    if (PHP_VERSION_ID < 80100) {
        $begin_oauth->setAccessible(true);
        $consume_oauth->setAccessible(true);
    }
    $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($admin, time() + 600, 'logged_in', $session_a);
    $state_a = $begin_oauth->invoke($gsc);
    $state_b = $begin_oauth->invoke($gsc);
    $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($admin, time() + 600, 'logged_in', $session_b);
    $wrong_session = $consume_oauth->invoke($gsc, $state_b);
    $_COOKIE[LOGGED_IN_COOKIE] = wp_generate_auth_cookie($admin, time() + 600, 'logged_in', $session_a);
    $check($state_a !== '' && $state_a !== $state_b && $wrong_session === null
        && $consume_oauth->invoke($gsc, $state_a) === null && $consume_oauth->invoke($gsc, $state_b) === 'qa-' . $nonce
        && $consume_oauth->invoke($gsc, $state_b) === null, 'OAuth state is unique per attempt, session-bound, and single use.');
    $stale_state = $begin_oauth->invoke($gsc);
    AISEO_Search_Console::invalidate_connection();
    $check($consume_oauth->invoke($gsc, $stale_state) === null, 'A connection change invalidates an authorization started earlier.');
    update_option($generation_option, 'qa-' . $nonce, false);
    $create = static function ($suffix, $extra = array()) use ($admin, $nonce, &$posts) {
        $id = wp_insert_post($extra + array(
            'post_title' => 'QA Search Console ' . $nonce . ' ' . $suffix,
            'post_type' => 'page', 'post_status' => 'publish', 'post_author' => $admin,
        ), true);
        if (is_wp_error($id) || !$id) {
            throw new RuntimeException('Could not create a page fixture.');
        }
        $posts[] = $id;
        return $id;
    };
    $gain = $create('gain', array('post_name' => 'qa-' . $nonce . '-雪'));
    $loss = $create('loss');
    $only_current = $create('new');
    $only_prior = $create('prior');
    $protected = $create('protected', array('post_password' => 'private'));
    $exact_gain = add_query_arg('variant', 'example', get_permalink($gain));
    $row = static function ($url, $clicks, $impressions) {
        return array('keys' => array($url), 'clicks' => $clicks, 'impressions' => $impressions, 'position' => 7.1);
    };
    $current = array($row($exact_gain, 13, 90), $row(get_permalink($loss), 0, 6), $row(get_permalink($only_current), 4, 10));
    $prior = array($row($exact_gain, 3, 40), $row(get_permalink($loss), 15, 10), $row(get_permalink($only_prior), 9, 80));
    // Force more than 15 table rows without creating 15 additional visible posts.
    for ($i = 0; $i < 14; $i++) {
        $current[] = $row(home_url('/qa-unused-' . $nonce . '-' . $i . '/'), 1, 1);
    }
    add_filter('pre_option_aiseo_gsc_property', static function () use (&$property) { return $property; });
    add_filter('pre_option_aiseo_gsc_client_id', static function () { return 'test-client'; });
    $encrypted_secret = AISEO_Helpers::encrypt_api_key('test-secret');
    $encrypted_refresh = AISEO_Helpers::encrypt_api_key($refresh);
    add_filter('pre_option_aiseo_gsc_client_secret', static function () use ($encrypted_secret) { return $encrypted_secret; });
    add_filter('pre_option_aiseo_gsc_refresh_token', static function () use (&$encrypted_refresh) { return $encrypted_refresh; });
    add_filter('pre_http_request', static function ($response, $args, $url) use (
        &$requests, &$inspections, &$auth, &$failure, &$fail_previous, &$fail_previous_queries, $current, $prior, $row, $generation_option, $nonce
    ) {
        $data = array();
        $status = 200;
        $headers = array();
        if ($url === 'https://oauth2.googleapis.com/token') {
            $auth[] = $args;
            $data = array('access_token' => 'bearer-' . $args['body']['refresh_token'], 'expires_in' => 3600);
        } elseif ($url === 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect') {
            $body = json_decode($args['body'], true);
            $inspections[] = $body + array('authorization' => $args['headers']['Authorization']);
            $data = array('inspectionResult' => array('indexStatusResult' => array('coverageState' => 'Indexed')));
            if ($failure === 'rate') {
                $status = 429;
                $headers = array('retry-after' => '1200');
            } elseif ($failure === 'quota') {
                $status = 403;
                $data = array('error' => array('errors' => array(array('reason' => 'quotaExceeded'))));
            } elseif ($failure === 'unavailable') {
                $status = 500;
            } elseif ($failure === 'concurrent') {
                global $wpdb;
                // Simulate another request changing the connection without clearing this worker's option cache.
                $wpdb->update($wpdb->options, array('option_value' => 'other-' . $nonce), array('option_name' => $generation_option));
            }
        } elseif (strpos($url, 'https://www.googleapis.com/webmasters/v3/sites/') === 0) {
            $body = json_decode($args['body'] ?? '', true);
            $requests[] = array('body' => $body, 'url' => $url);
            $dimension = $body['dimensions'][0] ?? '';
            $age = (new DateTimeImmutable($body['endDate'] ?? 'now'))->diff(new DateTimeImmutable('today'))->days;
            if ($dimension === 'page' && $age > 20 && $fail_previous) {
                return new WP_Error('mock_previous_page_error');
            }
            $rows = $dimension === 'page' ? ($age > 20 ? $prior : $current) : array($row('example query', 17, 110));
            if ($dimension === 'query') {
                if ($age > 20 && $fail_previous_queries) {
                    return new WP_Error('mock_previous_query_error');
                }
                $rows = $age > 20
                    ? array($row('example query', 30, 140), $row('prior only', 1, 30), $row('123', 0, 30))
                    : array($row('example query', 17, 110), $row('=SUM(1,2)', 1, 10), $row('123', 6, 40));
            }
            $data = isset($body['endDate']) ? array('rows' => $rows) : array('sitemap' => array());
        } else {
            return new WP_Error('qa_unexpected_url', $url);
        }
        return array('response' => array('code' => $status), 'body' => wp_json_encode($data), 'headers' => $headers);
    }, 10, 3);

    $report = $gsc->detailed_report(array('days' => 90, 'device' => 'mobile', 'country' => 'GBR'));
    $changes = array_column($report['page_changes'], null, 'url');
    $check(count($requests) === 10 && count($auth) === 1 && $auth[0]['redirection'] === 0,
        'Site comparisons use ten Google data requests and one separately bounded OAuth refresh.');
    $check($changes[$exact_gain]['click_change'] === 10 && $changes[$exact_gain]['impression_change'] === 50
        && $changes[get_permalink($loss)]['clicks'] === 0 && $changes[get_permalink($loss)]['click_change'] === -15,
        'The exact page URL is preserved and explicit zero metrics produce a measured loss.');
    $check($changes[get_permalink($only_prior)]['clicks'] === null && $changes[get_permalink($only_prior)]['click_change'] === null
        && $changes[get_permalink($only_current)]['previous_clicks'] === null && $changes[get_permalink($only_current)]['impression_change'] === null,
        'Missing sample rows never become measured zeros.');
    $sorted_gains = AISEO_Search_Console::sort_page_changes($report['page_changes'], 'gains');
    $sorted_losses = AISEO_Search_Console::sort_page_changes($report['page_changes'], 'losses');
    $check($sorted_gains[0]['url'] === $exact_gain && $sorted_losses[0]['url'] === get_permalink($loss)
        && end($sorted_losses)['click_change'] === null, 'Sorted gains and losses place measured changes ahead of missing values.');
    $csv_rows = static function ($csv) {
        return array_map(static function ($line) {
            return str_getcsv($line, ',', '"', '');
        }, explode("\r\n", rtrim((string) $csv, "\r\n")));
    };
    $page_rows = $csv_rows($gsc->report_csv($report['report_id'], 'page-changes', true, 'losses'));
    $check(count($page_rows) === count($changes) + 1 && $page_rows[1][0] === get_permalink($loss)
        && $page_rows[1][1] === '0' && $page_rows[1][3] === '-15'
        && end($page_rows)[3] === '' && array_slice($page_rows[1], 7, 4) === array($report['start'], $report['end'], 'mobile', 'gbr')
        && array_slice($page_rows[1], 11, 2) === array($report['previous']['start'], $report['previous']['end'])
        && count($requests) === 10, 'Page CSV includes every sorted page, keeps negative changes numeric, preserves blanks and dates, and skips Google requests.');
    $query_changes = array_column($report['query_changes'], null, 'query');
    $prior_query_body = $requests[9]['body'];
    $sorted_queries = AISEO_Search_Console::sort_changes($report['query_changes'], 'query', 'movement');
    $check($prior_query_body['rowLimit'] === 25 && $prior_query_body['dimensions'] === array('query')
        && $prior_query_body['startDate'] === $report['previous']['start'] && $prior_query_body['endDate'] === $report['previous']['end']
        && $prior_query_body['dimensionFilterGroups'] === $requests[1]['body']['dimensionFilterGroups']
        && $sorted_queries[0]['click_change'] === -13 && $sorted_queries[1]['query'] === '123'
        && $query_changes[123]['previous_clicks'] === 0 && $query_changes['prior only']['click_change'] === null
        && $query_changes['=SUM(1,2)']['previous_clicks'] === null,
        'Query comparison preserves exact dates, filters, zeroes and absent samples, and orders measured changes first.');
    $_GET['gsc_report'] = 'site-detailed';
    ob_start();
    require_once dirname(__DIR__) . '/admin/views/monitoring.php';
    $first_page = ob_get_clean();
    $_GET['gsc_paged'] = '2';
    ob_start();
    aiseo_render_monitoring_view();
    $second_page = ob_get_clean();
    unset($_GET['gsc_report'], $_GET['gsc_paged']);
    $check(count($requests) === 10 && strpos($first_page, 'Page 1 of 2') !== false && strpos($second_page, 'Page 2 of 2') !== false
        && strpos($first_page, 'name="site_query"') !== false && strpos($first_page, 'View queries') !== false
        && strpos($first_page, 'Download page changes CSV') !== false && strpos($first_page, 'Download queries CSV') !== false
        && strpos($first_page, 'Query gains and losses') !== false && strpos($first_page, 'Download query changes CSV') !== false,
        'Page sorting, pagination, and downloads appear with the drill-down without new Google requests.');

    // Simulate opening a comparison cached before the Pacific date rolled over.
    $cached = get_transient($detail . '_site');
    $cached['end'] = (new DateTimeImmutable($cached['end']))->modify('-1 day')->format('Y-m-d');
    set_transient($detail . '_site', $cached, HOUR_IN_SECONDS);
    $page_report = $gsc->detailed_report(array('page' => $exact_gain, 'days' => 28, 'device' => 'tablet'), false, $report['report_id']);
    $applied = array_column($requests[10]['body']['dimensionFilterGroups'][0]['filters'], 'expression', 'dimension');
    $prior_query_page = array_column($requests[18]['body']['dimensionFilterGroups'][0]['filters'], 'expression', 'dimension');
    $check(count($requests) === 19 && $page_report['end'] === $cached['end'] && $page_report['filters']['days'] === 90
        && $applied === array('device' => 'MOBILE', 'country' => 'gbr', 'page' => $exact_gain)
        && $prior_query_page === $applied && $gsc->detailed_report(null, true) === $cached,
        'Query drill-down keeps the exact saved dates and applies the page filter to both samples in nine data requests.');
    $query_rows = $csv_rows($gsc->report_csv($page_report['report_id'], 'queries'));
    $check(count($query_rows) === 4 && $query_rows[1][0] === 'example query' && $query_rows[2][0] === "'=SUM(1,2)"
        && array_slice($query_rows[1], 1) === array('17', '110', '7.1', $page_report['start'], $page_report['end'], 'mobile', 'gbr', $exact_gain)
        && $gsc->report_csv($report['report_id'], 'queries') === null
        && $gsc->report_csv($page_report['report_id'], 'page-changes') === null && count($requests) === 19,
        'Query CSV escapes spreadsheet formulas, preserves page filters, and rejects stale reports and unavailable tables.');
    $movement = $csv_rows($gsc->report_csv($page_report['report_id'], 'query-changes', false, 'movement'));
    $check(count($movement) === 5 && $movement[1][0] === 'example query' && $movement[1][3] === '-13'
        && $movement[3][0] === "'=SUM(1,2)" && $movement[3][2] === '' && end($movement[1]) === $exact_gain
        && $movement[1][11] === $page_report['previous']['start'] && count($requests) === 19,
        'Query movement export preserves spreadsheet safety, page scope, both dates and negative or absent values.');
    wp_set_current_user(0);
    $check($gsc->report_csv($page_report['report_id'], 'queries') === null, 'An unauthenticated request cannot read a cached export.');
    wp_set_current_user($admin);
    $fail_previous = true;
    $fail_previous_queries = true;
    $incomplete = $gsc->detailed_report(array('days' => 28));
    $check($incomplete['page_changes'] === null && $incomplete['query_changes'] === null && $incomplete['clicks'] === 17
        && $gsc->report_csv($incomplete['report_id'], 'query-changes') === null,
        'Previous sample failures leave current totals usable and disable unavailable comparisons.');
    $before_expired_tab = count($requests);
    $expired = $gsc->detailed_report(array('page' => $exact_gain), false, $report['report_id']);
    $check(is_wp_error($expired) && $expired->get_error_code() === 'aiseo_gsc_report_expired' && count($requests) === $before_expired_tab,
        'A stale browser tab cannot drill into a different comparison after a report reruns.');
    $property = home_url('/' . get_post_field('post_name', $gain));
    $check($gsc->detailed_report() === null && $gsc->can_query_page($exact_gain) && !$gsc->can_query_page(get_permalink($loss))
        && is_wp_error($gsc->detailed_report(array('page' => get_permalink($loss)))), 'A URL-prefix property covers its exact path and excludes other WordPress pages.');
    $property = home_url('/qa-' . $nonce . '-');
    $check(!$gsc->can_query_page($exact_gain), 'A URL-prefix property excludes similarly named sibling paths.');
    $property = 'sc-domain:' . wp_parse_url(home_url('/'), PHP_URL_HOST);
    $check($gsc->can_query_page($exact_gain) && !$gsc->can_query_page('https://unrelated.invalid/page'),
        'A domain property also requires the page to belong to this WordPress site.');
    $property = home_url('/');
    $refresh = 'rotated-google-account';
    $encrypted_refresh = AISEO_Helpers::encrypt_api_key($refresh);
    $check($gsc->detailed_report() === null && $gsc->detailed_report(null, true) === null, 'A different OAuth account cannot read previous reports.');
    $check($gsc->refresh()['clicks'] === 17 && count($auth) === 2 && $auth[1]['body']['refresh_token'] === $refresh,
        'Rotating the refresh token forces a fresh OAuth access token.');
    $cached_token = get_transient($access);
    $check(isset($cached_token['token']) && AISEO_Helpers::decrypt_api_key($cached_token['token'], false) === 'bearer-' . $refresh,
        'Only authenticated ciphertext is stored in the access token cache.');

    $columns = new AISEO_Admin_Columns();
    $check(isset($columns->bulk_actions(array())['aiseo_watch_inspection']), 'A connected administrator sees the inspection action on the post list.');
    add_option($lock_option, array('owner' => $nonce, 'expires' => time() + MINUTE_IN_SECONDS), '', false);
    $busy = $gsc->add_watch_posts(array($gain));
    $check(is_wp_error($busy) && $busy->get_error_code() === 'watch_busy' && !$gsc->watched_pages(), 'Bulk scheduling respects the shared inspection lock.');
    delete_option($lock_option);
    $bulk = $gsc->add_watch_posts(array($gain, $gain, $loss, $protected));
    $watch = get_option($watch_option);
    $check($bulk === array('added' => 2, 'skipped' => 1) && array_keys($watch['posts']) === array($gain, $loss)
        && !$watch['priority'][$gain] && wp_next_scheduled($hook) && !$inspections, 'Bulk scheduling deduplicates, skips protected pages, and defers Google requests.');
    $check($gsc->add_watch_posts(array($gain)) === array('added' => 0, 'skipped' => 1)
        && $gsc->change_watch('', $gain) && $gsc->change_watch('', $loss) && !wp_next_scheduled($hook), 'Re-adding a watched page leaves it alone and bulk additions can be removed.');
    $missing_ids = range(1000000, 1000000 + AISEO_Search_Console::WATCH_LIMIT - 1);
    $check($gsc->add_watch_posts(array_merge($missing_ids, array($gain))) === array('added' => 1, 'skipped' => count($missing_ids))
        && $gsc->change_watch('', $gain), 'Ineligible selections do not consume slots ahead of an eligible post.');
    $old_request = $_REQUEST;
    try {
        $_REQUEST['_wpnonce'] = wp_create_nonce('bulk-posts');
        $redirect = $columns->handle_bulk_actions(admin_url('edit.php?aiseo_watch_error=watch_busy'), 'aiseo_watch_inspection', array($gain, $protected));
        parse_str((string) wp_parse_url($redirect, PHP_URL_QUERY), $notice);
        $check(($notice['aiseo_watch_added'] ?? '') === '1' && ($notice['aiseo_watch_skipped'] ?? '') === '1'
            && !isset($notice['aiseo_watch_error']) && $gsc->change_watch('', $gain), 'The nonce-checked WordPress bulk handler replaces stale feedback with both counts.');
    } finally {
        $_REQUEST = $old_request;
    }

    $check(is_wp_error($gsc->change_watch(get_permalink($protected))) && $gsc->change_watch(get_permalink($gain))
        && $gsc->change_watch(get_permalink($loss)) && $gsc->change_watch(get_permalink($only_current))
        && $gsc->change_watch(get_permalink($only_prior)) && wp_next_scheduled($hook) && !$inspections,
        'Scheduling is explicit, excludes protected pages, and defers Google requests to cron.');
    $watch = get_option($watch_option);
    foreach (array($gain, $loss, $only_current, $only_prior) as $post_id) {
        $checked_keys[$post_id] = 'aiseo_gsc_watch_' . hash('sha256', implode("\n", array(
            $watch['connection'], $watch['property'], $post_id, get_permalink($post_id),
        )));
    }
    wp_set_current_user(0);
    do_action($hook);
    wp_set_current_user($admin);
    $check(count($inspections) === 3 && $inspections[0]['authorization'] === 'Bearer bearer-' . $refresh
        && $gsc->watched_pages()[0]['saved']['report']['coverage'] === 'Indexed',
        'Cron runs three authorized checks using the current account, even with no viewer logged in.');
    do_action($hook);
    do_action($hook);
    $check(count($inspections) === 4 && count($gsc->watched_pages()) === 4, 'A second run handles pending pages and daily scheduling prevents duplicates.');

    $previous = get_transient($checked_keys[$gain]);
    set_transient($checked_keys[$gain], array('attempted' => time() - DAY_IN_SECONDS - 1) + array('report' => $previous['report']), WEEK_IN_SECONDS);
    $failure = 'unavailable';
    do_action($hook);
    $after_failure = get_transient($checked_keys[$gain]);
    $check($after_failure['failed'] && $after_failure['report'] === $previous['report'], 'A failed check retains the last successful status and time.');

    add_option($lock_option, array('owner' => 'test-lock', 'expires' => time() + 60), '', false);
    $busy = $gsc->inspect_page(get_permalink($gain));
    delete_option($lock_option);
    $check(is_wp_error($busy) && $busy->get_error_code() === 'watch_busy' && count($inspections) === 5,
        'Manual checks cannot bypass an active recurring worker lock.');
    set_transient($hour, AISEO_Search_Console::INSPECTION_HOURLY_LIMIT, HOUR_IN_SECONDS);
    $blocked = $gsc->inspect_page(get_permalink($gain));
    $check(is_wp_error($blocked) && $blocked->get_error_code() === 'aiseo_gsc_inspection_quota' && count($inspections) === 5,
        'The hourly property cap blocks manual requests before Google is contacted.');
    delete_transient($hour);
    foreach (array($gain, $loss) as $post_id) {
        delete_transient($checked_keys[$post_id]);
    }
    $failure = 'rate';
    do_action($hook);
    $blocked = $gsc->inspect_page(get_permalink($gain));
    $check(is_wp_error($blocked) && count($inspections) === 6 && get_transient($pause)
        && (wp_using_ext_object_cache() || (int) get_option('_transient_timeout_' . $pause) >= time() + 1198),
        'Google 429 aborts the batch and its Retry-After also blocks manual requests.');
    delete_transient($pause);
    $failure = 'quota';
    do_action($hook);
    $check(count($inspections) === 7 && get_transient($pause), 'Google 403 quota responses pause the rest of the batch.');
    delete_transient($pause);
    $failure = 'concurrent';
    do_action($hook);
    $check(count($inspections) === 8 && get_option($generation_option) === 'qa-' . $nonce
        && !get_transient($checked_keys[$gain]), 'A stale worker detects another request changing a cached connection and drops its completed result.');
    wp_cache_delete($generation_option, 'options');
    $check($gsc->watched_pages() === array() && $gsc->get_cached_summary() === null, 'A new connection generation isolates the old watch and summary caches.');
    do_action('update_option_aiseo_gsc_property');
    $check(!wp_next_scheduled($hook) && !get_option($watch_option), 'Property changes clear scheduled consent and unschedule cron.');

    $failure = '';
    $ephemeral_user = 'qa-gsc-' . $nonce;
    $editor = wp_insert_user(array('user_login' => $ephemeral_user, 'user_pass' => wp_generate_password(), 'role' => 'administrator'));
    if (is_wp_error($editor)) {
        throw new RuntimeException('Cannot create the user fixture.');
    }
    wp_set_current_user($editor);
    $check($gsc->change_watch(get_permalink($gain)) === true, 'A separate administrator can authorize recurring checks.');
    wp_set_current_user($admin);
    (new WP_User($editor))->set_role('subscriber');
    wp_set_current_user($editor);
    $check(!isset($columns->bulk_actions(array())['aiseo_watch_inspection'])
        && is_wp_error($gsc->add_watch_posts(array($loss))), 'Subscribers cannot see or run bulk watch scheduling.');
    wp_set_current_user($admin);
    do_action($hook);
    $check(count($inspections) === 8 && ($gsc->watched_pages()[0]['url'] ?? null) === '', 'Cron skips a page when the authorizer loses access.');
    $check($gsc->change_watch('', $gain) && !wp_next_scheduled($hook) && !$gsc->watched_pages(), 'Removing the last page stops the scheduled job.');

    $check($gsc->change_watch(get_permalink($gain)) === true, 'The administrator can opt in again after removing a page.');
    $former_url = get_permalink($gain);
    wp_update_post(array('ID' => $gain, 'post_name' => 'qa-' . $nonce . '-new-permalink'));
    $new_url = get_permalink($gain);
    do_action($hook);
    $current_watch = get_option($watch_option);
    $checked_keys[] = 'aiseo_gsc_watch_' . hash('sha256', implode("\n", array($current_watch['connection'], $property, $gain, $new_url)));
    $check($new_url !== $former_url && end($inspections)['inspectionUrl'] === $new_url
        && $gsc->watched_pages()[0]['saved']['report']['url'] === $new_url, 'Cron sends the current permalink after a slug changes.');
    wp_update_post(array('ID' => $gain, 'post_status' => 'draft'));
    $before_draft = count($inspections);
    do_action($hook);
    $check(count($inspections) === $before_draft && $gsc->watched_pages()[0]['url'] === '', 'A page that becomes a draft is ineligible for future checks.');
    for ($i = 1; $i < AISEO_Search_Console::WATCH_LIMIT - 1; $i++) {
        if (is_wp_error($gsc->change_watch(get_permalink($create('cap ' . $i))))) {
            throw new RuntimeException('The watchlist rejected a page below its limit.');
        }
    }
    $last_slot = $create('last slot');
    $beyond_cap = $create('beyond cap');
    $check($gsc->add_watch_posts(array($protected, $last_slot, $beyond_cap)) === array('added' => 1, 'skipped' => 2)
        && isset(get_option($watch_option)['posts'][$last_slot])
        && !isset(get_option($watch_option)['posts'][$beyond_cap]), 'The bulk action fills only the remaining watchlist slots.');
    $overflow = $gsc->change_watch(get_permalink($beyond_cap));
    $check(count($gsc->watched_pages()) === AISEO_Search_Console::WATCH_LIMIT && is_wp_error($overflow)
        && $overflow->get_error_code() === 'watch_limit' && count($inspections) === $before_draft, 'The watchlist caps the number of entries without contacting Google.');

    delete_option($watch_option);
    wp_clear_scheduled_hook($hook);
    delete_transient($hour);
    $before_once = count($inspections);
    $check(isset($columns->bulk_actions(array())['aiseo_check_inspection_once']), 'A connected administrator sees the one-time bulk action.');
    $old_request = $_REQUEST;
    try {
        $_REQUEST['_wpnonce'] = wp_create_nonce('bulk-posts');
        $redirect = $columns->handle_bulk_actions(admin_url('edit.php'), 'aiseo_check_inspection_once', array($loss, $protected, $gain));
        parse_str((string) wp_parse_url($redirect, PHP_URL_QUERY), $notice);
        $once_watch = get_option($watch_option);
        $check(($notice['aiseo_watch_added'] ?? '') === '1' && ($notice['aiseo_watch_skipped'] ?? '') === '2'
            && ($notice['aiseo_watch_once'] ?? '') === '1' && count($inspections) === $before_once
            && empty($once_watch['posts']) && ($once_watch['once'][$loss]['owner'] ?? 0) === $admin,
            'The nonce-checked action skips drafts and protected pages and never stores a one-time job as a recurring subscription.');
    } finally {
        $_REQUEST = $old_request;
    }
    wp_clear_scheduled_hook($hook);
    $check($gsc->add_watch_posts(array($loss), true) === array('added' => 0, 'skipped' => 1)
        && wp_next_scheduled($hook), 'Reselecting a pending URL repairs a missing cron event without duplicating the check.');
    set_transient($pause, true, MINUTE_IN_SECONDS);
    do_action($hook);
    $check(empty($gsc->watched_pages()[0]['once']['attempted']) && count($inspections) === $before_once,
        'A quota pause leaves the one-time check pending and makes no request.');
    delete_transient($pause);
    $block_save = static function ($new, $old) { return $old; };
    $prior_budget = (int) get_transient($hour);
    add_filter('pre_update_option_' . $watch_option, $block_save, 10, 2);
    do_action($hook);
    remove_filter('pre_update_option_' . $watch_option, $block_save, 10);
    $check(empty($gsc->watched_pages()[0]['once']['attempted']) && count($inspections) === $before_once
        && (int) get_transient($hour) === $prior_budget,
        'A failed claim sends nothing and leaves both the one-time job and the request budget available.');
    do_action($hook);
    $once_watch = get_option($watch_option);
    $once_key = 'aiseo_gsc_watch_' . hash('sha256', implode("\n", array($once_watch['connection'], $property, $loss, get_permalink($loss))));
    $checked_keys[] = $once_key;
    $check(count($inspections) === $before_once + 1 && $gsc->watched_pages()[0]['saved']['report']['url'] === get_permalink($loss)
        && !wp_next_scheduled($hook), 'A one-time check retains the shared inspection result and stops an idle cron.');
    $read_counts = array(count($auth), count($inspections), count($requests), (int) get_transient($hour));
    $render_column = static function ($id, $column = 'aiseo_google_index') use ($columns) {
        ob_start();
        $columns->column_content($column, $id);
        return ob_get_clean();
    };
    $first_saved = get_transient($once_key);
    $result = $gsc->cached_watch_status($loss);
    $column = $render_column($loss);
    $check(isset($columns->columns(array('title' => 'Title'))['aiseo_google_index'])
        && in_array('aiseo_google_index', $columns->default_hidden_columns(array(), (object) array('base' => 'edit', 'post_type' => 'page')), true)
        && $result === array('coverage' => 'Indexed', 'checked' => $first_saved['report']['checked'], 'failed' => false)
        && strpos($column, 'Indexed') !== false && strpos($column, 'Checked') !== false
        && strpos($render_column($loss, 'aiseo_index'), 'aiseo-col-index') !== false,
        'Screen Options offers saved Google coverage and date separately from the local directive.');
    $check($gsc->cached_watch_status($protected) === null && $gsc->cached_watch_status($beyond_cap) === null
        && $render_column($beyond_cap) === 'No saved result', 'Untracked rows have no saved status.');

    $manual_key = 'aiseo_gsc_inspection_' . $admin;
    set_transient($manual_key, $first_saved['report'], HOUR_IN_SECONDS);
    $check($gsc->inspect_page() === $first_saved['report'], 'A current saved manual report remains readable.');
    $old_address = add_query_arg('page_id', $loss, home_url('/'));
    set_transient($manual_key, array('url' => $old_address) + $first_saved['report'], HOUR_IN_SECONDS);
    $check(url_to_postid($old_address) === $loss && $gsc->inspect_page() === null,
        'An old manual report for a plain permalink is hidden even when WordPress resolves its alias.');
    delete_transient($manual_key);

    $stale = $first_saved;
    $stale['report']['checked'] = time() - 3 * DAY_IN_SECONDS - 1;
    $stale['report']['coverage'] = '<em>Saved coverage</em>';
    $stale['failed'] = true;
    set_transient($once_key, $stale, WEEK_IN_SECONDS);
    $column = $render_column($loss);
    $check(strpos($column, 'Stale result') !== false && strpos($column, 'Last attempt failed') !== false
        && strpos($column, '&lt;em&gt;Saved coverage&lt;/em&gt;') !== false
        && $gsc->cached_watch_status($loss)['checked'] === $stale['report']['checked'],
        'A failed refresh keeps the last success and its date, and escapes saved coverage.');
    set_transient($once_key, $first_saved, WEEK_IN_SECONDS);
    $prior_slug = get_post($loss)->post_name;
    wp_update_post(array('ID' => $loss, 'post_name' => $prior_slug . '-changed'));
    $check($gsc->cached_watch_status($loss) === null, 'Changing the permalink hides the previous URL result.');
    wp_update_post(array('ID' => $loss, 'post_name' => $prior_slug, 'post_password' => 'fixture-protected'));
    $check($gsc->cached_watch_status($loss) === null, 'A newly protected post hides its saved result.');
    wp_update_post(array('ID' => $loss, 'post_password' => ''));

    $current_property = $property;
    $property = home_url('/unrelated-property/');
    $check($gsc->cached_watch_status($loss) === null, 'Changing the selected property hides old results.');
    $property = $current_property;
    $generation = get_option($generation_option);
    update_option($generation_option, 'different-column-generation-' . $nonce, false);
    $check($gsc->cached_watch_status($loss) === null, 'Changing the connection generation hides old results.');
    update_option($generation_option, $generation, false);
    $expired_once = $once_watch;
    $expired_once['once'][$loss]['attempted'] = time() - WEEK_IN_SECONDS - 1;
    update_option($watch_option, $expired_once, false);
    $check($gsc->cached_watch_status($loss) === null, 'An expired one-time row hides a result that still exists in cache.');
    $promoted = $once_watch;
    unset($promoted['once'][$loss]);
    $promoted['posts'][$loss] = $admin;
    update_option($watch_option, $promoted, false);
    $check($gsc->cached_watch_status($loss) === $result, 'Recurring checks use the same saved status.');
    update_option($watch_option, $once_watch, false);

    (new WP_User($editor))->set_role('editor');
    wp_set_current_user($editor);
    $check(current_user_can('edit_post', $loss) && !isset($columns->columns(array('title' => 'Title'))['aiseo_google_index'])
        && $gsc->cached_watch_status($loss) === null && strpos($render_column($loss), 'Indexed') === false,
        'Editors with access to the post cannot see the Search Console property result.');
    wp_set_current_user($admin);
    $revoked = $once_watch;
    $revoked['once'][$loss]['owner'] = $editor;
    update_option($watch_option, $revoked, false);
    $check($gsc->cached_watch_status($loss) === null, 'A check is hidden when its owner lacks administrator authority.');
    update_option($watch_option, $once_watch, false);
    $deny_edit = static function ($caps, $cap, $user, $args) use ($loss, $admin) {
        return $cap === 'edit_post' && $user === $admin && ($args[0] ?? 0) === $loss ? array('do_not_allow') : $caps;
    };
    add_filter('map_meta_cap', $deny_edit, 10, 4);
    $check($gsc->cached_watch_status($loss) === null && strpos($render_column($loss), 'Indexed') === false,
        'Post-level capability checks still apply to an administrator.');
    remove_filter('map_meta_cap', $deny_edit, 10);
    (new WP_User($editor))->set_role('subscriber');
    $check($read_counts === array(count($auth), count($inspections), count($requests), (int) get_transient($hour))
        && get_option($watch_option) === $once_watch && !wp_next_scheduled($hook),
        'Reading and rendering saved status changes no quota, queue or scheduled event and sends no HTTP.');
    delete_transient($once_key);
    do_action($hook);
    $check(count($inspections) === $before_once + 1 && !empty($gsc->watched_pages()[0]['once']['attempted']),
        'Losing the cached result does not cause a completed one-time check to run again.');
    $check($gsc->add_watch_posts(array($loss), true) === array('added' => 1, 'skipped' => 0) && wp_next_scheduled($hook),
        'An explicit selection can queue another check after a completed attempt.');
    $failure = 'rate';
    do_action($hook);
    $failure = '';
    do_action($hook);
    $check(count($inspections) === $before_once + 2 && !empty($gsc->watched_pages()[0]['saved']['failed'])
        && get_transient($pause) && !wp_next_scheduled($hook), 'Google rate limiting records an attempted one-time check without automatic reruns.');
    delete_transient($pause);
    $check($gsc->add_watch_posts(array($loss)) === array('added' => 1, 'skipped' => 0)
        && $gsc->watched_pages()[0]['once'] === null, 'A user can promote a one-time check to the recurring watchlist.');
    $check($gsc->add_watch_posts(array($loss), true) === array('added' => 0, 'skipped' => 1)
        && $gsc->watched_pages()[0]['once'] === null, 'A one-time selection preserves an existing recurring schedule.');

    $check($gsc->add_watch_posts(array($only_current), true) === array('added' => 1, 'skipped' => 0), 'A one-time check can coexist with recurring schedules.');
    wp_update_post(array('ID' => $only_current, 'post_status' => 'draft'));
    do_action($hook);
    $check(count($inspections) === $before_once + 2 && $gsc->watched_pages()[1]['url'] === '',
        'A page that becomes a draft after booking is no longer sent to Google.');
    $expired_watch = get_option($watch_option);
    $expired_watch['once'][$only_current]['queued'] = time() - WEEK_IN_SECONDS - 1;
    update_option($watch_option, $expired_watch, false);
    do_action($hook);
    $check(count($gsc->watched_pages()) === 1 && !isset(get_option($watch_option)['once'][$only_current]) && wp_next_scheduled($hook),
        'An expired one-time check frees its slot without interrupting recurring inspections.');

    (new WP_User($editor))->set_role('administrator');
    wp_set_current_user($editor);
    $check($gsc->add_watch_posts(array($only_prior), true) === array('added' => 1, 'skipped' => 0),
        'A one-time check retains the administrator who authorized it.');
    wp_set_current_user($admin);
    (new WP_User($editor))->set_role('subscriber');
    wp_set_current_user($editor);
    $check(!isset($columns->bulk_actions(array())['aiseo_check_inspection_once'])
        && is_wp_error($gsc->add_watch_posts(array($beyond_cap), true)), 'Subscribers cannot see or use the one-time action.');
    wp_set_current_user($admin);
    do_action($hook);
    $check(count($inspections) === $before_once + 2 && $gsc->watched_pages()[1]['url'] === '',
        'Losing administrator authority prevents an already queued one-time request.');
    AISEO_Search_Console::invalidate_connection();
    $check(!$gsc->watched_pages() && !get_option($watch_option) && !wp_next_scheduled($hook),
        'A connection change also removes one-time requests and stops the background job.');

    $manual = $create('manual visibility change');
    $manual_url = get_permalink($manual);
    $before_dispatch = count($inspections);
    $before_budget = (int) get_transient($hour);
    $make_private_during_refresh = static function ($response, $args, $url) use ($manual) {
        if ($url === 'https://oauth2.googleapis.com/token') {
            global $wpdb;
            // A separate writer can commit a publication change without clearing this request's post cache.
            $wpdb->update($wpdb->posts, array('post_status' => 'private'), array('ID' => $manual));
        }
        return $response;
    };
    add_filter('pre_http_request', $make_private_during_refresh, 9, 3);
    try {
        $manual_result = $gsc->inspect_page($manual_url);
    } finally {
        remove_filter('pre_http_request', $make_private_during_refresh, 9);
    }
    $check(is_wp_error($manual_result) && $manual_result->get_error_code() === 'aiseo_gsc_inspection_url'
        && count($inspections) === $before_dispatch && (int) get_transient($hour) === $before_budget
        && !$gsc->inspect_page(), 'Manual inspection checks publication again after OAuth and saves no result or quota charge if it changed.');

    $within_batch = array($create('first in dispatch batch'), $create('next permalink changed'), $create('administrator access changed'));
    list($first_page, $moved_page, $restricted_page) = $within_batch;
    $check($gsc->change_watch(get_permalink($first_page)) && $gsc->change_watch(get_permalink($moved_page)),
        'The administrator can queue several recurring checks for the dispatch guard.');
    (new WP_User($editor))->set_role('administrator');
    wp_set_current_user($editor);
    $check($gsc->change_watch(get_permalink($restricted_page)), 'A second administrator can authorize a different recurring check.');
    wp_set_current_user($admin);
    $dispatch_watch = get_option($watch_option);
    $initial_rows = array();
    foreach ($within_batch as $order => $page_id) {
        $checked_keys[$page_id] = 'aiseo_gsc_watch_' . hash('sha256',
            implode("\n", array($dispatch_watch['connection'], $property, $page_id, get_permalink($page_id))));
        $initial_rows[$page_id] = array('attempted' => time() - 2 * DAY_IN_SECONDS + $order);
        set_transient($checked_keys[$page_id], $initial_rows[$page_id], WEEK_IN_SECONDS);
    }
    $rename_and_revoke = static function ($response, $args, $url) use ($first_page, $moved_page, $editor, $nonce) {
        if ($url === 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect'
            && json_decode($args['body'], true)['inspectionUrl'] === get_permalink($first_page)) {
            global $wpdb;
            $wpdb->update($wpdb->posts, array('post_name' => 'qa-dispatch-' . $nonce), array('ID' => $moved_page));
            $wpdb->update($wpdb->usermeta, array('meta_value' => maybe_serialize(array('subscriber' => true))),
                array('user_id' => $editor, 'meta_key' => $wpdb->get_blog_prefix() . 'capabilities'));
        }
        return $response;
    };
    add_filter('pre_http_request', $rename_and_revoke, 9, 3);
    try {
        do_action($hook);
    } finally {
        remove_filter('pre_http_request', $rename_and_revoke, 9);
    }
    $check(count($inspections) === $before_dispatch + 1 && end($inspections)['inspectionUrl'] === get_permalink($first_page)
        && (int) get_transient($hour) === $before_budget + 1 && get_transient($checked_keys[$moved_page]) === $initial_rows[$moved_page]
        && get_transient($checked_keys[$restricted_page]) === $initial_rows[$restricted_page],
        'Each recurring dispatch reads fresh permalinks and authority, preserving quota and cadence for skipped pages.');
    do_action($hook);
    $checked_keys[] = 'aiseo_gsc_watch_' . hash('sha256', implode("\n", array(
        $dispatch_watch['connection'], $property, $moved_page, get_permalink($moved_page),
    )));
    $check(count($inspections) === $before_dispatch + 2 && end($inspections)['inspectionUrl'] === get_permalink($moved_page)
        && strpos(get_permalink($moved_page), 'qa-dispatch-' . $nonce) !== false,
        'The next pass can check the new permalink while leaving the unauthorized page alone.');

    AISEO_Search_Console::invalidate_connection();
    $one_time = $create('one-time visibility change');
    $check($gsc->add_watch_posts(array($one_time), true) === array('added' => 1, 'skipped' => 0),
        'A new one-time check can be queued after reconnecting the test property.');
    $protect_during_refresh = static function ($response, $args, $url) use ($one_time) {
        if ($url === 'https://oauth2.googleapis.com/token') {
            global $wpdb;
            $wpdb->update($wpdb->posts, array('post_password' => 'protected-fixture'), array('ID' => $one_time));
        }
        return $response;
    };
    add_filter('pre_http_request', $protect_during_refresh, 9, 3);
    try {
        do_action($hook);
    } finally {
        remove_filter('pre_http_request', $protect_during_refresh, 9);
    }
    $check(count($inspections) === $before_dispatch + 2 && empty(get_option($watch_option)['once'][$one_time]['attempted'])
        && (int) get_transient($hour) === $before_budget + 2,
        'A one-time check that becomes password-protected is neither sent nor marked attempted.');
} finally {
    delete_transient($oauth_key);
    if ($saved_cookie === null) {
        unset($_COOKIE[LOGGED_IN_COOKIE]);
    } else {
        $_COOKIE[LOGGED_IN_COOKIE] = $saved_cookie;
    }
    wp_set_current_user($admin);
    if ($editor && !is_wp_error($editor)) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($editor);
    }
    foreach ($posts as $post_id) {
        wp_delete_post($post_id, true);
    }
    foreach ($checked_keys as $key) {
        delete_transient($key);
    }
    foreach (array_combine($transients, $saved_transients) as $key => $value) {
        if ($value === false) {
            delete_transient($key);
        } else {
            set_transient($key, $value, HOUR_IN_SECONDS);
        }
    }
    foreach (array_combine($options, $saved_options) as $key => $value) {
        if ($value === false) {
            delete_option($key);
        } else {
            update_option($key, $value, false);
        }
    }
    wp_clear_scheduled_hook($hook);
    if ($saved_hook) {
        wp_schedule_event($saved_hook, 'hourly', $hook);
    }
}

WP_CLI::success($pass . ' Search Console workflow checks passed.');

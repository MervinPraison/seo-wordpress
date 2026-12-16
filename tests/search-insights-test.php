<?php
/**
 * Run with wp eval-file --user=<administrator> on a disposable WordPress site.
 * Google, DataForSEO and IndexNow requests are intercepted before dispatch.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('manage_options') || !get_option('permalink_structure')
    || AISEO_Rank_Tracker::has_provider() || get_option(AISEO_Rank_Monitor::SCHEDULES)
    || (new AISEO_Search_Console())->is_connected()) {
    WP_CLI::error('Use a disposable site with pretty permalinks and no active Google or rank connections.');
}

$checks = 0;
$assert = static function ($ok, $label) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $label);
};
$admin = get_current_user_id();
$keyword = 'SEO ' . wp_generate_password(10, false);
$gsc = new AISEO_Search_Console();
$rank = new AISEO_Rank_Tracker();
$monitor = new AISEO_Rank_Monitor();
$history = get_option('aiseo_indexnow_history', array());
$snapshots = get_option('aiseo_rank_snapshots', array());
$watch = AISEO_Search_Console::WATCH_OPTION;
$pages = array();
$requests = array();
$tasks = array();
$coverage = 'Indexed';
$code = 429;
$missing = false;
$empty_scope = false;
$failed = false;
$retry = false;
$prefix = 'aiseo_gsc_detailed_' . $admin;
$quota = 'aiseo_gsc_limit_' . md5(home_url('/')) . '_' . (string) floor(time() / HOUR_IN_SECONDS);
$index_enabled = false;
add_filter('pre_option_aiseo_enable_indexnow', static function () use (&$index_enabled) { return $index_enabled ? '1' : '0'; });
add_filter('pre_option_aiseo_gsc_property', static function () { return home_url('/'); });
add_filter('pre_option_aiseo_gsc_client_id', static function () { return 'fixture'; });
add_filter('pre_option_aiseo_gsc_client_secret', static function () { return AISEO_Helpers::encrypt_api_key('example'); });
add_filter('pre_option_aiseo_gsc_refresh_token', static function () { return AISEO_Helpers::encrypt_api_key('example-token'); });
add_filter('pre_http_request', static function ($pre, $args, $url) use (&$requests, &$tasks, &$pages, &$coverage, &$code, &$missing, &$empty_scope, &$failed, &$retry) {
    $body = is_string($args['body'] ?? null) ? json_decode($args['body'], true) : array();
    $status = 200;
    if (strpos($url, 'oauth2.googleapis.com') !== false) {
        $data = array('access_token' => 'fixture', 'expires_in' => 3600);
    } elseif (strpos($url, 'urlInspection') !== false) {
        $data = array('inspectionResult' => array('indexStatusResult' => array(
            'coverageState' => $coverage, 'verdict' => 'PASS', 'pageFetchState' => 'SUCCESS',
            'robotsTxtState' => 'ALLOWED', 'indexingState' => 'INDEXING_ALLOWED',
            'googleCanonical' => get_permalink($pages[1]), 'userCanonical' => get_permalink($pages[0]),
        )));
    } elseif (strpos($url, '/sitemaps') !== false) {
        $data = array('sitemap' => array());
    } elseif (strpos($url, '/searchAnalytics/query') !== false) {
        $requests[] = $body;
        $previous = strtotime($body['endDate']) < time() - 20 * DAY_IN_SECONDS;
        $dimension = implode('/', $body['dimensions'] ?? array());
        $row = array('clicks' => $previous ? 20 : 3, 'impressions' => 100, 'ctr' => $previous ? 0.2 : 0.03, 'position' => 3);
        $data = array('rows' => array($row));
        if ($dimension === 'query/page') {
            $data['rows'] = array(
                array('keys' => array('café guide', get_permalink($pages[0])), 'impressions' => $previous ? 120 : 60),
                array('keys' => array('café guide', get_permalink($pages[1])), 'impressions' => $previous ? 60 : 120),
                array('keys' => array('other', 'https://foreign.invalid'), 'impressions' => 120),
            );
        } elseif ($dimension === 'query') {
            $data['rows'] = array();
            foreach (range(1, isset($body['startRow']) ? 3 : 25) as $number) {
                $data['rows'][] = array('keys' => array('café ' . ($number + ($body['startRow'] ?? 0)))) + $row;
            }
        } elseif ($dimension === 'page') {
            $data['rows'] = array(array('keys' => array(get_permalink($pages[0]))) + $row);
        } elseif ($dimension) {
            $labels = array('country' => 'gbr', 'device' => 'MOBILE', 'date' => $body['endDate']);
            $data['rows'][0]['keys'] = array($labels[$dimension]);
        }
        if ($empty_scope) {
            $data['rows'] = array();
        }
    } elseif ($url === AISEO_IndexNow::ENDPOINT) {
        $status = $code;
        $data = array();
    } elseif (strpos($url, 'https://api.dataforseo.com/') === 0) {
        $tasks[] = $body[0];
        if ($failed) {
            return new WP_Error('provider', 'Do not expose');
        }
        $items = array(
            array('url' => 'https://www.example.net/page', 'type' => 'organic', 'rank_group' => 7),
            array('url' => get_permalink($pages[0]), 'type' => 'organic', 'rank_group' => 3),
        );
        $result = array('items' => $missing ? array() : $items, 'item_types' => array('organic', 'featured_snippet'));
        $data = array('status_code' => 20000, 'tasks' => array(array('status_code' => 20000, 'result' => array($result))));
    } else {
        return new WP_Error('unexpected_http', 'Blocked');
    }
    return array('response' => array('code' => $status), 'body' => wp_json_encode($data), 'headers' => array('retry-after' => '1200'));
}, 10, 3);

try {
    foreach (array(1, 2) as $n) {
        $pages[] = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => $keyword . $n, 'post_content' => '<p>First-hand evidence.</p>'));
    }
    $page = get_permalink($pages[0]);
    delete_transient($quota);
    $ai = $gsc->detailed_report(array('scope' => 'generativeAi', 'device' => 'mobile', 'country' => 'GBR'));
    $assert(is_array($ai) && !isset($ai['position']) && empty($ai['queries']) && !isset($ai['query_changes'])
        && !isset($ai['device'][0]['position']) && empty($ai['snippet_opportunities']), 'AI rows omit query and position metrics.');
    foreach ($requests as $request) {
        $assert($request['scope'] === 'generativeAi' && $request['type'] === 'web'
            && !in_array('query', $request['dimensions'] ?? array(), true)
            && count($request['dimensionFilterGroups'][0]['filters']) === 2, 'AI request retains scope and filters without query dimensions.');
    }
    $csv = $gsc->report_csv($ai['report_id'], 'date');
    $assert(strpos($csv, 'generativeAi') !== false && stripos($csv, 'position') === false && !$gsc->report_csv($ai['report_id'], 'queries'), 'AI exports preserve segment and omit unsupported data.');
    $_GET['gsc_report'] = 'detailed';
    ob_start();
    require dirname(__DIR__) . '/admin/views/monitoring.php';
    $html = ob_get_clean();
    $assert(strpos($html, 'Google AI search features') !== false && strpos($html, 'Top Queries') === false
        && strpos($html, 'Average Position') === false && strpos($html, 'View queries') === false, 'AI view suppresses ranking, query and snippet controls.');
    $empty_scope = true;
    $assert(is_wp_error($gsc->detailed_report(array('scope' => 'generativeAi'))) && $gsc->detailed_report()['report_id'] === $ai['report_id'], 'Unavailable AI reports retain the last good cache.');
    $empty_scope = false;
    $requests = array();
    $brand = $gsc->detailed_report(array('scope' => 'NON_BRANDED'));
    $assert($requests[0]['dimensionFilterGroups'][0]['filters'][0]['dimension'] === 'brandedClassification'
        && $requests[0]['dimensionFilterGroups'][0]['filters'][0]['expression'] === 'NON_BRANDED'
        && !$gsc->report_csv($ai['report_id'], 'date'), 'Brand filters are sent to Google and stale segments cannot be exported.');
    $requests = array();
    $report = $gsc->detailed_report(array('expanded' => true));
    $assert(count($report['query_changes']) === 28 && count($requests) <= 15, 'Expanded request paginates beyond 25 queries within the request budget.');
    $assert(count($report['overlap']) === 1 && $report['overlap'][0]['changed'] && $report['overlap'][0]['query'] === 'café guide', 'Exact query pairs show a change of leading URL.');
    $assert($gsc->dashboard_opportunities()[0]['lost_clicks'] === 17 && $gsc->dashboard_opportunities()[0]['post_id'] === $pages[0], 'Action list resolves a real measured loss to its editable page.');
    $partial = array('url' => $page, 'click_change' => null, 'previous_impressions' => 100, 'impressions' => 100);
    $assert(!AISEO_Search_Opportunities::declines(array($partial)), 'Missing rows cannot trigger a measured decline.');
    $single = $gsc->detailed_report(array('page' => $page), false, $report['report_id']);
    set_transient('aiseo_gsc_brief_' . $admin, array('id' => $single['report_id'], 'query' => 'café',
        'excerpt' => 'Old text', 'draft' => 'New text [1]', 'source' => $page, 'evidence' => 'Sample evidence'), 30);
    ob_start();
    aiseo_render_monitoring_view();
    $html = ob_get_clean();
    $assert(strpos($html, 'New text [1]') !== false && strpos($html, 'Draft changes for review') !== false
        && strpos($html, 'Sample evidence') !== false && get_post_field('post_content', $pages[0]) === '<p>First-hand evidence.</p>', 'An editable, source-linked preview leaves the published article unchanged.');

    $gsc->change_watch($page);
    $gsc->run_watch();
    $first = $gsc->watched_pages()[0];
    $assert($first['saved']['report']['fetch'] === 'SUCCESS' && $first['saved']['report']['google_canonical'] === get_permalink($pages[1]), 'Watchlist retains fetch and canonical evidence.');
    $saved = get_option($watch);
    $key = 'aiseo_gsc_watch_' . hash('sha256', implode("\n", array($saved['connection'], $saved['property'], $pages[0], $page)));
    set_transient($key, array('attempted' => time() - 2 * DAY_IN_SECONDS) + $first['saved'], WEEK_IN_SECONDS);
    $coverage = 'Excluded';
    $gsc->run_watch();
    $assert($gsc->watched_pages()[0]['saved']['changes'][0]['from'] === 'Indexed', 'Index coverage changes preserve the previous result.');
    $gsc->change_watch('', $pages[0]);

    $index_enabled = true;
    $indexnow = new AISEO_IndexNow();
    $indexnow->submit_url($page);
    $retry = wp_next_scheduled('aiseo_indexnow_submit', array($page, 1));
    $assert($retry >= time() + 1198 && get_option('aiseo_indexnow_history')[0]['code'] === 429, 'IndexNow respects the retry delay and preserves the failure.');
    $indexnow->submit_url($page, 2);
    $assert(!get_option('aiseo_indexnow_history')[0]['retry'], 'The final attempt schedules no further retries.');
    $code = 202;
    $indexnow->submit_url($page);
    $assert(get_option('aiseo_indexnow_history')[0]['code'] === 202 && !get_option('aiseo_indexnow_history')[0]['retry'], 'Pending key verification is a receipt, never an indexing confirmation.');
    $index_enabled = false;
    AISEO_Rank_Tracker::save_provider('qa@example.org', 'fake-password');
    delete_transient('aiseo_dataforseo_rank_cooldown');
    $job = array('keyword' => $keyword, 'group' => 'Review', 'location' => 'CA', 'language' => 'fr', 'device' => 'mobile', 'page' => $page, 'checks' => '4', 'ticket' => wp_generate_uuid4());
    set_transient('aiseo_rank_ticket_' . $admin . '_' . md5($job['ticket']), 1, MINUTE_IN_SECONDS);
    $assert(is_wp_error($monitor->request($job)) && !$tasks, 'Scheduling requires explicit payment approval.');
    $job['consent'] = '1';
    $assert(!is_wp_error($monitor->request($job)) && !$tasks && wp_next_scheduled(AISEO_Rank_Monitor::HOOK), 'Weekly checks are opt-in and deferred.');
    $assert(is_wp_error($monitor->request($job)), 'Replaying one authorization is blocked.');
    wp_set_current_user(0);
    $monitor->run();
    $monitor->run();
    $assert(count($tasks) === 1 && $tasks[0]['language_code'] === 'fr' && $tasks[0]['device'] === 'mobile' && !get_current_user_id(), 'Cron consumes one authorized attempt and restores the user.');
    wp_set_current_user($admin);
    $jobs = get_option(AISEO_Rank_Monitor::SCHEDULES);
    $assert(reset($jobs)['remaining'] === 3, 'One reservation consumes exactly one check.');
    $assert(count($rank->get_position_history($keyword, 30, 'CA')) === 1
        && $rank->get_all_keywords(array('location' => 'CA', 'post_id' => $pages[0]))[0]['location'] === 'CA/fr/mobile',
        'Country filters include mobile and multilingual history and label each market separately.');
    ob_start();
    aiseo_render_monitoring_view();
    $rank_html = ob_get_clean();
    $assert(strpos($rank_html, '3 remaining') !== false && strpos($rank_html, 'featured_snippet') !== false
        && strpos($rank_html, 'example.net') !== false, 'Scheduled balance and measured competitor features render together.');
    $compare = $rank->compare_with_competitor($keyword, 'https://example.net/');
    $assert($compare['difference'] === 4 && $compare['status'] === 'ahead' && $rank->detect_serp_features($keyword)['features'] === array('featured_snippet'), 'One snapshot supplies real competitor positions and returned result features.');
    $missing = true;
    delete_transient('aiseo_dataforseo_rank_cooldown');
    $no_rank = $rank->track_keyword($keyword, $pages[0], 'CA', true, $job);
    $assert($no_rank->get_error_code() === 'aiseo_rank_not_found' && get_option('aiseo_rank_snapshots')[0]['position'] === null, 'Outside the depth is preserved as missing, never zero.');
    $failed = true;
    delete_transient('aiseo_dataforseo_rank_cooldown');
    $count = count(get_option('aiseo_rank_snapshots'));
    $error = $rank->track_keyword($keyword, 0, 'US', true);
    $assert($error->get_error_code() === 'aiseo_rank_provider' && count(get_option('aiseo_rank_snapshots')) === $count, 'Provider failures never masquerade as missed rankings.');
    $assert($rank->delete_keyword($keyword, $pages[1]) === true && get_option(AISEO_Rank_Monitor::SCHEDULES),
        'Deleting a different page leaves the intended schedule intact.');
    $assert($rank->delete_keyword($keyword, $pages[0]) === true && !get_option(AISEO_Rank_Monitor::SCHEDULES)
        && !wp_next_scheduled(AISEO_Rank_Monitor::HOOK), 'Deleting the tracked target cancels future paid checks.');
    $job['ticket'] = wp_generate_uuid4();
    set_transient('aiseo_rank_ticket_' . $admin . '_' . md5($job['ticket']), 1, MINUTE_IN_SECONDS);
    $assert(!is_wp_error($monitor->request($job)), 'The target can be authorized again explicitly.');
    $jobs = get_option(AISEO_Rank_Monitor::SCHEDULES);
    $jobs[array_key_first($jobs)]['connection'] = 'cloned-site';
    update_option(AISEO_Rank_Monitor::SCHEDULES, $jobs, false);
    $calls = count($tasks);
    $monitor->run();
    $assert(count($tasks) === $calls && !get_option(AISEO_Rank_Monitor::SCHEDULES), 'Changed site or provider identity revokes a schedule without a billed request.');
    $job['ticket'] = wp_generate_uuid4();
    set_transient('aiseo_rank_ticket_' . $admin . '_' . md5($job['ticket']), 1, MINUTE_IN_SECONDS);
    $assert(!is_wp_error($monitor->request($job)), 'Save an active schedule to test disconnect.');
    AISEO_Rank_Tracker::save_provider('', '', true);
    $assert(!wp_next_scheduled(AISEO_Rank_Monitor::HOOK) && !get_option(AISEO_Rank_Monitor::SCHEDULES), 'Removing the provider revokes recurring paid checks.');
} finally {
    wp_set_current_user($admin);
    $index_enabled = false;
    $monitor->revoke();
    AISEO_Rank_Tracker::save_provider('', '', true);
    $rank->delete_keyword($keyword);
    update_option('aiseo_indexnow_history', $history, false);
    update_option('aiseo_rank_snapshots', $snapshots, false);
    delete_transient('aiseo_gsc_brief_' . $admin);
    delete_transient('aiseo_dataforseo_rank_cooldown');
    delete_transient($quota);
    foreach (array('', '_site') as $slot) {
        foreach (array('', '_segment', '_NON_BRANDED', '_generativeAi') as $segment) {
            delete_transient($prefix . $slot . $segment);
        }
    }
    foreach ($pages as $id) {
        wp_clear_scheduled_hook('aiseo_indexnow_submit', array(get_permalink($id), 1));
        wp_delete_post($id, true);
    }
    AISEO_Search_Console::invalidate_connection();
}
WP_CLI::success($checks . ' search insights checks passed.');

<?php
/**
 * Run with wp eval-file --user=<administrator> on a disposable WordPress site.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options') || !get_option('permalink_structure')) {
    WP_CLI::error('Use an administrator on a disposable site with pretty permalinks.');
}

$administrator = get_current_user_id();
$previous_credentials = get_option(AISEO_Rank_Tracker::PROVIDER_OPTION, null);
$previous_cooldown = get_transient('aiseo_dataforseo_rank_cooldown');
$keyword = 'qa rank phrase ' . strtolower(wp_generate_password(6, false));
$tracker = new AISEO_Rank_Tracker();
$checks = 0;
$subscriber = 0;
$page = 0;
$requests = array();
$provider_results = array();
$provider_error = false;
$assert = static function ($value, $label) use (&$checks) {
    if (!$value) {
        throw new RuntimeException($label);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $label);
};

$fake_http = static function ($response, $args, $url) use (&$requests, &$provider_results, &$provider_error) {
    if ($url !== 'https://api.dataforseo.com/v3/serp/google/organic/live/regular') {
        return $response;
    }
    // Simulate a provider response arriving after any pre-dispatch cooldown expired.
    delete_transient('aiseo_dataforseo_rank_cooldown');
    $requests[] = $args;
    if ($provider_error) {
        return new WP_Error('test_transport', 'Private provider detail');
    }
    return array('response' => array('code' => 200), 'body' => wp_json_encode(array(
        'status_code' => 20000,
        'tasks' => array(array('status_code' => 20000, 'result' => array(array('items' => $provider_results)))),
    )));
};
add_filter('pre_http_request', $fake_http, 10, 3);
add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');

try {
    delete_transient('aiseo_dataforseo_rank_cooldown');
    $tracker::save_provider('', '', true);
    $result = $tracker->track_keyword($keyword, 0, 'US', true);
    $assert(is_wp_error($result) && $result->get_error_code() === 'aiseo_rank_unavailable' && !$requests,
        'An unconfigured provider never sends a request.');

    $assert($tracker::save_provider('fixture@example.org', 'disposable-fixture-secret')
        && strpos(get_option(AISEO_Rank_Tracker::PROVIDER_OPTION), 'disposable-fixture-secret') === false,
        'Save an encrypted provider connection.');
    $assert($tracker->track_keyword($keyword)->get_error_code() === 'aiseo_rank_confirmation' && !$requests,
        'Missing confirmation prevents a chargeable request.');
    $assert(is_wp_error($tracker->track_keyword('site:example.org', 0, 'US', true))
        && is_wp_error($tracker->track_keyword($keyword, 0, 'ZZ', true)) && !$requests,
        'Reject search operators and unsupported locations before dispatch.');

    $subscriber = wp_insert_user(array(
        'user_login' => 'rank-qa-' . wp_generate_password(8, false),
        'user_pass' => wp_generate_password(),
        'role' => 'subscriber',
    ));
    $assert(is_int($subscriber) && $subscriber > 0, 'Create a restricted test account.');
    wp_set_current_user($subscriber);
    $assert(!$tracker::save_provider('', '', true) && $tracker->track_keyword($keyword, 0, 'US', true)->get_error_code() === 'aiseo_rank_permission'
        && !$requests, 'Only administrators can change credentials or dispatch a paid check.');
    wp_set_current_user($administrator);

    $page = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => $keyword));
    $url = get_permalink($page);
    $provider_results = array(
        array('type' => 'paid', 'rank_group' => 1, 'url' => $url),
        array('type' => 'organic', 'rank_group' => 2, 'url' => 'https://foreign-example.org/'),
        array('type' => 'organic', 'rank_group' => 3, 'url' => home_url('/other-page/')),
        array('type' => 'organic', 'rank_group' => 5, 'rank_absolute' => 7, 'url' => $url),
    );
    $request = new WP_REST_Request('POST', '/aiseo/v1/rank/track');
    $request->set_body_params(array('keyword' => $keyword, 'post_id' => $page, 'location' => 'GB', 'confirm_cost' => true));
    $response = rest_do_request($request);
    $result = $response->get_data()['tracking'] ?? array();
    $assert($response->get_status() === 201 && $result['position'] === 5 && $result['url'] === $url && $result['location'] === 'UK',
        'REST tracks the requested page using organic group position and the selected country.');
    $body = json_decode($requests[0]['body'], true);
    $assert(count($body) === 1 && rawurldecode($body[0]['keyword']) === $keyword && $body[0]['location_code'] === 2826
        && $body[0]['depth'] === 10 && !$body[0]['resolve_poisoned_results'] && $requests[0]['redirection'] === 0,
        'Dispatch one bounded task and disable credential forwarding and extra depth.');
    $assert($tracker->track_keyword($keyword, 0, 'US', true)->get_error_code() === 'aiseo_rank_busy' && count($requests) === 1,
        'Repeat submissions after a slow provider response do not trigger a second paid request.');

    delete_transient('aiseo_dataforseo_rank_cooldown');
    $result = $tracker->track_keyword($keyword, 0, 'US', true);
    $assert($result['position'] === 3 && count($tracker->get_position_history($keyword, 30, 'UK')) === 1
        && count($tracker->get_position_history($keyword)) === 2, 'Site-wide checks select the best local match and country history stays filterable.');
    $uk_list = array_column($tracker->get_all_keywords(array('location' => 'UK')), 'current_position', 'keyword');
    $assert((int) ($uk_list[$keyword] ?? 0) === 5, 'A country-filtered list displays the latest position from that market.');

    delete_transient('aiseo_dataforseo_rank_cooldown');
    $provider_results = array();
    $assert($tracker->track_keyword($keyword, 0, 'US', true)->get_error_code() === 'aiseo_rank_not_found'
        && count($tracker->get_position_history($keyword)) === 2, 'No match does not write a zero position.');

    delete_transient('aiseo_dataforseo_rank_cooldown');
    $provider_error = true;
    $result = $tracker->track_keyword($keyword, 0, 'US', true);
    $assert($result->get_error_code() === 'aiseo_rank_provider' && strpos($result->get_error_message(), 'Private provider detail') === false
        && count($requests) === 4 && count($tracker->get_position_history($keyword)) === 2, 'A transport failure never leaks provider details or retries the paid request.');

    $assert($tracker::save_provider('', '', true) && !$tracker::has_provider()
        && count($tracker->get_position_history($keyword)) === 2, 'Disconnect removes credentials and keeps recorded ranks.');
} finally {
    wp_set_current_user($administrator);
    remove_filter('pre_http_request', $fake_http, 10);
    $tracker->delete_keyword($keyword);
    if ($page) {
        wp_delete_post($page, true);
    }
    if (is_int($subscriber) && $subscriber > 0) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($subscriber);
    }
    if ($previous_credentials === null) {
        delete_option(AISEO_Rank_Tracker::PROVIDER_OPTION);
    } else {
        update_option(AISEO_Rank_Tracker::PROVIDER_OPTION, $previous_credentials, false);
    }
    if ($previous_cooldown === false) {
        delete_transient('aiseo_dataforseo_rank_cooldown');
    } else {
        set_transient('aiseo_dataforseo_rank_cooldown', $previous_cooldown, 10);
    }
}

WP_CLI::success($checks . ' rank provider checks passed.');

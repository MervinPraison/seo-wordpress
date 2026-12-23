<?php
/**
 * Run with wp eval-file --user=<administrator> on a disposable WordPress site
 * with Praison AI SEO active and pretty permalinks enabled.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options') || !get_option('permalink_structure')) {
    WP_CLI::error('Use an administrator on a disposable site with pretty permalinks.');
}

$pass = 0;
$check = static function ($condition, $label) use (&$pass) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    ++$pass;
    WP_CLI::log('PASS ' . $label);
};
$type = 'aiseo-qa-' . strtolower(wp_generate_password(9, false));
register_post_type($type, array('public' => true, 'rewrite' => false));
$ids = array();
$create = static function ($name, $args = array()) use (&$ids) {
    $id = wp_insert_post(array_merge(array('post_title' => $name, 'post_status' => 'publish'), $args), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $ids[] = $id;
    return $id;
};
$admin = get_current_user_id();
$subscriber = 0;
$surerank_term = 0;
$redirect_ids = array();
$detailed_key = 'aiseo_gsc_detailed_' . $admin;
$inspection_key = 'aiseo_gsc_inspection_' . $admin;
$previous_report = get_transient($detailed_key);
$previous_inspection = get_transient($inspection_key);
$previous_setup = get_transient('aiseo_detected_seo_plugins');
delete_transient('aiseo_detected_seo_plugins');
add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');

try {
    $importer = new AISEO_Import_Export();
    $existing = $importer->get_source_counts();
    $framework = $create('QA Framework', array('post_type' => $type));
    $slim = $create('QA Slim', array('post_type' => $type));
    $smart = $create('QA SmartCrawl', array('post_type' => $type));
    $ineligible = $create('QA Unsupported', array('post_type' => $type));
    update_post_meta($framework, '_genesis_title', 'Framework search title');
    update_post_meta($framework, '_genesis_canonical_uri', home_url('/qa-canonical/'));
    update_post_meta($framework, '_genesis_nofollow', '1');
    update_post_meta($framework, '_genesis_noindex', '-1');
    update_post_meta($framework, '_open_graph_title', 'Framework social title');
    update_post_meta($slim, 'slim_seo', array('title' => 'Slim search title', 'description' => 'Slim description', 'noindex' => 1));
    update_post_meta($slim, '_aiseo_meta_title', '0');
    update_post_meta($smart, '_wds_title', 'SmartCrawl search title');
    update_post_meta($smart, '_wds_metadesc', '%%custom_field%%');
    update_post_meta($smart, '_wds_canonical', 'https://user:secret@example.org/path');
    update_post_meta($smart, '_wds_focus-keywords', 'first topic, second topic');
    update_post_meta($smart, '_wds_opengraph', array('title' => 'SmartCrawl shared title'));
    update_post_meta($smart, '_wds_twitter', array('title' => 'Disabled social title', 'disabled' => true));
    update_post_meta($ineligible, 'slim_seo', array('facebook_image' => '/example.png'));
    update_post_meta($ineligible, '_wds_title', '%%unsupported%%');

    $counts = $importer->get_source_counts();
    $detected = array_column(AISEO_Setup::detect_other_seo_plugins(), 'count', 'slug');
    foreach (array('seo-framework', 'slim-seo', 'smartcrawl') as $source) {
        $check($counts[$source] === $existing[$source] + 1 && $detected[$source] === $counts[$source], "Setup and bulk detection agree for {$source}.");
    }
    $scoped = $importer->import_from('slim-seo', array('post_type' => 'page'));
    $check($scoped['success'] === 0, 'A source import stays within the chosen post type.');
    $scope = array('post_type' => $type);
    $framework_result = $importer->import_from('seo-framework', $scope);
    $check($framework_result['success'] === 1
        && get_post_meta($framework, '_aiseo_canonical_url', true) === home_url('/qa-canonical/')
        && get_post_meta($framework, '_aiseo_og_title', true) === 'Framework social title'
        && get_post_meta($framework, '_aiseo_nofollow', true) === '1'
        && get_post_meta($framework, '_aiseo_noindex', true) === '', 'Framework imports social and crawl settings without treating index overrides as noindex.');
    $slim_result = $importer->import_from('slim-seo', $scope);
    $check($slim_result['success'] === 1 && get_post_meta($slim, '_aiseo_meta_title', true) === '0'
        && get_post_meta($slim, '_aiseo_noindex', true) === '1', 'Slim imports saved metadata and preserves a manually entered title.');
    $request = new WP_REST_Request('POST', '/aiseo/v1/import/slim-seo');
    $request->set_body_params(array('post_type' => $type, 'overwrite' => true));
    $response = rest_do_request($request);
    $check($response->get_status() === 200 && get_post_meta($slim, '_aiseo_meta_title', true) === 'Slim search title', 'REST import can explicitly overwrite a saved field.');
    $smart_result = $importer->import_from('smartcrawl', $scope);
    $check($smart_result['success'] === 1 && get_post_meta($smart, '_aiseo_focus_keyword', true) === 'first topic'
        && get_post_meta($smart, '_aiseo_og_title', true) === 'SmartCrawl shared title'
        && get_post_meta($smart, '_aiseo_canonical_url', true) === ''
        && get_post_meta($smart, '_aiseo_twitter_title', true) === ''
        && get_post_meta($smart, '_aiseo_meta_description', true) === '', 'SmartCrawl migrates social text and the primary keyword, and leaves unsupported fields out.');
    $check($importer->import_from('smartcrawl', $scope)['skipped'] === 1, 'Repeating an import preserves the same metadata.');

    $surerank = $create('QA SureRank', array('post_type' => $type));
    update_post_meta($surerank, 'surerank_settings_general', array(
        'page_title' => '%title%', 'page_description' => '%content%', 'canonical_url' => home_url('/qa-surerank-canonical/'),
    ));
    update_post_meta($surerank, 'surerank_settings_social', array(
        'facebook_title' => 'SureRank social title', 'twitter_title' => 'Unused X title', 'twitter_same_as_facebook' => true,
    ));
    update_post_meta($surerank, 'surerank_settings_post_no_index', 'yes');
    update_post_meta($surerank, 'surerank_settings_post_no_follow', 'no');
    update_post_meta($surerank, 'surerank_settings_post_no_archive', 'yes');
    update_post_meta($surerank, '_aiseo_noindex', '0');
    $term = wp_insert_term($type, 'category');
    if (is_wp_error($term)) {
        throw new RuntimeException($term->get_error_message());
    }
    $surerank_term = $term['term_id'];
    update_term_meta($surerank_term, 'surerank_settings_general', array('page_title' => 'Browse %term_title%'));
    update_term_meta($surerank_term, 'surerank_settings_post_no_follow', 'yes');
    update_term_meta($surerank_term, 'surerank_settings_post_no_index', 'no');
    $taxonomy = new AISEO_Taxonomy_SEO();
    $options = $scope + array('include_terms' => true, 'include_templates' => true);
    $preview = $importer->import_from('surerank', $options + array('dry_run' => true));
    $check($importer->get_source_counts()['surerank'] === $existing['surerank'] + 1
        && $preview['fields']['post.robots_index']['preserved'] === 1
        && $preview['fields']['post.meta_description']['review'] === 1 && $preview['unsupported'] === array('templates')
        && $preview['terms'] === 1 && empty($taxonomy->get_term_meta($surerank_term, 'category')['title'])
        && get_post_meta($surerank, '_aiseo_meta_title', true) === '', 'SureRank detection and preview preserve destination values and flag rendered variables.');
    $applied = $importer->import_from('surerank', $options);
    $term_meta = $taxonomy->get_term_meta($surerank_term, 'category');
    $check($applied['success'] === 1 && $applied['terms'] === 1
        && get_post_meta($surerank, '_aiseo_meta_title', true) === 'QA SureRank'
        && get_post_meta($surerank, '_aiseo_canonical_url', true) === home_url('/qa-surerank-canonical/')
        && get_post_meta($surerank, '_aiseo_twitter_title', true) === 'SureRank social title'
        && get_post_meta($surerank, '_aiseo_noindex', true) === '0'
        && get_post_meta($surerank, '_aiseo_nofollow', true) === '0'
        && get_post_meta($surerank, '_aiseo_noarchive', true) === '1'
        && $term_meta['title'] === 'Browse ' . $type
        && $term_meta['nofollow'] && $term_meta['noindex'] === false,
        'SureRank imports saved titles, canonicals, effective social text and explicit post and term robots directives.');
    $check($importer->import_from('surerank', $options)['success'] === 0
        && $importer->import_from('surerank', $options)['terms'] === 0
        && $importer->import_from('surerank', $scope + array('overwrite' => true))['success'] === 1
        && get_post_meta($surerank, '_aiseo_noindex', true) === '1', 'SureRank re-import is idempotent and explicit overwrite updates protected flags.');

    $subscriber = wp_insert_user(array('user_login' => 'aiseo-qa-' . wp_generate_password(8, false), 'user_pass' => wp_generate_password(), 'role' => 'subscriber'));
    $check(!is_wp_error($subscriber), 'Create the restricted test account.');
    wp_set_current_user($subscriber);
    $check(rest_do_request($request)->get_status() === 403 && $importer->import_from('seo-framework', $scope)['failed'] === 1, 'REST and direct imports enforce editing privileges.');
    $check(is_wp_error($importer->import_from('surerank', $options)), 'SureRank taxonomy migration requires an administrator.');
    wp_set_current_user($admin);

    $prefix = '/' . $type;
    $redirects = new AISEO_Redirects();
    $fixture_ids = static function ($rules) use ($prefix) {
        $owned = array($prefix . '-from', $prefix . '-gone', $prefix . '-query', $prefix . '-csv', $prefix . '-rest');
        return array_column(array_filter($rules, static function ($rule) use ($owned) {
            return in_array($rule['source_url'], $owned, true);
        }), 'id');
    };
    $check(!$redirects->get_redirects(array('search' => $prefix))['redirects'], 'Reserve a unique redirect fixture prefix.');
    $legacy_data = array(
        'groups' => array(array('id' => 1, 'module_id' => 1, 'enabled' => true), array('id' => 2, 'module_id' => 1, 'enabled' => false)),
        'redirects' => array(),
    );
    $base_rule = array(
        'url' => $prefix . '-from',
        'match_type' => 'url',
        'match_data' => array('source' => array('flag_query' => 'exact', 'flag_regex' => false)),
        'group_id' => 1,
        'enabled' => true,
        'action_type' => 'url',
        'action_code' => 307,
        'action_data' => array('url' => $prefix . '-to?filter=1'),
    );
    foreach (array(
        array(),
        array('url' => $prefix . '-gone', 'action_type' => 'error', 'action_code' => 410, 'action_data' => ''),
        array('url' => $prefix . '-disabled', 'enabled' => false),
        array('url' => $prefix . '-disabled-group', 'group_id' => 2),
        array('url' => $prefix . '-conditional', 'match_type' => 'referrer'),
        array('url' => $prefix . '-regex', 'regex' => true),
        array('url' => $prefix . '-query?only=one', 'action_data' => array('url' => $prefix . '-query-target')),
        array('url' => $prefix . '-advanced', 'match_data' => array('options' => array('ignore_trailing' => false))),
        array('url' => 'https://another.example' . $prefix),
    ) as $rule) {
        $legacy_data['redirects'][] = $rule + $base_rule;
    }
    $result = $redirects->import_redirect_file(wp_json_encode($legacy_data));
    $rules = $redirects->get_redirects(array('search' => $type, 'limit' => 20))['redirects'];
    $redirect_ids = $fixture_ids($rules);
    $types = array_column($rules, 'redirect_type', 'source_url');
    $targets = array_column($rules, 'target_url', 'source_url');
    $check($result['imported'] === 3 && count($result['errors']) === 6
        && (int) ($types[$prefix . '-from'] ?? 0) === 307 && ($targets[$prefix . '-from'] ?? '') === $prefix . '-to?filter=1'
        && (int) ($types[$prefix . '-gone'] ?? 0) === 410, 'Redirection preserves supported actions and reports complex or disabled rules without creating them.');
    $check($redirects->import_redirect_file(wp_json_encode($legacy_data))['imported'] === 0, 'Re-importing a Redirection file leaves existing rules in place.');
    $check(count($redirects->import_redirect_file('{"unsupported":true}')['errors']) === 1, 'Unsupported JSON is reported.');
    $csv = $redirects->import_redirect_file("Source URL,Target URL,Type\n{$prefix}-csv,{$prefix}-new,302\n");
    $redirect_ids = $fixture_ids($redirects->get_redirects(array('search' => $type, 'limit' => 20))['redirects']);
    $check($csv['imported'] === 1, 'The original Praison CSV format still works.');
    $target_match = $redirects->get_redirects(array('search' => $prefix . '-to?filter=1'));
    $source_match = $redirects->get_redirects(array('search' => $prefix . '-gone', 'limit' => 1));
    $check(array_column($target_match['redirects'], 'source_url') === array($prefix . '-from')
        && array_column($source_match['redirects'], 'source_url') === array($prefix . '-gone')
        && !$redirects->get_redirects(array('search' => $prefix . '%'))['redirects']
        && !$redirects->get_redirects(array('search' => $prefix . '_csv'))['redirects'],
        'Search filters both redirect columns before pagination and treats LIKE wildcards literally.');
    $ordered = $redirects->get_redirects(array('search' => $prefix, 'order' => 'ASC', 'orderby' => 'source_url', 'offset' => 1, 'limit' => 1));
    $check(array_column($ordered['redirects'], 'source_url') === array($prefix . '-from'), 'Redirect pagination orders a filtered set before applying its offset.');

    $request = new WP_REST_Request('POST', '/aiseo/v1/redirects/import');
    $request->set_body_params(array('redirection_data' => array_merge($legacy_data, array(
        'redirects' => array(array('url' => $prefix . '-rest') + $base_rule),
    ))));
    wp_set_current_user($subscriber);
    $restricted = rest_do_request($request);
    wp_set_current_user($admin);
    $response = rest_do_request($request);
    $redirect_ids = $fixture_ids($redirects->get_redirects(array('search' => $type, 'limit' => 20))['redirects']);
    $check($restricted->get_status() === 403 && $response->get_status() === 200 && $response->get_data()['data']['imported'] === 1,
        'REST imports native redirect JSON for administrators and denies subscribers.');
    $request->set_param('csv_data', "Source URL,Target URL,Type\n{$prefix}-rest-csv,{$prefix}-new,302\n");
    $check(rest_do_request($request)->get_status() === 400, 'REST rejects requests that supply both redirect formats.');

    $landing = $create('QA published page');
    $protected = $create('QA protected inspection', array('post_password' => 'private'));
    $page_url = get_permalink($landing);
    $property = home_url('/');
    $token = 'temporary-token';
    add_filter('pre_option_aiseo_gsc_property', static function () use (&$property) { return $property; });
    add_filter('pre_option_aiseo_gsc_refresh_token', static function () use (&$token) { return AISEO_Helpers::encrypt_api_key($token); });
    add_filter('pre_option_aiseo_gsc_client_id', static function () { return 'qa-client'; });
    add_filter('pre_option_aiseo_gsc_client_secret', static function () { return AISEO_Helpers::encrypt_api_key('qa-secret'); });
    add_filter('pre_transient_aiseo_gsc_access_token', static function () use (&$token) {
        return array('token' => AISEO_Helpers::encrypt_api_key('test-access-token'), 'connection' => hash('sha256', implode("\n", array(
            'qa-client', 'qa-secret', $token, get_option(AISEO_Search_Console::GENERATION_OPTION, ''),
        ))));
    });
    $requests = array();
    $fail_country = false;
    $fail_date = false;
    add_filter('pre_http_request', static function ($response, $args, $url) use (&$requests, &$fail_country, &$fail_date, $page_url) {
        $body = isset($args['body']) ? json_decode($args['body'], true) : array();
        $requests[] = array('url' => $url, 'body' => $body, 'method' => $args['method']);
        if (substr($url, -9) === '/sitemaps') {
            $data = array('sitemap' => array(array('path' => home_url('/sitemap_index.xml'), 'warnings' => '2', 'errors' => '1', 'isPending' => true)));
        } elseif ($url === 'https://searchconsole.googleapis.com/v1/urlInspection/index:inspect') {
            $data = array('inspectionResult' => array('indexStatusResult' => array(
                'coverageState' => 'Indexed', 'googleCanonical' => $page_url, 'lastCrawlTime' => '2025-04-20T13:00:00Z',
            )));
        } elseif (substr($url, -22) === '/searchAnalytics/query') {
            $dimension = $body['dimensions'][0] ?? '';
            if ($dimension === 'country' && $fail_country) {
                return new WP_Error('qa_country_failed');
            }
            if ($dimension === 'date') {
                if ($fail_date) {
                    return new WP_Error('qa_date_failed');
                }
                $start = new DateTimeImmutable($body['startDate']);
                $data = array('rows' => array(
                    array('keys' => array($body['endDate']), 'clicks' => 1, 'impressions' => 20),
                    array('keys' => array($start->modify('+90 days')->format('Y-m-d')), 'clicks' => 0, 'impressions' => 9),
                    array('keys' => array($body['startDate']), 'clicks' => 5, 'impressions' => 22),
                    array('keys' => array($start->modify('-1 day')->format('Y-m-d')), 'clicks' => 55, 'impressions' => 440),
                ));
            } else {
                $label = array('page' => $page_url, 'query' => 'example query', 'country' => 'gbr', 'device' => 'MOBILE');
                $data = array('rows' => array(array('keys' => array($label[$dimension] ?? ''), 'clicks' => 2, 'impressions' => 200, 'position' => 4.8, 'ctr' => 0.01)));
            }
        } else {
            return new WP_Error('qa_unexpected_url', $url);
        }
        return array('response' => array('code' => 200), 'body' => wp_json_encode($data));
    }, 10, 3);

    $gsc = new AISEO_Search_Console();
    $check(is_wp_error($gsc->detailed_report(array('page' => 'ftp://example.org/')))
        && is_wp_error($gsc->detailed_report(array('country' => 'UK'))) && !$requests,
        'An invalid page or country filter never runs an unfiltered request.');
    $filters = array('days' => 90, 'device' => 'mobile', 'country' => 'GBR', 'page' => $page_url);
    $report = $gsc->detailed_report($filters);
    $check(!is_wp_error($report) && count($requests) === 9, 'The detailed report completes with bounded Search Console requests.');
    $range = static function ($start, $end) { return (new DateTimeImmutable($start))->diff(new DateTimeImmutable($end))->days + 1; };
    $check($range($report['start'], $report['end']) === 90 && $range($report['previous']['start'], $report['previous']['end']) === 90
        && (new DateTimeImmutable($report['previous']['end']))->modify('+1 day')->format('Y-m-d') === $report['start'], 'The previous and current comparisons use equal, adjacent periods.');
    $api_filters = array_column($requests[0]['body']['dimensionFilterGroups'][0]['filters'], 'expression', 'dimension');
    $check($api_filters === array('device' => 'MOBILE', 'country' => 'gbr', 'page' => $page_url)
        && $requests[3]['body']['dimensionFilterGroups'] === $requests[0]['body']['dimensionFilterGroups']
        && $requests[0]['body']['dataState'] === 'final', 'Current and previous requests use identical filters and final data.');
    $check($report['country'][0]['label'] === 'gbr' && $report['device'][0]['label'] === 'MOBILE'
        && $report['sitemaps'][0]['warnings'] === 2 && $report['date'][0]['label'] === $report['start'],
        'Daily, device, country and sitemap results retain their original values.');
    $daily_request = $requests[4]['body'];
    $check($daily_request['dimensions'] === array('date')
        && $daily_request['startDate'] === $report['previous']['start']
        && $daily_request['endDate'] === $report['end'] && $daily_request['rowLimit'] === 180
        && $daily_request['dimensionFilterGroups'] === $requests[0]['body']['dimensionFilterGroups']
        && array_column($report['date'], 'clicks') === array(0, 1)
        && array_column($report['previous_date'], 'clicks') === array(5),
        'One filtered date query sorts both periods, keeps explicit zeros and excludes missing or out-of-range dates.');
    $check($gsc->detailed_report()['filters']['page'] === $page_url && count($requests) === 9, 'Reading a detailed report uses the cache.');
    $fail_country = true;
    $fail_date = true;
    $partial = $gsc->detailed_report($filters);
    $check($partial['country'] === null && $partial['date'] === null && $partial['previous_date'] === null
        && $partial['impressions'] === 200, 'An unavailable breakdown leaves the core report usable.');
    $fail_date = false;
    $gsc->detailed_report($filters);
    $request_count = count($requests);
    $check(is_wp_error($gsc->inspect_page(get_permalink($protected))) && is_wp_error($gsc->inspect_page('https://another.example/path'))
        && count($requests) === $request_count, 'Protected and foreign pages never reach the inspection API.');
    $inspection = $gsc->inspect_page($page_url);
    $check($inspection['coverage'] === 'Indexed' && $inspection['google_canonical'] === $page_url
        && $gsc->inspect_page()['url'] === $page_url && count($requests) === $request_count + 1, 'Inspect the published post and reuse cached results when rendering.');

    $_GET['gsc_report'] = 'detailed';
    ob_start();
    require_once dirname(__DIR__) . '/admin/views/monitoring.php';
    $html = ob_get_clean();
    unset($_GET['gsc_report']);
    $check(strpos($html, 'Compare with the previous period') !== false && strpos($html, 'Submitted sitemaps') !== false
        && strpos($html, 'Google index status') !== false && strpos($html, 'Daily search trends') !== false
        && strpos($html, 'Daily figures for the previous period') !== false && strpos($html, 'M4 96 M596 78') !== false
        && count($requests) === $request_count + 1, 'Monitoring renders the report and inspection without another Google request.');
    wp_set_current_user($subscriber);
    $check($gsc->detailed_report() === null && $gsc->inspect_page($page_url) === null
        && count($requests) === $request_count + 1, 'Administrators own their detailed reports and inspection requests.');
    wp_set_current_user($admin);
    $property = 'sc-domain:another.example';
    $check($gsc->detailed_report() === null && $gsc->inspect_page() === null, 'Changing the Search Console property isolates the cache.');
    $property = home_url('/');
    $token = 'different-token';
    $check($gsc->detailed_report() === null && $gsc->inspect_page() === null, 'Changing the connected account hides the previous results.');
} finally {
    wp_set_current_user($admin);
    if ($subscriber && !is_wp_error($subscriber)) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($subscriber);
    }
    foreach ($redirect_ids as $redirect_id) {
        $redirects->delete_redirect($redirect_id);
    }
    foreach ($ids as $id) {
        wp_delete_post($id, true);
    }
    if ($surerank_term) {
        wp_delete_term($surerank_term, 'category');
    }
    unregister_post_type($type);
    foreach (array($detailed_key => $previous_report, $inspection_key => $previous_inspection, 'aiseo_detected_seo_plugins' => $previous_setup) as $key => $saved) {
        if ($saved === false) {
            delete_transient($key);
        } else {
            set_transient($key, $saved, HOUR_IN_SECONDS);
        }
    }
}

WP_CLI::success($pass . ' detailed reporting and migration checks passed.');

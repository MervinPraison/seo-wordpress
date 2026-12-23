<?php
/** Run only with wp eval-file --user=<administrator> on a disposable site. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('aiseo_manage_settings')) {
    WP_CLI::error('Run as a settings administrator.');
}
$passes = 0;
$check = static function ($ok, $message) use (&$passes) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$passes;
    WP_CLI::log('PASS ' . $message);
};
$uid = get_current_user_id();
$options = array('aiseo_visibility_counting', 'aiseo_visibility_bing', 'aiseo_visibility_samples', 'aiseo_visibility_crux',
    'aiseo_visibility_budget', 'aiseo_visibility_sample_0', 'aiseo_visibility_sample_1', 'aiseo_competitors');
$before = array();
foreach ($options as $name) {
    $before[$name] = get_option($name, null);
    delete_option($name);
}
$posts = array();
$calls = array();
$mode = '';

$mock = static function ($pre, $args, $url) use (&$calls, &$mode) {
    $calls[] = array($url, $args);
    $status = 200;
    $mime = 'application/json';
    if ($mode === 'fail') {
        return new WP_Error('unavailable', 'fail');
    }
    if (strpos($url, 'https://analyticsdata.googleapis.com/') === 0) {
        $query = json_decode($args['body'], true);
        $data = array(
            'metadata' => array('timeZone' => 'Europe/London', 'currencyCode' => ($mode === 'mismatch' && $query['dateRanges'][0]['startDate'] === '56daysAgo') ? 'USD' : 'GBP'),
            'rows' => array(array('dimensionValues' => array(array('value' => '/page/?private=redact')), 'metricValues' => array(
                array('value' => $query['dateRanges'][0]['startDate'] === '56daysAgo' ? '29' : '24'), array('value' => '1.25'), array('value' => '21.99'),
            ))),
            'rowCount' => 120,
        );
    } elseif (strpos($url, 'https://chromeuxreport.googleapis.com/') === 0) {
        $data = array('record' => array('key' => array('url' => home_url('/'), 'formFactor' => 'PHONE'), 'metrics' => array(
            'largest_contentful_paint' => array('percentiles' => array('p75' => 2500)),
            'cumulative_layout_shift' => array('percentiles' => array('p75' => '0.00')),
        )));
        if ($mode === 'empty') {
            $status = 404;
        }
    } elseif (strpos($url, 'https://openai.com/') === 0) {
        $data = array('prefixes' => array(array('ipv4Prefix' => '192.0.2.128/25')));
    } elseif (strpos($url, home_url('/')) === 0) {
        if (substr($url, -11) === '/robots.txt') {
            $mime = 'text/plain';
            $data = "User-agent: GPTBot\nDisallow: /";
        } elseif ($url === home_url('/.well-known/mcp/server-card.json')) {
            $mime = 'application/json';
            $data = array('serverInfo' => array('name' => 'Test server'));
        } elseif ($url === home_url(AISEO_Public_Skills::BASE)) {
            $mime = 'text/html';
            $status = 403;
            $data = '<p>Host blocked this path.</p>';
        } elseif (substr($url, -4) === '.txt') {
            $mime = 'text/plain';
            $data = '[Example](' . home_url('/') . ')';
        } elseif (substr($url, -3) === '.md') {
            $mime = 'text/markdown';
            $data = '# Site';
        } else {
            $mime = 'text/html';
            $data = '<meta name="robots" content="nosnippet"><div data-nosnippet>no</div>';
        }
    } else {
        return new WP_Error('unplanned', 'forbidden');
    }
    return array('headers' => array('content-type' => $mime, 'x-robots-tag' => 'noindex'), 'body' => is_array($data) ? wp_json_encode($data) : $data, 'response' => array('code' => $status));
};
add_filter('pre_http_request', $mock, 10, 3);
add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
try {
    $check((bool) has_action('admin_post_aiseo_visibility'), 'Visibility actions are registered.');
    $check(!has_action('template_redirect', array('AISEO_Visibility_Traffic', 'record')), 'Counting is off by default.');
    $check(!AISEO_Visibility_Access::target('https://other.example/page') && !AISEO_Visibility_Access::target('https://foo@' . wp_parse_url(home_url(), PHP_URL_HOST)), 'Foreign and credential URLs rejected.');
    $id = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Visibility QA Page', 'post_password' => 'private'));
    $posts[] = $id;
    $check(!AISEO_Visibility_Access::target(get_permalink($id)), 'Password-protected page rejected.');
    wp_update_post(array('ID' => $id, 'post_password' => ''));
    update_post_meta($id, '_aiseo_nosnippet', '1');
    $check(!AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($id)), 'No-snippet content is excluded from discovery.');
    $rules = AISEO_Visibility_Access::rules("User-agent: *\nDisallow: /\nUser-agent: GPTBot\nDisallow: /x*\nAllow: /xyz$ # ok\nUser-agent: GPTBot\nUser-agent: Other\nDisallow: /also");
    $check(!AISEO_Visibility_Access::permitted($rules, 'Unknown', '/page') && AISEO_Visibility_Access::permitted($rules, 'GPTBot', '/page'), 'Specific group displaces wildcard group.');
    $check(AISEO_Visibility_Access::permitted($rules, 'gptbot', '/xyz') && !AISEO_Visibility_Access::permitted($rules, 'GPTBot', '/xyz/index'), 'Longest anchored rule beats wildcard only on exact path.');
    $check(!AISEO_Visibility_Access::permitted($rules, 'GPTBot', '/also') && !AISEO_Visibility_Access::permitted($rules, 'Other', '/also'), 'Repeated groups are merged.');
    $target = AISEO_Visibility_Access::target(home_url('/'));
    $audit = AISEO_Visibility_Access::inspect($target);
    $check($audit['agents']['GPTBot']['allowed'] === false && $audit['agents']['Googlebot']['allowed'] === true, 'CDN robots override identified independently of saved settings.');
    $check($audit['header'] === 'noindex' && strpos($audit['directives'], 'data-nosnippet') !== false && $audit['files']['llms.txt']['present'], 'Header and HTML conflicts with served discovery files detected.');
    $check($audit['well_known']['mcp']['valid'] === true && $audit['well_known']['skills']['status'] === 403
        && $audit['well_known']['skills']['valid'] === false, 'Well-known checks distinguish a valid MCP card from an upstream Agent Skills block.');
    $mode = 'fail';
    $check(AISEO_Visibility_Access::inspect($target)['agents']['GPTBot']['allowed'] === null, 'Unavailable robots.txt stays unknown.');
    $mode = '';
    $check(AISEO_Visibility_Traffic::classify('Browser', 'https://chatgpt.com.evil.test/foo', '') === null, 'Lookalike referral domain rejected.');
    $check(AISEO_Visibility_Traffic::classify('Browser', 'https://www.perplexity.ai/path?q=hidden', '') === array('referral', 'perplexity.ai'), 'Referral is reduced to the allowlisted source.');
    $check(AISEO_Visibility_Traffic::refresh() === true, 'Known public bot ranges can be refreshed.');
    $check(AISEO_Visibility_Traffic::classify('GPTBot/1.3', 'https://chatgpt.com', '192.0.2.130') === array('matched', 'GPTBot'), 'Matching network takes precedence over referrer.');
    $check(AISEO_Visibility_Traffic::classify('GPTBot/1.3', '', '192.0.2.127') === array('claimed', 'GPTBot'), 'Unverified network outside prefix not mistaken for a verified bot.');
    $check(AISEO_Visibility_Traffic::verified('2001:db8::1', array('2001:db8::/48')) && !AISEO_Visibility_Traffic::verified('2001:db9::1', array('2001:db8::/48')), 'IPv6 prefix boundaries.');
    $check(AISEO_Visibility_Traffic::classify('Google-Extended', '', '') === null, 'A policy token does not identify a crawler request.');
    $query_before = $GLOBALS['wp_query'];
    $server_before = $_SERVER;
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_singular = true;
    $GLOBALS['wp_query']->queried_object = get_post($id);
    $GLOBALS['wp_query']->queried_object_id = $id;
    $_SERVER['REQUEST_METHOD'] = 'GET';
    $_SERVER['REMOTE_ADDR'] = '192.0.2.130';
    $_SERVER['HTTP_REFERER'] = 'https://chatgpt.com/private?redact=yes';
    $_SERVER['HTTP_USER_AGENT'] = 'Browser ID redact-me';
    wp_set_current_user(0);
    update_option('aiseo_visibility_counting', 1);
    AISEO_Visibility_Traffic::record();
    $check(!AISEO_Visibility_Traffic::days(), 'No counts for pages excluded from preview.');
    delete_post_meta($id, '_aiseo_nosnippet');
    $_SERVER['HTTP_SEC_GPC'] = '1';
    AISEO_Visibility_Traffic::record();
    $check(!AISEO_Visibility_Traffic::days(), 'Global Privacy Control takes precedence over counting.');
    unset($_SERVER['HTTP_SEC_GPC']);
    AISEO_Visibility_Traffic::record();
    $daily = AISEO_Visibility_Traffic::days();
    $check(array_values($daily)[0][$id]['referral']['chatgpt.com'] === 1 && strpos(wp_json_encode($daily), 'redact') === false && strpos(wp_json_encode($daily), '192.0.2') === false, 'Daily count retains neither raw visitor information nor query strings.');
    wp_set_current_user($uid);
    $GLOBALS['wp_query'] = $query_before;
    $_SERVER = $server_before;
    $check(!AISEO_Visibility_Samples::reserve(), 'No provider samples allowed by default.');
    update_option('aiseo_visibility_budget', 2);
    update_option('aiseo_visibility_sample_0', '202001');
    $check(AISEO_Visibility_Samples::reserve() && AISEO_Visibility_Samples::reserve() && !AISEO_Visibility_Samples::reserve(), 'Month rollover and hard sample limit.');
    update_option('aiseo_competitors', array(array('name' => 'Quasar', 'domain' => 'quasar.example')));
    $host = wp_parse_url(home_url(), PHP_URL_HOST);
    $sample = array('question' => 'Where to learn?', 'aliases' => 'QA Brand,MyAlias', 'locale' => 'en-GB', 'model' => 'Example engine', 'answer' => 'MyAlias with Quasars https://quasar.example.evil.test/a and https://' . $host . '/post/');
    $check(AISEO_Visibility_Samples::sample($sample) === true, 'Pasted answer requires no provider quota.');
    $history = get_option('aiseo_visibility_samples');
    $check($history[0]['results'][preg_replace('/^www\./', '', $host)] === array('linked' => true, 'mentioned' => true)
        && $history[0]['results']['quasar.example'] === array('linked' => false, 'mentioned' => false), 'Exact domains and alias boundaries are respected.');
    $sample['answer'] = '';
    $check(is_wp_error(AISEO_Visibility_Samples::sample($sample)), 'Blank answer cannot trigger provider without consent.');
    $bing = array('start' => '2026-01-01', 'end' => '2026-01-28', 'kind' => 'page', 'value' => home_url('/article/'), 'count' => '5');
    AISEO_Visibility_Samples::bing($bing);
    $bing['count'] = '6';
    AISEO_Visibility_Samples::bing($bing);
    $check(count(get_option('aiseo_visibility_bing')) === 1 && array_values(get_option('aiseo_visibility_bing'))[0]['count'] === 6, 'Same Bing period and page update without double counting.');
    $bing['kind'] = 'query';
    $bing['value'] = 'grounding phrase';
    AISEO_Visibility_Samples::bing($bing);
    $check(array_values(get_option('aiseo_visibility_bing'))[0]['count'] === null, 'Grounding phrases are separate from page citations.');
    $bing['start'] = '2026-02-30';
    $check(is_wp_error(AISEO_Visibility_Samples::bing($bing)), 'Reject impossible reporting dates.');
    $token = 'qa-token-not-live';
    $analytics = AISEO_Visibility_Outcomes::analytics('123456', $token);
    $check($analytics['rows']['/page/']['now']['sessions'] === 24.0 && $analytics['rows']['/page/']['prior']['sessions'] === 29.0 && $analytics['limited'], 'Organic windows and partial coverage are preserved.');
    $check(strpos(wp_json_encode($analytics), $token) === false && strpos(wp_json_encode($analytics), 'redact') === false, 'GA4 report stores neither credentials nor query values.');
    $mode = 'mismatch';
    $check(is_wp_error(AISEO_Visibility_Outcomes::analytics('123456', $token)), 'Reject mixed-currency comparisons.');
    $mode = 'empty';
    $check(is_wp_error(AISEO_Visibility_Outcomes::crux($target, $token)), 'No field data is distinct from zero.');
    $mode = '';
    $crux = AISEO_Visibility_Outcomes::crux($target, $token);
    $check($crux['values']['CLS'] === 0.0 && !isset($crux['values']['INP']) && $crux['values']['LCP'] === 2500.0, 'Missing and zero field metrics remain distinct.');
    $check(!array_filter($calls, static function ($call) use ($token) {
        return strpos($call[0], $token) !== false || ($call[1]['redirection'] ?? -1) !== 0;
    }), 'Credentials absent from URLs and redirects disabled.');
    require_once ABSPATH . 'wp-admin/includes/template.php';
    set_transient('aiseo_visibility_access_' . $uid, $audit, HOUR_IN_SECONDS);
    set_transient('aiseo_visibility_analytics_' . $uid, $analytics, DAY_IN_SECONDS);
    update_option('aiseo_visibility_crux', array($crux));
    update_option('aiseo_visibility_counting', 1);
    foreach (array('access' => 'GPTBot', 'traffic' => 'OpenAI', 'bing' => 'grounding phrase', 'sample' => 'Quasars', 'results' => '21.99') as $view => $needle) {
        $_GET['view'] = $view;
        ob_start();
        (new AISEO_Visibility())->render();
        $html = ob_get_clean();
        $check(strpos($html, $needle) !== false && strpos($html, '_wpnonce') !== false && strpos($html, $token) === false, 'Admin report renders protected forms without credentials · ' . $view);
    }
    wp_set_current_user(0);
    ob_start();
    (new AISEO_Visibility())->render();
    $check(ob_get_clean() === '', 'Anonymous visitors cannot read admin reports.');
    wp_set_current_user($uid);
    AISEO_Visibility_Traffic::days(true);
    $check(!get_transient('aiseo_visibility_ranges') && !AISEO_Visibility_Traffic::days(), 'Opt-out deletes daily counts and IP lists.');
    WP_CLI::success($passes . ' visibility checks passed.');
} finally {
    wp_set_current_user($uid);
    foreach ($before as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
    delete_transient('aiseo_visibility_access_' . $uid);
    delete_transient('aiseo_visibility_analytics_' . $uid);
    delete_transient('aiseo_visibility_ranges');
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    remove_filter('pre_http_request', $mock, 10);
}

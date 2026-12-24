<?php
/**
 * Run with wp eval-file on a disposable site. AISEO_API_HTTP=1 adds loopback tests.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('manage_options')) {
    WP_CLI::error('Run as an administrator on a disposable site.');
}

$checks = 0;
$check = static function ($ok, $name) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($name);
    }
    ++$checks;
};
$root = AISEO_Public_API::ROOT;
$option = AISEO_Agent_Discovery::OPTION_KEY;
$settings = get_option($option, null);
$public = get_option('blog_public', null);
$ids = array();
$rpc = static function ($method, $params = array()) {
    return AISEO_Public_API::rpc(wp_json_encode(array(
        'jsonrpc' => '2.0', 'id' => 0, 'method' => $method, 'params' => (object) $params,
    )));
};
try {
    update_option($option, array('public_api' => '0'));
    $check(!AISEO_Public_API::enabled() && AISEO_Public_API::get($root)[0] === 404, 'off by default');
    update_option($option, array('public_api' => '1'));
    update_option('blog_public', '0');
    $check(!AISEO_Public_API::enabled() && $rpc('tools/list')[0] === 404, 'hidden site');
    update_option('blog_public', '1');
    $check(AISEO_Public_API::enabled(), 'public site and explicit opt-in');

    $query = $GLOBALS['wp_query'];
    $query_vars = $GLOBALS['wp']->query_vars;
    register_post_type('aiseo_route_fixture', array('public' => true, 'query_var' => 'aiseo_root_slug', 'rewrite' => false));
    try {
        $GLOBALS['wp_query'] = new WP_Query();
        $GLOBALS['wp_query']->set_404();
        foreach (array(
            array(array('author_name' => 'api'), true, 'author permalink'),
            array(array('post_type' => 'aiseo_route_fixture', 'name' => 'api', 'aiseo_root_slug' => 'api'), true, 'root CPT permalink'),
            array(array('post_type' => 'aiseo_route_fixture', 'name' => 'other', 'aiseo_root_slug' => 'api'), false, 'inconsistent CPT slug'),
            array(array('post_type' => 'aiseo_route_fixture'), false, 'CPT archive query'),
            array(array('name' => 'api', 'fixture_custom_route' => 'api'), false, 'custom routing query'),
            array(array('name' => 'api', 's' => 'api'), false, 'search query'),
        ) as list($vars, $allowed, $label)) {
            $GLOBALS['wp']->query_vars = $vars;
            $check(AISEO_Agent_Discovery::is_unclaimed_404_query() === $allowed, $label);
        }
        $GLOBALS['wp_query']->is_404 = false;
        $GLOBALS['wp']->query_vars = array('name' => 'api');
        $check(!AISEO_Agent_Discovery::is_unclaimed_404_query(), 'resolved content owns its path');
    } finally {
        $GLOBALS['wp_query'] = $query;
        $GLOBALS['wp']->query_vars = $query_vars;
        unregister_post_type('aiseo_route_fixture');
    }

    foreach (array('/api/', '/api/praison-seo/v10', '/wp-json/', '/.well-known/mcp/server-card.json', '/openapi.json.bak') as $other) {
        $check(AISEO_Public_API::route(home_url($other)) === '', 'unrelated path ' . $other);
    }
    $check(AISEO_Public_API::route(home_url($root . 'posts?limit=4')) === $root . 'posts', 'query removed');
    $check(AISEO_Public_API::get($root . 'unknown')[0] === 404, 'unknown operation');
    foreach (array('', '-1', '11', array(1), '1.0', '1x', '0') as $bad) {
        list($status, $error) = AISEO_Public_API::get($root . 'posts', $bad);
        $check($status === 400 && isset($error['code'], $error['message'], $error['hint']), 'invalid limit error');
    }
    $api = new AISEO_Public_API();
    $other_card = array('endpoint' => 'https://example.org/mcp', 'authentication' => array('type' => 'wordpress'));
    $check($api->server_card($other_card) === $other_card, 'external MCP authentication preserved');
    $card = $api->server_card(array('endpoint' => home_url(AISEO_Public_API::MCP)));
    $check($card['authentication']['type'] === 'none' && $card['documentationUrl'] === home_url(AISEO_Public_API::DOCS), 'public MCP card');
    $spec = AISEO_Public_API::get('/openapi.json')[1];
    $tools = $rpc('tools/list')[1]['result']['tools'];
    $check(count($tools) === 2 && count($spec['paths']) === 2, 'bounded contract');
    foreach (array_values($spec['paths']) as $i => $path) {
        $op = $path['get'];
        $check($op['operationId'] === $tools[$i]['name'] && !empty($op['description'])
            && $op['responses']['200']['content']['application/json']['schema'] === $tools[$i]['outputSchema'], 'shared schemas');
    }
    $check($rpc('initialize', array('protocolVersion' => '2025-06-18'))[1]['result']['protocolVersion'] === '2025-06-18', 'negotiated version');
    $check(AISEO_Public_API::rpc('{"jsonrpc":"2.0","method":"notifications/initialized"}') === array(202, null), 'notifications');
    $check(AISEO_Public_API::rpc('[')[1]['error']['code'] === -32700, 'malformed message');
    $check(AISEO_Public_API::rpc(str_repeat('a', 16385))[0] === 413, 'body bound');
    $check($rpc('posts/write')[1]['error']['code'] === -32601, 'unknown method');
    foreach (array(array('name' => 'other'), array('name' => 'getSiteResources', 'arguments' => array('id' => 1)),
        array('name' => 'listRecentPosts', 'arguments' => array('limit' => '2')),
        array('name' => 'listRecentPosts', 'arguments' => array('limit' => null))) as $args) {
        $check($rpc('tools/call', $args)[1]['error']['code'] === -32602, 'reject invalid tool input');
    }
    $prefix = 'API QA ' . wp_generate_password(8, false) . ' ';
    foreach (array('visible', 'draft', 'password', 'noindex', 'nosnippet', 'exclude_sitemap', 'canonical_url') as $kind) {
        $id = wp_insert_post(array(
            'post_status' => $kind === 'draft' ? 'draft' : 'publish',
            'post_title' => $prefix . $kind, 'post_content' => 'Never disclose test body',
            'post_password' => $kind === 'password' ? 'secret' : '',
        ), true);
        $check(!is_wp_error($id), 'fixture ' . $kind);
        $ids[] = $id;
        if (in_array($kind, array('noindex', 'nosnippet', 'exclude_sitemap', 'canonical_url'), true)) {
            update_post_meta($id, '_aiseo_' . $kind, $kind === 'canonical_url' ? 'https://example.org/outside' : '1');
        }
    }
    $data = AISEO_Public_API::get($root . 'posts', '10')[1];
    $matches = array_filter($data['posts'], static function ($post) use ($prefix) {
        return strpos($post['title'], $prefix) === 0;
    });
    $check(array_values($matches) === array(array('title' => $prefix . 'visible', 'url' => get_permalink($ids[0]))), 'public fields and visibility gates');
    $call = $rpc('tools/call', array('name' => 'listRecentPosts', 'arguments' => array('limit' => 10)));
    $check($call[1]['id'] === 0 && $data === $call[1]['result']['structuredContent'], 'MCP / HTTP parity');
    $check(AISEO_Public_API::get($root . 'posts', '1')[1]['posts'] !== array(), 'bounded recent list');
    if (getenv('AISEO_API_HTTP') === '1') {
        $check(in_array(wp_parse_url(home_url('/'), PHP_URL_HOST), array('localhost', '127.0.0.1', '[::1]'), true), 'loopback only');
        $fetch = static function ($path, $expected, $method = 'GET', $body = '', $headers = array()) use ($check) {
            $response = wp_remote_request(home_url($path), array(
                'method' => $method, 'redirection' => 0, 'headers' => $headers, 'body' => $body,
            ));
            $status = wp_remote_retrieve_response_code($response);
            $check($expected === $status, $method . ' ' . $path . ' got ' . $status . ' expected ' . $expected);
            return wp_remote_retrieve_body($response);
        };
        $check(strpos($fetch('/', 200), 'service-desc') !== false, 'homepage discovery');
        $check(!AISEO_Public_API::fallback_enabled(), 'API fallback is separately opted in');
        update_option($option, array('public_api' => '1', 'api_fallback' => '1'));
        $check(AISEO_Public_API::fallback_enabled(), 'alias explicitly enabled');
        $check(strpos($fetch('/api/praison-seo/', 200), 'deprecation policy') !== false, 'API policy');
        $fetch('/api', 302);
        $fetch('/api/', 302, 'HEAD');
        $missing = json_decode($fetch('/api/no-such-resource', 404), true);
        $check(isset($missing['code'], $missing['message'], $missing['hint']), 'unclaimed API path has useful JSON');
        $check($fetch('/api/no-such-resource', 404, 'HEAD') === '', 'missing HEAD has no body');
        $check(strpos($fetch('/apiary/unrelated-missing', 404), 'No such API operation') === false, 'path boundary');
        $page = wp_insert_post(array('post_type' => 'page', 'post_name' => 'api', 'post_status' => 'publish',
            'post_title' => 'Existing API page', 'post_content' => 'Existing service guide'));
        $ids[] = $page;
        $check($page && strpos($fetch('/api/', 200), 'Existing service guide') !== false, 'real API page wins');
        $check(strpos($fetch('/api/no-such-resource', 404), 'No such API operation') === false, 'API page owns namespace');
        update_option($option, array('public_api' => '1'));
        $limited = wp_remote_get(home_url($root));
        $check(wp_remote_retrieve_response_code($limited) === 200 && wp_remote_retrieve_header($limited, 'ratelimit')
            && (int) wp_remote_retrieve_header($limited, 'x-ratelimit-limit') === 60, 'dynamic operations return active quota');
        $check(strpos($fetch(AISEO_Public_API::DOCS, 200), 'curl') !== false, 'documentation');
        $check(json_decode($fetch('/openapi.json', 200), true)['openapi'] === '3.1.0', 'HTTP specification');
        $check(json_decode($fetch($root . 'posts?limit=1', 200), true)['posts'][0]['title'] === $prefix . 'visible', 'HTTP visibility');
        $check(isset(json_decode($fetch($root . 'posts?limit=11', 400), true)['hint']), 'HTTP hint');
        $fetch($root . 'unknown', 404);
        $fetch($root, 405, 'POST');
        $fetch($root, 200, 'HEAD');
        $mcp = AISEO_Public_API::MCP;
        $headers = array('Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream');
        $body = '{"jsonrpc":"2.0","method":"tools/list","id":1}';
        $fetch($mcp, 405);
        $fetch($mcp, 403, 'POST', $body, array('Origin' => 'https://example.org') + $headers);
        $fetch($mcp, 403, 'POST', $body, array('Origin' => 'null') + $headers);
        $fetch($mcp, 415, 'POST', $body);
        $fetch($mcp, 413, 'POST', str_repeat('a', 16385), $headers);
        $init = '{"jsonrpc":"2.0","id":1,"method":"initialize","params":{"protocolVersion":"2025-11-25","capabilities":{},"clientInfo":{"name":"qa","version":"1"}}}';
        $initialized = json_decode($fetch($mcp, 200, 'POST', $init, $headers), true);
        $check($initialized['result']['protocolVersion'] === '2025-11-25', 'HTTP initialization');
        $fetch($mcp, 400, 'POST', $body, array('MCP-Protocol-Version' => 'bad') + $headers);
        $fetch($mcp, 202, 'POST', '{"jsonrpc":"2.0","method":"notifications/initialized"}', $headers);
        $check(count(json_decode($fetch($mcp, 200, 'POST', $body, $headers), true)['result']['tools']) === 2, 'HTTP tools');
        $args = '{"jsonrpc":"2.0","id":2,"method":"tools/call","params":{"name":"listRecentPosts","arguments":{"limit":1}}}';
        $reply = json_decode($fetch($mcp, 200, 'POST', $args, array('MCP-Protocol-Version' => '2025-11-25') + $headers), true);
        $check($reply['result']['structuredContent']['posts'] === array_values($matches), 'HTTP read-only call');
        update_option('blog_public', '0');
        $check(strpos($fetch('/', 200), 'service-desc') === false, 'hidden site drops discovery links');
        $check(strpos($fetch('/openapi.json', 404), '"openapi":') === false, 'hidden site has no API');
    }
} finally {
    global $wpdb;
    foreach ($ids as $id) {
        // Deleting a published fixture would create persistent 410 redirects for /api.
        $wpdb->update($wpdb->posts, array('post_status' => 'draft'), array('ID' => $id));
        clean_post_cache($id);
        wp_delete_post($id, true);
    }
    foreach (array($option => $settings, 'blog_public' => $public) as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
}
WP_CLI::success($checks . ' public API assertions passed.');

<?php
/**
 * Run via wp eval-file on a disposable site. Set AISEO_MARKDOWN_HTTP=1 to
 * exercise real loopback responses with pretty permalinks and a running server.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

$checked = 0;
$assert = static function ($condition, $message) use (&$checked) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    ++$checked;
};

foreach (array(
    'text/markdown'                                => true,
    'TEXT/MARKDOWN; charset=utf-8; Q=0.2'          => true,
    'text/markdown, text/html'                     => true,
    'text/html, text/markdown'                     => false,
    'text/html;q=0, text/markdown;q=0.7, */*'      => true,
    'text/markdown;q=0.2, text/*;q=0.9'            => false,
    'text/markdown;q=0.1, */*'                     => false,
    '*/*, text/markdown'                           => true,
    'text/*'                                       => false,
    'text/markdown;q=0, */*'                       => false,
    'text/markdown;q=0.000'                        => false,
    'text/markdown; q=bad'                         => false,
    'text/markdown;q=1.1'                          => false,
    'text/markdown;q=-1'                           => false,
    'text/markdown;q=1;q=0'                        => false,
    'application/json;profile=text/markdown'       => false,
) as $header => $expected) {
    $assert(AISEO_Agent_Discovery::accepts_markdown($header) === $expected, 'Accept mismatch for ' . $header);
}

$renderer = new AISEO_Markdown();
$disable = static function () {
    return '0';
};
add_filter('pre_option_aiseo_enable_llms', $disable);
add_filter('pre_option_aiseo_enable_sitemap', $disable);
try {
    $message = $renderer->render_not_found();
    $assert(strpos($message, home_url('/')) !== false, 'Missing fallback navigation');
    $assert(strpos($message, 'llms.txt') === false && strpos($message, 'sitemap.xml') === false, 'Advertised disabled endpoints');
} finally {
    remove_filter('pre_option_aiseo_enable_llms', $disable);
    remove_filter('pre_option_aiseo_enable_sitemap', $disable);
}

if (getenv('AISEO_MARKDOWN_HTTP') === '1') {
    $assert(in_array(wp_parse_url(home_url('/'), PHP_URL_HOST), array('127.0.0.1', 'localhost', '[::1]'), true), 'Use a loopback site');
    $assert((bool) get_option('permalink_structure'), 'Pretty permalinks required for missing-path tests');
    $saved = array();
    foreach (array('aiseo_agent_settings', 'blog_public', 'show_on_front', 'page_on_front', 'page_for_posts', 'aiseo_enable_llms') as $key) {
        $saved[$key] = get_option($key, null);
    }
    $fetch = static function ($path, $accept, $status, $type, $vary = true, $method = 'GET') use ($assert) {
        $response = wp_remote_request(home_url($path), array(
            'method' => $method, 'headers' => array('Accept' => $accept), 'redirection' => 0, 'timeout' => 10,
        ));
        if (is_wp_error($response)) {
            throw new RuntimeException($response->get_error_message());
        }
        $headers = static function ($name) use ($response) {
            return strtolower(implode(', ', (array) wp_remote_retrieve_header($response, $name)));
        };
        $label = $method . ' ' . $path . ' ' . $accept;
        $assert(wp_remote_retrieve_response_code($response) === $status, $label . ' unexpected status ' . wp_remote_retrieve_response_code($response));
        $assert(strpos($headers('content-type'), $type) === 0, $label . ' unexpected media type ' . $headers('content-type'));
        if ($vary) {
            $assert(preg_match('/(?:^|,)\s*accept\s*(?:,|$)/i', $headers('vary')), $label . ' missing Vary');
        }
        if ($type === 'text/markdown') {
            $assert(strpos($headers('cache-control'), 'no-store') !== false && strpos($headers('cache-control'), 'private') !== false, 'Shared caching risk');
            $assert($headers('x-robots-tag') === 'noindex' && (int) $headers('x-markdown-tokens') > 0, 'Missing Markdown headers');
        }
        return wp_remote_retrieve_body($response);
    };
    $fixture = 0;
    $posts_page = 0;
    try {
        $settings = AISEO_Agent_Discovery::get_settings();
        $settings['accept_markdown'] = '1';
        $settings['link_headers'] = '0';
        $settings['markdown_twins'] = '0';
        update_option('aiseo_agent_settings', $settings);
        update_option('blog_public', '1');
        update_option('show_on_front', 'posts');
        update_option('aiseo_enable_llms', '1');

        $missing = '/__aiseo-missing-' . wp_generate_uuid4() . '/';
        $body = $fetch($missing, 'text/markdown', 404, 'text/markdown');
        $assert(strlen($body) > 20 && strpos($body, '404') !== false && strpos($body, home_url('/llms.txt')) !== false, 'Incomplete Markdown 404');
        $assert(strpos($body, $missing) === false, 'Reflected request path');
        $fetch($missing, 'text/html', 404, 'text/html');
        $assert($fetch($missing, 'text/markdown', 404, 'text/markdown', true, 'HEAD') === '', 'HEAD sent a body');
        $fetch('/', 'text/html', 200, 'text/html');
        $assert(strpos($fetch('/', 'text/markdown', 200, 'text/markdown'), home_url('/')) !== false, 'Missing index URL');
        $fetch('/', 'text/markdown;q=0.1,text/html;q=0.9', 200, 'text/html');
        $fetch('/', 'text/markdown;q=0', 200, 'text/html');
        $fetch('/', 'text/markdown', 200, 'text/html', false, 'POST');
        $fetch('/feed/', 'text/markdown', 200, 'application/rss+xml', false);
        $fetch('/wp-json/does-not-exist/v1/missing', 'text/markdown', 404, 'application/json', false);

        $fixture = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Markdown QA ' . wp_generate_uuid4()));
        $assert($fixture > 0, 'Could not create page');
        update_option('page_on_front', $fixture);
        update_option('show_on_front', 'page');
        $assert(strpos($fetch('/', 'text/markdown', 200, 'text/markdown'), get_the_title($fixture)) !== false, 'Wrong static homepage');
        $posts_page = wp_insert_post(array('post_type' => 'page', 'post_status' => 'publish', 'post_title' => 'Journal QA ' . wp_generate_uuid4()));
        $assert($posts_page > 0, 'Could not create posts page');
        update_option('page_for_posts', $posts_page);
        $journal_path = wp_parse_url(get_permalink($posts_page), PHP_URL_PATH);
        $journal = $fetch($journal_path, 'text/markdown', 200, 'text/markdown');
        $assert(strpos($journal, get_permalink($posts_page)) !== false && strpos($journal, get_the_title($fixture)) === false, 'Blog URL served static homepage');
        $settings['markdown_twins'] = '1';
        update_option('aiseo_agent_settings', $settings);
        $journal_twin = untrailingslashit($journal_path) . '.md';
        $explicit_journal = $fetch($journal_twin, 'text/html', 200, 'text/markdown', false);
        $assert(strpos($explicit_journal, get_permalink($posts_page)) !== false && strpos($explicit_journal, get_the_title($fixture)) === false,
            'Explicit blog twin renders the posts page');
        $assert($fetch($journal_twin, 'text/html', 200, 'text/markdown', false, 'HEAD') === '', 'Explicit twin HEAD sent a body');
        $fetch(untrailingslashit($missing) . '.md', 'text/markdown', 404, 'text/html', false);
        update_post_meta($posts_page, '_aiseo_nosnippet', '1');
        $fetch($journal_path, 'text/markdown', 200, 'text/html', false);
        $fetch($journal_twin, 'text/markdown', 404, 'text/plain', false);
        update_post_meta($fixture, '_aiseo_nosnippet', '1');
        $fetch('/', 'text/markdown', 200, 'text/html', false);
        update_option('show_on_front', 'posts');
        update_option('blog_public', '0');
        $fetch('/', 'text/markdown', 200, 'text/html', false);
        $fetch($missing, 'text/markdown', 404, 'text/html', false);
        update_option('blog_public', '1');
        $settings['accept_markdown'] = '0';
        update_option('aiseo_agent_settings', $settings);
        $fetch('/', 'text/markdown', 200, 'text/html', false);
        $fetch($missing, 'text/markdown', 404, 'text/html', false);
    } finally {
        foreach ($saved as $key => $value) {
            if ($value === null) {
                delete_option($key);
            } else {
                update_option($key, $value);
            }
        }
        if ($posts_page) {
            wp_delete_post($posts_page, true);
        }
        if ($fixture) {
            wp_delete_post($fixture, true);
        }
    }
}
WP_CLI::success($checked . ' Markdown negotiation checks passed.');

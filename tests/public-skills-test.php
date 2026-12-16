<?php
/**
 * Run via wp eval-file on a disposable site. AISEO_API_HTTP=1 exercises loopback requests.
 *
 * @package AISEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}
if (!defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$check = static function ($ok, $name) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($name);
    }
    ++$checks;
};
$base = AISEO_Public_Skills::BASE;
$index = AISEO_Public_Skills::INDEX_PATH;
$skill = AISEO_Public_Skills::SKILL_PATH;
$option = AISEO_Agent_Discovery::OPTION_KEY;
$settings = get_option($option, null);
$public = get_option('blog_public', null);
$subdirectory = static function ($url) {
    return 'https://example.org/subsite' . wp_parse_url($url, PHP_URL_PATH);
};
try {
    update_option($option, array('public_api' => '1', 'markdown_twins' => '1', 'private_marker' => 'never-publish-this'));
    update_option('blog_public', '1');
    $check(AISEO_Public_Skills::enabled(), 'public API opt-in');
    add_filter('aiseo_public_skills_enabled', '__return_false');
    $check(!AISEO_Public_Skills::enabled() && AISEO_Public_API::enabled(), 'another skills provider can take ownership');
    remove_filter('aiseo_public_skills_enabled', '__return_false');
    $manifest = AISEO_Public_Skills::index();
    $document = AISEO_Public_Skills::document();
    $check($manifest['$schema'] === 'https://schemas.agentskills.io/discovery/0.2.0/schema.json', 'discovery schema');
    $check(count($manifest['skills']) === 1, 'single skill');
    $entry = $manifest['skills'][0];
    $check($entry['type'] === 'skill-md' && $entry['name'] === 'read-public-posts', 'skill type and name');
    $check($entry['url'] === wp_parse_url(home_url($skill), PHP_URL_PATH), 'same-site artifact');
    $check($entry['digest'] === 'sha256:' . hash('sha256', $document), 'digest covers the entire document');
    $check(strpos($document, "---\nname: read-public-posts\ndescription: " . $entry['description'] . "\n---\n\n# ") === 0, 'matching YAML and Markdown');
    $check(strpos($document, '## When to use this skill') !== false, 'specific usage guidance');
    $check(strpos($document, 'never-publish-this') === false && strpos($document, '/wp-admin/') === false, 'no private settings or admin links');
    foreach (array(AISEO_Public_API::ROOT . 'posts?limit=3', AISEO_Public_API::DOCS, AISEO_Public_API::SPEC) as $link) {
        $check(strpos($document, $link) !== false, 'API link ' . $link);
    }
    foreach (array('/.well-known/agent-skills-old/', '/.well-known/mcp', '/index.md', '/other' . $skill) as $other) {
        $check(AISEO_Public_Skills::route(home_url($other)) === '', 'unrelated route ' . $other);
    }
    foreach (array($skill . '/', strtolower($skill), $index . '.bak', $base . 'unknown/SKILL.md') as $missing) {
        $check(AISEO_Public_Skills::route(home_url($missing)) === 'missing', 'unknown file ' . $missing);
    }
    add_filter('home_url', $subdirectory);
    $check(AISEO_Public_Skills::route(home_url($index . '?v=1')) === 'index', 'subdirectory and query');
    $check(AISEO_Public_Skills::route($skill) === '', 'other site at origin root');
    $check(AISEO_Public_Skills::index()['skills'][0]['url'] === wp_parse_url(home_url($skill), PHP_URL_PATH), 'subdirectory index URL');
    $check(strpos(AISEO_Public_Skills::document(), '/subsite/') !== false, 'subdirectory guide');
    remove_filter('home_url', $subdirectory);

    if (getenv('AISEO_API_HTTP') === '1') {
        $check(in_array(wp_parse_url(home_url('/'), PHP_URL_HOST), array('localhost', '127.0.0.1', '[::1]'), true), 'loopback only');
        $fetch = static function ($path, $status, $method = 'GET') use ($check) {
            $response = wp_remote_request(home_url($path), array('method' => $method, 'redirection' => 0));
            $actual = wp_remote_retrieve_response_code($response);
            $check($actual === $status, $method . ' ' . $path . ' got ' . $actual . ' expected ' . $status);
            return $response;
        };
        foreach (array($index, $base, untrailingslashit($base)) as $path) {
            $response = $fetch($path, 200);
            $check(strpos(wp_remote_retrieve_header($response, 'content-type'), 'application/json') === 0, 'JSON index');
            $check(json_decode(wp_remote_retrieve_body($response), true) === $manifest, 'exact manifest, no redirect');
        }
        $response = $fetch($skill, 200);
        $check(strpos(wp_remote_retrieve_header($response, 'content-type'), 'text/markdown') === 0, 'Markdown with twins enabled');
        $check('sha256:' . hash('sha256', wp_remote_retrieve_body($response)) === $entry['digest'], 'HTTP byte integrity');
        foreach (array($skill, $index) as $path) {
            $head = $fetch($path, 200, 'HEAD');
            $check(wp_remote_retrieve_body($head) === '', 'HEAD omits content');
            $check(strpos(wp_remote_retrieve_header($head, 'cache-control'), 'no-store') !== false, 'no storage after opt-out');
            $check(wp_remote_retrieve_header($head, 'x-content-type-options') === 'nosniff', 'nosniff');
            $check(wp_remote_retrieve_header($fetch($path, 405, 'POST'), 'allow') === 'GET, HEAD', 'read-only');
        }
        $fetch($base . 'missing/SKILL.md', 404);
        $fetch($index . '.bak', 404, 'HEAD');
        $fetch(AISEO_Public_API::SPEC, 200);
        update_option('blog_public', '0');
        $fetch($index, 404);
        $fetch($skill, 404);
        update_option('blog_public', '1');
        update_option($option, array('public_api' => '0', 'markdown_twins' => '1'));
        $fetch($index, 404);
        $fetch($skill, 404);
    }
} finally {
    remove_filter('home_url', $subdirectory);
    remove_filter('aiseo_public_skills_enabled', '__return_false');
    $settings === null ? delete_option($option) : update_option($option, $settings);
    $public === null ? delete_option('blog_public') : update_option('blog_public', $public);
}
WP_CLI::success($checks . ' public skills checks passed.');

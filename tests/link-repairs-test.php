<?php
/** Run only on disposable installs with AISEO_LINK_TEST_SITE=1 wp eval-file tests/link-repairs-test.php --user=admin */
if ( ! defined( 'ABSPATH' ) ) { exit; }
if (getenv('AISEO_LINK_TEST_SITE') !== '1' || !defined('WP_CLI') || !current_user_can('manage_options')) {
    return;
}
global $wpdb;
$checks = 0;
$assert = static function ($condition, $label) use (&$checks) {
    if (!$condition) {
        WP_CLI::error($label);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $label);
};
$fixtures = array();
add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
// A documentation address lets the public-URL validation run without a DNS lookup.
add_filter('pre_option_home', static function () { return 'http://192.0.2.42'; });
add_filter('pre_http_request', static function ($default, $args, $url) use (&$fixtures) {
    if (!isset($fixtures[$url])) {
        return new WP_Error('fixture', 'No external requests in test');
    }
    list($status, $body, $headers) = $fixtures[$url];
    return array('headers' => $headers, 'response' => array('code' => $status, 'message' => ''), 'body' => $body, 'cookies' => array());
}, 100, 3);
$create = static function ($title, $text = '', $type = 'post') {
    return wp_insert_post(array('post_title' => $title, 'post_type' => $type, 'post_content' => $text, 'post_status' => 'publish'));
};
$target = $create('Harbour directions', '', 'page');
$url = get_permalink($target);
$block = '<!-- wp:paragraph --><p>See Harbour directions before leaving.</p><!-- /wp:paragraph -->';
$source = $create('Getting here', $block);
$linker = new AISEO_Internal_Linking();
AISEO_Link_Index::reset();
while (!AISEO_Link_Index::advance()) {
    if (!get_option(AISEO_Link_Index::STATE)) {
        WP_CLI::error('Index unavailable');
    }
}
$status = static function () use ($target, $linker) { return $linker->incoming_status($target); };
$update = static function ($id, $html) { wp_update_post(wp_slash(array('ID' => $id, 'post_content' => $html))); };
$assert($status()['is_orphan'] === true, 'Isolated page recognized outside post list');
$check_report = AISEO_Unified_Report::generate_report($target);
$assert($check_report['sections']['internal_linking']['metrics']['is_orphan'] === true, 'Unified report uses the incoming index');
$analysis = (new AISEO_Advanced_Analysis())->analyze_comprehensive($target);
$assert($analysis['analyses']['orphan_content']['score'] === 0, 'No false perfect score');
$assert(in_array($target, array_column($linker->detect_orphans(array('post_type' => 'page'))['orphans'], 'post_id'), true), 'Orphan queue and analysis agree');
$preview = AISEO_Link_Repairs::preview($source, $target);
$assert($preview && $preview['anchor'] === 'Harbour directions' && AISEO_Link_Repairs::suggestions($target), 'Paragraph preview and inbound suggestions');
$update($source, $block . ' Newer change');
$assert(is_wp_error(AISEO_Link_Repairs::change($source, $target, $preview['hash'])), 'Stale proposal rejected');
$update($source, $block);
$assert(AISEO_Link_Repairs::change($source, $target, $preview['hash']) === true && $status()['incoming_count'] === 1, 'Apply and recheck count');
$assert(!AISEO_Link_Repairs::preview($source, $target), 'No duplicate insertion');
$assert(AISEO_Unified_Report::generate_report($target)['sections']['internal_linking']['metrics']['is_orphan'] === false, 'Unified report refreshes when source changes');
$undo = get_post_meta($source, AISEO_Link_Repairs::UNDO, true);
$assert(AISEO_Link_Repairs::change($source, $target, $undo['hash'], true) === true && get_post($source)->post_content === $block && $status()['is_orphan'], 'Undo round-trips Gutenberg markup');
$update($source, 'Plain Harbour directions in a classic post');
$preview = AISEO_Link_Repairs::preview($source, $target);
$assert($preview && AISEO_Link_Repairs::change($source, $target, $preview['hash']) === true, 'Classic Editor insertion');
$undo = get_post_meta($source, AISEO_Link_Repairs::UNDO, true);
$update($source, '<p><code>Harbour directions</code></p>');
$assert(!AISEO_Link_Repairs::preview($source, $target) && is_wp_error(AISEO_Link_Repairs::change($source, $target, $undo['hash'], true)), 'Skip code and refuse stale undo');
$update($target, '<a href="' . $url . '">self</a>');
$update($source, '<a href="https://outside.example' . wp_parse_url($url, PHP_URL_PATH) . '">external</a>');
$assert($status()['is_orphan'] === true, 'External and self links excluded');
foreach (array($url . '#arrival', wp_parse_url($url, PHP_URL_PATH), '../' . basename($url) . '/#fragment', '/?page_id=' . $target) as $href) {
    $update($source, '<a href = "' . $href . '">See more</a>');
    $assert($status()['sources'] === array($source), 'Count source ' . $href);
}
wp_update_post(array('ID' => $source, 'post_password' => 'protected'));
$assert($status()['is_orphan'] === true, 'Password protected source excluded');
wp_update_post(array('ID' => $source, 'post_password' => ''));
$old = '/old-' . $target;
(new AISEO_Redirects())->create_redirect($old, $url, '301');
$update($source, '<a href="' . $old . '">old</a>');
$assert($status()['incoming_count'] === 1, 'Unconditional local redirect counted');
$update($source, $block);
update_post_meta($target, '_aiseo_noindex', '1');
$assert(!AISEO_Link_Repairs::preview($source, $target), 'Excluded target protected');
delete_post_meta($target, '_aiseo_noindex');
$manager = get_current_user_id();
wp_set_current_user(0);
$assert(!AISEO_Link_Repairs::preview($source, $target), 'No unauthorized editing');
wp_set_current_user($manager);
for ($i = 0; $i < 12; ++$i) {
    $create('Unrelated article ' . $i);
}
add_filter('aiseo_orphan_scan_limit', static function () { return 10; });
AISEO_Link_Index::reset();
$assert($status()['is_orphan'] === null, 'Partial coverage is unknown');
while (!AISEO_Link_Index::advance()) { /* Continue from cursor. */ }
$assert($status()['is_orphan'] === true, 'Completed cursor scan is authoritative');
$map = home_url('/sitemap_index.xml');
$xml = home_url('/pages.xml');
$broken = home_url('/harbour-direction-old-' . $target . '/');
$update($source, '<p><a href="' . $broken . '#intro">Outdated</a></p>');
$fixtures[$map] = array(200, '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"><sitemap><loc>' . $xml . '</loc></sitemap></sitemapindex>', array());
$fixtures[$xml] = array(200, '<urlset><url><loc>' . $url . '</loc></url></urlset>', array());
$fixtures[$url] = array(200, '<html><head><title>Harbour</title><meta name="description" content="Arrival"><link rel="canonical" href="' . $url . '"><script type="application/ld+json">{"@type":"WebPage"}</script></head><body>Harbour</body></html>', array());
$fixtures[$broken] = array(404, 'Missing', array());
$inspect = static function ($url, $id = 0, $listed = true) {
    return AISEO_Link_Crawl::inspect(array('url' => $url, 'post_id' => $id, 'kind' => 'post', 'listed' => $listed), array('sitemap' => true,'sitemap_ok' => true));
};
$assert(AISEO_Link_Crawl::control('start') === true, 'Start scan');
AISEO_Link_Crawl::tick();
AISEO_Link_Crawl::control('pause');
$state = get_option(AISEO_Link_Crawl::STATE);
AISEO_Link_Crawl::tick();
$assert(get_option(AISEO_Link_Crawl::STATE) === $state && $state['paused'], 'Pause retains cursor');
AISEO_Link_Crawl::control('resume');
// The disposable site can contain fixtures from previous suites. A fixed 25
// batches could leave the newest broken link unvisited on a larger test site.
$deadline = microtime(true) + 60;
while (get_option(AISEO_Link_Crawl::STATE)['phase'] !== 'done' && microtime(true) < $deadline) {
    AISEO_Link_Crawl::tick();
}
$assert(get_option(AISEO_Link_Crawl::STATE)['phase'] === 'done', 'Finish the entire fixture crawl before checking issues');
$entry = AISEO_Link_Crawl::result($target);
$assert($entry && $entry['title'] === 'Harbour' && $entry['description'] === 'Arrival' && $entry['schema_valid'] && !$entry['issues'], 'Sitemap reconciliation and actual rendered tags');
$unexpected_canonical = __('Unexpected canonical', 'seo-wordpress');
$missing_sitemap = __('Missing from the XML sitemap', 'seo-wordpress');
$original_fixture = $fixtures[$url];
$preferred_url = add_query_arg('lang', 'alternate', $url);
$filtered_canonical = $preferred_url;
$canonical_callback = static function ($canonical, $post) use ($target, &$filtered_canonical) {
    return $post instanceof WP_Post && $post->ID === $target ? $filtered_canonical : $canonical;
};
add_filter('aiseo_canonical', $canonical_callback, 10, 2);
try {
    $fixtures[$url][1] = str_replace('href="' . $url . '"', 'href="' . esc_url($preferred_url) . '"', $original_fixture[1]);
    $check = $inspect($url, $target, false);
    $assert($check['verified'] && $check['canonical'] === $preferred_url && !$check['issues'], 'A matching alternate canonical and intentional XML omission raise no issues');

    $fixtures[$url] = $original_fixture;
    $check = $inspect($url, $target, false);
    $assert($check['issues'] === array($unexpected_canonical), 'Actual canonical drift still raises an issue when XML correctly omits the source');

    $filtered_canonical = $url;
    $check = $inspect($url, $target, false);
    $assert($check['issues'] === array($missing_sitemap), 'A missing self-canonical page still raises a sitemap issue');

    $filtered_canonical = '';
    $fixtures[$url][1] = str_replace('<link rel="canonical" href="' . $url . '">', '', $original_fixture[1]);
    $check = $inspect($url, $target, false);
    $assert($check['issues'] === array($missing_sitemap), 'A suppressed canonical tag still leaves the owning page eligible for XML');
    $assert(!$inspect($url, $target)['issues'], 'A listed page can intentionally omit its HTML canonical tag');
} finally {
    remove_filter('aiseo_canonical', $canonical_callback, 10);
    $fixtures[$url] = $original_fixture;
}
$site_name = get_option('blogname');
update_option('blogname', 'Changed HTML');
$assert(AISEO_Link_Crawl::result($target) === null, 'A site title change invalidates a prior response');
update_option('blogname', $site_name);
update_post_meta($target, '_aiseo_meta_title', 'Updated title');
$assert(AISEO_Link_Crawl::result($target) === null, 'Post metadata invalidates a prior response without changing post_modified');
$assert(AISEO_Link_Crawl::sources($broken) === array((string) $source) && AISEO_Link_Repairs::dashboard_issues()[0]['url'] === $broken, 'Dashboard and source drilldown');
$test = home_url('/temporary/');
foreach (array(410,429,503) as $code) {
    $fixtures[$test] = array($code, '', array());
    $assert($inspect($test)['status'] === $code, 'HTTP response ' . $code);
}
$fixtures[$test] = array(301, '', array('location' => $test));
$assert(stripos(implode(' ', $inspect($test)['issues']), 'loop') !== false, 'Redirect loop detected');
$fixtures[$test] = array(302, '', array('location' => 'https://outside.example/'));
$assert(!$inspect($test)['verified'], 'Off-site redirect rejected');
$fixtures[$test] = array(200, '<head><title>A</title><title>B</title><script type="application/ld+json">{</script></head>', array('x-robots-tag' => 'noindex'));
$check = $inspect($test, $target);
$assert(count($check['issues']) >= 3 && $check['noindex'] && !$check['schema_valid'], 'Duplicate tags, invalid schema and robots conflicts');
$header_class = class_exists('WpOrg\Requests\Utility\CaseInsensitiveDictionary')
    ? 'WpOrg\Requests\Utility\CaseInsensitiveDictionary'
    : 'Requests_Utility_CaseInsensitiveDictionary';
$page_head = '<html><head><title>Harbour</title><link rel="canonical" href="' . esc_url($url) . '">';
$index_conflict = __('Review conflicting indexing directives', 'seo-wordpress');
foreach (array(
    array('Neither headers nor meta', '', array(), false),
    array('Preview limits in headers and meta', '<meta name="robots" content="max-image-preview:none">', array('googlebot: max-image-preview:none, max-snippet:0, noimageindex'), false),
    array('Other crawlers and their continuation directives', '<meta name="googlebot-news" content="noindex">', array('googlebot-news: nofollow, noindex', 'bingbot: noindex'), false),
    array('Generic header after a different crawler field', '', array('bingbot: nofollow', ' NoInDeX '), true),
    array('Googlebot scope in a combined header', '', array('bingbot: follow, Googlebot: max-snippet:0, NOINDEX'), true),
    array('Generic none in HTML', '<meta name="robots" content="none">', array(), true),
    array('Googlebot noindex in HTML', '<meta name="Googlebot" content="noindex, follow">', array(), true),
) as [$label, $meta, $lines, $noindex]) {
    $headers = new $header_class($lines ? array('X-Robots-Tag' => $lines) : array());
    $fixtures[$url] = array(200, $page_head . $meta . '</head><body>Harbour</body></html>', $headers);
    $check = $inspect($url, $target);
    $assert($check['verified'] && $check['noindex'] === $noindex && in_array($index_conflict, $check['issues'], true) === $noindex, $label);
}
update_post_meta($target, '_aiseo_noindex', '1');
foreach (array('no-index' => false, 'indexifembedded' => false, 'index' => true) as $directive => $conflict) {
    $fixtures[$url] = array(200, $page_head . '</head><body>Harbour</body></html>', array('x-robots-tag' => 'noindex, ' . $directive));
    $check = $inspect($url, $target, false);
    $assert($check['noindex'] && in_array($index_conflict, $check['issues'], true) === $conflict, 'Detect only an explicit index conflict with noindex for ' . $directive);
}
delete_post_meta($target, '_aiseo_noindex');
$assert(is_wp_error(AISEO_Link_Crawl::redirect($test, $url)), 'Unconfirmed broken source rejected');
$assert(!is_wp_error(AISEO_Link_Crawl::redirect($broken, $url)), 'Approve confirmed redirect');
// WordPress rejects documentation ranges off-site. Use a public IP with mocked HTTP.
$external = 'https://93.184.216.34/incoming-' . $target;
$assert(AISEO_Link_Repairs::import($external . ',' . $broken . "\n" . $external . ',' . $broken) === 1, 'Backlink import deduplicated');
$backlinks = new AISEO_Backlink();
$tracked = $backlinks->get_backlinks(array('target_url' => $broken))[0]['id'];
foreach (array('active' => array(200, '<a href="' . $broken . '">OK</a>', array()), 'unavailable' => array(429, '', array()), 'lost' => array(200, '<p>' . $broken . '</p>', array())) as $expected => $response) {
    $fixtures[$external] = $response;
    $assert($backlinks->check_backlink_status($tracked)['status'] === $expected, 'Backlink status ' . $expected);
}
foreach (array(array('target' => $target), array('section' => 'links'), array('section' => 'scan'), array('section' => 'sources')) as $query) {
    $_GET = $query;
    ob_start();
    AISEO_Link_Repairs::page();
    $html = ob_get_clean();
    $assert(strpos($html, 'Link repairs') !== false, 'Rendered ' . wp_json_encode($query));
}
WP_CLI::success($checks . ' link repair checks passed');

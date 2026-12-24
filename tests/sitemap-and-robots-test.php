<?php
/** Run via wp eval-file on a disposable WordPress installation. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$assert = static function ($passed, $message) use (&$checks) {
    if (!$passed) {
        throw new RuntimeException($message);
    }
    ++$checks;
};

$original_query = $GLOBALS['wp_query'];
$public = '1';
$settings = array('noindex_search_results' => true);
$visibility = static function () use (&$public) {
    return $public;
};
$robots_settings = static function () use (&$settings) {
    return $settings;
};
$independent_directives = static function ($robots) {
    return array_merge($robots, array('noindex' => true, 'noarchive' => true));
};
$render_robots = static function () {
    ob_start();
    if (function_exists('wp_robots')) {
        wp_robots();
    } else {
        (new AISEO_Meta())->output_legacy_robots();
    }
    return ob_get_clean();
};

try {
    add_filter('pre_option_blog_public', $visibility);
    add_filter('pre_option_' . AISEO_Robots::OPTION_KEY, $robots_settings);
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_search = true;

    $assert(strpos($render_robots(), 'noindex') !== false, 'Public search results use noindex by default');
    $settings['noindex_search_results'] = false;
    $assert(strpos($render_robots(), 'noindex') === false, 'The switch can disable search-specific noindex on a public site');

    add_filter('wp_robots', $independent_directives, 15);
    $tag = $render_robots();
    $assert(strpos($tag, 'noindex') !== false && strpos($tag, 'noarchive') !== false, 'Independent robots directives are retained');
    remove_filter('wp_robots', $independent_directives, 15);

    $GLOBALS['wp_query']->is_paged = true;
    $settings['noindex_paginated'] = true;
    $assert(strpos($render_robots(), 'noindex') !== false, 'The pagination rule can still noindex search results');
    $GLOBALS['wp_query']->is_paged = false;

    $public = '0';
    foreach (array(false, true) as $search_noindex) {
        $settings['noindex_search_results'] = $search_noindex;
        $tag = $render_robots();
        $assert(strpos($tag, 'noindex') !== false && strpos($tag, 'nofollow') !== false, 'The site-wide setting takes precedence on search results');
    }

    $GLOBALS['wp_query']->is_search = false;
    $assert(strpos($render_robots(), 'noindex') !== false, 'Other pages retain the site-wide rule');
    $public = '1';
    $assert(strpos($render_robots(), 'noindex') === false, 'The search rule leaves other public pages alone');
} finally {
    remove_filter('wp_robots', $independent_directives, 15);
    remove_filter('pre_option_blog_public', $visibility);
    remove_filter('pre_option_' . AISEO_Robots::OPTION_KEY, $robots_settings);
    $GLOBALS['wp_query'] = $original_query;
}

foreach (array(
    'en-GB' => 'en',
    'pt_BR' => 'pt',
    'de_DE_formal' => 'de',
    'ast' => 'ast',
    'zh_CN' => 'zh-cn',
    'zh_TW' => 'zh-tw',
    'zh-Hant-HK' => 'zh-tw',
    'zh-Hans-TW' => 'zh-cn',
    'invalid locale' => '',
    '' => '',
) as $locale => $expected) {
    $assert(AISEO_Sitemap::normalize_news_language($locale) === $expected, 'Normalize news language ' . $locale);
}
$assert(is_string(AISEO_Sitemap::default_news_language()) && AISEO_Sitemap::default_news_language() !== '', 'The WordPress language has a news fallback');

$sitemap = new AISEO_Sitemap();
$maps = array(
    'output_sitemap_index' => 'sitemapindex',
    'output_archives_sitemap' => 'urlset',
    'output_sitemap' => 'urlset',
    'output_taxonomy_sitemap' => 'urlset',
    'output_users_sitemap' => 'urlset',
    'output_image_sitemap' => 'urlset',
    'output_video_sitemap' => 'urlset',
    'output_news_sitemap' => 'urlset',
);
foreach ($maps as $method => $root) {
    $arguments = $method === 'output_sitemap' ? array('post') : array();
    if ($method === 'output_taxonomy_sitemap') {
        $arguments = array('category');
    }
    $map = new ReflectionMethod($sitemap, $method);
    $map->setAccessible(true);
    ob_start();
    $map->invokeArgs($sitemap, $arguments);
    $xml = ob_get_clean();
    $document = new DOMDocument();
    $assert($document->loadXML($xml, LIBXML_NONET), 'Valid XML from ' . $method);
    $assert($document->documentElement->localName === $root && $document->documentElement->namespaceURI === 'http://www.sitemaps.org/schemas/sitemap/0.9', 'Sitemap root and namespace from ' . $method);
    $assert(substr_count($xml, '<?xml-stylesheet type="text/css"') === 1 && strpos($xml, 'assets/sitemap.css') !== false, 'Browser stylesheet from ' . $method);
}

$news_post = wp_insert_post(array(
    'post_title' => 'Google News language fixture',
    'post_type' => 'post',
    'post_status' => 'publish',
    'meta_input' => array('_aiseo_schema_type' => 'newsarticle'),
), true);
$assert(is_int($news_post) && $news_post > 0, 'Create a recent news article');

$news_setting = '';
$publication = static function () {
    return "Publisher's &amp; Reader&#8217;s News";
};
$news_option = static function () use (&$news_setting) {
    return $news_setting;
};
$site_locale = static function () {
    return 'pt_BR';
};
try {
    add_filter('pre_option_aiseo_news_language', $news_option);
    add_filter('pre_option_aiseo_news_publication', $publication);
    add_filter('locale', $site_locale);
    $news_output = new ReflectionMethod($sitemap, 'output_news_sitemap');
    $news_output->setAccessible(true);

    foreach (array('' => 'pt', 'invalid locale' => 'pt', 'en-GB' => 'en', 'zh_HK' => 'zh-tw') as $saved => $expected) {
        $news_setting = $saved;
        ob_start();
        $news_output->invoke($sitemap);
        $xml = ob_get_clean();
        $document = new DOMDocument();
        $assert($document->loadXML($xml, LIBXML_NONET), 'Parse the published news article');
        $xpath = new DOMXPath($document);
        $xpath->registerNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
        $xpath->registerNamespace('news', 'http://www.google.com/schemas/sitemap-news/0.9');
        $entry = $xpath->evaluate('string(//sm:url[news:news/news:title="Google News language fixture"]/news:news/news:publication/news:language)');
        $assert($entry === $expected, 'The news XML uses the expected code for ' . $saved);
        $name = $xpath->evaluate('string(//sm:url[news:news/news:title="Google News language fixture"]/news:news/news:publication/news:name)');
        $assert($name === "Publisher's & Reader’s News", 'The News sitemap XML decodes apostrophes and ampersands exactly once');
    }
} finally {
    remove_filter('locale', $site_locale);
    remove_filter('pre_option_aiseo_news_language', $news_option);
    remove_filter('pre_option_aiseo_news_publication', $publication);
    wp_delete_post($news_post, true);
}

$type = 'aiseo_site_fixture';
register_post_type($type, array('public' => true, 'has_archive' => true, 'rewrite' => false));
$enabled_types = static function () use ($type) {
    return array($type);
};
$front = 'posts';
$front_option = static function () use (&$front) {
    return $front;
};
$archive_settings = array();
$archive_option = static function () use (&$archive_settings) {
    return $archive_settings;
};
$index_settings = array('noindex_singular_post_types' => array($type));
$indexing_option = static function () use (&$index_settings) {
    return $index_settings;
};
$render_map = static function ($method, $arguments = array()) use ($sitemap, $assert) {
    $renderer = new ReflectionMethod($sitemap, $method);
    $renderer->setAccessible(true);
    ob_start();
    $result = $renderer->invokeArgs($sitemap, $arguments);
    $xml = ob_get_clean();
    if (is_string($result)) {
        $xml = $result;
    }
    $parsed = simplexml_load_string($xml, 'SimpleXMLElement', LIBXML_NONET);
    $assert($parsed instanceof SimpleXMLElement, 'Sitemap XML parses for ' . $method);
    $parsed->registerXPathNamespace('sm', 'http://www.sitemaps.org/schemas/sitemap/0.9');
    return $parsed;
};
$locations = static function ($parsed, $entry) {
    return array_map('strval', $parsed->xpath('/sm:' . ($entry === 'url' ? 'urlset' : 'sitemapindex') . '/sm:' . $entry . '/sm:loc'));
};
$fixture_ids = array();
try {
    add_filter('pre_option_aiseo_sitemap_post_types', $enabled_types);
    add_filter('pre_option_show_on_front', $front_option);
    add_filter('pre_option_aiseo_archive_' . $type, $archive_option);
    add_filter('pre_option_' . AISEO_Robots::OPTION_KEY, $indexing_option);
    $archive_url = get_post_type_archive_link($type);
    $archive_locations = $locations($render_map('output_archives_sitemap'), 'url');
    $assert($archive_locations === array(home_url('/'), $archive_url), 'Posts homepage and eligible CPT archive are listed, even with a singular-only noindex policy');
    $front = 'page';
    $assert($locations($render_map('output_archives_sitemap'), 'url') === array($archive_url), 'A static front page stays in the normal pages sitemap');
    $archive_settings = array('show_in_sitemap' => false);
    $assert(!$locations($render_map('output_archives_sitemap'), 'url'), 'An archive excluded from sitemaps is omitted');
    $archive_settings = array('robots_index' => 'noindex');
    $assert(!$locations($render_map('output_archives_sitemap'), 'url'), 'An individually noindexed archive is omitted');
    $archive_settings = array();
    $index_settings = array('noindex_post_types' => array($type));
    $assert(!$locations($render_map('output_archives_sitemap'), 'url'), 'A globally noindexed post type archive is omitted');
    $index_settings = array();

    $insert_video_fixture = static function ($title, $content, $metadata = array()) use ($type, &$fixture_ids, $assert) {
        $id = wp_insert_post(array(
            'post_title' => $title,
            'post_content' => $content,
            'post_type' => $type,
            'post_status' => 'publish',
            'meta_input' => $metadata,
        ), true);
        $assert(is_int($id) && $id > 0, 'Create a video sitemap fixture');
        $fixture_ids[] = $id;
        return $id;
    };
    $insert_video_fixture('Channel link only', 'https://www.youtube.com/channel/fixtures');
    $insert_video_fixture('Vimeo owner link only', 'https://vimeo.com/fixtures');
    $assert(!in_array(home_url('/video-sitemap.xml'), $locations($render_map('generate_sitemap_index'), 'sitemap'), true), 'A site with video channel links alone has no video child map');

    $valid_video = $insert_video_fixture("Reader's &amp; Editor’s recording",
        "A recorded demonstration for readers.\n\nhttps://www.youtube.com/watch?v=abcdefghijk",
        array('_aiseo_meta_description' => "Reader's demonstration &amp; review"));
    for ($n = 0; $n < 51; ++$n) {
        $insert_video_fixture('Image-indexing excluded video ' . $n, 'https://www.youtube.com/watch?v=zyxwvutsrqp',
            array('_aiseo_noimageindex' => '1'));
    }
    $maps = $locations($render_map('generate_sitemap_index'), 'sitemap');
    $assert(in_array(home_url('/wp-sitemap-archives-1.xml'), $maps, true), 'Index links the separate archive sitemap');
    $assert(in_array(home_url('/video-sitemap.xml'), $maps, true), 'Video sitemap stays discoverable when the first eligible video is beyond the first 50 candidates');
    $video = $render_map('output_video_sitemap');
    $assert($locations($video, 'url') === array(get_permalink($valid_video)), 'Video output matches exactly the advertised eligibility');
    $video->registerXPathNamespace('video', 'http://www.google.com/schemas/sitemap-video/1.1');
    $title = $video->xpath('/sm:urlset/sm:url/video:video/video:title');
    $assert((string) $title[0] === "Reader’s & Editor’s recording", 'Media titles use single XML escaping');
    foreach (array('video', 'image', 'news') as $media) {
        $assert(!$locations($render_map('output_' . $media . '_sitemap', array(999, true)), 'url'),
            'Out-of-range ' . $media . ' sitemap still returns parseable XML');
    }
} finally {
    foreach ($fixture_ids as $fixture_id) {
        wp_delete_post($fixture_id, true);
    }
    remove_filter('pre_option_' . AISEO_Robots::OPTION_KEY, $indexing_option);
    remove_filter('pre_option_aiseo_archive_' . $type, $archive_option);
    remove_filter('pre_option_show_on_front', $front_option);
    remove_filter('pre_option_aiseo_sitemap_post_types', $enabled_types);
    unregister_post_type($type);
}
$our_directive = 'sitemap: ' . home_url('/sitemap_index.xml');
$robots = "User-agent: *\r\n" . $our_directive . " # Already listed\r\nSitemap: " . home_url('/another-map.xml') . "\r\n";
$assert($sitemap->add_sitemap_to_robots($robots, true) === $robots,
    'Preserve other robots sitemap declarations and avoid duplicating the exact AISEO URL');
$assert(strpos($sitemap->add_sitemap_to_robots("Sitemap: " . home_url('/another-map.xml') . "\n", true), home_url('/sitemap_index.xml')) !== false,
    'An independent sitemap directive does not suppress discovery of the AISEO map');

WP_CLI::success($checks . ' sitemap and robots checks passed.');

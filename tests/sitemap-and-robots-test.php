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
$news_option = static function () use (&$news_setting) {
    return $news_setting;
};
$site_locale = static function () {
    return 'pt_BR';
};
try {
    add_filter('pre_option_aiseo_news_language', $news_option);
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
    }
} finally {
    remove_filter('locale', $site_locale);
    remove_filter('pre_option_aiseo_news_language', $news_option);
    wp_delete_post($news_post, true);
}

WP_CLI::success($checks . ' sitemap and robots checks passed.');

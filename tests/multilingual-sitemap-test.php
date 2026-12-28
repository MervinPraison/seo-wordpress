<?php
/** Run via wp eval-file on a disposable WordPress installation without translation plugins. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

if (defined('ICL_SITEPRESS_VERSION') || function_exists('pll_languages_list') || class_exists('TRP_Translate_Press')) {
    WP_CLI::error('Use an isolated WordPress fixture without multilingual plugins.');
}
define('ICL_SITEPRESS_VERSION', 'fixture');

$checks = 0;
$assert = static function ($passed, $message) use (&$checks) {
    if (!$passed) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$seed = strtolower(wp_generate_password(8, false));
$type = 'seo-lang-' . $seed;
$posts = $terms = $groups = $memberships = $post_routes = $term_routes = array();
$language = 'region';
$excluded = array();
$taxonomy_settings = get_option(AISEO_Taxonomy_SEO::OPTION_KEY, null);
register_post_type($type, array('public' => true));
register_taxonomy_for_object_type('category', $type);

$enabled = static function () use ($type) {
    return array($type);
};
$active = static function () {
    return array(
        'en' => array('language_code' => 'en', 'tag' => 'en-US', 'default_locale' => 'en_US'),
        'region' => array('language_code' => 'region', 'tag' => 'fr-CA', 'default_locale' => 'fr_CA'),
    );
};
$group_id = static function ($value, $id, $object_type) use (&$memberships) {
    return $memberships[$object_type][(int) $id] ?? $value;
};
$translations = static function ($value, $id) use (&$groups) {
    return $groups[$id] ?? $value;
};
$current = static function () use (&$language) {
    return $language;
};
$default = static function () {
    return 'en';
};
$localized = static function ($url, $code) {
    return $code === 'region' ? add_query_arg('lang', 'qc', $url) : remove_query_arg('lang', $url);
};
$post_link = static function ($url, $post) use (&$post_routes, $localized) {
    return $localized($url, $post_routes[$post->ID] ?? 'en');
};
$term_link = static function ($url, $term) use (&$term_routes, $localized) {
    return $localized($url, $term_routes[$term->term_id] ?? 'en');
};
$exclude = static function () use (&$excluded) {
    return $excluded;
};
$paginate = static function ($query) use ($type) {
    if ($query->get('aiseo_xml_sitemap') && $query->get('post_type') === $type && !$query->get('post__in')) {
        $query->set('posts_per_page', 1);
        $query->set('orderby', 'ID');
        $query->set('order', 'ASC');
    }
};
$read = static function ($source) use ($assert) {
    $xml = simplexml_load_string($source, 'SimpleXMLElement', LIBXML_NONET);
    $assert($xml instanceof SimpleXMLElement, 'Valid sitemap XML');
    $rows = array();
    foreach ($xml->xpath('/*/*[local-name()="url"]') as $row) {
        $loc = (string) $row->xpath('./*[local-name()="loc"]')[0];
        $rows[$loc] = array();
        foreach ($row->xpath('./*[local-name()="link"]') as $link) {
            $rows[$loc][(string) $link['hreflang']] = (string) $link['href'];
        }
    }
    return $rows;
};
$rules = array(
    array('pre_option_aiseo_sitemap_post_types', $enabled, 1),
    array('pre_option_aiseo_enable_indexnow', '__return_zero', 1),
    array('wpml_active_languages', $active, 1),
    array('wpml_element_trid', $group_id, 3),
    array('wpml_get_element_translations', $translations, 2),
    array('wpml_current_language', $current, 1),
    array('wpml_default_language', $default, 1),
    array('wpml_permalink', $localized, 2),
    array('post_type_link', $post_link, 2),
    array('term_link', $term_link, 2),
    array('aiseo_sitemap_exclude_post_ids', $exclude, 1),
);
foreach ($rules as list($hook, $callback, $args)) {
    add_filter($hook, $callback, 10, $args);
}

try {
    $map = new AISEO_Sitemap();
    $term_map = new ReflectionMethod($map, 'generate_taxonomy_sitemap');
    $term_map->setAccessible(true);
    foreach (array('en', 'region') as $code) {
        $term = wp_insert_term($seed . ' ' . $code, 'category');
        $assert(is_array($term), 'Create ' . $code . ' term');
        $terms[$code] = get_term($term['term_id'], 'category');
        $post = wp_insert_post(array(
            'post_type' => $type,
            'post_status' => 'publish',
            'post_title' => $seed . ' ' . $code,
            'post_content' => 'Public translation fixture.',
        ), true);
        $assert(is_int($post) && $post > 0, 'Create ' . $code . ' post');
        $posts[$code] = $post;
        wp_set_post_terms($post, array($terms[$code]->term_id), 'category');
        $groups[1][$code] = (object) array('element_id' => $post);
        $groups[2][$code] = (object) array('element_id' => $terms[$code]->term_taxonomy_id);
        $memberships['post_' . $type][$post] = 1;
        $memberships['tax_category'][$terms[$code]->term_taxonomy_id] = 2;
        $post_routes[$post] = $term_routes[$terms[$code]->term_id] = $code;
    }

    $post_links = array_map('get_permalink', $posts);
    $term_links = array_map('get_term_link', $terms);
    $expected = array('en-US' => $post_links['en'], 'fr-CA' => $post_links['region'], 'x-default' => $post_links['en']);
    $xml = $read($map->generate_sitemap($type));
    $assert($xml[$post_links['en']] === $expected && $xml[$post_links['region']] === $expected, 'Posts emit the same reciprocal group with provider hreflang values');
    $assert(isset($expected['fr-CA']) && strpos($expected['fr-CA'], 'lang=qc') !== false, 'WPML permalinks preserve the provider language locator');

    add_action('pre_get_posts', $paginate);
    try {
        $first = $read($map->generate_sitemap($type));
        $second = $read($map->generate_sitemap($type, 2));
        $assert($first === array($post_links['en'] => $expected) && $second === array($post_links['region'] => $expected), 'Off-page translations are verified and reciprocal across sitemap windows');
    } finally {
        remove_action('pre_get_posts', $paginate);
    }

    $expected_terms = array('en-US' => $term_links['en'], 'fr-CA' => $term_links['region'], 'x-default' => $term_links['en']);
    $xml = $read($term_map->invoke($map, 'category', 1));
    $assert($xml[$term_links['en']] === $expected_terms && $xml[$term_links['region']] === $expected_terms, 'Terms emit reciprocal alternate locations');

    $filtered_urls = array();
    $record_canonical = static function ($url, $record) use (&$filtered_urls, $posts, $terms, $post_links, $term_links) {
        if ($record instanceof WP_Post && $record->ID === $posts['region']) {
            $filtered_urls['post'] = $url;
            return remove_query_arg('lang', $post_links['region']);
        }
        if ($record instanceof WP_Term && $record->term_id === $terms['region']->term_id) {
            $filtered_urls['term'] = $url;
            return $term_links['en'];
        }
        return $url;
    };
    $term_window = static function ($args) use ($terms) {
        if ($args['taxonomy'] === array('category') && $args['number'] === AISEO_Sitemap::URLS_PER_PAGE
            && $args['orderby'] === 'term_id' && $args['hide_empty']) {
            $args['include'] = array($terms['en']->term_id, $terms['region']->term_id);
            $args['offset'] = (int) ($args['offset'] / AISEO_Sitemap::URLS_PER_PAGE);
            $args['number'] = 1;
        }
        return $args;
    };
    $language = 'en';
    add_action('pre_get_posts', $paginate);
    add_filter('get_terms_args', $term_window);
    add_filter('aiseo_canonical', $record_canonical, 10, 2);
    try {
        $assert($read($map->generate_sitemap($type)) === array($post_links['en'] => array()), 'An off-page post with a different filtered language query is no longer an alternate');
        $assert($read($map->generate_sitemap($type, 2)) === array(), 'The filtered post is not listed on its old page or substituted by its target');
        $assert($read($term_map->invoke($map, 'category', 1)) === array($term_links['en'] => array()), 'An off-page term with a different filtered canonical is no longer an alternate');
        $assert($read($term_map->invoke($map, 'category', 2)) === array(), 'The filtered term is not listed on its old page or substituted by its target');
        $assert($filtered_urls === array('post' => $post_links['region'], 'term' => $term_links['region']), 'The hook receives the links of the records, independent of the current language');
    } finally {
        remove_filter('aiseo_canonical', $record_canonical, 10);
    }
    try {
        $assert($read($map->generate_sitemap($type, 2)) === array($post_links['region'] => $expected), 'Removing the callback restores the second post page with reciprocal alternates');
        $assert($read($term_map->invoke($map, 'category', 2)) === array($term_links['region'] => $expected_terms), 'Removing the callback restores the second term page with reciprocal alternates');
    } finally {
        remove_action('pre_get_posts', $paginate);
        remove_filter('get_terms_args', $term_window);
        $language = 'region';
    }

    foreach (array('_aiseo_noindex' => '1', '_aiseo_canonical_url' => $post_links['en'], '_aiseo_exclude_sitemap' => '1', '_aiseo_redirect_type' => '410') as $key => $value) {
        update_post_meta($posts['region'], $key, $value);
        $xml = $read($map->generate_sitemap($type));
        $assert($xml === array($post_links['en'] => array()), 'Unavailable post cannot appear as an alternate or a sitemap location for ' . $key);
        delete_post_meta($posts['region'], $key);
    }
    $excluded = array($posts['region']);
    add_action('pre_get_posts', $paginate);
    try {
        $xml = $read($map->generate_sitemap($type));
        $assert($xml === array($post_links['en'] => array()), 'Off-page translation lookup respects the sitemap exclusion filter');
    } finally {
        remove_action('pre_get_posts', $paginate);
        $excluded = array();
    }
    add_filter('aiseo_sitemap_post_type_urls', '__return_empty_array');
    try {
        $assert($read($map->generate_sitemap($type)) === array(), 'A custom final location filter owns the entire map');
    } finally {
        remove_filter('aiseo_sitemap_post_type_urls', '__return_empty_array');
    }

    foreach (array(array('canonical' => $term_links['en']), array('noindex' => true)) as $meta) {
        (new AISEO_Taxonomy_SEO())->update_term_meta($terms['region']->term_id, 'category', $meta);
        $xml = $read($term_map->invoke($map, 'category', 1));
        $assert($xml === array($term_links['en'] => array()), 'Noncanonical or noindex term is omitted from the reciprocal group');
        (new AISEO_Taxonomy_SEO())->update_term_meta($terms['region']->term_id, 'category', array('canonical' => '', 'noindex' => false));
    }
    wp_remove_object_terms($posts['region'], $terms['region']->term_id, 'category');
    $xml = $read($term_map->invoke($map, 'category', 1));
    $assert($xml === array($term_links['en'] => array()), 'An empty translated term has no alternate or location');

    $archive = home_url('/archive/page/2/');
    $correct = add_query_arg('lang', 'qc', $archive);
    $assert(AISEO_Multilingual::localized_archive_url($archive) === $correct, 'Archive conversion preserves the pagination and language');
    $assert(AISEO_Multilingual::localized_archive_url($correct) === $correct, 'Archive conversion is idempotent');

    $original_query = $GLOBALS['wp_query'];
    $original_rewrite = $GLOBALS['wp_rewrite'];
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_home = true;
    $GLOBALS['wp_query']->set('paged', 2);
    $GLOBALS['wp_rewrite'] = clone $original_rewrite;
    $GLOBALS['wp_rewrite']->permalink_structure = '/index.php/%postname%/';
    $language = 'en';
    $posts_home = trailingslashit(get_option('home')) . 'index.php/qc/';
    $home_with_index = static function ($url, $path) use ($posts_home) {
        return $path === '/' ? $posts_home : $url;
    };
    $show_posts = static function () {
        return 'posts';
    };
    add_filter('home_url', $home_with_index, 10, 2);
    add_filter('pre_option_show_on_front', $show_posts);
    try {
        $expected = user_trailingslashit($posts_home . $GLOBALS['wp_rewrite']->pagination_base . '/2', 'paged');
        $assert(AISEO_Meta::archive_canonical_url() === $expected, 'A localized posts home using PATHINFO permalinks includes index.php once');
        $assert(AISEO_Meta::archive_canonical_url(1) === $posts_home, 'A breadcrumb can request the localized page-one canonical');
    } finally {
        remove_filter('home_url', $home_with_index);
        remove_filter('pre_option_show_on_front', $show_posts);
        $GLOBALS['wp_query'] = $original_query;
        $GLOBALS['wp_rewrite'] = $original_rewrite;
    }
} finally {
    foreach ($rules as list($hook, $callback)) {
        remove_filter($hook, $callback);
    }
    foreach ($posts as $post) {
        wp_delete_post($post, true);
    }
    foreach ($terms as $term) {
        wp_delete_term($term->term_id, 'category');
    }
    if ($taxonomy_settings === null) {
        delete_option(AISEO_Taxonomy_SEO::OPTION_KEY);
    } else {
        update_option(AISEO_Taxonomy_SEO::OPTION_KEY, $taxonomy_settings);
    }
    unregister_post_type($type);
}

WP_CLI::success($checks . ' multilingual sitemap checks passed.');

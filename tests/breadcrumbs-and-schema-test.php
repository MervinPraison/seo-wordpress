<?php
/**
 * Verify that visible paths and connected BreadcrumbList markup agree.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

$breadcrumbs = new AISEO_Breadcrumbs();
$schema = new AISEO_Schema();
$original_query = $GLOBALS['wp_query'];
$settings = array('home_text' => 'Home &amp; Library');
$show_on_front = 'posts';
$front = 0;
$posts = array();
$terms = array();
$checks = 0;
$check = static function ($condition, $label) use (&$checks) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    $checks++;
    WP_CLI::log('PASS ' . $label);
};
$option = static function () use (&$settings) {
    return $settings;
};
$reading = static function () use (&$show_on_front) {
    return $show_on_front;
};
$homepage = static function () use (&$front, &$show_on_front) {
    return $show_on_front === 'page' ? $front : 0;
};
$make_post = static function ($options) use (&$posts) {
    $id = wp_insert_post(array_merge(array('post_status' => 'publish'), $options), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $posts[] = $id;
    return $id;
};
$make_term = static function ($title, $parent = 0) use (&$terms) {
    $term = wp_insert_term($title, 'category', array('parent' => $parent));
    if (is_wp_error($term)) {
        throw new RuntimeException($term->get_error_message());
    }
    $terms[] = $term['term_id'];
    return $term['term_id'];
};
$select = static function ($object, $kind, $page = 1) {
    $query = new WP_Query();
    $query->queried_object = $object;
    $query->queried_object_id = $object instanceof WP_Term ? (int) $object->term_id : (int) $object->ID;
    $query->is_category = $kind === 'category';
    $query->is_author = $kind === 'author';
    if ($query->is_author) {
        $query->set('author', $object->ID);
    }
    $query->is_archive = $kind === 'category' || $kind === 'author';
    $query->is_singular = !$query->is_archive;
    $query->is_single = $kind === 'post';
    $query->is_page = $kind === 'page';
    $query->is_paged = $page > 1 && $kind === 'category';
    $query->set($kind === 'category' ? 'paged' : 'page', $page);
    $GLOBALS['wp_query'] = $query;
};
$capture = static function ($method) use ($schema) {
    ob_start();
    try {
        $schema->{$method}();
        preg_match('~<script[^>]+>(.*?)</script>~s', ob_get_contents(), $match);
        return json_decode($match[1] ?? '{}', true)['@graph'] ?? array();
    } finally {
        ob_end_clean();
    }
};
$node = static function ($graph, $type) {
    foreach ($graph as $item) {
        if (($item['@type'] ?? '') === $type) {
            return $item;
        }
    }
    return array();
};
add_filter('pre_option_' . AISEO_Breadcrumbs::OPTION_KEY, $option);
add_filter('pre_option_show_on_front', $reading);
add_filter('pre_option_page_on_front', $homepage);
try {
    $seed = strtolower(wp_generate_password(8, false));
    $parent_term = $make_term('Field Guides ' . $seed);
    $primary = $make_term('Wildflowers ' . $seed, $parent_term);
    $other = $make_term('Other articles ' . $seed);
    $post = $make_post(array('post_title' => 'Identifying bluebells ' . $seed, 'post_category' => array($primary, $other)));
    update_post_meta($post, '_aiseo_primary_category', $primary);
    update_post_meta($post, '_aiseo_breadcrumb_title', 'Bluebells &amp; hyacinths');
    $select(get_post($post), 'post');
    $graph = $capture('print_post_schema');
    $trail = $node($graph, 'BreadcrumbList');
    $expected = array('Home & Library', 'Field Guides ' . $seed, 'Wildflowers ' . $seed, 'Bluebells & hyacinths');
    $check(array_column($trail['itemListElement'], 'name') === $expected, 'Structured breadcrumbs use the assigned primary category, its ancestors and the saved title');
    $check(array_map('html_entity_decode', array_column($breadcrumbs->get_breadcrumbs_array(), 'title')) === $expected, 'The visible trail shares the same hierarchy and labels');
    $check(($node($graph, 'WebPage')['breadcrumb']['@id'] ?? '') === $trail['@id'], 'The WebPage points at the emitted BreadcrumbList node');
    $check(strpos($breadcrumbs->render(), '<span aria-current="page">') !== false, 'The visible breadcrumb marks the current page');

    $unlinked = $make_post(array('post_title' => 'Article without a user ' . $seed, 'post_author' => 99999999));
    foreach (array('article', 'blogposting') as $type) {
        $data = $schema->generate_schema($unlinked, $type);
        $check(!isset($data['main']['author']), 'A missing user does not create an invented author for ' . $type);
    }

    $select(get_term($primary), 'category', 2);
    $graph = $capture('print_archive_schema');
    $trail = $node($graph, 'BreadcrumbList');
    $trail_items = $trail['itemListElement'] ?? array();
    $check(array_column($trail_items, 'name') === array('Home & Library', 'Field Guides ' . $seed, 'Wildflowers ' . $seed, 'Page 2'), 'Paginated term markup links ancestors and the first archive page before the current page');
    $check($trail_items[2]['item'] === get_term_link($primary) && $trail_items[3]['item'] === AISEO_Meta::archive_canonical_url(), 'Page one and page two have distinct breadcrumb URLs');
    $check(($node($graph, 'CollectionPage')['breadcrumb']['@id'] ?? '') === $trail['@id'], 'Archive schema connects the breadcrumb without moving its graph entry');

    $author = wp_get_current_user();
    $represent_person = static function () {
        return 'person';
    };
    $person_id = static function () use ($author) {
        return $author->ID;
    };
    add_filter('pre_option_aiseo_site_represents', $represent_person);
    add_filter('pre_option_aiseo_schema_person_id', $person_id);
    try {
        $select($author, 'author');
        ob_start();
        $profile_schema = new AISEO_Schema();
        $profile_schema->print_archive_schema();
        $html = ob_get_clean();
        preg_match('~<script[^>]+>(.*?)</script>~s', $html, $match);
        $graph = json_decode($match[1] ?? '{}', true)['@graph'] ?? array();
        $profile = $node($graph, 'ProfilePage');
        $publisher = $node($graph, 'Person');
        $check($profile['mainEntity'] === array('@id' => $publisher['@id']), 'The author profile shares the site Person when both represent the same user');
        $check($profile['inLanguage'] === get_bloginfo('language'), 'Archive schema reports the current site language');
    } finally {
        remove_filter('pre_option_aiseo_site_represents', $represent_person);
        remove_filter('pre_option_aiseo_schema_person_id', $person_id);
    }

    $parent = $make_post(array('post_type' => 'page', 'post_title' => 'Landing ' . $seed));
    $private = $make_post(array('post_type' => 'page', 'post_title' => 'Private Parent ' . $seed, 'post_status' => 'private', 'post_parent' => $parent));
    $child = $make_post(array('post_type' => 'page', 'post_title' => 'Public Child ' . $seed, 'post_parent' => $private));
    $front = $parent;
    $show_on_front = 'page';
    $select(get_post($front), 'page');
    $graph = $capture('print_post_schema');
    $check(!$node($graph, 'BreadcrumbList') && !isset($node($graph, 'WebPage')['breadcrumb']), 'The static front page has no duplicate Home trail or dangling reference');
    $select(get_post($child), 'page');
    $trail = $node($capture('print_post_schema'), 'BreadcrumbList');
    $check(array_column($trail['itemListElement'], 'name') === array('Home & Library', 'Public Child ' . $seed), 'Navigation omits nonpublic ancestors and the duplicate static front page');
    $settings['show_current'] = false;
    $check(strpos($breadcrumbs->render(), 'class="separator"') === false, 'Hiding the current item leaves no trailing separator');
    $settings['schema_enabled'] = false;
    $graph = $capture('print_post_schema');
    $check(!$node($graph, 'BreadcrumbList') && !isset($node($graph, 'WebPage')['breadcrumb']), 'The breadcrumb schema setting removes the node and its reference');
    $settings['schema_enabled'] = true;
    add_filter('aiseo_schema_breadcrumb', '__return_empty_array');
    try {
        $graph = $capture('print_post_schema');
        $check(!$node($graph, 'BreadcrumbList') && !isset($node($graph, 'WebPage')['breadcrumb']), 'A filter that removes the breadcrumb leaves no dangling reference');
    } finally {
        remove_filter('aiseo_schema_breadcrumb', '__return_empty_array');
    }
} finally {
    remove_filter('pre_option_' . AISEO_Breadcrumbs::OPTION_KEY, $option);
    remove_filter('pre_option_show_on_front', $reading);
    remove_filter('pre_option_page_on_front', $homepage);
    $GLOBALS['wp_query'] = $original_query;
    foreach (array_reverse($posts) as $post) {
        wp_delete_post($post, true);
    }
    foreach (array_reverse($terms) as $term) {
        wp_delete_term($term, 'category');
    }
}
WP_CLI::success($checks . ' breadcrumb and graph checks passed.');

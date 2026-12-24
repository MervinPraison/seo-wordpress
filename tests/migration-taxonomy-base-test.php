<?php
/**
 * Check the opt-in taxonomy short routes through WordPress rewrites.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

global $wp_filter, $wp_rewrite;
$feature = null;
foreach ($wp_filter['template_redirect']->callbacks[9] as $callback) {
    if (is_array($callback['function']) && $callback['function'][0] instanceof AISEO_Taxonomy_Base) {
        $feature = $callback['function'][0];
        break;
    }
}
if (!$feature) {
    throw new RuntimeException('Taxonomy redirects are not registered.');
}
$target = new ReflectionMethod(AISEO_Taxonomy_Base::class, 'legacy_redirect_url');
$reserved = new ReflectionMethod(AISEO_Taxonomy_Base::class, 'reserved');
if (PHP_VERSION_ID < 80100) {
    $target->setAccessible(true);
    $reserved->setAccessible(true);
}
$check = static function ($condition, $label) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    WP_CLI::log('PASS ' . $label);
};
$get_target = static function ($term, $url) use ($target, $feature) {
    return $target->invoke($feature, $term, wp_parse_url($url));
};
$options = array();
foreach (array(AISEO_Taxonomy_Base::OPTION_KEY, 'aiseo_short_taxonomy_rules_version', 'permalink_structure', 'category_base', 'rewrite_rules') as $name) {
    $options[$name] = get_option($name, null);
}
$slug = 'aiseo-short-' . strtolower(wp_generate_password(8, false, false));
$category_type = get_taxonomy('category');
$category_rewrite = $category_type->rewrite;
$term_ids = $post_ids = array();
$make_term = static function ($term_slug, $parent = 0) use (&$term_ids) {
    $result = wp_insert_term($term_slug, 'category', array('slug' => $term_slug, 'parent' => $parent));
    if (is_wp_error($result)) {
        throw new RuntimeException($result->get_error_message());
    }
    $term_ids[] = (int) $result['term_id'];
    return get_term($result['term_id'], 'category');
};
$make_page = static function ($name, $status = 'publish') use (&$post_ids) {
    $id = wp_insert_post(array('post_title' => $name, 'post_name' => $name, 'post_type' => 'page', 'post_status' => $status), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $post_ids[] = $id;
    return $id;
};

try {
    $wp_rewrite->set_permalink_structure('/%postname%/');
    $wp_rewrite->set_category_base('archive-fixture');
    $category_type->rewrite['slug'] = 'archive-fixture';
    $category_type->add_rewrite_rules();
    $category = $make_term($slug);
    $child = $make_term($slug . '-child', $category->term_id);
    $collision = $make_term($slug . '-collision');
    $make_page($slug, 'draft');
    $make_page($collision->slug);
    $base = home_url('/archive-fixture/' . $slug . '/');
    $short = home_url('/' . $slug . '/');
    $base_child = $base . $child->slug . '/';
    $short_child = $short . $child->slug . '/';
    $collision_base = home_url('/archive-fixture/' . $collision->slug . '/');
    $reserved_route = static function ($rules) use ($slug) {
        return array('^' . $slug . '/rss2/?$' => 'index.php?error=404') + $rules;
    };
    add_filter('rewrite_rules_array', $reserved_route, 9);
    update_option(AISEO_Taxonomy_Base::OPTION_KEY, array());
    $wp_rewrite->flush_rules(false);
    $check(get_term_link($category) === $base && $get_target($category, $base) === '', 'The disabled setting preserves based permalinks.');

    update_option(AISEO_Taxonomy_Base::OPTION_KEY, array('category'));
    $wp_rewrite->flush_rules(false);
    $check(get_term_link($category) === $short && $get_target($category, $base . '?label=one%20two&tag=') === $short . '?label=one%20two&tag=',
        'A matching draft leaves the archive eligible and redirect queries are preserved.');
    $check($get_target($category, $base . 'page/2/') === $short . 'page/2/' && $get_target($category, $base . 'feed/rss2/') === $short . 'feed/rss2/',
        'Pagination and native prefixed feed formats keep their endpoints.');
    $check($get_target($category, $base . 'atom/') === $short . 'atom/' && $get_target($category, $base . 'rss2/') === '',
        'Native feed aliases respect a registered reserved route.');
    $check($get_target($category, $short) === '' && $get_target($category, $base . 'unknown/') === '', 'Redirects exclude already-short URLs and unknown endpoints.');
    $check(get_term_link($child) === $short_child && $get_target($child, $base_child) === $short_child,
        'Nested taxonomy links keep their full hierarchy.');
    $check(get_term_link($collision) === $collision_base && $get_target($collision, $collision_base) === '',
        'A published page retains its path and the colliding archive retains its base.');
    $check($reserved->invoke($feature, 'fixture', array('^fixture(?:#suffix)?$' => 'index.php?error=404')),
        'Reserved path matching accepts a rewrite regex containing a literal hash.');

    $wp_rewrite->set_permalink_structure('/index.php/%postname%/');
    $category_type->add_rewrite_rules();
    $wp_rewrite->flush_rules(false);
    $pathinfo_short = home_url('/index.php/' . $slug . '/');
    $pathinfo_base = home_url('/index.php/archive-fixture/' . $slug . '/');
    $check(get_term_link($category) === $pathinfo_short && $get_target($category, $pathinfo_base) === $pathinfo_short,
        'PATHINFO permalinks preserve the front controller.');
    $check(get_term_link($collision) === home_url('/index.php/archive-fixture/' . $collision->slug . '/'),
        'PATHINFO preserves the based archive when a published page owns the short path.');
} finally {
    if (isset($reserved_route)) {
        remove_filter('rewrite_rules_array', $reserved_route, 9);
    }
    foreach ($post_ids as $id) {
        wp_delete_post($id, true);
    }
    foreach (array_reverse($term_ids) as $id) {
        wp_delete_term($id, 'category');
    }
    foreach ($options as $name => $value) {
        if ($value === null) {
            delete_option($name);
        } else {
            update_option($name, $value);
        }
    }
    $wp_rewrite->init();
    $category_type->rewrite = $category_rewrite;
    $category_type->add_rewrite_rules();
}

WP_CLI::success('Taxonomy short routes passed.');

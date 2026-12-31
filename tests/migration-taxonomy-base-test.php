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
$redirects = new AISEO_Redirects();
$category_type = get_taxonomy('category');
$category_rewrite = $category_type->rewrite;
$extra_rules_top = $wp_rewrite->extra_rules_top;
$term_ids = $post_ids = array();
$make_term = static function ($term_slug, $parent = 0) use (&$term_ids) {
    $result = wp_insert_term($term_slug, 'category', array('slug' => $term_slug, 'parent' => $parent));
    if (is_wp_error($result)) {
        throw new RuntimeException($result->get_error_message());
    }
    $term_ids[] = (int) $result['term_id'];
    return get_term($result['term_id'], 'category');
};
$make_page = static function ($name, $status = 'publish', $parent = 0) use (&$post_ids) {
    $id = wp_insert_post(array(
        'post_title' => $name,
        'post_name' => $name,
        'post_type' => 'page',
        'post_status' => $status,
        'post_parent' => $parent,
    ), true);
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
    $draft = $make_page($slug, 'draft');
    $collision_page = $make_page($collision->slug);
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

    // Core reserves feed slugs on new pages, but imported or plugin-managed content can already own one.
    $allow_atom = static function () {
        return 'atom';
    };
    add_filter('pre_wp_unique_post_slug', $allow_atom);
    try {
        $atom_page = $make_page('atom', 'publish', $draft);
    } finally {
        remove_filter('pre_wp_unique_post_slug', $allow_atom);
    }
    $check(get_term_link($category) === $short && $get_target($category, $base . 'atom/') === ''
        && $get_target($category, $base . 'feed/atom/') === $short . 'feed/atom/',
        'An existing page can own the direct Atom route while the prefixed feed stays available.');
    $check(wp_delete_post($atom_page, true) instanceof WP_Post && get_option('rewrite_rules') === false,
        'Permanently deleting a feed-path owner invalidates the persisted rules.');
    $check(get_term_link($category) === $short && $get_target($category, $base . 'atom/') === $short . 'atom/',
        'The direct Atom route recovers without saving permalinks again.');
    $check(!$redirects->permanent_sitemap_redirect($short . 'atom/'),
        'The retired page rule yields to the reclaimed Atom feed.');

    $wp_rewrite->set_permalink_structure('/index.php/%postname%/');
    $category_type->add_rewrite_rules();
    $wp_rewrite->flush_rules(false);
    $pathinfo_short = home_url('/index.php/' . $slug . '/');
    $pathinfo_base = home_url('/index.php/archive-fixture/' . $slug . '/');
    $check(get_term_link($category) === $pathinfo_short && $get_target($category, $pathinfo_base) === $pathinfo_short,
        'PATHINFO permalinks preserve the front controller.');
    $pathinfo_collision_base = home_url('/index.php/archive-fixture/' . $collision->slug . '/');
    $pathinfo_collision_short = home_url('/index.php/' . $collision->slug . '/');
    $check(get_term_link($collision) === $pathinfo_collision_base,
        'PATHINFO preserves the based archive when a published page owns the short path.');
    $saved_collision_rules = get_option('rewrite_rules');
    $check(wp_delete_post($collision_page, true) instanceof WP_Post && get_option('rewrite_rules') === false,
        'Permanently deleting a short-path owner invalidates the persisted rules.');
    $check(get_term_link($collision) === $pathinfo_collision_short
        && $get_target($collision, $pathinfo_collision_base) === $pathinfo_collision_short,
        'The formerly occupied short archive and its legacy redirect recover on PATHINFO.');
    $saved_server = $_SERVER;
    try {
        foreach (array('' => '', 'atom/' => 'atom') as $suffix => $feed) {
            $_SERVER['PATH_INFO'] = '/' . $collision->slug . '/' . $suffix;
            $_SERVER['REQUEST_URI'] = wp_parse_url($pathinfo_collision_short . $suffix, PHP_URL_PATH);
            $_SERVER['PHP_SELF'] = $_SERVER['REQUEST_URI'];
            $request = new WP();
            $request->parse_request();
            $check(($request->query_vars['taxonomy'] ?? '') === 'category'
                && ($request->query_vars['term'] ?? '') === $collision->slug
                && ($request->query_vars['feed'] ?? '') === $feed,
                'Core resolves the reclaimed taxonomy route with server-provided PATH_INFO ' . $suffix);
        }
    } finally {
        $_SERVER = $saved_server;
    }
    $check(!$redirects->permanent_sitemap_redirect($pathinfo_collision_short),
        'The retired page rule leaves the reclaimed archive eligible for XML sitemaps.');

    $regex = '^' . preg_quote(AISEO_Redirects::normalize_path($pathinfo_collision_short), '~') . '/?$';
    $manual_redirect = $redirects->create_redirect($regex, '', '410', array('is_regex' => true));
    $check(!is_wp_error($manual_redirect) && $redirects->permanent_sitemap_redirect($pathinfo_collision_short),
        'A manually added regex can still match a reclaimed path.');
    $redirects->delete_redirect($manual_redirect);

    update_option(AISEO_Taxonomy_Base::OPTION_KEY, array());
    $check($redirects->permanent_sitemap_redirect($pathinfo_collision_short)
        && $redirects->permanent_sitemap_redirect($short . 'atom/'),
        'The managed removal rules remain available when the shorter paths are turned off.');
    update_option(AISEO_Taxonomy_Base::OPTION_KEY, array('category'));
    get_term_link($collision);

    $revision = _wp_put_post_revision($draft);
    $check(is_int($revision) && $revision > 0, 'A non-viewable revision is available for deletion.');
    $warm_rules = get_option('rewrite_rules');
    $check(wp_delete_post_revision($revision) instanceof WP_Post && get_option('rewrite_rules') === $warm_rules,
        'Deleting a non-viewable revision leaves warmed rules in place.');

    update_option('aiseo_short_taxonomy_rules_version', '1', false);
    update_option('rewrite_rules', $saved_collision_rules);
    $old_generation = get_option('aiseo_sitemap_generation');
    $feature->maybe_refresh_rules();
    $check(get_term_link($collision) === $pathinfo_collision_short
        && $get_target($collision, $pathinfo_collision_base) === $pathinfo_collision_short,
        'Upgrading an existing stale rule set restores the short archive and redirect.');
    $check(get_option('aiseo_sitemap_generation') !== $old_generation,
        'Upgrading clears cached sitemaps that could have omitted the restored archive.');

    $wp_rewrite->set_permalink_structure('/%postname%/');
    $category_type->add_rewrite_rules();
    $wildcard = $make_term($slug . '-wildcard');
    $landing = $make_page($slug . '-landing');
    add_rewrite_rule('^' . $slug . '/page/97/?$', 'index.php?page_id=' . $landing, 'top');
    add_rewrite_rule('^' . $slug . '/page/3[0-9]/?$', 'index.php?page_id=' . $landing, 'top');
    $wildcard_key = '^' . preg_quote($wildcard->slug, '#') . '/page/([0-9]+)/?$';
    add_rewrite_rule($wildcard_key, 'index.php?page_id=' . $landing, 'top');
    $landing_term = $make_term($slug . '-landing');
    $lookup_term = $make_term('lookup-' . $slug, $landing_term->term_id);
    $capture_route = static function ($rules) use ($landing_term, $lookup_term) {
        return array('^(' . $landing_term->slug . ')/' . $lookup_term->slug . '/page/9/?$' => 'index.php?pagename=$matches[1]') + $rules;
    };
    add_filter('rewrite_rules_array', $capture_route, 9);
    $wp_rewrite->flush_rules(false);
    $saved_rules = get_option('rewrite_rules');
    $saved_matches = $wp_rewrite->matches;
    $saved_server = $_SERVER;
    try {
        // A fresh request reads persisted rules before WP_Rewrite sets its capture variable.
        $wp_rewrite->matches = '';
        unset($_SERVER['PATH_INFO']);
        $_SERVER['PHP_SELF'] = '/index.php';
        foreach (array('97', '%39%37', '30', '41', 'double-slash') as $number) {
            $_SERVER['REQUEST_URI'] = $number === 'double-slash'
                ? '//' . $slug . '/page/97/' : wp_parse_url($short . 'page/' . $number . '/', PHP_URL_PATH);
            $request = new WP();
            $request->parse_request();
            if ($number === '41') {
                $check(($request->query_vars['term'] ?? '') === $slug && (int) $request->query_vars['paged'] === 41,
                    'An available adjacent endpoint remains a short archive page.');
            } else {
                $check((int) ($request->query_vars['page_id'] ?? 0) === $landing,
                    'An independent registered route keeps its exact, encoded or range-matched endpoint ' . $number);
            }
        }
        $_SERVER['REQUEST_URI'] = '/' . $wildcard->slug . '/page/2/';
        $request = new WP();
        $request->parse_request();
        $check((int) ($request->query_vars['page_id'] ?? 0) === $landing
            && $saved_rules[$wildcard_key] === 'index.php?page_id=' . $landing && get_option('rewrite_rules') === $saved_rules,
            'A native rule with the same array key is preserved and parsing leaves stored rules intact.');
        $_SERVER['REQUEST_URI'] = '/' . $landing_term->slug . '/' . $lookup_term->slug . '/page/9/';
        $request = new WP();
        $request->parse_request();
        $check(($request->query_vars['pagename'] ?? '') === $landing_term->slug && empty($request->query_vars['taxonomy']),
            'A filtered rewrite rule with a captured page name keeps its native route.');
    } finally {
        $_SERVER = $saved_server;
        $wp_rewrite->matches = $saved_matches;
    }
    $check($get_target($category, $base . 'page/97/') === ''
        && $get_target($category, $base . 'page/41/?tag=test') === $short . 'page/41/?tag=test',
        'Legacy archives redirect only to endpoints owned by the archive.');
    $check(!AISEO_Taxonomy_Base::resolves_short_path(wp_parse_url($short . 'page/97/', PHP_URL_PATH))
        && AISEO_Taxonomy_Base::resolves_short_path(wp_parse_url($short . 'page/41/', PHP_URL_PATH)),
        'Managed redirect ownership follows the same rule as request routing.');

    global $wp_query;
    $saved_query = $wp_query;
    try {
        $wp_query = new WP_Query();
        $wp_query->is_category = true;
        $wp_query->queried_object = $category;
        $wp_query->queried_object_id = $category->term_id;
        $check(AISEO_Meta::archive_canonical_url(97) === $base . 'page/97/'
            && AISEO_Meta::archive_canonical_url(41) === $short . 'page/41/',
            'Archive canonicals use the based address only at a conflicting page number.');
        $check(apply_filters('paginate_links', $short . 'page/97/?label=one%20two#navigation') ===
            $base . 'page/97/?label=one%20two#navigation'
            && apply_filters('redirect_canonical', $short . 'page/97/', $base . 'page/97/') === $base . 'page/97/',
            'Page links and WordPress canonical redirects retain the archive and its query and fragment.');
    } finally {
        $wp_query = $saved_query;
    }
} finally {
    $wp_rewrite->extra_rules_top = $extra_rules_top;
    if (isset($reserved_route)) {
        remove_filter('rewrite_rules_array', $reserved_route, 9);
    }
    if (isset($capture_route)) {
        remove_filter('rewrite_rules_array', $capture_route, 9);
    }
    foreach ($post_ids as $id) {
        wp_delete_post($id, true);
    }
    foreach (array_reverse($term_ids) as $id) {
        wp_delete_term($id, 'category');
    }
    foreach ($redirects->get_redirects(array('search' => $slug, 'limit' => 100))['redirects'] as $rule) {
        $redirects->delete_redirect((int) $rule['id']);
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

<?php
/**
 * Verify that migrated and managed redirect rules agree with sitemap eligibility.
 * Run through WP-CLI on a disposable site with pretty permalinks.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

global $wpdb, $wp_rewrite;
$prefix = 'sitemap-route-' . strtolower(wp_generate_password(8, false, false));
$post_ids = array();
$redirect_ids = array();
$term_ids = array();
$options = array();
foreach (array('rewrite_rules', 'aiseo_sitemap_post_types', 'aiseo_migration_standby') as $option) {
    $options[$option] = get_option($option, null);
}
$checks = 0;
$expect = static function ($value, $label) use (&$checks) {
    if (!$value) {
        throw new RuntimeException($label);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $label);
};
$redirects = new AISEO_Redirects();
$add_redirect = static function ($source, $target, $status, $rule_options = array()) use ($redirects, &$redirect_ids) {
    $id = $redirects->create_redirect($source, $target, $status, $rule_options);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $redirect_ids[] = $id;
    return $id;
};
$add_post = static function ($title, $slug, $type = 'post') use (&$post_ids) {
    $id = wp_insert_post(array(
        'post_title' => $title, 'post_name' => $slug, 'post_type' => $type,
        'post_status' => 'publish', 'post_author' => get_current_user_id(),
    ), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $post_ids[] = $id;
    return $id;
};
$map = new AISEO_Sitemap();
$locations = static function ($body) {
    $xml = simplexml_load_string($body);
    if (!$xml) {
        throw new RuntimeException('Expected valid XML.');
    }
    $locations = array();
    foreach ($xml->url as $item) {
        $locations[] = (string) $item->loc;
    }
    return $locations;
};
$read_cached_posts = static function () use ($map, $locations) {
    $method = new ReflectionMethod(AISEO_Sitemap::class, 'output_sitemap');
    if (PHP_VERSION_ID < 80100) {
        $method->setAccessible(true);
    }
    ob_start();
    try {
        $method->invoke($map, 'post');
        return $locations(ob_get_contents());
    } finally {
        ob_end_clean();
    }
};
$read_index = static function () use ($map) {
    $method = new ReflectionMethod(AISEO_Sitemap::class, 'generate_sitemap_index');
    if (PHP_VERSION_ID < 80100) {
        $method->setAccessible(true);
    }
    $xml = simplexml_load_string($method->invoke($map));
    if (!$xml) {
        throw new RuntimeException('Expected a valid XML sitemap index.');
    }
    $entries = array();
    foreach ($xml->sitemap as $item) {
        $entries[(string) $item->loc] = (string) $item->lastmod;
    }
    return $entries;
};

try {
    register_post_type('aiseo_route_fixture', array(
        'label' => 'Route fixture books', 'public' => true,
        'has_archive' => $prefix . '-library', 'rewrite' => array('slug' => $prefix . '-library'),
    ));
    $wp_rewrite->flush_rules(false);
    update_option('aiseo_sitemap_post_types', array('post', 'page', 'aiseo_route_fixture'));
    update_option('aiseo_migration_standby', '0');

    $gone = $add_post('Removed fixture', $prefix . '-gone');
    $temporary = $add_post('Temporary fixture', $prefix . '-temporary');
    $conditional = $add_post('Conditional fixture', $prefix . '-conditional');
    $regex = $add_post('Regex fixture', $prefix . '-regex');
    $editor = $add_post('Editor precedence fixture', $prefix . '-editor');
    $page = $add_post('Shadowed page fixture', $prefix . '-library', 'page');
    $destination = get_permalink($add_post('Destination fixture', $prefix . '-destination'));
    $gone_url = get_permalink($gone);
    $conditional_url = get_permalink($conditional);
    $regex_url = get_permalink($regex);
    $archive_url = get_post_type_archive_link('aiseo_route_fixture');
    $expect(in_array($gone_url, $read_cached_posts(), true), 'A published URL is cached before a Redirect Manager rule is added.');
    $expect(get_permalink($page) === $archive_url && !url_to_postid($archive_url), 'The registered CPT archive owns the colliding page address.');

    $gone_rule = $add_redirect($gone_url, '', '410');
    $add_redirect(get_permalink($temporary), $destination, '307');
    $source = wp_parse_url($conditional_url, PHP_URL_PATH) . '?campaign=fixture';
    $imported = $redirects->yoast_import_rule($source, $destination, 301, 'plain');
    $expect(!is_wp_error($imported), 'A Yoast URL with exact query matching imports through the existing rule translator.');
    $add_redirect(...$imported);
    $add_redirect('^' . preg_quote(AISEO_Redirects::normalize_path($regex_url), '~') . '$', $destination, '308', array('is_regex' => true));
    $add_redirect(get_permalink($editor), '', '410');
    update_post_meta($editor, '_aiseo_redirect_type', '302');
    update_post_meta($editor, '_aiseo_redirect_to', $destination);

    $published = $read_cached_posts();
    $expect(!in_array($gone_url, $published, true) && !in_array($regex_url, $published, true), 'Cached post XML omits Gone URLs and permanent regex routes after manager writes.');
    foreach (array(get_permalink($temporary), $conditional_url, get_permalink($editor)) as $kept) {
        $expect(in_array($kept, $published, true), 'XML keeps a URL whose own public request is either eligible or temporarily redirected.');
    }
    $redirects->prime_sitemap_redirects(array($conditional_url, $conditional_url . '?campaign=fixture'));
    $expect(!$redirects->permanent_sitemap_redirect($conditional_url) && $redirects->permanent_sitemap_redirect($conditional_url . '?campaign=fixture'),
        'A batched path lookup preserves exact imported query conditions.');
    $expect(!in_array($archive_url, $locations($map->generate_sitemap('page')), true)
        && $map->post_type_archive_sitemap_url(get_post_type_object('aiseo_route_fixture'), true) === $archive_url,
        'A CPT archive remains eligible while the shadowed page record is omitted.');

    $retired = $add_post('Retired book fixture', $prefix . '-retired', 'aiseo_route_fixture');
    $add_redirect(get_permalink($retired), '', '410');
    $child_url = home_url('/aiseo_route_fixture-sitemap.xml');
    $expect(!isset($read_index()[$child_url]) && !$locations($map->generate_sitemap('aiseo_route_fixture')),
        'The index omits a small post type when every candidate is permanently redirected.');

    $filter_calls = 0;
    $add_virtual = static function ($urls, $type) use ($destination, &$filter_calls) {
        ++$filter_calls;
        if ($type === 'aiseo_route_fixture') {
            $urls[] = $destination;
        }
        return $urls;
    };
    add_filter('aiseo_sitemap_post_type_urls', $add_virtual, 10, 2);
    try {
        $expect(isset($read_index()[$child_url]) && $filter_calls === 0
            && $locations($map->generate_sitemap('aiseo_route_fixture')) === array($destination),
            'The index preserves a child link for an integration that can supply virtual URLs.');
    } finally {
        remove_filter('aiseo_sitemap_post_type_urls', $add_virtual, 10);
    }

    $survivor = $add_post('Eligible book fixture', $prefix . '-survivor', 'aiseo_route_fixture');
    $wpdb->update($wpdb->posts, array('post_modified' => '2024-01-01 00:00:00', 'post_modified_gmt' => '2024-01-01 00:00:00'), array('ID' => $survivor));
    clean_post_cache($survivor);
    $expect(($read_index()[$child_url] ?? '') === get_post_modified_time('c', true, $survivor)
        && $locations($map->generate_sitemap('aiseo_route_fixture')) === array(get_permalink($survivor)),
        'An older eligible post keeps its child link and supplies the index last-modified date.');

    $html = (new AISEO_Html_Sitemap())->shortcode(array('post_types' => 'post,page,aiseo_route_fixture'));
    $expect(strpos($html, esc_url($gone_url)) === false && strpos($html, esc_url($regex_url)) === false
        && strpos($html, esc_url($conditional_url)) !== false && strpos($html, 'Shadowed page fixture') === false,
        'HTML follows the same permanent route rules and owner checks.');

    $term = wp_insert_term('Redirect term fixture', 'category', array('slug' => $prefix . '-term'));
    $expect(!is_wp_error($term), 'Create a published taxonomy fixture.');
    $term_ids[] = $term['term_id'];
    wp_set_post_terms($temporary, array($term['term_id']), 'category');
    $term = get_term($term['term_id'], 'category');
    $term_url = get_term_link($term);
    $author = get_current_user_id();
    $author_url = get_author_posts_url($author);
    $expect($map->term_entry($term, false) && $map->author_entry($author, true), 'Taxonomy and author archives are initially eligible.');
    $add_redirect($term_url, $destination, '301');
    $add_redirect($author_url, $destination, '308');
    $add_redirect($archive_url, $destination, '301');
    $expect(!$map->term_entry($term, true) && !$map->term_entry($term, false)
        && !$map->author_entry($author, true) && !$map->author_entry($author, false)
        && $map->post_type_archive_sitemap_url(get_post_type_object('aiseo_route_fixture'), true) === '',
        'Both sitemaps omit a taxonomy, author or CPT archive that permanently redirects.');

    $queries = 0;
    $count = static function ($sql) use (&$queries, $wpdb) {
        if (strpos($sql, "FROM {$wpdb->prefix}aiseo_redirects") !== false && strpos($sql, 'source_url =') !== false) {
            ++$queries;
        }
        return $sql;
    };
    $reader = new AISEO_Redirects();
    add_filter('query', $count);
    try {
        $reader->prime_sitemap_redirects(array($gone_url, get_permalink($temporary), $conditional_url, $regex_url, $term_url, $author_url));
        foreach (array($gone_url, get_permalink($temporary), $conditional_url, $regex_url, $term_url, $author_url) as $url) {
            $reader->permanent_sitemap_redirect($url);
        }
    } finally {
        remove_filter('query', $count);
    }
    $expect($queries === 1, 'The batch covers matched rules and misses without a per-URL SQL lookup.');

    $expect($redirects->delete_redirect($gone_rule) && in_array($gone_url, $read_cached_posts(), true),
        'Deleting a manager rule restores its public URL to the previously cached sitemap.');
    $expect((int) $wpdb->get_var($wpdb->prepare("SELECT MAX(hits) FROM {$wpdb->prefix}aiseo_redirects WHERE id IN (%d, %d)", $redirect_ids[1], $redirect_ids[2])) === 0,
        'Sitemap eligibility inspection leaves redirect hit counters untouched.');
} finally {
    foreach ($post_ids as $id) {
        wp_delete_post($id, true);
    }
    foreach ($term_ids as $id) {
        wp_delete_term($id, 'category');
    }
    foreach ($redirects->get_redirects(array('search' => $prefix, 'limit' => 100))['redirects'] as $rule) {
        $redirect_ids[] = (int) $rule['id'];
    }
    foreach (array_unique($redirect_ids) as $id) {
        $redirects->delete_redirect($id);
    }
    unregister_post_type('aiseo_route_fixture');
    foreach ($options as $name => $value) {
        if ($value === null) {
            delete_option($name);
        } else {
            update_option($name, $value);
        }
    }
    $map->clear_cache();
}

WP_CLI::success($checks . ' managed redirect sitemap checks passed.');

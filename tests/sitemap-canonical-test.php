<?php
/** Run via wp eval-file on a disposable WordPress installation. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$assert = static function ($passed, $label) use (&$checks) {
    if (!$passed) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
$sitemap = new AISEO_Sitemap();
$seed = strtolower(wp_generate_password(8, false));
$type = 'aiseo-map-' . $seed;
$posts = array();
$terms = array();
$author = 0;
$taxonomy_settings = get_option(AISEO_Taxonomy_SEO::OPTION_KEY, null);
register_post_type($type, array('public' => true));
register_taxonomy_for_object_type('category', $type);
register_taxonomy_for_object_type('post_tag', $type);
$enabled = static function () use ($type) {
    return array('post', $type);
};
$with_archives = static function () {
    return array('noindex_author_archives' => false, 'noindex_tags' => false);
};
$create = static function ($title, $args = array()) use (&$posts, $seed, $assert, $type) {
    $id = wp_insert_post(array_merge(array(
        'post_type' => $type,
        'post_status' => 'publish',
        'post_title' => $seed . ' ' . $title,
    ), $args), true);
    $assert(is_int($id) && $id > 0, 'Create ' . $title);
    $posts[] = $id;
    return $id;
};
$capture = static function ($method, $args = array()) use ($sitemap, $assert) {
    $renderer = new ReflectionMethod($sitemap, $method);
    $renderer->setAccessible(true);
    ob_start();
    $renderer->invokeArgs($sitemap, $args);
    $text = ob_get_clean();
    $xml = simplexml_load_string($text, 'SimpleXMLElement', LIBXML_NONET);
    $assert($xml instanceof SimpleXMLElement, 'Valid XML from ' . $method);
    return $xml;
};
$locations = static function ($xml) {
    return array_map('strval', $xml->xpath('/*/*/*[local-name()="loc"]'));
};

try {
    add_filter('pre_option_aiseo_sitemap_post_types', $enabled);
    add_filter('pre_option_' . AISEO_Robots::OPTION_KEY, $with_archives);
    add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
    $attachment = '<img src="' . home_url('/' . $seed . '-duplicate.jpg') . '" alt="Duplicate image">';
    $target = $create('Primary');
    $target_url = get_permalink($target);
    $hidden = $create('Noindex target', array('meta_input' => array('_aiseo_noindex' => '1')));
    $excluded = $create('Excluded target', array('meta_input' => array('_aiseo_exclude_sitemap' => '1')));
    $private = $create('Private target', array('post_status' => 'private'));
    $missing = home_url('/' . $seed . '-missing/');
    $duplicates = array();
    foreach (array($target_url, get_permalink($hidden), get_permalink($excluded), get_permalink($private), $missing, 'https://example.invalid/' . $seed) as $index => $canonical) {
        $duplicates[] = $create('Duplicate ' . $index, array(
            'post_content' => $attachment . "\nhttps://youtu.be/LlCbHrWj_hA",
            'post_excerpt' => 'Duplicate source excerpt',
            'meta_input' => array('_aiseo_canonical_url' => $canonical, '_aiseo_schema_type' => 'newsarticle'),
        ));
    }
    $legacy = $create('Legacy canonical', array('meta_input' => array('_aiseo_canonical' => $target_url)));
    $self = $create('Explicit self');
    $self_url = get_permalink($self);
    update_post_meta($self, '_aiseo_canonical', $target_url);
    update_post_meta($self, '_aiseo_canonical_url', $self_url);
    $self_legacy = $create('Legacy self');
    update_post_meta($self_legacy, '_aiseo_canonical', get_permalink($self_legacy));
    $query_variant = $create('Different query');
    update_post_meta($query_variant, '_aiseo_canonical_url', add_query_arg('variant', 'alternate', get_permalink($query_variant)));
    $media = $create('Owned media', array(
        'post_content' => '<img src="' . home_url('/' . $seed . '-own.jpg') . '" alt="Own image">' . "\nhttps://youtu.be/dQw4w9WgXcQ",
        'post_excerpt' => 'Media source excerpt',
        'meta_input' => array('_aiseo_schema_type' => 'newsarticle'),
    ));

    $xml = simplexml_load_string($sitemap->generate_sitemap($type), 'SimpleXMLElement', LIBXML_NONET);
    $expected = array($target_url, $self_url, get_permalink($self_legacy), get_permalink($media));
    $assert(count($locations($xml)) === count($expected) && !array_diff($expected, $locations($xml)), 'Post map includes only the four owners, once each');
    $assert(strpos($xml->asXML(), $seed . '-duplicate.jpg') === false && strpos($xml->asXML(), $seed . '-own.jpg') !== false, 'Inline sitemap images belong to the listed page');
    $assert(AISEO_Meta::local_canonical_url($legacy) === $target_url, 'The legacy canonical still serves other discovery surfaces');
    foreach (array('image', 'video', 'news') as $kind) {
        $media_xml = $capture('output_' . $kind . '_sitemap');
        $assert(in_array(get_permalink($media), $locations($media_xml), true), 'Eligible content appears in the ' . $kind . ' map');
        $assert(!array_intersect(array($target_url, get_permalink($hidden), get_permalink($excluded), get_permalink($private), $missing), $locations($media_xml)), 'Duplicate content supplies no entry to the ' . $kind . ' map');
    }

    $timezone = static function () { return 'Asia/Kolkata'; };
    add_filter('pre_option_timezone_string', $timezone);
    try {
        // Historical local timestamps can differ from the current WordPress site timezone.
        $historical = clone get_post($target);
        $historical->post_modified = '2025-07-10 08:30:00';
        $historical->post_modified_gmt = '2025-07-10 12:30:00';
        $entry = new ReflectionMethod($sitemap, 'generate_url_entry');
        if (PHP_VERSION_ID < 80100) {
            $entry->setAccessible(true);
        }
        $xml = simplexml_load_string($entry->invoke($sitemap, $historical, $target_url));
        $assert((string) $xml->lastmod === '2025-07-10T12:30:00+00:00', 'Use the recorded UTC timestamp after a change of site timezone');
        $historical->post_modified_gmt = '0000-00-00 00:00:00';
        $xml = simplexml_load_string($entry->invoke($sitemap, $historical, $target_url));
        $assert(!isset($xml->lastmod), 'Omit an unknown UTC timestamp from the XML entry');
    } finally {
        remove_filter('pre_option_timezone_string', $timezone);
    }

    $term_meta = new AISEO_Taxonomy_SEO();
    foreach (array('Canonical term', 'Duplicate term') as $label) {
        $term = wp_insert_term($seed . ' ' . $label, 'post_tag');
        $assert(is_array($term), 'Create ' . $label);
        $terms[] = $term['term_id'];
    }
    wp_set_object_terms($target, $terms, 'post_tag');
    $primary_term_url = get_term_link($terms[0], 'post_tag');
    $term_meta->update_term_meta($terms[0], 'post_tag', array('canonical' => $primary_term_url));
    $term_meta->update_term_meta($terms[1], 'post_tag', array('canonical' => $primary_term_url));
    $term_xml = $capture('output_taxonomy_sitemap', array('post_tag', 1));
    $assert(count(array_keys($locations($term_xml), $primary_term_url, true)) === 1, 'Only the owning archive supplies a term row');
    $term_meta->update_term_meta($terms[1], 'post_tag', array('canonical' => ''));
    $term_xml = $capture('output_taxonomy_sitemap', array('post_tag', 1));
    $assert(in_array(get_term_link($terms[1], 'post_tag'), $locations($term_xml), true), 'Changing a term canonical refreshes cached XML');
    $term_meta->update_term_meta($terms[1], 'post_tag', array('canonical' => $primary_term_url));
    $html_term = $sitemap->term_entry(get_term($terms[1], 'post_tag'));
    $assert($html_term && $html_term['url'] === $primary_term_url, 'HTML term links still follow the configured canonical');

    $author = wp_insert_user(array('user_login' => 'map-' . $seed, 'user_pass' => wp_generate_password(), 'role' => 'author'));
    $assert(is_int($author) && $author > 0, 'Create an author for the author map');
    $create('Author content', array('post_type' => 'post', 'post_author' => $author));
    $author_url = get_author_posts_url($author);
    update_user_meta($author, 'aiseo_author_canonical', $author_url);
    $users_xml = $capture('output_users_sitemap', array(1));
    $assert(in_array($author_url, $locations($users_xml), true), 'Self-canonical author appears in XML');
    update_user_meta($author, 'aiseo_author_canonical', $missing);
    $users_xml = $capture('output_users_sitemap', array(1));
    $assert(!array_intersect(array($author_url, $missing), $locations($users_xml)), 'Changing an author canonical refreshes cached XML and removes that archive');
    $html_author = $sitemap->author_entry($author);
    $assert($html_author && $html_author['url'] === $missing, 'HTML author links still follow the configured canonical');

    // Warm the ordinary XML cache, then change a callback without writing to WordPress data.
    $term_meta->update_term_meta($terms[1], 'post_tag', array('canonical' => ''));
    update_user_meta($author, 'aiseo_author_canonical', $author_url);
    $post_map_path = home_url('/' . $type . '-sitemap.xml');
    $secondary_term_url = get_term_link($terms[1], 'post_tag');
    $assert(in_array($post_map_path, $locations($capture('output_sitemap_index')), true), 'Warm the sitemap index with the post type');
    $assert(in_array($target_url, $locations($capture('output_sitemap', array($type))), true), 'Warm the post map with its owning post');
    $assert(in_array($secondary_term_url, $locations($capture('output_taxonomy_sitemap', array('post_tag'))), true), 'Warm the term map with both terms');
    $assert(in_array($author_url, $locations($capture('output_users_sitemap')), true), 'Warm the author map with the author');

    $suppress_type = false;
    $author_canonical = $missing;
    $received_legacy = '';
    $filter_canonical = static function ($url, $context) use (
        $type, $target, $media, $self, $self_legacy, $legacy, $author, $terms, $primary_term_url, $missing,
        &$suppress_type, &$author_canonical, &$received_legacy
    ) {
        if ($context instanceof WP_Post && $context->post_type === $type) {
            if ($suppress_type) {
                return $missing;
            }
            if ($context->ID === $legacy) {
                $received_legacy = $url;
                return get_permalink($context);
            }
            if (in_array($context->ID, array($target, $media), true)) {
                return 'https://example.invalid/alternate/';
            }
            if ($context->ID === $self) {
                return '';
            }
            if ($context->ID === $self_legacy) {
                return false;
            }
        } elseif ($context instanceof WP_Term && $context->term_id === $terms[1]) {
            return $primary_term_url;
        } elseif ($context instanceof WP_User && $context->ID === $author) {
            return $author_canonical;
        }
        return $url;
    };
    add_filter('aiseo_canonical', $filter_canonical, 10, 2);
    try {
        $post_locations = $locations($capture('output_sitemap', array($type)));
        $assert(!array_intersect(array($target_url, get_permalink($media)), $post_locations), 'A filtered external canonical removes its source from a warm post map');
        $assert(in_array(get_permalink($legacy), $post_locations, true) && $received_legacy === $target_url, 'The hook receives the legacy canonical and may restore the owning URL');
        $assert(!array_diff(array($self_url, get_permalink($self_legacy)), $post_locations), 'Blank and non-string results preserve an otherwise self-owned entry');
        $assert(!in_array($secondary_term_url, $locations($capture('output_taxonomy_sitemap', array('post_tag'))), true), 'A filtered canonical removes the duplicate term from a warm map');
        $assert(!in_array($author_url, $locations($capture('output_users_sitemap')), true), 'A filtered canonical removes the author from a warm map');
        $author_canonical = $author_url;
        $assert(in_array($author_url, $locations($capture('output_users_sitemap')), true), 'An author can qualify again after changing only the filter result');
        foreach (array('image', 'video', 'news') as $kind) {
            $assert(!in_array(get_permalink($media), $locations($capture('output_' . $kind . '_sitemap')), true), 'Filtered canonical eligibility also applies to ' . $kind . ' entries');
        }
        $suppress_type = true;
        $assert(!in_array($post_map_path, $locations($capture('output_sitemap_index')), true), 'Skip the fully excluded small post type in a warm index');
        $suppress_type = false;
        $assert(in_array($post_map_path, $locations($capture('output_sitemap_index')), true), 'The index reflects a change in the callback result');
        $suppress_type = true;
        $assert(!in_array($post_map_path, $locations($capture('output_sitemap_index')), true), 'End with an index that must not overwrite the ordinary cache');
    } finally {
        remove_filter('aiseo_canonical', $filter_canonical);
    }
    $assert(in_array($target_url, $locations($capture('output_sitemap', array($type))), true), 'Filtered XML never replaces the unfiltered post cache');
    $assert(in_array($secondary_term_url, $locations($capture('output_taxonomy_sitemap', array('post_tag'))), true), 'Filtered XML never replaces the unfiltered term cache');
    $assert(in_array($post_map_path, $locations($capture('output_sitemap_index')), true), 'Removing the hook restores the ordinary index cache');

    // Exercise adjacent candidate windows without making the default suite insert thousands of posts.
    $slice = static function ($query) use ($type, $target, $duplicates) {
        if ($query->get('aiseo_xml_sitemap') && $query->get('post_type') === $type) {
            $query->set('posts_per_page', 1);
            $query->set('post__in', array($duplicates[0], $target));
            $query->set('orderby', 'ID');
            $query->set('order', 'DESC');
        }
    };
    add_action('pre_get_posts', $slice);
    try {
        $first = simplexml_load_string($sitemap->generate_sitemap($type, 1));
        $second = simplexml_load_string($sitemap->generate_sitemap($type, 2));
        $assert($locations($first) === array() && $locations($second) === array($target_url), 'Filtering an entry does not lose or repeat the next candidate page');
    } finally {
        remove_action('pre_get_posts', $slice);
    }
} finally {
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    foreach ($terms as $id) {
        wp_delete_term($id, 'post_tag');
    }
    if ($taxonomy_settings === null) {
        delete_option(AISEO_Taxonomy_SEO::OPTION_KEY);
    } else {
        update_option(AISEO_Taxonomy_SEO::OPTION_KEY, $taxonomy_settings);
    }
    if (is_int($author) && $author > 0) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($author);
    }
    unregister_post_type($type);
    remove_filter('pre_option_aiseo_sitemap_post_types', $enabled);
    remove_filter('pre_option_' . AISEO_Robots::OPTION_KEY, $with_archives);
    remove_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
}

WP_CLI::success($checks . ' canonical sitemap checks passed.');

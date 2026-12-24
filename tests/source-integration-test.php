<?php
/**
 * Run with wp eval-file on a disposable WordPress installation with this plugin active.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

$passed = 0;
$check = static function ($condition, $label) use (&$passed) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    $passed++;
    WP_CLI::log('PASS ' . $label);
};

$type = 'aiseo-qa-' . strtolower(wp_generate_password(5, false));
register_post_type($type, array('public' => true));
$ids = array();
$users = array();
$previous_user = get_current_user_id();
$fixture_permalink = null;
$key = '_aiseo_meta_description';
$create = static function ($title, $extra = array()) use ($type, &$ids) {
    $id = wp_insert_post(array_merge(array('post_type' => $type, 'post_status' => 'publish', 'post_title' => $title), $extra), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $ids[] = $id;
    return $id;
};
$enabled_types = static function () use ($type) { return array($type); };
add_filter('pre_option_aiseo_sitemap_post_types', $enabled_types);
add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
try {
    $map = new AISEO_Sitemap();
    $first = $create('A', array('post_content' => 'Source text'));
    $second = $create('B');
    $secret = $create('Protected', array('post_password' => 'private', 'post_content' => 'hidden source text'));
    $hidden = $create('Legacy noindex');
    update_post_meta($hidden, '_aiseo_robots_index', 'noindex');
    $outside = $create('Offsite');
    update_post_meta($outside, '_aiseo_canonical_url', 'https://example.invalid/external');
    $canonical = home_url('/qa-canonical/?x=1&y=2');
    $fixture_permalink = static function ($url, $post) use ($first, $canonical) {
        return $post->ID === $first ? $canonical : $url;
    };
    add_filter('post_type_link', $fixture_permalink, 10, 2);
    update_post_meta($first, '_aiseo_canonical_url', $canonical);

    $excluded = $create('Excluded');
    add_post_meta($excluded, '_aiseo_exclude_sitemap', '0');
    add_post_meta($excluded, '_aiseo_exclude_sitemap', '1');
    $noindex = $create('Noindex');
    update_post_meta($noindex, '_aiseo_noindex', 'true');
    $query = $map->query_posts_for_map(array_merge($map->post_args($type), array(
        'fields' => 'ids', 'posts_per_page' => 1, 'no_found_rows' => false,
    )));
    $check((int) $query->found_posts === 3 && count($query->posts) === 1, 'Visibility exclusions apply before pagination, even with conflicting duplicate meta');
    $check(strpos($query->request, 'NOT EXISTS') !== false && stripos($query->request, 'LEFT JOIN') === false, 'Sitemap queries avoid multiplying rows with metadata joins');
    $ordinary = new WP_Query(array('post_type' => $type, 'fields' => 'ids', 'posts_per_page' => -1));
    $check(in_array($excluded, $ordinary->posts, true) && strpos($ordinary->request, '_aiseo_exclude_sitemap') === false, 'Sitemap visibility filters never leak to ordinary queries');
    // Reproduce category filters that target every home/archive list, including secondary queries.
    register_taxonomy_for_object_type('category', $type);
    $category = (int) get_option('default_category');
    wp_set_object_terms($first, array($category), 'category');
    $front_filter = static function ($current) use ($type, $category) {
        if ($current->get('post_type') === $type && ($current->is_home || $current->is_archive)) {
            $current->set('category__not_in', array($category));
        }
    };
    $nested = null;
    $access_filter = static function ($current) use ($type, $second, &$nested) {
        if ($current->get('post_type') === $type && $current->get('aiseo_xml_sitemap')) {
            $current->set('post__not_in', array($second));
            $nested = new WP_Query(array('post_type' => $type, 'fields' => 'ids', 'posts_per_page' => -1));
        }
    };
    add_action('pre_get_posts', $front_filter);
    add_action('pre_get_posts', $access_filter, 20);
    $object = get_post_type_object($type);
    $has_archive = $object->has_archive;
    try {
        foreach (array(false, true) as $archive) {
            $object->has_archive = $archive;
            $label = $archive ? 'archive' : 'blog';
            $nested = null;
            $filtered = simplexml_load_string($map->generate_sitemap($type));
            $locations = array_map('strval', $filtered->xpath('//*[local-name()="loc"]'));
            $check($locations === array($canonical), 'XML ignores the ' . $label . ' category filter while keeping independent access and visibility restrictions');
            $check($nested && !in_array($first, $nested->posts, true) && in_array($second, $nested->posts, true), 'Nested ' . $label . ' requests retain their original category filter');
            $stats = $map->get_sitemap_stats();
            $check($stats['post_types'][$type] === 2, 'XML page counts honor the same access filter as entries for ' . $label . ' queries');
        }
        $explicit = $map->query_posts_for_map(array_merge($map->post_args($type), array(
            'fields' => 'ids', 'aiseo_xml_sitemap' => true, 'category__not_in' => array($category),
        )));
        $check(!in_array($first, $explicit->posts, true), 'Explicit category exclusions still apply to XML queries');
    } finally {
        $object->has_archive = $has_archive;
        remove_action('pre_get_posts', $front_filter);
        remove_action('pre_get_posts', $access_filter, 20);
        wp_set_object_terms($first, array(), 'category');
        unregister_taxonomy_for_object_type('category', $type);
    }
    $path = new ReflectionMethod($map, 'first_map_path');
    $path->setAccessible(true);
    $parse = new ReflectionMethod($map, 'sitemap_var_from_request');
    $parse->setAccessible(true);
    $old_uri = $_SERVER['REQUEST_URI'] ?? null;
    try {
        foreach (array('image', 'news', 'video', 'author', 'wp', 'google-news') as $reserved) {
            $_SERVER['REQUEST_URI'] = wp_parse_url(home_url('/' . $path->invoke($map, 'posts', $reserved)), PHP_URL_PATH);
            $check($parse->invoke($map) === 'posts-' . $reserved . '-1', 'Reserved post type uses the correct typed sitemap for ' . $reserved);
        }
        $_SERVER['REQUEST_URI'] = wp_parse_url(home_url('/' . $path->invoke($map, 'taxonomies', $type)), PHP_URL_PATH);
        $check($parse->invoke($map) === 'taxonomies-' . $type . '-1', 'Taxonomies sharing a post type name keep a separate sitemap');
    } finally {
        if ($old_uri === null) {
            unset($_SERVER['REQUEST_URI']);
        } else {
            $_SERVER['REQUEST_URI'] = $old_uri;
        }
    }
    $escape = new ReflectionMethod($map, 'xml_text');
    $escape->setAccessible(true);
    $parsed = simplexml_load_string('<title>' . esc_html($escape->invoke($map, "A &amp; B &copy; &nbsp; <C>\x01")) . '</title>');
    $check($parsed && strpos((string) $parsed, 'A & B ©') === 0 && strpos((string) $parsed, '<C>') !== false, 'News captions and titles round-trip as valid XML');

    $xml = simplexml_load_string($map->generate_sitemap($type));
    $urls = array_map('strval', $xml->xpath('//*[local-name()="loc"]'));
    $check(count($urls) === 2 && in_array($canonical, $urls, true), 'XML contains the query-based self-canonical and only public indexable entries');
    $check(strpos($map->generate_sitemap($type, 2), '<url>') === false, 'An out-of-range sitemap page never repeats the first page');
    $check(strpos($map->generate_sitemap('any'), '<url>') === false, 'Unconfigured sitemap types cannot enumerate content');
    $shortcode = '[aiseo_html_sitemap limit="1" post_types="' . $type . '"]';
    $html = do_shortcode($shortcode);
    $check(strpos($html, 'qa-canonical/') !== false && strpos($html, 'rel="next"') !== false, 'HTML shortcode links to the canonical and the next page');
    $_GET['aiseo_map_page'] = '2';
    $next = do_shortcode($shortcode);
    unset($_GET['aiseo_map_page']);
    $check(strpos($next, esc_url(get_permalink($second))) !== false && strpos($next, 'rel="prev"') !== false, 'HTML shortcode can reach the second page');
    $check((new AISEO_Meta())->get_meta_description(get_post($secret)) === '', 'Protected text stays out of meta descriptions');
    update_post_meta($first, '_aiseo_meta_title', '0');
    $check((new AISEO_Meta())->get_meta_title(get_post($first)) === '0', 'A saved title of zero is preserved');
    $trimmed = AISEO_Helpers::truncate_text(str_repeat('雪', 200), 160);
    $check(mb_strlen($trimmed, 'UTF-8') === 160 && preg_match('//u', $trimmed), 'Description length includes the suffix and preserves multibyte characters');
    $check(!AISEO_Meta::is_site_url('https://example.invalid/') && !AISEO_Meta::is_site_url('//example.invalid/') && AISEO_Meta::is_site_url($canonical), 'URL validation handles local, foreign and scheme-relative addresses');

    $robots = new AISEO_Robots();
    $settings = static function () { return array('nofollow_external_links' => true, 'external_links_new_tab' => true, 'external_link_exceptions' => 'allowed.test'); };
    add_filter('pre_option_aiseo_robots_settings', $settings);
    $input = '<a href="https://allowed.test/a">allowed</a> <a data-href="test" href=https://other.test rel="UGC">outside</a>';
    $output = $robots->filter_external_links($input);
    $check(substr_count($output, 'nofollow') === 1 && strpos($output, 'noopener') !== false && strpos($output, 'UGC') !== false, 'External link settings preserve existing relations and domain exceptions');
    $check($output === $robots->filter_external_links($output), 'Filtering the same markup twice is idempotent');
    remove_filter('pre_option_aiseo_robots_settings', $settings);

    $parser = new ReflectionMethod('AISEO_Outline', 'parse_outline_response');
    if (PHP_VERSION_ID < 80100) {
        $parser->setAccessible(true);
    }
    $outline = new AISEO_Outline();
    $check(is_wp_error($parser->invoke($outline, '{"unrecognized":1}')), 'An unusable AI response produces an outline error');
    $data = $parser->invoke($outline, "## One\n- first\n## Two\n- second");
    $check(array_column($data['sections'], 'heading') === array('One', 'Two') && $data['sections'][0]['points'] === array('first'), 'Markdown outline sections retain separate headings and points');

    $name = 'aiseo-qa-' . wp_generate_password(9, false);
    $author = wp_insert_user(array('user_login' => $name, 'user_pass' => wp_generate_password(), 'role' => 'author'));
    if (is_wp_error($author)) {
        throw new RuntimeException($author->get_error_message());
    }
    $users[] = $author;
    $own = $create('Author fixture', array('post_author' => $author, 'post_content' => 'Fill from this text.'));
    wp_set_current_user($author);
    $_REQUEST['_wpnonce'] = wp_create_nonce('bulk-posts');
    (new AISEO_Admin_Columns())->handle_bulk_actions(admin_url('edit.php'), 'aiseo_fill_descriptions', array($own, $first));
    $check(get_post_meta($own, $key, true) === 'Fill from this text.' && get_post_meta($first, $key, true) === '', 'Bulk descriptions respect per-post edit permissions');
    update_post_meta($own, $key, '0');
    (new AISEO_Admin_Columns())->handle_bulk_actions(admin_url('edit.php'), 'aiseo_fill_descriptions', array($own));
    $check(get_post_meta($own, $key, true) === '0', 'Bulk fill preserves a manually saved description');
    $check(rest_do_request(new WP_REST_Request('GET', '/wp/v2/types'))->get_status() === 200, 'REST routes still initialize with the integrated components');

    $bulk = new AISEO_Bulk_Edit();
    $check(is_wp_error($bulk->bulk_generate(array($own), array('meta_types' => array('unknown')))), 'Invalid generation fields produce a recoverable error');
    $check($bulk->bulk_generate(array($own), array('meta_types' => 'description'))['skipped'] === 1, 'A single requested field preserves existing metadata');

    wp_set_current_user($previous_user);
    global $wpdb;
    $redirects = new AISEO_Redirects();
    $redirects->ensure_tables();
    $rule = static function ($url) use ($wpdb) {
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s", AISEO_Redirects::normalize_path($url)));
    };
    $prefix = 'qa-' . strtolower(wp_generate_password(7, false));
    $parent = $create('Parent', array('post_type' => 'page', 'post_name' => $prefix));
    $child = $create('Child', array('post_type' => 'page', 'post_parent' => $parent, 'post_name' => 'child'));
    $original = get_permalink($parent);
    $old_child = get_permalink($child);
    wp_update_post(array('ID' => $parent, 'post_name' => $prefix . '-moved'));
    $middle = get_permalink($parent);
    wp_update_post(array('ID' => $parent, 'post_name' => $prefix . '-final'));
    $check($rule($original)->target_url === get_permalink($parent) && $rule($middle)->target_url === get_permalink($parent), 'Repeated slug changes collapse historical addresses to the current page');
    $check($rule($old_child)->target_url === get_permalink($child), 'Renaming a parent preserves its child address');
    $current_url = get_permalink($parent);
    foreach (array('draft', 'pending', 'private', 'trash') as $temporary_status) {
        wp_update_post(array('ID' => $parent, 'post_status' => $temporary_status));
        $check(!$rule($current_url) && $rule($original)->redirect_type === '301', "Changing to {$temporary_status} preserves historical rules and creates no Gone rule");
        $check($redirects->process_redirect(AISEO_Redirects::normalize_path($original)) === false, "Managed history is inactive while the owner is {$temporary_status}");
        wp_update_post(array('ID' => $parent, 'post_status' => 'publish'));
        $check(!$rule($current_url) && $rule($original)->target_url === $current_url, "Republishing from {$temporary_status} restores the historical destination");
    }
    wp_update_post(array('ID' => $parent, 'post_password' => 'fixture-password'));
    $check(!$rule($current_url) && $redirects->process_redirect(AISEO_Redirects::normalize_path($original)) === false, 'Password protection leaves the permalink and its form to WordPress');
    $wpdb->update($wpdb->prefix . 'aiseo_redirects', array('redirect_type' => '410', 'target_url' => ''), array('id' => $rule($original)->id));
    $check($redirects->process_redirect(AISEO_Redirects::normalize_path($original)) === false, 'A stale automatic Gone rule is ignored for existing content after upgrade');
    wp_update_post(array('ID' => $parent, 'post_password' => ''));
    $check($rule($original)->redirect_type === '301' && $rule($original)->target_url === $current_url, 'Removing the password restores historical redirects');
    $manual_id = $redirects->create_redirect($current_url, home_url('/chosen-by-editor/'));
    wp_update_post(array('ID' => $parent, 'post_name' => $prefix . '-again'));
    $check(!is_wp_error($manual_id) && $rule($current_url)->target_url === home_url('/chosen-by-editor/'), 'A manually configured redirect survives the automated lifecycle');
    $redirects->delete_redirect($manual_id);
    $child_url = get_permalink($child);
    wp_delete_post($child, true);
    $check($rule($child_url)->redirect_type === '410', 'Deleting a public child returns Gone for its former URL');
    wp_update_post(array('ID' => $parent, 'post_status' => 'draft'));
    wp_delete_post($parent, true);
    $check($rule($original)->redirect_type === '410', 'Permanently deleting a draft retires established paths from earlier slug changes');

    $term = wp_insert_term($prefix, 'post_tag');
    $term_url = get_term_link($term['term_id'], 'post_tag');
    wp_update_term($term['term_id'], 'post_tag', array('slug' => $prefix . '-tag'));
    $check($rule($term_url)->target_url === get_term_link($term['term_id'], 'post_tag'), 'A renamed public term keeps its original address');
    wp_delete_term($term['term_id'], 'post_tag');
    $check($rule($term_url)->redirect_type === '410', 'Deleting a public term updates its previous redirects');

    update_post_meta($second, '_bricks_page_content_2', array(array('name' => 'text', 'settings' => array('text' => '<p>Saved builder text.</p>'))));
    $check((new AISEO_Meta())->get_meta_description(get_post($second)) === 'Saved builder text.', 'An otherwise empty builder page uses its saved text for the description');
    $user_canonical = home_url('/qa-author-canonical/');
    update_user_meta($author, 'aiseo_author_canonical', $user_canonical);
    $check(AISEO_Meta::author_url($author) === $user_canonical, 'Author archive metadata uses the saved canonical');
    $check(strpos((new AISEO_Meta())->get_meta_description(get_post($secret)), 'hidden') === false, 'A protected post cannot disclose its contents through templates');

    $enable = static function () { return '1'; };
    add_filter('pre_option_aiseo_enable_indexnow', $enable, 20);
    $indexnow = new AISEO_IndexNow();
    $submitted = array();
    $intercept = static function ($response, $args, $url) use (&$submitted) {
        if ($url === AISEO_IndexNow::ENDPOINT) {
            $submitted[] = json_decode($args['body'], true);
            return array('headers' => array(), 'response' => array('code' => 202, 'message' => 'Accepted'), 'body' => '');
        }
        return $response;
    };
    add_filter('pre_http_request', $intercept, 10, 3);
    try {
        $public_url = get_permalink($second);
        $indexnow->queue_submission('publish', 'publish', get_post($second));
        $indexnow->queue_submission('publish', 'publish', get_post($second));
        $event = wp_next_scheduled('aiseo_indexnow_submit', array($public_url));
        $check($event && wp_clear_scheduled_hook('aiseo_indexnow_submit', array($public_url)) === 1, 'Repeated IndexNow changes queue one event per public address');
        $delivery = $indexnow->submit_url($public_url);
        $check(wp_remote_retrieve_response_code($delivery) === 202 && $submitted[0]['urlList'] === array($public_url), 'IndexNow submits the intended URL to the stubbed transport');
        add_filter('pre_option_blog_public', '__return_zero');
        $check(is_wp_error($indexnow->submit_url($public_url)) && count($submitted) === 1, 'A private site blocks queued IndexNow submissions');
        remove_filter('pre_option_blog_public', '__return_zero');
        $check(is_wp_error($indexnow->submit_url('https://example.invalid/')) && count($submitted) === 1, 'A foreign URL never reaches the IndexNow transport');

        $taxonomy = 'aiseo_indexnow_qa';
        register_taxonomy($taxonomy, $type, array('public' => true));
        $term = wp_insert_term($prefix . '-notification', $taxonomy);
        $term_id = $term['term_id'];
        $term_url = get_term_link($term_id, $taxonomy);
        $args = array($term_url, 0, $term_id, $taxonomy);
        $robots_option = 'pre_option_' . AISEO_Robots::OPTION_KEY;
        $robots_settings = array('noindex_empty_taxonomies' => true, 'noindex_taxonomies' => array());
        $term_robots = static function () use (&$robots_settings) { return $robots_settings; };
        add_filter($robots_option, $term_robots);
        try {
            $indexnow->queue_term($term_id, 0, $taxonomy);
            $check(!wp_next_scheduled('aiseo_indexnow_submit', $args), 'An empty noindex archive does not queue an IndexNow message');
            wp_set_object_terms($second, array($term_id), $taxonomy);
            $robots_settings['noindex_taxonomies'] = array($taxonomy);
            $indexnow->queue_term($term_id, 0, $taxonomy);
            $check(!wp_next_scheduled('aiseo_indexnow_submit', $args), 'A globally noindexed custom taxonomy does not queue an IndexNow message');
            $robots_settings['noindex_taxonomies'] = array();
            $indexnow->queue_term($term_id, 0, $taxonomy);
            $check(wp_next_scheduled('aiseo_indexnow_submit', $args), 'Indexable taxonomy changes queue with their term identity');
            $robots_settings['noindex_taxonomies'] = array($taxonomy);
            $check(is_wp_error($indexnow->submit_url(...$args)) && count($submitted) === 1, 'A queued taxonomy notification rechecks visibility before delivery');
        } finally {
            remove_filter($robots_option, $term_robots);
            wp_delete_term($term_id, $taxonomy);
            wp_clear_scheduled_hook('aiseo_indexnow_submit', $args);
        }
    } finally {
        remove_filter('pre_option_blog_public', '__return_zero');
        remove_filter('pre_http_request', $intercept, 10);
        remove_filter('pre_option_aiseo_enable_indexnow', $enable, 20);
    }

    $images = '';
    for ($i = 0; $i < 105; $i++) {
        $images .= '<img src="' . esc_url(home_url('/qa-image-' . $i . '.jpg')) . '" alt="QA">';
    }
    // The data-src attribute precedes an unquoted src in common lazy-loading plugins.
    $images = str_replace('<img src="', '<img data-src="/placeholder.jpg" src="', $images);
    $images .= '<img src = /relative-image.jpg alt="A &amp; B">';
    $gallery = $create('Image fixture', array('post_content' => $images));
    $xml = simplexml_load_string($map->generate_sitemap($type));
    $check(count($xml->xpath('//*[local-name()="image"]')) === 106, 'All 105 gallery images and the unquoted src survive sitemap generation');
    $check(strpos($xml->asXML(), 'placeholder.jpg') === false && strpos($xml->asXML(), 'relative-image.jpg') !== false,
        'Image sitemaps use the real image source when lazy-loading attributes are present');
    $schema_api = new AISEO_Schema();
    $video_post = clone get_post($second);
    $video_post->post_content = 'https://vimeo.com/12345';
    $check($schema_api->video_url_for_post($video_post) === 'https://player.vimeo.com/video/12345', 'Video sitemaps and schema use the same Vimeo player URL');
    $video_post->post_content = 'https://youtu.be/abcdefghijk';
    $check($schema_api->video_url_for_post($video_post) === 'https://www.youtube.com/embed/abcdefghijk', 'YouTube share links resolve to a player URL');
    update_post_meta($gallery, '_aiseo_noimageindex', '1');
    $check(strpos($map->generate_sitemap($type), 'qa-image-') === false, 'Image indexing controls remove gallery entries');

    $analysis = new AISEO_Analysis();
    $advice = $analysis->analyze_post($gallery, '', array('content' => 'The chairman opened the session.'));
    $metrics = $advice['analyses'];
    $check(!empty($metrics['inclusive_language']['issues']), 'The analysis reports optional wording suggestions');
    unset($metrics['inclusive_language']);
    $check($advice['overall_score'] === $analysis->generate_seo_score($metrics), 'Wording suggestions leave the SEO score unchanged');

    if (class_exists('WC_Product_Variable')) {
        $product = new WC_Product_Variable();
        $product->set_name($prefix . ' product');
        $product->set_status('publish');
        $product->set_global_unique_id('9780306406157');
        $ids[] = $product->save();
        foreach (array(0, 25) as $price) {
            $variant = new WC_Product_Variation();
            $variant->set_parent_id($product->get_id());
            $variant->set_regular_price((string) $price);
            $variant->set_status('publish');
            $ids[] = $variant->save();
        }
        WC_Product_Variable::sync($product->get_id());
        $shipping = static function () { return '0'; };
        add_filter('pre_option_aiseo_shipping_rate', $shipping);
        $schema = (new AISEO_Schema())->generate_schema($product->get_id(), 'product')['main'];
        remove_filter('pre_option_aiseo_shipping_rate', $shipping);
        $check($schema['@type'] === 'ProductGroup' && $schema['gtin13'] === '9780306406157' && !isset($schema['offers']), 'A variable product publishes a single group with its GTIN');
        $offers = array_column($schema['hasVariant'], 'offers');
        $amounts = array_map('floatval', array_column($offers, 'price'));
        sort($amounts);
        $check($amounts === array(0.0, 25.0), 'Individual variation offers include free and paid prices');
        $check((string) $offers[0]['shippingDetails']['shippingRate']['value'] === '0', 'Explicit free shipping is represented in the variation offer');
    }

    set_transient(AISEO_Llms::cache_key(false), 'stale');
    set_transient('aiseo_schema_aggregation_doc', array('@graph' => array()));
    update_post_meta($first, '_aiseo_noindex', '1');
    $check(get_transient(AISEO_Llms::cache_key(false)) === false && get_transient('aiseo_schema_aggregation_doc') === false, 'Direct visibility changes expire both discovery caches');
} finally {
    unset($_REQUEST['_wpnonce'], $_GET['aiseo_map_page']);
    wp_set_current_user($previous_user);
    foreach ($ids as $id) {
        wp_delete_post($id, true);
    }
    if (isset($wpdb)) {
        foreach ($ids as $id) {
            $wpdb->delete($wpdb->prefix . 'aiseo_redirects', array('managed_object' => 'post-' . $id));
        }
        if (isset($term['term_id'])) {
            wp_delete_term($term['term_id'], 'post_tag');
            $wpdb->delete($wpdb->prefix . 'aiseo_redirects', array('managed_object' => 'term-' . $term['term_id']));
        }
        if (isset($redirects)) {
            $redirects->sync_redirects_count();
        }
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    foreach ($users as $id) {
        wp_delete_user($id);
    }
    if ($fixture_permalink) {
        remove_filter('post_type_link', $fixture_permalink);
    }
    remove_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
    remove_filter('pre_option_aiseo_sitemap_post_types', $enabled_types);
    unregister_post_type($type);
}
WP_CLI::success($passed . ' integration checks passed.');

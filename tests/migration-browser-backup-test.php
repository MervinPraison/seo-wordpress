<?php
/**
 * Test the bounded browser backup and reused restore services on a disposable WordPress site.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('manage_options')) {
    WP_CLI::error('Run the browser backup test on a disposable site as administrator.');
}

$check = static function ($condition, $label) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    WP_CLI::log('PASS ' . $label);
};

$actor = get_current_user_id();
$original_query = $GLOBALS['wp_query'];
$created = array();
$exporter = new AISEO_Import_Export();
$sitemap = new AISEO_Sitemap();
$meta = new AISEO_Meta();
$robots_settings = get_option(AISEO_Robots::OPTION_KEY, null);
$restore_robots_settings = static function () use ($robots_settings) {
    if ($robots_settings === null) {
        delete_option(AISEO_Robots::OPTION_KEY);
    } else {
        update_option(AISEO_Robots::OPTION_KEY, $robots_settings);
    }
};
try {
    for ($index = 0; $index < 105; $index++) {
        $id = wp_insert_post(array(
            'post_title' => 'Browser backup fixture ' . $index,
            'post_status' => $index % 2 ? 'publish' : 'draft',
        ), true);
        if (is_wp_error($id)) {
            throw new RuntimeException($id->get_error_message());
        }
        $created[] = $id;
        update_post_meta($id, '_aiseo_meta_title', 'Original SEO title ' . $index);
    }

    $first = $exporter->export_browser_batch('json', 0);
    $check(!is_wp_error($first) && $first['has_more'] && $first['post_count'] === 100
        && $first['next_after_id'] <= $first['through_id'], 'Browser export reads 100 ordered records on its first request.');

    $later = wp_insert_post(array('post_title' => 'Created after starting backup', 'post_status' => 'publish'), true);
    if (is_wp_error($later)) {
        throw new RuntimeException($later->get_error_message());
    }

    $original_ids = $created;
    $created[] = $later;
    $posts = $first['posts'];
    $seen = $first;
    while ($seen['has_more']) {
        $next = $exporter->export_browser_batch('json', $seen['next_after_id'], $first['through_id']);
        if (is_wp_error($next) || $next['next_after_id'] <= $seen['next_after_id']) {
            throw new RuntimeException('The backup cursor did not advance.');
        }
        $posts = array_merge($posts, $next['posts']);
        $seen = $next;
    }
    $ids = array_column($posts, 'post_id');
    $check(count(array_unique($ids)) === count($ids) && !array_diff($original_ids, $ids)
        && !in_array($later, $ids, true), 'Browser export resumes without duplicate records and excludes posts created after the first batch.');

    $csv = $exporter->export_browser_batch('csv', $seen['next_after_id'], $first['through_id']);
    $check(!is_wp_error($csv) && !isset($csv['posts']) && !$csv['has_more'] && $csv['post_count'] === 0
        && strpos($csv['csv'], 'Post ID,Post Title') === 0, 'CSV uses the same cursor and field renderer.');
    $check(is_wp_error($exporter->export_browser_batch('json', $first['through_id'], $first['through_id'] - 1)),
        'Invalid high-water cursor is rejected.');

    $id = $created[0];
    $post = $posts[array_search($id, $ids, true)];
    update_post_meta($id, '_aiseo_meta_title', 'Edit after backup');
    $restore = $exporter->import_from_json(array('posts' => array($post)), array('skip_existing' => true));
    $check(!is_wp_error($restore) && get_post_meta($id, '_aiseo_meta_title', true) === 'Edit after backup',
        'Restore preserves a newer populated value when overwrite is disabled.');
    $restore = $exporter->import_from_json(array('posts' => array($post)), array('overwrite' => true));
    $check(!is_wp_error($restore) && $restore['imported'] === 1
        && get_post_meta($id, '_aiseo_meta_title', true) === 'Original SEO title 0', 'Overwrite restores the saved field.');
    $retry = $exporter->import_from_json(array('posts' => array($post)), array('overwrite' => true));
    $check(!is_wp_error($retry) && $retry['failed'] === 0 && $retry['imported'] === 0,
        'Rerunning a successful restore batch is safe when values are unchanged.');

    $id = $created[1];
    $robot_values = array(
        '_aiseo_noindex' => '1',
        '_aiseo_nofollow' => '1',
        '_aiseo_robots_index' => 'noindex',
        '_aiseo_robots_follow' => 'nofollow',
    );
    $scope = (array) $robots_settings;
    $scope['noindex_singular_post_types'] = array('post');
    update_option(AISEO_Robots::OPTION_KEY, $scope);
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_singular = true;
    $GLOBALS['wp_query']->queried_object = get_post($id);
    $GLOBALS['wp_query']->queried_object_id = $id;
    $location = '<loc>' . esc_url(get_permalink($id)) . '</loc>';
    $check(isset($meta->filter_post_robots(array())['noindex'])
        && strpos($sitemap->generate_sitemap('post'), $location) === false,
        'The inherited Search Appearance rule suppresses the public post and removes it from the XML sitemap.');
    $inherited = $exporter->export_to_json(array('include_posts' => array($id)));
    $audit_csv = $exporter->export_to_csv(array('include_posts' => array($id)));
    $check(!is_wp_error($audit_csv)
        && array_slice(str_getcsv(explode("\n", trim($audit_csv))[1], ',', '"', ''), -2) === array('noindex', 'follow'),
        'The CSV audit keeps showing effective indexing directives.');

    $check(!is_wp_error($inherited), 'The post with inherited noindex can be backed up.');
    $capture = array('posts' => $inherited['posts']);
    $restored = $exporter->import_from_json($capture, array('overwrite' => true));
    $check(!is_wp_error($restored) && $restored['failed'] === 0 && $restored['count'] === 0
        && !metadata_exists('post', $id, '_aiseo_noindex') && !metadata_exists('post', $id, '_aiseo_nofollow'),
        'Restoring a newly exported backup does not save inherited restrictions as post settings.');
    $check($inherited['version'] === '1.3.0'
        && !array_key_exists('robots_index', $inherited['posts'][0]['metadata'])
        && !array_key_exists('robots_follow', $inherited['posts'][0]['metadata'])
        && array_values($inherited['posts'][0]['saved_robots'] ?? array()) === array(null, null, null, null),
        'JSON 1.3 records absent post settings independently of inherited robots directives.');

    foreach ($robot_values as $key => $value) {
        update_post_meta($id, $key, $value);
    }
    $restored = $exporter->import_from_json($capture);
    foreach ($robot_values as $key => $value) {
        $check(get_post_meta($id, $key, true) === $value, 'A non-overwriting restore preserves an existing ' . $key . ' rule.');
    }
    $check(!is_wp_error($restored) && $restored['failed'] === 0 && $restored['count'] === 0,
        'Default restore preserves edits made after the backup.');

    $restored = $exporter->import_from_json($capture, array('overwrite' => true));
    $check(!is_wp_error($restored) && $restored['failed'] === 0 && $restored['count'] === 1,
        'Overwrite restore clears explicit indexing and follow restrictions added after the backup.');
    foreach (array_keys($robot_values) as $key) {
        $check(!metadata_exists('post', $id, $key), 'Overwrite restore recovers the unset ' . $key . ' setting.');
    }
    $history = array_column(array_slice(AISEO_Editorial_History::entries($id), 0, 4), null, 'field');
    $check(count($history) === count($robot_values), 'Each restored directive has a separate history entry.');
    foreach ($robot_values as $key => $value) {
        $check(($history[$key]['before'] ?? null) === $value && $history[$key]['after'] === null,
            'The history preserves the previous ' . $key . ' value.');
    }
    $check(AISEO_Editorial_History::restore($id, $history['_aiseo_robots_follow']['id'])
        && AISEO_Meta::post_is_nofollow($id), 'A single restored directive can be recovered through SEO history.');
    delete_post_meta($id, '_aiseo_robots_follow');
    $scope['noindex_post_types'] = array();
    $scope['noindex_singular_post_types'] = array();
    update_option(AISEO_Robots::OPTION_KEY, $scope);
    $directives = $meta->filter_post_robots(array());
    $check(!isset($directives['noindex']) && !isset($directives['nofollow'])
        && strpos($sitemap->generate_sitemap('post'), $location) !== false,
        'Public output and XML sitemap recover once the inherited restriction is lifted.');

    $robot_values['_aiseo_noindex'] = '0';
    $robot_values['_aiseo_robots_follow'] = 'follow';
    foreach ($robot_values as $key => $value) {
        update_post_meta($id, $key, $value);
    }
    $saved = $exporter->export_to_json(array('include_posts' => array($id)));
    $check(!is_wp_error($saved), 'The backup contains the post with explicit directives.');
    foreach (array_keys($robot_values) as $key) {
        delete_post_meta($id, $key);
    }
    $restored = $exporter->import_from_json(array('posts' => $saved['posts']), array('overwrite' => true));
    $check(!is_wp_error($restored) && $restored['failed'] === 0 && $restored['count'] === 1
        && AISEO_Meta::post_is_noindex($id) && AISEO_Meta::post_is_nofollow($id),
        'Explicit index and follow restrictions survive export and restore.');
    foreach ($robot_values as $key => $value) {
        $check(get_post_meta($id, $key, true) === $value, 'JSON round-trips the saved ' . $key . ' directive.');
    }

    $other = $created[3];
    update_post_meta($other, '_aiseo_robots_index', 'index');
    update_post_meta($other, '_aiseo_nofollow', '0');
    $conflict = array(
        'post_id' => $other,
        'metadata' => array(),
        'saved_robots' => array(
            'robots_index' => '1', 'robots_follow' => null, 'legacy_robots_index' => null, 'legacy_robots_follow' => 'nofollow',
        ),
    );
    $restored = $exporter->import_from_json(array('posts' => array($conflict)));
    $check(!is_wp_error($restored) && $restored['failed'] === 0 && $restored['count'] === 0
        && !metadata_exists('post', $other, '_aiseo_noindex') && !metadata_exists('post', $other, '_aiseo_robots_follow'),
        'Default restore protects explicit settings across both historical aliases.');

    $invalid = $conflict;
    $invalid['metadata']['meta_title'] = 'Reject this title with the invalid directive';
    unset($invalid['saved_robots']['legacy_robots_follow']);
    $restored = $exporter->import_from_json(array('posts' => array($invalid)), array('overwrite' => true));
    $check(!is_wp_error($restored) && $restored['failed'] === 1 && $restored['count'] === 0
        && get_post_meta($other, '_aiseo_meta_title', true) === 'Original SEO title 3',
        'Incomplete saved directives fail before any other field is restored.');
    $invalid['saved_robots']['legacy_robots_follow'] = 'invalid';
    $restored = $exporter->import_from_json(array('posts' => array($invalid)), array('overwrite' => true));
    $check(!is_wp_error($restored) && $restored['failed'] === 1 && $restored['count'] === 0
        && get_post_meta($other, '_aiseo_meta_title', true) === 'Original SEO title 3',
        'An invalid saved directive fails before any other field is restored.');

    $first_valid = $conflict;
    $first_valid['metadata']['meta_title'] = 'Do not write a valid row before checking the later rows';
    $incomplete = $exporter->import_from_json(array(
        'version' => '1.3.0',
        'posts' => array(
            $first_valid,
            array('post_id' => $created[4], 'metadata' => array('meta_title' => 'Missing saved rules')),
        ),
    ), array('overwrite' => true));
    $check(is_wp_error($incomplete) && $incomplete->get_error_code() === 'aiseo_backup_robots'
        && get_post_meta($other, '_aiseo_meta_title', true) === 'Original SEO title 3'
        && !metadata_exists('post', $other, '_aiseo_noindex')
        && get_post_meta($created[4], '_aiseo_meta_title', true) === 'Original SEO title 4',
        'A declared 1.3 backup with a missing state fails before restoring any row.');

    $legacy = $exporter->import_from_json(array(
        'version' => '1.2.0',
        'posts' => array(array(
            'post_id' => $created[2],
            'metadata' => array('robots_index' => 'noindex', 'robots_follow' => 'nofollow'),
        )),
    ));
    $check(!is_wp_error($legacy) && $legacy['failed'] === 0 && $legacy['count'] === 1
        && AISEO_Meta::post_is_noindex($created[2]) && AISEO_Meta::post_is_nofollow($created[2]),
        'Older JSON files still restore the directives present in their metadata.');

    delete_post_meta($other, '_aiseo_nofollow');
    update_post_meta($other, '_aiseo_robots_follow', 'follow');
    $legacy = $exporter->import_from_json(array(
        'version' => '1.2.0',
        'posts' => array(array(
            'post_id' => $other,
            'metadata' => array('robots_index' => 'noindex', 'robots_follow' => 'nofollow'),
        )),
    ));
    $check(!is_wp_error($legacy) && $legacy['failed'] === 0 && $legacy['count'] === 0
        && get_post_meta($other, '_aiseo_robots_index', true) === 'index'
        && get_post_meta($other, '_aiseo_robots_follow', true) === 'follow'
        && !metadata_exists('post', $other, '_aiseo_noindex') && !metadata_exists('post', $other, '_aiseo_nofollow'),
        'Default restore of a 1.2 backup preserves saved rules from the earlier editor.');

    $retry_id = $created[5];
    $retry_row = $conflict;
    $retry_row['post_id'] = $retry_id;
    $retry_row['saved_robots']['robots_index'] = '0';
    $retry_row['saved_robots']['legacy_robots_index'] = 'noindex';
    $fail_restriction = static function ($result, $id, $key) use ($retry_id) {
        return (int) $id === $retry_id && $key === '_aiseo_robots_index' ? false : $result;
    };
    add_filter('add_post_metadata', $fail_restriction, 10, 3);
    try {
        $failed_restore = $exporter->import_from_json(array('posts' => array($retry_row)));
        $check(!is_wp_error($failed_restore) && $failed_restore['failed'] === 1
            && !metadata_exists('post', $retry_id, '_aiseo_noindex'),
            'A failed restriction write leaves the alternate index rule unset.');
    } finally {
        remove_filter('add_post_metadata', $fail_restriction, 10);
    }
    $retry_restore = $exporter->import_from_json(array('posts' => array($retry_row)));
    $check(!is_wp_error($retry_restore) && $retry_restore['failed'] === 0
        && AISEO_Meta::post_is_noindex($retry_id) && get_post_meta($retry_id, '_aiseo_noindex', true) === '0',
        'Retry restores a previously failed restriction and its saved alternate rule.');

    if (class_exists('WC_Product_Simple')) {
        $scope['noindex_out_of_stock'] = true;
        update_option(AISEO_Robots::OPTION_KEY, $scope);
        $product = new WC_Product_Simple();
        $product->set_name('Out-of-stock backup fixture');
        $product->set_status('publish');
        $product->set_stock_status('outofstock');
        $product_id = $product->save();
        $check($product_id > 0 && AISEO_Meta::post_is_noindex($product_id), 'A WooCommerce product inherits noindex while out of stock.');
        $created[] = $product_id;
        $stock_backup = $exporter->export_to_json(array('post_type' => 'product', 'include_posts' => array($product_id)));
        $check(!is_wp_error($stock_backup), 'The out-of-stock product can be backed up.');
        $restored = $exporter->import_from_json($stock_backup, array('overwrite' => true));
        $product->set_stock_status('instock');
        $product->save();
        $check(!is_wp_error($restored) && $restored['failed'] === 0 && !AISEO_Meta::post_is_noindex($product_id)
            && !metadata_exists('post', $product_id, '_aiseo_noindex'),
            'Restoring an out-of-stock backup does not keep a restocked WooCommerce product out of search.');
    }

    wp_set_current_user(0);
    $check(is_wp_error($exporter->export_browser_batch('json', 0)), 'Paginated browser backup requires a site administrator.');
} finally {
    wp_set_current_user($actor);
    $GLOBALS['wp_query'] = $original_query;
    $restore_robots_settings();
    foreach ($created as $id) {
        wp_delete_post($id, true);
    }
}

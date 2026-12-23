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
$created = array();
$exporter = new AISEO_Import_Export();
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

    wp_set_current_user(0);
    $check(is_wp_error($exporter->export_browser_batch('json', 0)), 'Paginated browser backup requires a site administrator.');
} finally {
    wp_set_current_user($actor);
    foreach ($created as $id) {
        wp_delete_post($id, true);
    }
}

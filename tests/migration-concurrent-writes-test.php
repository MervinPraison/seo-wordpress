<?php
/**
 * Exercise interleaved editor and migration writes on a disposable WordPress installation.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('manage_options') || is_multisite()) {
    WP_CLI::error('Use a disposable single-site WordPress installation with an administrator.');
}

$check = static function ($ok, $message) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    WP_CLI::log('PASS ' . $message);
};
$importer = new AISEO_Import_Export();
$slug = 'aiseo_migrate_race';
register_post_type($slug, array('public' => true));
register_taxonomy($slug, $slug, array('public' => true));
$post_id = 0;
$term_ids = array();
$source_terms = get_option('wpseo_taxonomy_meta', null);
$destination_terms = get_option(AISEO_Taxonomy_SEO::OPTION_KEY, null);
$error = null;

try {
    $post_id = wp_insert_post(array('post_title' => 'Concurrent fixture', 'post_type' => $slug, 'post_status' => 'draft'), true);
    $check(is_int($post_id) && $post_id > 0, 'The test has an isolated migration post.');
    $meta_key = '_aiseo_meta_title';
    $source_value = 'The imported title';
    $editor_value = 'The editor title';
    update_post_meta($post_id, '_yoast_wpseo_title', $source_value);
    $args = array('post_type' => $slug, 'only_fields' => array('meta_title'), 'batch_size' => 1);

    // The action runs after WordPress's unique-key check and before it inserts the row.
    $late_add = static function ($post, $key) use ($post_id, $meta_key, $editor_value, &$late_add) {
        if ((int) $post === $post_id && $key === $meta_key) {
            remove_action('add_post_meta', $late_add, 10);
            update_post_meta($post_id, $key, $editor_value);
        }
    };
    add_action('add_post_meta', $late_add, 10, 2);
    try {
        $result = $importer->import_from('yoast', $args);
    } finally {
        remove_action('add_post_meta', $late_add, 10);
    }
    $check($result['fields']['post.meta_title']['preserved'] === 1 && get_post_meta($post_id, $meta_key, false) === array($editor_value),
        'Migration retains an editor title inserted during the unique add and leaves one row.');

    delete_post_meta($post_id, $meta_key);
    update_post_meta($post_id, $meta_key, '');
    $editor_write = $editor_value;
    $late_update = static function ($id, $post, $key) use ($post_id, $meta_key, &$editor_write, &$late_update) {
        if ((int) $post === $post_id && $key === $meta_key) {
            remove_action('update_post_meta', $late_update, 10);
            update_post_meta($post_id, $key, $editor_write);
        }
    };
    add_action('update_post_meta', $late_update, 10, 3);
    try {
        $result = $importer->import_from('yoast', $args);
    } finally {
        remove_action('update_post_meta', $late_update, 10);
    }
    $check($result['fields']['post.meta_title']['preserved'] === 1 && get_post_meta($post_id, $meta_key, false) === array($editor_value),
        'An editor can fill a blank destination while the source migration is applying.');

    $editor_write = ' ';
    update_post_meta($post_id, $meta_key, '');
    add_action('update_post_meta', $late_update, 10, 3);
    try {
        $result = $importer->import_from('yoast', $args);
    } finally {
        remove_action('update_post_meta', $late_update, 10);
    }
    $check($result['fields']['post.meta_title']['preserved'] === 1 && get_post_meta($post_id, $meta_key, false) === array(' '),
        'The conditional update distinguishes whitespace from an empty field under the database collation.');

    update_post_meta($post_id, $meta_key, '');
    $result = $importer->import_from('yoast', $args);
    $check($result['fields']['post.meta_title']['changed'] === 1 && get_post_meta($post_id, $meta_key, false) === array($source_value),
        'The importer still fills a legacy empty ordinary field.');

    delete_post_meta($post_id, $meta_key);
    $backup = array('posts' => array(array('post_id' => $post_id, 'metadata' => array('meta_title' => $source_value))));
    add_action('add_post_meta', $late_add, 10, 2);
    try {
        $result = $importer->import_from_json($backup);
    } finally {
        remove_action('add_post_meta', $late_add, 10);
    }
    $check($result['skipped'] === 1 && get_post_meta($post_id, $meta_key, false) === array($editor_value),
        'Backup restore without overwrite retains writes made during its add.');

    // Give the same destination lock to a separate database connection.
    delete_post_meta($post_id, $meta_key);
    $other_db = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    $lock = 'aiseo:' . sha1(DB_NAME . ':' . $GLOBALS['wpdb']->prefix . ':post-' . $post_id);
    $check((string) $other_db->get_var($other_db->prepare('SELECT GET_LOCK(%s, 0)', $lock)) === '1',
        'A concurrent database connection can hold the migration destination lock.');
    try {
        $busy = $importer->import_from('yoast', $args);
        $preview = $importer->import_from('yoast', $args + array('dry_run' => true));
        $check($busy['fields']['post.destination_busy']['failed'] === 1
            && $preview['fields']['post.meta_title']['changed'] === 1
            && !metadata_exists('post', $post_id, $meta_key),
            'A busy apply records a failed write and preview remains read-only.');
    } finally {
        $other_db->get_var($other_db->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        $other_db->close();
    }
    $result = $importer->import_from('yoast', $args);
    $check($result['fields']['post.meta_title']['changed'] === 1 && get_post_meta($post_id, $meta_key, false) === array($source_value),
        'Apply can be retried after the other request releases its lock.');

    $redirects = new AISEO_Redirects();
    $path = '/migration-concurrent-' . $post_id;
    $other_db = new wpdb(DB_USER, DB_PASSWORD, DB_NAME, DB_HOST);
    $lock = 'aiseo:' . sha1(DB_NAME . ':' . $GLOBALS['wpdb']->prefix . ':redirect-insert');
    $check((string) $other_db->get_var($other_db->prepare('SELECT GET_LOCK(%s, 0)', $lock)) === '1',
        'A concurrent redirect writer can hold the shared insert lock.');
    try {
        $busy = $redirects->create_redirect($path, '/migration-destination');
        $check(is_wp_error($busy) && $busy->get_error_code() === 'redirect_busy'
            && empty($redirects->get_redirects(array('search' => $path))['redirects']), 'A competing redirect write leaves the destination intact.');
    } finally {
        $other_db->get_var($other_db->prepare('SELECT RELEASE_LOCK(%s)', $lock));
        $other_db->close();
    }
    $created = $redirects->create_redirect($path, '/migration-destination');
    $check(is_numeric($created), 'A redirect can be inserted when the shared lock is free.');
    try {
        $duplicate = $redirects->create_redirect($path, '/migration-other-destination');
        $check(is_wp_error($duplicate) && $duplicate->get_error_code() === 'redirect_exists',
            'A retry preserves the already registered source path.');
    } finally {
        $redirects->delete_redirect($created);
    }

    $term_seo = new AISEO_Taxonomy_SEO();
    foreach (array('First test term', 'Second test term') as $name) {
        $inserted = wp_insert_term($name, $slug);
        $check(!is_wp_error($inserted), 'Created an isolated taxonomy term.');
        $term_ids[] = (int) $inserted['term_id'];
    }
    list($term_id, $other_id) = $term_ids;
    update_option('wpseo_taxonomy_meta', array($slug => array($term_id => array('wpseo_title' => $source_value))));
    $term_seo->update_term_meta($other_id, $slug, array('description' => 'Original description'));
    $option_hook = 'option_' . AISEO_Taxonomy_SEO::OPTION_KEY;
    $late_term = static function ($option) use ($term_seo, $option_hook, $slug, $term_id, $other_id, $editor_value, &$late_term) {
        remove_filter($option_hook, $late_term);
        $term_seo->update_term_meta($term_id, $slug, array('title' => $editor_value));
        $term_seo->update_term_meta($other_id, $slug, array('description' => $editor_value));
        return $option;
    };
    add_filter($option_hook, $late_term);
    try {
        $result = $importer->import_from('yoast', array('skip_posts' => true, 'include_terms' => true));
    } finally {
        remove_filter($option_hook, $late_term);
    }
    $check($result['fields']['term.title']['preserved'] === 1
        && $term_seo->get_term_meta($term_id, $slug)['title'] === $editor_value
        && $term_seo->get_term_meta($other_id, $slug)['description'] === $editor_value,
        'Taxonomy apply rechecks each destination under its shared write lock.');
} catch (Throwable $caught) {
    $error = $caught;
} finally {
    if (is_int($post_id) && $post_id > 0) {
        wp_delete_post($post_id, true);
    }
    foreach ($term_ids as $term_id) {
        wp_delete_term($term_id, $slug);
    }
    foreach (array('wpseo_taxonomy_meta' => $source_terms, AISEO_Taxonomy_SEO::OPTION_KEY => $destination_terms) as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
    unregister_taxonomy($slug);
    unregister_post_type($slug);
}

if ($error) {
    WP_CLI::error($error->getMessage());
}
WP_CLI::success('Interleaved migration writes passed.');

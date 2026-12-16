<?php
/**
 * Regression coverage for the REST, bulk editor and image ownership fixes in
 * 5.0.7, 5.0.10 and 5.0.11. Run via wp eval-file on a disposable installation.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

require_once ABSPATH . 'wp-admin/includes/user.php';
require_once AISEO_PLUGIN_DIR . 'admin/class-aiseo-admin.php';

$assert = static function ($value, $label) {
    if (!$value) {
        throw new RuntimeException($label);
    }
};
$original = get_current_user_id();
$users = array();
$posts = array();
$site_visibility = static function () {
    return '1';
};
add_filter('pre_option_blog_public', $site_visibility);
try {
    // Exercise the registered permission callbacks, never the mutation handlers.
    wp_set_current_user(0);
    $checked = 0;
    foreach (rest_get_server()->get_routes() as $route => $endpoints) {
        if (strpos($route, '/aiseo/v1/') !== 0) {
            continue;
        }
        foreach ($endpoints as $endpoint) {
            $permission = $endpoint['permission_callback'] ?? null;
            $assert(is_callable($permission), 'Missing permission callback on ' . $route);
            if (is_array($permission) && in_array($permission[1], array('rest_aggregation_permission', 'check_public_published_post'), true)) {
                $assert(array_keys($endpoint['methods']) === array('GET'), 'Public route must be read-only ' . $route);
                continue;
            }
            $result = call_user_func($permission, new WP_REST_Request(key($endpoint['methods']), $route));
            $assert(is_wp_error($result) && ($result->get_error_data()['status'] ?? null) === 401, 'Anonymous request allowed at ' . $route);
            ++$checked;
        }
    }
    $assert($checked > 0, 'No private routes registered');

    foreach (array('contributor', 'author', 'administrator') as $role) {
        $uid = wp_insert_user(array(
            'user_login' => 'seo_permissions_' . wp_generate_password(12, false),
            'user_pass' => wp_generate_password(24),
            'role' => $role,
        ));
        $assert(!is_wp_error($uid), 'Cannot create temporary ' . $role);
        $users[$role] = $uid;
    }
    wp_set_current_user($users['administrator']);
    $markup = '<img src="https://example.invalid/sample-lake.jpg" alt="">';
    foreach ($users as $role => $uid) {
        $id = wp_insert_post(array(
            'post_author' => $uid, 'post_title' => 'QA ' . $role, 'post_content' => $markup,
            'post_status' => $role === 'contributor' ? 'draft' : 'publish',
        ), true);
        $assert(!is_wp_error($id), 'Cannot create temporary post');
        $posts[$role] = $id;
    }
    $own = $posts['contributor'];
    $other = $posts['administrator'];
    $published = $posts['author'];
    update_post_meta($other, '_aiseo_meta_title', 'Unchanged');

    wp_set_current_user(0);
    $rest = new AISEO_REST();
    $head = new WP_REST_Request('GET', '/aiseo/v1/head/' . $other);
    $head->set_param('id', $other);
    $assert(rest_do_request($head)->get_status() === 200, 'Public head should remain available');
    $assert(rest_do_request(new WP_REST_Request('GET', '/aiseo/v1/head/' . $own))->get_status() === 404, 'Draft head exposed');
    foreach (array('_aiseo_nosnippet' => '1', '_aiseo_robots_index' => 'noindex', '_aiseo_noindex' => '1') as $key => $value) {
        update_post_meta($other, $key, $value);
        $assert(rest_do_request($head)->get_status() === 404, 'Private head ignored ' . $key);
        delete_post_meta($other, $key);
    }
    $hidden = static function () {
        return '0';
    };
    add_filter('pre_option_blog_public', $hidden, 20);
    try {
        $assert(rest_do_request($head)->get_status() === 404, 'Head available on private site');
    } finally {
        remove_filter('pre_option_blog_public', $hidden, 20);
    }

    wp_set_current_user($users['contributor']);
    $assert(rest_do_request(new WP_REST_Request('GET', '/aiseo/v1/meta-tags/' . $other))->get_status() === 403, 'Private REST metadata available to another writer');
    $draft = new WP_REST_Request('GET', '/aiseo/v1/meta-tags/' . $own);
    $draft->set_url_params(array('id' => $own));
    $assert($rest->check_edit_post_permission($draft) === true, 'Contributor cannot edit their draft');
    $creator = new AISEO_Post_Creator();
    $created = $creator->create_post(array('title' => 'QA', 'post_type' => 'page'));
    $assert(is_wp_error($created) && $created->get_error_code() === 'rest_cannot_create', 'Wrong create_posts capability');

    $rows = array(array('post_id' => $own, 'meta_title' => 'Own'), array('post_id' => $other, 'meta_title' => 'Denied'));
    $bulk = new AISEO_Bulk_Edit();
    $assert(array_column($bulk->preview_changes($rows), 'post_id') === array($own), 'Preview exposed another writer’s post');
    $update = $bulk->bulk_update($rows);
    $assert($update['success'] === 1 && $update['failed'] === 1 && get_post_meta($own, '_aiseo_meta_title', true) === 'Own', 'Bulk update ignored ownership');
    $io = new AISEO_Import_Export();
    $export = $io->export_to_json(array('include_posts' => array($own, $other)));
    $assert($export['post_count'] === 1 && array_column($export['posts'], 'post_id') === array($own), 'Export crossed ownership');
    $import = $io->import_from_json(array('posts' => array(
        array('post_id' => $own, 'metadata' => array('meta_title' => 'Imported')),
        array('post_id' => $other, 'metadata' => array('meta_title' => 'Denied')),
    )), array('overwrite' => true));
    $assert($import['success'] === 1 && $import['failed'] === 1 && get_post_meta($own, '_aiseo_meta_title', true) === 'Imported', 'Import ignored ownership');
    $deleted = $bulk->bulk_delete(array($own, $other));
    $assert($deleted['success'] === 1 && $deleted['failed'] === 1 && get_post_meta($own, '_aiseo_meta_title', true) === '', 'Bulk deletion ignored ownership');

    // Capture wp_send_json without terminating WP-CLI. Limit the image job to our own test records.
    $admin = new AISEO_Admin();
    $ajax = static function ($handler, $input = array()) use ($admin) {
        $previous = array($_REQUEST, $_POST);
        $_REQUEST = $_POST = array('nonce' => wp_create_nonce('aiseo_admin_nonce')) + $input;
        $trap = static function () {
            return static function () {
                throw new RuntimeException('finished_ajax');
            };
        };
        add_filter('wp_doing_ajax', '__return_true');
        add_filter('wp_die_ajax_handler', $trap, PHP_INT_MAX);
        ob_start();
        try {
            $admin->$handler();
        } catch (RuntimeException $error) {
            if ($error->getMessage() !== 'finished_ajax') {
                throw $error;
            }
        } finally {
            $response = json_decode(ob_get_clean(), true);
            remove_filter('wp_die_ajax_handler', $trap, PHP_INT_MAX);
            remove_filter('wp_doing_ajax', '__return_true');
            list($_REQUEST, $_POST) = $previous;
        }
        return $response;
    };
    $saved = $ajax('ajax_bulk_save_rows', array('updates' => $rows));
    $assert($saved['success'] && $saved['data']['updated'] === 1 && $saved['data']['failed'] === 1, 'AJAX mixed ownership');
    $assert(get_post_meta($other, '_aiseo_meta_title', true) === 'Unchanged', 'Another writer’s metadata was changed');
    $restrict = static function ($query) use ($other, $published) {
        if ($query->get('post_type') === 'any') {
            $query->set('post__in', array($published, $other));
        }
    };
    add_action('pre_get_posts', $restrict);
    try {
        $denied = $ajax('ajax_generate_image_alt');
        $assert($denied['success'] && $denied['data']['images'] === array(), 'Contributor changed published image alt text');
        wp_set_current_user($users['author']);
        $allowed = $ajax('ajax_generate_image_alt');
        $assert($allowed['success'] && array_column($allowed['data']['images'], 'post_id') === array($published), 'Author updated the wrong images');
        $assert(strpos(get_post_field('post_content', $published), 'alt="Sample Lake"') !== false, 'Author’s own image did not update');
        $assert(get_post_field('post_content', $other) === $markup, 'Changed another writer’s image');
    } finally {
        remove_action('pre_get_posts', $restrict);
    }
    WP_CLI::success($checked . ' restricted REST endpoints plus public head, bulk, import/export, draft and image permissions passed.');
} finally {
    remove_filter('pre_option_blog_public', $site_visibility);
    wp_set_current_user($original);
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    foreach ($users as $uid) {
        wp_delete_user($uid);
    }
}

<?php
/**
 * Object-level permission checks. Run with wp eval-file on a disposable site
 * as an administrator. No AI requests or real media files are needed.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

require_once ABSPATH . 'wp-admin/includes/user.php';

$checks = 0;
$assert = static function ($result, $message) use (&$checks) {
    if (!$result) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$original = get_current_user_id();
$assert(current_user_can('manage_options'), 'Run with --user=<admin>.');
$users = array();
$posts = array();
$terms = array();
$token = 'qa' . wp_generate_password(10, false);
$old_terms = get_option('praison_seo_taxonomy_meta');
$saved_terms = get_option(AISEO_Taxonomy_SEO::OPTION_KEY);
$block_http = static function () {
    return new WP_Error('test_no_http', 'External requests disabled in ownership tests.');
};
add_filter('pre_http_request', $block_http, PHP_INT_MAX);
try {
    foreach (array('author', 'contributor') as $role) {
        $uid = wp_insert_user(array('user_login' => $token . $role, 'user_pass' => wp_generate_password(), 'role' => $role));
        $assert(!is_wp_error($uid), 'Create test user.');
        $users[$role] = $uid;
    }
    foreach (array('own' => $users['author'], 'other' => $original) as $key => $uid) {
        $id = wp_insert_post(array(
            'post_title' => $token . $key,
            'post_author' => $uid,
            'post_status' => 'draft',
            'post_content' => 'Parent context ' . $key,
        ), true);
        $assert(!is_wp_error($id), 'Create test draft.');
        $posts[$key] = $id;
        update_post_meta($id, '_aiseo_focus_keyword', $token);
        update_post_meta($id, '_praison_seo_title', $key . ' legacy');
    }
    $own = $posts['own'];
    $other = $posts['other'];
    foreach ($users as $role => $uid) {
        $attachment = wp_insert_attachment(array(
            'post_title' => $token . ' image',
            'post_author' => $uid,
            'post_mime_type' => 'image/jpeg',
            'post_status' => 'inherit',
            'guid' => 'https://example.invalid/' . $token . '.jpg',
        ), false, $other, true);
        $assert(!is_wp_error($attachment), 'Create test attachment.');
        $posts[$role] = $attachment;
        update_post_meta($attachment, '_wp_attached_file', $token . '-' . $role . '.jpg');
        update_post_meta($attachment, '_wp_attachment_image_alt', $token);
    }
    $image = $posts['author'];
    $category = wp_insert_term($token, 'category');
    $assert(!is_wp_error($category), 'Create test category.');
    $category_id = $category['term_id'];
    $terms[$category_id] = 'category';

    wp_set_current_user($users['author']);
    $permission = new AISEO_REST();
    $request = new WP_REST_Request('GET', '/aiseo/v1/faq/get/' . $other);
    $request->set_url_params(array('post_id' => (string) $other));
    $request->set_query_params(array('id' => $own));
    $assert(is_wp_error($permission->check_edit_post_permission($request)), 'Conflicting ID aliases accepted.');
    $request->set_query_params(array('post_id' => $own));
    $assert(is_wp_error($permission->check_edit_post_permission($request)), 'Path override accepted.');
    $request->set_url_params(array('post_id' => (string) $own));
    $assert(true === $permission->check_edit_post_permission($request), 'Matching IDs denied.');
    $request->set_query_params(array('post_id' => array($own)));
    $assert(is_wp_error($permission->check_edit_post_permission($request)), 'Malformed ID accepted.');

    $images = new AISEO_Image_SEO();
    $context = new ReflectionMethod($images, 'build_context');
    $context->setAccessible(true);
    $hidden = $context->invoke($images, $image, $other);
    $assert('' === $hidden['focus_keyword'] && '' === $hidden['post_title'] && '' === $hidden['surrounding_text'], 'Parent draft used in AI context.');
    $visible = $context->invoke($images, $image, $own);
    $assert($token === $visible['focus_keyword'] && 'Parent context own' === $visible['surrounding_text'], 'Editable AI context lost.');
    $score = rest_do_request(new WP_REST_Request('GET', '/aiseo/v1/image/seo-score/' . $image));
    $assert(200 === $score->get_status() && false === strpos(wp_json_encode($score->get_data()), 'keyword_in_alt'), 'Parent keyword leaked through image score.');
    $assert(403 === rest_do_request(new WP_REST_Request('GET', '/aiseo/v1/image/seo-score/' . $own))->get_status(), 'Non-image passed media authorization.');
    wp_set_current_user($users['contributor']);
    $assert(403 === rest_do_request(new WP_REST_Request('POST', '/aiseo/v1/image/generate-alt/' . $posts['contributor']))->get_status(), 'Media generation permitted without upload_files.');
    $assert('rest_forbidden' === $images->generate_alt_text($posts['contributor'])->get_error_code(), 'Service bypassed media capability.');

    $author = wp_set_current_user($users['author']);
    $author->add_cap('aiseo_manage_settings');
    $cpt = (new AISEO_CPT())->get_posts_by_type('post', array('post_status' => 'draft', 'post__in' => array($own, $other)));
    $assert(array($own) === array_column($cpt, 'ID'), 'CPT export included inaccessible draft.');
    $assert(403 === rest_do_request(new WP_REST_Request('POST', '/aiseo/v1/taxonomy-seo/category/' . $category_id))->get_status(), 'Delegated settings role edited a restricted term.');
    $legacy = new AISEO_Importer();
    $legacy->import_post_meta();
    $assert('own legacy' === get_post_meta($own, '_aiseo_meta_title', true) && '' === get_post_meta($other, '_aiseo_meta_title', true), 'Legacy post import ignored object permissions.');
    update_option('praison_seo_taxonomy_meta', array('category' => array($category_id => array('title' => $token))));
    $assert(0 === $legacy->import_taxonomy_meta()['imported'], 'Legacy migration edited a restricted term.');
    $assert(is_wp_error($legacy->cleanup_old_data()) && 'other legacy' === get_post_meta($other, '_praison_seo_title', true), 'Delegated role could delete the migration source.');

    $creator = new AISEO_Post_Creator();
    $fake = new class {
        public $calls = 0;
        public function make_structured_request() {
            ++$this->calls;
            return array('title' => 'Local fixture', 'content' => '<p>Local only</p>', 'keyword' => 'fixture');
        }
    };
    $api = new ReflectionProperty($creator, 'api');
    $api->setAccessible(true);
    $api->setValue($creator, $fake);
    $base = array('topic' => $token, 'generate_seo' => false);
    $denied = $creator->create_post($base + array('category' => $token . ' new'));
    $assert(is_wp_error($denied) && 'rest_cannot_create_term' === $denied->get_error_code() && 0 === $fake->calls, 'Category creation was not rejected before generation.');
    $deny_term = static function ($caps, $cap, $uid, $args) use ($category_id) {
        return 'assign_term' === $cap && (int) $args[0] === $category_id ? array('do_not_allow') : $caps;
    };
    add_filter('map_meta_cap', $deny_term, 10, 4);
    try {
        $denied = $creator->create_post($base + array('category' => $category_id));
        $assert(is_wp_error($denied) && 'rest_cannot_assign_term' === $denied->get_error_code() && 0 === $fake->calls, 'Specific term denial ignored.');
    } finally {
        remove_filter('map_meta_cap', $deny_term);
    }
    $created = $creator->create_post($base + array('category' => $token, 'tags' => $token . ' tag'));
    $assert(!is_wp_error($created), 'Author could not use existing category and new tag.');
    $posts['created'] = $created['post_id'];
    $tag = get_term_by('name', $token . ' tag', 'post_tag');
    if ($tag) {
        $terms[$tag->term_id] = 'post_tag';
    }
    $assert(has_category($category_id, $posts['created']) && $tag && has_tag($tag->term_id, $posts['created']), 'Allowed terms missing from generated post.');
    wp_set_current_user($original);
    $assert(1 === $legacy->import_taxonomy_meta()['imported'], 'Administrator could not import editable terms.');
    $deny_cleanup = static function ($caps, $cap, $uid, $args) use ($other) {
        return 'edit_post' === $cap && (int) $args[0] === $other ? array('do_not_allow') : $caps;
    };
    add_filter('map_meta_cap', $deny_cleanup, 10, 4);
    try {
        $result = rest_do_request(new WP_REST_Request('POST', '/aiseo/v1/import/cleanup'));
        $assert(403 === $result->get_status(), 'Cleanup accepted an administrator denied editing a source post.');
        $assert('own legacy' === get_post_meta($own, '_praison_seo_title', true) && get_option('praison_seo_taxonomy_meta'), 'Cleanup partially deleted source data.');
    } finally {
        remove_filter('map_meta_cap', $deny_cleanup);
    }
    $assert(isset($images->analyze_image_seo($image)['checks']['keyword_in_alt']), 'Authorized parent keyword missing.');
    $assert(is_wp_error($creator->create_post($base + array('post_type' => 'page', 'category' => $category_id))), 'Category attached to unsupported post type.');
    WP_CLI::success($checks . ' ownership and authorization checks passed.');
} finally {
    wp_set_current_user($original);
    foreach (array('praison_seo_taxonomy_meta' => $old_terms, AISEO_Taxonomy_SEO::OPTION_KEY => $saved_terms) as $key => $value) {
        if (false === $value) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
    foreach (array_reverse($posts) as $id) {
        wp_delete_post($id, true);
    }
    foreach ($terms as $id => $taxonomy) {
        wp_delete_term($id, $taxonomy);
    }
    foreach ($users as $uid) {
        wp_delete_user($uid);
    }
    remove_filter('pre_http_request', $block_http, PHP_INT_MAX);
}

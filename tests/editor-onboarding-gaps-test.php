<?php
/**
 * Run on a disposable WordPress installation.
 *
 * wp --user=qa-admin eval-file <path>/tests/editor-onboarding-gaps-test.php
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options')) {
    WP_CLI::error('Run as an administrator on a disposable site.');
}

$check = static function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    WP_CLI::log('PASS ' . $message);
};
$requests = 0;
$observe_http = static function () use (&$requests) {
    ++$requests;
    return new WP_Error('aiseo_fixture_network', 'Network access is disabled during this fixture.');
};
add_filter('pre_http_request', $observe_http);
ob_start();
require_once AISEO_PLUGIN_DIR . 'admin/views/dashboard.php';
ob_end_clean();
remove_filter('pre_http_request', $observe_http);
$check($requests === 0, 'Rendering the dashboard makes no remote requests.');
$admin = get_current_user_id();
$posts = array();
$options = array(
    AISEO_Title_Templates::OPTION_KEY,
    AISEO_Title_Templates::PUBLIC_FIELDS_OPTION,
    'aiseo_auto_generate_title',
    'aiseo_auto_generate_description',
    'aiseo_enable_social_tags',
    'aiseo_enable_indexnow',
);
$existing = array();
foreach ($options as $option) {
    $existing[$option] = get_option($option, null);
}
$redirect_stats = get_transient('aiseo_redirect_stats');
$other_user = 0;
$failure = null;
try {
    $templates = new AISEO_Title_Templates();
    $meta = new AISEO_Meta();
    $templates->update_public_fields("BookTitle\nstock_count, teaser, repeat, empty, _secret, invalid:key, BookTitle");
    $check($templates->get_public_fields() === array('BookTitle', 'stock_count', 'teaser', 'repeat', 'empty'), 'Only valid public field names are approved.');
    $templates->update_templates(array(
        'separator' => '|',
        'post_title' => '%title% | %field_BookTitle% | %field_stock_count%',
        'post_description' => '%field_teaser% %field_repeat% %field_unapproved% %field__secret% %field_empty%',
        'category_description' => 'Archive %field_BookTitle%',
    ));
    update_option('aiseo_auto_generate_title', '1');
    update_option('aiseo_auto_generate_description', '1');
    update_option('aiseo_enable_indexnow', '0');
    $post_args = array(
        'post_author' => $admin,
        'post_title' => 'Fixture article',
        'post_content' => 'Fixture body.',
        'post_status' => 'publish',
        'post_type' => 'post',
    );
    $create = static function ($args) use (&$posts) {
        $id = wp_insert_post($args, true);
        if (is_wp_error($id)) {
            throw new RuntimeException($id->get_error_message());
        }
        $posts[] = $id;
        return $id;
    };
    $post_id = $create($post_args);
    update_post_meta($post_id, 'BookTitle', '<b>Field Notes</b> & Maps');
    add_post_meta($post_id, 'booktitle', 'Wrong case value');
    update_post_meta($post_id, 'stock_count', 0);
    update_post_meta($post_id, 'teaser', 'Original %field_BookTitle%');
    add_post_meta($post_id, 'repeat', 'First repeated value');
    add_post_meta($post_id, 'repeat', 'Second repeated value');
    update_post_meta($post_id, '_secret', 'Private value');
    update_post_meta($post_id, 'unapproved', 'Unapproved value');
    update_post_meta($post_id, 'empty', array('Serialized value'));
    $post = get_post($post_id);
    $title = $templates->format_post_title($post);
    $check($title === 'Fixture article | Field Notes & Maps | 0', 'Public title resolves exact keys, strips markup and retains zero. Result: ' . $title);
    $check($templates->format_post_description($post) === 'Original %field_BookTitle%', 'Descriptions reject unapproved, protected, duplicate and array values and do a single replacement pass.');
    $term = get_term(get_option('default_category'));
    $check($templates->format_term_description($term) === 'Archive', 'Archive templates cannot read a post field.');
    foreach (array(array('post_status' => 'draft'), array('post_status' => 'private'), array('post_password' => 'protected')) as $overrides) {
        $limited_id = $create(array_merge($post_args, $overrides));
        update_post_meta($limited_id, 'BookTitle', 'Confidential value');
        $check($templates->format_post_title(get_post($limited_id)) === 'Fixture article', 'Non-public contexts omit custom-field tokens.');
    }
    $old_request = $_POST;
    $_POST = array('aiseo_metabox_nonce' => wp_create_nonce('aiseo_metabox_nonce'));
    try {
        (new AISEO_Metabox())->save_metabox($post_id, $post);
    } finally {
        $_POST = $old_request;
    }
    $check(get_post_meta($post_id, '_aiseo_meta_title', true) === '' && get_post_meta($post_id, '_aiseo_meta_description', true) === '', 'Fill on save leaves both dynamic formats unsaved.');
    $templates->update_public_fields('stock_count');
    $check($templates->format_post_title($post) === 'Fixture article | 0', 'Revocation removes the source without editing the post.');

    $request = new WP_REST_Request('POST', '/wp/v2/posts/' . $post_id);
    $request->set_param('meta', array('_aiseo_meta_title' => 'Builder title', '_aiseo_meta_description' => 'Builder description'));
    $response = rest_do_request($request);
    $check($response->get_status() === 200 && $meta->get_meta_title($post) === 'Builder title' && $meta->get_meta_description($post) === 'Builder description', 'The builder uses the same canonical REST metadata read by frontend code.');

    $_SERVER['REQUEST_URI'] = wp_make_link_relative(get_permalink($post_id));
    wp('p=' . $post_id);
    $builder = new AISEO_Builder_Editor();
    $check($builder->disable_bricks_seo(false), 'Bricks defers public singular SEO output to Praison AI SEO.');
    update_option('aiseo_enable_social_tags', '0');
    $check(!$builder->disable_bricks_opengraph(false) && $builder->disable_bricks_opengraph(true), 'Bricks social output follows the social toggle and preserves its own disabled state.');
    update_option('aiseo_enable_social_tags', '1');
    $check($builder->disable_bricks_opengraph(false), 'Bricks defers social output when Praison AI SEO social tags are enabled.');

    // Recommendations below model a site without a previously recorded crawl.
    add_filter('pre_option_aiseo_link_crawl', '__return_zero');
    update_post_meta($post_id, '_aiseo_next_action', 'legacy scalar');
    $empty = array('duplicates' => array(), 'missing_description' => array());
    delete_transient('aiseo_redirect_stats');
    $actions = aiseo_dashboard_next_actions(true, $empty, 0, false, false);
    $check(count($actions) === 3 && strpos($actions[0]['url'], 'aiseo-setup') !== false && strpos($actions[1]['url'], 'post-new.php') !== false, 'A fresh install recommends finishing setup and starting content.');
    $audit = array('duplicates' => array(), 'missing_description' => array($post_id));
    set_transient('aiseo_redirect_stats', array('top_404s' => array(array('hits' => 4, 'last_hit' => current_time('mysql')))), 60);
    $actions = aiseo_dashboard_next_actions(true, $audit, 1, true, false);
    $check(count($actions) === 3 && strpos($actions[0]['url'], 'aiseo-mon-tab-404') !== false && strpos($actions[1]['url'], 'aiseo_panel=seo') !== false, 'Current 404 issues and editable posts precede the optional Search Console connection.');
    $actions = aiseo_dashboard_next_actions(false, $audit, 1, true, false);
    $check(count($actions) === 2 && strpos($actions[0]['url'], 'options-reading.php') !== false, 'Staging visibility takes precedence without suggesting a Search Console connection.');
    delete_transient('aiseo_redirect_stats');
    $check(aiseo_dashboard_next_actions(true, $empty, 1, true, true) === array(), 'The workflow has an empty state when checks are resolved.');

    $other_user = wp_insert_user(array(
        'user_login' => 'aiseo-fixture-' . wp_generate_password(10, false),
        'user_pass' => wp_generate_password(32),
        'role' => 'author',
    ));
    if (is_wp_error($other_user)) {
        throw new RuntimeException($other_user->get_error_message());
    }
    wp_set_current_user($other_user);
    $check(!$templates->update_public_fields('teaser'), 'Only administrators can approve public fields.');
    $check(rest_do_request($request)->get_status() === 403, 'A user who cannot edit the post cannot save builder SEO fields.');
    $check(aiseo_dashboard_next_actions(false, $audit, 1, false, false) === array(), 'Permissions hide links to settings and other users’ posts.');
} catch (Throwable $error) {
    $failure = $error->getMessage();
} finally {
    remove_filter('pre_option_aiseo_link_crawl', '__return_zero');
    wp_set_current_user($admin);
    foreach ($posts as $post_id) {
        wp_delete_post($post_id, true);
    }
    if (is_int($other_user) && $other_user > 0) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($other_user);
    }
    foreach ($existing as $option => $value) {
        if ($value === null) {
            delete_option($option);
        } else {
            update_option($option, $value);
        }
    }
    if ($redirect_stats === false) {
        delete_transient('aiseo_redirect_stats');
    } else {
        set_transient('aiseo_redirect_stats', $redirect_stats, 5 * MINUTE_IN_SECONDS);
    }
}

if ($failure !== null) {
    WP_CLI::error($failure);
}
WP_CLI::success('Editor and dashboard checks passed.');

<?php
/**
 * Regression tests for migration standby and public discovery scope.
 * Run with wp --user=<administrator> eval-file on a disposable installation.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options')) {
    WP_CLI::error('Use a disposable WordPress installation with an administrator.');
}

$assert = static function ($condition, $name) {
    if (!$condition) {
        throw new RuntimeException($name);
    }
    WP_CLI::log('PASS ' . $name);
};
$source_active = static function ($plugins) {
    return array_merge((array) $plugins, array('all-in-one-seo-pack/all_in_one_seo_pack.php'));
};
$membership_active = static function ($plugins) {
    return array_merge((array) $plugins, array('content-control/content-control.php'));
};
$public_policy = static function ($allowed, $post) {
    return $post->post_title === 'Discovery regression eligible article';
};
$saved = array();
foreach (array('blog_public', 'aiseo_llms_types', 'aiseo_llms_limit', 'aiseo_sitemap_post_types', 'aiseo_enable_sitemap', 'aiseo_enable_llms', AISEO_Breadcrumbs::OPTION_KEY, AISEO_Migration_Standby::OPTION) as $name) {
    $saved[$name] = get_option($name, null);
}
$posts = array();
$previous_query = $GLOBALS['wp_query'];
$failure = null;
try {
    add_filter('pre_option_aiseo_version', '__return_null');
    add_filter('pre_option_aiseo_enable_llms', '__return_null');
    add_filter('pre_option_aiseo_agent_settings', '__return_empty_array');
    $assert(!AISEO_Llms::enabled() && AISEO_Agent_Discovery::get_settings()['link_headers'] === '0', 'An uninitialized site keeps the public discovery features off');
    remove_filter('pre_option_aiseo_version', '__return_null');
    remove_filter('pre_option_aiseo_enable_llms', '__return_null');
    remove_filter('pre_option_aiseo_agent_settings', '__return_empty_array');
    update_option('blog_public', '1');
    update_option('aiseo_enable_sitemap', '1');
    add_filter('option_active_plugins', $source_active);
    $assert(in_array('All in One SEO', AISEO_Migration_Standby::sources(), true), 'Recognizes an active source before its runtime markers are available');
    update_option(AISEO_Migration_Standby::OPTION, '0');
    $assert((new AISEO_Sitemap())->is_enabled(), 'Existing integrations can preserve their configured output while reviewing a conflict');
    update_option(AISEO_Migration_Standby::OPTION, '1');
    $assert(!(new AISEO_Sitemap())->is_enabled(), 'AISEO sitemap yields to an active source');
    remove_filter('option_active_plugins', $source_active);
    $assert((new AISEO_Sitemap())->is_enabled(), 'AISEO sitemap resumes when the active source is removed');

    register_post_type('discovery_demo', array('public' => true));
    $article = wp_insert_post(array(
        'post_title' => 'Discovery regression eligible article',
        'post_status' => 'publish',
        'post_type' => 'discovery_demo',
    ), true);
    if (is_wp_error($article)) {
        throw new RuntimeException($article->get_error_message());
    }
    $posts[] = $article;
    $post = get_post($article);
    update_post_meta($article, '_aiseo_max_snippet', '0');
    $assert(!AISEO_Agent_Discovery::is_post_publicly_exposable($post), 'A zero snippet allowance excludes posts from discovery excerpts');
    update_post_meta($article, '_aiseo_max_snippet', '50');
    $assert(AISEO_Agent_Discovery::is_post_publicly_exposable($post), 'A positive snippet length preserves eligibility');

    $llms = new AISEO_Llms();
    delete_option('aiseo_llms_types');
    update_option('aiseo_sitemap_post_types', array('post', 'page'));
    $assert(!in_array('discovery_demo', $llms->included_post_types(), true), 'Unsaved llms scope inherits configured sitemap content types');
    update_option('aiseo_llms_types', array('discovery_demo'));
    $assert($llms->included_post_types() === array('discovery_demo'), 'Explicit llms scope takes precedence');
    update_option('aiseo_llms_limit', 1);
    update_option('aiseo_enable_llms', '1');

    add_filter('option_active_plugins', $membership_active);
    $assert(AISEO_Agent_Discovery::has_dynamic_visibility(), 'Membership changes require fresh anonymous visibility checks');
    $assert(!AISEO_Agent_Discovery::is_post_publicly_exposable($post), 'Content from a detected membership system requires an anonymous policy');
    $assert(strpos($llms->document(), 'Discovery regression eligible article') === false, 'llms.txt follows membership visibility');
    add_filter('aiseo_agent_membership_allows_public_post', $public_policy, 10, 2);
    $assert(AISEO_Agent_Discovery::is_post_publicly_exposable($post), 'Site policy can approve an eligible public article');
    remove_filter('option_active_plugins', $membership_active);
    remove_filter('aiseo_agent_membership_allows_public_post', $public_policy, 10);

    for ($index = 0; $index < 51; $index++) {
        $id = wp_insert_post(array(
            'post_title' => 'Discovery regression excluded ' . $index,
            'post_status' => 'publish',
            'post_type' => 'discovery_demo',
            'meta_input' => array('_aiseo_noindex' => '1'),
        ), true);
        if (is_wp_error($id)) {
            throw new RuntimeException($id->get_error_message());
        }
        $posts[] = $id;
    }

    $first = $posts[1];
    $GLOBALS['wp_query'] = new WP_Query(array('post_type' => 'discovery_demo', 'p' => $first));
    $agent_settings = array_merge(AISEO_Agent_Discovery::get_settings(), array('link_headers' => '1', 'markdown_twins' => '1'));
    $assert(AISEO_Agent_Discovery::build_discovery_links($agent_settings) === array(), 'Noindex singular requests do not advertise agent endpoints');
    $GLOBALS['wp_query'] = new WP_Query(array('post_type' => 'discovery_demo', 'p' => $article));
    $assert(strpos(implode(' ', AISEO_Agent_Discovery::build_discovery_links($agent_settings)), 'llms.txt') !== false, 'Eligible singular requests advertise enabled discovery endpoints');
    $breadcrumbs = new AISEO_Breadcrumbs();
    $breadcrumbs->update_settings(array('yoast_compat' => false));
    $breadcrumbs->register_yoast_compatibility();
    $assert(!function_exists('yoast_breadcrumb') && !shortcode_exists('wpseo_breadcrumb'), 'Legacy breadcrumb placements require opt-in');
    $breadcrumbs->update_settings(array('yoast_compat' => true));
    $breadcrumbs->register_yoast_compatibility();
    $legacy_html = yoast_breadcrumb('<div class="fixture-wrapper">', '</div>', false);
    $assert(strpos($legacy_html, 'fixture-wrapper') !== false && strpos($legacy_html, 'Discovery regression eligible article') !== false
        && strpos(do_shortcode('[wpseo_breadcrumb]'), 'Discovery regression eligible article') !== false, 'Legacy theme and shortcode placements render the same Praison trail');
    wp_update_post(array('ID' => $article, 'post_password' => 'fixture-password'));
    $GLOBALS['wp_query'] = new WP_Query(array('post_type' => 'discovery_demo', 'p' => $article));
    $assert(AISEO_Agent_Discovery::build_discovery_links($agent_settings) === array(), 'Password-protected requests do not advertise agent endpoints');
    wp_update_post(array('ID' => $article, 'post_password' => ''));

    $document = $llms->document();
    $assert(strpos($document, 'Discovery regression eligible article') !== false
        && strpos($document, 'Discovery regression excluded') === false, 'Recent excluded posts do not consume the public results limit');
    AISEO_Agent_Discovery::prevent_page_cache();
    $assert(defined('DONOTCACHEPAGE') && DONOTCACHEPAGE, 'Machine-readable responses can mark the request as uncacheable');
} catch (Throwable $exception) {
    $failure = $exception;
} finally {
    remove_filter('option_active_plugins', $source_active);
    remove_filter('option_active_plugins', $membership_active);
    remove_filter('aiseo_agent_membership_allows_public_post', $public_policy, 10);
    $GLOBALS['wp_query'] = $previous_query;
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    unregister_post_type('discovery_demo');
    foreach ($saved as $name => $prior) {
        if ($prior === null) {
            delete_option($name);
        } else {
            update_option($name, $prior);
        }
    }
    AISEO_Llms::clear_cache();
}
if ($failure) {
    WP_CLI::error($failure->getMessage());
}

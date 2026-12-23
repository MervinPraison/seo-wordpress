<?php
/**
 * Run with wp --user=reviewer eval-file on a disposable single-site installation.
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-migration-cutover.php';
require_once ABSPATH . 'wp-admin/includes/plugin.php';

$assert = static function ($ok, $message) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    WP_CLI::log('PASS: ' . $message);
};

$names = array(
    'wpseo_titles', 'wpseo_social', 'show_on_front', 'blogname', 'blogdescription',
    'aiseo_organization_details', 'aiseo_organization_sameas', 'aiseo_site_represents', 'aiseo_twitter_site',
    AISEO_Homepage_SEO::OPTION_HOME_TITLE, AISEO_Homepage_SEO::OPTION_HOME_DESCRIPTION,
    AISEO_Title_Templates::OPTION_KEY, AISEO_Title_Templates::PUBLIC_FIELDS_OPTION,
    AISEO_Robots::OPTION_KEY, AISEO_Migration_Standby::OPTION, AISEO_Migration_Cutover::OPTION,
);
$previous = array();
foreach ($names as $name) {
    $previous[$name] = get_option($name, null);
}

$posts = array();
$source = 'wordpress-seo/wp-seo.php';
$fixture_plugin = WP_PLUGIN_DIR . '/' . $source;
$created_file = false;
$created_dir = false;
try {
    foreach (array(
        AISEO_Homepage_SEO::OPTION_HOME_TITLE, AISEO_Homepage_SEO::OPTION_HOME_DESCRIPTION, 'aiseo_twitter_site',
        'aiseo_site_represents', 'aiseo_organization_sameas', AISEO_Migration_Cutover::OPTION,
    ) as $option) {
        delete_option($option);
    }
    update_option('show_on_front', 'posts');
    update_option('blogname', 'Field Notes & Trails');
    update_option('blogdescription', 'Seasonal trail notes');
    update_option(AISEO_Robots::OPTION_KEY, array('noindex_tags' => true));
    update_option(AISEO_Title_Templates::OPTION_KEY, array());
    (new AISEO_Title_Templates())->update_public_fields('editor_note _sku _api_key');
    update_option('aiseo_organization_details', array('name' => 'Existing organization', 'phone' => '123'));
    update_option('wpseo_titles', array(
        'title-post' => '%%title%% %%sep%% %%category%% %%name%% %%date%% %%currentyear%% %%cf_editor_note%%',
        'title-page' => '%%cf__api_key%%',
        'separator' => 'sc-pipe',
        'title-home-wpseo' => '%%sitename%% %%page%% %%sep%% %%sitedesc%%',
        'metadesc-home-wpseo' => 'The %%currentyear%% trail guide.',
        'company_or_person' => 'company', 'company_name' => 'Original organization',
        'disable-attachment' => true,
    ));
    update_option('wpseo_social', array(
        'twitter_site' => 'fieldnotes',
        'other_social_urls' => array('https://example.com/trails', 'https://example.org/field-notes'),
    ));
    foreach (array('publish', 'draft') as $status) {
        $post = wp_insert_post(array('post_title' => 'Trail Marker', 'post_status' => $status, 'post_author' => get_current_user_id()), true);
        $assert(is_int($post) && $post > 0, 'Created the ' . $status . ' migration fixture.');
        $posts[] = $post;
        update_post_meta($post, '_yoast_wpseo_metadesc', 'A saved description.');
        update_post_meta($post, 'editor_note', 'Trail notes');
    }
    $import = new AISEO_Import_Export();
    $scope = array('include_templates' => true, 'include_settings' => true, 'published_only' => true);
    $preview = $import->import_from('yoast', $scope + array('dry_run' => true));
    $assert(is_array($preview) && $preview['fields']['template.page_title']['review'] >= 1
        && get_option(AISEO_Homepage_SEO::OPTION_HOME_TITLE, null) === null,
        'Preview can combine published posts and global scopes, and protected templates go to review without writes.');
    $applied = $import->import_from('yoast', $scope);
    $assert(is_array($applied) && $applied['fields'] === $preview['fields'], 'Apply reproduces the preview on unchanged data.');
    $assert(get_post_meta($posts[0], '_aiseo_meta_description', true) === 'A saved description.'
        && !metadata_exists('post', $posts[1], '_aiseo_meta_description'), 'Published-only excludes the draft while importing site settings.');
    $format = (new AISEO_Title_Templates())->format_post_title(get_post($posts[0]));
    $assert(strpos($format, 'Trail Marker |') === 0 && strpos($format, wp_date('Y')) !== false
        && strpos($format, get_the_date('', $posts[0])) !== false && strpos($format, 'Trail notes') !== false,
        'Migrated post formats resolve the separator, date, year and approved public custom value.');
    $assert((new AISEO_Title_Templates())->get_public_fields() === array('editor_note', '_sku'),
        'Public custom keys and explicit SKU can be approved while other protected keys stay private.');
    $assert(AISEO_Homepage_SEO::format_home_value(get_option(AISEO_Homepage_SEO::OPTION_HOME_TITLE), true)
        === 'Field Notes & Trails | Seasonal trail notes'
        && AISEO_Homepage_SEO::format_home_value(get_option(AISEO_Homepage_SEO::OPTION_HOME_DESCRIPTION)) === 'The ' . wp_date('Y') . ' trail guide.',
        'Homepage metadata resolves source variables dynamically.');
    $assert(get_option('aiseo_twitter_site') === '@fieldnotes'
        && count(get_option('aiseo_organization_sameas')) === 2
        && get_option('aiseo_organization_details') === array('name' => 'Existing organization', 'phone' => '123'),
        'Social settings transfer without replacing protected organization values.');
    $robots = (new AISEO_Robots())->get_settings();
    $assert($robots['noindex_attachment_pages'] && $robots['attachment_redirect_target'] === 'file' && $robots['noindex_tags'],
        'Yoast attachment links retain their media-file target and unrelated robots rules.');
    $repeat = $import->import_from('yoast', $scope);
    $assert($repeat['settings'] === 0 && $repeat['templates'] === 0, 'Repeat imports are idempotent.');

    if (!file_exists($fixture_plugin)) {
        if (!is_dir(dirname($fixture_plugin))) {
            $created_dir = wp_mkdir_p(dirname($fixture_plugin));
        }
        $created_file = (bool) file_put_contents($fixture_plugin, "<?php\n/* Plugin Name: Cutover test source */\n");
        $assert($created_file && !is_wp_error(activate_plugin($source)), 'Activated a disposable SEO source.');
        $premium_active = static function ($plugins) {
            return array_merge($plugins, array('wordpress-seo-premium/wp-seo-premium.php'));
        };
        add_filter('option_active_plugins', $premium_active);
        try {
            $assert(is_wp_error(AISEO_Migration_Cutover::run('switch', $source, false)),
                'Cutover refuses to deactivate only one plugin in the Yoast Free and Premium pair.');
        } finally {
            remove_filter('option_active_plugins', $premium_active);
        }
        $preview = AISEO_Migration_Cutover::run('switch', $source, false);
        $assert(!is_wp_error($preview) && is_plugin_active($source) && !get_option(AISEO_Migration_Cutover::OPTION),
            'Cutover preview leaves activation and recovery records unchanged.');
        $switched = AISEO_Migration_Cutover::run('switch', $source, true);
        $assert(!is_wp_error($switched) && !is_plugin_active($source)
            && !AISEO_Migration_Standby::active() && get_option(AISEO_Migration_Cutover::OPTION)['status'] === 'switched',
            'Cutover records the source and transfers public SEO output.');
        $assert(is_wp_error(AISEO_Migration_Cutover::run('cleanup', '', true)), 'Cleanup cannot remove the only rollback record after a switch.');
        $preview = AISEO_Migration_Cutover::run('rollback', '', false);
        $assert(!is_wp_error($preview) && !is_plugin_active($source), 'Rollback preview leaves source state unchanged.');
        $restored = AISEO_Migration_Cutover::run('rollback', '', true);
        $assert(!is_wp_error($restored) && is_plugin_active($source) && AISEO_Migration_Standby::active()
            && get_post_meta($posts[0], '_aiseo_meta_description', true) === 'A saved description.',
            'Rollback returns output to the source and retains imported metadata.');
        $assert(!is_wp_error(AISEO_Migration_Cutover::run('rollback', '', true)), 'Rollback is safe to retry.');
        $assert(!is_wp_error(AISEO_Migration_Cutover::run('cleanup', '', true))
            && !get_option(AISEO_Migration_Cutover::OPTION) && is_plugin_active($source), 'Cleanup clears only the restored cutover record.');
    }
} finally {
    if ($created_file) {
        deactivate_plugins($source);
        wp_delete_file($fixture_plugin);
    }
    if ($created_dir) {
        rmdir(dirname($fixture_plugin));
    }
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    foreach ($previous as $name => $value) {
        if ($value === null) {
            delete_option($name);
        } else {
            update_option($name, $value);
        }
    }
}

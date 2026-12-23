<?php
/** Exercise legacy Praison imports on a disposable site via wp eval-file. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$check = static function ($ok, $label) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
$keys = array(
    'praison_seo_home_title', 'praison_seo_home_description', 'praison_seo_home_keywords',
    'praison_seo_ga_id', 'praison_seo_rss_before', 'praison_seo_rss_after',
    'praison_seo_google_verify', 'praison_seo_bing_verify', 'praison_seo_taxonomy_meta',
    'aiseo_home_title', 'aiseo_home_description', 'aiseo_ga_enabled', 'aiseo_ga_tracking_id',
    AISEO_RSS::OPTION_KEY, AISEO_Taxonomy_SEO::OPTION_KEY,
);
$before = array();
$id = $term = 0;
$restrict = static function ($caps, $cap, $uid, $args) use (&$id) {
    return $cap === 'edit_post' && (int) $args[0] !== $id ? array('do_not_allow') : $caps;
};
try {
    foreach ($keys as $key) {
        $before[$key] = get_option($key, null);
        delete_option($key);
    }
    $id = wp_insert_post(array('post_title' => 'Import QA', 'post_status' => 'draft'));
    $new_term = wp_insert_term('QA ' . wp_generate_uuid4(), 'category');
    $check($id && !is_wp_error($new_term), 'Create test objects');
    $term = (int) $new_term['term_id'];
    add_filter('map_meta_cap', $restrict, 10, 4);
    update_option('praison_seo_home_title', 'Old title');
    update_option('praison_seo_home_description', 'Old description');
    update_option('praison_seo_ga_id', 'g-old123');
    update_option('praison_seo_rss_before', 'Old intro');
    update_option('praison_seo_rss_after', 'Old footer');
    update_option('aiseo_home_title', 'Current title');
    update_option('aiseo_ga_tracking_id', 'G-CURRENT');
    update_option('aiseo_ga_enabled', '0');
    update_option(AISEO_RSS::OPTION_KEY, array('enabled' => false, 'before_content' => 'Current intro'));
    update_option('praison_seo_taxonomy_meta', array('category' => array($term => array(
        'title' => 'Old category', 'description' => 'Imported category description', 'noindex' => true, 'nofollow' => 'false',
    ))));
    update_option(AISEO_Taxonomy_SEO::OPTION_KEY, array('category' => array($term => array('title' => 'Current category', 'noindex' => false))));
    update_post_meta($id, '_praison_seo_noindex', '1');
    update_post_meta($id, '_aiseo_noindex', '0');
    update_post_meta($id, '_praison_seo_description', 'Legacy post description');
    $importer = new AISEO_Import_Export();
    $first = $importer->import_from('praison');
    $check($first['imported'] === 4 && $first['skipped'] >= 3, 'Count only options and objects actually changed');
    $check(get_option('aiseo_home_title') === 'Current title' && get_option('aiseo_home_description') === 'Old description', 'Preserve homepage and fill blank fields');
    $check(get_option('aiseo_ga_tracking_id') === 'G-CURRENT' && get_option('aiseo_ga_enabled') === '0', 'Preserve tracking ID and disabled analytics');
    $rss = (new AISEO_RSS())->get_settings();
    $check(!$rss['enabled'] && $rss['before_content'] === 'Current intro' && $rss['after_content'] === 'Old footer', 'Preserve feed preference and current content');
    $check(get_post_meta($id, '_aiseo_noindex', true) === '0' && get_post_meta($id, '_aiseo_meta_description', true) === 'Legacy post description', 'Preserve post index choice and fill missing field');
    $saved = get_option(AISEO_Taxonomy_SEO::OPTION_KEY)['category'][$term];
    $check($saved['title'] === 'Current category' && !$saved['noindex'] && $saved['description'] === 'Imported category description', 'Merge term fields without replacing explicit false');
    $check(isset($saved['nofollow']) && !$saved['nofollow'], 'Parse string boolean');
    $again = $importer->import_from('praison');
    $check($again['count'] === 0 && $again['skipped'] === $first['skipped'] + 4, 'Repeat import reports unchanged objects as skipped');
    $changed = $importer->import_from('praison', array('overwrite' => true));
    $check($changed['count'] === 5 && get_option('aiseo_home_title') === 'Old title', 'Explicit overwrite changes only conflicting values');
    $check(get_option('aiseo_ga_tracking_id') === 'G-OLD123' && get_option('aiseo_ga_enabled') === '0', 'Changing a tracking ID never opts into tracking');
    $rss = (new AISEO_RSS())->get_settings();
    $check(!$rss['enabled'] && $rss['before_content'] === 'Old intro', 'Changing feed text preserves disabled state');
    $check(get_post_meta($id, '_aiseo_noindex', true) === '1' && get_option(AISEO_Taxonomy_SEO::OPTION_KEY)['category'][$term]['noindex'], 'Authorized overwrite applies post and term flags');
    $check($importer->import_from('praison', array('overwrite' => true))['count'] === 0, 'Identical values are not new writes');

    update_post_meta($id, '_praison_seo_title', 'Legacy source title');
    $late_add = static function ($post_id, $key) use ($id, &$late_add) {
        if ((int) $post_id === $id && $key === '_aiseo_meta_title') {
            remove_action('add_post_meta', $late_add, 10);
            update_post_meta($id, $key, 'Editor title');
        }
    };
    add_action('add_post_meta', $late_add, 10, 2);
    try {
        $late_result = $importer->import_from('praison');
    } finally {
        remove_action('add_post_meta', $late_add, 10);
    }
    $check($late_result['count'] === 0 && get_post_meta($id, '_aiseo_meta_title', false) === array('Editor title'), 'Legacy import preserves an editor insertion with no duplicate metadata');

    update_post_meta($id, '_aiseo_meta_title', '');
    $late_update = static function ($mid, $post_id, $key) use ($id, &$late_update) {
        if ((int) $post_id === $id && $key === '_aiseo_meta_title') {
            remove_action('update_post_meta', $late_update, 10);
            update_post_meta($id, $key, 'Editor replacement');
        }
    };
    add_action('update_post_meta', $late_update, 10, 3);
    try {
        $late_result = $importer->import_from('praison');
    } finally {
        remove_action('update_post_meta', $late_update, 10);
    }
    $check($late_result['count'] === 0 && get_post_meta($id, '_aiseo_meta_title', false) === array('Editor replacement'), 'Legacy import preserves a concurrent edit to an empty field');

    update_post_meta($id, '_aiseo_meta_title', '');
    $filled = $importer->import_from('praison');
    $check($filled['count'] === 1 && get_post_meta($id, '_aiseo_meta_title', false) === array('Legacy source title'), 'Legacy import fills a field that is still blank');
    $check($importer->import_from('praison')['count'] === 0, 'Legacy blank-fill retry is idempotent');
} finally {
    remove_filter('map_meta_cap', $restrict, 10);
    if ($term) {
        wp_delete_term($term, 'category');
    }
    if ($id) {
        wp_delete_post($id, true);
    }
    foreach ($before as $key => $value) {
        $value === null ? delete_option($key) : update_option($key, $value);
    }
}
WP_CLI::success($checks . ' legacy preservation checks passed.');

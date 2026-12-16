<?php
/**
 * Run via wp eval-file --user=<administrator> on a disposable site with
 * pretty permalinks and Praison AI SEO active. Leave All in One SEO inactive.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options') || !get_option('permalink_structure') || function_exists('aioseo')) {
    WP_CLI::error('Use a disposable site with an administrator, pretty permalinks and All in One SEO inactive.');
}

$check = static function ($condition, $label) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    WP_CLI::log('PASS ' . $label);
};

global $wpdb;
$table = $wpdb->prefix . 'aioseo_posts';
$has_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
$posts = array();
$create = static function ($title, $args = array()) use (&$posts) {
    $id = wp_insert_post(array_merge(array('post_title' => $title, 'post_status' => 'publish'), $args), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $posts[] = $id;
    return $id;
};
$importer = new AISEO_Import_Export();
$type = 'aiseo-qa-migration';
register_post_type($type, array('public' => true, 'rewrite' => false));
$old_report = get_transient(AISEO_Search_Console::TRANSIENT);
$old_user = get_current_user_id();
$subscriber = 0;
$created_table = false;

try {
    $baseline = $importer->get_source_counts()['aioseo'];
    $legacy = $create('Legacy All in One SEO', array('post_type' => $type));
    update_post_meta($legacy, '_aioseop_title', 'Imported legacy title');
    update_post_meta($legacy, '_aioseop_description', 'Imported legacy description');
    update_post_meta($legacy, '_aioseop_keywords', 'primary phrase, secondary phrase');
    update_post_meta($legacy, '_aioseop_nofollow', 'on');
    $check($importer->get_source_counts()['aioseo'] === $baseline + 1, 'Legacy post metadata is detected.');

    if (!$has_table) {
        $created_table = $wpdb->query("CREATE TABLE `{$table}` (
            id bigint unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY,
            post_id bigint unsigned NOT NULL,
            title text, description text, canonical_url text, keyphrases text,
            robots_default tinyint DEFAULT 1, robots_noindex tinyint DEFAULT 0,
            robots_nofollow tinyint DEFAULT 0, og_title text, twitter_use_og tinyint DEFAULT 0
        )") !== false;
        $check($created_table, 'Create a fixture using the All in One SEO 4.x storage columns.');
    }

    $modern = $create('Modern All in One SEO', array('post_type' => $type));
    update_post_meta($modern, '_aioseop_title', 'Stale title');
    update_post_meta($modern, '_aiseo_meta_description', '0');
    update_post_meta($modern, '_aiseo_noindex', '0');
    $check($wpdb->insert($table, array(
        'post_id' => $modern,
        'title' => '#post_title',
        'description' => 'Imported modern description',
        'canonical_url' => home_url('/preferred-qa-url/'),
        'keyphrases' => wp_json_encode(array('focus' => array('keyphrase' => 'modern phrase'))),
        'robots_default' => 0,
        'robots_noindex' => 1,
        'robots_nofollow' => 1,
        'og_title' => 'Social headline',
        'twitter_use_og' => 1,
    )) !== false, 'Write a modern All in One SEO row.');

    $check($importer->get_source_counts()['aioseo'] === $baseline + 2, 'The table row and its stale legacy meta count as one post.');
    $scope = array('post_type' => $type);
    $limited = $importer->import_from('aioseo', $scope + array('limit' => 1));
    $check(($limited['success'] ?? 0) === 1 && get_post_meta($modern, '_aiseo_meta_title', true) === '', 'The explicit import limit counts source posts.');
    $check(get_post_meta($legacy, '_aiseo_focus_keyword', true) === 'primary phrase'
        && get_post_meta($legacy, '_aiseo_nofollow', true) === '1', 'Legacy keyword and nofollow values transfer.');

    $imported = $importer->import_from('aioseo', $scope);
    $check(($imported['success'] ?? 0) === 1 && ($imported['skipped'] ?? 0) === 1, 'A repeat import updates only the remaining post.');
    $check(get_post_meta($modern, '_aiseo_meta_title', true) === 'Modern All in One SEO'
        && get_post_meta($modern, '_aiseo_focus_keyword', true) === 'modern phrase'
        && get_post_meta($modern, '_aiseo_canonical_url', true) === home_url('/preferred-qa-url/')
        && get_post_meta($modern, '_aiseo_twitter_title', true) === 'Social headline', 'Modern fields take precedence and expand supported Smart Tags.');
    $check(get_post_meta($modern, '_aiseo_meta_description', true) === '0' && get_post_meta($modern, '_aiseo_noindex', true) === '0', 'Import preserves manually saved text and indexing choices.');
    $importer->import_from('aioseo', $scope + array('overwrite' => true));
    $check(get_post_meta($modern, '_aiseo_meta_description', true) === 'Imported modern description'
        && get_post_meta($modern, '_aiseo_noindex', true) === '1', 'Opt-in overwrite replaces existing values.');

    $subscriber = wp_insert_user(array('user_login' => 'aiseo-qa-' . wp_generate_password(10, false), 'user_pass' => wp_generate_password(), 'role' => 'subscriber'));
    $check(!is_wp_error($subscriber), 'Create a user without editing permissions.');
    wp_set_current_user($subscriber);
    $denied = $importer->import_from('aioseo', $scope);
    $check(($denied['failed'] ?? 0) === 2, 'Imports enforce edit permissions per post.');
    wp_set_current_user($old_user);

    $row = static function ($label, $clicks, $impressions) {
        return array('keys' => array($label), 'clicks' => $clicks, 'impressions' => $impressions, 'position' => 8.2);
    };
    $high_ctr = $create('QA high CTR');
    $review = $create('QA 雪', array('post_name' => 'qa-雪'));
    $noindex = $create('QA not indexed');
    update_post_meta($noindex, '_aiseo_noindex', '1');
    $protected = $create('QA protected', array('post_password' => 'private'));
    $review_url = get_permalink($review);
    $rows = array_fill(0, 10, $row(get_permalink($high_ctr), 30, 100));
    $rows[] = $row($review_url, 2, 300);
    $rows[] = $row($review_url . '?review=second', 1, 200);
    $rows[] = $row(get_permalink($noindex), 1, 350);
    $rows[] = $row(get_permalink($protected), 1, 400);
    $rows[] = $row('https://another.example/post/', 1, 450);
    $calls = array();
    $fail_pages = false;
    $property = home_url('/');
    add_filter('pre_option_aiseo_gsc_property', static function () use (&$property) { return $property; });
    add_filter('pre_option_aiseo_gsc_refresh_token', static function () { return AISEO_Helpers::encrypt_api_key('qa-token'); });
    add_filter('pre_option_aiseo_gsc_client_id', static function () { return 'qa-client'; });
    add_filter('pre_option_aiseo_gsc_client_secret', static function () { return AISEO_Helpers::encrypt_api_key('qa-secret'); });
    add_filter('pre_transient_aiseo_gsc_access_token', static function () {
        return array('token' => AISEO_Helpers::encrypt_api_key('qa-access'), 'connection' => hash('sha256', implode("\n", array(
            'qa-client', 'qa-secret', 'qa-token', get_option(AISEO_Search_Console::GENERATION_OPTION, ''),
        ))));
    });
    add_filter('pre_http_request', static function ($response, $args, $url) use (&$calls, $rows, &$fail_pages) {
        if (strpos($url, 'https://www.googleapis.com/webmasters/v3/sites/') !== 0) {
            return new WP_Error('qa_unexpected_request');
        }
        $request = json_decode($args['body'], true);
        $dimension = $request['dimensions'][0] ?? 'total';
        $calls[$dimension] = $request['rowLimit'];
        if ($dimension === 'page' && $fail_pages) {
            return new WP_Error('qa_google_unavailable');
        }
        $results = $dimension === 'page' ? $rows : array(array('keys' => array('sample query'), 'clicks' => 32, 'impressions' => 900, 'ctr' => 32 / 900, 'position' => 8.2));
        return array('response' => array('code' => 200), 'body' => wp_json_encode(array('rows' => $results)));
    }, 10, 3);

    $gsc = new AISEO_Search_Console();
    $report = $gsc->refresh();
    $check(!is_wp_error($report) && count($report['pages']) === 10
        && $calls === array('total' => 1, 'query' => 10, 'page' => 500), 'Search Console keeps the top ten and expands candidate coverage with the same three calls.');
    $check(count($report['snippet_opportunities']) === 1 && $report['snippet_opportunities'][0]['post_id'] === $review
        && $report['snippet_opportunities'][0]['label'] === $review_url && strpos($review_url, '%') !== false,
        'The review queue finds URLs outside the top ten, preserves encoding, and excludes duplicates and ineligible pages.');
    $calls = array();
    $check($gsc->summary() === $report && !$calls, 'Reading the cached report makes no Google request.');
    ob_start();
    require_once dirname(__DIR__) . '/admin/views/monitoring.php';
    $view = ob_get_clean();
    $check(strpos($view, 'Pages to review') !== false && strpos($view, esc_url(get_edit_post_link($review, 'raw'))) !== false
        && !$calls, 'Monitoring renders a direct editor link without requesting Google data.');
    wp_set_current_user($subscriber);
    ob_start();
    aiseo_render_monitoring_view();
    $restricted_view = ob_get_clean();
    wp_set_current_user($old_user);
    $check(strpos($restricted_view, 'QA 雪') !== false && strpos($restricted_view, esc_url(get_edit_post_link($review, 'raw'))) === false,
        'The Monitoring view leaves editor links out for users without post edit access.');
    $fail_pages = true;
    $check(is_wp_error($gsc->refresh()) && $gsc->get_cached_summary() === $report, 'A partial refresh failure preserves the previous report.');
    $property = 'sc-domain:other.example';
    $check($gsc->get_cached_summary() === null, 'Changing properties hides the previous report.');
} finally {
    wp_set_current_user($old_user);
    if (!is_wp_error($subscriber) && $subscriber) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($subscriber);
    }
    foreach ($posts as $id) {
        if (isset($modern) && $id === $modern && $has_table) {
            $wpdb->delete($table, array('post_id' => $id));
        }
        wp_delete_post($id, true);
    }
    unregister_post_type($type);
    if ($created_table) {
        $wpdb->query("DROP TABLE `{$table}`");
    }
    if ($old_report === false) {
        delete_transient(AISEO_Search_Console::TRANSIENT);
    } else {
        set_transient(AISEO_Search_Console::TRANSIENT, $old_report, 6 * HOUR_IN_SECONDS);
    }
}

WP_CLI::success('Migration and Search Console regression checks passed.');

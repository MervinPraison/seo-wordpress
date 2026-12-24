<?php
/**
 * Run with wp --user=<administrator> eval-file on a disposable WordPress site.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$assert = static function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$posts = array();
$saved = array();
foreach (array('aiseo_gsc_property', 'aiseo_gsc_refresh_token', 'aiseo_gsc_client_id', 'aiseo_gsc_client_secret',
    AISEO_Search_Console::GENERATION_OPTION, AISEO_Search_Console::WATCH_OPTION, AISEO_Rank_Tracker::PROVIDER_OPTION,
    AISEO_Rank_Monitor::SCHEDULES, AISEO_Migration_Standby::OPTION, AISEO_Analytics::OPTION_ENABLED,
    AISEO_Analytics::OPTION_TRACKING_ID, 'cron', 'rewrite_rules') as $option) {
    $saved[$option] = get_option($option, null);
}
$query = $GLOBALS['wp_query'];
$request = $_SERVER['REQUEST_URI'] ?? null;
$counts = array();
$hooks = array();
$history_writes = 0;
$count_history = static function ($mid, $id, $key) use (&$history_writes) {
    if ($key === AISEO_Editorial_History::KEY) {
        ++$history_writes;
    }
};
$source_active = static function ($plugins) {
    return array_merge((array) $plugins, array('wordpress-seo/wp-seo.php'));
};
$no_http = static function () {
    throw new RuntimeException('Activation must not contact a service.');
};
$failure = null;

try {
    $type = 'aiseo-cache-check';
    register_post_type($type, array('public' => true, 'rewrite' => false));
    $metadata = array(
        '_yoast_wpseo_title' => 'Migrated search title',
        '_yoast_wpseo_metadesc' => 'Migrated description',
        '_yoast_wpseo_focuskw' => 'Migrated focus keyword',
        '_yoast_wpseo_canonical' => home_url('/preferred-migrated-url/'),
        '_yoast_wpseo_is_cornerstone' => '1',
    );
    for ($index = 0; $index < 50; ++$index) {
        $id = wp_insert_post(array(
            'post_type' => $type,
            'post_title' => 'Migration cache check ' . $index,
            'post_status' => 'publish',
            'meta_input' => $metadata,
        ), true);
        $assert(is_int($id), 'Create a migration fixture.');
        $posts[] = $id;
    }
    $observed = array(
        'sitemap' => array('add_option_aiseo_sitemap_generation', 'update_option_aiseo_sitemap_generation'),
        'reports' => array('add_option_aiseo_unified_report_generation', 'update_option_aiseo_unified_report_generation'),
        'audit' => array('delete_transient_aiseo_dashboard_audit'),
        'totals' => array('delete_transient_aiseo_dashboard_counts'),
        'discovery' => array('delete_transient_' . AISEO_Llms::cache_key(false)),
    );
    foreach ($observed as $name => $events) {
        $hooks[$name] = static function () use (&$counts, $name) {
            $counts[$name] = ($counts[$name] ?? 0) + 1;
        };
        foreach ($events as $event) {
            add_action($event, $hooks[$name], 10, 0);
        }
    }
    add_action('added_post_meta', $count_history, 10, 3);
    add_action('updated_post_meta', $count_history, 10, 3);
    $result = (new AISEO_Import_Export())->import_from_yoast(array('post_type' => $type, 'batch_size' => 50));
    $assert(($result['success'] ?? 0) === 50 && array_sum($result['imported_fields']) === 250, 'Import all 250 fields.');
    $assert($counts === array('discovery' => 2, 'sitemap' => 1, 'reports' => 1, 'audit' => 1, 'totals' => 1),
        'Refresh discovery at batch boundaries and sitemap and reports once.');
    $assert($history_writes === 50, 'Save 250 individual undo entries in only one database write per post.');
    $id = $posts[0];
    $assert(count(AISEO_Editorial_History::entries($id)) === 5, 'All migrated fields remain individually reversible.');
    update_post_meta($id, '_aiseo_meta_title', 'Editor changed the imported title');
    $assert(count(AISEO_Editorial_History::entries($id)) === 6, 'Ordinary edits still create an editorial history entry.');

    $counts = array();
    try {
        AISEO_Core::with_migration_cache_flush(static function () use ($id, $assert) {
            set_transient(AISEO_Llms::cache_key(false), 'Old content', MINUTE_IN_SECONDS);
            update_post_meta($id, '_aiseo_noindex', '1');
            $assert(get_transient(AISEO_Llms::cache_key(false)) === false, 'Visibility changes evict discovery immediately.');
            throw new LogicException('Interrupted after a write.');
        });
    } catch (LogicException $exception) {
        $assert($exception->getMessage() === 'Interrupted after a write.', 'Preserve the original error.');
    }
    $assert(!AISEO_Core::is_bulk_migrating() && ($counts['sitemap'] ?? 0) === 1 && ($counts['reports'] ?? 0) === 1,
        'Flush after partial writes and restore ordinary hooks.');
    WP_CLI::log('PASS migration cache counts, regular editorial history, and partial-write cleanup');

    $watch_post = wp_insert_post(array('post_title' => 'Watch through deactivation', 'post_status' => 'publish'), true);
    $assert(is_int($watch_post), 'Create a published watch fixture.');
    $posts[] = $watch_post;
    update_option('aiseo_gsc_property', home_url('/'));
    update_option('aiseo_gsc_client_id', 'fixture-client');
    update_option('aiseo_gsc_client_secret', AISEO_Helpers::encrypt_api_key('fixture-secret'));
    update_option('aiseo_gsc_refresh_token', AISEO_Helpers::encrypt_api_key('fixture-token'));
    update_option(AISEO_Rank_Tracker::PROVIDER_OPTION, 'configured-in-fixture');
    $rank_jobs = array('fixture' => array('remaining' => 2, 'due' => time() + DAY_IN_SECONDS));
    update_option(AISEO_Rank_Monitor::SCHEDULES, $rank_jobs);
    $gsc = new AISEO_Search_Console();
    add_filter('pre_http_request', $no_http, 10, 0);
    $assert($gsc->add_watch_posts(array($watch_post)) === array('added' => 1, 'skipped' => 0), 'Authorize a watch fixture.');
    $watch = get_option(AISEO_Search_Console::WATCH_OPTION);
    $generation = get_option(AISEO_Search_Console::GENERATION_OPTION);
    AISEO_Rank_Monitor::resume_schedules();
    $assert(wp_next_scheduled(AISEO_Search_Console::WATCH_HOOK) && wp_next_scheduled(AISEO_Rank_Monitor::HOOK), 'Both stored jobs have cron events.');
    aiseo_deactivate_site();
    $assert(!wp_next_scheduled(AISEO_Search_Console::WATCH_HOOK) && !wp_next_scheduled(AISEO_Rank_Monitor::HOOK)
        && $gsc->is_connected() && get_option(AISEO_Search_Console::WATCH_OPTION) === $watch
        && get_option(AISEO_Search_Console::GENERATION_OPTION) === $generation
        && get_option(AISEO_Rank_Monitor::SCHEDULES) === $rank_jobs, 'Deactivation pauses cron and preserves both configurations.');
    update_option(AISEO_Migration_Standby::OPTION, '0');
    add_filter('option_active_plugins', $source_active);
    aiseo_activate_site();
    $assert(AISEO_Migration_Standby::active(), 'Reactivation yields public output to the active SEO plugin.');
    $assert(wp_next_scheduled(AISEO_Search_Console::WATCH_HOOK) && wp_next_scheduled(AISEO_Rank_Monitor::HOOK), 'Activation resumes previously authorized schedules.');

    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_404 = true;
    $_SERVER['REQUEST_URI'] = '/migration-runtime-missing-page';
    $redirects = new class extends AISEO_Redirects {
        public $logged = array();

        public function log_404_error($url, $options = array()) {
            $this->logged[] = $url;
            return true;
        }
    };
    update_option(AISEO_Analytics::OPTION_ENABLED, '1');
    update_option(AISEO_Analytics::OPTION_TRACKING_ID, 'G-TEST123');
    $analytics = new AISEO_Analytics();
    $analytics->enqueue_tracking_code();
    $redirects->maybe_log_404();
    $assert(!wp_script_is('aiseo-gtag') && !$redirects->logged, 'Standby suppresses analytics and 404 logging.');
    remove_filter('option_active_plugins', $source_active);
    $analytics->enqueue_tracking_code();
    $redirects->maybe_log_404();
    $assert(wp_script_is('aiseo-gtag') && count($redirects->logged) === 1, 'Analytics and 404 logging resume after the source is removed.');
    WP_CLI::log('PASS deactivation preserves both services, activation resumes schedules, and standby pauses analytics and 404 logging');
} catch (Throwable $exception) {
    $failure = $exception;
} finally {
    foreach ($observed ?? array() as $name => $events) {
        foreach ($events as $event) {
            remove_action($event, $hooks[$name]);
        }
    }
    remove_filter('option_active_plugins', $source_active);
    remove_filter('pre_http_request', $no_http);
    remove_action('added_post_meta', $count_history);
    remove_action('updated_post_meta', $count_history);
    wp_dequeue_script('aiseo-gtag');
    wp_deregister_script('aiseo-gtag');
    $GLOBALS['wp_query'] = $query;
    if ($request === null) {
        unset($_SERVER['REQUEST_URI']);
    } else {
        $_SERVER['REQUEST_URI'] = $request;
    }
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    unregister_post_type('aiseo-cache-check');
    foreach ($saved as $option => $value) {
        if ($value === null) {
            delete_option($option);
        } else {
            update_option($option, $value);
        }
    }
}

if ($failure) {
    WP_CLI::error($failure->getMessage());
}

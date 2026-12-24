<?php
/** Test 404 log retention scheduling with wp --context=admin eval-file on a disposable install. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$hook = 'aiseo_cleanup_logs';
$check = static function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
};
$legacy_cleanup_finished = static function () { return '1'; };
$weekly_schedule = static function ($schedules) {
    $schedules['weekly'] = array('interval' => WEEK_IN_SECONDS, 'display' => 'Weekly');
    return $schedules;
};
$prevent_clearing = static function ($result, $cleared_hook) use ($hook) {
    return $cleared_hook === $hook ? false : $result;
};
$cron_before = get_option('cron');
$rewrite_before = get_option('rewrite_rules');
$check(is_admin(), 'Run the cleanup cron test with --context=admin');
add_filter('pre_option_aiseo_cron_cleaned_v2', $legacy_cleanup_finished);
add_filter('cron_schedules', $weekly_schedule);

try {
    wp_clear_scheduled_hook($hook);
    do_action('admin_init');
    $check(wp_get_schedule($hook) === 'daily', 'Admin request did not restore the missing daily cleanup event');
    $run_at = wp_next_scheduled($hook);
    do_action('admin_init');
    $check(wp_next_scheduled($hook) === $run_at, 'Admin request changed a healthy cleanup event');

    wp_clear_scheduled_hook($hook);
    $weekly_at = time() + WEEK_IN_SECONDS;
    $check(wp_schedule_event($weekly_at, 'weekly', $hook), 'Unable to schedule the weekly fixture');
    add_filter('pre_clear_scheduled_hook', $prevent_clearing, 10, 2);
    do_action('admin_init');
    $check(wp_next_scheduled($hook) === $weekly_at, 'Existing event was not preserved after a scheduling backend failure');
    remove_filter('pre_clear_scheduled_hook', $prevent_clearing, 10);
    do_action('admin_init');
    $check(wp_get_schedule($hook) === 'daily', 'Admin request did not replace a weekly event');
    $check(!wp_get_scheduled_event($hook, array(), $weekly_at), 'Old weekly event still exists');

    aiseo_deactivate_site();
    $check(!wp_next_scheduled($hook), 'Deactivation left the cleanup event in place');
} finally {
    remove_filter('pre_clear_scheduled_hook', $prevent_clearing, 10);
    remove_filter('pre_option_aiseo_cron_cleaned_v2', $legacy_cleanup_finished);
    remove_filter('cron_schedules', $weekly_schedule);
    update_option('cron', $cron_before);
    if ($rewrite_before !== false) {
        update_option('rewrite_rules', $rewrite_before);
    }
}

WP_CLI::success('Daily cleanup schedule recovery, idempotence, retry, and deactivation passed.');

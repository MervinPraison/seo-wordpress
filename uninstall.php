<?php
/**
 * Uninstall Praison AI SEO.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_UNINSTALL_PLUGIN')) {
    exit;
}

/**
 * Drop plugin tables, options, post/term meta, crons, capabilities, and rewrite rules for the current site.
 */
function aiseo_uninstall_site() {
    global $wpdb;

    $aiseo_tables = array(
        'aiseo_logs',
        'aiseo_failed_requests',
        'aiseo_usage_stats',
        'aiseo_request_queue',
        'aiseo_rank_tracking',
        'aiseo_404_log',
        'aiseo_redirects',
        'aiseo_link_edges',
        'aiseo_crawl_urls',
    );
    foreach ($aiseo_tables as $aiseo_table) {
        $aiseo_full = $wpdb->prefix . $aiseo_table;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.DirectDatabaseQuery.SchemaChange, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Uninstall drop of plugin tables.
        $wpdb->query('DROP TABLE IF EXISTS `' . esc_sql($aiseo_full) . '`');
    }

    $aiseo_option_like = $wpdb->esc_like('aiseo_') . '%';
    $aiseo_transient_like = $wpdb->esc_like('_transient_aiseo_') . '%';
    $aiseo_timeout_like = $wpdb->esc_like('_transient_timeout_aiseo_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of plugin options.
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s OR option_name LIKE %s OR option_name LIKE %s",
        $aiseo_option_like,
        $aiseo_transient_like,
        $aiseo_timeout_like
    ));

    $aiseo_post_like = $wpdb->esc_like('_aiseo_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of plugin post meta.
    $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->postmeta} WHERE meta_key LIKE %s", $aiseo_post_like));
    if (!empty($wpdb->termmeta)) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of plugin term meta.
        $wpdb->query($wpdb->prepare("DELETE FROM {$wpdb->termmeta} WHERE meta_key LIKE %s", $aiseo_post_like));
    }

    wp_clear_scheduled_hook('aiseo_cache_warming');
    wp_clear_scheduled_hook('aiseo_process_queue');
    wp_clear_scheduled_hook('aiseo_cleanup_logs');
    wp_clear_scheduled_hook('aiseo_gsc_refresh_cache');
    wp_clear_scheduled_hook('aiseo_gsc_inspect_watched');
    wp_unschedule_hook('aiseo_indexnow_submit');
    wp_unschedule_hook('aiseo_index_link_batch');
    wp_unschedule_hook('aiseo_run_link_crawl');
    wp_unschedule_hook('aiseo_rank_scheduled_check');
    delete_option('aiseo_rank_schedules');

    $aiseo_roles = wp_roles();
    if ($aiseo_roles && !empty($aiseo_roles->role_objects) && is_array($aiseo_roles->role_objects)) {
        foreach ($aiseo_roles->role_objects as $aiseo_role) {
            if ($aiseo_role instanceof WP_Role) {
                foreach (array('aiseo_manage_settings', 'aiseo_manage_redirects') as $aiseo_cap) {
                    $aiseo_role->remove_cap($aiseo_cap);
                }
            }
        }
    }

    delete_option('rewrite_rules');
}

/**
 * Drop plugin tables and options across single site or multisite.
 */
function aiseo_uninstall_plugin() {
    global $wpdb;

    if (is_multisite()) {
        $aiseo_site_ids = get_sites(array(
            'fields' => 'ids',
            'number' => 0,
        ));
        foreach ($aiseo_site_ids as $aiseo_site_id) {
            switch_to_blog((int) $aiseo_site_id);
            aiseo_uninstall_site();
            restore_current_blog();
        }
    } else {
        aiseo_uninstall_site();
    }

    $aiseo_post_like = $wpdb->esc_like('_aiseo_') . '%';
    $aiseo_user_like = $wpdb->esc_like('aiseo_') . '%';
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Uninstall cleanup of global plugin user meta.
    $wpdb->query($wpdb->prepare(
        "DELETE FROM {$wpdb->usermeta} WHERE meta_key LIKE %s OR meta_key LIKE %s",
        $aiseo_post_like,
        $aiseo_user_like
    ));
}

aiseo_uninstall_plugin();

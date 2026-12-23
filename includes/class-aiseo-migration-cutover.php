<?php
/**
 * Switch SEO output on a single site while preserving source data for recovery.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Migration_Cutover {
    const OPTION = 'aiseo_migration_cutover';

    /** A preview never writes the cutover record or changes plugin activation. */
    public static function run($operation, $source, $apply) {
        if (is_multisite() || !current_user_can('manage_options')
            || !current_user_can('activate_plugins')) {
            return new WP_Error('aiseo_cutover_permission', 'Use a single-site administrator with permission to activate plugins.');
        }

        if (!in_array($operation, array('switch', 'rollback', 'cleanup'), true)) {
            return new WP_Error('aiseo_cutover_operation', 'Choose switch, rollback, or cleanup.');
        }

        require_once ABSPATH . 'wp-admin/includes/plugin.php';
        if (!$apply) {
            return self::perform($operation, $source, false);
        }

        $result = AISEO_Migration_Write_Lock::run('plugin-cutover', static function () use ($operation, $source) {
            // A competing WP-CLI process may have bootstrapped before the prior switch finished.
            foreach (array(self::OPTION, AISEO_Migration_Standby::OPTION, 'active_plugins', 'alloptions', 'notoptions') as $key) {
                wp_cache_delete($key, 'options');
            }
            return self::perform($operation, $source, true);
        });
        return $result ?? new WP_Error('aiseo_cutover_busy', 'Another cutover is in progress. Try again.');
    }

    private static function perform($operation, $source, $apply) {
        $record = get_option(self::OPTION, array());
        if (!is_array($record) || ($record && (!is_string($record['source'] ?? null)
            || !in_array($record['status'] ?? '', array('pending', 'switched', 'restored'), true)))) {
            return new WP_Error('aiseo_cutover_record', 'The saved cutover record needs manual review.');
        }
        $source = $operation === 'switch' ? $source : ($record['source'] ?? '');
        if (!isset(AISEO_Migration_Standby::SOURCES[$source]) || !is_plugin_active(plugin_basename(AISEO_PLUGIN_FILE))) {
            return new WP_Error('aiseo_cutover_source', 'Keep Praison AI SEO active and specify an installed source plugin file. For rollback or cleanup, an existing cutover is required.');
        }

        if ($operation === 'switch') {
            return self::switch_output($source, $record, $apply);
        }
        if ($operation === 'cleanup') {
            if (($record['status'] ?? '') !== 'restored' || !is_plugin_active($source) || !AISEO_Migration_Standby::active()) {
                return new WP_Error('aiseo_cutover_cleanup', 'Restore and verify the source before clearing the cutover record.');
            }
            if ($apply && !delete_option(self::OPTION)) {
                return new WP_Error('aiseo_cutover_cleanup', 'Could not clear the cutover record.');
            }
            return array('source' => $source, 'status' => 'cleared');
        }
        return self::restore_output($source, $record, $apply);
    }

    private static function switch_output($source, $record, $apply) {
        if ($record && ($record['source'] !== $source || $record['status'] === 'restored')) {
            return new WP_Error('aiseo_cutover_exists', 'Resolve the existing cutover before starting a new one.');
        }

        $valid = validate_plugin($source);
        if (is_wp_error($valid)) {
            return $valid;
        }
        if (self::other_active_sources($source) || count(AISEO_Migration_Standby::sources()) > 1) {
            return new WP_Error('aiseo_cutover_conflict', 'Resolve other active SEO sources before switching.');
        }
        if (!$record && !is_plugin_active($source)) {
            return new WP_Error('aiseo_cutover_source', 'Activate the source before starting a cutover.');
        }

        if ($apply) {
            if (!self::enable_standby()) {
                return new WP_Error('aiseo_cutover_standby', 'Could not enable migration standby.');
            }
            if (!$record && !add_option(self::OPTION, array('source' => $source, 'status' => 'pending'), '', false)) {
                return new WP_Error('aiseo_cutover_record', 'Could not save the cutover record. The source is still active.');
            }

            if (is_plugin_active($source)) {
                deactivate_plugins($source);
            }
            if (is_plugin_active($source)) {
                return new WP_Error('aiseo_cutover_switch', 'The source is still active. Review the plugin configuration and retry.');
            }
            if (!self::save_status($source, 'switched')) {
                return new WP_Error('aiseo_cutover_record', 'The source was deactivated. Retry the switch to finalize the cutover record.');
            }
        }
        return array('source' => $source, 'status' => 'switched');
    }

    private static function restore_output($source, $record, $apply) {
        $valid = validate_plugin($source);
        if (is_wp_error($valid)) {
            return $valid;
        }
        if (self::other_active_sources($source)) {
            return new WP_Error('aiseo_cutover_conflict', 'Another supported SEO plugin is active. Resolve that conflict before restoring the source.');
        }
        if ($apply) {
            if (!self::enable_standby()) {
                return new WP_Error('aiseo_cutover_standby', 'Could not enable migration standby.');
            }
            if (!is_plugin_active($source)) {
                $active = activate_plugin($source);
                if (is_wp_error($active)) {
                    return $active;
                }
            }
            if (!is_plugin_active($source)) {
                return new WP_Error('aiseo_cutover_restore', 'The source could not be reactivated. Praison AI SEO is still active.');
            }
            if (!self::save_status($record['source'], 'restored')) {
                return new WP_Error('aiseo_cutover_record', 'The source is active. Retry rollback to finalize the cutover record.');
            }
        }
        return array('source' => $source, 'status' => 'restored');
    }

    private static function other_active_sources($source) {
        $active = array_intersect((array) get_option('active_plugins', array()), array_keys(AISEO_Migration_Standby::SOURCES));
        return array_diff($active, array($source));
    }

    private static function enable_standby() {
        $option = AISEO_Migration_Standby::OPTION;
        return (string) get_option($option, '0') === '1' || update_option($option, '1');
    }

    private static function save_status($source, $status) {
        $record = array('source' => $source, 'status' => $status);
        return get_option(self::OPTION) === $record || update_option(self::OPTION, $record, false);
    }
}

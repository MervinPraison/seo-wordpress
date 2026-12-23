<?php
/**
 * Serialize migration updates that share a destination.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Migration_Write_Lock {
    /** Return null when another request owns the destination lock. */
    public static function run($destination, $callback) {
        global $wpdb;

        $name = 'aiseo:' . sha1(DB_NAME . ':' . $wpdb->prefix . ':' . $destination);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- The lock is connection-local and releases on disconnect.
        $acquired = $wpdb->get_var($wpdb->prepare('SELECT GET_LOCK(%s, 2)', $name));
        if ((string) $acquired !== '1') {
            return null;
        }

        try {
            return $callback();
        } finally {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Release the lock on the same connection.
            $wpdb->get_var($wpdb->prepare('SELECT RELEASE_LOCK(%s)', $name));
        }
    }

    /** Write a selected metadata field while its post lock is held. */
    public static function write_post_field($post_id, $key, $value, $overwrite, $fill_blank) {
        if ($overwrite) {
            return update_post_meta($post_id, $key, wp_slash($value)) ? 'changed' : 'failed';
        }
        if ($fill_blank && metadata_exists('post', $post_id, $key)) {
            return self::fill_blank_post_field($post_id, $key, $value);
        }

        $inserted = add_post_meta($post_id, $key, wp_slash($value), true);
        if (!$inserted) {
            wp_cache_delete($post_id, 'post_meta');
            return metadata_exists('post', $post_id, $key) ? 'preserved' : 'failed';
        }
        if (is_int($inserted) && count((array) get_post_meta($post_id, $key, false)) > 1) {
            // Undo only this insertion if an editor added a row during WordPress's unique check.
            $added = get_metadata_by_mid('post', $inserted);
            if ($added && (int) $added->post_id === $post_id && $added->meta_key === $key) {
                return delete_metadata_by_mid('post', $inserted) ? 'preserved' : 'failed';
            }
        }
        return 'changed';
    }

    /** Update an empty legacy field only while its stored bytes still match. */
    private static function fill_blank_post_field($post_id, $key, $value) {
        global $wpdb;

        $stored = get_post_meta($post_id, $key, false);
        if ($stored !== array('')) {
            return 'preserved';
        }

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Capture the exact row before a conditional write.
        $mid = (int) $wpdb->get_var($wpdb->prepare(
            "SELECT meta_id FROM {$wpdb->postmeta} WHERE post_id = %d AND meta_key = %s AND BINARY meta_value = '' ORDER BY meta_id LIMIT 1",
            $post_id, $key
        ));
        if (!$mid) {
            return 'preserved';
        }

        $value = sanitize_meta($key, $value, 'post', get_object_subtype('post', $post_id));
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Honor the WordPress metadata short-circuit hook during the conditional write.
        $handled = apply_filters('update_post_metadata', null, $post_id, $key, $value, '');
        if ($handled !== null) {
            return $handled ? 'changed' : 'failed';
        }

        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Preserve WordPress metadata update notifications around the conditional write.
        do_action('update_post_meta', $mid, $post_id, $key, $value);
        $encoded = maybe_serialize($value);
        do_action('update_postmeta', $mid, $post_id, $key, $encoded);
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- WP's previous-value argument treats an empty string as an unguarded update.
        $updated = $wpdb->query($wpdb->prepare(
            "UPDATE {$wpdb->postmeta} SET meta_value = %s WHERE meta_id = %d AND BINARY meta_value = ''",
            $encoded, $mid
        ));
        if (!$updated) {
            return $updated === 0 ? 'preserved' : 'failed';
        }

        wp_cache_delete($post_id, 'post_meta');
        // phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Notify listeners using the core hook names after a successful change.
        do_action('updated_post_meta', $mid, $post_id, $key, $value);
        do_action('updated_postmeta', $mid, $post_id, $key, $encoded);
        // phpcs:enable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound
        return 'changed';
    }
}

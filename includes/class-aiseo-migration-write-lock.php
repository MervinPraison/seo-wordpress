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
}

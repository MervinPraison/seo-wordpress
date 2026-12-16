<?php
/**
 * Shared fair-use quota for anonymous discovery API and MCP requests.
 *
 * @package AISEO
 */

if ( ! defined( 'ABSPATH' ) ) {
    exit;
}

final class AISEO_Public_Rate_Limit {
    const LIMIT = 60;
    const WINDOW = 60;

    /**
     * Rotate the salted partition each minute. Persist only a 12-bit bucket
     * number, never an address or durable client fingerprint. IPv6 clients
     * share a /64. Forwarded headers are untrusted, so proxies can share quota.
     * Collisions share capacity for just this window, bounding storage at 4096
     * non-autoloaded rows per site even if clients continuously change IPs.
     */
    private static function bucket($address, $window) {
        $peer = filter_var($address, FILTER_VALIDATE_IP) ? inet_pton($address) : '';
        if (strlen($peer) === 16) {
            $mapped = str_repeat(chr(0), 10) . "\xff\xff";
            $peer = substr($peer, 0, 12) === $mapped ? substr($peer, 12) : substr($peer, 0, 8);
        }
        return 'aiseo_public_quota_' . substr(hash_hmac('sha256', $window . '|' . $peer, wp_salt('auth')), 0, 3);
    }

    /**
     * Reserve one request atomically. The value is the start of the UTC
     * minute plus the number accepted, so the upper bound is the next minute.
     * The UPDATE condition decides admission under the database row lock.
     * The read only reports available capacity and detects absent buckets.
     */
    public static function consume($address, $now) {
        global $wpdb;
        $start = $now - ($now % self::WINDOW);
        $reset = $start + self::WINDOW;
        $key = self::bucket($address, $start);
        $state = array('status' => 503, 'reset' => $reset, 'wait' => $reset - $now, 'remaining' => 0);

        // A concurrent first insert may win. Retry the conditional UPDATE once.
        for ($attempt = 0; $attempt < 2; ++$attempt) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Atomic counter, never read via the options cache.
            $claimed = $wpdb->query($wpdb->prepare(
                "UPDATE {$wpdb->options} SET option_value = GREATEST(CAST(option_value AS UNSIGNED), %d) + 1
                 WHERE option_name = %s AND CAST(option_value AS UNSIGNED) < %d",
                $start, $key, $start + self::LIMIT
            ));
            if ($claimed === false) {
                return $state;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fresh quota snapshot, not an authorization check.
            $value = $wpdb->get_var($wpdb->prepare(
                "SELECT option_value FROM {$wpdb->options} WHERE option_name = %s", $key
            ));
            if ($wpdb->last_error !== '') {
                return $state;
            }
            if ($value === null && !$claimed) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Unique option_name protects the initial reservation.
                $inserted = $wpdb->query($wpdb->prepare(
                    "INSERT IGNORE INTO {$wpdb->options} (option_name, option_value, autoload) VALUES (%s, %d, 'no')",
                    $key, $start + 1
                ));
                if ($inserted === false) {
                    return $state;
                }
                if (!$inserted) {
                    continue;
                }
                $claimed = 1;
                $value = $start + 1;
            }
            if (!$claimed && (int) $value < $start + self::LIMIT) {
                // Another worker initialized the bucket between UPDATE and SELECT.
                continue;
            }
            $state['status'] = $claimed ? 200 : 429;
            $state['remaining'] = $claimed ? max(0, min(self::LIMIT - 1, $start + self::LIMIT - (int) $value)) : 0;
            break;
        }
        return $state;
    }

    /** Current IETF RateLimit draft fields plus widely used legacy equivalents. */
    public static function headers($state) {
        if ($state['status'] === 503) {
            return array('Retry-After' => $state['wait']);
        }
        $headers = array(
            'RateLimit' => 'public;a=' . $state['remaining'] . ';w=' . $state['wait'],
            'RateLimit-Policy' => 'public;q=' . self::LIMIT . ';w=' . self::WINDOW,
            'X-RateLimit-Limit' => self::LIMIT,
            'X-RateLimit-Remaining' => $state['remaining'],
            'X-RateLimit-Reset' => $state['reset'],
        );
        if ($state['status'] === 429) {
            $headers['Retry-After'] = $state['wait'];
        }
        return $headers;
    }

    /** Emit headers on every metered request and stop excess work before dispatch. */
    public static function enforce($mcp = false) {
        $address = isset($_SERVER['REMOTE_ADDR']) ? sanitize_text_field(wp_unslash($_SERVER['REMOTE_ADDR'])) : '';
        $state = self::consume($address, time());
        foreach (self::headers($state) as $name => $value) {
            header($name . ': ' . $value);
        }
        if ($state['status'] === 200) {
            return;
        }
        $limited = $state['status'] === 429;
        $error = array(
            'code' => $limited ? 'rate_limited' : 'quota_unavailable',
            'message' => $limited ? 'Public request limit reached.' : 'Public API temporarily unavailable.',
            'hint' => 'Retry after ' . $state['wait'] . ' seconds.',
        );
        if ($mcp) {
            $error = array('jsonrpc' => '2.0', 'id' => null, 'error' => array(
                'code' => $limited ? -32029 : -32003, 'message' => $error['message'],
                'data' => array('hint' => $error['hint'], 'retryAfter' => $state['wait']),
            ));
        }
        wp_send_json($error, $state['status']);
    }
}

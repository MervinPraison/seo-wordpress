<?php
/**
 * Optional compatibility for themes that already render a Yoast breadcrumb trail.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('yoast_breadcrumb')) {
    /**
     * Render the current Praison trail using the legacy Yoast calling convention.
     *
     * @param string $before  HTML before the trail.
     * @param string $after   HTML after the trail.
     * @param bool   $display Echo instead of returning the trail.
     * @return string|void
     */
    // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedFunctionFound -- This opt-in compatibility entry point must match the legacy theme call.
    function yoast_breadcrumb($before = '', $after = '', $display = true) {
        $trail = (new AISEO_Breadcrumbs())->render();
        $html = $trail === '' ? '' : wp_kses_post((string) $before . $trail . (string) $after);
        if (!$display) {
            return $html;
        }
        echo wp_kses_post($html);
    }
}

<?php
/** Run on a disposable installation with wp --user=admin eval-file tests/event-timezone-test.php. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$zone = 'Europe/London';
$site_zone = static function () use (&$zone) { return $zone; };
$checks = 0;
$event_id = wp_insert_post(array(
    'post_title' => 'Event timezone fixture',
    'post_status' => 'draft',
    'post_date' => '2025-12-16 12:00:00',
    'post_date_gmt' => '2025-12-16 12:00:00',
), true);
if (is_wp_error($event_id) || !$event_id) {
    WP_CLI::error('Could not create the event fixture.');
}
add_filter('pre_option_timezone_string', $site_zone);
try {
    foreach (array(
        array('Europe/London', '2026-01-10T18:00', '2026-01-10T18:00:00+00:00'),
        array('Europe/London', '2026-07-10T18:00', '2026-07-10T18:00:00+01:00'),
        array('UTC', '1970-01-01T00:00', '1970-01-01T00:00:00+00:00'),
        array('+05:30', '2026-07-10T18:00', '2026-07-10T18:00:00+05:30'),
        array('America/New_York', '2026-07-10T18:00Z', '2026-07-10T18:00:00+00:00'),
        array('America/New_York', '2026-07-10T18:00:45+05:45', '2026-07-10T18:00:45+05:45'),
        array('UTC', '2026-07-10T18:00-0330', '2026-07-10T18:00:00-03:30'),
        array('Europe/London', '2028-02-29', '2028-02-29'),
        array('Europe/London', '2026-03-29T01:30', null),
        array('UTC', '2026-02-29', null),
        array('UTC', '2026-04-31T12:00', null),
        array('UTC', '2026-07-10T24:45', null),
        array('UTC', '2026-07-10T18:00+25:00', null),
        array('UTC', 'next Wednesday', null),
        array('UTC', '', get_post_time('c', true, $event_id)),
    ) as list($zone, $start, $expected)) {
        update_post_meta($event_id, '_aiseo_event_start', $start);
        $main = (new AISEO_Schema())->generate_schema($event_id, 'event')['main'];
        if (($main['startDate'] ?? null) !== $expected || ($main['@type'] === 'Event') !== ($expected !== null)) {
            throw new RuntimeException('Unexpected event time for ' . $zone . ' ' . $start);
        }
        ++$checks;
    }
} finally {
    remove_filter('pre_option_timezone_string', $site_zone);
    wp_delete_post($event_id, true);
}
WP_CLI::success($checks . ' event timezone checks passed.');

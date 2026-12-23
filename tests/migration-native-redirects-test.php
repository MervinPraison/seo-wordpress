<?php
/**
 * Integration coverage for native database redirect migrations.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options')) {
    WP_CLI::error('Use a disposable WordPress site with an administrator.');
}

require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-native-redirect-migration.php';

global $wpdb;
$items_table = $wpdb->prefix . 'redirection_items';
$groups_table = $wpdb->prefix . 'redirection_groups';
foreach (array($items_table, $groups_table) as $table) {
    if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table) {
        WP_CLI::error('Use a fixture without preexisting Redirection tables.');
    }
}

$original_user = get_current_user_id();
$original_yoast = get_option('wpseo-premium-redirects-base', null);
$original_yoast_settings = get_option('wpseo_redirect', null);
$original_redirection = get_option('redirection_options', null);
$prefix = '/native-redirect-fixture-' . strtolower(wp_generate_password(8, false, false));
$redirects = new AISEO_Redirects();
$native = new AISEO_Native_Redirect_Migration();
$fixture_posts = array();
$failure = '';
$assert = static function ($test, $message) {
    if (!$test) {
        throw new RuntimeException($message);
    }
};
$read = static function ($source) use ($wpdb) {
    return $wpdb->get_row($wpdb->prepare(
        "SELECT * FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s LIMIT 1",
        $source
    ), ARRAY_A);
};
$method = new ReflectionMethod(AISEO_Redirects::class, 'match_imported_request');
if (PHP_VERSION_ID < 80100) {
    $method->setAccessible(true);
}
$match = static function ($source, $request) use ($read, $method) {
    $rule = $read($source);
    return $rule ? $method->invoke(null, $rule, $request) : null;
};

try {
    $assert(is_wp_error($native->run('redirection')), 'Missing native tables must be reported.');
    $assert(is_wp_error($native->run('yoast', 'items:0')), 'Cursors cannot be reused across sources.');
    update_option('wpseo_redirect', array('disable_php_redirect' => 'on'), false);
    $server = $native->run('yoast');
    $assert(is_wp_error($server) && $server->get_error_code() === 'server_redirects', 'A web-server configuration requires explicit review.');
    delete_option('wpseo_redirect');
    wp_set_current_user(0);
    $assert($native->run('yoast')->get_error_code() === 'forbidden', 'Native preview requires a settings capability.');
    wp_set_current_user($original_user);

    $assert(!is_wp_error($redirects->create_redirect($prefix . '-existing', $prefix . '-owned', '307')), 'Seed a Praison-owned rule.');
    $base = array('url' => ltrim($prefix, '/') . '-target', 'type' => 301, 'format' => 'plain');
    $yoast = array(
        array('origin' => ltrim($prefix, '/') . '-old?campaign=summer&edition=one') + $base,
        array('origin' => $prefix . '-existing') + $base,
        array('origin' => '^' . $prefix . '-literal/?$', 'format' => 'regex') + $base,
        array('origin' => '^' . $prefix . '-dynamic/(.*)$', 'url' => $prefix . '/$1', 'format' => 'regex') + $base,
        array('origin' => $prefix . '-gone', 'type' => 410, 'url' => '') + $base,
    );
    for ($index = 0; $index < 47; $index++) {
        $yoast[] = array('origin' => $prefix . '-paged-' . $index) + $base;
    }
    update_option('wpseo-premium-redirects-base', $yoast, false);
    foreach (array('publish', 'private') as $status) {
        $slug = ltrim($prefix, '/') . '-legacy-' . $status;
        $post_id = wp_insert_post(array('post_title' => $slug, 'post_name' => $slug, 'post_status' => $status), true);
        $assert(!is_wp_error($post_id), 'Create a legacy Yoast post fixture.');
        $fixture_posts[] = $post_id;
        update_post_meta($post_id, '_yoast_wpseo_redirect', ltrim($prefix, '/') . '-legacy-target');
    }

    $preview = $native->run('yoast');
    $assert(is_array($preview) && $preview['ready'] === 48 && $preview['preserved'] === 1
        && $preview['review'] === 1 && $preview['next_cursor'] === 'option:50'
        && !$read($prefix . '-old'), 'Yoast preview is bounded and distinguishes changes, conflicts and dynamic regex.');
    $with_overlap = $yoast;
    $with_overlap[51]['origin'] = $prefix . '-old?different=1';
    update_option('wpseo-premium-redirects-base', $with_overlap, false);
    $overlap = $native->run('yoast');
    $assert($overlap['review'] === 2 && $overlap['rows'][0]['status'] === 'review',
        'Yoast query variants with the same base path are reported even across batch boundaries.');
    $modified = $yoast;
    $modified[0]['url'] = $prefix . '-later';
    update_option('wpseo-premium-redirects-base', $modified, false);
    $stale = $native->run('yoast', '', true, $preview['fingerprint']);
    $assert(is_wp_error($stale) && $stale->get_error_code() === 'stale_preview' && !$read($prefix . '-old'),
        'A changed source invalidates the reviewed batch before any writes.');
    update_option('wpseo-premium-redirects-base', $yoast, false);
    $apply = $native->run('yoast', '', true, $preview['fingerprint']);
    $assert($apply['imported'] === $preview['ready'] && $apply['next_cursor'] === $preview['next_cursor']
        && get_option('wpseo-premium-redirects-base') === $yoast
        && $read($prefix . '-existing')['target_url'] === $prefix . '-owned', 'Apply preserves both existing rules and source options.');
    $assert($match($prefix . '-old', $prefix . '-old?campaign=summer&edition=one')['target_url'] === $prefix . '-target/'
        && !$match($prefix . '-old', $prefix . '-old?edition=one&campaign=summer')
        && !$match($prefix . '-old', $prefix . '-old/?campaign=summer&edition=one')
        && !$match($prefix . '-old', $prefix . '-old'),
        'A Yoast query rule retains exact query order and preserves slash placement within the URI.');
    $assert($match($prefix . '-literal', $prefix . '-literal/') && !$match($prefix . '-literal', $prefix . '-literal?q=1')
        && (int) $read($prefix . '-gone')['redirect_type'] === 410, 'Import static anchored regex and HTTP 410 with original matching.');
    $second = $native->run('yoast', $apply['next_cursor'], true);
    $assert($second['imported'] === 2 && $second['next_cursor'] === 'posts:0', 'Resume option rows, then switch to legacy posts.');
    $legacy = $native->run('yoast', $second['next_cursor'], true);
    $assert($legacy['imported'] === 1 && $legacy['next_cursor'] === null
        && $read($prefix . '-legacy-publish')['target_url'] === $prefix . '-legacy-target/'
        && !$read($prefix . '-legacy-private') && metadata_exists('post', $fixture_posts[0], '_yoast_wpseo_redirect'),
        'Import legacy public slug rules without touching private source records.');
    $assert($native->run('yoast')['preserved'] === 49, 'A repeated preview finds already imported options without changing them.');

    $charset = $wpdb->get_charset_collate();
    $assert($wpdb->query("CREATE TABLE $groups_table (
        id int unsigned NOT NULL PRIMARY KEY, status varchar(12) NOT NULL, module_id int unsigned NOT NULL
    ) $charset") !== false, 'Create the Redirection group fixture.');
    $assert($wpdb->query("CREATE TABLE $items_table (
        id int unsigned NOT NULL AUTO_INCREMENT PRIMARY KEY, url text NOT NULL, match_url varchar(500) DEFAULT NULL,
        match_data text, regex int unsigned DEFAULT 0, status varchar(12) NOT NULL, group_id int unsigned NOT NULL,
        position int unsigned DEFAULT 100,
        action_type varchar(20) NOT NULL, action_code int unsigned NOT NULL, action_data text,
        match_type varchar(20) NOT NULL, KEY match_url (match_url(191))
    ) $charset") !== false, 'Create the Redirection item fixture.');
    foreach (array(array(1, 'enabled', 1), array(2, 'disabled', 1), array(3, 'enabled', 2)) as $group) {
        $wpdb->insert($groups_table, array_combine(array('id', 'status', 'module_id'), $group));
    }
    update_option('redirection_options', array('flag_case' => true, 'flag_trailing' => true, 'flag_query' => 'exact'), false);
    $base = array(
        'match_data' => wp_json_encode(array('source' => array('flag_query' => 'exact'))),
        'regex' => 0, 'status' => 'enabled', 'group_id' => 1,
        'action_type' => 'url', 'action_code' => 302, 'action_data' => $prefix . '-landing', 'match_type' => 'url',
    );
    $source_rows = array(
        array('url' => $prefix . '-filter?topic=books&mode=compact', 'match_url' => $prefix . '-filter'),
        array('url' => $prefix . '-ignore?topic=books', 'match_url' => $prefix . '-ignore',
            'match_data' => wp_json_encode(array('source' => array('flag_query' => 'ignore')))),
        array('url' => $prefix . '-disabled', 'match_url' => $prefix . '-disabled', 'status' => 'disabled'),
        array('url' => $prefix . '-conditional', 'match_url' => $prefix . '-conditional', 'match_type' => 'referrer'),
        array('url' => $prefix . '-disabled-group', 'match_url' => $prefix . '-disabled-group', 'group_id' => 2),
        array('url' => $prefix . '-server-group', 'match_url' => $prefix . '-server-group', 'group_id' => 3),
        array('url' => $prefix . '-overlap?key=1', 'match_url' => $prefix . '-overlap'),
        array('url' => $prefix . '-overlap?key=2', 'match_url' => $prefix . '-overlap'),
        array('url' => '^' . $prefix . '-rregex/?$', 'match_url' => 'regex', 'regex' => 1),
    );
    foreach ($source_rows as $rule) {
        $assert($wpdb->insert($items_table, $rule + $base) === 1, 'Seed a native Redirection rule.');
    }
    $preview = $native->run('redirection');
    $assert(is_array($preview) && $preview['ready'] === 3 && $preview['review'] === 6 && $preview['next_cursor'] === null
        && !$read($prefix . '-filter'), 'Native preview reports overlaps, disabled rules, server groups and conditional rules.');
    $applied = $native->run('redirection', '', true, $preview['fingerprint']);
    $assert($applied['imported'] === 3 && (int) $wpdb->get_var("SELECT COUNT(*) FROM $items_table") === count($source_rows),
        'Native apply writes the same three rules without changing the Redirection table.');
    $assert($match($prefix . '-filter', strtoupper($prefix . '-filter') . '/?MODE=COMPACT&topic=books')
        && !$match($prefix . '-filter', $prefix . '-filter?mode=compact&topic=books&extra=1')
        && !$match($prefix . '-filter', $prefix . '-filter?mode=compact')
        && $match($prefix . '-ignore', $prefix . '-ignore?topic=books&extra=1')
        && !$match($prefix . '-ignore', $prefix . '-ignore?extra=1')
        && $match($prefix . '-rregex', $prefix . '-rregex/'), 'Native Redirection preserves flags, simple source queries, and literal regex.');
    $assert($native->run('redirection')['preserved'] === 3, 'Repeated Redirection migration preserves all existing destinations.');

    $wpdb->insert($items_table, array('url' => '^' . $prefix . '-later/(.*)$', 'match_url' => 'regex',
        'regex' => 1, 'position' => 0, 'action_data' => $prefix . '/$1') + $base);
    $wpdb->insert($items_table, array('url' => $prefix . '-later/item', 'match_url' => $prefix . '-later/item') + $base);
    $priority_report = $native->run('redirection');
    $priority = array_column($priority_report['rows'], 'status', 'source');
    $assert($priority[$prefix . '-later/item'] === 'review' && !$read($prefix . '-later/item'),
        'A previously evaluated vendor regular expression cannot be silently superseded by a plain rule.');

    $csv = $redirects->export_redirects();
    $saved = $read($prefix . '-filter')['source_match'];
    $assert($redirects->delete_redirect((int) $read($prefix . '-filter')['id']), 'Remove a saved query fixture for round-trip testing.');
    $restored = $redirects->import_redirect_file($csv);
    $assert($restored['imported'] === 1 && $read($prefix . '-filter')['source_match'] === $saved, 'Praison CSV preserves native query constraints.');
} catch (Throwable $error) {
    $failure = $error->getMessage();
} finally {
    wp_set_current_user($original_user);
    foreach (array('wpseo-premium-redirects-base' => $original_yoast, 'wpseo_redirect' => $original_yoast_settings, 'redirection_options' => $original_redirection) as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
    foreach ($fixture_posts as $post_id) {
        wp_delete_post($post_id, true);
    }
    foreach ($redirects->get_redirects(array('search' => $prefix, 'limit' => 100))['redirects'] as $rule) {
        $redirects->delete_redirect((int) $rule['id']);
    }
    $wpdb->query("DROP TABLE IF EXISTS $items_table");
    $wpdb->query("DROP TABLE IF EXISTS $groups_table");
}

if ($failure) {
    WP_CLI::error($failure);
}
WP_CLI::success('Native redirect migration preserves exact behavior, existing rules, and source data across preview and apply.');

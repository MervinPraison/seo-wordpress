<?php
/**
 * Exercise the public migration CLI commands and REST contract on a disposable site.
 *
 * Run with wp --user=admin eval-file tests/migration-entrypoints-test.php.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('manage_options')) {
    WP_CLI::error('Use a disposable WordPress site with an administrator.');
}

$admin = get_current_user_id();
$type = 'aicli_' . strtolower(wp_generate_password(8, false, false));
$fixture_ids = array();
$checks = 0;
$check = static function ($condition, $message) use (&$checks) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    $checks++;
    WP_CLI::log('PASS ' . $message);
};
$run_cli = static function ($command) {
    return WP_CLI::runcommand('aiseo ' . $command, array('launch' => false, 'return' => 'all', 'exit_error' => false));
};
$rest_post = static function ($params) {
    $request = new WP_REST_Request('POST', '/aiseo/v1/import/metadata/yoast');
    $request->set_body_params($params);
    return rest_do_request($request);
};

try {
    register_post_type($type, array('public' => true));
    foreach (array('publish', 'publish', 'draft') as $index => $status) {
        $id = wp_insert_post(array(
            'post_title' => 'Fixture ' . $index,
            'post_type' => $type,
            'post_status' => $status,
        ), true);
        if (is_wp_error($id)) {
            throw new RuntimeException($id->get_error_message());
        }
        $fixture_ids[] = $id;
        update_post_meta($id, '_yoast_wpseo_title', 'Migrated fixture ' . $index);
        update_post_meta($id, '_yoast_wpseo_metadesc', 'Migrated description ' . $index);
        update_post_meta($id, 'rank_math_title', '%title%');
    }

    wp_set_current_user(0);
    $result = $run_cli('import metadata yoast --dry-run --post-type=' . $type);
    $check($result->return_code !== 0 && strpos($result->stderr, '--user=') !== false, 'CLI import without a WordPress actor fails before migration.');
    $detect = new WP_REST_Request('GET', '/aiseo/v1/import/sources');
    $check(rest_do_request($detect)->get_status() === 401, 'REST preflight requires authentication.');
    wp_set_current_user($admin);

    $hook = 'wpseo_' . $type;
    $callback_called = false;
    $callback = static function ($value) use (&$callback_called) {
        $callback_called = true;
        return $value;
    };
    add_filter($hook, $callback);
    try {
        $result = $run_cli('migrate preflight --source=yoast --format=json');
        $preflight = json_decode($result->stdout, true);
        $sources = $preflight['sources'] ?? array();
        $check($result->return_code === 0 && ($sources[0]['source'] ?? '') === 'yoast'
            && $sources[0]['posts'] >= 3, 'CLI preflight returns source counts as JSON.');
        $hooks = array_column($preflight['compatibility_hooks'], null, 'hook');
        $check(isset($hooks[$hook]) && !$callback_called, 'CLI preflight inventories registered callbacks without invoking them.');
        $result = $run_cli('migrate preflight --source=rankmath --format=json');
        $preflight = json_decode($result->stdout, true);
        $check($result->return_code === 0 && !in_array($hook, array_column($preflight['compatibility_hooks'], 'hook'), true),
            'CLI preflight scopes callback detection to the requested source.');
    } finally {
        remove_filter($hook, $callback);
    }
    $response = rest_do_request($detect);
    $check($response->get_status() === 200 && $response->get_data()['data']['yoast'] >= 3, 'REST preflight returns source counts.');

    $result = $run_cli('import metadata yoast --dry-run --limit=-1 --post-type=' . $type . ' --format=json');
    $report = json_decode($result->stdout, true);
    $check($result->return_code === 0 && ($report['count'] ?? null) === 3 && $report['dry_run'], 'Explicit CLI limit -1 processes all source posts.');
    $result = $run_cli('import metadata yoast --dry-run --limit=0 --post-type=' . $type);
    $check($result->return_code !== 0 && strpos($result->stderr, '--limit') !== false, 'Invalid CLI limits fail with an option error.');

    $verification_option = AISEO_Webmaster::OPTION_GOOGLE;
    $saved_provider = get_option('wpseo', false);
    $saved_verification = get_option($verification_option, false);
    $deny_global_scope = static function ($caps) {
        $caps['manage_options'] = false;
        $caps['aiseo_manage_settings'] = true;
        return $caps;
    };
    try {
        update_option('wpseo', array('googleverify' => 'Local-Verification-Fixture'));
        delete_option($verification_option);
        $result = $run_cli('migrate run yoast --skip-posts --include-settings --format=json');
        $report = json_decode($result->stdout, true);
        $check($result->return_code === 0 && ($report['settings'] ?? null) === 1 && $report['count'] === 0
            && get_option($verification_option, false) === false && strpos($result->stdout, 'Local-Verification-Fixture') === false,
            'CLI previews the opt-in verification settings scope without persisting or printing the saved token.');
        add_filter('user_has_cap', $deny_global_scope);
        $response = $rest_post(array('skip_posts' => true, 'include_settings' => true, 'dry_run' => false));
        $check($response->get_status() === 403 && get_option($verification_option, false) === false,
            'Delegated REST settings access cannot apply site-wide migration scopes.');
    } finally {
        remove_filter('user_has_cap', $deny_global_scope);
        if ($saved_provider === false) {
            delete_option('wpseo');
        } else {
            update_option('wpseo', $saved_provider);
        }
        if ($saved_verification !== false) {
            update_option($verification_option, $saved_verification);
        }
    }

    $scope = array('post_type' => $type, 'published_only' => true, 'only_fields' => array('meta_title'), 'batch_size' => 1);
    $response = $rest_post($scope);
    $report = $response->get_data()['data'] ?? array();
    $check($response->get_status() === 200 && $report['dry_run'] && $report['count'] === 1 && $report['has_more']
        && $report['next_after_id'] === $fixture_ids[0] && !metadata_exists('post', $fixture_ids[0], '_aiseo_meta_title'),
        'REST migration previews the first batch without writing.');
    $response = $rest_post($scope + array('after_id' => $report['next_after_id'], 'dry_run' => false));
    $report = $response->get_data()['data'] ?? array();
    $check($response->get_status() === 200 && !$report['dry_run'] && !$report['has_more']
        && get_post_meta($fixture_ids[1], '_aiseo_meta_title', true) === 'Migrated fixture 1'
        && !metadata_exists('post', $fixture_ids[1], '_aiseo_meta_description')
        && !metadata_exists('post', $fixture_ids[2], '_aiseo_meta_title'),
        'REST cursor apply honors field and status scope.');
    $check($rest_post(array('batch_size' => 251))->get_status() === 400
        && $rest_post(array('after_id' => 1))->get_status() === 400
        && $rest_post(array('only_fields' => array('not_a_mapped_field')))->get_status() === 400,
        'REST rejects out-of-bounds or unsupported migration input.');

    $scope = ' --post-type=' . $type . ' --only-fields=meta_title --published-only --batch-size=1 --format=json';
    $result = $run_cli('migrate run yoast' . $scope);
    $report = json_decode($result->stdout, true);
    $check($result->return_code === 0 && $report['dry_run'] && $report['has_more']
        && !metadata_exists('post', $fixture_ids[0], '_aiseo_meta_title'), 'CLI migrate run defaults to a bounded dry run.');
    $result = $run_cli('migrate run yoast --apply' . $scope);
    $report = json_decode($result->stdout, true);
    $check($result->return_code === 0 && !$report['dry_run']
        && get_post_meta($fixture_ids[0], '_aiseo_meta_title', true) === 'Migrated fixture 0', 'Explicit CLI apply writes the selected title.');

    update_post_meta($fixture_ids[1], '_aiseo_meta_description', 'Retained local text');
    $result = $run_cli('migrate verify yoast --published-only --format=json --post-type=' . $type);
    $verification = json_decode($result->stdout, true);
    $check($result->return_code === 0 && array_intersect_assoc(
            array('matching' => 2, 'missing' => 1, 'different' => 1),
            $verification['totals'] ?? array()
        ) === array('matching' => 2, 'missing' => 1, 'different' => 1)
        && get_post_meta($fixture_ids[1], '_aiseo_meta_description', true) === 'Retained local text'
        && !metadata_exists('post', $fixture_ids[0], '_aiseo_meta_description')
        && strpos($result->stdout, 'Retained local text') === false,
        'CLI metadata verification reports parity and gaps without writing or exposing metadata values.');

    $result = $run_cli('import rankmath --limit=-1 --overwrite --post-type=' . $type);
    $check($result->return_code === 0 && get_post_meta($fixture_ids[2], '_aiseo_meta_title', true) === 'Fixture 2',
        'Legacy CLI source command reads all statuses and expands source templates through the shared migration engine.');

    $result = $run_cli('export json --post-type=' . $type);
    $export = json_decode($result->stdout, true);
    $check($result->return_code === 0 && ($export['post_count'] ?? null) === 3, 'CLI JSON export emits parseable backup data on stdout.');
    $export_command = 'export json --post-type=' . $type . ' --batch-size=2';
    $result = $run_cli($export_command);
    $export = json_decode($result->stdout, true);
    $check($result->return_code === 0 && $export['has_more'] && $export['next_after_id'] === $fixture_ids[1]
        && array_column($export['posts'], 'post_id') === array_slice($fixture_ids, 0, 2),
        'Paginated CLI export writes the first ordered JSON backup part.');
    $result = $run_cli($export_command . ' --after-id=' . $export['next_after_id']);
    $export = json_decode($result->stdout, true);
    $check($result->return_code === 0 && !$export['has_more']
        && array_column($export['posts'], 'post_id') === array($fixture_ids[2]),
        'Paginated CLI export resumes without overlap and keeps editable drafts.');
    $result = $run_cli('export json --post-type=' . $type . ' --after-id=1');
    $check($result->return_code !== 0, 'Export requires a batch size when using a cursor.');
    $existing = wp_tempnam('aiseo-existing-part.json');
    try {
        file_put_contents($existing, 'previous backup');
        $result = $run_cli($export_command . ' --output=' . escapeshellarg($existing));
        $check($result->return_code !== 0 && file_get_contents($existing) === 'previous backup',
            'A new backup part cannot overwrite an existing file.');
    } finally {
        wp_delete_file($existing);
    }

    $result = $run_cli('export csv --post-type=' . $type);
    $check($result->return_code === 0 && strpos($result->stdout, 'Post ID,Post Title,Post Type,') === 0, 'CLI CSV starts with the data header.');

    $result = $run_cli('report unified ' . $fixture_ids[0] . ' --format=json');
    $report = json_decode($result->stdout, true);
    $check($result->return_code === 0 && ($report['post_id'] ?? null) === $fixture_ids[0], 'Registered CLI report returns valid JSON for an editable post.');
    $result = $run_cli('report history ' . $fixture_ids[0] . ' --format=json');
    $check($result->return_code === 0 && is_array(json_decode($result->stdout, true)), 'CLI report history emits JSON even when empty.');
    wp_set_current_user(0);
    $result = $run_cli('report history ' . $fixture_ids[0] . ' --format=json');
    $check($result->return_code !== 0 && strpos($result->stderr, '--user=') !== false, 'CLI report history checks post access.');
} finally {
    wp_set_current_user($admin);
    foreach ($fixture_ids as $id) {
        wp_delete_post($id, true);
    }
    unregister_post_type($type);
}
WP_CLI::success($checks . ' migration entry point checks passed.');

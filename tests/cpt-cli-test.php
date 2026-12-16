<?php
/** Run as an administrator with wp eval-file on a disposable site. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$editor = get_current_user_id();
$type = 'qa_cpt_' . strtolower(wp_generate_password(8, false, false));
$checks = 0;
$check = static function ($ok, $message) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$run = static function ($command) {
    return WP_CLI::runcommand('aiseo cpt ' . $command, array('launch' => false, 'return' => 'all', 'exit_error' => false));
};
$deny_type = static function ($caps) {
    $caps['edit_posts'] = false;
    return $caps;
};
$file = wp_tempnam('aiseo-cpt-test.csv');
$check((bool) $file, 'Create the temporary export file.');
$post_id = 0;
try {
    register_post_type($type, array('public' => true, 'map_meta_cap' => true));
    $post_id = wp_insert_post(array('post_title' => 'CPT fixture', 'post_type' => $type, 'post_status' => 'publish'));
    $check($post_id > 0, 'Create the published fixture.');
    file_put_contents($file, 'keep existing export');
    $destination = ' --output=' . escapeshellarg($file);
    foreach (array(0, $editor) as $user_id) {
        wp_set_current_user($user_id);
        if ($user_id) {
            add_filter('user_has_cap', $deny_type);
        }
        foreach (array("posts $type", "export $type" . $destination, "bulk-generate $type") as $command) {
            $result = $run($command);
            $check($result->return_code !== 0 && strpos($result->stderr, '--user=') !== false, 'Demand a valid editor for ' . $command);
        }
        $check(file_get_contents($file) === 'keep existing export', 'Denial must preserve a previous export.');
    }
    remove_filter('user_has_cap', $deny_type);
    $result = $run("posts $type --format=json");
    $rows = json_decode($result->stdout, true);
    $check($result->return_code === 0 && ($rows[0]['ID'] ?? null) === $post_id, 'List rows as parseable JSON.');
    $result = $run("export $type --format=json");
    $export = json_decode($result->stdout, true);
    $check($result->return_code === 0 && ($export['total_posts'] ?? 0) === 1 && $export['posts'][0]['ID'] === $post_id, 'Preserve the JSON export contract.');
    $result = $run("export $type --format=csv" . $destination);
    $check($result->return_code === 0 && strpos(file_get_contents($file), 'CPT fixture') !== false, 'Export an editable post to CSV.');
} finally {
    remove_filter('user_has_cap', $deny_type);
    wp_set_current_user($editor);
    if ($post_id) {
        wp_delete_post($post_id, true);
    }
    unregister_post_type($type);
    wp_delete_file($file);
}
WP_CLI::success($checks . ' custom post type CLI checks passed.');

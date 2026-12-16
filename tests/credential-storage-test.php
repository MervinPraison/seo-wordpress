<?php
/** Run via wp eval-file on a disposable WordPress install. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$check = static function ($ok, $message) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$dummy = 'qa-only-' . wp_generate_password(24, false);
$a = AISEO_Helpers::encrypt_api_key($dummy);
$b = AISEO_Helpers::encrypt_api_key($dummy);
$check(strpos($a, 'aiseo:v2:') === 0 && strpos($a, $dummy) === false, 'New credentials must be encrypted.');
$check($a !== $b && AISEO_Helpers::decrypt_api_key($b, false) === $dummy, 'Each save uses a new nonce.');
$check(AISEO_Helpers::decrypt_api_key($dummy) === $dummy && AISEO_Helpers::decrypt_api_key($dummy, false) === '', 'Only legacy readers accept plaintext.');
$check(AISEO_Helpers::encrypt_api_key(array()) === '' && !AISEO_Helpers::save_api_key(array()), 'Reject invalid input.');
$payload = base64_decode(substr($a, 9), true);
foreach (array(0, 12, 28, strlen($payload) - 1) as $offset) {
    $changed = $payload;
    $changed[$offset] = chr(ord($changed[$offset]) ^ 1);
    $check(AISEO_Helpers::decrypt_api_key('aiseo:v2:' . base64_encode($changed)) === '', 'Reject modified data.');
}
foreach (array('aiseo:v3:invalid', 'aiseo:v2:', 'aiseo:v2:?', substr($a, 0, -5), array(), null) as $bad) {
    $check(AISEO_Helpers::decrypt_api_key($bad) === '', 'Reject malformed or unsupported credential.');
}
if (!defined('AISEO_ENCRYPTION_KEY')) {
    $missing = static function () { return ''; };
    $previous = get_option('aiseo_openai_api_key');
    add_filter('pre_option_aiseo_encryption_key', $missing);
    try {
        $check(AISEO_Helpers::decrypt_api_key($a) === '', 'Do not expose ciphertext if the secret disappears.');
        $check(!AISEO_Helpers::save_api_key($dummy) && get_option('aiseo_openai_api_key') === $previous, 'Preserve the stored key on encryption failure.');
    } finally {
        remove_filter('pre_option_aiseo_encryption_key', $missing);
    }
    $wrong = static function () { return 'different-site-key'; };
    add_filter('pre_option_aiseo_encryption_key', $wrong);
    try {
        $check(AISEO_Helpers::decrypt_api_key($a) === '', 'Reject a different key.');
    } finally {
        remove_filter('pre_option_aiseo_encryption_key', $wrong);
    }
}
$mock = static function ($response, $args) use ($check) {
    $check($args['timeout'] === 15 && $args['limit_response_size'] === 17 && !$args['redirection'], 'Bound size, redirects and timeout.');
    return array('headers' => array(), 'body' => str_repeat('a', 17), 'response' => array('code' => 200));
};
add_filter('pre_http_request', $mock, 1, 2);
try {
    $result = AISEO_Helpers::get_public_http_page('https://1.1.1.1/', array('timeout' => 500, 'limit_response_size' => 16));
    $check(is_wp_error($result) && $result->get_error_code() === 'response_too_large', 'Never analyze a truncated page.');
} finally {
    remove_filter('pre_http_request', $mock, 1);
}
WP_CLI::success($checks . ' credential and HTTP safety checks passed.');

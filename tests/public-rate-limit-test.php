<?php
/**
 * Run with wp eval-file --user=<administrator> on a disposable site.
 * Set AISEO_API_HTTP=1 for local HTTP assertions.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('manage_options')) {
    WP_CLI::error('Use an administrator on a disposable WordPress site.');
}
global $wpdb;
$checks = 0;
$assert = static function ($ok, $message) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    ++$checks;
};
$bucket = new ReflectionMethod('AISEO_Public_Rate_Limit', 'bucket');
if (PHP_VERSION_ID < 80100) {
    $bucket->setAccessible(true);
}
$start = 1800000000;
$ip = '192.0.2.49';
$key = $bucket->invoke(null, $ip, $start);
$assert(preg_match('/^aiseo_public_quota_[a-f0-9]{3}$/D', $key), 'Fixed-size anonymous namespace');
$assert($bucket->invoke(null, '::ffff:192.0.2.49', $start) === $key, 'IPv4-mapped equivalent');
$assert($bucket->invoke(null, '2001:db8::1', $start) === $bucket->invoke(null, '2001:db8::abcd', $start), 'IPv6 /64');
$assert($bucket->invoke(null, 'invalid', $start) === $bucket->invoke(null, '', $start), 'Invalid addresses share capacity');
$saved = array();
$clear = static function ($name) use (&$saved, $wpdb) {
    if (!array_key_exists($name, $saved)) {
        $saved[$name] = $wpdb->get_row($wpdb->prepare("SELECT option_name, option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $name), ARRAY_A);
    }
    $wpdb->delete($wpdb->options, array('option_name' => $name));
};
$clear($key);
$clear($bucket->invoke(null, $ip, $start + 60));
$options = array();
try {
    for ($i = 1; $i <= 60; $i++) {
        $state = AISEO_Public_Rate_Limit::consume($ip, $start + 7);
        $assert($state['status'] === 200 && $state['remaining'] === 60 - $i, 'Admission ' . $i);
    }
    $headers = AISEO_Public_Rate_Limit::headers($state);
    $assert(!isset($headers['Retry-After']) && $headers['RateLimit'] === 'public;a=0;w=53', 'Last success');
    $state = AISEO_Public_Rate_Limit::consume('::ffff:192.0.2.49', $start + 59);
    $headers = AISEO_Public_Rate_Limit::headers($state);
    $assert($state['status'] === 429 && $headers['Retry-After'] === 1 && $headers['X-RateLimit-Reset'] === $start + 60, 'Accurate retry delay');
    $row = $wpdb->get_row($wpdb->prepare("SELECT option_value, autoload FROM {$wpdb->options} WHERE option_name = %s", $key));
    $assert($row->autoload === 'no' && (string) $row->option_value === (string) ($start + 60), 'No IP persisted or autoloaded');
    $state = AISEO_Public_Rate_Limit::consume($ip, $start + 60);
    $assert($state['status'] === 200 && $state['remaining'] === 59 && $state['wait'] === 60, 'Fresh window');
    $original_db = $wpdb;
    $wpdb = new class {
        public $options = 'test_options';
        public function prepare($query, ...$args) {
            return $query;
        }
        public function query($query) {
            return false;
        }
    };
    try {
        $state = AISEO_Public_Rate_Limit::consume($ip, $start + 60);
        $assert($state['status'] === 503 && AISEO_Public_Rate_Limit::headers($state) === array('Retry-After' => 60), 'Unavailable storage');
    } finally {
        $wpdb = $original_db;
    }

    if (getenv('AISEO_API_HTTP') === '1') {
        $assert(wp_parse_url(home_url('/'), PHP_URL_HOST) === '127.0.0.1', 'HTTP tests require IPv4 loopback');
        foreach (array('aiseo_agent_settings', 'blog_public') as $name) {
            $options[$name] = get_option($name, null);
        }
        update_option('blog_public', '1');
        update_option('aiseo_agent_settings', array('public_api' => '1'));
        if (time() % 60 > 54) {
            sleep(60 - time() % 60);
        }
        $window = intdiv(time(), 60) * 60;
        $local = $bucket->invoke(null, '127.0.0.1', $window);
        $clear($local);
        $response = wp_remote_get(home_url(AISEO_Public_API::ROOT));
        $assert(wp_remote_retrieve_response_code($response) === 200 && wp_remote_retrieve_header($response, 'ratelimit-policy') === 'public;q=60;w=60'
            && (int) wp_remote_retrieve_header($response, 'x-ratelimit-remaining') === 59, 'HTTP quota advertisement');
        for ($n = 1; $n < 60; ++$n) {
            AISEO_Public_Rate_Limit::consume('127.0.0.1', $window);
        }
        $response = wp_remote_get(home_url(AISEO_Public_API::ROOT . 'posts'), array('headers' => array('X-Forwarded-For' => '192.0.2.1')));
        $assert(wp_remote_retrieve_response_code($response) === 429 && (int) wp_remote_retrieve_header($response, 'retry-after') > 0
            && json_decode(wp_remote_retrieve_body($response), true)['code'] === 'rate_limited', 'REST throttle ignores forwarding headers');
        $response = wp_remote_post(home_url(AISEO_Public_API::MCP), array(
            'headers' => array('Content-Type' => 'application/json', 'Accept' => 'application/json, text/event-stream'),
            'body' => '{"jsonrpc":"2.0","method":"tools/list","id":1}',
        ));
        $assert(wp_remote_retrieve_response_code($response) === 429 && (int) wp_remote_retrieve_header($response, 'retry-after') > 0
            && json_decode(wp_remote_retrieve_body($response), true)['error']['code'] === -32029, 'MCP shares the same quota');
        $assert(wp_remote_retrieve_response_code(wp_remote_get(home_url(AISEO_Public_API::SPEC))) === 200, 'Specification stays available');
    }
} finally {
    foreach ($saved as $name => $row) {
        $wpdb->delete($wpdb->options, array('option_name' => $name));
        if ($row) {
            $wpdb->insert($wpdb->options, $row);
        }
    }
    foreach ($options as $name => $value) {
        if ($value === null) {
            delete_option($name);
        } else {
            update_option($name, $value);
        }
    }
}
WP_CLI::success($checks . ' public rate-limit assertions passed.');

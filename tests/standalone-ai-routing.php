<?php
/**
 * Offline connector routing checks included by the standalone suite.
 * Core exposes its documented prompt methods through __call().
 */

if (!defined('ABSPATH') || PHP_SAPI !== 'cli') {
    exit;
}

class WP_Error {
    private $code;

    public function __construct($code, $message) {
        $this->code = $code;
    }

    public function get_error_code() {
        return $this->code;
    }
}

class WP_AI_Client_Prompt_Builder {
    public static $enabled = true;
    public static $file_supported = true;
    public static $json_supported = true;
    public static $result = 'generated';
    public static $requests = array();
    private $mode = 'text';

    public function __call($name, $args) {
        switch ($name) {
            case 'with_file':
                $this->mode = 'file';
                return $this;
            case 'as_json_response':
                $this->mode = 'json';
                return $this;
            case 'using_system_instruction':
            case 'using_max_tokens':
            case 'using_temperature':
                return $this;
            case 'is_supported_for_text_generation':
                return self::$enabled && ($this->mode !== 'file' || self::$file_supported)
                    && ($this->mode !== 'json' || self::$json_supported);
            case 'generate_text':
                self::$requests[] = $this->mode;
                return self::$result;
        }
        throw new LogicException('Unexpected connector method ' . $name);
    }
}

function wp_ai_client_prompt($prompt) { return new WP_AI_Client_Prompt_Builder(); }
function wp_supports_ai() { return get_option('test_supports_ai', true); }
function is_wp_error($result) { return $result instanceof WP_Error; }
function wp_upload_dir() { return array('baseurl' => 'https://example.org/uploads'); }
function wp_http_validate_url($url) { return filter_var($url, FILTER_VALIDATE_URL); }
function wp_json_encode($data) { return json_encode($data); }
function current_time($format) { return '2026-01-01 00:00:00'; }

require_once dirname(__DIR__) . '/includes/class-aiseo-wp-ai.php';
require_once dirname(__DIR__) . '/includes/class-aiseo-helpers.php';
require_once dirname(__DIR__) . '/includes/class-aiseo-api.php';

$api = new AISEO_API();
$image_url = 'https://images.example.org/image.jpg';
test_result('Magic-method connector is ready', AISEO_WP_AI::is_ready());
test_result('Connection test works with only a connector', $api->check_api_key() === true);
test_result('Text generation uses the connector', $api->make_request('test') === 'generated');

WP_AI_Client_Prompt_Builder::$result = '{"title":"test"}';
foreach (array(true, false) as $json_mode) {
    WP_AI_Client_Prompt_Builder::$requests = array();
    WP_AI_Client_Prompt_Builder::$json_supported = $json_mode;
    $response = $api->make_structured_request('test', array('required' => array('title')));
    $expected_mode = $json_mode ? 'json' : 'text';
    test_result('Structured generation uses connector ' . $expected_mode, $response === array('title' => 'test')
        && WP_AI_Client_Prompt_Builder::$requests === array($expected_mode));
}

WP_AI_Client_Prompt_Builder::$result = 'Alt text';
foreach (array(true, false) as $file_mode) {
    WP_AI_Client_Prompt_Builder::$requests = array();
    WP_AI_Client_Prompt_Builder::$file_supported = $file_mode;
    $response = $api->make_vision_request($image_url, 'describe');
    $expected_mode = $file_mode ? 'file' : 'text';
    test_result('Image generation uses connector ' . $expected_mode, $response === 'Alt text'
        && WP_AI_Client_Prompt_Builder::$requests === array($expected_mode));
}

WP_AI_Client_Prompt_Builder::$file_supported = true;
WP_AI_Client_Prompt_Builder::$requests = array();
$failure = new WP_Error('provider_timeout', 'Provider timed out.');
WP_AI_Client_Prompt_Builder::$result = $failure;
test_result('Image provider errors survive without a second request', $api->make_vision_request($image_url, 'test') === $failure
    && WP_AI_Client_Prompt_Builder::$requests === array('file'));
WP_AI_Client_Prompt_Builder::$result = '';
$response = $api->make_vision_request($image_url, 'test');
test_result('Empty image response reports a generation failure', is_wp_error($response) && $response->get_error_code() === 'aiseo_core_ai_empty');

WP_AI_Client_Prompt_Builder::$enabled = false;
AISEO_WP_AI::reset_cache();
test_result('An unconfigured core builder reports unavailable', !AISEO_WP_AI::is_ready());

update_option('test_supports_ai', false);
WP_AI_Client_Prompt_Builder::$requests = array();
foreach (array($api->make_request('test'), $api->make_structured_request('test', array()), $api->make_vision_request($image_url, 'test')) as $i => $response) {
    test_result('Disabled AI blocks ' . array('text', 'structured', 'image')[$i], is_wp_error($response)
        && $response->get_error_code() === 'aiseo_ai_disabled' && !WP_AI_Client_Prompt_Builder::$requests);
}

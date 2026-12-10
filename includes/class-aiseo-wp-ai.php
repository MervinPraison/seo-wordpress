<?php
/**
 * WordPress 7.0 AI Client and official AI plugin SEO hooks.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_WP_AI {

    /**
     * Per-request memoized result for is_ready().
     *
     * @var bool|null
     */
    private static $ready_cache = null;

    /**
     * Hook the official AI plugin and expose helper status.
     */
    public function init() {
        add_filter('wpai_meta_description_seo_plugins', array($this, 'register_meta_description_plugin'));
    }

    /**
     * Reset the per-request readiness cache (useful in tests or after connector changes).
     */
    public static function reset_cache() {
        self::$ready_cache = null;
    }

    /**
     * Admin URL for WordPress 7.0+ Connectors settings screen when available.
     *
     * @return string Connectors settings URL, or empty string on older WordPress versions.
     */
    public static function connectors_url() {
        if (function_exists('wp_ai_client_prompt') || (defined('ABSPATH') && file_exists(ABSPATH . 'wp-admin/options-connectors.php'))) {
            return admin_url('options-connectors.php');
        }
        return '';
    }

    /**
     * WordPress 7.0+ AI Client with at least one working text connector.
     *
     * @return bool
     */
    public static function is_ready() {
        if (self::$ready_cache !== null) {
            return self::$ready_cache;
        }
        if (!function_exists('wp_ai_client_prompt') || !class_exists('WP_AI_Client_Prompt_Builder')) {
            self::$ready_cache = false;
            return false;
        }
        $builder = wp_ai_client_prompt('Praison AI SEO');
        if (!is_object($builder) || !method_exists($builder, 'is_supported_for_text_generation')) {
            self::$ready_cache = true;
            return true;
        }
        $supported = $builder->is_supported_for_text_generation();
        self::$ready_cache = ($supported === true);
        return self::$ready_cache;
    }

    /**
     * Generate text through core Connectors when available.
     *
     * @param string $prompt  Prompt.
     * @param array  $options max_tokens, temperature, system_instruction.
     * @return string|WP_Error
     */
    public static function generate_text($prompt, $options = array()) {
        if (!function_exists('wp_ai_client_prompt')) {
            return new WP_Error('aiseo_no_core_ai', __('WordPress AI Client is not available.', 'seo-wordpress'));
        }
        $builder = wp_ai_client_prompt((string) $prompt);
        if (!is_object($builder) || !method_exists($builder, 'generate_text')) {
            return new WP_Error('aiseo_no_core_ai', __('WordPress AI Client is not available.', 'seo-wordpress'));
        }
        $system_instruction = !empty($options['system_instruction'])
            ? (string) $options['system_instruction']
            : 'You are an SEO expert assistant. Provide concise, accurate, and helpful SEO content.';
        if (method_exists($builder, 'using_system_instruction')) {
            $builder = $builder->using_system_instruction($system_instruction);
        }
        if (isset($options['temperature']) && method_exists($builder, 'using_temperature')) {
            $builder = $builder->using_temperature((float) $options['temperature']);
        }
        if (isset($options['max_tokens']) && method_exists($builder, 'using_max_tokens')) {
            $builder = $builder->using_max_tokens((int) $options['max_tokens']);
        }
        if (method_exists($builder, 'is_supported_for_text_generation') && $builder->is_supported_for_text_generation() !== true) {
            return new WP_Error('aiseo_no_core_ai', __('No WordPress AI connector is configured for text generation.', 'seo-wordpress'));
        }
        $result = $builder->generate_text();
        if (is_wp_error($result)) {
            return $result;
        }
        if (!is_string($result) || $result === '') {
            return new WP_Error('aiseo_core_ai_empty', __('The WordPress AI Client returned an empty response.', 'seo-wordpress'));
        }
        return $result;
    }

    /**
     * Generate structured JSON output through core Connectors when available.
     *
     * Uses WP_AI_Client_Prompt_Builder::as_json_response() when supported, or
     * falls back to JSON-constrained text generation and safe JSON parsing.
     *
     * @param string $prompt  User prompt.
     * @param array  $schema  Optional JSON Schema array.
     * @param array  $options max_tokens, temperature, system_instruction.
     * @return array|WP_Error Decoded associative array or WP_Error.
     */
    public static function generate_json($prompt, $schema = array(), $options = array()) {
        if (!function_exists('wp_ai_client_prompt')) {
            return new WP_Error('aiseo_no_core_ai', __('WordPress AI Client is not available.', 'seo-wordpress'));
        }

        $builder = wp_ai_client_prompt((string) $prompt);
        if (!is_object($builder) || !method_exists($builder, 'generate_text')) {
            return new WP_Error('aiseo_no_core_ai', __('WordPress AI Client is not available.', 'seo-wordpress'));
        }

        $system_instruction = !empty($options['system_instruction'])
            ? (string) $options['system_instruction']
            : 'You are an SEO expert assistant. Return valid JSON matching the requested schema only, without markdown fences or commentary.';

        $raw = null;
        if (method_exists($builder, 'as_json_response')) {
            if (method_exists($builder, 'using_system_instruction')) {
                $builder = $builder->using_system_instruction($system_instruction);
            }
            if (isset($options['temperature']) && method_exists($builder, 'using_temperature')) {
                $builder = $builder->using_temperature((float) $options['temperature']);
            }
            if (isset($options['max_tokens']) && method_exists($builder, 'using_max_tokens')) {
                $builder = $builder->using_max_tokens((int) $options['max_tokens']);
            }
            if (is_array($schema) && !empty($schema)) {
                $builder = $builder->as_json_response($schema);
            } else {
                $builder = $builder->as_json_response();
            }
            if (method_exists($builder, 'is_supported_for_text_generation') && $builder->is_supported_for_text_generation() !== true) {
                return new WP_Error('aiseo_no_core_ai', __('No WordPress AI connector is configured for text generation.', 'seo-wordpress'));
            }
            $raw = $builder->generate_text();
        } else {
            $json_prompt = (string) $prompt . "\n\nRespond ONLY with valid JSON (no markdown code fences or extra prose).";
            if (is_array($schema) && !empty($schema)) {
                $json_prompt .= "\nFollow this JSON Schema strictly:\n" . wp_json_encode($schema);
            }
            $text_options = $options;
            $text_options['system_instruction'] = $system_instruction;
            $raw = self::generate_text($json_prompt, $text_options);
        }

        if (is_wp_error($raw)) {
            return $raw;
        }
        if (is_array($raw)) {
            return $raw;
        }
        if (!is_string($raw) || trim($raw) === '') {
            return new WP_Error('aiseo_core_ai_empty', __('The WordPress AI Client returned an empty response.', 'seo-wordpress'));
        }

        $cleaned = trim($raw);
        $cleaned = (string) preg_replace('/^```(?:json)?\s*/i', '', $cleaned);
        $cleaned = (string) preg_replace('/\s*```$/', '', $cleaned);
        $cleaned = trim($cleaned);

        $decoded = json_decode($cleaned, true);
        if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
            return $decoded;
        }

        if (preg_match('/(\{.*\}|\[.*\])/s', $cleaned, $matches)) {
            $decoded = json_decode($matches[1], true);
            if (json_last_error() === JSON_ERROR_NONE && is_array($decoded)) {
                return $decoded;
            }
        }

        return new WP_Error('aiseo_core_ai_invalid_json', __('The WordPress AI Client returned invalid JSON.', 'seo-wordpress'));
    }

    /**
     * Generate text with a file/image attachment through core Connectors when supported.
     *
     * Returns WP_Error('aiseo_wp_ai_no_vision', ...) when file/vision input is not
     * supported so callers can gracefully fall back to text-context generation.
     *
     * @param string $prompt           Prompt.
     * @param string $file_path_or_url Local file path or image URL.
     * @param array  $options          max_tokens, temperature, system_instruction, mime_type.
     * @return string|WP_Error
     */
    public static function generate_with_file($prompt, $file_path_or_url, $options = array()) {
        if (!function_exists('wp_ai_client_prompt')) {
            return new WP_Error('aiseo_wp_ai_no_vision', __('WordPress AI Client is not available for vision requests.', 'seo-wordpress'));
        }

        $builder = wp_ai_client_prompt((string) $prompt);
        if (!is_object($builder) || !method_exists($builder, 'with_file') || !method_exists($builder, 'generate_text')) {
            return new WP_Error('aiseo_wp_ai_no_vision', __('WordPress AI Client does not support file or vision input.', 'seo-wordpress'));
        }

        try {
            if (!empty($options['mime_type'])) {
                $builder = $builder->with_file((string) $file_path_or_url, (string) $options['mime_type']);
            } else {
                $builder = $builder->with_file((string) $file_path_or_url);
            }
            if (!is_object($builder)) {
                return new WP_Error('aiseo_wp_ai_no_vision', __('WordPress AI Client could not attach the file.', 'seo-wordpress'));
            }
            if (method_exists($builder, 'using_system_instruction')) {
                $system_instruction = !empty($options['system_instruction'])
                    ? (string) $options['system_instruction']
                    : 'You are an SEO expert assistant. Provide concise, accurate, and accessible image alt text.';
                $builder = $builder->using_system_instruction($system_instruction);
            }
            if (isset($options['temperature']) && method_exists($builder, 'using_temperature')) {
                $builder = $builder->using_temperature((float) $options['temperature']);
            }
            if (isset($options['max_tokens']) && method_exists($builder, 'using_max_tokens')) {
                $builder = $builder->using_max_tokens((int) $options['max_tokens']);
            }
            if (method_exists($builder, 'is_supported_for_text_generation') && $builder->is_supported_for_text_generation() !== true) {
                return new WP_Error('aiseo_wp_ai_no_vision', __('No WordPress AI connector supports vision input.', 'seo-wordpress'));
            }
            $result = $builder->generate_text();
        } catch (Throwable $e) {
            return new WP_Error('aiseo_wp_ai_no_vision', $e->getMessage());
        }

        if (is_wp_error($result)) {
            return new WP_Error('aiseo_wp_ai_no_vision', $result->get_error_message());
        }
        if (!is_string($result) || trim($result) === '') {
            return new WP_Error('aiseo_wp_ai_no_vision', __('The WordPress AI Client returned an empty vision response.', 'seo-wordpress'));
        }

        return $result;
    }

    /**
     * Tell the official AI plugin to write generated descriptions into this plugin.
     *
     * @param array $plugins Plugin map.
     * @return array
     */
    public function register_meta_description_plugin($plugins) {
        if (!is_array($plugins)) {
            $plugins = array();
        }
        $plugins['aiseo'] = array(
            'file' => self::plugin_file(),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Plugin registration config key for the WordPress AI plugin, not a WP_Query.
            'meta_key' => '_aiseo_meta_description',
        );
        return $plugins;
    }

    /**
     * Active bootstrap file for is_plugin_active().
     *
     * @return string
     */
    public static function plugin_file() {
        $file = defined('AISEO_PLUGIN_FILE') ? plugin_basename(AISEO_PLUGIN_FILE) : 'seo-wordpress/seo-wordpress.php';
        $candidates = array(
            $file,
            'seo-wordpress/seo-wordpress.php',
            'aiseo/aiseo.php',
        );
        if (!function_exists('is_plugin_active')) {
            return $file;
        }
        foreach ($candidates as $candidate) {
            if (is_plugin_active($candidate)) {
                return $candidate;
            }
        }
        return $file;
    }
}

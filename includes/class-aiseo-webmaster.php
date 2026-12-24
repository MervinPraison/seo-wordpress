<?php
/**
 * AISEO Webmaster Verification
 *
 * Handles webmaster tool verification codes (Google, Bing, etc.)
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Webmaster {
    
    /**
     * Option keys for verification codes
     */
    const OPTION_GOOGLE = 'aiseo_verification_google';
    const OPTION_BING = 'aiseo_verification_bing';
    const OPTION_YANDEX = 'aiseo_verification_yandex';
    const OPTION_PINTEREST = 'aiseo_verification_pinterest';
    const OPTION_BAIDU = 'aiseo_verification_baidu';
    
    /**
     * Initialize webmaster verification
     */
    public function init() {
        // Output verification meta tags in head
        add_action('wp_head', array($this, 'output_verification_tags'), 1);
    }
    
    /**
     * Get all verification codes
     *
     * @return array Verification codes
     */
    public function get_verification_codes() {
        return array(
            'google' => get_option(self::OPTION_GOOGLE, ''),
            'bing' => get_option(self::OPTION_BING, ''),
            'yandex' => get_option(self::OPTION_YANDEX, ''),
            'pinterest' => get_option(self::OPTION_PINTEREST, ''),
            'baidu' => get_option(self::OPTION_BAIDU, ''),
        );
    }
    
    /**
     * Update verification codes
     *
     * @param array $codes Verification codes to update
     * @return bool Success
     */
    public function update_verification_codes($codes) {
        $updated = false;
        $options = array(
            'google' => self::OPTION_GOOGLE,
            'bing' => self::OPTION_BING,
            'yandex' => self::OPTION_YANDEX,
            'pinterest' => self::OPTION_PINTEREST,
            'baidu' => self::OPTION_BAIDU,
        );
        foreach ($options as $provider => $option) {
            if (isset($codes[$provider]) && is_string($codes[$provider])) {
                update_option($option, $this->sanitize_verification_code($codes[$provider]));
                $updated = true;
            }
        }
        
        return $updated;
    }
    
    /**
     * Sanitize verification code
     * Extracts just the code if a full meta tag is provided
     *
     * @param string $code Verification code or meta tag
     * @return string Sanitized code
     */
    private function sanitize_verification_code($code) {
        $code = trim($code);
        
        // Extract the content attribute before stripping markup.
        if (stripos($code, '<meta') === 0) {
            $tag = wp_html_split($code)[1] ?? '';
            if (preg_match('/^<meta\s+(.*)>$/is', $tag, $matches)) {
                $attributes = array_change_key_case(wp_kses_hair($matches[1], wp_allowed_protocols()));
                $code = $attributes['content']['value'] ?? '';
            }
        }
        
        // Remove any HTML tags
        $code = wp_strip_all_tags($code);
        
        return sanitize_text_field($code);
    }
    
    /**
     * Output verification meta tags
     */
    public function output_verification_tags() {
        if (!is_front_page()) {
            return;
        }
        $codes = $this->get_verification_codes();
        
        // Google Search Console
        if (!empty($codes['google'])) {
            echo '<meta name="google-site-verification" content="' . esc_attr($codes['google']) . '">' . "\n";
        }
        
        // Bing Webmaster Tools
        if (!empty($codes['bing'])) {
            echo '<meta name="msvalidate.01" content="' . esc_attr($codes['bing']) . '">' . "\n";
        }
        
        // Yandex Webmaster
        if (!empty($codes['yandex'])) {
            echo '<meta name="yandex-verification" content="' . esc_attr($codes['yandex']) . '">' . "\n";
        }
        
        // Pinterest
        if (!empty($codes['pinterest'])) {
            echo '<meta name="p:domain_verify" content="' . esc_attr($codes['pinterest']) . '">' . "\n";
        }
        
        // Baidu
        if (!empty($codes['baidu'])) {
            echo '<meta name="baidu-site-verification" content="' . esc_attr($codes['baidu']) . '">' . "\n";
        }
    }
}

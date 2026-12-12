<?php
/**
 * Optional crawl cleanup.
 *
 * @package AISEO
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Crawl {

    const OPTION_KEY = 'aiseo_crawl_settings';

    /**
     * Register hooks.
     */
    public function init() {
        $settings = $this->get_settings();

        if (!empty($settings['remove_shortlink'])) {
            remove_action('wp_head', 'wp_shortlink_wp_head', 10);
            remove_action('template_redirect', 'wp_shortlink_header', 11);
        }
        if (!empty($settings['remove_rsd'])) {
            remove_action('wp_head', 'rsd_link');
        }
        if (!empty($settings['remove_wlw'])) {
            remove_action('wp_head', 'wlwmanifest_link');
        }
        if (!empty($settings['remove_generator'])) {
            remove_action('wp_head', 'wp_generator');
            add_filter('the_generator', '__return_empty_string');
        }
        if (!empty($settings['remove_emoji'])) {
            remove_action('wp_head', 'print_emoji_detection_script', 7);
            remove_action('admin_print_scripts', 'print_emoji_detection_script');
            remove_action('wp_enqueue_scripts', 'wp_enqueue_emoji_styles');
            remove_action('wp_print_styles', 'print_emoji_styles');
            remove_action('admin_print_styles', 'print_emoji_styles');
            remove_filter('the_content_feed', 'wp_staticize_emoji');
            remove_filter('comment_text_rss', 'wp_staticize_emoji');
            remove_filter('wp_mail', 'wp_staticize_emoji_for_email');
            add_filter('wp_resource_hints', array($this, 'remove_emoji_dns_prefetch'), 10, 2);
        }
        if (!empty($settings['remove_oembed'])) {
            remove_action('wp_head', 'wp_oembed_add_discovery_links');
            remove_action('wp_head', 'wp_oembed_add_host_js');
        }
        if (!empty($settings['remove_rest_link'])) {
            remove_action('wp_head', 'rest_output_link_wp_head', 10);
            remove_action('template_redirect', 'rest_output_link_header', 11);
            remove_action('xmlrpc_rsd_apis', 'rest_output_rsd');
        }

        if (!empty($settings['remove_replytocom']) && !get_option('thread_comments')) {
            add_filter('comment_reply_link', array($this, 'remove_replytocom'));
            add_action('template_redirect', array($this, 'redirect_replytocom'), 1);
        }
    }

    /**
     * Saved crawl settings.
     *
     * @return array
     */
    public function get_settings() {
        $settings = get_option(self::OPTION_KEY, array());
        $defaults = array(
            'remove_shortlink' => 0,
            'remove_rsd' => 0,
            'remove_wlw' => 0,
            'remove_generator' => 0,
            'remove_emoji' => 0,
            'remove_oembed' => 0,
            'remove_rest_link' => 0,
            'remove_replytocom' => 0,
        );
        return wp_parse_args(is_array($settings) ? $settings : array(), $defaults);
    }

    /**
     * Drop the emoji CDN hint when emoji scripts are removed.
     *
     * @param array  $urls          Resource hints.
     * @param string $relation_type Hint type.
     * @return array
     */
    public function remove_emoji_dns_prefetch($urls, $relation_type) {
        if ($relation_type !== 'dns-prefetch' || !is_array($urls)) {
            return $urls;
        }
        return array_values(array_filter($urls, function ($url) {
            $href = is_array($url) ? ($url['href'] ?? '') : $url;
            // phpcs:ignore PluginCheck.CodeAnalysis.Offloading.OffloadedContent -- Removes the core emoji CDN hint. No network request is issued.
            return !is_string($href) || wp_parse_url($href, PHP_URL_HOST) !== 's.w.org';
        }));
    }

    /**
     * Point a comment reply at the comment anchor instead of ?replytocom=.
     *
     * @param string $link Reply link HTML.
     * @return string
     */
    public function remove_replytocom($link) {
        if (!is_string($link) || strpos($link, 'replytocom=') === false) {
            return $link;
        }
        return preg_replace_callback(
            '/href=(["\'])([^"\']*)\1/i',
            function ($matches) {
                $href = html_entity_decode($matches[2], ENT_QUOTES, 'UTF-8');
                if (!preg_match('/(?:\?|&)replytocom=(\d+)/', $href, $id)) {
                    return $matches[0];
                }
                $href = remove_query_arg('replytocom', $href);
                $href = preg_replace('/#.*$/', '', $href);
                return 'href=' . $matches[1] . esc_url($href) . '#comment-' . (int) $id[1] . $matches[1];
            },
            $link,
            1
        );
    }

    /**
     * Send an old replytocom address to the comment it targeted.
     */
    public function redirect_replytocom() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public GET/HEAD canonicalization, no state change.
        if (is_admin() || !is_singular() || !in_array($_SERVER['REQUEST_METHOD'] ?? '', array('GET', 'HEAD'), true) || !isset($_GET['replytocom'])) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public WordPress comment ID.
        $comment_id = is_string($_GET['replytocom']) ? absint(wp_unslash($_GET['replytocom'])) : 0;
        $target = remove_query_arg('replytocom');
        if ($comment_id > 0) {
            $target .= '#comment-' . $comment_id;
        }
        if (wp_safe_redirect($target, 301)) {
            exit;
        }
    }
}

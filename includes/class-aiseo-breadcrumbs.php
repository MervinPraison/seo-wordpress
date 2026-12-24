<?php
/**
 * AISEO Breadcrumbs
 *
 * Provides visual breadcrumb navigation with schema markup
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Breadcrumbs {
    
    /**
     * Option key for breadcrumbs settings
     */
    const OPTION_KEY = 'aiseo_breadcrumbs_settings';
    
    /**
     * Default settings
     */
    private $defaults = array(
        'enabled' => true,
        'separator' => '»',
        'home_text' => 'Home',
        'show_home' => true,
        'show_current' => true,
        'bold_current' => true,
        'show_on_home' => false,
        'show_in_content' => false,
        'yoast_compat' => false,
        'wrapper_class' => 'aiseo-breadcrumbs',
        'schema_enabled' => true,
    );
    
    /**
     * Initialize breadcrumbs
     */
    /**
     * Category used for breadcrumbs and schema.
     * A saved primary category is used only when the post is actually in it.
     *
     * @param int $post_id Post ID.
     * @return WP_Term|null
     */
    public static function primary_category($post_id = 0) {
        $post_id = $post_id ? (int) $post_id : (int) get_the_ID();
        if (!$post_id) {
            return null;
        }
        $categories = get_the_category($post_id);
        if (empty($categories) || is_wp_error($categories)) {
            return null;
        }
        return (new self())->prefer_primary_category($categories[0], $categories, get_post($post_id));
    }

    /** Resolve an explicitly assigned public topic, never an arbitrary term ID. */
    public static function assigned_topic($post_id, $value) {
        return self::assigned_term($post_id, $value, 'topic');
    }

    /** Resolve a preferred WooCommerce category without changing product URLs. */
    public static function assigned_product_category($post_id, $value) {
        return get_post_type($post_id) === 'product' ? self::assigned_term($post_id, $value, 'product_cat') : null;
    }

    private static function assigned_term($post_id, $value, $taxonomy) {
        if (!is_scalar($value) || !ctype_digit((string) $value) || (int) $value < 1
            || !is_object_in_taxonomy(get_post_type($post_id), $taxonomy) || !is_taxonomy_viewable($taxonomy)) {
            return null;
        }
        $terms = get_the_terms($post_id, $taxonomy);
        if (is_array($terms)) {
            foreach ($terms as $term) {
                if ((string) $term->term_id === (string) $value) {
                    return $term;
                }
            }
        }
        return null;
    }

    /** Topic navigation for custom content, shared with the JSON-LD trail. */
    public static function topic_trail($post) {
        if (in_array($post->post_type, array('post', 'page', 'product'), true)) {
            return array();
        }
        $topic = self::assigned_topic($post->ID, get_post_meta($post->ID, '_aiseo_primary_topic', true));
        if (!$topic) {
            return array();
        }
        $ids = array_reverse(get_ancestors($topic->term_id, 'topic', 'taxonomy'));
        $ids[] = $topic->term_id;
        $trail = array();
        foreach (array_unique($ids) as $id) {
            $term = get_term($id, 'topic');
            if (!$term instanceof WP_Term) {
                continue;
            }
            $url = get_term_link($term);
            if (is_string($url) && $url !== '') {
                $trail[] = array('title' => $term->name, 'url' => $url, 'current' => false);
            }
        }
        return $trail;
    }

    /**
     * Title used in the breadcrumb trail for a post.
     *
     * @param int|WP_Post $post Post ID or object.
     * @return string
     */
    public static function post_title($post = 0) {
        $post_id = $post instanceof WP_Post ? (int) $post->ID : (int) $post;
        if (!$post_id) {
            $post_id = (int) get_the_ID();
        }
        $custom = $post_id ? get_post_meta($post_id, '_aiseo_breadcrumb_title', true) : '';
        if (is_string($custom) && $custom !== '') {
            return $custom;
        }
        return get_the_title($post_id);
    }

    public function init($public_output = true) {
        add_shortcode('aiseo_breadcrumbs', array($this, 'shortcode'));
        add_action('aiseo_breadcrumbs', array($this, 'display'));
        add_action('init', array($this, 'register_block'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor'));
        if ($public_output) {
            add_filter('post_link_category', array($this, 'prefer_primary_category'), 10, 3);
            add_filter('the_content', array($this, 'prepend_to_content'), 12);
            add_action('init', array($this, 'register_yoast_compatibility'), 20);
        }
    }

    /** Preserve existing theme breadcrumb placements when the owner explicitly enables it. */
    public function register_yoast_compatibility() {
        $settings = $this->get_settings();
        if (empty($settings['yoast_compat']) || AISEO_Migration_Standby::active()
            || function_exists('yoast_breadcrumb') || shortcode_exists('wpseo_breadcrumb')) {
            return;
        }
        require_once AISEO_PLUGIN_DIR . 'includes/yoast-breadcrumb-compat.php';
        add_shortcode('wpseo_breadcrumb', function () {
            return $this->render();
        });
    }

    public function prefer_primary_category($category, $categories, $post) {
        if (!($post instanceof WP_Post)) {
            return $category;
        }

        $primary_id = (int) get_post_meta($post->ID, '_aiseo_primary_category', true);
        if ($primary_id < 1) {
            return $category;
        }

        foreach ((array) $categories as $candidate) {
            if ($candidate instanceof WP_Term && (int) $candidate->term_id === $primary_id) {
                return $candidate;
            }
        }

        return $category;
    }

    /**
     * Gutenberg block, matching Yoast and Rank Math breadcrumb blocks.
     */
    public function register_block() {
        if (!function_exists('register_block_type')) {
            return;
        }
        wp_register_script(
            'aiseo-breadcrumbs-block',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-breadcrumbs-block.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n'),
            AISEO_VERSION,
            true
        );
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('aiseo-breadcrumbs-block', 'seo-wordpress');
        }
        $args = array(
            'editor_script' => 'aiseo-breadcrumbs-block',
            'render_callback' => array($this, 'render_block'),
        );
        if (function_exists('register_block_type_from_metadata')) {
            register_block_type_from_metadata(AISEO_PLUGIN_DIR . 'blocks/breadcrumbs', $args);
        } else {
            $args['attributes'] = array(
                'separator' => array('type' => 'string', 'default' => ''),
                'homeText' => array('type' => 'string', 'default' => ''),
            );
            register_block_type('aiseo/breadcrumbs', $args);
        }
    }

    /**
     * Editor script for the breadcrumbs block.
     */
    public function enqueue_block_editor() {
        wp_enqueue_script(
            'aiseo-breadcrumbs-block',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-breadcrumbs-block.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-server-side-render', 'wp-i18n'),
            AISEO_VERSION,
            true
        );
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('aiseo-breadcrumbs-block', 'seo-wordpress');
        }
        wp_localize_script('aiseo-breadcrumbs-block', 'aiseoBreadcrumbsBlock', array(
            'i18n' => array(
                'title' => __('AISEO Breadcrumbs', 'seo-wordpress'),
                'description' => __('Breadcrumb trail for the current page.', 'seo-wordpress'),
                'settings' => __('Breadcrumb settings', 'seo-wordpress'),
                'separator' => __('Separator', 'seo-wordpress'),
                'home' => __('Home label', 'seo-wordpress'),
                'placeholder' => __('Breadcrumb trail', 'seo-wordpress'),
            ),
        ));
    }

    /**
     * @param array $attributes Block attributes.
     * @return string
     */
    public function render_block($attributes) {
        $args = array();
        if (!empty($attributes['separator']) && is_string($attributes['separator'])) {
            $args['separator'] = sanitize_text_field($attributes['separator']);
        }
        if (!empty($attributes['homeText']) && is_string($attributes['homeText'])) {
            $args['home_text'] = sanitize_text_field($attributes['homeText']);
        }
        return $this->render($args);
    }

    /**
     * Print the trail at the start of a singular post when the setting is on.
     *
     * @param string $content Post content.
     * @return string
     */
    public function prepend_to_content($content) {
        if (!is_string($content) || !is_singular() || is_feed() || !in_the_loop() || !is_main_query()) {
            return $content;
        }
        $settings = $this->get_settings();
        if (empty($settings['show_in_content']) || empty($settings['enabled'])) {
            return $content;
        }
        if (strpos($content, 'aiseo-breadcrumbs') !== false || strpos($content, '[aiseo_breadcrumbs') !== false || (shortcode_exists('wpseo_breadcrumb') && has_shortcode($content, 'wpseo_breadcrumb'))) {
            return $content;
        }
        $html = $this->render();
        if ($html === '') {
            return $content;
        }
        return $html . $content;
    }
    
    /**
     * Get settings
     *
     * @return array Settings
     */
    public function get_settings() {
        $settings = get_option(self::OPTION_KEY, array());
        return wp_parse_args($settings, $this->defaults);
    }
    
    /**
     * Update settings
     *
     * @param array $settings Settings to update
     * @return bool Success
     */
    public function update_settings($settings) {
        $current = $this->get_settings();
        
        foreach ($settings as $key => $value) {
            if (array_key_exists($key, $this->defaults)) {
                if (is_bool($this->defaults[$key])) {
                    $current[$key] = (bool) $value;
                } else {
                    $current[$key] = sanitize_text_field($value);
                }
            }
        }
        
        return update_option(self::OPTION_KEY, $current);
    }
    
    /**
     * Shortcode handler
     *
     * @param array $atts Shortcode attributes
     * @return string Breadcrumbs HTML
     */
    public function shortcode($atts = array()) {
        $atts = shortcode_atts(array(
            'separator' => null,
            'home_text' => null,
            'wrapper_class' => null,
        ), $atts, 'aiseo_breadcrumbs');
        
        return $this->render($atts);
    }
    
    /**
     * Display breadcrumbs (for action hook)
     *
     * @param array $args Optional arguments
     */
    public function display($args = array()) {
        echo $this->render($args); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- render() escapes crumb text and URLs.
    }
    
    /**
     * Render breadcrumbs
     *
     * @param array $args Optional arguments to override settings
     * @return string Breadcrumbs HTML
     */
    public function render($args = array()) {
        $settings = $this->get_settings();
        
        if (!$settings['enabled']) {
            return '';
        }
        
        // Don't show on homepage if disabled
        if (is_front_page() && !is_paged() && !$settings['show_on_home']) {
            return '';
        }
        
        // Merge args with settings
        $separator = isset($args['separator']) && $args['separator'] !== null ? $args['separator'] : $settings['separator'];
        $home_text = isset($args['home_text']) && $args['home_text'] !== null ? $args['home_text'] : $settings['home_text'];
        $wrapper_class = isset($args['wrapper_class']) && $args['wrapper_class'] !== null ? $args['wrapper_class'] : $settings['wrapper_class'];
        
        // Build breadcrumbs
        $breadcrumbs = $this->build_breadcrumbs($home_text);
        
        if (empty($breadcrumbs)) {
            return '';
        }
        
        // Generate HTML
        $html = $this->generate_html($breadcrumbs, $separator, $wrapper_class, $settings);
        
        return $html;
    }
    
    /**
     * Build breadcrumbs array
     *
     * @param string $home_text Home link text
     * @return array Breadcrumbs
     */
    private function build_breadcrumbs($home_text) {
        $items = $this->base_breadcrumbs($home_text);
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        return $page > 1 && !is_404() ? self::append_page($items, $page) : $items;
    }

    private static function append_page($items, $page) {
        if ($items) {
            $items[count($items) - 1]['current'] = false;
        }
        $items[] = self::item(
            /* translators: %d: current archive or post page number. */
            sprintf(__('Page %d', 'seo-wordpress'), $page),
            '',
            true
        );
        return $items;
    }

    private static function item($title, $url, $current = false) {
        return array('title' => $title, 'url' => $url, 'current' => $current);
    }

    private function home_items($home_text, $current = false) {
        $settings = $this->get_settings();
        if (empty($settings['show_home'])) {
            return array();
        }
        $label = $home_text ?? $settings['home_text'];
        $url = AISEO_Multilingual::localized_archive_url(AISEO_Multilingual::posts_home_url());
        return array(self::item($label !== '' ? $label : __('Home', 'seo-wordpress'), $url, $current));
    }

    private static function term_items($term, $current = false) {
        if (!$term instanceof WP_Term) {
            return array();
        }
        $ancestors = array_reverse(get_ancestors($term->term_id, $term->taxonomy, 'taxonomy'));
        $items = array();
        foreach ($ancestors as $id) {
            $parent = get_term($id, $term->taxonomy);
            if ($parent instanceof WP_Term) {
                $items[] = self::item($parent->name, get_term_link($parent));
            }
        }
        $items[] = self::item($term->name, get_term_link($term), $current);
        return $items;
    }

    private static function shop_items() {
        $shop = function_exists('wc_get_page_id') ? wc_get_page_id('shop') : 0;
        return $shop > 0 ? array(self::item(self::post_title($shop), get_permalink($shop))) : array();
    }

    /** Use the same navigation path in the visible trail and in a post's structured data. */
    public function singular_items(WP_Post $post, $home_text = null) {
        if (get_option('show_on_front') === 'page' && (int) get_option('page_on_front') === $post->ID) {
            return $this->home_items($home_text, true);
        }
        $items = $this->home_items($home_text);
        if ($post->post_type === 'post') {
            $items = array_merge($items, self::term_items(self::primary_category($post->ID)));
        } elseif ($post->post_type === 'product' && function_exists('wc_get_product_terms')) {
            $term = self::assigned_product_category($post->ID, get_post_meta($post->ID, '_aiseo_primary_category', true));
            if (!$term) {
                $terms = wc_get_product_terms($post->ID, 'product_cat', array('orderby' => 'parent', 'order' => 'DESC'));
                $term = is_array($terms) && $terms ? reset($terms) : null;
            }
            $items = array_merge($items, self::shop_items(), self::term_items($term));
        } elseif ($post->post_type !== 'page') {
            $type = get_post_type_object($post->post_type);
            if ($type && $type->has_archive) {
                $items[] = self::item($type->labels->name, AISEO_Multilingual::localized_archive_url(get_post_type_archive_link($type->name)));
            }
            $items = array_merge($items, self::topic_trail($post));
        }

        if (is_post_type_hierarchical($post->post_type)) {
            foreach (array_reverse(get_post_ancestors($post)) as $id) {
                $parent = get_post($id);
                if ($parent && $parent->post_status === 'publish' && $parent->post_password === ''
                    && is_post_type_viewable($parent->post_type)
                    && ((int) get_option('page_on_front') !== $id || get_option('show_on_front') !== 'page')) {
                    $items[] = self::item(self::post_title($parent), get_permalink($parent));
                }
            }
        }
        $items[] = self::item(self::post_title($post), get_permalink($post), true);
        return $items;
    }

    private function base_breadcrumbs($home_text) {
        $context = get_queried_object();
        if (is_singular() && $context instanceof WP_Post) {
            return $this->singular_items($context, $home_text);
        }
        $items = $this->home_items($home_text, is_front_page());
        if (is_front_page()) {
            return $items;
        }
        if (is_home()) {
            $blog = (int) get_option('page_for_posts');
            $items[] = self::item($blog ? self::post_title($blog) : __('Blog', 'seo-wordpress'), $blog ? get_permalink($blog) : '', true);
        } elseif (function_exists('is_shop') && is_shop()) {
            $shop = self::shop_items();
            $item = $shop ? $shop[0] : self::item(__('Shop', 'seo-wordpress'), '');
            $item['current'] = true;
            $items[] = $item;
        } elseif ($context instanceof WP_Term && (is_category() || is_tag() || is_tax())) {
            if (function_exists('is_product_category') && is_product_category()) {
                $items = array_merge($items, self::shop_items());
            }
            $items = array_merge($items, self::term_items($context, true));
        } elseif (is_author() && $context instanceof WP_User) {
            $items[] = self::item($context->display_name, AISEO_Multilingual::localized_archive_url(get_author_posts_url($context->ID)), true);
        } elseif (is_date()) {
            $items = array_merge($items, self::date_items());
        } elseif (is_search()) {
            /* translators: %s: text. */
            $items[] = self::item(sprintf(__('Search: %s', 'seo-wordpress'), get_search_query(false)), '', true);
        } elseif (is_404()) {
            $items[] = self::item(__('Page Not Found', 'seo-wordpress'), '', true);
        } elseif (is_post_type_archive() && $context instanceof WP_Post_Type) {
            $items[] = self::item($context->labels->name, AISEO_Multilingual::localized_archive_url(get_post_type_archive_link($context->name)), true);
        }
        return $items;
    }

    private static function date_items() {
        $compact = (string) get_query_var('m');
        $year = (int) get_query_var('year') ?: (int) substr($compact, 0, 4);
        $month = (int) get_query_var('monthnum') ?: (int) substr($compact, 4, 2);
        $day = (int) get_query_var('day') ?: (int) substr($compact, 6, 2);
        if (!checkdate($month ?: 1, $day ?: 1, $year)) {
            return array();
        }

        $items = array(self::item((string) $year, AISEO_Multilingual::localized_archive_url(get_year_link($year)), !$month));
        if ($month) {
            $month_name = wp_date('F', gmmktime(12, 0, 0, $month, 1, $year), new DateTimeZone('UTC'));
            $items[] = self::item($month_name, AISEO_Multilingual::localized_archive_url(get_month_link($year, $month)), !$day);
        }
        if ($month && $day) {
            $items[] = self::item((string) $day, AISEO_Multilingual::localized_archive_url(get_day_link($year, $month, $day)), true);
        }
        return $items;
    }

    /**
     * Generate HTML output
     *
     * @param array $breadcrumbs Breadcrumbs array
     * @param string $separator Separator
     * @param string $wrapper_class Wrapper class
     * @param array $settings Settings
     * @return string HTML
     */
    private function generate_html($breadcrumbs, $separator, $wrapper_class, $settings) {
        $breadcrumbs = array_values(array_filter($breadcrumbs, static function ($crumb) {
            return is_string($crumb['title']) && $crumb['title'] !== '';
        }));
        $last = end($breadcrumbs);
        if ($last && $last['current'] && empty($settings['show_current'])) {
            array_pop($breadcrumbs);
        }
        if (!$breadcrumbs) {
            return '';
        }
        $html = '<nav class="' . esc_attr($wrapper_class) . '" aria-label="' . esc_attr__('Breadcrumb', 'seo-wordpress') . '"><ol>';
        $count = count($breadcrumbs);

        foreach ($breadcrumbs as $index => $crumb) {
            $is_last = ($index === $count - 1);
            $html .= '<li>';
            if (!$crumb['current'] && is_string($crumb['url']) && esc_url($crumb['url']) !== '') {
                $html .= '<a href="' . esc_url($crumb['url']) . '">' . esc_html($crumb['title']) . '</a>';
            } else {
                $title = esc_html($crumb['title']);
                if ($settings['bold_current'] && $crumb['current']) {
                    $title = '<strong>' . $title . '</strong>';
                }
                $html .= ($crumb['current'] ? '<span aria-current="page">' : '<span>') . $title . '</span>';
            }
            $html .= '</li>';

            if (!$is_last) {
                $html .= '<li class="separator" aria-hidden="true">' . esc_html($separator) . '</li>';
            }
        }

        $html .= '</ol></nav>';
        return $html;
    }
    
    /**
     * Get breadcrumbs as array (for REST API)
     *
     * @return array Breadcrumbs data
     */
    public function get_breadcrumbs_array() {
        $settings = $this->get_settings();
        return $this->build_breadcrumbs($settings['home_text']);
    }
}

/**
 * Template function for displaying breadcrumbs
 *
 * @param array $args Optional arguments
 */
function aiseo_breadcrumbs($args = array()) {
    $breadcrumbs = new AISEO_Breadcrumbs();
    $breadcrumbs->display($args);
}

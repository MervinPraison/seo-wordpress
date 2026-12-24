<?php
/**
 * AISEO RSS Feed Customization
 *
 * Adds custom content before and after RSS feed items
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_RSS {
    
    /**
     * Option key for RSS settings
     */
    const OPTION_KEY = 'aiseo_rss_settings';
    
    /**
     * Default settings
     */
    private $defaults = array(
        'enabled' => false,
        'featured_image' => false,
        'before_content' => '',
        'after_content' => '',
    );
    
    /**
     * Available placeholders
     */
    private $placeholders = array(
        '%post_title%' => 'Post title',
        '%post_url%' => 'Post URL',
        '%post_author%' => 'Post author name',
        '%post_date%' => 'Post date',
        '%site_name%' => 'Site name',
        '%site_url%' => 'Site URL',
        '%post_excerpt%' => 'Post excerpt',
        '%post_categories%' => 'Post categories',
    );
    
    /**
     * Initialize RSS customization
     */
    public function init() {
        // Give core's entity conversion a chance to normalize the replacement title.
        add_filter('the_title_rss', array($this, 'feed_title'), 5);
        add_filter('the_permalink_rss', array($this, 'feed_permalink'));
        add_filter('the_excerpt_rss', array($this, 'feed_description'), 4);
        add_filter('the_content_feed', array($this, 'add_featured_image'), 5);
        add_filter('the_excerpt_rss', array($this, 'add_featured_image'), 5);
        add_action('rss2_ns', array($this, 'media_namespace'));
        add_action('rss2_item', array($this, 'media_item'));
        // Register feed filters unconditionally; WordPress only runs them on feed requests.
        add_filter('the_excerpt_rss', array($this, 'add_before_content'));
        add_filter('the_content_feed', array($this, 'add_before_content'));
        
        // Add content after RSS item
        add_filter('the_excerpt_rss', array($this, 'add_after_content'), 99);
        add_filter('the_content_feed', array($this, 'add_after_content'), 99);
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
        
        if (isset($settings['featured_image'])) {
            $current['featured_image'] = (bool) $settings['featured_image'];
        }
        if (isset($settings['enabled'])) {
            $current['enabled'] = (bool) $settings['enabled'];
        }
        
        if (isset($settings['before_content'])) {
            $current['before_content'] = wp_kses_post($settings['before_content']);
        }
        
        if (isset($settings['after_content'])) {
            $current['after_content'] = wp_kses_post($settings['after_content']);
        }
        
        return update_option(self::OPTION_KEY, $current);
    }
    
    /**
     * Get available placeholders
     *
     * @return array Placeholders
     */
    public function get_placeholders() {
        return $this->placeholders;
    }
    
    /**
     * Add content before RSS item
     *
     * @param string $content Content
     * @return string Modified content
     */
    public function add_before_content($content) {
        $settings = $this->get_settings();
        
        if (empty($settings['enabled']) || empty($settings['before_content'])) {
            return $content;
        }
        
        $before = $this->parse_placeholders($settings['before_content']);
        
        return $before . $content;
    }
    
    /**
     * Add content after RSS item
     *
     * @param string $content Content
     * @return string Modified content
     */
    public function add_after_content($content) {
        $settings = $this->get_settings();
        
        if (empty($settings['enabled']) || empty($settings['after_content'])) {
            return $content;
        }
        
        $after = $this->parse_placeholders($settings['after_content']);
        
        return $content . $after;
    }
    
    /**
     * Put the featured image at the start of a feed item.
     *
     * @param string $content Feed content.
     * @return string
     */
    public function add_featured_image($content) {
        if (empty($this->get_settings()['featured_image'])) {
            return $content;
        }
        $image = $this->featured_image();
        if (!$image || strpos($content, $image['url']) !== false) {
            return $content;
        }
        return '<p><img src="' . esc_url($image['url']) . '" alt="' . esc_attr($image['alt']) . '" /></p>' . $content;
    }

    /**
     * Use the SEO title for each feed item.
     *
     * @param string $title Feed title.
     * @return string
     */
    public function feed_title($title) {
        if (!is_feed() || is_comment_feed()) {
            return $title;
        }
        $post = get_post();
        if (!($post instanceof WP_Post)) {
            return $title;
        }
        if ($post->post_password !== '') {
            return $title;
        }
        return esc_html(wp_strip_all_tags((new AISEO_Meta())->get_meta_title($post)));
    }

    /**
     * Point each feed item at the canonical address.
     *
     * @param string $permalink Feed permalink.
     * @return string
     */
    public function feed_permalink($permalink) {
        if (!is_feed() || is_comment_feed()) {
            return $permalink;
        }
        $post = get_post();
        if (!($post instanceof WP_Post) || !class_exists('AISEO_Meta')) {
            return $permalink;
        }
        return AISEO_Meta::canonical_url_raw($post) ?: $permalink;
    }

    /**
     * Use the meta description as the feed excerpt.
     *
     * @param string $excerpt Feed excerpt.
     * @return string
     */
    public function feed_description($excerpt) {
        if (!is_feed() || is_comment_feed()) {
            return $excerpt;
        }
        $post = get_post();
        if (!($post instanceof WP_Post) || $post->post_password !== '' || !class_exists('AISEO_Meta')) {
            return $excerpt;
        }
        $description = (new AISEO_Meta())->get_meta_description($post);
        if (!is_string($description) || $description === '') {
            return $excerpt;
        }
        return str_replace(']]>', ']]&gt;', wp_strip_all_tags($description));
    }

    /**
     * Declare the Media RSS namespace.
     */
    public function media_namespace() {
        if (!empty($this->get_settings()['featured_image'])) {
            echo ' xmlns:media="http://search.yahoo.com/mrss/"';
        }
    }

    /**
     * Add the featured image as a Media RSS element.
     */
    public function media_item() {
        if (empty($this->get_settings()['featured_image'])) {
            return;
        }
        $image = $this->featured_image();
        if (!$image) {
            return;
        }
        echo '<media:content url="' . esc_url($image['url']) . '" medium="image"';
        if ($image['width']) {
            echo ' width="' . esc_attr($image['width']) . '"';
        }
        if ($image['height']) {
            echo ' height="' . esc_attr($image['height']) . '"';
        }
        echo ' />' . "\n";
    }

    /**
     * Featured image for the current feed item.
     *
     * @return array|null
     */
    private function featured_image() {
        $post = get_post();
        if (!($post instanceof WP_Post) || $post->post_password !== '' || get_post_meta($post->ID, '_aiseo_noimageindex', true)) {
            return null;
        }
        $id = get_post_thumbnail_id($post);
        if (!$id && $post->post_type === 'product' && $post->post_password === '' && function_exists('wc_get_product')) {
            $product = wc_get_product($post->ID);
            $gallery = ($product && method_exists($product, 'get_gallery_image_ids')) ? $product->get_gallery_image_ids() : array();
            $id = !empty($gallery[0]) ? (int) $gallery[0] : 0;
        }
        if (!$id) {
            return null;
        }
        $src = wp_get_attachment_image_src($id, 'full');
        if (!$src) {
            return null;
        }
        $alt = get_post_meta($id, '_wp_attachment_image_alt', true);
        return array(
            'url' => $src[0],
            'width' => $src[1],
            'height' => $src[2],
            'alt' => is_string($alt) ? $alt : '',
        );
    }

    /**
     * Parse placeholders in content
     *
     * @param string $content Content with placeholders
     * @return string Parsed content
     */
    private function parse_placeholders($content) {
        global $post;
        
        if (!$post) {
            return $content;
        }
        
        $replacements = array(
            '%post_title%' => esc_html((new AISEO_Meta())->get_meta_title($post)),
            '%post_url%' => esc_url(AISEO_Meta::canonical_url_raw($post)),
            '%post_author%' => esc_html(get_the_author_meta('display_name', $post->post_author)),
            '%post_date%' => esc_html(get_the_date('', $post)),
            '%site_name%' => esc_html(get_bloginfo('name')),
            '%site_url%' => esc_url(home_url('/')),
            '%post_excerpt%' => esc_html(wp_strip_all_tags(get_the_excerpt($post))),
            '%post_categories%' => esc_html($this->get_post_categories($post)),
        );
        
        return str_replace(
            array_keys($replacements),
            array_values($replacements),
            $content
        );
    }
    
    /**
     * Get post categories as comma-separated string
     *
     * @param WP_Post $post Post object
     * @return string Categories
     */
    private function get_post_categories($post) {
        $categories = get_the_category($post->ID);
        
        if (empty($categories)) {
            return '';
        }
        
        $names = array();
        foreach ($categories as $category) {
            $names[] = $category->name;
        }
        
        return implode(', ', $names);
    }
}

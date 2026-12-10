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
        'enabled' => true,
        'before_content' => '',
        'after_content' => '<p>The post <a href="%post_url%">%post_title%</a> appeared first on %site_name%.</p>',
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
        add_filter('posts_clauses', array($this, 'feed_clauses'), 10, 2);
        add_filter('the_posts', array($this, 'drop_hidden_posts'), 10, 2);
        add_filter('the_title_rss', array($this, 'feed_title'));
        add_filter('the_excerpt_rss', array($this, 'feed_excerpt'), 5);
        add_filter('the_content_feed', array($this, 'add_featured_image'), 1);

        $settings = $this->get_settings();
        
        if (!$settings['enabled']) {
            return;
        }
        
        // Add content before RSS item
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
     * Leave noindex posts out of the feed query so the feed still fills up.
     *
     * @param array    $clauses Query clauses.
     * @param WP_Query $query   Query.
     * @return array
     */
    public function feed_clauses($clauses, $query) {
        if (is_admin() || !$query instanceof WP_Query || !$query->is_main_query() || !$query->is_feed() || $query->is_comment_feed()) {
            return $clauses;
        }
        global $wpdb;
        $clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} AS aiseo_feed_noindex ON ({$wpdb->posts}.ID = aiseo_feed_noindex.post_id AND aiseo_feed_noindex.meta_key = '_aiseo_noindex')";
        $clauses['join'] .= " LEFT JOIN {$wpdb->postmeta} AS aiseo_feed_robots ON ({$wpdb->posts}.ID = aiseo_feed_robots.post_id AND aiseo_feed_robots.meta_key = '_aiseo_robots_index')";
        $clauses['where'] .= " AND (aiseo_feed_noindex.meta_id IS NULL OR aiseo_feed_noindex.meta_value NOT IN ('1','true'))";
        $clauses['where'] .= " AND (aiseo_feed_robots.meta_id IS NULL OR aiseo_feed_robots.meta_value <> 'noindex')";
        if (empty($clauses['groupby'])) {
            $clauses['groupby'] = "{$wpdb->posts}.ID";
        } elseif (strpos($clauses['groupby'], "{$wpdb->posts}.ID") === false) {
            $clauses['groupby'] .= ", {$wpdb->posts}.ID";
        }
        return $clauses;
    }

    /**
     * Keep hidden and canonicalised posts out of the main feed.
     *
     * @param WP_Post[] $posts Posts.
     * @param WP_Query  $query Query.
     * @return WP_Post[]
     */
    public function drop_hidden_posts($posts, $query) {
        if (is_admin() || !$query instanceof WP_Query || !$query->is_main_query() || !$query->is_feed()) {
            return $posts;
        }
        if (!class_exists('AISEO_Meta')) {
            return $posts;
        }
        $visible = array();
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            if (AISEO_Meta::post_is_noindex($post->ID) || AISEO_Meta::canonical_points_elsewhere($post)) {
                continue;
            }
            $visible[] = $post;
        }
        return $visible;
    }

    /**
     * Feed title matches the title search uses.
     *
     * @param string $title Feed title.
     * @return string
     */
    public function feed_title($title) {
        $post = get_post();
        if (!$post instanceof WP_Post) {
            return $title;
        }
        $saved = get_post_meta($post->ID, '_aiseo_meta_title', true);
        if (is_string($saved) && trim($saved) !== '') {
            return $saved;
        }
        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_title($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        return $title;
    }

    /**
     * Feed excerpt matches the description search uses.
     *
     * @param string $excerpt Feed excerpt.
     * @return string
     */
    public function feed_excerpt($excerpt) {
        $post = get_post();
        if (!$post instanceof WP_Post) {
            return $excerpt;
        }
        $saved = get_post_meta($post->ID, '_aiseo_meta_description', true);
        if (is_string($saved) && trim(wp_strip_all_tags($saved)) !== '') {
            return trim(wp_strip_all_tags($saved));
        }
        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_description($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        return $excerpt;
    }

    /**
     * Put the featured image at the start of the feed when the item does not already include it.
     *
     * @param string $content Feed content.
     * @return string
     */
    public function add_featured_image($content) {
        $post = get_post();
        if (!$post instanceof WP_Post) {
            return $content;
        }
        $thumbnail_id = (int) get_post_thumbnail_id($post);
        if ($thumbnail_id < 1) {
            return $this->prepend_content_image($post, $content);
        }
        $url = wp_get_attachment_image_url($thumbnail_id, 'full');
        if (!is_string($url) || $url === '') {
            return $this->prepend_content_image($post, $content);
        }
        if (strpos((string) $content, $url) !== false) {
            return $content;
        }
        $stored = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
        $alt = is_string($stored) ? trim($stored) : '';
        return $this->feed_img($url, $alt) . $content;
    }

    /**
     * When there is no featured image, use the first picture stored in the content.
     *
     * @param WP_Post $post    Post.
     * @param string  $content Feed content.
     * @return string
     */
    private function prepend_content_image($post, $content) {
        if (preg_match('/<img\b/i', (string) $content)) {
            return $content;
        }
        $image = $this->content_feed_image($post, (string) $content);
        if ($image === null) {
            return $content;
        }
        return $this->feed_img($image['url'], $image['alt']) . $content;
    }

    /**
     * @param WP_Post $post    Post.
     * @param string  $content Post content.
     * @return array{url:string,alt:string}|null
     */
    private function content_feed_image($post, $content) {
        if (preg_match('/\[et_pb_(?:fullwidth_)?image\b([^\]]*)\]/i', $content, $divi)
            && preg_match('/\bsrc=["\']([^"\']+)["\']/i', $divi[1], $src) && $src[1] !== '') {
            $alt = '';
            if (preg_match('/\balt=["\']([^"\']*)["\']/i', $divi[1], $alt_match)) {
                $alt = trim(html_entity_decode($alt_match[1]));
            }
            return array('url' => $src[1], 'alt' => $alt);
        }
        $attachment = $this->first_attachment_image($content, 'et_pb_gallery', 'gallery_ids');
        if ($attachment === null) {
            $attachment = $this->first_attachment_image($content, 'gallery', 'ids');
        }
        if ($attachment !== null) {
            return $attachment;
        }
        if (class_exists('AISEO_Helpers')) {
            $url = AISEO_Helpers::builder_image_url($post->ID);
            if (is_string($url) && $url !== '') {
                $alts = AISEO_Helpers::builder_image_alts($post->ID);
                $alt = (is_array($alts) && isset($alts[0]) && is_string($alts[0])) ? trim($alts[0]) : '';
                return array('url' => $url, 'alt' => $alt);
            }
        }
        return null;
    }

    /**
     * @param string $content   Post content.
     * @param string $shortcode Shortcode name.
     * @param string $attribute ID list attribute.
     * @return array{url:string,alt:string}|null
     */
    private function first_attachment_image($content, $shortcode, $attribute) {
        $pattern = '/\[' . preg_quote($shortcode, '/') . '\b([^\]]*)\]/i';
        if (!preg_match($pattern, $content, $match)) {
            return null;
        }
        if (!preg_match('/\b' . preg_quote($attribute, '/') . '=["\']([0-9,\s]+)["\']/i', $match[1], $ids)) {
            return null;
        }
        foreach (preg_split('/\s*,\s*/', $ids[1]) as $id) {
            $id = (int) $id;
            if ($id < 1) {
                continue;
            }
            $url = wp_get_attachment_image_url($id, 'full');
            if (!is_string($url) || $url === '') {
                continue;
            }
            $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
            return array(
                'url' => $url,
                'alt' => is_string($stored) ? trim($stored) : '',
            );
        }
        return null;
    }

    /**
     * @param string $url Image URL.
     * @param string $alt Alt text.
     * @return string
     */
    private function feed_img($url, $alt) {
        return '<p><img src="' . esc_url($url) . '" alt="' . esc_attr($alt) . '" /></p>';
    }

    /**
     * Add content before RSS item
     *
     * @param string $content Content
     * @return string Modified content
     */
    public function add_before_content($content) {
        $settings = $this->get_settings();
        
        if (empty($settings['before_content'])) {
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
        
        if (empty($settings['after_content'])) {
            return $content;
        }
        
        $after = $this->parse_placeholders($settings['after_content']);
        
        return $content . $after;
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
            '%post_title%' => esc_html(get_the_title($post)),
            '%post_url%' => esc_url(get_permalink($post)),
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

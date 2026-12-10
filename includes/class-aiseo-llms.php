<?php
/**
 * llms.txt for AI crawlers.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Llms {

    /**
     * Register the front-end file and the robots.txt pointer.
     */
    public function init() {
        add_action('template_redirect', array($this, 'maybe_serve'), 0);
        add_filter('robots_txt', array($this, 'robots_pointer'), 20, 2);
    }

    /**
     * @return bool
     */
    public function is_enabled() {
        $enabled = get_option('aiseo_enable_llms', '1');
        return !in_array($enabled, array(false, 0, '0', ''), true);
    }

    /**
     * Optional longer Markdown file for assistants that want full excerpts.
     *
     * @return bool
     */
    public function full_is_enabled() {
        return $this->is_enabled() && !in_array(get_option('aiseo_enable_llms_full', '0'), array(false, 0, '0', ''), true);
    }

    /**
     * @param string $output Existing robots.txt body.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function robots_pointer($output, $public) {
        if (!$public || !$this->is_enabled()) {
            return $output;
        }
        $output = rtrim($output) . "\n\n# llms.txt: " . esc_url_raw(home_url('/llms.txt')) . "\n";
        if ($this->full_is_enabled()) {
            $output .= '# llms-full.txt: ' . esc_url_raw(home_url('/llms-full.txt')) . "\n";
        }
        return $output;
    }

    /**
     * Serve /llms.txt.
     */
    public function maybe_serve() {
        $requested = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        if (strpos($requested, 'llms') === false) {
            return;
        }
        $serve_full = $this->full_is_enabled() && $this->is_request('/llms-full.txt');
        if (!$this->is_enabled() || (!$this->is_request('/llms.txt') && !$serve_full)) {
            return;
        }
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo $serve_full ? $this->document_full() : $this->document(); // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- plain text we assembled.
        exit;
    }

    /**
     * @param string $path Request path to match.
     * @return bool
     */
    private function is_request($path) {
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $current = wp_parse_url($requested, PHP_URL_PATH);
        return untrailingslashit((string) $current) === untrailingslashit($path);
    }

    /**
     * Plain text, including Elementor, Divi, and Bricks.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private function plain_text($post) {
        if (class_exists('AISEO_Helpers')) {
            return AISEO_Helpers::post_plain_text($post);
        }
        return $post instanceof WP_Post ? wp_strip_all_tags($post->post_content) : '';
    }

    /**
     * Published posts that search and AI crawlers are allowed to use.
     *
     * @param string $post_type Post type.
     * @param int    $limit     Maximum posts to return.
     * @return WP_Post[]
     */
    private function listed_posts($post_type, $limit) {
        $exclude = array();
        if ($post_type === 'page' && function_exists('wc_get_page_id')) {
            foreach (array('cart', 'checkout', 'myaccount') as $page) {
                $page_id = (int) wc_get_page_id($page);
                if ($page_id > 0) {
                    $exclude[] = $page_id;
                }
            }
        }
        $posts = get_posts(array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => min(500, max($limit, $limit * 4)),
            'orderby' => 'modified',
            'order' => 'DESC',
            'has_password' => false,
            'post__not_in' => $exclude,
            'meta_query' => array(
                'relation' => 'AND',
                array(
                    'relation' => 'OR',
                    array(
                        'key' => '_aiseo_noindex',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key' => '_aiseo_noindex',
                        'value' => array('1', 'true'),
                        'compare' => 'NOT IN',
                    ),
                ),
                array(
                    'relation' => 'OR',
                    array(
                        'key' => '_aiseo_robots_index',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key' => '_aiseo_robots_index',
                        'value' => 'noindex',
                        'compare' => '!=',
                    ),
                ),
            ),
        ));
        $visible = array();
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            if ($this->is_noindex($post->ID) || (class_exists('AISEO_Meta') && AISEO_Meta::canonical_points_elsewhere($post))) {
                continue;
            }
            $visible[] = $post;
            if (count($visible) >= $limit) {
                break;
            }
        }
        return $visible;
    }

    /**
     * @param int $post_id Post ID.
     * @return bool
     */
    private function is_noindex($post_id) {
        if (class_exists('AISEO_Meta')) {
            return AISEO_Meta::post_is_noindex($post_id);
        }
        return in_array(get_post_meta($post_id, '_aiseo_noindex', true), array(true, 1, '1'), true);
    }

    /**
     * Public post types included in llms.txt.
     *
     * @return string[]
     */
    public function included_post_types() {
        $all = get_post_types(array('public' => true), 'names');
        unset($all['attachment']);
        $all = array_values($all);
        $saved = get_option('aiseo_llms_types', null);
        if (! is_array($saved)) {
            return $all;
        }
        return array_values(array_intersect($saved, $all));
    }

    /**
     * Max items per post type, 1–500.
     *
     * @return int
     */
    public function item_limit() {
        $limit = absint(get_option('aiseo_llms_limit', 100));
        if ($limit < 1) {
            $limit = 100;
        }
        if ($limit > 500) {
            $limit = 500;
        }
        return $limit;
    }

    /**
     * Markdown document of the site's public posts and pages.
     *
     * @return string
     */
    public function document() {
        $lines = array('# ' . wp_strip_all_tags(get_bloginfo('name')));
        $tagline = wp_strip_all_tags(get_bloginfo('description'));
        if ($tagline !== '') {
            $lines[] = '> ' . $tagline;
        }
        $lines[] = '';

        $extra = get_option('aiseo_llms_extra', '');
        if (is_string($extra) && trim($extra) !== '') {
            $lines[] = trim($extra);
            $lines[] = '';
        }

        $objects = get_post_types(array('public' => true), 'objects');
        $limit = $this->item_limit();
        foreach ($this->included_post_types() as $post_type) {
            if (! isset($objects[$post_type])) {
                continue;
            }
            $heading = wp_strip_all_tags($objects[$post_type]->labels->name);
            $posts = $this->listed_posts($post_type, $limit);
            $items = array();
            foreach ($posts as $post) {
                $summary = get_post_meta($post->ID, '_aiseo_meta_description', true);
                if (!is_string($summary) || trim(wp_strip_all_tags($summary)) === '') {
                    $summary = class_exists('AISEO_Title_Templates') ? (new AISEO_Title_Templates())->format_post_description($post) : '';
                }
                if (!is_string($summary) || trim(wp_strip_all_tags($summary)) === '') {
                    $summary = $post->post_excerpt !== '' ? $post->post_excerpt : wp_trim_words($this->plain_text($post), 30, '');
                }
                $summary = trim(preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $summary)));
                $line = '- [' . $this->link_label($post) . '](' . get_permalink($post) . ')';
                if ($summary !== '') {
                    $line .= ': ' . $summary;
                }
                $items[] = $line;
            }
            if ($items) {
                $lines[] = '## ' . $heading;
                $lines[] = '';
                $lines = array_merge($lines, $items);
                $lines[] = '';
            }
        }

        return implode("\n", $lines);
    }

    /**
     * Longer Markdown file with 120-word excerpts (AIOSEO llms-full.txt equivalent).
     *
     * @return string
     */
    public function document_full() {
        $lines = array($this->document(), '', '---', '', '# Full excerpts', '');
        $objects = get_post_types(array('public' => true), 'objects');
        $limit = $this->item_limit();
        foreach ($this->included_post_types() as $post_type) {
            if (!isset($objects[$post_type])) {
                continue;
            }
            $posts = $this->listed_posts($post_type, $limit);
            $items = array();
            foreach ($posts as $post) {
                $excerpt = wp_trim_words($this->plain_text($post), 120, '');
                $title = $this->link_label($post);
                $block = '### [' . $title . '](' . get_permalink($post) . ')';
                if ($excerpt !== '') {
                    $block .= "\n\n" . $excerpt;
                }
                $items[] = $block;
            }
            if ($items) {
                $lines[] = '## ' . wp_strip_all_tags($objects[$post_type]->labels->name);
                $lines[] = '';
                $lines[] = implode("\n\n", $items);
                $lines[] = '';
            }
        }
        return implode("\n", $lines);
    }

    /**
     * Link text for a post. A saved SEO title is used when the user set one.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private function link_label($post) {
        $saved = get_post_meta($post->ID, '_aiseo_meta_title', true);
        $label = (is_string($saved) && trim($saved) !== '') ? $saved : $post->post_title;
        return str_replace(array('[', ']'), '', wp_strip_all_tags((string) $label));
    }
}

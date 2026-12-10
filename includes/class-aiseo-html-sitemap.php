<?php
/**
 * HTML sitemap shortcode, matching Rank Math / SEOPress visitor sitemaps.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Html_Sitemap {

    /**
     * Register the shortcode.
     */
    public function init() {
        add_shortcode('aiseo_html_sitemap', array($this, 'shortcode'));
    }

    /**
     * Render a grouped list of public, indexable posts.
     *
     * @param array|string $atts Shortcode attributes.
     * @return string
     */
    public function shortcode($atts) {
        $atts = shortcode_atts(
            array(
                'limit' => 100,
            ),
            $atts,
            'aiseo_html_sitemap'
        );
        $limit = absint($atts['limit']);
        if ($limit < 1) {
            $limit = 100;
        }
        if ($limit > 200) {
            $limit = 200;
        }

        $types = get_post_types(array('public' => true), 'objects');
        unset($types['attachment']);
        if (!$types) {
            return '';
        }

        $html = '<nav class="aiseo-html-sitemap" aria-label="' . esc_attr__('HTML sitemap', 'seo-wordpress') . '">';
        foreach ($types as $name => $object) {
            $posts = get_posts(array(
                'post_type' => $name,
                'post_status' => 'publish',
                'posts_per_page' => $limit,
                'orderby' => 'title',
                'order' => 'ASC',
                'has_password' => false,
                'no_found_rows' => true,
            ));
            $items = '';
            foreach ($posts as $post) {
                $exclude = get_post_meta($post->ID, '_aiseo_exclude_sitemap', true);
                if ((class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($post->ID) || AISEO_Meta::canonical_points_elsewhere($post))) || in_array($exclude, array(true, 1, '1'), true)) {
                    continue;
                }
                $url = get_permalink($post);
                if (!is_string($url) || $url === '') {
                    continue;
                }
                $items .= '<li><a href="' . esc_url($url) . '">' . esc_html(get_the_title($post)) . '</a></li>';
            }
            if ($items === '') {
                continue;
            }
            $label = isset($object->labels->name) ? $object->labels->name : $name;
            $html .= '<section class="aiseo-html-sitemap-group">';
            $html .= '<h2>' . esc_html($label) . '</h2>';
            $html .= '<ul>' . $items . '</ul>';
            $html .= '</section>';
        }
        $html .= $this->taxonomy_groups($limit);
        $html .= $this->author_group($limit);
        $html .= '</nav>';

        return $html;
    }

    /**
     * Indexable categories and tags. Hidden archives are left out.
     *
     * @param int $limit Maximum terms per taxonomy.
     * @return string
     */
    private function taxonomy_groups($limit) {
        $taxonomies = get_taxonomies(array('public' => true), 'objects');
        $skip = array('post_format', 'product_visibility', 'product_shipping_class', 'product_type');
        $html = '';
        foreach ($taxonomies as $name => $object) {
            if (in_array($name, $skip, true) || $this->taxonomy_hidden($name)) {
                continue;
            }
            $terms = get_terms(array(
                'taxonomy' => $name,
                'hide_empty' => true,
                'number' => $limit,
                'orderby' => 'name',
                'order' => 'ASC',
            ));
            if (is_wp_error($terms) || !$terms) {
                continue;
            }
            $items = '';
            foreach ($terms as $term) {
                if (!$term instanceof WP_Term || $this->term_hidden($term)) {
                    continue;
                }
                $url = get_term_link($term);
                if (is_wp_error($url) || !is_string($url) || $url === '') {
                    continue;
                }
                $items .= '<li><a href="' . esc_url($url) . '">' . esc_html($term->name) . '</a></li>';
            }
            if ($items === '') {
                continue;
            }
            $label = isset($object->labels->name) ? $object->labels->name : $name;
            $html .= '<section class="aiseo-html-sitemap-group">';
            $html .= '<h2>' . esc_html($label) . '</h2>';
            $html .= '<ul>' . $items . '</ul>';
            $html .= '</section>';
        }
        return $html;
    }

    /**
     * Indexable author archives. Hidden authors are left out.
     *
     * @param int $limit Maximum authors.
     * @return string
     */
    private function author_group($limit) {
        if ($this->authors_hidden()) {
            return '';
        }
        $types = array('post');
        if (post_type_exists('product')) {
            $types[] = 'product';
        }
        $users = get_users(array(
            'has_published_posts' => $types,
            'number' => $limit,
            'orderby' => 'display_name',
            'order' => 'ASC',
        ));
        if (!$users) {
            return '';
        }
        $ids = array();
        foreach ($users as $user) {
            if ($user instanceof WP_User) {
                $ids[] = (int) $user->ID;
            }
        }
        if ($ids) {
            update_meta_cache('user', $ids);
        }
        $items = '';
        foreach ($users as $user) {
            if (!$user instanceof WP_User) {
                continue;
            }
            if (in_array(get_user_meta($user->ID, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
                continue;
            }
            $url = get_author_posts_url($user->ID);
            if (!is_string($url) || $url === '') {
                continue;
            }
            $name = $user->display_name !== '' ? $user->display_name : $user->user_login;
            $items .= '<li><a href="' . esc_url($url) . '">' . esc_html($name) . '</a></li>';
        }
        if ($items === '') {
            return '';
        }
        $html = '<section class="aiseo-html-sitemap-group">';
        $html .= '<h2>' . esc_html__('Authors', 'seo-wordpress') . '</h2>';
        $html .= '<ul>' . $items . '</ul>';
        $html .= '</section>';
        return $html;
    }

    /**
     * @return bool
     */
    private function authors_hidden() {
        if (!class_exists('AISEO_Robots')) {
            return false;
        }
        $settings = (new AISEO_Robots())->get_settings();
        return !empty($settings['noindex_author_archives']);
    }

    /**
     * @param string $taxonomy Taxonomy name.
     * @return bool
     */
    private function taxonomy_hidden($taxonomy) {
        if (!class_exists('AISEO_Robots')) {
            return false;
        }
        $settings = (new AISEO_Robots())->get_settings();
        if ($taxonomy === 'category') {
            return !empty($settings['noindex_categories']);
        }
        if ($taxonomy === 'post_tag') {
            return !empty($settings['noindex_tags']);
        }
        return false;
    }

    /**
     * @param WP_Term $term Term.
     * @return bool
     */
    private function term_hidden($term) {
        if (!class_exists('AISEO_Taxonomy_SEO')) {
            return false;
        }
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
        if (!empty($meta['noindex'])) {
            return true;
        }
        $canonical = isset($meta['canonical']) && is_string($meta['canonical']) ? trim($meta['canonical']) : '';
        if ($canonical === '' || !class_exists('AISEO_Meta')) {
            return false;
        }
        $link = get_term_link($term);
        return !is_wp_error($link) && is_string($link) && !AISEO_Meta::urls_are_same($canonical, $link);
    }
}

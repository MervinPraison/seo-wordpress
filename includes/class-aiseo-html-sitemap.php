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
        $atts = shortcode_atts(array(
            'limit' => 100, 'post_types' => '', 'taxonomies' => '', 'authors' => '0',
        ), $atts, 'aiseo_html_sitemap');
        $limit = min(1000, absint($atts['limit']) ?: 100);
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only public pagination.
        $page = isset($_GET['aiseo_map_page']) && is_string($_GET['aiseo_map_page'])
            ? max(1, min(999999, absint(wp_unslash($_GET['aiseo_map_page'])))) : 1;
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $types = get_post_types(array('public' => true), 'objects');
        unset($types['attachment']);
        if ($atts['post_types'] !== '') {
            $types = array_intersect_key($types, array_flip(wp_parse_slug_list($atts['post_types'])));
        }

        $map = new AISEO_Sitemap();
        $html = '<nav class="aiseo-html-sitemap" aria-label="' . esc_attr__('HTML sitemap', 'seo-wordpress') . '">';
        $more = false;
        foreach ($types as $name => $object) {
            if (!is_post_type_viewable($object)) {
                continue;
            }
            $items = '';
            if ($page === 1 && $object->has_archive) {
                $items .= $this->item($map->post_type_archive_sitemap_url($object), $object->labels->archives);
            }
            if (!AISEO_Robots::singular_type_is_noindex($name)) {
                $query = $map->query_posts_for_map(array_merge($map->post_args($name), array(
                    'posts_per_page' => $limit, 'paged' => $page, 'orderby' => array('title' => 'ASC', 'ID' => 'ASC'),
                    'no_found_rows' => false,
                )));
                $more = $more || $query->max_num_pages > $page;
                $map->prime_post_routes($query->posts, false);
                foreach ($query->posts as $post) {
                    if (!AISEO_Meta::post_is_noindex($post->ID)) {
                        $items .= $this->item($map->post_sitemap_url($post, false), get_the_title($post));
                    }
                }
            }
            $html .= $this->section($object->labels->name, $items);
        }
        $offset = ($page - 1) * $limit;
        foreach (array_intersect(wp_parse_slug_list($atts['taxonomies']), $map->get_enabled_taxonomies()) as $taxonomy) {
            $terms = get_terms(array(
                'taxonomy' => $taxonomy, 'hide_empty' => true, 'orderby' => 'term_id',
                'number' => $limit + 1, 'offset' => $offset,
            ));
            if (is_wp_error($terms)) {
                continue;
            }
            $more = $more || count($terms) > $limit;
            $items = '';
            $terms = array_slice($terms, 0, $limit);
            $map->prime_term_routes($terms, false);
            foreach ($terms as $term) {
                $entry = $map->term_entry($term);
                if ($entry) {
                    $items .= $this->item($entry['url'], $term->name);
                }
            }
            $html .= $this->section(get_taxonomy($taxonomy)->labels->name, $items);
        }
        $author_args = $map->author_args();
        if ((string) $atts['authors'] === '1' && $author_args['has_published_posts']) {
            $users = get_users(array_merge($author_args, array(
                'number' => $limit + 1, 'offset' => $offset, 'fields' => array('ID', 'display_name'),
            )));
            $more = $more || count($users) > $limit;
            $items = '';
            $users = array_slice($users, 0, $limit);
            cache_users(wp_list_pluck($users, 'ID'));
            $map->prime_author_routes($users);
            foreach ($users as $user) {
                $entry = $map->author_entry($user->ID);
                if ($entry) {
                    $items .= $this->item($entry['url'], $user->display_name);
                }
            }
            $html .= $this->section(__('Authors', 'seo-wordpress'), $items);
        }
        if ($page > 1) {
            $html .= '<a rel="prev" href="' . esc_url(add_query_arg('aiseo_map_page', $page - 1)) . '">' . esc_html__('Previous page', 'seo-wordpress') . '</a> ';
        }
        if ($more) {
            $html .= '<a rel="next" href="' . esc_url(add_query_arg('aiseo_map_page', $page + 1)) . '">' . esc_html__('Next page', 'seo-wordpress') . '</a>';
        }
        return $html . '</nav>';
    }

    private function item($url, $label) {
        return $url ? '<li><a href="' . esc_url($url) . '">' . esc_html($label) . '</a></li>' : '';
    }

    private function section($label, $items) {
        return $items === '' ? '' : '<section class="aiseo-html-sitemap-group"><h2>' . esc_html($label)
            . '</h2><ul>' . $items . '</ul></section>';
    }
}

<?php
/**
 * Optional short permalinks for hierarchical taxonomy archives.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Taxonomy_Base {
    const OPTION_KEY = 'aiseo_strip_term_bases';

    public function init() {
        add_filter('rewrite_rules_array', array($this, 'add_rules'));
        add_filter('term_link', array($this, 'term_link'), 10, 2);
        foreach (array('created_term', 'edited_term', 'delete_term') as $hook) {
            add_action($hook, array($this, 'term_changed'), 10, 3);
        }
        add_action('post_updated', array($this, 'post_changed'), 10, 3);
        add_action('transition_post_status', array($this, 'status_changed'), 10, 3);
        add_action('deleted_post', array($this, 'deleted_post'), 10, 2);
        add_action('update_option_' . self::OPTION_KEY, array($this, 'invalidate'));
        add_action('add_option_' . self::OPTION_KEY, array($this, 'invalidate'));
        add_action('delete_option_' . self::OPTION_KEY, array($this, 'invalidate'));
    }

    public static function supported() {
        return array_filter(get_taxonomies(array('public' => true, 'hierarchical' => true), 'objects'), static function ($type) {
            return $type->rewrite && is_taxonomy_viewable($type);
        });
    }

    public static function selected() {
        return array_intersect(array_keys(self::supported()), (array) get_option(self::OPTION_KEY, array()));
    }

    public function invalidate() {
        // Core rebuilds the rules on demand, after all post types and taxonomies are registered.
        delete_option('rewrite_rules');
    }

    public function term_changed($id, $tt_id, $taxonomy) {
        if (in_array($taxonomy, (array) get_option(self::OPTION_KEY, array()), true)) {
            $this->invalidate();
        }
    }

    public function post_changed($id, $after, $before) {
        if ($after->post_status === 'publish' && ($after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent)) {
            $this->deleted_post($id, $after);
        }
    }

    public function status_changed($new, $old, $post) {
        if ($new !== $old && ($new === 'publish' || $old === 'publish')) {
            $this->deleted_post($post->ID, $post);
        }
    }

    public function deleted_post($id, $post = null) {
        if (get_option(self::OPTION_KEY) && $post instanceof WP_Post && is_post_type_viewable($post->post_type)) {
            $this->invalidate();
        }
    }

    private function term_path($term) {
        $parts = array($term->slug);
        foreach (get_ancestors($term->term_id, $term->taxonomy, 'taxonomy') as $id) {
            $parent = get_term($id, $term->taxonomy);
            if ($parent instanceof WP_Term) {
                array_unshift($parts, $parent->slug);
            }
        }
        return implode('/', $parts);
    }

    private function term_query($term) {
        return 'index.php?taxonomy=' . $term->taxonomy . '&term=' . $term->slug;
    }

    public function term_link($url, $term) {
        if (!in_array($term->taxonomy, (array) get_option(self::OPTION_KEY, array()), true) || !get_option('permalink_structure')) {
            return $url;
        }
        // Advertise a short address only when the installed rule resolves this exact term.
        $path = $this->term_path($term);
        global $wp_rewrite;
        $rules = get_option('rewrite_rules', array());
        if (!$rules && did_action('wp_loaded') && !doing_filter('rewrite_rules_array')) {
            $rules = $wp_rewrite->wp_rewrite_rules();
        }
        $key = '^' . preg_quote($path, '#') . '/?$';
        return isset($rules[$key]) && $rules[$key] === $this->term_query($term)
            ? home_url(user_trailingslashit($path, 'category')) : $url;
    }

    public function add_rules($rules) {
        global $wp_rewrite;
        $selected = self::selected();
        if (!$selected) {
            return $rules;
        }
        $short = array();
        $taken = array();
        $types = array_values(get_post_types(array('public' => true), 'names'));
        foreach ($selected as $taxonomy) {
            $terms = get_terms(array('taxonomy' => $taxonomy, 'hide_empty' => false));
            if (is_wp_error($terms)) {
                continue;
            }
            foreach ($terms as $term) {
                $path = $this->term_path($term);
                $key = '^' . preg_quote($path, '#');
                $match = $key . '/?$';
                if (isset($taken[$path])) {
                    // Colliding taxonomies both retain the base.
                    unset($short[$match], $short[$key . '/' . $wp_rewrite->pagination_base . '/([0-9]+)/?$'], $short[$key . '/feed/?$']);
                    continue;
                }
                $taken[$path] = true;
                if (get_page_by_path($path, OBJECT, $types) || $this->reserved($path, $rules)) {
                    continue;
                }
                $query = $this->term_query($term);
                $short[$match] = $query;
                $short[$key . '/' . $wp_rewrite->pagination_base . '/([0-9]+)/?$'] = $query . '&paged=$matches[1]';
                $short[$key . '/feed/?$'] = $query . '&feed=feed';
            }
        }
        return $short + $rules;
    }

    private function reserved($path, $rules) {
        foreach ($rules as $pattern => $query) {
            if (preg_match('#^' . $pattern . '#', $path)) {
                // A generic page or post pattern can yield to a term after the post lookup above.
                return !preg_match('/[?&](pagename|name|attachment)=\$matches\[/', $query);
            }
        }
        return false;
    }
}

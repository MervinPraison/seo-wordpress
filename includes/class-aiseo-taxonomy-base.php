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
    const RULES_VERSION_OPTION = 'aiseo_short_taxonomy_rules_version';
    private const RULES_VERSION = '2';
    private $legacy_term_link = false;
    private $legacy_deletions = array();

    public function init() {
        add_filter('rewrite_rules_array', array($this, 'add_rules'));
        add_filter('term_link', array($this, 'term_link'), 10, 2);
        add_action('wp_loaded', array($this, 'maybe_refresh_rules'));
        add_action('template_redirect', array($this, 'redirect_legacy_archive'), 9);
        foreach (array('created_term', 'edited_term', 'delete_term') as $hook) {
            add_action($hook, array($this, 'term_changed'), 10, 3);
        }
        add_action('post_updated', array($this, 'post_changed'), 10, 3);
        add_action('transition_post_status', array($this, 'status_changed'), 10, 3);
        add_action('delete_post', array($this, 'remember_legacy_deletion'), 10, 2);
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

    public function maybe_refresh_rules() {
        if (get_option(self::OPTION_KEY) && get_option(self::RULES_VERSION_OPTION) !== self::RULES_VERSION) {
            $this->invalidate();
            update_option(self::RULES_VERSION_OPTION, self::RULES_VERSION, false);
        }
    }

    public function term_changed($id, $tt_id, $taxonomy) {
        if (in_array($taxonomy, (array) get_option(self::OPTION_KEY, array()), true)) {
            $this->invalidate();
        }
    }

    public function post_changed($id, $after, $before) {
        if ($after->post_status === 'publish' && ($after->post_name !== $before->post_name || $after->post_parent !== $before->post_parent)) {
            $this->invalidate_for_viewable_post($after);
        }
    }

    public function status_changed($new, $old, $post) {
        if ($new !== $old && ($new === 'publish' || $old === 'publish')) {
            $this->invalidate_for_viewable_post($post);
        }
    }

    public function remember_legacy_deletion($id, $post = null) {
        // WordPress 5.4 passes only the ID. Look up the post before core deletes the row.
        if ($post !== null || !get_option(self::OPTION_KEY)) {
            return;
        }
        $post = get_post($id);
        if ($post instanceof WP_Post && is_post_type_viewable($post->post_type)) {
            $this->legacy_deletions[get_current_blog_id()][$id] = true;
        }
    }

    public function deleted_post($id, $post = null) {
        if ($post instanceof WP_Post) {
            $this->invalidate_for_viewable_post($post);
            return;
        }
        $blog_id = get_current_blog_id();
        $was_viewable = !empty($this->legacy_deletions[$blog_id][$id]);
        unset($this->legacy_deletions[$blog_id][$id]);
        if ($was_viewable && get_option(self::OPTION_KEY)) {
            $this->invalidate();
        }
    }

    private function invalidate_for_viewable_post($post) {
        if (get_option(self::OPTION_KEY) && $post instanceof WP_Post && is_post_type_viewable($post->post_type)) {
            $this->invalidate();
        }
    }

    private static function term_path($term) {
        $parts = array($term->slug);
        foreach (get_ancestors($term->term_id, $term->taxonomy, 'taxonomy') as $id) {
            $parent = get_term($id, $term->taxonomy);
            if ($parent instanceof WP_Term) {
                array_unshift($parts, $parent->slug);
            }
        }
        global $wp_rewrite;
        $prefix = $wp_rewrite->using_index_permalinks() ? $wp_rewrite->index . '/' : '';
        return $prefix . implode('/', $parts);
    }

    private static function term_query($term) {
        return 'index.php?taxonomy=' . $term->taxonomy . '&term=' . $term->slug;
    }

    private static function rewrite_prefix($path) {
        global $wp_rewrite;
        if (!$wp_rewrite->using_index_permalinks()) {
            return '^' . preg_quote($path, '#');
        }
        $index = $wp_rewrite->index;
        // Core checks the literal filename prefix before prepending it to PATH_INFO.
        return $index . '(?<=' . preg_quote($index, '#') . ')' . preg_quote(substr($path, strlen($index)), '#');
    }

    public function term_link($url, $term) {
        return $this->legacy_term_link ? $url : (self::short_term_url($term) ?: $url);
    }

    private static function short_term_url($term) {
        if (!in_array($term->taxonomy, (array) get_option(self::OPTION_KEY, array()), true) || !get_option('permalink_structure')) {
            return '';
        }
        // Advertise a short address only when the installed rule resolves this exact term.
        $path = self::term_path($term);
        global $wp_rewrite;
        $rules = get_option('rewrite_rules', array());
        if (!$rules && did_action('wp_loaded') && !doing_filter('rewrite_rules_array')) {
            $rules = $wp_rewrite->wp_rewrite_rules();
        }
        $key = self::rewrite_prefix($path) . '/?$';
        return isset($rules[$key]) && $rules[$key] === self::term_query($term)
            ? home_url(user_trailingslashit($path, 'category')) : '';
    }

    /** A managed redirect yields to a short taxonomy route that owns its source path. */
    public static function resolves_short_path($source_path) {
        if (!get_option(self::OPTION_KEY) || !get_option('permalink_structure')) {
            return false;
        }
        $home_path = trailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
        if (strpos($source_path, $home_path) !== 0) {
            return false;
        }
        $path = substr($source_path, strlen($home_path));
        global $wp_rewrite;
        $query = self::matching_query($path, $wp_rewrite->wp_rewrite_rules());
        if (!preg_match('/^index\.php\?taxonomy=([^&]+)&term=([^&]+)(?:&(feed|paged)=\$matches\[1\])?$/D', $query, $matches)) {
            return false;
        }
        $term = get_term_by('slug', $matches[2], $matches[1]);
        if (!$term || self::short_term_url($term) === '') {
            return false;
        }
        $term_path = self::term_path($term);
        return empty($matches[3]) ? $path === $term_path : strpos($path, $term_path . '/') === 0;
    }

    public function redirect_legacy_archive() {
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_key(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if (!in_array($method, array('get', 'head'), true) || (!is_category() && !is_tax())
            || is_404() || is_preview() || is_search() || is_embed() || is_trackback() || !isset($_SERVER['REQUEST_URI'])) {
            return;
        }
        $term = get_queried_object();
        if (!$term instanceof WP_Term) {
            return;
        }
        // Use WordPress redirect sanitization to preserve the request query.
        $request = wp_parse_url(wp_sanitize_redirect(wp_unslash($_SERVER['REQUEST_URI'])));
        $destination = $this->legacy_redirect_url($term, $request);
        if ($destination !== '' && wp_safe_redirect($destination, 301, 'Praison AI SEO')) {
            exit;
        }
    }

    private function legacy_redirect_url($term, $request) {
        $short = self::short_term_url($term);
        if ($short === '' || empty($request['path'])) {
            return '';
        }
        $this->legacy_term_link = true;
        try {
            $legacy = get_term_link($term);
        } finally {
            $this->legacy_term_link = false;
        }
        $legacy_path = is_string($legacy) ? wp_parse_url($legacy, PHP_URL_PATH) : '';
        if (!$legacy_path || wp_parse_url($legacy, PHP_URL_HOST) !== wp_parse_url($short, PHP_URL_HOST)) {
            return '';
        }
        $base = untrailingslashit($legacy_path);
        $path = untrailingslashit($request['path']);
        if (!$base || ($path !== $base && strpos($path, $base . '/') !== 0)) {
            return '';
        }
        $suffix = substr($path, strlen($base));
        $short_path = untrailingslashit(wp_parse_url($short, PHP_URL_PATH));
        if ($path === $short_path . $suffix) {
            return '';
        }
        $route = self::matching_query(self::term_path($term) . $suffix, get_option('rewrite_rules', array()));
        $query = self::term_query($term);
        if ($route !== $query && $route !== $query . '&paged=$matches[1]' && $route !== $query . '&feed=$matches[1]') {
            return '';
        }
        // An endpoint can have the same path as another nested term.
        if (($suffix === '') !== ($route === $query)) {
            return '';
        }
        $type = strpos($route, '&feed=') !== false ? 'feed' : 'paged';
        $target = $suffix !== '' ? trailingslashit($short) . user_trailingslashit(ltrim($suffix, '/'), $type) : $short;
        return isset($request['query']) && $request['query'] !== '' ? $target . '?' . $request['query'] : $target;
    }

    public function add_rules($rules) {
        global $wp_rewrite;
        $selected = self::selected();
        if (!$selected) {
            return $rules;
        }
        $short = array();
        $taken = array();
        $endpoints = array();
        $types = array_values(array_filter(get_post_types(array(), 'names'), 'is_post_type_viewable'));
        $feed_paths = $this->published_paths($types, $wp_rewrite->feeds);
        $feed_base = preg_quote($wp_rewrite->feed_base, '#');
        $pagination = preg_quote($wp_rewrite->pagination_base, '#');
        foreach ($selected as $taxonomy) {
            $terms = get_terms(array('taxonomy' => $taxonomy, 'hide_empty' => false));
            if (is_wp_error($terms)) {
                continue;
            }
            foreach ($terms as $term) {
                $path = self::term_path($term);
                $key = self::rewrite_prefix($path);
                $match = $key . '/?$';
                if (isset($taken[$path])) {
                    // Colliding taxonomies both retain the base.
                    unset($short[$match], $endpoints[$path]);
                    continue;
                }
                $taken[$path] = true;
                if ($this->reserved($path, $rules) || isset($this->published_paths($types, array(basename($path)))[$this->home_path($path)])) {
                    continue;
                }
                $query = self::term_query($term);
                $short[$match] = $query;
                $endpoints[$path] = array(
                    $key . '/' . $pagination . '/([0-9]+)/?$' => $query . '&paged=$matches[1]',
                );
                foreach (array('' => $key, '/' . $wp_rewrite->feed_base => $key . '/' . $feed_base) as $suffix => $prefix) {
                    $pattern = $this->feed_pattern($path . $suffix, $wp_rewrite->feeds, $rules, $feed_paths);
                    if ($pattern !== '') {
                        $endpoints[$path][$prefix . '/(' . $pattern . ')/?$'] = $query . '&feed=$matches[1]';
                    }
                }
            }
        }
        foreach ($endpoints as $term_rules) {
            $short += $term_rules;
        }
        return $short + $rules;
    }

    private function feed_pattern($base, $names, $rules, $published) {
        $available = array();
        foreach ($names as $feed) {
            $path = $base . '/' . $feed;
            if (!isset($published[$this->home_path($path)]) && !$this->reserved($path, $rules)) {
                $available[] = preg_quote($feed, '#');
            }
        }
        return implode('|', $available);
    }

    private function home_path($path) {
        return untrailingslashit(wp_parse_url(home_url('/' . $path), PHP_URL_PATH));
    }

    private function published_paths($types, $names) {
        if (!$types || !$names) {
            return array();
        }
        $paths = array();
        $posts = get_posts(array(
            'post_type' => $types,
            'post_status' => array('publish', 'inherit'),
            'post_name__in' => $names,
            'numberposts' => -1,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        ));
        foreach ($posts as $post) {
            $path = wp_parse_url(get_permalink($post), PHP_URL_PATH);
            if ($path && get_post_status($post) === 'publish') {
                $paths[untrailingslashit($path)] = true;
            }
        }
        return $paths;
    }

    private function reserved($path, $rules) {
        $query = self::matching_query($path, $rules);
        // A generic page or post pattern can yield to a term after the post lookup.
        return $query !== '' && !preg_match('/[?&](pagename|name|attachment)=\$matches\[/', $query);
    }

    private static function matching_query($path, $rules) {
        // Use a delimiter outside the characters in rewrite patterns.
        $delimiter = chr(31);
        foreach ($rules as $pattern => $query) {
            if (preg_match($delimiter . '^' . $pattern . $delimiter, $path)) {
                return $query;
            }
        }
        return '';
    }
}

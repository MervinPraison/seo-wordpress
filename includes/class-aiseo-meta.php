<?php
/**
 * AISEO Meta Tags Handler
 *
 * Injects SEO meta tags into page <head>
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Meta {
    
    /**
     * Initialize meta tags handler
     */
    public function init($public_output = true) {
        add_action('show_user_profile', array($this, 'render_author_seo_fields'));
        add_action('edit_user_profile', array($this, 'render_author_seo_fields'));
        add_action('personal_options_update', array($this, 'save_author_seo_fields'));
        add_action('edit_user_profile_update', array($this, 'save_author_seo_fields'));
        add_action('init', array($this, 'register_editor_meta'), 20);

        if (!$public_output) {
            return;
        }

        // Hook into wp_head to inject meta tags
        add_action('wp_head', array($this, 'inject_meta_tags'), 1);
        add_action('wp_head', array($this, 'output_author_description'), 2);
        add_action('wp_head', array($this, 'output_post_type_description'), 2);
        add_action('wp_head', array($this, 'output_date_description'), 2);
        add_action('wp_head', array($this, 'output_archive_canonical'), 2);
        add_filter('wp_robots', array($this, 'filter_post_robots'), 20);
        // Filter document title
        add_filter('pre_get_document_title', array($this, 'filter_document_title'), 10, 1);
        add_filter('wp_title', array($this, 'filter_wp_title'), 10, 3);
        add_filter('pre_get_document_title', array($this, 'filter_saved_seo_title'), PHP_INT_MAX);
        if (version_compare(get_bloginfo('version'), '5.8', '>=')) {
            // WordPress 5.8+ has joined the title parts at this priority.
            add_filter('document_title', array($this, 'filter_saved_seo_title'), PHP_INT_MAX);
        } else {
            add_filter('document_title_parts', array($this, 'filter_generated_seo_title'), PHP_INT_MAX);
        }
        add_filter('wp_title', array($this, 'filter_saved_seo_title'), PHP_INT_MAX);
        add_action('wp_head', array($this, 'output_virtual_description'), 2);
        
        // Replace the core canonical. WordPress handles robots output starting with 5.7.
        remove_action('wp_head', 'rel_canonical');
        if (!function_exists('wp_robots')) {
            remove_action('wp_head', 'noindex', 1);
            add_action('wp_head', array($this, 'output_legacy_robots'), 1);
        }
    }

    /**
     * Expose SEO fields to the block editor REST API.
     */
    public function register_editor_meta() {
        $types = get_post_types(array('show_in_rest' => true), 'names');
        unset($types['attachment']);
        $fields = array(
            '_aiseo_meta_title' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_meta_description' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
            ),
            '_aiseo_focus_keyword' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_additional_keywords' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
            ),
            '_aiseo_noindex' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_nofollow' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_noarchive' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_nosnippet' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_noimageindex' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_exclude_sitemap' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_cornerstone' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_canonical_url' => array(
                'type' => 'string',
                'sanitize_callback' => 'esc_url_raw',
            ),
            '_aiseo_breadcrumb_title' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_og_title' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_og_description' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_textarea_field',
            ),
            '_aiseo_og_image' => array(
                'type' => 'integer',
                'sanitize_callback' => 'absint',
            ),
            '_aiseo_twitter_card_type' => array(
                'type' => 'string',
                'sanitize_callback' => array($this, 'sanitize_twitter_card_meta'),
            ),
            '_aiseo_schema_type' => array(
                'type' => 'string',
                'sanitize_callback' => array($this, 'sanitize_schema_type_meta'),
            ),
            '_aiseo_event_start' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_event_location' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_job_location' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_job_type' => array(
                'type' => 'string',
                'sanitize_callback' => array($this, 'sanitize_job_type_meta'),
            ),
            '_aiseo_job_through' => array(
                'type' => 'string',
                'sanitize_callback' => 'sanitize_text_field',
            ),
            '_aiseo_redirect_to' => array(
                'type' => 'string',
                'sanitize_callback' => 'esc_url_raw',
            ),
            '_aiseo_redirect_type' => array(
                'type' => 'string',
                'sanitize_callback' => array($this, 'sanitize_redirect_type_meta'),
            ),
            '_aiseo_primary_category' => array(
                'type' => 'integer',
                'default' => 0,
                'sanitize_callback' => 'absint',
            ),
            '_aiseo_seo_score' => array(
                'type' => 'integer',
                'sanitize_callback' => array($this, 'sanitize_score_meta'),
            ),
            '_aiseo_max_snippet' => array(
                'type' => 'string',
                'default' => '',
                'sanitize_callback' => array($this, 'sanitize_max_number_meta'),
            ),
            '_aiseo_max_image_preview' => array(
                'type' => 'string',
                'default' => '',
                'sanitize_callback' => array($this, 'sanitize_max_image_preview_meta'),
            ),
            '_aiseo_max_video_preview' => array(
                'type' => 'string',
                'default' => '',
                'sanitize_callback' => array($this, 'sanitize_max_number_meta'),
            ),
            '_aiseo_faqs' => array(
                'type' => 'array',
                'default' => array(),
                'show_in_rest' => array(
                    'schema' => array(
                        'type' => 'array',
                        'items' => array(
                            'type' => 'object',
                            'properties' => array(
                                'question' => array('type' => 'string'),
                                'answer' => array('type' => 'string'),
                            ),
                        ),
                    ),
                ),
                'sanitize_callback' => array($this, 'sanitize_faqs_meta'),
            ),
        );
        foreach ($types as $type) {
            foreach ($fields as $key => $field) {
                $args = array(
                    'show_in_rest' => isset($field['show_in_rest']) ? $field['show_in_rest'] : true,
                    'single' => true,
                    'type' => $field['type'],
                    'auth_callback' => array($this, 'editor_meta_auth'),
                    'sanitize_callback' => $field['sanitize_callback'],
                );
                if (array_key_exists('default', $field)) {
                    $args['default'] = $field['default'];
                }
                register_post_meta($type, $key, $args);
            }
        }
    }

    /**
     * @param bool   $allowed   Whether the user can edit the meta.
     * @param string $meta_key  Meta key.
     * @param int    $object_id Post ID.
     * @return bool
     */
    public function editor_meta_auth($allowed, $meta_key, $object_id) {
        unset($allowed);
        if (in_array($meta_key, array('_aiseo_redirect_to', '_aiseo_redirect_type'), true)) {
            return (current_user_can('aiseo_manage_redirects') || current_user_can('aiseo_manage_settings')) && current_user_can('edit_post', $object_id);
        }
        return current_user_can('edit_post', $object_id);
    }

    /**
     * @param mixed $value Raw meta.
     * @return string
     */
    public function sanitize_twitter_card_meta($value) {
        $value = sanitize_key((string) $value);
        return in_array($value, array('summary', 'summary_large_image'), true) ? $value : '';
    }

    /**
     * @param mixed $value Raw meta.
     * @return string
     */
    public function sanitize_schema_type_meta($value) {
        $value = sanitize_key((string) $value);
        $allowed = array('auto', 'article', 'blogposting', 'webpage', 'newsarticle', 'product', 'howto', 'recipe', 'event', 'course', 'jobposting');
        return in_array($value, $allowed, true) ? $value : 'auto';
    }

    /**
     * @param mixed $value Raw meta.
     * @return string
     */
    public function sanitize_job_type_meta($value) {
        $value = strtoupper(str_replace('-', '_', sanitize_key((string) $value)));
        $allowed = array('FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'VOLUNTEER', 'OTHER');
        return in_array($value, $allowed, true) ? $value : 'FULL_TIME';
    }

    /**
     * @param mixed $value Raw meta.
     * @return string
     */
    public function sanitize_redirect_type_meta($value) {
        $value = sanitize_text_field((string) $value);
        return in_array($value, array('301', '302', '307', '308', '410'), true) ? $value : '';
    }

    /**
     * Sanitize _aiseo_seo_score meta (0-100).
     *
     * @param mixed $value Raw score.
     * @return int
     */
    public function sanitize_score_meta($value) {
        return max(0, min(100, absint($value)));
    }

    /**
     * Sanitize numeric robot preview limits (-1, 0, positive int, or empty string).
     *
     * @param mixed $value Raw value.
     * @return string
     */
    public function sanitize_max_number_meta($value) {
        $raw = trim((string) $value);
        if ($raw === '' || !is_numeric($raw)) {
            return '';
        }
        $int = intval($raw);
        if ($int < -1) {
            $int = -1;
        }
        return (string) $int;
    }

    /**
     * Sanitize max-image-preview directive.
     *
     * @param mixed $value Raw value.
     * @return string
     */
    public function sanitize_max_image_preview_meta($value) {
        $val = sanitize_key((string) $value);
        return in_array($val, array('none', 'standard', 'large'), true) ? $val : '';
    }

    /**
     * Sanitize FAQ items array (also tolerates JSON string input).
     *
     * @param mixed $value Raw FAQ items.
     * @return array
     */
    public function sanitize_faqs_meta($value) {
        if (is_string($value)) {
            $decoded = json_decode($value, true);
            $value = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($value)) {
            return array();
        }
        $clean = array();
        foreach ($value as $item) {
            if (!is_array($item)) {
                continue;
            }
            $question = isset($item['question']) ? sanitize_text_field((string) $item['question']) : '';
            $answer = isset($item['answer']) ? sanitize_textarea_field((string) $item['answer']) : '';
            if ($question !== '' && $answer !== '') {
                $clean[] = array(
                    'question' => $question,
                    'answer' => $answer,
                );
            }
            if (count($clean) >= 20) {
                break;
            }
        }
        return $clean;
    }
    
    /**
     * Inject all meta tags into head
     */
    public function inject_meta_tags() {
        if (!is_singular()) {
            return;
        }
        
        global $post;
        
        if (!$post) {
            return;
        }
        
        // Output meta description
        $this->output_meta_description($post);
        
        // Output canonical URL
        $this->output_canonical($post);
        
        // Output additional meta tags
        $this->output_additional_meta($post);
    }
    
    /**
     * Output title tag
     *
     * @param WP_Post $post Post object
     */
    private function output_title_tag($post) {
        $title = $this->get_meta_title($post);
        
        if (empty($title)) {
            // Fallback to default WordPress title
            return;
        }
        
        echo '<title>' . esc_html($title) . '</title>' . "\n";
    }
    
    /**
     * Output meta description
     *
     * @param WP_Post $post Post object
     */
    private function output_meta_description($post) {
        $description = self::filter_public_description($this->get_meta_description($post), $post);
        
        if ($description === '') {
            return;
        }
        
        echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    }

    /** The preferred archive address, shared by metadata and discovery listings. */
    public static function author_url($id) {
        $url = get_user_meta($id, 'aiseo_author_canonical', true);
        return is_string($url) && $url !== '' ? $url : get_author_posts_url($id);
    }

    public static function filter_public_description($description, $context) {
        $filtered = apply_filters('aiseo_metadesc', $description, $context);
        return is_string($filtered) ? trim(wp_strip_all_tags($filtered, true)) : $description;
    }

    /** Virtual routes can opt into metadata without competing with native archive emitters. */
    public function output_virtual_description() {
        if (!has_filter('aiseo_metadesc') || is_singular() || is_home() || is_front_page() || is_archive() || is_search() || is_404()) {
            return;
        }
        $description = self::filter_public_description('', get_queried_object());
        if ($description !== '') {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }
    }

    public static function filter_public_canonical($url, $context) {
        $filtered = apply_filters('aiseo_canonical', $url, $context);
        return is_string($filtered) ? esc_url_raw($filtered, array('http', 'https')) : $url;
    }

    /** Resolve the main archive's public URL without copying query parameters from the request. */
    public static function archive_canonical_url($requested_page = null) {
        if (is_singular() || is_search() || is_404()) {
            return '';
        }

        $context = get_queried_object();
        $posts_home = is_home() && get_option('show_on_front') === 'posts';
        if ($context instanceof WP_Term && (is_category() || is_tag() || is_tax())) {
            $settings = (new AISEO_Taxonomy_SEO())->get_term_meta($context->term_id, $context->taxonomy);
            if (!empty($settings['canonical'])) {
                return $settings['canonical'];
            }
            $url = get_term_link($context);
        } elseif (is_author() && $context instanceof WP_User) {
            $custom = get_user_meta($context->ID, 'aiseo_author_canonical', true);
            if (is_string($custom) && $custom !== '') {
                return $custom;
            }
            $url = get_author_posts_url($context->ID);
        } elseif (is_home()) {
            $posts_page = $posts_home ? 0 : (int) get_option('page_for_posts');
            $url = $posts_page ? get_permalink($posts_page) : AISEO_Multilingual::posts_home_url();
        } elseif (is_post_type_archive() && $context instanceof WP_Post_Type) {
            $url = get_post_type_archive_link($context->name);
        } elseif (is_date()) {
            $compact = (string) get_query_var('m');
            $year = (int) get_query_var('year') ?: (int) substr($compact, 0, 4);
            $month = (int) get_query_var('monthnum') ?: (int) substr($compact, 4, 2);
            $day = (int) get_query_var('day') ?: (int) substr($compact, 6, 2);
            if (!checkdate($month ?: 1, $day ?: 1, $year)) {
                return '';
            }
            if ($day && $month) {
                $url = get_day_link($year, $month, $day);
            } elseif ($month) {
                $url = get_month_link($year, $month);
            } else {
                $url = get_year_link($year);
            }
        } else {
            return '';
        }

        if (!is_string($url) || $url === '') {
            return '';
        }
        $paged = $requested_page === null ? max(1, (int) get_query_var('paged'), (int) get_query_var('page')) : max(1, (int) $requested_page);
        if ($paged === 1) {
            return AISEO_Multilingual::localized_archive_url($url);
        }

        global $wp_rewrite;
        $query = (string) wp_parse_url($url, PHP_URL_QUERY);
        wp_parse_str($query, $route_args);
        $query_vars = array('post_type', 'author', 'm', 'year', 'monthnum', 'day', 'cat', 'tag', 'taxonomy', 'term', 'page_id');
        if ($context instanceof WP_Term) {
            $taxonomy = get_taxonomy($context->taxonomy);
            if ($taxonomy && $taxonomy->query_var) {
                $query_vars[] = $taxonomy->query_var;
            }
        }
        if (!$wp_rewrite->using_permalinks() || array_intersect($query_vars, array_keys($route_args))) {
            return AISEO_Multilingual::localized_archive_url(add_query_arg('paged', $paged, $url));
        }

        $base = preg_split('/[?#]/', $url, 2)[0];
        if ($posts_home && $wp_rewrite->using_index_permalinks()) {
            $home_path = trailingslashit((string) wp_parse_url(get_option('home'), PHP_URL_PATH));
            $base_path = trailingslashit((string) wp_parse_url($base, PHP_URL_PATH));
            if (strpos($base_path, $home_path . $wp_rewrite->index . '/') !== 0) {
                $base = trailingslashit($base) . $wp_rewrite->index;
            }
        }
        $url = user_trailingslashit(trailingslashit($base) . $wp_rewrite->pagination_base . '/' . $paged, 'paged')
            . ($query !== '' ? '?' . $query : '');
        return AISEO_Multilingual::localized_archive_url(apply_filters('aiseo_archive_pagination_url', $url));
    }

    /** Keep saved first-page copy intact. Distinguish subsequent archive pages. */
    public static function archive_description($value, $fallback = '') {
        $description = is_string($value) ? wp_strip_all_tags($value, true) : '';
        if ($description === '') {
            $description = AISEO_Helpers::truncate_text(wp_strip_all_tags($fallback, true), 160);
        }
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($description !== '' && $page > 1) {
            /* translators: %d: archive page number. */
            $label = sprintf(__('Page %d', 'seo-wordpress'), $page);
            if (!preg_match('/(?<![\pL\pN])' . preg_quote($label, '/') . '(?![\pL\pN])/iu', $description)) {
                $description = $label . ' — ' . $description;
            }
        }
        return $description;
    }

    /** Prefer the author's SEO description, then public biography and display name. */
    public function output_author_description() {
        if (!is_author() || is_search() || is_404() || is_tax() || is_category() || is_tag()) {
            return;
        }
        $user = get_queried_object();
        if (!$user instanceof WP_User) {
            return;
        }
        $bio = (new AISEO_Title_Templates())->format_author_description($user);
        if (!is_string($bio) || wp_strip_all_tags($bio, true) === '') {
            /* translators: 1: author display name, 2: site name. */
            $bio = sprintf(__('Browse posts by %1$s on %2$s.', 'seo-wordpress'), $user->display_name, get_bloginfo('name'));
        }
        $description = self::filter_public_description(self::archive_description(get_user_meta($user->ID, '_aiseo_description', true), $bio), $user);
        if ($description !== '') {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }
    }

    /** Prefer saved post type metadata over the description used at registration. */
    public function output_post_type_description() {
        if (!is_post_type_archive() || is_author() || is_date() || is_search() || is_404() || is_tax() || is_category() || is_tag()) {
            return;
        }
        $post_type = get_queried_object();
        if (!$post_type instanceof WP_Post_Type) {
            return;
        }
        $description = self::filter_public_description(self::archive_description(self::post_type_archive_description($post_type)), $post_type);
        if ($description !== '') {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }
    }

    public static function post_type_archive_description($post_type) {
        $settings = (new AISEO_CPT())->get_archive_seo($post_type->name);
        foreach (array($settings['meta_description'], (new AISEO_Title_Templates())->format_post_type_archive_description($post_type), $post_type->description) as $description) {
            $description = is_string($description) ? trim(wp_strip_all_tags($description, true)) : '';
            if ($description !== '') {
                return $description;
            }
        }
        /* translators: 1: plural content type label, 2: site name. */
        return sprintf(__('Browse %1$s on %2$s.', 'seo-wordpress'), $post_type->labels->name, get_bloginfo('name'));
    }

    /** Use the archive query date, even on an empty archive with no loop post. */
    public function output_date_description() {
        if (!is_date() || is_author() || is_search() || is_404() || is_tax() || is_category() || is_tag()) {
            return;
        }
        $compact = (string) get_query_var('m');
        $year = (int) get_query_var('year') ?: (int) substr($compact, 0, 4);
        $month = (int) get_query_var('monthnum') ?: (int) substr($compact, 4, 2);
        $day = (int) get_query_var('day') ?: (int) substr($compact, 6, 2);
        if (!checkdate($month ?: 1, $day ?: 1, $year)) {
            return;
        }
        $period = (string) $year;
        if ($month) {
            $format = $day ? get_option('date_format') : _x('F Y', 'monthly archives date format', 'seo-wordpress');
            $period = wp_date($format, gmmktime(12, 0, 0, $month, $day ?: 1, $year), new DateTimeZone('UTC'));
        }
        /* translators: 1: calendar day, month or year, 2: site name. */
        $description = self::archive_description('', sprintf(__('Browse posts from %1$s on %2$s.', 'seo-wordpress'), $period, get_bloginfo('name')));
        $description = self::filter_public_description($description, get_queried_object());
        if ($description !== '') {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }
    }

    /**
     * Canonical for the blog home, author archives, date archives, and post type archives.
     * Singular posts and taxonomy archives print their own.
     */
    public function output_archive_canonical() {
        if (is_singular() || is_category() || is_tag() || is_tax() || is_search() || is_404()) {
            return;
        }
        if (!is_author() && !is_date() && !is_home() && !is_post_type_archive() && !has_filter('aiseo_canonical')) {
            return;
        }

        $url = self::filter_public_canonical(self::archive_canonical_url(), get_queried_object());
        if ($url === '') {
            return;
        }
        echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
    }
    
    /**
     * Output canonical URL
     *
     * @param WP_Post $post Post object
     */
    private function output_canonical($post) {
        $canonical = self::canonical_url($post);
        if ($canonical === '') {
            return;
        }
        echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
    }

    /**
     * Raw (un-HTML-escaped) canonical URL for a post, safe for HTTP headers and YAML frontmatter.
     * Later pages of a split post point at themselves. A saved canonical URL replaces that.
     *
     * @param WP_Post|int $post Post object or ID.
     * @return string
     */
    public static function canonical_url_raw($post) {
        if (is_numeric($post)) {
            $post = get_post((int) $post);
        }
        if (!$post instanceof WP_Post) {
            return '';
        }
        $custom = self::saved_canonical_url($post->ID);
        $permalink = $custom !== '' ? $custom : get_permalink($post);
        if (!is_string($permalink) || $permalink === '') {
            return '';
        }
        $page = (int) get_query_var('page');
        if ($page > 1 && is_singular() && (int) get_queried_object_id() === (int) $post->ID && self::is_site_url($permalink)) {
            if (get_option('permalink_structure') === '') {
                return esc_url_raw(add_query_arg('page', $page, $permalink));
            }
            global $wp_rewrite;
            if ('page' === get_option('show_on_front') && (int) get_option('page_on_front') === (int) $post->ID) {
                $suffix = $wp_rewrite->pagination_base . '/' . $page;
            } else {
                $suffix = (string) $page;
            }
            $base = preg_split('/[?#]/', $permalink, 2)[0];
            $query = wp_parse_url($permalink, PHP_URL_QUERY);
            return esc_url_raw(trailingslashit($base) . user_trailingslashit($suffix, 'single_paged') . ($query ? '?' . $query : ''));
        }
        return esc_url_raw($permalink);
    }

    /** Read the current canonical field before falling back to the legacy field. */
    public static function saved_canonical_url($post_id) {
        $custom = get_post_meta($post_id, '_aiseo_canonical_url', true);
        if (!is_string($custom) || $custom === '') {
            $custom = get_post_meta($post_id, '_aiseo_canonical', true);
        }
        return is_string($custom) ? $custom : '';
    }

    /** Local discovery files should only advertise URLs belonging to this site. */
    public static function local_canonical_url($post) {
        $url = self::canonical_url_raw($post);
        return self::is_site_url($url) ? $url : '';
    }

    public static function is_site_url($url) {
        if (!is_string($url) || $url === '') {
            return false;
        }
        $parts = wp_parse_url($url);
        $home = wp_parse_url(home_url('/'));
        if (empty($parts['host']) || empty($parts['scheme']) || isset($parts['user']) || isset($parts['pass'])
            || !in_array(strtolower($parts['scheme']), array('http', 'https'), true)
            || strcasecmp($parts['host'], $home['host']) !== 0) {
            return false;
        }
        $port = $parts['port'] ?? (strtolower($parts['scheme']) === 'https' ? 443 : 80);
        $home_port = $home['port'] ?? ($home['scheme'] === 'https' ? 443 : 80);
        if ($port !== $home_port && (isset($parts['port']) || isset($home['port']))) {
            return false;
        }
        return strpos(trailingslashit($parts['path'] ?? '/'), trailingslashit($home['path'] ?? '/')) === 0;
    }

    /**
     * Canonical for this view of a post. Later pages of a split post point at themselves.
     * A saved canonical URL replaces that.
     *
     * @param WP_Post $post Post object.
     * @return string
     */
    public static function canonical_url($post) {
        return esc_url(self::filter_public_canonical(self::canonical_url_raw($post), $post));
    }
    
    /** Render the filtered directives on WordPress versions before 5.7. */
    public function output_legacy_robots() {
        $robots = get_option('blog_public') ? array() : array('noindex' => true, 'nofollow' => true);
        $directives = array();
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Run the core hook on legacy WordPress where core does not render it.
        foreach (apply_filters('wp_robots', $robots) as $directive => $value) {
            if (is_string($value)) {
                $directives[] = "$directive:$value";
            } elseif ($value) {
                $directives[] = $directive;
            }
        }
        if ($directives) {
            echo '<meta name="robots" content="' . esc_attr(implode(', ', $directives)) . '">' . "\n";
        }
    }

    /** Filter robots directives on singular content. */
    public function filter_post_robots($robots) {
        if (!is_singular() || is_attachment()) {
            return $robots;
        }
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return $robots;
        }
        if ($post->post_password !== '') {
            $robots['noindex'] = true;
        }
        if (self::post_is_noindex($post->ID)) {
            $robots['noindex'] = true;
        }
        if (self::post_is_nofollow($post->ID)) {
            $robots['nofollow'] = true;
        }
        if ($this->robot_meta_on($post->ID, '_aiseo_noarchive')) {
            $robots['noarchive'] = true;
        }
        if ($this->robot_meta_on($post->ID, '_aiseo_nosnippet')) {
            $robots['nosnippet'] = true;
        }
        if ($this->robot_meta_on($post->ID, '_aiseo_noimageindex')) {
            $robots['noimageindex'] = true;
        }
        $max_snippet = $this->sanitize_max_number_meta(get_post_meta($post->ID, '_aiseo_max_snippet', true));
        if ($max_snippet !== '') {
            $robots['max-snippet'] = $max_snippet;
        }
        $max_image_preview = $this->sanitize_max_image_preview_meta(get_post_meta($post->ID, '_aiseo_max_image_preview', true));
        if ($max_image_preview !== '') {
            $robots['max-image-preview'] = $max_image_preview;
        }
        $max_video_preview = $this->sanitize_max_number_meta(get_post_meta($post->ID, '_aiseo_max_video_preview', true));
        if ($max_video_preview !== '') {
            $robots['max-video-preview'] = $max_video_preview;
        }
        return $robots;
    }

    /**
     * @param int    $post_id Post ID.
     * @param string $key     Meta key.
     * @return bool
     */
    private function robot_meta_on($post_id, $key) {
        return in_array(get_post_meta($post_id, $key, true), array(true, 1, '1'), true);
    }

    /**
     * Whether a post should be noindexed, including legacy import keys.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function post_is_noindex($post_id) {
        $post_id = absint($post_id);
        if (!$post_id) {
            return false;
        }
        if (in_array(get_post_meta($post_id, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
            return true;
        }
        if (get_post_meta($post_id, '_aiseo_robots_index', true) === 'noindex') {
            return true;
        }
        $type = get_post_type($post_id);
        if ($type && AISEO_Robots::singular_type_is_noindex($type)) {
            return true;
        }
        if ($type === 'product' && taxonomy_exists('product_visibility') && has_term('exclude-from-catalog', 'product_visibility', $post_id)) {
            return true;
        }
        return self::product_is_out_of_stock_noindex($post_id);
    }

    /**
     * Optional WooCommerce setting: noindex products that are out of stock.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private static function product_is_out_of_stock_noindex($post_id) {
        if (!function_exists('wc_get_product')) {
            return false;
        }
        $robots = get_option('aiseo_robots_settings', array());
        if (!is_array($robots) || empty($robots['noindex_out_of_stock'])) {
            return false;
        }
        $product = wc_get_product($post_id);
        if (!$product) {
            return false;
        }
        return !$product->is_in_stock();
    }

    /**
     * Whether a post should be nofollowed, including legacy import keys.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    public static function post_is_nofollow($post_id) {
        $post_id = absint($post_id);
        if (!$post_id) {
            return false;
        }
        if (in_array(get_post_meta($post_id, '_aiseo_nofollow', true), array(true, 1, '1'), true)) {
            return true;
        }
        return get_post_meta($post_id, '_aiseo_robots_follow', true) === 'nofollow';
    }
    
    /**
     * Output additional meta tags
     *
     * @param WP_Post $post Post object
     */
    private function output_additional_meta($post) {
        // Author meta tag
        $author_id = $post->post_author;
        $author = get_userdata($author_id);
        
        if ($author) {
            echo '<meta name="author" content="' . esc_attr($author->display_name) . '">' . "\n";
        }
        
        // Keywords (if set)
        $keywords = get_post_meta($post->ID, '_aiseo_meta_keywords', true);
        if (!empty($keywords)) {
            echo '<meta name="keywords" content="' . esc_attr($keywords) . '">' . "\n";
        }
    }
    
    /**
     * Filter document title
     *
     * @param string $title Document title
     * @return string Filtered title
     */
    public function filter_document_title($title) {
        if (!is_singular()) {
            return $title;
        }

        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return $title;
        }

        $custom = get_post_meta($post->ID, '_aiseo_meta_title', true);
        if (is_string($custom) && $custom !== '') {
            return esc_html($custom);
        }

        return $title;
    }
    
    /**
     * Filter wp_title
     *
     * @param string $title Title
     * @param string $sep Separator
     * @param string $seplocation Separator location
     * @return string Filtered title
     */
    public function filter_wp_title($title, $sep, $seplocation) {
        if (!is_singular()) {
            return $title;
        }
        
        global $post;
        
        if (!$post) {
            return $title;
        }
        
        $custom = get_post_meta($post->ID, '_aiseo_meta_title', true);
        if (is_string($custom) && $custom !== '') {
            return esc_html($custom);
        }

        return $title;
    }
    
    /** Filter an assembled title and escape the replacement for HTML output. */
    public function filter_saved_seo_title($title) {
        if ($title === '' || !has_filter('aiseo_title')) {
            return $title;
        }
        $filtered = apply_filters('aiseo_title', html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'), get_queried_object());
        return is_string($filtered) && $filtered !== '' ? esc_html($filtered) : $title;
    }

    /** Filter generated titles on WordPress versions without the document_title hook. */
    public function filter_generated_seo_title($parts) {
        if (!has_filter('aiseo_title')) {
            return $parts;
        }
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- Use the same separator as WordPress when joining title parts.
        $separator = apply_filters('document_title_separator', '-');
        $raw = implode(" $separator ", array_filter($parts));
        $filtered = $this->filter_saved_seo_title($raw);
        return $filtered !== $raw ? array('title' => $filtered) : $parts;
    }

    /**
     * Get meta title for post
     *
     * @param WP_Post $post Post object
     * @return string Meta title
     */
    public function get_meta_title($post) {
        // Check for custom meta title
        $meta_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
        
        if (is_string($meta_title) && $meta_title !== '') {
            return $meta_title;
        }

        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_title($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        
        $site_name = get_bloginfo('name');
        return $post->post_title . ' - ' . $site_name;
    }
    
    /**
     * Get meta description for post
     *
     * @param WP_Post $post Post object
     * @return string Meta description
     */
    public function get_meta_description($post) {
        if ($post->post_password !== '') {
            return '';
        }
        // Check for custom meta description
        $meta_description = get_post_meta($post->ID, '_aiseo_meta_description', true);
        
        if (is_string($meta_description) && $meta_description !== '') {
            return $meta_description;
        }

        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_description($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        
        $excerpt = AISEO_Helpers::strip_shortcodes_and_tags((string) $post->post_excerpt);
        $text = $excerpt !== '' ? $excerpt : AISEO_Helpers::strip_shortcodes_and_tags((string) $post->post_content);
        return AISEO_Helpers::truncate_text($text, 160);
    }
    
    /**
     * Get all meta tags for a post (for testing/display)
     *
     * @param int $post_id Post ID
     * @return array Meta tags
     */
    public function get_meta_tags($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            return array();
        }
        
        $meta_tags = array(
            'title' => $this->get_meta_title($post),
            'description' => $this->get_meta_description($post),
            'canonical' => get_post_meta($post_id, '_aiseo_canonical_url', true) ?: get_permalink($post_id),
            'robots' => $this->get_robots_directives($post_id),
            'keywords' => get_post_meta($post_id, '_aiseo_meta_keywords', true),
            'focus_keyword' => get_post_meta($post_id, '_aiseo_focus_keyword', true),
            'author' => get_the_author_meta('display_name', $post->post_author),
            'published_time' => get_the_date('c', $post_id),
            'modified_time' => get_the_modified_date('c', $post_id),
        );
        
        return array_filter($meta_tags); // Remove empty values
    }
    
    /**
     * Get robots directives for a post
     *
     * @param int $post_id Post ID
     * @return string Robots directives
     */
    private function get_robots_directives($post_id) {
        $robots = array();
        
        $noindex = get_post_meta($post_id, '_aiseo_noindex', true);
        $nofollow = get_post_meta($post_id, '_aiseo_nofollow', true);
        $noarchive = get_post_meta($post_id, '_aiseo_noarchive', true);
        $nosnippet = get_post_meta($post_id, '_aiseo_nosnippet', true);
        $noimageindex = get_post_meta($post_id, '_aiseo_noimageindex', true);
        
        $robots[] = $noindex ? 'noindex' : 'index';
        $robots[] = $nofollow ? 'nofollow' : 'follow';
        
        if ($noarchive) {
            $robots[] = 'noarchive';
        }
        
        if ($nosnippet) {
            $robots[] = 'nosnippet';
        }
        if ($noimageindex) {
            $robots[] = 'noimageindex';
        }

        $max_snippet = $this->sanitize_max_number_meta(get_post_meta($post_id, '_aiseo_max_snippet', true));
        if ($max_snippet !== '') {
            $robots[] = 'max-snippet:' . $max_snippet;
        }

        $max_image_preview = $this->sanitize_max_image_preview_meta(get_post_meta($post_id, '_aiseo_max_image_preview', true));
        if ($max_image_preview !== '') {
            $robots[] = 'max-image-preview:' . $max_image_preview;
        }

        $max_video_preview = $this->sanitize_max_number_meta(get_post_meta($post_id, '_aiseo_max_video_preview', true));
        if ($max_video_preview !== '') {
            $robots[] = 'max-video-preview:' . $max_video_preview;
        }
        
        return implode(', ', $robots);
    }
    
    /**
     * Update meta tags for a post
     *
     * @param int $post_id Post ID
     * @param array $meta_data Meta data to update
     * @return bool Success
     */
    public function update_meta_tags($post_id, $meta_data) {
        $updated = false;
        
        // Update meta title
        if (isset($meta_data['title'])) {
            update_post_meta($post_id, '_aiseo_meta_title', sanitize_text_field($meta_data['title']));
            $updated = true;
        }
        
        // Update meta description
        if (isset($meta_data['description'])) {
            update_post_meta($post_id, '_aiseo_meta_description', sanitize_textarea_field($meta_data['description']));
            $updated = true;
        }
        
        // Update canonical URL
        if (isset($meta_data['canonical'])) {
            update_post_meta($post_id, '_aiseo_canonical_url', esc_url_raw($meta_data['canonical']));
            $updated = true;
        }
        
        // Update robots directives
        if (isset($meta_data['noindex'])) {
            update_post_meta($post_id, '_aiseo_noindex', (bool) $meta_data['noindex']);
            $updated = true;
        }
        
        if (isset($meta_data['nofollow'])) {
            update_post_meta($post_id, '_aiseo_nofollow', (bool) $meta_data['nofollow']);
            $updated = true;
        }
        
        if (isset($meta_data['noarchive'])) {
            update_post_meta($post_id, '_aiseo_noarchive', (bool) $meta_data['noarchive']);
            $updated = true;
        }
        
        if (isset($meta_data['nosnippet'])) {
            update_post_meta($post_id, '_aiseo_nosnippet', (bool) $meta_data['nosnippet']);
            $updated = true;
        }
        if (isset($meta_data['noimageindex'])) {
            update_post_meta($post_id, '_aiseo_noimageindex', (bool) $meta_data['noimageindex']);
            $updated = true;
        }
        
        // Update keywords
        if (isset($meta_data['keywords'])) {
            update_post_meta($post_id, '_aiseo_meta_keywords', sanitize_text_field($meta_data['keywords']));
            $updated = true;
        }
        
        return $updated;
    }

    /**
     * SEO fields on the user profile, matching Yoast author archives.
     *
     * @param WP_User $user User.
     */
    public function render_author_seo_fields($user) {
        if (!$user instanceof WP_User || !current_user_can('edit_user', $user->ID)) {
            return;
        }
        $title = get_user_meta($user->ID, '_aiseo_title', true);
        $description = get_user_meta($user->ID, '_aiseo_description', true);
        $noindex = get_user_meta($user->ID, '_aiseo_noindex', true);
        wp_nonce_field('aiseo_author_seo', 'aiseo_author_seo_nonce');
        ?>
        <h2><?php esc_html_e('AISEO author archive', 'seo-wordpress'); ?></h2>
        <table class="form-table" role="presentation">
            <tr>
                <th scope="row"><label for="aiseo_author_title"><?php esc_html_e('SEO title', 'seo-wordpress'); ?></label></th>
                <td>
                    <input type="text" class="regular-text" name="aiseo_author_title" id="aiseo_author_title" value="<?php echo esc_attr(is_string($title) ? $title : ''); ?>" />
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="aiseo_author_description"><?php esc_html_e('Meta description', 'seo-wordpress'); ?></label></th>
                <td>
                    <textarea class="large-text" rows="3" name="aiseo_author_description" id="aiseo_author_description"><?php echo esc_textarea(is_string($description) ? $description : ''); ?></textarea>
                </td>
            </tr>
            <?php foreach (array(
                'aiseo_author_canonical' => __('Canonical URL', 'seo-wordpress'),
                'aiseo_author_og_title' => __('Social title', 'seo-wordpress'),
                'aiseo_author_og_description' => __('Social description', 'seo-wordpress'),
                'aiseo_author_og_image' => __('Social image URL', 'seo-wordpress'),
            ) as $key => $label) : ?>
                <tr>
                    <th scope="row"><label for="<?php echo esc_attr($key); ?>"><?php echo esc_html($label); ?></label></th>
                    <td><input class="regular-text" id="<?php echo esc_attr($key); ?>" name="<?php echo esc_attr($key); ?>" type="<?php echo in_array($key, array('aiseo_author_canonical', 'aiseo_author_og_image'), true) ? 'url' : 'text'; ?>" value="<?php echo esc_attr(get_user_meta($user->ID, $key, true)); ?>" /></td>
                </tr>
            <?php endforeach; ?>
            <tr>
                <th scope="row"><?php esc_html_e('Search engines', 'seo-wordpress'); ?></th>
                <td>
                    <label for="aiseo_author_noindex">
                        <input type="checkbox" name="aiseo_author_noindex" id="aiseo_author_noindex" value="1" <?php checked(in_array($noindex, array(true, 1, '1'), true)); ?> />
                        <?php esc_html_e('Noindex this author archive', 'seo-wordpress'); ?>
                    </label>
                </td>
            </tr>
        </table>
        <?php
    }

    /**
     * @param int $user_id User ID.
     */
    public function save_author_seo_fields($user_id) {
        $user_id = absint($user_id);
        if (!$user_id || !current_user_can('edit_user', $user_id)) {
            return;
        }
        if (!isset($_POST['aiseo_author_seo_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aiseo_author_seo_nonce'])), 'aiseo_author_seo')) {
            return;
        }
        $title = isset($_POST['aiseo_author_title']) ? sanitize_text_field(wp_unslash($_POST['aiseo_author_title'])) : '';
        $description = isset($_POST['aiseo_author_description']) ? sanitize_textarea_field(wp_unslash($_POST['aiseo_author_description'])) : '';
        foreach (array('aiseo_author_canonical', 'aiseo_author_og_title', 'aiseo_author_og_description', 'aiseo_author_og_image') as $key) {
            if (!isset($_POST[$key]) || !is_string($_POST[$key])) {
                continue;
            }
            $value = sanitize_text_field(wp_unslash($_POST[$key]));
            if (in_array($key, array('aiseo_author_canonical', 'aiseo_author_og_image'), true)) {
                $value = esc_url_raw($value, array('http', 'https'));
            }
            if ($value === '') {
                delete_user_meta($user_id, $key);
            } else {
                update_user_meta($user_id, $key, wp_slash($value));
            }
        }
        if ($title === '') {
            delete_user_meta($user_id, '_aiseo_title');
        } else {
            update_user_meta($user_id, '_aiseo_title', $title);
        }
        if ($description === '') {
            delete_user_meta($user_id, '_aiseo_description');
        } else {
            update_user_meta($user_id, '_aiseo_description', $description);
        }
        if (!empty($_POST['aiseo_author_noindex'])) {
            update_user_meta($user_id, '_aiseo_noindex', '1');
        } else {
            delete_user_meta($user_id, '_aiseo_noindex');
        }
    }
}

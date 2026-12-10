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
    public function init() {
        // Hook into wp_head to inject meta tags
        add_action('wp_head', array($this, 'inject_meta_tags'), 1);
        add_action('wp_head', array($this, 'output_author_description'), 2);
        add_action('wp_head', array($this, 'output_date_description'), 2);
        add_action('wp_head', array($this, 'output_post_type_description'), 2);
        add_action('wp_head', array($this, 'output_archive_canonical'), 2);
        add_action('wp_head', array($this, 'output_search_meta'), 2);
        add_action('wp_head', array($this, 'output_adjacent_page_links'), 3);
        add_filter('wp_robots', array($this, 'filter_post_robots'), 20);
        add_action('show_user_profile', array($this, 'render_author_seo_fields'));
        add_action('edit_user_profile', array($this, 'render_author_seo_fields'));
        add_action('personal_options_update', array($this, 'save_author_seo_fields'));
        add_action('edit_user_profile_update', array($this, 'save_author_seo_fields'));
        add_action('init', array($this, 'register_editor_meta'), 20);
        
        // Filter document title
        add_filter('pre_get_document_title', array($this, 'filter_document_title'), 10, 1);
        add_filter('wp_title', array($this, 'filter_wp_title'), 10, 3);
        
        // Replace the canonical and the default robots tag. Leave the theme title tag in place.
        remove_action('wp_head', 'rel_canonical');
        remove_action('wp_head', 'noindex', 1);
        add_action('template_redirect', array($this, 'redirect_reply_to_comment'), 1);
    }

    /**
     * Send ?replytocom= to the comment itself so that address is not a second copy of the post.
     */
    public function redirect_reply_to_comment() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public comment-reply query parameter, redirected away.
        if (is_admin() || wp_doing_ajax() || wp_doing_cron() || !isset($_GET['replytocom'])) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public comment-reply query parameter, redirected away.
        $raw = wp_unslash($_GET['replytocom']);
        $comment_id = is_scalar($raw) ? absint($raw) : 0;
        $target = '';
        if ($comment_id) {
            $comment = get_comment($comment_id);
            if ($comment instanceof WP_Comment && (string) $comment->comment_approved === '1') {
                $permalink = get_permalink((int) $comment->comment_post_ID);
                if (is_string($permalink) && $permalink !== '') {
                    $target = self::clean_canonical_url($permalink) . '#comment-' . $comment_id;
                }
            }
        }
        if ($target === '' && is_singular()) {
            $permalink = get_permalink(get_queried_object_id());
            $target = is_string($permalink) ? self::clean_canonical_url($permalink) : '';
        }
        if ($target === '') {
            $target = self::clean_canonical_url(remove_query_arg('replytocom'));
        }
        if ($target === '') {
            return;
        }
        wp_safe_redirect($target, 301);
        exit;
    }

    /**
     * Drop tracking parameters, catalogue filters, and add-to-cart actions from a canonical or share URL.
     *
     * @param string $url URL.
     * @return string
     */
    public static function clean_canonical_url($url) {
        if (!is_string($url) || $url === '') {
            return '';
        }
        $url = html_entity_decode($url, ENT_QUOTES, 'UTF-8');
        $url = remove_query_arg(
            array(
                'replytocom',
                'utm_source',
                'utm_medium',
                'utm_campaign',
                'utm_term',
                'utm_content',
                'utm_id',
                'fbclid',
                'gclid',
                'gbraid',
                'wbraid',
                'mc_cid',
                'mc_eid',
                'msclkid',
                'yclid',
                'twclid',
                'igshid',
                '_ga',
                'dclid',
            ),
            $url
        );
        $parts = wp_parse_url($url);
        if (empty($parts['query'])) {
            return $url;
        }
        parse_str($parts['query'], $args);
        if (!is_array($args) || !$args) {
            return $url;
        }
        $drop = array();
        foreach (array_keys($args) as $key) {
            $key = (string) $key;
            if (in_array($key, array('orderby', 'min_price', 'max_price', 'filtering', 'rating_filter', 'stock_status', 'highlight_filter', 'add-to-cart', 'removed_item', 'undo_item', 'variation_id', 'quantity'), true) || strpos($key, 'filter_') === 0 || strpos($key, 'query_type_') === 0 || strpos($key, 'attribute_') === 0) {
                $drop[] = $key;
            }
        }
        if ($drop) {
            $url = remove_query_arg($drop, $url);
        }
        return $url;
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
        );
        foreach ($types as $type) {
            foreach ($fields as $key => $field) {
                register_post_meta($type, $key, array(
                    'show_in_rest' => true,
                    'single' => true,
                    'type' => $field['type'],
                    'auth_callback' => array($this, 'editor_meta_auth'),
                    'sanitize_callback' => $field['sanitize_callback'],
                ));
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
            return current_user_can('aiseo_manage_redirects') && current_user_can('edit_post', $object_id);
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
     * Keep a later page of the same archive from repeating page 1's description.
     *
     * @param string $description Description.
     * @return string
     */
    public static function description_for_page($description) {
        $description = is_string($description) ? trim(wp_strip_all_tags($description)) : '';
        if ($description === '') {
            return '';
        }
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($page < 2) {
            return $description;
        }
        $suffix = ' ' . sprintf(
            /* translators: %d: page number. */
            __('Page %d', 'seo-wordpress'),
            $page
        );
        $suffix_length = function_exists('mb_strlen') ? mb_strlen($suffix) : strlen($suffix);
        $limit = 160 - $suffix_length;
        if ($limit < 20) {
            $limit = 20;
        }
        $length = function_exists('mb_strlen') ? mb_strlen($description) : strlen($description);
        if ($length > $limit) {
            $cut = function_exists('mb_substr') ? mb_substr($description, 0, $limit) : substr($description, 0, $limit);
            $space = function_exists('mb_strrpos') ? mb_strrpos($cut, ' ') : strrpos($cut, ' ');
            if ($space !== false && $space > 20) {
                $cut = function_exists('mb_substr') ? mb_substr($cut, 0, $space) : substr($cut, 0, $space);
            }
            $description = rtrim($cut, " \t.,;:-");
        }
        return $description . $suffix;
    }

    /**
     * A saved title skips the normal title parts, so a later page has to name itself here.
     *
     * @param string $title Title.
     * @return string
     */
    public static function title_for_later_page($title) {
        $title = is_string($title) ? trim($title) : '';
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($page < 2 || $title === '') {
            return $title;
        }
        $suffix = sprintf(
            /* translators: %d: page number. */
            __('Page %d', 'seo-wordpress'),
            $page
        );
        if (stripos($title, $suffix) !== false) {
            return $title;
        }
        $separator = '|';
        if (class_exists('AISEO_Title_Templates')) {
            $templates = (new AISEO_Title_Templates())->get_templates();
            if (!empty($templates['separator']) && is_string($templates['separator'])) {
                $separator = $templates['separator'];
            }
        }
        return $title . ' ' . $separator . ' ' . $suffix;
    }

    /**
     * Output meta description
     *
     * @param WP_Post $post Post object
     */
    private function output_meta_description($post) {
        $description = self::description_for_page($this->get_meta_description($post));
        
        if (empty($description)) {
            return;
        }
        
        echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    }

    /**
     * Use the author biography as the archive description.
     */
    public function output_author_description() {
        if (!is_author()) {
            return;
        }
        $user = get_queried_object();
        if (!$user instanceof WP_User) {
            return;
        }
        $description = self::description_for_page(self::author_archive_description($user));
        if ($description === '') {
            return;
        }
        echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    }

    /**
     * Author archive description: saved text, then the biography, then the name.
     *
     * @param WP_User $user Author.
     * @return string
     */
    public static function author_archive_description($user) {
        if (!$user instanceof WP_User) {
            return '';
        }
        $description = get_user_meta($user->ID, '_aiseo_description', true);
        if (!is_string($description) || trim(wp_strip_all_tags($description)) === '') {
            $description = get_user_meta($user->ID, 'description', true);
        }
        if (!is_string($description) || trim(wp_strip_all_tags($description)) === '') {
            $name = is_string($user->display_name) ? trim(wp_strip_all_tags($user->display_name)) : '';
            if ($name === '') {
                return '';
            }
            $description = sprintf(
                /* translators: %s: author name. */
                __('Posts by %s.', 'seo-wordpress'),
                $name
            );
        }
        return class_exists('AISEO_Helpers') ? AISEO_Helpers::truncate_text(wp_strip_all_tags($description), 160) : trim(wp_strip_all_tags($description));
    }

    /**
     * Describe a year, month, or day archive.
     */
    public function output_date_description() {
        $description = self::description_for_page(self::date_archive_description());
        if ($description === '') {
            return;
        }
        echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    }

    /**
     * @return string
     */
    public static function date_archive_label() {
        if (!is_date()) {
            return '';
        }
        $year = (int) get_query_var('year');
        $month = (int) get_query_var('monthnum');
        $day = (int) get_query_var('day');
        if (is_day() && $year && $month && $day) {
            return date_i18n(get_option('date_format'), mktime(0, 0, 0, $month, $day, $year));
        }
        if (is_month() && $year && $month) {
            return date_i18n('F Y', mktime(0, 0, 0, $month, 1, $year));
        }
        if ($year) {
            return (string) $year;
        }
        return '';
    }

    /**
     * @return string
     */
    public static function date_archive_description() {
        $label = self::date_archive_label();
        if ($label === '') {
            return '';
        }
        if (is_day()) {
            return sprintf(
                /* translators: %s: day archive date */
                __('Posts published on %s.', 'seo-wordpress'),
                $label
            );
        }
        return sprintf(
            /* translators: %s: month or year archive date */
            __('Posts published in %s.', 'seo-wordpress'),
            $label
        );
    }

    /**
     * @return string
     */
    public static function date_archive_url() {
        if (!is_date()) {
            return '';
        }
        $year = (int) get_query_var('year');
        $month = (int) get_query_var('monthnum');
        $day = (int) get_query_var('day');
        if (is_day() && $year && $month && $day) {
            return get_day_link($year, $month, $day);
        }
        if (is_month() && $year && $month) {
            return get_month_link($year, $month);
        }
        if ($year) {
            return get_year_link($year);
        }
        return '';
    }

    /**
     * Description for a post type archive. Uses the registered description, then a short archive line.
     *
     * @param WP_Post_Type $post_type Post type.
     * @return string
     */
    public static function post_type_archive_description($post_type) {
        if (!$post_type instanceof WP_Post_Type) {
            return '';
        }
        $saved = is_string($post_type->description) ? wp_strip_all_tags($post_type->description) : '';
        $saved = class_exists('AISEO_Helpers') ? AISEO_Helpers::truncate_text($saved, 160) : trim($saved);
        if ($saved !== '') {
            return $saved;
        }
        $label = isset($post_type->labels->name) ? wp_strip_all_tags((string) $post_type->labels->name) : '';
        if ($label === '') {
            return '';
        }
        return sprintf(
            /* translators: %s: archive name, such as Products */
            __('Archive of %s.', 'seo-wordpress'),
            $label
        );
    }

    /**
     * Use the post type description on its archive.
     */
    public function output_post_type_description() {
        if (!is_post_type_archive() || (function_exists('is_shop') && is_shop())) {
            return;
        }
        $post_type = get_queried_object();
        $description = self::description_for_page(self::post_type_archive_description($post_type));
        if ($description === '') {
            return;
        }
        echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
    }

    /**
     * Canonical and description for the search results page.
     * Core's canonical is removed, and search was left without one.
     */
    public function output_search_meta() {
        if (!is_search() || is_404()) {
            return;
        }
        $query = get_search_query(false);
        $query = is_string($query) ? trim(wp_strip_all_tags($query)) : '';
        if ($query === '') {
            $description = __('Search results.', 'seo-wordpress');
        } else {
            $description = sprintf(
                /* translators: %s: search words. */
                __('Search results for %s.', 'seo-wordpress'),
                $query
            );
        }
        $description = self::description_for_page($description);
        if ($description !== '') {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }

        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        $url = $paged > 1 ? get_pagenum_link($paged) : get_search_link($query);
        $url = esc_url(self::clean_canonical_url(is_string($url) ? $url : ''));
        if ($url === '') {
            return;
        }
        echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
    }

    /**
     * Canonical for the blog home, author archives, date archives, and post type archives.
     * Singular posts and taxonomy archives print their own.
     */
    public function output_archive_canonical() {
        if (is_singular() || is_category() || is_tag() || is_tax() || is_search() || is_404()) {
            return;
        }
        if (!is_author() && !is_date() && !is_home() && !is_post_type_archive()) {
            return;
        }

        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        $url = '';
        if (is_author()) {
            $user = get_queried_object();
            if (!$user instanceof WP_User) {
                return;
            }
            $url = $paged > 1 ? get_pagenum_link($paged) : get_author_posts_url($user->ID);
        } elseif (is_home()) {
            $posts_page = (int) get_option('page_for_posts');
            $custom = $posts_page ? get_post_meta($posts_page, '_aiseo_canonical_url', true) : '';
            $own = $posts_page ? get_permalink($posts_page) : home_url('/');
            $url = self::canonical_for_page(is_string($custom) ? $custom : '', is_string($own) ? $own : home_url('/'), $paged);
        } elseif (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_id')) {
            $shop_id = (int) wc_get_page_id('shop');
            $custom = $shop_id ? get_post_meta($shop_id, '_aiseo_canonical_url', true) : '';
            $shop_link = $shop_id ? get_permalink($shop_id) : '';
            $own = (is_string($shop_link) && $shop_link !== '') ? $shop_link : get_pagenum_link(1);
            $url = self::canonical_for_page(is_string($custom) ? $custom : '', is_string($own) ? $own : '', $paged);
        } else {
            $url = get_pagenum_link($paged);
        }

        $url = esc_url(self::clean_canonical_url($url));
        if ($url === '') {
            return;
        }
        echo '<link rel="canonical" href="' . esc_url($url) . '">' . "\n";
    }

    /**
     * rel prev and rel next for a later archive page and for a split post.
     * Page 1 of a post that is not split is left to WordPress.
     */
    public function output_adjacent_page_links() {
        if (is_admin() || is_feed() || is_404() || is_embed() || $this->view_is_noindex()) {
            return;
        }
        $links = is_singular() ? $this->singular_adjacent_links() : $this->archive_adjacent_links();
        $printed = array();
        foreach ($links as $rel => $url) {
            if (is_string($url) && $url !== '') {
                $printed[$rel] = $url;
            }
        }
        if (!$printed) {
            return;
        }
        remove_action('wp_head', 'adjacent_posts_rel_link_wp_head');
        foreach ($printed as $rel => $url) {
            echo '<link rel="' . esc_attr($rel) . '" href="' . esc_url($url) . '">' . "\n";
        }
    }

    /**
     * @return bool
     */
    private function view_is_noindex() {
        if ('0' === (string) get_option('blog_public')) {
            return true;
        }
        $robots = apply_filters('wp_robots', array());
        return is_array($robots) && !empty($robots['noindex']);
    }

    /**
     * @return array<string,string>
     */
    private function singular_adjacent_links() {
        $post = get_queried_object();
        if (!$post instanceof WP_Post) {
            return array();
        }
        $pages = $this->split_page_count($post);
        if ($pages < 2) {
            return array();
        }
        $page = (int) get_query_var('page');
        if ($page < 1) {
            $page = 1;
        }
        if ($page > $pages) {
            return array();
        }
        $self = $this->singular_page_address($post, $page);
        if ($self === '' || !self::urls_are_same($self, self::canonical_url($post))) {
            return array();
        }
        $links = array();
        if ($page >= 2) {
            $links['prev'] = $this->singular_page_address($post, $page - 1);
        }
        if ($page < $pages) {
            $links['next'] = $this->singular_page_address($post, $page + 1);
        }
        return $links;
    }

    /**
     * @param WP_Post $post Post.
     * @return int
     */
    private function split_page_count($post) {
        $content = $post->post_content;
        if (!is_string($content) || strpos($content, '<!--nextpage-->') === false) {
            return 1;
        }
        return substr_count($content, '<!--nextpage-->') + 1;
    }

    /**
     * The address the canonical tag uses for one page of a split post.
     *
     * @param WP_Post $post Post.
     * @param int     $page Page number.
     * @return string
     */
    private function singular_page_address($post, $page) {
        $permalink = get_permalink($post->ID);
        if (!is_string($permalink) || $permalink === '') {
            return '';
        }
        $page = (int) $page;
        if ($page > 1) {
            if (get_option('permalink_structure') === '') {
                $permalink = add_query_arg('page', $page, $permalink);
            } else {
                global $wp_rewrite;
                if ('page' === get_option('show_on_front') && (int) get_option('page_on_front') === (int) $post->ID) {
                    $suffix = $wp_rewrite->pagination_base . '/' . $page;
                } else {
                    $suffix = (string) $page;
                }
                $permalink = trailingslashit($permalink) . user_trailingslashit($suffix, 'single_paged');
            }
        }
        return esc_url(self::clean_canonical_url($permalink));
    }

    /**
     * @return array<string,string>
     */
    private function archive_adjacent_links() {
        if (is_singular() || (!is_home() && !is_archive() && !is_search())) {
            return array();
        }
        global $wp_query;
        $pages = ($wp_query instanceof WP_Query) ? (int) $wp_query->max_num_pages : 0;
        $page = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        if ($pages < 2 || $page > $pages || $this->archive_canonical_is_foreign()) {
            return array();
        }
        $links = array();
        if ($page >= 2) {
            $links['prev'] = $this->archive_page_address($page - 1);
        }
        if ($page < $pages) {
            $links['next'] = $this->archive_page_address($page + 1);
        }
        return $links;
    }

    /**
     * A saved canonical that names another URL.
     *
     * @return bool
     */
    private function archive_canonical_is_foreign() {
        $pair = $this->archive_saved_canonical();
        if ($pair === null) {
            return false;
        }
        $custom = $pair[0];
        if ($custom === '') {
            return false;
        }
        return !self::canonical_urls_match($custom, $pair[1]);
    }

    /**
     * Saved canonical and this archive's first page, when the view has one.
     *
     * @return array{0:string,1:string}|null
     */
    private function archive_saved_canonical() {
        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if (!$term instanceof WP_Term) {
                return array('', '');
            }
            $link = get_term_link($term);
            $own = (is_wp_error($link) || !is_string($link)) ? '' : $link;
            $custom = '';
            if (class_exists('AISEO_Taxonomy_SEO')) {
                $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
                $custom = (!empty($meta['canonical']) && is_string($meta['canonical'])) ? $meta['canonical'] : '';
            }
            return array($custom, $own);
        }
        if (is_home()) {
            $posts_page = (int) get_option('page_for_posts');
            $custom = $posts_page ? get_post_meta($posts_page, '_aiseo_canonical_url', true) : '';
            $own = $posts_page ? get_permalink($posts_page) : home_url('/');
            return array(is_string($custom) ? $custom : '', is_string($own) ? $own : home_url('/'));
        }
        if (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_id')) {
            $shop_id = (int) wc_get_page_id('shop');
            $custom = $shop_id ? get_post_meta($shop_id, '_aiseo_canonical_url', true) : '';
            $shop_link = $shop_id ? get_permalink($shop_id) : '';
            $own = (is_string($shop_link) && $shop_link !== '') ? $shop_link : get_pagenum_link(1);
            return array(is_string($custom) ? $custom : '', is_string($own) ? $own : '');
        }
        return null;
    }

    /**
     * The address the canonical tag uses for one page of this archive.
     *
     * @param int $page Page number.
     * @return string
     */
    private function archive_page_address($page) {
        $page = max(1, (int) $page);
        $url = '';
        if (is_category() || is_tag() || is_tax()) {
            $pair = $this->archive_saved_canonical();
            $custom = is_array($pair) ? $pair[0] : '';
            $own = is_array($pair) ? $pair[1] : '';
            $url = self::canonical_for_page($custom, $own, $page);
        } elseif (is_author()) {
            $user = get_queried_object();
            if (!$user instanceof WP_User) {
                return '';
            }
            $url = $page > 1 ? get_pagenum_link($page) : get_author_posts_url($user->ID);
        } elseif (is_home()) {
            $pair = $this->archive_saved_canonical();
            $custom = is_array($pair) ? $pair[0] : '';
            $own = is_array($pair) ? $pair[1] : home_url('/');
            $url = self::canonical_for_page($custom, $own, $page);
        } elseif (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_id')) {
            $pair = $this->archive_saved_canonical();
            $custom = is_array($pair) ? $pair[0] : '';
            $own = is_array($pair) ? $pair[1] : '';
            $url = self::canonical_for_page($custom, $own, $page);
        } elseif (is_search()) {
            $query = get_search_query(false);
            $query = is_string($query) ? trim(wp_strip_all_tags($query)) : '';
            $url = $page > 1 ? get_pagenum_link($page) : get_search_link($query);
        } else {
            $url = get_pagenum_link($page);
        }
        return esc_url(self::clean_canonical_url(is_string($url) ? $url : ''));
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
        echo '<link rel="canonical" href="' . esc_url(self::clean_canonical_url($canonical)) . '">' . "\n";
    }

    /**
     * Canonical for this view of a post. Later pages of a split post point at themselves.
     * A saved canonical that names a different URL still wins.
     *
     * @param WP_Post $post Post object.
     * @return string
     */
    public static function canonical_url($post) {
        if (!$post instanceof WP_Post) {
            return '';
        }
        $custom = get_post_meta($post->ID, '_aiseo_canonical_url', true);
        $permalink = get_permalink($post->ID);
        $permalink = is_string($permalink) ? $permalink : '';
        if (is_string($custom) && trim($custom) !== '' && ($permalink === '' || !self::urls_are_same($custom, $permalink))) {
            return esc_url(self::clean_canonical_url($custom));
        }
        $page = (int) get_query_var('page');
        if ($page > 1 && is_singular() && $permalink !== '') {
            if (get_option('permalink_structure') === '') {
                return esc_url(self::clean_canonical_url(add_query_arg('page', $page, $permalink)));
            }
            global $wp_rewrite;
            if ('page' === get_option('show_on_front') && (int) get_option('page_on_front') === (int) $post->ID) {
                $suffix = $wp_rewrite->pagination_base . '/' . $page;
            } else {
                $suffix = (string) $page;
            }
            return esc_url(self::clean_canonical_url(trailingslashit($permalink) . user_trailingslashit($suffix, 'single_paged')));
        }
        return esc_url(self::clean_canonical_url($permalink));
    }

    /**
     * Later pages of an archive point at themselves.
     * A canonical that names a different URL still wins.
     *
     * @param string $custom Saved canonical.
     * @param string $own    This archive's first page.
     * @param int    $paged  Page number.
     * @return string
     */
    public static function canonical_for_page($custom, $own, $paged) {
        $custom = is_string($custom) ? trim($custom) : '';
        $own = is_string($own) ? trim($own) : '';
        $paged = (int) $paged;
        if ($paged > 1 && ($custom === '' || self::canonical_urls_match($custom, $own))) {
            $page_url = get_pagenum_link($paged);
            return is_string($page_url) ? $page_url : $own;
        }
        return $custom !== '' ? $custom : $own;
    }

    /**
     * @param string $left  First URL.
     * @param string $right Second URL.
     * @return bool
     */
    private static function canonical_urls_match($left, $right) {
        $left = untrailingslashit(strtolower(self::clean_canonical_url($left)));
        $right = untrailingslashit(strtolower(self::clean_canonical_url($right)));
        return $left !== '' && $left === $right;
    }

    /**
     * The post tells search that another URL is the real one.
     *
     * @param WP_Post|int $post Post.
     * @return bool
     */
    public static function canonical_points_elsewhere($post) {
        if (!$post instanceof WP_Post) {
            $post = get_post($post);
        }
        if (!$post instanceof WP_Post) {
            return false;
        }
        $custom = get_post_meta($post->ID, '_aiseo_canonical_url', true);
        if (!is_string($custom) || trim($custom) === '') {
            return false;
        }
        $permalink = get_permalink($post->ID);
        if (!is_string($permalink) || $permalink === '') {
            return true;
        }
        return !self::urls_are_same($custom, $permalink);
    }

    /**
     * Whether two addresses are the same page, ignoring a trailing slash and the query string.
     *
     * @param string $left  First URL.
     * @param string $right Second URL.
     * @return bool
     */
    public static function urls_are_same($left, $right) {
        $left_id = self::url_identity($left);
        $right_id = self::url_identity($right);
        return $left_id !== '' && $left_id === $right_id;
    }

    /**
     * Host and path, so a trailing slash or a tracking query does not look like a different page.
     *
     * @param string $url URL.
     * @return string
     */
    private static function url_identity($url) {
        $parts = wp_parse_url(html_entity_decode((string) $url, ENT_QUOTES, 'UTF-8'));
        if (!is_array($parts)) {
            return '';
        }
        $host = isset($parts['host']) ? strtolower((string) $parts['host']) : '';
        $path = isset($parts['path']) ? untrailingslashit((string) $parts['path']) : '';
        if ($path === '') {
            $path = '/';
        }
        return $host . $path;
    }
    
    /**
     * Output robots meta tag
     *
     * @param WP_Post $post Post object
     */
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
        $post = get_post($post_id);
        if ($post instanceof WP_Post && $post->post_password !== '') {
            return true;
        }
        if (self::is_shop_utility_page($post_id)) {
            return true;
        }
        if (in_array(get_post_meta($post_id, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
            return true;
        }
        if (get_post_meta($post_id, '_aiseo_robots_index', true) === 'noindex') {
            return true;
        }
        return self::product_is_out_of_stock_noindex($post_id);
    }

    /**
     * Cart, checkout, and account pages are not public content.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private static function is_shop_utility_page($post_id) {
        if (!function_exists('wc_get_page_id')) {
            return false;
        }
        foreach (array('cart', 'checkout', 'myaccount') as $page) {
            if ((int) wc_get_page_id($page) === (int) $post_id) {
                return true;
            }
        }
        return false;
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
        
        // Published time
        echo '<meta property="article:published_time" content="' . esc_attr(get_the_date('c', $post->ID)) . '">' . "\n";
        
        // Modified time
        echo '<meta property="article:modified_time" content="' . esc_attr(get_the_modified_date('c', $post->ID)) . '">' . "\n";
        
        // Keywords (if set)
        $keywords = get_post_meta($post->ID, '_aiseo_meta_keywords', true);
        if (!empty($keywords)) {
            echo '<meta name="keywords" content="' . esc_attr($keywords) . '">' . "\n";
        }
        
        // Focus keyword as primary keyword
        $focus_keyword = get_post_meta($post->ID, '_aiseo_focus_keyword', true);
        if (!empty($focus_keyword)) {
            echo '<meta name="news_keywords" content="' . esc_attr($focus_keyword) . '">' . "\n";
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
            return self::title_for_later_page($custom);
        }

        return self::title_for_later_page($title);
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
            return self::title_for_later_page($custom);
        }

        return self::title_for_later_page($title);
    }
    
    /**
     * Get meta title for post
     *
     * @param WP_Post $post Post object
     * @return string Meta title
     */
    private function get_meta_title($post) {
        // Check for custom meta title
        $meta_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
        
        if (!empty($meta_title)) {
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
    private function get_meta_description($post) {
        // Check for custom meta description
        $meta_description = get_post_meta($post->ID, '_aiseo_meta_description', true);
        
        if (!empty($meta_description)) {
            return $meta_description;
        }

        if (class_exists('AISEO_Homepage_SEO')) {
            $home_description = AISEO_Homepage_SEO::saved_front_description($post);
            if ($home_description !== '') {
                return $home_description;
            }
        }

        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_description($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        
        // Fallback to excerpt
        if (!empty($post->post_excerpt)) {
            return AISEO_Helpers::truncate_text($post->post_excerpt, 160);
        }
        
        // Fallback to content
        return AISEO_Helpers::truncate_text(AISEO_Helpers::post_plain_text($post), 160);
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
        
        $robots[] = $noindex ? 'noindex' : 'index';
        $robots[] = $nofollow ? 'nofollow' : 'follow';
        
        if ($noarchive) {
            $robots[] = 'noarchive';
        }
        
        if ($nosnippet) {
            $robots[] = 'nosnippet';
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
        $author_easy = class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy';
        $title_ready = is_string($title) && trim($title) !== '';
        $description_ready = is_string($description) && trim($description) !== '';
        $author_bio = trim(wp_strip_all_tags((string) $user->description));
        $noindex_on = in_array($noindex, array(true, 1, '1'), true);
        $default_title = class_exists('AISEO_Title_Templates') ? (new AISEO_Title_Templates())->format_author_title($user) : '';
        $default_description = self::author_archive_description($user);
        wp_nonce_field('aiseo_author_seo', 'aiseo_author_seo_nonce');
        ?>
        <h2><?php echo $author_easy ? esc_html__('Author archive', 'seo-wordpress') : esc_html__('AISEO author archive', 'seo-wordpress'); ?></h2>
        <?php if ($author_easy && $title_ready && $description_ready) : ?>
            <p><?php esc_html_e('The title and description are filled in.', 'seo-wordpress'); ?></p>
        <?php elseif ($author_easy && $description_ready) : ?>
            <p><?php esc_html_e('The description is filled in. The title uses your name.', 'seo-wordpress'); ?></p>
        <?php elseif ($author_easy && $title_ready && $author_bio !== '') : ?>
            <p><?php esc_html_e('The title is filled in. The description uses your biography.', 'seo-wordpress'); ?></p>
        <?php elseif ($author_easy && $author_bio !== '') : ?>
            <p><?php esc_html_e('Search uses your name and biography.', 'seo-wordpress'); ?></p>
        <?php elseif ($author_easy) : ?>
            <p><?php echo esc_html($default_description !== '' ? __('Search uses your name and a short description.', 'seo-wordpress') : __('Add a biography. Search uses it on your author archive.', 'seo-wordpress')); ?></p>
        <?php endif; ?>
        <table class="form-table" role="presentation">
            <?php if ($author_easy) : ?>
            <tr class="hidden">
                <td>
                    <input type="hidden" name="aiseo_author_title" value="<?php echo esc_attr(is_string($title) ? $title : ''); ?>" />
                    <input type="hidden" name="aiseo_author_description" value="<?php echo esc_attr(is_string($description) ? $description : ''); ?>" />
                </td>
            </tr>
            <?php else : ?>
            <tr>
                <th scope="row"><label for="aiseo_author_title"><?php esc_html_e('SEO title', 'seo-wordpress'); ?></label></th>
                <td>
                    <input type="text" class="regular-text" name="aiseo_author_title" id="aiseo_author_title" value="<?php echo esc_attr(is_string($title) ? $title : ''); ?>" />
                    <?php if (!$title_ready && $default_title !== '') : ?>
                        <p class="description"><?php echo esc_html(sprintf(
                            /* translators: %s: title search will use. */
                            __('Leave empty to use “%s”.', 'seo-wordpress'),
                            $default_title
                        )); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <tr>
                <th scope="row"><label for="aiseo_author_description"><?php esc_html_e('Meta description', 'seo-wordpress'); ?></label></th>
                <td>
                    <textarea class="large-text" rows="3" name="aiseo_author_description" id="aiseo_author_description"><?php echo esc_textarea(is_string($description) ? $description : ''); ?></textarea>
                    <?php if (!$description_ready && $default_description !== '') : ?>
                        <p class="description"><?php echo esc_html(sprintf(
                            /* translators: %s: description search will use. */
                            __('Leave empty to use “%s”.', 'seo-wordpress'),
                            $default_description
                        )); ?></p>
                    <?php endif; ?>
                </td>
            </tr>
            <?php endif; ?>
            <?php if (!$author_easy) : ?>
            <tr>
                <th scope="row"><?php esc_html_e('Search engines', 'seo-wordpress'); ?></th>
                <td>
                    <label for="aiseo_author_noindex">
                        <input type="checkbox" name="aiseo_author_noindex" id="aiseo_author_noindex" value="1" <?php checked($noindex_on); ?> />
                        <?php esc_html_e('Noindex this author archive', 'seo-wordpress'); ?>
                    </label>
                </td>
            </tr>
            <?php elseif ($noindex_on) : ?>
            <tr class="hidden">
                <td>
                    <input type="hidden" name="aiseo_author_noindex" value="1" />
                </td>
            </tr>
            <?php endif; ?>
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

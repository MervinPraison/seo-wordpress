<?php
/**
 * AISEO Global Title Templates
 *
 * Handles global title templates and suffixes for different page types
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Title_Templates {
    
    /**
     * Option key for title templates
     */
    const OPTION_KEY = 'aiseo_title_templates';
    const PUBLIC_FIELDS_OPTION = 'aiseo_title_template_fields';
    const FIELD_TOKEN = '/%field_([^%\s]*)%/';
    
    /**
     * Default templates
     */
    private $defaults = array(
        'separator' => '|',
        'separator_position' => 'right', // left or right
        'post_title' => '%title% %sep% %sitename%',
        'page_title' => '%title% %sep% %sitename%',
        'category_title' => '%term% %sep% %sitename%',
        'tag_title' => '%term% %sep% %sitename%',
        'taxonomy_title' => '%term% %sep% %sitename%',
        'archive_title' => '%archive_type% %sep% %sitename%',
        'author_title' => '%author% %sep% %sitename%',
        'search_title' => 'Search Results for "%search%" %sep% %sitename%',
        '404_title' => 'Page Not Found %sep% %sitename%',
        'date_title' => '%date% %sep% %sitename%',
        'post_description' => '%excerpt%',
        'page_description' => '%excerpt%',
        'category_description' => '%term_description%',
        'tag_description' => '%term_description%',
        'taxonomy_description' => '%term_description%',
        'author_description' => '%author_bio%',
    );
    
    /**
     * Available placeholders
     */
    private $placeholders = array(
        '%title%' => 'Post/Page title',
        '%sitename%' => 'Site name',
        '%tagline%' => 'Site tagline',
        '%sep%' => 'Separator',
        '%term%' => 'Category/Tag name',
        '%author%' => 'Author name',
        '%search%' => 'Search query',
        '%date%' => 'Post or archive date',
        '%currentyear%' => 'Current year',
        '%categories%' => 'Post categories',
        '%archive_type%' => 'Archive type (e.g., "Archives")',
        '%page%' => 'Page number',
        '%excerpt%' => 'Post excerpt or trimmed content',
        '%content%' => 'Trimmed post content',
        '%term_description%' => 'Category or tag description',
        '%author_bio%' => 'Author biographical info',
    );
    
    /**
     * Initialize title templates
     */
    public function init() {
        // Filter document title parts
        add_filter('document_title_parts', array($this, 'filter_title_parts'), 15);
        add_filter('document_title_separator', array($this, 'filter_separator'), 10);
    }
    
    /**
     * Get all templates
     *
     * @return array Templates
     */
    public function get_templates() {
        $templates = get_option(self::OPTION_KEY, array());
        return wp_parse_args($templates, $this->defaults);
    }
    
    /**
     * Update templates
     *
     * @param array $templates Templates to update.
     * @param bool  $include_defaults Whether to persist defaults for unsaved keys.
     * @return bool Success
     */
    public function update_templates($templates, $include_defaults = true) {
        $current = $include_defaults ? $this->get_templates() : (array) get_option(self::OPTION_KEY, array());
        
        $scoped = null;
        foreach ($templates as $key => $value) {
            if (!is_string($value)) {
                continue;
            }
            if (!array_key_exists($key, $this->defaults)) {
                $scoped = $scoped ?? ($this->scoped_formats('title') + $this->scoped_formats('description'));
                if (!isset($scoped[$key])) {
                    continue;
                }
            }
            $current[$key] = ($key === 'separator' || $key === 'separator_position')
                ? sanitize_text_field($value) : self::sanitize_template($value);
        }
        
        $updated = update_option(self::OPTION_KEY, $current);
        if ($updated) {
            delete_transient('aiseo_dashboard_audit');
        }
        return $updated;
    }
    
    /** Preserve recognized template variables when sanitizing percent-encoded text. */
    public static function sanitize_template($value) {
        if (!is_string($value)) {
            return '';
        }
        $tokens = array_keys((new self())->get_placeholders());
        $tokens = array_map(static function ($token) {
            return preg_quote($token, '/');
        }, $tokens);
        $pattern = '/(?:' . implode('|', $tokens) . '|%field_(?:_sku|[A-Za-z][A-Za-z0-9_-]{0,63})%)/';
        $prefix = 'aiseo-format-token-';
        while (strpos($value, $prefix) !== false) {
            $prefix .= '_';
        }
        $restore = array();
        $masked = preg_replace_callback($pattern, static function ($match) use ($prefix, &$restore) {
            $marker = $prefix . count($restore) . '-end';
            $restore[$marker] = $match[0];
            return $marker;
        }, $value);
        return strtr(sanitize_text_field($masked), $restore);
    }

    /** Registered public content types and taxonomies that can have their own formats. */
    public function scoped_formats($field) {
        $formats = array();
        $title = $field === 'title';
        $base_tokens = array('%sep%', '%sitename%', '%tagline%');
        foreach (get_post_types(array('public' => true, '_builtin' => false), 'objects') as $type) {
            if (!is_post_type_viewable($type)) {
                continue;
            }
            $tokens = array_merge(array('%title%', '%author%'), $title ? array('%page%') : array('%excerpt%', '%content%'));
            $formats['post_type_' . $type->name . '_' . $field] = array(
                'label' => $type->labels->singular_name,
                'tokens' => array_merge($tokens, $base_tokens),
                'allow_fields' => true,
            );
            if ($type->has_archive) {
                $formats['archive_' . $type->name . '_' . $field] = array(
                    /* translators: %s: Plural public post type label. */
                    'label' => sprintf(__('%s archive', 'seo-wordpress'), $type->labels->name),
                    'tokens' => array_merge(array('%archive_type%', '%page%'), $base_tokens),
                );
            }
        }
        foreach (get_taxonomies(array('public' => true, '_builtin' => false), 'objects') as $taxonomy) {
            if (is_taxonomy_viewable($taxonomy)) {
                $formats['taxonomy_' . $taxonomy->name . '_' . $field] = array(
                    'label' => $taxonomy->labels->name,
                    'tokens' => array_merge(array('%term%', $title ? '%page%' : '%term_description%'), $base_tokens),
                );
            }
        }
        return $formats;
    }

    /** Use a per-type format only when it has been set. */
    private function post_format($post, $templates, $field) {
        $key = $post->post_type === 'page' ? 'page' : 'post';
        $specific = $templates['post_type_' . $post->post_type . '_' . $field] ?? '';
        return $specific !== '' ? $specific : $templates[$key . '_' . $field];
    }

    /** Use a per-taxonomy format only when it has been set. */
    private function term_format($term, $templates, $field) {
        $key = array('category' => 'category', 'post_tag' => 'tag')[$term->taxonomy] ?? 'taxonomy';
        $specific = $templates['taxonomy_' . $term->taxonomy . '_' . $field] ?? '';
        return $specific !== '' ? $specific : $templates[$key . '_' . $field];
    }

    public function format_post_type_archive_description($type) {
        $templates = $this->get_templates();
        $format = $templates['archive_' . $type->name . '_description'] ?? '';
        return $format !== '' ? $this->parse_template($format, array('title' => $type->labels->name), $templates) : '';
    }

    /**
     * Get available placeholders
     *
     * @return array Placeholders
     */
    public function get_placeholders() {
        return $this->placeholders;
    }

    /** The exact post metadata keys an administrator has chosen to publish in formats. */
    public function get_public_fields() {
        return $this->normalize_public_fields((array) get_option(self::PUBLIC_FIELDS_OPTION, array()));
    }

    /** Save keys only. Values stay on the post and can be revoked at any time. */
    public function update_public_fields($input) {
        if (!current_user_can('manage_options') || !is_string($input)) {
            return false;
        }
        $keys = preg_split('/[\s,]+/', $input, -1, PREG_SPLIT_NO_EMPTY);
        $fields = $this->normalize_public_fields($keys);
        // Keep the allow-list out of the autoloaded options. Only custom formats need it.
        $updated = update_option(self::PUBLIC_FIELDS_OPTION, $fields, false);
        if ($updated) {
            delete_transient('aiseo_dashboard_audit');
        }
        return $updated;
    }

    private function normalize_public_fields($keys) {
        $fields = array();
        foreach ($keys as $key) {
            // WooCommerce publishes SKU as product metadata. Other protected keys stay private.
            if ($key === '_sku' || (is_string($key) && preg_match('/\A[A-Za-z][A-Za-z0-9_-]{0,63}\z/', $key) && !is_protected_meta($key, 'post'))) {
                $fields[$key] = $key;
                if (count($fields) >= 30) {
                    break;
                }
            }
        }
        return array_values($fields);
    }

    /** Whether saving a generated snapshot would pin a dynamic field value. */
    public function post_format_uses_public_fields($post, $field) {
        return (bool) preg_match(self::FIELD_TOKEN, $this->post_format($post, $this->get_templates(), $field));
    }
    
    /**
     * Filter document title separator
     *
     * @param string $sep Current separator
     * @return string Modified separator
     */
    public function filter_separator($sep) {
        $templates = $this->get_templates();
        return !empty($templates['separator']) ? $templates['separator'] : $sep;
    }
    
    /**
     * Title format for a post or page, used for meta and Open Graph fallbacks.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    public function format_post_title($post) {
        if (!$post instanceof WP_Post) {
            return '';
        }
        $templates = $this->get_templates();
        return $this->parse_template($this->post_format($post, $templates, 'title'), array('title' => $post->post_title), $templates, array(), $post);
    }

    /**
     * Description format for a post or page.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    public function format_post_description($post) {
        if (!$post instanceof WP_Post || $post->post_password !== '') {
            return '';
        }
        $templates = $this->get_templates();
        $format = $this->post_format($post, $templates, 'description');
        $content = AISEO_Helpers::strip_shortcodes_and_tags((string) $post->post_content);
        $excerpt = AISEO_Helpers::strip_shortcodes_and_tags((string) $post->post_excerpt);
        if ($excerpt === '') {
            $excerpt = $content;
        }
        if (trim($excerpt) === '' && strpos($format, '%excerpt%') !== false) {
            $excerpt = $this->bricks_text($post->ID);
        }
        $parsed = $this->parse_template(
            $format,
            array('title' => $post->post_title),
            $templates,
            array(
                '%excerpt%' => AISEO_Helpers::truncate_text($excerpt, 160),
                '%content%' => AISEO_Helpers::truncate_text($content, 160),
            ),
            $post
        );
        return AISEO_Helpers::truncate_text($parsed, 160);
    }

    /** Read saved text elements without rendering a builder or executing dynamic tags. */
    private function bricks_text($post_id) {
        $elements = get_post_meta($post_id, '_bricks_page_content_2', true);
        if (is_string($elements)) {
            $decoded = json_decode($elements, true);
            $elements = is_array($decoded) ? $decoded : array();
        }
        if (!is_array($elements)) {
            return '';
        }
        $parts = array();
        foreach ($elements as $element) {
            if (!is_array($element)) {
                continue;
            }
            $name = isset($element['name']) ? (string) $element['name'] : '';
            if (!in_array($name, array('text', 'text-basic', 'section'), true)) {
                continue;
            }
            $text = isset($element['settings']['text']) && is_string($element['settings']['text']) ? $element['settings']['text'] : '';
            $text = trim(wp_strip_all_tags((string) preg_replace('/\{[^{}]+\}/', ' ', $text)));
            if ($text !== '') {
                $parts[] = $text;
            }
        }
        return implode(' ', $parts);
    }

    /** Format an author description from public profile data only. */
    public function format_author_description($author) {
        if (!$author instanceof WP_User) {
            return '';
        }
        $templates = $this->get_templates();
        $bio = get_user_meta($author->ID, 'description', true);
        $bio = is_string($bio) ? wp_strip_all_tags($bio, true) : '';
        $description = $this->parse_template(
            $templates['author_description'],
            array('title' => $author->display_name),
            $templates,
            array('%author%' => $author->display_name, '%author_bio%' => $bio)
        );
        return $description !== '' ? $description : $bio;
    }

    /**
     * Description format for a category, tag or custom taxonomy archive.
     *
     * @param WP_Term $term Term.
     * @return string
     */
    public function format_term_description($term) {
        if (!$term instanceof WP_Term) {
            return '';
        }
        $templates = $this->get_templates();
        $term_desc = is_string($term->description) ? wp_strip_all_tags($term->description) : '';
        $parsed = $this->parse_template(
            $this->term_format($term, $templates, 'description'),
            array('title' => $term->name),
            $templates,
            array(
                '%term%' => $term->name,
                '%term_description%' => AISEO_Helpers::truncate_text($term_desc, 160),
            )
        );
        $parsed = AISEO_Helpers::truncate_text($parsed, 160);
        if ($parsed === '') {
            $parsed = AISEO_Helpers::truncate_text($term_desc, 160);
        }
        return $parsed;
    }

    /** Escape a complete saved archive title and distinguish subsequent pages. */
    public static function escaped_archive_title($title) {
        $label = self::page_title_label();
        if ($title !== '' && $label !== ''
            && !preg_match('/(?<![\p{L}\p{N}])' . preg_quote($label, '/') . '(?![\p{L}\p{N}])/iu', html_entity_decode($title, ENT_QUOTES | ENT_HTML5, 'UTF-8'))) {
            $title .= ' ' . (new self())->filter_separator('-') . ' ' . $label;
        }
        return esc_html($title);
    }

    private static function page_title_label() {
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($page < 2 || is_404()) {
            return '';
        }
        /* translators: %d: page number. */
        return sprintf(__('Page %d', 'seo-wordpress'), $page);
    }

    /**
     * Filter document title parts
     *
     * @param array $title_parts Title parts
     * @return array Modified title parts
     */
    public function filter_title_parts($title_parts) {
        if (is_post_type_archive() && !is_search() && !is_404()) {
            $type = get_queried_object();
            if ($type instanceof WP_Post_Type) {
                $settings = (new AISEO_CPT())->get_archive_seo($type->name);
                if (is_string($settings['meta_title']) && $settings['meta_title'] !== '') {
                    return array('title' => self::escaped_archive_title($settings['meta_title']));
                }
            }
        }

        if (is_author()) {
            $author = get_queried_object();
            if ($author instanceof WP_User) {
                $custom = get_user_meta($author->ID, '_aiseo_title', true);
                if (is_string($custom) && $custom !== '') {
                    return array('title' => self::escaped_archive_title($custom));
                }
            }
        }

        $templates = $this->get_templates();
        
        // Determine page type and get appropriate template
        $template = $this->get_current_template($templates);
        
        if (empty($template)) {
            return $title_parts;
        }
        
        // Parse template and build title
        $post = is_singular() ? get_queried_object() : null;
        $parsed_title = $this->parse_template($template, $title_parts, $templates, array(), $post);
        
        if (!empty($parsed_title)) {
            // Return as single title to override default behavior
            return array('title' => esc_html($parsed_title));
        }
        
        return $title_parts;
    }
    
    /**
     * Get template for current page type
     *
     * @param array $templates All templates
     * @return string Template string
     */
    private function get_current_template($templates) {
        if (is_singular() && !is_attachment()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post && is_post_type_viewable($post->post_type)) {
                if (in_array($post->post_type, array('post', 'page'), true)) {
                    return $this->post_format($post, $templates, 'title');
                }
                return $templates['post_type_' . $post->post_type . '_title'] ?? '';
            }
        }

        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                return $this->term_format($term, $templates, 'title');
            }
        }

        if (is_author()) {
            return $templates['author_title'];
        }
        
        if (is_search()) {
            return $templates['search_title'];
        }
        
        if (is_404()) {
            return $templates['404_title'];
        }
        
        if (is_date()) {
            return $templates['date_title'];
        }
        
        if (is_post_type_archive()) {
            $type = get_queried_object();
            if ($type instanceof WP_Post_Type && !empty($templates['archive_' . $type->name . '_title'])) {
                return $templates['archive_' . $type->name . '_title'];
            }
        }

        if (is_archive()) {
            return $templates['archive_title'];
        }
        
        return '';
    }
    
    /**
     * Parse template and replace placeholders
     *
     * @param string $template Template string
     * @param array $title_parts Original title parts
     * @param array $templates All templates
     * @param array $extra Extra placeholder replacements.
     * @param WP_Post|null $post Explicit post context for user-approved custom fields.
     * @return string Parsed title
     */
    private function parse_template($template, $title_parts, $templates, $extra = array(), $post = null) {
        $replacements = array(
            '%sitename%' => get_bloginfo('name'),
            '%tagline%' => get_bloginfo('description'),
            '%sep%' => $templates['separator'],
        );
        if (is_array($extra)) {
            $replacements = array_merge($replacements, $extra);
        }
        
        // Get title based on context
        if (isset($title_parts['title'])) {
            $replacements['%title%'] = $title_parts['title'];
        }
        
        // Term name for taxonomies
        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term) {
                $replacements['%term%'] = $term->name;
            }
        }
        
        if ($post instanceof WP_Post && strpos($template, '%author%') !== false) {
            $replacements['%author%'] = get_the_author_meta('display_name', $post->post_author);
        }

        if (strpos($template, '%currentyear%') !== false) {
            $replacements['%currentyear%'] = wp_date('Y');
        }
        if ($post instanceof WP_Post && strpos($template, '%categories%') !== false) {
            $categories = wp_get_post_categories($post->ID, array('fields' => 'names'));
            $replacements['%categories%'] = is_array($categories) ? implode(', ', $categories) : '';
        }
        if ($post instanceof WP_Post && strpos($template, '%date%') !== false) {
            $replacements['%date%'] = get_the_date('', $post);
        }

        // Author name
        if (is_author()) {
            $author = get_queried_object();
            if ($author) {
                $replacements['%author%'] = $author->display_name;
            }
        }
        
        // Search query
        if (is_search()) {
            $replacements['%search%'] = get_search_query();
        }
        
        // Date archives. The main loop has not started when the title is built.
        if (is_date()) {
            $year = (int) get_query_var('year');
            $month = (int) get_query_var('monthnum');
            $day = (int) get_query_var('day');
            if (is_day() && $year && $month && $day) {
                $replacements['%date%'] = date_i18n(get_option('date_format'), mktime(0, 0, 0, $month, $day, $year));
            } elseif (is_month() && $year && $month) {
                $replacements['%date%'] = date_i18n('F Y', mktime(0, 0, 0, $month, 1, $year));
            } elseif ($year) {
                $replacements['%date%'] = (string) $year;
            }
        }
        
        // Archive type
        if (is_archive()) {
            $replacements['%archive_type%'] = post_type_archive_title('', false) ?: __('Archives', 'seo-wordpress');
        }
        
        // Page number
        $replacements['%page%'] = self::page_title_label();
        
        // Replace placeholders
        if (preg_match_all(self::FIELD_TOKEN, $template, $matches)) {
            $fields = $post instanceof WP_Post && $post->post_status === 'publish' && $post->post_password === ''
                && is_post_type_viewable($post->post_type) ? $this->get_public_fields() : array();
            foreach ($matches[1] as $index => $key) {
                $token = $matches[0][$index];
                if (array_key_exists($token, $replacements)) {
                    continue;
                }
                $value = '';
                if (in_array($key, $fields, true) && ($key !== '_sku' || ($post->post_type === 'product' && function_exists('wc_get_product')))) {
                    $values = get_post_meta($post->ID, $key, false);
                    if (count($values) === 1 && (is_string($values[0]) || is_int($values[0]) || is_float($values[0]))) {
                        $value = sanitize_text_field((string) $values[0]);
                    }
                }
                $replacements[$token] = $value;
            }
            // Expand only tokens in the format, never tokens contained in field values.
            $title = strtr($template, $replacements);
        } else {
            $title = str_replace(array_keys($replacements), array_values($replacements), $template);
        }
        if (trim($title) !== '' && strpos($template, '%page%') === false && $replacements['%page%'] !== '') {
            $title .= ' ' . $templates['separator'] . ' ' . $replacements['%page%'];
        }
        
        // Clean up multiple separators and spaces without expanding PCRE backreferences in the separator.
        $sep = preg_quote($templates['separator'], '/');
        $separator_replacement = ' ' . $templates['separator'] . ' ';
        $title = (string) preg_replace_callback(
            '/\s*' . $sep . '\s*' . $sep . '\s*/',
            static function () use ($separator_replacement) {
                return $separator_replacement;
            },
            $title
        );
        $title = preg_replace('/\s+/', ' ', $title);
        $title = trim($title, ' ' . $templates['separator']);
        
        return $title;
    }
}

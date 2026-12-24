<?php
/**
 * AISEO Image SEO Class
 * 
 * Handles AI-powered image optimization including alt text generation,
 * filename suggestions, and image SEO scoring.
 *
 * @package AISEO
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Image_SEO {
    
    /**
     * Register upload and cache hooks. Service instances have no hook side effects.
     */
    public function init() {
        add_action('add_attachment', [$this, 'handle_attachment_added']);
        add_action('rest_after_insert_attachment', [$this, 'handle_rest_attachment_added'], 10, 3);
        add_action('delete_attachment', [$this, 'clear_stats_cache']);
        add_action('updated_post_meta', [$this, 'maybe_clear_stats_cache_on_meta'], 10, 4);
        add_action('added_post_meta', [$this, 'maybe_clear_stats_cache_on_meta'], 10, 4);
        add_action('deleted_post_meta', [$this, 'maybe_clear_stats_cache_on_meta'], 10, 4);
    }

    public function init_admin() {
        add_filter('manage_media_columns', array($this, 'media_columns'));
        add_action('manage_media_custom_column', array($this, 'media_alt'), 10, 2);
        add_filter('views_upload', array($this, 'missing_alt_view'));
        add_action('pre_get_posts', array($this, 'filter_media_list'));
        add_filter('ajax_query_attachments_args', array($this, 'filter_media_grid'));
        add_action('admin_menu', [$this, 'add_admin_menu'], 20);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        
        // AJAX handlers
        add_action('wp_ajax_aiseo_image_generate_alt', [$this, 'ajax_generate_single_alt']);
        add_action('wp_ajax_aiseo_get_missing_alt', [$this, 'ajax_get_missing_alt']);
    }

    public function media_columns($columns) {
        $columns['aiseo_alt'] = __('Alt text', 'seo-wordpress');
        return $columns;
    }

    public function media_alt($column, $id) {
        if ($column !== 'aiseo_alt' || !wp_attachment_is_image($id)) {
            return;
        }
        $alt = get_post_meta($id, '_wp_attachment_image_alt', true);
        if ($alt !== '' || !current_user_can('edit_post', $id)) {
            echo esc_html($alt);
            return;
        }
        ?>
        <div class="aiseo-media-alt">
            <label><span class="screen-reader-text"><?php esc_html_e('Alt text', 'seo-wordpress'); ?></span><textarea rows="2"></textarea></label>
            <button type="button" class="button button-small" data-image="<?php echo esc_attr($id); ?>"><?php esc_html_e('Save alt text', 'seo-wordpress'); ?></button>
            <span role="status"></span>
        </div>
        <?php
    }

    public function missing_alt_view($views) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
        $active = isset($_GET['aiseo_needs_alt']) && $_GET['aiseo_needs_alt'] === '1';
        $url = add_query_arg(array('aiseo_needs_alt' => '1', 'mode' => 'list'), admin_url('upload.php'));
        $views['aiseo_needs_alt'] = '<a href="' . esc_url($url) . '"' . ($active ? ' class="current" aria-current="page"' : '') . '>'
            . esc_html__('Missing alt text', 'seo-wordpress') . '</a>';
        return $views;
    }

    private function missing_alt_query($existing) {
        $missing = array(
            'relation' => 'OR',
            array('key' => '_wp_attachment_image_alt', 'compare' => 'NOT EXISTS'),
            array('key' => '_wp_attachment_image_alt', 'value' => ''),
        );
        return empty($existing) ? $missing : array('relation' => 'AND', $existing, $missing);
    }

    public function filter_media_list($query) {
        global $pagenow;
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only list filter.
        if ($pagenow === 'upload.php' && $query->is_main_query() && isset($_GET['aiseo_needs_alt']) && $_GET['aiseo_needs_alt'] === '1') {
            $query->set('post_mime_type', 'image');
            $query->set('meta_query', $this->missing_alt_query($query->get('meta_query')));
        }
    }

    public function filter_media_grid($args) {
        $referer = wp_get_referer();
        if ($referer && wp_parse_url($referer, PHP_URL_PATH) === wp_parse_url(admin_url('upload.php'), PHP_URL_PATH)) {
            wp_parse_str((string) wp_parse_url($referer, PHP_URL_QUERY), $params);
            if (isset($params['aiseo_needs_alt']) && $params['aiseo_needs_alt'] === '1') {
                $args['post_mime_type'] = 'image';
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only for the explicitly filtered media grid.
                $args['meta_query'] = $this->missing_alt_query($args['meta_query'] ?? array());
            }
        }
        return $args;
    }

    /**
     * Clear cached image SEO stats transients.
     */
    public function clear_stats_cache() {
        delete_transient('aiseo_image_seo_stats');
        delete_transient('aiseo_image_seo_ai_count');
    }

    /**
     * Clear image stats cache when attachment alt text metadata changes.
     *
     * @param int|array $meta_id    Meta ID.
     * @param int       $object_id  Object ID.
     * @param string    $meta_key   Meta key.
     * @param mixed     $meta_value Meta value.
     */
    public function maybe_clear_stats_cache_on_meta($meta_id, $object_id, $meta_key, $meta_value) {
        unset($meta_id, $object_id, $meta_value);
        if ($meta_key === '_wp_attachment_image_alt' || $meta_key === '_aiseo_ai_generated_alt') {
            $this->clear_stats_cache();
        }
    }
    
    /**
     * Add admin menu page
     */
    public function add_admin_menu() {
        add_submenu_page(
            'aiseo',
            __('Image SEO', 'seo-wordpress'),
            __('Image SEO', 'seo-wordpress'),
            'upload_files',
            'aiseo-image-seo',
            [$this, 'render_admin_page']
        );
    }
    
    /**
     * Enqueue admin scripts and styles
     */
    public function enqueue_scripts($hook) {
        if ($hook === 'upload.php') {
            wp_enqueue_script('aiseo-media-alt', AISEO_PLUGIN_URL . 'js/aiseo-media-alt.js', array('wp-api-fetch', 'wp-i18n'), AISEO_VERSION, true);
        }
        if ($hook !== 'aiseo_page_aiseo-image-seo') {
            return;
        }
        
        wp_enqueue_script('aiseo-image-seo', AISEO_PLUGIN_URL . 'js/aiseo-image-seo.js', ['jquery'], AISEO_VERSION, true);
        
        wp_localize_script('aiseo-image-seo', 'aiseoImageSeo', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aiseo_image_seo'),
            'strings' => [
                'generating' => __('Generating alt text...', 'seo-wordpress'),
                'success' => __('Alt text generated successfully', 'seo-wordpress'),
                'error' => __('Failed to generate alt text', 'seo-wordpress')
            ]
        ]);
    }
    
    public function handle_attachment_added($attachment_id) {
        $this->clear_stats_cache();
        // A REST request may still supply alt text after WordPress inserts the attachment.
        if ((defined('REST_REQUEST') && REST_REQUEST) || (function_exists('wp_is_rest_endpoint') && wp_is_rest_endpoint())) {
            return;
        }
        $this->maybe_set_alt_from_filename($attachment_id);
    }

    public function handle_rest_attachment_added($attachment, $request, $creating) {
        if ($creating) {
            $this->clear_stats_cache();
            if (!isset($request['alt_text'])) {
                $this->maybe_set_alt_from_filename($attachment->ID);
            }
        }
    }

    /**
     * Save a descriptive fallback for a new image with no alt metadata.
     *
     * @param int $attachment_id Attachment ID.
     */
    public function maybe_set_alt_from_filename($attachment_id) {
        $attachment_id = absint($attachment_id);
        if (!$attachment_id || !wp_attachment_is_image($attachment_id) || !current_user_can('edit_post', $attachment_id)
            || AISEO_Migration_Standby::active()
            || in_array(get_option('aiseo_enable_image_alt', '1'), array(false, 0, '0', ''), true)
            || metadata_exists('post', $attachment_id, '_wp_attachment_image_alt')) {
            return;
        }
        $alt = $this->alt_from_attachment($attachment_id);
        if ($alt !== '') {
            add_post_meta($attachment_id, '_wp_attachment_image_alt', wp_slash($alt), true);
        }
    }

    /**
     * Add an omitted alt attribute while respecting an explicit attribute value.
     *
     * @param array   $attr       Image attributes.
     * @param WP_Post $attachment Attachment.
     * @return array
     */
    public function fill_empty_alt($attr, $attachment) {
        if (!is_array($attr) || array_key_exists('alt', $attr) || !$attachment instanceof WP_Post) {
            return $attr;
        }
        if (metadata_exists('post', $attachment->ID, '_wp_attachment_image_alt')) {
            $alt = get_post_meta($attachment->ID, '_wp_attachment_image_alt', true);
            $attr['alt'] = is_string($alt) ? $alt : '';
            return $attr;
        }
        $alt = $this->alt_from_attachment($attachment->ID);
        if ($alt !== '') {
            $attr['alt'] = $alt;
        }
        return $attr;
    }

    /**
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    private function alt_from_attachment($attachment_id) {
        $file = get_attached_file($attachment_id);
        $filename = is_string($file) ? pathinfo(wp_basename($file), PATHINFO_FILENAME) : '';
        $title = get_post_field('post_title', $attachment_id, 'raw');
        foreach (array($title, $filename) as $candidate) {
            $name = sanitize_text_field(str_replace(array('-', '_'), ' ', $candidate));
            if (!preg_match('/\p{L}/u', $name)
                || preg_match('/^(?:screen\s*(?:shot|capture)|whatsapp image)(?:\s+\d.*)?$/i', $name)
                || preg_match('/^(?:img|dsc[fn]?|dji|pxl|mvimg|sam|pict?|image|photo|scan|untitled)\b[\s.\d]*(?:scaled|rotated)?$/i', $name)
                || preg_match('/^(?:img|dsc[fn]?|dji|pxl|mvimg|sam)\s*[a-z]?\d[\s.\d]*(?:mp|hdr|scaled|rotated)?$/i', $name)) {
                continue;
            }
            return $this->sanitize_alt_text($candidate === $filename ? $name : $candidate);
        }
        return '';
    }

    /**
     * Generate AI-powered alt text for an image
     *
     * @param int $image_id Attachment ID
     * @param array $options Generation options
     * @return string|WP_Error Generated alt text or error
     */
    public function generate_alt_text($image_id, $options = []) {
        // Validate image ID
        if (!wp_attachment_is_image($image_id)) {
            return new WP_Error('invalid_image', __('Invalid image ID', 'seo-wordpress'));
        }

        if (!current_user_can('upload_files') || !current_user_can('edit_post', $image_id)) {
            return new WP_Error('rest_forbidden', __('You are not allowed to edit this image.', 'seo-wordpress'));
        }
        
        // Get image data
        $post_id = wp_get_post_parent_id($image_id);
        
        // Get context from parent post
        $context = $this->build_context($image_id, $post_id);
        
        // Check if alt text already exists
        $existing_alt = get_post_meta($image_id, '_wp_attachment_image_alt', true);
        if (!empty($existing_alt) && empty($options['overwrite'])) {
            return new WP_Error('alt_exists', __('Alt text already exists', 'seo-wordpress'));
        }
        
        // Prepare context for AI with image URL
        $image_url = wp_get_attachment_url($image_id);
        $image_post = get_post($image_id);
        
        $image_context = [
            'image_url' => $image_url,
            'filename' => basename($image_url),
            'title' => $context['image_title'],
            'caption' => !empty($image_post->post_excerpt) ? $image_post->post_excerpt : '',
            'description' => !empty($image_post->post_content) ? $image_post->post_content : '',
            'parent_title' => $context['post_title'],
            'parent_content' => $context['surrounding_text']
        ];
        
        // Call OpenAI API
        $api = new AISEO_API();
        $response = $api->generate_alt_text($image_context);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        // Clean and validate alt text
        $alt_text = $this->sanitize_alt_text($response);
        
        // Save alt text
        update_post_meta($image_id, '_wp_attachment_image_alt', $alt_text);
        update_post_meta($image_id, '_aiseo_ai_generated_alt', true);
        update_post_meta($image_id, '_aiseo_alt_generated_at', current_time('mysql'));
        $this->clear_stats_cache();
        
        return $alt_text;
    }
    
    /**
     * Build context for AI alt text generation
     */
    private function build_context($image_id, $post_id) {
        $context = [
            'image_title' => get_the_title($image_id),
            'focus_keyword' => '',
            'post_title' => '',
            'surrounding_text' => ''
        ];
        
        // Permission to edit the attachment does not grant access to its parent.
        if ($post_id > 0 && current_user_can('edit_post', $post_id)) {
            $context['focus_keyword'] = get_post_meta($post_id, '_aiseo_focus_keyword', true);
            $context['post_title'] = get_the_title($post_id);
            
            $post_content = get_post_field('post_content', $post_id);
            $context['surrounding_text'] = $this->extract_surrounding_text(
                wp_get_attachment_url($image_id),
                $post_content
            );
        }
        
        return $context;
    }
    
    /**
     * Extract text surrounding an image in content
     */
    private function extract_surrounding_text($image_url, $content) {
        $image_filename = basename($image_url);
        $position = strpos($content, $image_filename);
        
        if ($position === false) {
            return mb_substr(wp_strip_all_tags($content), 0, 200, 'UTF-8');
        }
        
        $position = mb_strlen(substr($content, 0, $position), 'UTF-8');
        $before = mb_substr($content, max(0, $position - 200), min($position, 200), 'UTF-8');
        $after = mb_substr($content, $position, 200, 'UTF-8');
        
        return wp_strip_all_tags($before . ' ' . $after);
    }
    
    /**
     * Build AI prompt for alt text generation
     */
    private function build_alt_text_prompt($context) {
        $prompt = "Generate SEO-optimized alt text for an image.\n\n";
        
        if (!empty($context['post_title'])) {
            $prompt .= "Post title: {$context['post_title']}\n";
        }
        
        if (!empty($context['focus_keyword'])) {
            $prompt .= "Focus keyword: {$context['focus_keyword']}\n";
        }
        
        if (!empty($context['surrounding_text'])) {
            $prompt .= "Context: {$context['surrounding_text']}\n";
        }
        
        $prompt .= "\nRequirements:\n";
        $prompt .= "- Maximum 125 characters\n";
        $prompt .= "- Include focus keyword naturally if provided\n";
        $prompt .= "- Be descriptive and specific\n";
        $prompt .= "- Avoid 'image of' or 'picture of'\n\n";
        $prompt .= "Alt text:";
        
        return $prompt;
    }
    
    /**
     * Sanitize and validate alt text
     */
    private function sanitize_alt_text($alt_text) {
        $alt_text = trim($alt_text, " \t\n\r\0\x0B\"'");
        $alt_text = sanitize_text_field($alt_text);
        
        if (mb_strlen($alt_text, 'UTF-8') > 125) {
            $alt_text = mb_substr($alt_text, 0, 122, 'UTF-8') . '...';
        }
        
        return $alt_text;
    }
    
    /**
     * Get attachment filesize in bytes from metadata first, falling back to filesystem.
     *
     * @param int $attachment_id Attachment ID.
     * @return int File size in bytes.
     */
    private function get_attachment_filesize($attachment_id) {
        $metadata = wp_get_attachment_metadata($attachment_id);
        if (is_array($metadata) && isset($metadata['filesize']) && is_numeric($metadata['filesize'])) {
            return (int) $metadata['filesize'];
        }
        $file = get_attached_file($attachment_id);
        if (is_string($file) && $file !== '' && file_exists($file)) {
            $size = filesize($file);
            return $size !== false ? (int) $size : 0;
        }
        return 0;
    }

    /**
     * Get accurate image SEO library statistics (image/* attachments only), cached for 5 minutes.
     *
     * @return array{total_images:int,missing_alt:int,ai_generated:int}
     */
    public function get_image_stats() {
        $cached = get_transient('aiseo_image_seo_stats');
        if (is_array($cached) && isset($cached['total_images'], $cached['missing_alt'], $cached['ai_generated'])) {
            return $cached;
        }

        global $wpdb;

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in 5-minute aiseo_image_seo_stats transient below.
        $total_images = (int) $wpdb->get_var(
            "SELECT COUNT(*)
            FROM {$wpdb->posts}
            WHERE post_type = 'attachment'
            AND post_mime_type LIKE 'image/%'
            AND post_status = 'inherit'"
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in 5-minute aiseo_image_seo_stats transient below.
        $missing_alt = (int) $wpdb->get_var(
            "SELECT COUNT(*)
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm
                ON pm.post_id = p.ID
                AND pm.meta_key = '_wp_attachment_image_alt'
                AND pm.meta_value != ''
            WHERE p.post_type = 'attachment'
            AND p.post_mime_type LIKE 'image/%'
            AND p.post_status = 'inherit'
            AND pm.post_id IS NULL"
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in 5-minute aiseo_image_seo_stats transient below.
        $ai_generated = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
                '_aiseo_ai_generated_alt',
                '1'
            )
        );

        $stats = array(
            'total_images' => $total_images,
            'missing_alt' => $missing_alt,
            'ai_generated' => $ai_generated,
        );

        set_transient('aiseo_image_seo_stats', $stats, 5 * MINUTE_IN_SECONDS);

        return $stats;
    }

    /**
     * Detect images missing alt text
     */
    public function detect_missing_alt_text($args = []) {
        global $wpdb;
        
        $defaults = [
            'posts_per_page' => 100,
            'offset' => 0
        ];
        
        $args = wp_parse_args($args, $defaults);
        
        $query = "
            SELECT p.ID, p.post_title, p.post_parent, p.guid, p.post_date
            FROM {$wpdb->posts} p
            LEFT JOIN {$wpdb->postmeta} pm
                ON pm.post_id = p.ID
                AND pm.meta_key = '_wp_attachment_image_alt'
                AND pm.meta_value != ''
            WHERE p.post_type = 'attachment'
            AND p.post_mime_type LIKE 'image/%'
            AND p.post_status = 'inherit'
            AND pm.post_id IS NULL
            ORDER BY p.post_date DESC
            LIMIT %d OFFSET %d
        ";
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Necessary for paginated image metadata query
        $images = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Query is prepared with $wpdb->prepare()
            $wpdb->prepare($query, absint($args['posts_per_page']), absint($args['offset']))
        );

        $images = is_array($images) ? $images : array();

        if (!empty($images)) {
            $all_ids = array();
            foreach ($images as $img) {
                $all_ids[] = (int) $img->ID;
                if (!empty($img->post_parent)) {
                    $all_ids[] = (int) $img->post_parent;
                }
            }
            $all_ids = array_values(array_unique(array_filter($all_ids)));
            if (!empty($all_ids) && function_exists('_prime_post_caches')) {
                _prime_post_caches($all_ids, false, true);
            }
        }
        
        $filtered = array();
        foreach ($images as $image) {
            if (!current_user_can('edit_post', $image->ID)) {
                continue;
            }
            $image->thumbnail = wp_get_attachment_image_url($image->ID, 'thumbnail');
            $bytes = $this->get_attachment_filesize($image->ID);
            $image->filesize = $bytes > 0 ? size_format($bytes) : '';
            
            if ($image->post_parent > 0 && current_user_can('read_post', $image->post_parent)) {
                $image->parent_title = get_the_title($image->post_parent);
                $image->parent_url = get_edit_post_link($image->post_parent);
            }
            $filtered[] = $image;
        }
        
        return $filtered;
    }
    
    /**
     * Calculate image SEO score
     */
    public function analyze_image_seo($image_id) {
        $score = 0;
        $max_score = 100;
        $checks = [];
        
        // Check 1: Alt text present (30 points)
        $alt_text = get_post_meta($image_id, '_wp_attachment_image_alt', true);
        $alt_text = is_string($alt_text) ? $alt_text : '';
        if ($alt_text !== '') {
            $score += 30;
            $checks['alt_text_present'] = [
                'score' => 30,
                'status' => 'good',
                'message' => __('Alt text is present', 'seo-wordpress')
            ];
        } else {
            $checks['alt_text_present'] = [
                'score' => 0,
                'status' => 'poor',
                'message' => __('Missing alt text', 'seo-wordpress')
            ];
        }
        
        // Check 2: Alt text length (10 points)
        $alt_length = mb_strlen($alt_text, 'UTF-8');
        if ($alt_length >= 50 && $alt_length <= 125) {
            $score += 10;
            $checks['alt_text_length'] = [
                'score' => 10,
                'status' => 'good',
                /* translators: %d: number. */
                'message' => sprintf(__('Alt text length is optimal (%d chars)', 'seo-wordpress'), $alt_length)
            ];
        } else if ($alt_length > 0) {
            $score += 5;
            $checks['alt_text_length'] = [
                'score' => 5,
                'status' => 'ok',
                /* translators: %d: number. */
                'message' => sprintf(__('Alt text length could be improved (%d chars)', 'seo-wordpress'), $alt_length)
            ];
        }
        
        // Check 3: Keyword in alt text (20 points)
        $post_id = wp_get_post_parent_id($image_id);
        $focus_keyword = $post_id && current_user_can('edit_post', $post_id)
            ? get_post_meta($post_id, '_aiseo_focus_keyword', true) : '';
        
        if (!empty($focus_keyword) && !empty($alt_text) && stripos($alt_text, $focus_keyword) !== false) {
            $score += 20;
            $checks['keyword_in_alt'] = [
                'score' => 20,
                'status' => 'good',
                /* translators: %s: text. */
                'message' => sprintf(__('Focus keyword "%s" found in alt text', 'seo-wordpress'), $focus_keyword)
            ];
        }
        
        // Check 4: Image title (10 points)
        $image_title = get_the_title($image_id);
        if (!empty($image_title) && $image_title !== 'Auto Draft') {
            $score += 10;
            $checks['image_title'] = [
                'score' => 10,
                'status' => 'good',
                'message' => __('Image has descriptive title', 'seo-wordpress')
            ];
        }
        
        // Check 5: Filename (10 points)
        $attached_file = get_attached_file($image_id);
        $filename = is_string($attached_file) ? basename($attached_file) : '';
        $filename_clean = preg_replace('/\.[^.]+$/', '', $filename);
        
        if ($filename_clean !== '' && preg_match('/^[a-z0-9-]+$/', $filename_clean)) {
            $score += 10;
            $checks['filename'] = [
                'score' => 10,
                'status' => 'good',
                'message' => __('Filename is SEO-friendly', 'seo-wordpress')
            ];
        }
        
        // Check 6: File size (20 points)
        $filesize = $this->get_attachment_filesize($image_id) / 1024;
        
        if ($filesize < 100) {
            $score += 20;
            $checks['file_size'] = [
                'score' => 20,
                'status' => 'good',
                /* translators: numeric value. */
                'message' => sprintf(__('Image size is optimized (%.1f KB)', 'seo-wordpress'), $filesize)
            ];
        } else if ($filesize < 200) {
            $score += 10;
            $checks['file_size'] = [
                'score' => 10,
                'status' => 'ok',
                /* translators: numeric value. */
                'message' => sprintf(__('Image size is acceptable (%.1f KB)', 'seo-wordpress'), $filesize)
            ];
        }
        
        return [
            'score' => $score,
            'max_score' => $max_score,
            'percentage' => round(($score / $max_score) * 100),
            'status' => $score >= 80 ? 'good' : ($score >= 50 ? 'ok' : 'poor'),
            'checks' => $checks
        ];
    }
    
    /**
     * AJAX: Generate alt text for single image
     */
    public function ajax_generate_single_alt() {
        try {
            check_ajax_referer('aiseo_image_seo', 'nonce');
            
            if (!current_user_can('upload_files')) {
                wp_send_json_error(['message' => __('Permission denied', 'seo-wordpress')]);
            }
            
            if (!isset($_POST['image_id'])) {
                wp_send_json_error(['message' => __('Image ID is required', 'seo-wordpress')]);
            }
            
            $image_id = absint(wp_unslash($_POST['image_id']));
            if (!$image_id || !current_user_can('edit_post', $image_id)) {
                wp_send_json_error(['message' => __('Permission denied', 'seo-wordpress')]);
            }
            $overwrite = isset($_POST['overwrite']) && filter_var(wp_unslash($_POST['overwrite']), FILTER_VALIDATE_BOOLEAN);
            
            $alt_text = $this->generate_alt_text($image_id, ['overwrite' => $overwrite]);
            
            if (is_wp_error($alt_text)) {
                wp_send_json_error(['message' => $alt_text->get_error_message()]);
            }
            
            wp_send_json_success([
                'alt_text' => $alt_text,
                'message' => __('Alt text generated successfully', 'seo-wordpress')
            ]);
        } catch (Exception $e) {
            // Error logged via AISEO_Helpers::log()
            wp_send_json_error(['message' => 'Error: ' . $e->getMessage()]);
        }
    }
    
    /**
     * AJAX: Get images missing alt text
     */
    public function ajax_get_missing_alt() {
        check_ajax_referer('aiseo_image_seo', 'nonce');
        
        if (!current_user_can('upload_files')) {
            wp_send_json_error(['message' => __('Permission denied', 'seo-wordpress')]);
        }
        
        $images = $this->detect_missing_alt_text();
        
        wp_send_json_success(['images' => $images]);
    }
    
    /**
     * Render admin page
     */
    public function render_admin_page() {
        try {
            $images = $this->detect_missing_alt_text(['posts_per_page' => 20]);
            $stats = $this->get_image_stats();
            $total_images = $stats['total_images'];
        } catch (Exception $e) {
            // If there's an error, set defaults to prevent blank page
            // Error logged via AISEO_Helpers::log()
            $images = [];
            $total_images = 0;
        }
        
        require_once AISEO_PLUGIN_DIR . 'admin/views/image-seo-page.php';
        aiseo_render_image_seo_page_view($images, $total_images);
    }
}

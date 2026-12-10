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
     * The running image SEO object, so front-end tags can reuse its name check.
     *
     * @var AISEO_Image_SEO|null
     */
    private static $current = null;
    
    /**
     * Initialize the class
     */
    public function __construct() {
        self::$current = $this;
        add_action('admin_menu', [$this, 'add_admin_menu'], 20);
        add_action('admin_enqueue_scripts', [$this, 'enqueue_scripts']);
        
        // AJAX handlers
        add_action('wp_ajax_aiseo_image_generate_alt', [$this, 'ajax_generate_single_alt']);
        add_action('wp_ajax_aiseo_bulk_generate_alt', [$this, 'ajax_bulk_generate_alt']);
        add_action('wp_ajax_aiseo_get_missing_alt', [$this, 'ajax_get_missing_alt']);
        add_action('wp_ajax_aiseo_fill_alt_from_name', [$this, 'ajax_fill_alt_from_name']);
        add_action('add_attachment', [$this, 'maybe_set_alt_from_filename']);
        add_filter('wp_get_attachment_image_attributes', [$this, 'fill_empty_alt'], 10, 2);
        add_filter('the_content', [$this, 'fill_content_alt'], 20);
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
        if ($hook !== 'aiseo_page_aiseo-image-seo') {
            return;
        }
        
        wp_enqueue_style('aiseo-image-seo', AISEO_PLUGIN_URL . 'css/aiseo-image-seo.css', [], AISEO_VERSION);
        wp_enqueue_script('aiseo-image-seo', AISEO_PLUGIN_URL . 'js/aiseo-image-seo.js', ['jquery'], AISEO_VERSION, true);
        
        wp_localize_script('aiseo-image-seo', 'aiseoImageSeo', [
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aiseo_image_seo'),
            'strings' => [
                'generating' => __('Generating alt text...', 'seo-wordpress'),
                'success' => __('Alt text generated successfully', 'seo-wordpress'),
                'error' => __('Failed to generate alt text', 'seo-wordpress'),
                'names' => __('These image names cannot be used.', 'seo-wordpress'),
                'saving' => __('Saving...', 'seo-wordpress')
            ]
        ]);
    }
    
    /**
     * Save a human image title as alt when an upload has none.
     * A file name is not saved as alt text.
     *
     * @param int $attachment_id Attachment ID.
     */
    public function maybe_set_alt_from_filename($attachment_id) {
        $attachment_id = absint($attachment_id);
        if (!$attachment_id || !wp_attachment_is_image($attachment_id)) {
            return;
        }
        $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        if (is_string($alt) && $alt !== '') {
            return;
        }
        $alt = $this->title_alt($attachment_id);
        if ($alt !== '') {
            update_post_meta($attachment_id, '_wp_attachment_image_alt', $alt);
        }
    }

    /**
     * Write alt text from the image title or file name when none is saved.
     *
     * @param int $attachment_id Attachment ID.
     * @return bool Whether a value was saved.
     */
    public function fill_alt_from_name($attachment_id) {
        $attachment_id = absint($attachment_id);
        if (!$attachment_id || !current_user_can('edit_post', $attachment_id) || !wp_attachment_is_image($attachment_id)) {
            return false;
        }
        $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        if (is_string($alt) && $alt !== '') {
            return false;
        }
        $generated = $this->alt_from_attachment($attachment_id);
        if ($generated === '') {
            return false;
        }
        update_post_meta($attachment_id, '_wp_attachment_image_alt', $generated);
        return true;
    }

    /**
     * Fill empty alt attributes on the front end.
     *
     * @param array   $attr       Image attributes.
     * @param WP_Post $attachment Attachment.
     * @return array
     */
    public function fill_empty_alt($attr, $attachment) {
        if (!is_array($attr) || !empty($attr['alt']) || !$attachment instanceof WP_Post) {
            return $attr;
        }
        $alt = get_post_meta($attachment->ID, '_wp_attachment_image_alt', true);
        if (!is_string($alt) || $alt === '') {
            $alt = $this->title_alt($attachment->ID);
        }
        if ($alt !== '') {
            $attr['alt'] = $alt;
        }
        return $attr;
    }

    /**
     * Alt text already saved, or a title someone set. A file name is left blank.
     *
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    public static function visible_alt($attachment_id) {
        $attachment_id = absint($attachment_id);
        if (!$attachment_id) {
            return '';
        }
        $stored = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        if (is_string($stored) && trim(wp_strip_all_tags($stored)) !== '') {
            return trim(wp_strip_all_tags($stored));
        }
        if (!self::$current instanceof self) {
            return '';
        }
        return self::$current->title_alt($attachment_id);
    }

    /**
     * Fill an empty alt in post content from the media library.
     *
     * @param string $content Post content.
     * @return string
     */
    public function fill_content_alt($content) {
        if (!is_string($content) || stripos($content, '<img') === false) {
            return $content;
        }
        $updated = preg_replace_callback('/<img\b[^>]*>/i', array($this, 'fill_img_tag_alt'), $content);
        return is_string($updated) ? $updated : $content;
    }

    /**
     * @param array $matches Image tag match.
     * @return string
     */
    private function fill_img_tag_alt($matches) {
        $tag = isset($matches[0]) ? (string) $matches[0] : '';
        if ($tag === '' || (preg_match('/\balt\s*=\s*(["\'])(.*?)\1/i', $tag, $alt) && trim($alt[2]) !== '')) {
            return $tag;
        }
        $attachment_id = 0;
        if (preg_match('/\bwp-image-(\d+)\b/', $tag, $id_match)) {
            $attachment_id = (int) $id_match[1];
        } elseif (preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $src)) {
            $attachment_id = (int) attachment_url_to_postid($src[1]);
        }
        $visible = self::visible_alt($attachment_id);
        if ($visible === '') {
            return $tag;
        }
        $attribute = 'alt="' . esc_attr($visible) . '"';
        if (preg_match('/\balt\s*=/i', $tag)) {
            $replaced = preg_replace('/\balt\s*=\s*(["\']).*?\1/i', $attribute, $tag, 1);
            return is_string($replaced) ? $replaced : $tag;
        }
        $replaced = preg_replace('/<img\b/i', '<img ' . $attribute, $tag, 1);
        return is_string($replaced) ? $replaced : $tag;
    }

    /**
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    /**
     * Alt text the file name or title can already supply.
     *
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    public function usable_name_alt($attachment_id) {
        return $this->alt_from_attachment($attachment_id);
    }

    /**
     * Alt text a file name can supply, without starting a second image SEO object.
     *
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    public static function name_alt($attachment_id) {
        if (!self::$current instanceof self) {
            return '';
        }
        return self::$current->usable_name_alt($attachment_id);
    }

    /**
     * A title someone set, not the file name.
     *
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    private function title_alt($attachment_id) {
        $post = get_post($attachment_id);
        if ($post instanceof WP_Post && is_string($post->post_title) && $post->post_title !== '' && $post->post_title !== $post->post_name && !$this->is_generic_image_name($post->post_title)) {
            return sanitize_text_field($post->post_title);
        }
        return '';
    }

    private function alt_from_attachment($attachment_id) {
        $title = $this->title_alt($attachment_id);
        if ($title !== '') {
            return $title;
        }
        $file = get_attached_file($attachment_id);
        if (!is_string($file) || $file === '') {
            return '';
        }
        $name = str_replace(array('-', '_'), ' ', pathinfo($file, PATHINFO_FILENAME));
        if ($this->is_generic_image_name($name)) {
            return '';
        }
        return sanitize_text_field($name);
    }

    /**
     * Camera rolls and screenshots are not useful alt text.
     *
     * @param string $name File name or title.
     * @return bool
     */
    private function is_generic_image_name($name) {
        $name = strtolower(trim((string) $name));
        $name = str_replace(array('-', '_'), ' ', $name);
        $name = preg_replace('/\s+/', ' ', $name);
        $name = is_string($name) ? trim(preg_replace('/\s+(scaled|rotated)$/', '', $name)) : '';
        if ($name === '') {
            return true;
        }
        if (preg_match('/^(img|image|photo|picture|dsc|dscn|pxl|wp|screenshot|screen shot)[ ]?\d+$/', $name)) {
            return true;
        }
        if (preg_match('/^(whatsapp image|screenshot)\b/', $name)) {
            return true;
        }
        $compact = str_replace(' ', '', $name);
        if (preg_match('/^[a-f0-9]{8,}$/', $compact) || preg_match('/^\d{4,}$/', $compact)) {
            return true;
        }
        return false;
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

        if (!current_user_can('edit_post', $image_id)) {
            return new WP_Error('rest_forbidden', __('You are not allowed to edit this image.', 'seo-wordpress'));
        }
        
        // Get image data
        $post_id = wp_get_post_parent_id($image_id);
        
        // Get context from parent post
        $context = $this->build_context($image_id, $post_id);
        
        // Check if alt text already exists
        $existing_alt = get_post_meta($image_id, '_wp_attachment_image_alt', true);
        if (!empty($existing_alt) && !$this->is_generic_image_name($existing_alt) && empty($options['overwrite'])) {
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
        
        $response = null;
        if (class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready()) {
            $response = AISEO_WP_AI::generate_text($this->build_alt_text_prompt(array(
                'post_title' => $image_context['parent_title'],
                'focus_keyword' => isset($context['focus_keyword']) ? $context['focus_keyword'] : '',
                'surrounding_text' => trim($image_context['title'] . ' ' . $image_context['caption'] . ' ' . $image_context['filename'] . ' ' . $image_context['parent_content']),
            )), array(
                'max_tokens' => 60,
                'temperature' => 0.4,
            ));
        }
        if ($response === null || is_wp_error($response)) {
            $api = new AISEO_API();
            $response = $api->generate_alt_text($image_context);
        }
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        // Clean and validate alt text
        $alt_text = $this->sanitize_alt_text($response);
        
        // Save alt text
        update_post_meta($image_id, '_wp_attachment_image_alt', $alt_text);
        update_post_meta($image_id, '_aiseo_ai_generated_alt', true);
        update_post_meta($image_id, '_aiseo_alt_generated_at', current_time('mysql'));
        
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
        
        if ($post_id > 0) {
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
            return $this->drop_partial_characters(substr(wp_strip_all_tags($content), 0, 200));
        }

        $before = substr($content, max(0, $position - 200), 200);
        $after = substr($content, $position, 200);

        return $this->drop_partial_characters(wp_strip_all_tags($before . ' ' . $after));
    }
    
    /**
     * A byte window can start or end in the middle of a character.
     *
     * @param string $text Text.
     * @return string
     */
    private function drop_partial_characters($text) {
        if (!is_string($text) || $text === '' || !function_exists('iconv')) {
            return is_string($text) ? $text : '';
        }
        $clean = iconv('UTF-8', 'UTF-8//IGNORE', $text);
        return is_string($clean) ? $clean : $text;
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
        
        $length = function_exists('mb_strlen') ? mb_strlen($alt_text) : strlen($alt_text);
        if ($length > 125) {
            $cut = function_exists('mb_substr') ? mb_substr($alt_text, 0, 122) : substr($alt_text, 0, 122);
            $alt_text = $cut . '...';
        }
        
        return $alt_text;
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
            WHERE {$this->missing_alt_where()}
            AND NOT EXISTS (
                SELECT 1
                FROM {$wpdb->postmeta} m
                WHERE m.post_id = p.ID
                AND m.meta_key = '_wp_attachment_image_alt'
                AND m.meta_value != ''
                AND m.meta_value NOT REGEXP '^(img|image|photo|picture|dsc|dscn|pxl|wp)[-_ ]?[0-9]+([ ](scaled|rotated))?$'
                AND m.meta_value NOT REGEXP '^(screenshot|screen shot)([-_ ]?[0-9].*)?$'
                AND m.meta_value NOT REGEXP '^whatsapp image'
                AND m.meta_value NOT REGEXP '^[a-fA-F0-9]{8,}$'
                AND m.meta_value NOT REGEXP '^[0-9]{4,}$'
            )
            ORDER BY p.post_date DESC
            LIMIT %d OFFSET %d
        ";
        
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Necessary for image metadata query
        $images = $wpdb->get_results(
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared -- Query is prepared with $wpdb->prepare()
            $wpdb->prepare($query, $args['posts_per_page'], $args['offset'])
        );
        if (!empty($args['ids_only'])) {
            return $images;
        }
        
        foreach ($images as &$image) {
            $image->thumbnail = wp_get_attachment_image_url($image->ID, 'thumbnail');
            $file = get_attached_file($image->ID);
            $image->filesize = (is_string($file) && $file !== '' && file_exists($file)) ? size_format((int) filesize($file)) : '';
            
            if ($image->post_parent > 0) {
                $image->parent_title = get_the_title($image->post_parent);
                $image->parent_url = get_edit_post_link($image->post_parent);
            }
        }
        
        return $images;
    }

    /**
     * Easy mode only asks about images whose names cannot be used as a description.
     *
     * @param int $limit Rows to return.
     * @return array{images: array, count: int, names_cover: bool}
     */
    public function easy_unnamed_images($limit = 20) {
        $images = array();
        $count = 0;
        $offset = 0;
        $seen = 0;
        $saw_missing = false;
        $limit = max(1, (int) $limit);
        while ($seen < 200) {
            $batch = $this->detect_missing_alt_text(array(
                'posts_per_page' => 40,
                'offset' => $offset,
            ));
            $batch_count = count($batch);
            if ($batch_count === 0) {
                break;
            }
            $saw_missing = true;
            foreach ($batch as $image) {
                if ($this->usable_name_alt((int) $image->ID) !== '') {
                    continue;
                }
                $count++;
                if (count($images) < $limit) {
                    $images[] = $image;
                }
            }
            $seen += $batch_count;
            $offset += $batch_count;
            if ($batch_count < 40) {
                break;
            }
        }
        return array(
            'images' => $images,
            'count' => $count,
            'names_cover' => $saw_missing && $count === 0,
        );
    }

    /**
     * How many images still need a description, not just the rows on this screen.
     *
     * @return int
     */
    public function count_missing_alt_text() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Count for the image screen.
        return (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} p WHERE {$this->missing_alt_where()} AND NOT EXISTS (
                SELECT 1
                FROM {$wpdb->postmeta} m
                WHERE m.post_id = p.ID
                AND m.meta_key = '_wp_attachment_image_alt'
                AND m.meta_value != ''
                AND m.meta_value NOT REGEXP '^(img|image|photo|picture|dsc|dscn|pxl|wp)[-_ ]?[0-9]+([ ](scaled|rotated))?$'
                AND m.meta_value NOT REGEXP '^(screenshot|screen shot)([-_ ]?[0-9].*)?$'
                AND m.meta_value NOT REGEXP '^whatsapp image'
                AND m.meta_value NOT REGEXP '^[a-fA-F0-9]{8,}$'
                AND m.meta_value NOT REGEXP '^[0-9]{4,}$'
            )");
    }

    /**
     * Shared filter for image attachments.
     *
     * @return string
     */
    private function missing_alt_where() {
        return "p.post_type = 'attachment' AND p.post_status = 'inherit' AND p.post_mime_type LIKE 'image/%%'";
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
        if (!empty($alt_text) && !$this->is_generic_image_name($alt_text)) {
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
        $alt_length = strlen($alt_text);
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
        $focus_keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        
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
        $filename = basename(get_attached_file($image_id));
        $filename_clean = preg_replace('/\.[^.]+$/', '', $filename);
        
        if (preg_match('/^[a-z0-9-]+$/', $filename_clean)) {
            $score += 10;
            $checks['filename'] = [
                'score' => 10,
                'status' => 'good',
                'message' => __('Filename is SEO-friendly', 'seo-wordpress')
            ];
        }
        
        // Check 6: File size (20 points)
        $filesize = filesize(get_attached_file($image_id)) / 1024;
        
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
            $overwrite = !empty($_POST['overwrite']);
            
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
        
        $per_page = isset($_POST['per_page']) ? absint($_POST['per_page']) : 100;
        if ($per_page < 1) {
            $per_page = 100;
        }
        if ($per_page > 50 && !empty($_POST['ids_only'])) {
            $per_page = 50;
        }
        $easy = class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy' && !empty($_POST['ids_only']);
        if ($easy) {
            $images = array();
            $offset = 0;
            $seen = 0;
            while (count($images) < $per_page && $seen < 200) {
                $batch = $this->detect_missing_alt_text(array(
                    'posts_per_page' => 40,
                    'offset' => $offset,
                    'ids_only' => 1,
                ));
                $batch_count = count($batch);
                if ($batch_count === 0) {
                    break;
                }
                foreach ($batch as $image) {
                    if ($this->usable_name_alt((int) $image->ID) !== '') {
                        continue;
                    }
                    $images[] = $image;
                    if (count($images) >= $per_page) {
                        break;
                    }
                }
                $seen += $batch_count;
                $offset += $batch_count;
                if ($batch_count < 40) {
                    break;
                }
            }
            wp_send_json_success(['images' => $images]);
        }
        $images = $this->detect_missing_alt_text(array(
            'posts_per_page' => $per_page,
            'offset' => isset($_POST['offset']) ? absint($_POST['offset']) : 0,
            'ids_only' => !empty($_POST['ids_only']),
        ));
        
        wp_send_json_success(['images' => $images]);
    }

    /**
     * Fill a batch of empty alt text from image names. No AI call.
     */
    public function ajax_fill_alt_from_name() {
        check_ajax_referer('aiseo_image_seo', 'nonce');
        if (!current_user_can('upload_files') || (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() !== 'easy')) {
            wp_send_json_error(['message' => __('Permission denied', 'seo-wordpress')]);
        }
        $offset = 0;
        $filled = 0;
        $seen = 0;
        $more = false;
        while ($seen < 200) {
            $images = $this->detect_missing_alt_text(array(
                'posts_per_page' => 40,
                'offset' => $offset,
                'ids_only' => 1,
            ));
            $count = count($images);
            if ($count === 0) {
                break;
            }
            $batch_filled = 0;
            foreach ($images as $image) {
                $image_id = (is_object($image) && isset($image->ID)) ? (int) $image->ID : 0;
                if ($image_id && $this->fill_alt_from_name($image_id)) {
                    $batch_filled++;
                }
            }
            $seen += $count;
            $filled += $batch_filled;
            if ($count < 40) {
                break;
            }
            if ($batch_filled > 0) {
                $offset = 0;
            } else {
                $offset += 40;
            }
            if ($seen >= 200) {
                $more = true;
            }
        }
        wp_send_json_success(array(
            'filled' => $filled,
            'more' => $more,
        ));
    }
    
    /**
     * Render admin page
     */
    public function render_admin_page() {
        $names_cover = false;
        try {
            $images = $this->detect_missing_alt_text(['posts_per_page' => 20]);
            $missing_total = $this->count_missing_alt_text();
            if (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy' && $missing_total > 0) {
                $unnamed = $this->easy_unnamed_images(20);
                $images = $unnamed['images'];
                $missing_total = (int) $unnamed['count'];
                $names_cover = !empty($unnamed['names_cover']);
            }
            global $wpdb;
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Image count for this screen.
            $total_images = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->posts} WHERE post_type = 'attachment' AND post_status = 'inherit' AND post_mime_type LIKE 'image/%'");
        } catch (Exception $e) {
            // If there's an error, set defaults to prevent blank page
            // Error logged via AISEO_Helpers::log()
            $images = [];
            $total_images = 0;
            $missing_total = 0;
        }
        
        require_once AISEO_PLUGIN_DIR . 'admin/views/image-seo-page.php';
        aiseo_render_image_seo_page_view($images, $total_images, $missing_total, !empty($names_cover));
    }
}

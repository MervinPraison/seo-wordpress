<?php
/**
 * AISEO Taxonomy SEO Settings
 *
 * Handles SEO settings for categories, tags, and custom taxonomies
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Taxonomy_SEO {

    /**
     * Option key for taxonomy meta.
     */
    const OPTION_KEY = 'aiseo_taxonomy_meta';

    /**
     * Meta fields for taxonomies.
     *
     * @var string[]
     */
    private $meta_fields = array(
        'title',
        'description',
        'keywords',
        'canonical',
        'og_title',
        'og_description',
        'og_image',
        'noindex',
        'nofollow',
        'noarchive',
        'nosnippet',
        'noimageindex',
    );

    /**
     * Initialize taxonomy SEO.
     */
    public function init($public_output = true) {
        add_action('wp_ajax_aiseo_generate_term_seo', array($this, 'ajax_generate_term_seo'));
        if (is_admin()) {
            add_action('wp_loaded', array($this, 'register_taxonomy_fields'));
        }

        if (!$public_output) {
            return;
        }

        // Hook into wp_head for taxonomy meta tags.
        add_action('wp_head', array($this, 'output_taxonomy_meta'), 1);
        add_filter('wp_robots', array($this, 'filter_term_robots'), 30);

        // Filter document title for taxonomies.
        add_filter('pre_get_document_title', array($this, 'filter_taxonomy_title'), 5);
        add_filter('document_title_parts', array($this, 'filter_title_parts'), 10);
    }

    /**
     * Register taxonomy fields, list columns, and save hooks for all public taxonomies.
     */
    public function register_taxonomy_fields() {
        $taxonomies = get_taxonomies(array('public' => true), 'names');

        foreach ($taxonomies as $taxonomy) {
            // Add compact SEO fields to Add New Term form (so created_{$taxonomy} works).
            add_action("{$taxonomy}_add_form_fields", array($this, 'render_add_fields'), 10, 1);

            // Add full boxed SEO panel to Edit Term screen.
            add_action("{$taxonomy}_edit_form_fields", array($this, 'render_edit_fields'), 10, 2);

            // Save fields on both edit and create.
            add_action("edited_{$taxonomy}", array($this, 'save_term_meta'), 10, 2);
            add_action("created_{$taxonomy}", array($this, 'save_term_meta'), 10, 2);

            // Add SEO status column on edit-tags.php.
            add_filter("manage_edit-{$taxonomy}_columns", array($this, 'add_term_column'));
            add_filter("manage_{$taxonomy}_custom_column", array($this, 'render_term_column'), 10, 3);
        }

        add_action('admin_enqueue_scripts', array($this, 'enqueue_term_assets'));
    }

    /**
     * Enqueue lean CSS on term.php & edit-tags.php, and JS + media picker on term.php.
     *
     * @param string $hook Current admin page.
     */
    public function enqueue_term_assets($hook) {
        if (!in_array($hook, array('term.php', 'edit-tags.php'), true)) {
            return;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if (!$screen || empty($screen->taxonomy)) {
            return;
        }

        wp_enqueue_style(
            'aiseo-metabox',
            AISEO_PLUGIN_URL . 'css/aiseo-admin.css',
            array(),
            AISEO_VERSION
        );

        if ($hook === 'term.php') {
            wp_enqueue_media();
            wp_enqueue_script(
                'aiseo-term-seo',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-term-seo.js',
                array('jquery'),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-term-seo', 'aiseoTermSeo', array(
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('aiseo_admin_nonce'),
                'taxonomy' => $screen->taxonomy,
                'i18n' => array(
                    'generating' => __('Generating...', 'seo-wordpress'),
                    'generated' => __('Generated. Review and click Update to save.', 'seo-wordpress'),
                    'failed' => __('Failed to generate', 'seo-wordpress'),
                    'connectionError' => __('Connection error', 'seo-wordpress'),
                    'generateTitle' => __('Generate title', 'seo-wordpress'),
                    'generateDescription' => __('Generate description', 'seo-wordpress'),
                    'selectImage' => __('Select social image', 'seo-wordpress'),
                    'useImage' => __('Use this image', 'seo-wordpress'),
                ),
            ));
        }
    }

    /**
     * Add SEO status column to taxonomy list tables (edit-tags.php).
     *
     * @param array $columns Existing columns.
     * @return array
     */
    public function add_term_column($columns) {
        $columns['aiseo_term_seo'] = __('SEO', 'seo-wordpress');
        return $columns;
    }

    /**
     * Render SEO status column on edit-tags.php.
     *
     * @param string $content     Default cell content.
     * @param string $column_name Column slug.
     * @param int    $term_id     Term ID.
     * @return string
     */
    public function render_term_column($content, $column_name, $term_id) {
        if ($column_name !== 'aiseo_term_seo') {
            return $content;
        }
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $taxonomy = ($screen && !empty($screen->taxonomy)) ? $screen->taxonomy : '';
        if ($taxonomy === '') {
            $term = get_term((int) $term_id);
            $taxonomy = ($term && !is_wp_error($term)) ? $term->taxonomy : '';
        }
        if ($taxonomy === '') {
            return '&mdash;';
        }

        $meta = $this->get_term_meta((int) $term_id, $taxonomy);
        $has_title = !empty($meta['title']);
        $has_desc = !empty($meta['description']);
        $noindex = !empty($meta['noindex']);

        if ($noindex) {
            return '<span class="aiseo-term-col-badge is-poor">' . esc_html__('Noindex', 'seo-wordpress') . '</span>';
        }
        if ($has_title && $has_desc) {
            return '<span class="aiseo-term-col-badge is-good">' . esc_html__('Optimized', 'seo-wordpress') . '</span>';
        }
        if ($has_title || $has_desc) {
            return '<span class="aiseo-term-col-badge is-warn">' . esc_html__('Partial', 'seo-wordpress') . '</span>';
        }
        return '<span class="aiseo-term-col-badge is-default">' . esc_html__('Default', 'seo-wordpress') . '</span>';
    }

    /**
     * AI title or description for a category or tag.
     */
    public function ajax_generate_term_seo() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        $term_id = isset($_POST['term_id']) ? absint($_POST['term_id']) : 0;
        $taxonomy = isset($_POST['taxonomy']) ? sanitize_key(wp_unslash($_POST['taxonomy'])) : '';
        $field = isset($_POST['field']) ? sanitize_key(wp_unslash($_POST['field'])) : '';
        if (!$term_id || !$taxonomy || !in_array($field, array('title', 'description'), true)) {
            wp_send_json_error(__('Invalid request.', 'seo-wordpress'));
        }
        if (!current_user_can('edit_term', $term_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        $term = get_term($term_id, $taxonomy);
        if (!$term || is_wp_error($term)) {
            wp_send_json_error(__('Term not found.', 'seo-wordpress'));
        }
        $content = $term->name;
        if (is_string($term->description) && $term->description !== '') {
            $content .= "\n\n" . wp_strip_all_tags($term->description);
        }
        $keyword = '';
        $meta = $this->get_term_meta($term_id, $taxonomy);
        if (!empty($meta['keywords']) && is_string($meta['keywords'])) {
            $keyword = $meta['keywords'];
        }
        $api = new AISEO_API();
        $result = $field === 'title'
            ? $api->generate_title($content, $keyword)
            : $api->generate_meta_description($content, $keyword);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        wp_send_json_success($result);
    }

    /**
     * Render compact SEO fieldset on Add New Term screen (edit-tags.php).
     *
     * @param string $taxonomy Taxonomy name.
     */
    public function render_add_fields($taxonomy) {
        unset($taxonomy);
        wp_nonce_field('aiseo_taxonomy_meta', 'aiseo_taxonomy_meta_nonce');
        ?>
        <div class="aiseo-term-add-box">
            <h3><?php esc_html_e('Praison AI SEO', 'seo-wordpress'); ?></h3>
            <div class="form-field">
                <label for="aiseo_add_title"><?php esc_html_e('SEO Title', 'seo-wordpress'); ?></label>
                <input type="text" name="aiseo_title" id="aiseo_add_title" value="" />
                <p class="description"><?php esc_html_e('Optional custom title for this archive. Recommended: 30–60 characters.', 'seo-wordpress'); ?></p>
            </div>
            <div class="form-field">
                <label for="aiseo_add_description"><?php esc_html_e('Meta Description', 'seo-wordpress'); ?></label>
                <textarea name="aiseo_description" id="aiseo_add_description" rows="3"></textarea>
                <p class="description"><?php esc_html_e('Optional meta description. Recommended: 120–160 characters.', 'seo-wordpress'); ?></p>
            </div>
            <div class="form-field">
                <label for="aiseo_add_noindex">
                    <input type="checkbox" name="aiseo_noindex" id="aiseo_add_noindex" value="1" />
                    <?php esc_html_e('Noindex this term archive', 'seo-wordpress'); ?>
                </label>
            </div>
        </div>
        <?php
    }

    /**
     * Render upgraded boxed SEO panel on taxonomy edit screen (term.php).
     *
     * @param WP_Term $term     Term object.
     * @param string  $taxonomy Taxonomy name.
     */
    public function render_edit_fields($term, $taxonomy) {
        $meta = $this->get_term_meta($term->term_id, $taxonomy);
        $term_link = get_term_link($term);
        $term_url = is_wp_error($term_link) ? home_url('/') : $term_link;
        $default_snippet_url = (string) wp_parse_url($term_url, PHP_URL_HOST) . (string) wp_parse_url($term_url, PHP_URL_PATH);
        $preview_title = $meta['title'] !== '' ? $meta['title'] : $term->name . ' — ' . get_bloginfo('name');
        $preview_desc = $meta['description'] !== '' ? $meta['description'] : wp_strip_all_tags((string) $term->description);
        $og_image_id = absint($meta['og_image']);
        $og_image_url = $og_image_id ? (string) wp_get_attachment_image_url($og_image_id, 'medium') : '';

        wp_nonce_field('aiseo_taxonomy_meta', 'aiseo_taxonomy_meta_nonce');
        ?>
        <tr class="form-field aiseo-term-seo-row">
            <td colspan="2">
                <div class="aiseo-term-seo-box">
                    <h2 class="aiseo-term-seo-heading"><?php esc_html_e('Praison AI SEO Settings', 'seo-wordpress'); ?></h2>

                    <div class="aiseo-preview-results">
                        <div class="aiseo-preview-head">
                            <h3><?php esc_html_e('Search snippet preview', 'seo-wordpress'); ?></h3>
                            <div class="aiseo-preview-device" role="group" aria-label="<?php esc_attr_e('Preview device', 'seo-wordpress'); ?>">
                                <button type="button" class="aiseo-device-btn is-active" data-device="desktop" aria-pressed="true"><?php esc_html_e('Desktop', 'seo-wordpress'); ?></button>
                                <button type="button" class="aiseo-device-btn" data-device="mobile" aria-pressed="false"><?php esc_html_e('Mobile', 'seo-wordpress'); ?></button>
                            </div>
                        </div>
                        <div class="aiseo-preview-content" data-device="desktop">
                            <div class="aiseo-snippet-url" data-default-url="<?php echo esc_attr($default_snippet_url); ?>"><?php echo esc_html($meta['canonical'] !== '' ? preg_replace('#^https?://#i', '', strtok($meta['canonical'], '?')) : $default_snippet_url); ?></div>
                            <div class="aiseo-snippet-title" data-fallback="<?php echo esc_attr($term->name . ' — ' . get_bloginfo('name')); ?>"><?php echo esc_html($preview_title); ?></div>
                            <div class="aiseo-snippet-description" data-fallback="<?php echo esc_attr(wp_strip_all_tags((string) $term->description)); ?>"><?php echo esc_html($preview_desc); ?></div>
                        </div>
                    </div>

                    <div class="aiseo-metabox-field">
                        <div class="aiseo-metabox-label-row">
                            <label for="aiseo_title"><?php esc_html_e('SEO Title', 'seo-wordpress'); ?></label>
                            <span class="aiseo-char-count aiseo-term-title-count"><span class="aiseo-current-count">0</span> / 60</span>
                        </div>
                        <div class="aiseo-metabox-field-row">
                            <input type="text" name="aiseo_title" id="aiseo_title" value="<?php echo esc_attr($meta['title']); ?>" placeholder="<?php echo esc_attr($term->name); ?>" class="large-text" />
                            <button type="button" class="button button-secondary aiseo-generate-term-seo" data-field="title" data-term-id="<?php echo esc_attr((string) $term->term_id); ?>">
                                <?php esc_html_e('Generate title', 'seo-wordpress'); ?>
                            </button>
                        </div>
                        <div class="aiseo-meter-track"><div class="aiseo-meter-fill aiseo-term-title-meter"></div></div>
                        <p class="description"><?php esc_html_e('Custom SEO title for this term archive page. Recommended: 30–60 characters.', 'seo-wordpress'); ?></p>
                    </div>

                    <div class="aiseo-metabox-field">
                        <div class="aiseo-metabox-label-row">
                            <label for="aiseo_description"><?php esc_html_e('Meta Description', 'seo-wordpress'); ?></label>
                            <span class="aiseo-char-count aiseo-term-desc-count"><span class="aiseo-current-count">0</span> / 160</span>
                        </div>
                        <textarea name="aiseo_description" id="aiseo_description" rows="3" class="large-text" placeholder="<?php echo esc_attr(wp_strip_all_tags((string) $term->description)); ?>"><?php echo esc_textarea($meta['description']); ?></textarea>
                        <div class="aiseo-meter-track"><div class="aiseo-meter-fill aiseo-term-desc-meter"></div></div>
                        <div class="aiseo-metabox-desc-footer">
                            <p class="description"><?php esc_html_e('Leave empty to use the archive description template in Settings. Recommended: 120–160 characters.', 'seo-wordpress'); ?></p>
                            <button type="button" class="button button-secondary aiseo-generate-term-seo" data-field="description" data-term-id="<?php echo esc_attr((string) $term->term_id); ?>">
                                <?php esc_html_e('Generate description', 'seo-wordpress'); ?>
                            </button>
                        </div>
                    </div>

                    <div class="aiseo-metabox-field">
                        <label for="aiseo_keywords"><?php esc_html_e('Focus Keyword', 'seo-wordpress'); ?></label>
                        <input type="text" name="aiseo_keywords" id="aiseo_keywords" value="<?php echo esc_attr($meta['keywords']); ?>" class="regular-text" placeholder="<?php esc_attr_e('e.g. wordpress tutorials', 'seo-wordpress'); ?>" />
                        <p class="description"><?php esc_html_e('Primary topic phrase used to guide AI title and description generation for this archive.', 'seo-wordpress'); ?></p>
                    </div>

                    <div class="aiseo-metabox-field">
                        <label for="aiseo_canonical"><?php esc_html_e('Canonical URL', 'seo-wordpress'); ?></label>
                        <input type="url" name="aiseo_canonical" id="aiseo_canonical" value="<?php echo esc_url($meta['canonical']); ?>" placeholder="<?php echo esc_url($term_url); ?>" class="large-text" />
                        <p class="description"><?php esc_html_e('Custom canonical URL. Leave empty to use default term archive URL.', 'seo-wordpress'); ?></p>
                    </div>

                    <fieldset class="aiseo-metabox-field">
                        <legend><?php esc_html_e('Archive crawl directives', 'seo-wordpress'); ?></legend>
                        <?php foreach (array('noarchive' => __('No archive', 'seo-wordpress'), 'nosnippet' => __('No snippet', 'seo-wordpress'), 'noimageindex' => __('Do not index images', 'seo-wordpress')) as $flag => $label) : ?>
                            <label><input type="checkbox" name="aiseo_term_directives[]" value="<?php echo esc_attr($flag); ?>" <?php checked(!empty($meta[$flag])); ?> /> <?php echo esc_html($label); ?></label>
                        <?php endforeach; ?>
                    </fieldset>

                    <fieldset class="aiseo-metabox-field aiseo-term-social-fieldset">
                        <legend><?php esc_html_e('Social (Open Graph)', 'seo-wordpress'); ?></legend>
                        <div class="aiseo-metabox-field">
                            <label for="aiseo_og_title"><?php esc_html_e('Social Title', 'seo-wordpress'); ?></label>
                            <input type="text" name="aiseo_og_title" id="aiseo_og_title" value="<?php echo esc_attr($meta['og_title']); ?>" placeholder="<?php echo esc_attr($preview_title); ?>" class="large-text" />
                        </div>
                        <div class="aiseo-metabox-field">
                            <label for="aiseo_og_description"><?php esc_html_e('Social Description', 'seo-wordpress'); ?></label>
                            <textarea name="aiseo_og_description" id="aiseo_og_description" rows="2" class="large-text" placeholder="<?php echo esc_attr($preview_desc); ?>"><?php echo esc_textarea($meta['og_description']); ?></textarea>
                        </div>
                        <div class="aiseo-metabox-field">
                            <label for="aiseo_term_og_image"><?php esc_html_e('Social Image', 'seo-wordpress'); ?></label>
                            <input type="hidden" name="aiseo_og_image" id="aiseo_term_og_image" value="<?php echo esc_attr((string) $og_image_id); ?>" />
                            <img class="aiseo-og-preview-img aiseo-term-og-preview" src="<?php echo $og_image_url !== '' ? esc_url($og_image_url) : ''; ?>" alt="" />
                            <div class="aiseo-og-image-tools">
                                <button type="button" class="button aiseo-term-og-select"><?php esc_html_e('Select image', 'seo-wordpress'); ?></button>
                                <button type="button" class="button aiseo-term-og-remove" <?php disabled(!$og_image_id); ?>><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                            </div>
                        </div>
                    </fieldset>

                    <fieldset class="aiseo-metabox-field">
                        <legend><?php esc_html_e('Robots Settings', 'seo-wordpress'); ?></legend>
                        <label>
                            <input type="checkbox" name="aiseo_noindex" value="1" <?php checked($meta['noindex'], true); ?> />
                            <?php esc_html_e('Noindex this term (prevent search engines from indexing)', 'seo-wordpress'); ?>
                        </label>
                        <label>
                            <input type="checkbox" name="aiseo_nofollow" value="1" <?php checked($meta['nofollow'], true); ?> />
                            <?php esc_html_e('Nofollow this term (prevent search engines from following links)', 'seo-wordpress'); ?>
                        </label>
                    </fieldset>
                </div>
            </td>
        </tr>
        <?php
    }

    /**
     * Save term meta.
     *
     * @param int $term_id Term ID.
     * @param int $tt_id   Term taxonomy ID.
     */
    public function save_term_meta($term_id, $tt_id) {
        unset($tt_id);
        if (!isset($_POST['aiseo_taxonomy_meta_nonce']) ||
            !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aiseo_taxonomy_meta_nonce'])), 'aiseo_taxonomy_meta')) {
            return;
        }

        if (!current_user_can('edit_term', $term_id)) {
            return;
        }

        $term = get_term($term_id);
        if (!$term || is_wp_error($term)) {
            return;
        }

        $meta = array();

        if (isset($_POST['aiseo_title'])) {
            $meta['title'] = sanitize_text_field(wp_unslash($_POST['aiseo_title']));
        }
        if (isset($_POST['aiseo_description'])) {
            $meta['description'] = sanitize_textarea_field(wp_unslash($_POST['aiseo_description']));
        }
        if (isset($_POST['aiseo_keywords'])) {
            $meta['keywords'] = sanitize_text_field(wp_unslash($_POST['aiseo_keywords']));
        }
        if (isset($_POST['aiseo_canonical'])) {
            $meta['canonical'] = esc_url_raw(wp_unslash($_POST['aiseo_canonical']));
        }
        if (isset($_POST['aiseo_og_title'])) {
            $meta['og_title'] = sanitize_text_field(wp_unslash($_POST['aiseo_og_title']));
        }
        if (isset($_POST['aiseo_og_description'])) {
            $meta['og_description'] = sanitize_textarea_field(wp_unslash($_POST['aiseo_og_description']));
        }
        if (isset($_POST['aiseo_og_image'])) {
            $og_img = absint(wp_unslash($_POST['aiseo_og_image']));
            $meta['og_image'] = ($og_img && wp_attachment_is_image($og_img)) ? $og_img : 0;
        }

        $directives = isset($_POST['aiseo_term_directives']) && is_array($_POST['aiseo_term_directives'])
            ? array_map('sanitize_key', wp_unslash($_POST['aiseo_term_directives'])) : array();
        foreach (array('noarchive', 'nosnippet', 'noimageindex') as $flag) {
            $meta[$flag] = in_array($flag, $directives, true);
        }
        $meta['noindex'] = isset($_POST['aiseo_noindex']);
        $meta['nofollow'] = isset($_POST['aiseo_nofollow']);

        $this->update_term_meta($term_id, $term->taxonomy, $meta);
    }

    /**
     * Get term meta.
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy name.
     * @return array Meta values.
     */
    public function get_term_meta($term_id, $taxonomy) {
        $all_meta = get_option(self::OPTION_KEY, array());

        $defaults = array(
            'title' => '',
            'description' => '',
            'keywords' => '',
            'canonical' => '',
            'og_title' => '',
            'og_description' => '',
            'og_image' => 0,
            'noindex' => false,
            'nofollow' => false,
            'noarchive' => false,
            'nosnippet' => false,
            'noimageindex' => false,
        );

        if (is_array($all_meta) && isset($all_meta[$taxonomy][$term_id]) && is_array($all_meta[$taxonomy][$term_id])) {
            return wp_parse_args($all_meta[$taxonomy][$term_id], $defaults);
        }

        return $defaults;
    }

    /**
     * Update term meta via API.
     *
     * @param int    $term_id  Term ID.
     * @param string $taxonomy Taxonomy name.
     * @param array  $meta     Meta values to update.
     * @return bool Success.
     */
    public function update_term_meta($term_id, $taxonomy, $meta) {
        $outcomes = $this->write_term_meta_batch(array(array($term_id, $taxonomy, $meta)), true);
        return in_array('changed', $outcomes[$taxonomy][$term_id] ?? array(), true);
    }

    /** Merge authorized fields under the shared option lock and report each final outcome. */
    public function write_term_meta_batch($updates, $overwrite) {
        return AISEO_Migration_Write_Lock::run(self::OPTION_KEY, function () use ($updates, $overwrite) {
            wp_cache_delete('alloptions', 'options');
            wp_cache_delete('notoptions', 'options');
            wp_cache_delete(self::OPTION_KEY, 'options');
            $all_meta = (array) get_option(self::OPTION_KEY, array());
            $outcomes = array();
            $changed = false;
            foreach ($updates as list($term_id, $taxonomy, $meta)) {
                $existing = (array) ($all_meta[$taxonomy][$term_id] ?? array());
                $allowed = array_intersect_key($meta, array_flip($this->meta_fields));
                $pending = array();
                foreach ($allowed as $field => $value) {
                    if (array_key_exists($field, $existing)) {
                        if ($existing[$field] === $value) {
                            $outcomes[$taxonomy][$term_id][$field] = 'unchanged';
                            continue;
                        }
                        if (!$overwrite) {
                            $outcomes[$taxonomy][$term_id][$field] = 'preserved';
                            continue;
                        }
                    }
                    $pending[$field] = $value;
                    $outcomes[$taxonomy][$term_id][$field] = 'changed';
                }
                if ($pending) {
                    if (!isset($all_meta[$taxonomy]) || !is_array($all_meta[$taxonomy])) {
                        $all_meta[$taxonomy] = array();
                    }
                    $all_meta[$taxonomy][$term_id] = $this->merge_term_meta($pending, $existing);
                    $changed = true;
                }
            }
            if ($changed && !update_option(self::OPTION_KEY, $all_meta)) {
                foreach ($outcomes as &$terms) {
                    foreach ($terms as &$fields) {
                        $fields = array_replace($fields, array_fill_keys(array_keys($fields, 'changed', true), 'failed'));
                    }
                    unset($fields);
                }
                unset($terms);
            }
            return $outcomes;
        });
    }

    private function merge_term_meta($meta, $existing) {
        $meta = array_intersect_key((array) $meta, array_flip($this->meta_fields));
        $updated = wp_parse_args($meta, $existing);

        if (isset($updated['title'])) {
            $updated['title'] = sanitize_text_field($updated['title']);
        }
        if (isset($updated['description'])) {
            $updated['description'] = sanitize_textarea_field($updated['description']);
        }
        if (isset($updated['keywords'])) {
            $updated['keywords'] = sanitize_text_field($updated['keywords']);
        }
        if (isset($updated['canonical'])) {
            $updated['canonical'] = esc_url_raw($updated['canonical']);
        }
        if (isset($updated['og_title'])) {
            $updated['og_title'] = sanitize_text_field($updated['og_title']);
        }
        if (isset($updated['og_description'])) {
            $updated['og_description'] = sanitize_textarea_field($updated['og_description']);
        }
        if (isset($updated['og_image'])) {
            $updated['og_image'] = absint($updated['og_image']);
        }
        foreach (array('noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex') as $flag) {
            if (isset($updated[$flag])) {
                $updated[$flag] = rest_sanitize_boolean($updated[$flag]);
            }
        }

        return $updated;
    }

    /**
     * Output taxonomy meta tags.
     */
    public function output_taxonomy_meta() {
        if (!is_category() && !is_tag() && !is_tax()) {
            return;
        }

        $term = get_queried_object();

        if (!$term || !isset($term->term_id)) {
            return;
        }

        $meta = $this->get_term_meta($term->term_id, $term->taxonomy);

        // Meta description
        $description = !empty($meta['description']) ? $meta['description'] : '';
        if ($description === '' && class_exists('AISEO_Title_Templates')) {
            $description = (new AISEO_Title_Templates())->format_term_description($term);
        }
        if ($description === '') {
            $description = $term->description;
        }
        /* translators: 1: taxonomy term name, 2: site name. */
        $fallback = sprintf(__('Browse posts filed under %1$s on %2$s.', 'seo-wordpress'), $term->name, get_bloginfo('name'));
        $description = AISEO_Meta::filter_public_description(AISEO_Meta::archive_description($description, $fallback), $term);
        if (!empty($description)) {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }

        // Fallback Open Graph overrides only when global social tags module is disabled.
        if (in_array(get_option('aiseo_enable_social_tags', '1'), array(false, 0, '0', ''), true)) {
            if (!empty($meta['og_title'])) {
                echo '<meta property="og:title" content="' . esc_attr($meta['og_title']) . '">' . "\n";
            }
            if (!empty($meta['og_description'])) {
                echo '<meta property="og:description" content="' . esc_attr($meta['og_description']) . '">' . "\n";
            }
            if (!empty($meta['og_image'])) {
                $og_img_url = wp_get_attachment_image_url(absint($meta['og_image']), 'large');
                if ($og_img_url) {
                    echo '<meta property="og:image" content="' . esc_url($og_img_url) . '">' . "\n";
                }
            }
        }

        // Canonical URL
        $canonical = !empty($meta['canonical']) ? $meta['canonical'] : '';
        if ($canonical === '') {
            $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
            if ($paged > 1) {
                $canonical = get_pagenum_link($paged, false);
            } else {
                $term_link = get_term_link($term);
                $canonical = is_wp_error($term_link) ? '' : $term_link;
            }
        }
        $canonical = AISEO_Meta::filter_public_canonical($canonical, $term);
        if ($canonical !== '') {
            echo '<link rel="canonical" href="' . esc_url($canonical) . '">' . "\n";
        }
    }

    /**
     * Apply a term's own robots setting to the single robots tag.
     *
     * @param array $robots Robots directives.
     * @return array
     */
    public function filter_term_robots($robots) {
        if (!is_category() && !is_tag() && !is_tax()) {
            return $robots;
        }
        $term = get_queried_object();
        if (!$term || !isset($term->term_id)) {
            return $robots;
        }
        $meta = $this->get_term_meta($term->term_id, $term->taxonomy);
        if (!empty($meta['noindex'])) {
            $robots['noindex'] = true;
            unset($robots['index']);
        }
        if (!empty($meta['nofollow'])) {
            $robots['nofollow'] = true;
            unset($robots['follow']);
        }
        foreach (array('noarchive', 'nosnippet', 'noimageindex') as $flag) {
            if (!empty($meta[$flag])) {
                $robots[$flag] = true;
            }
        }
        return $robots;
    }

    /**
     * Filter taxonomy title.
     *
     * @param string $title Current title.
     * @return string Modified title.
     */
    public function filter_taxonomy_title($title) {
        if (!is_category() && !is_tag() && !is_tax()) {
            return $title;
        }

        $term = get_queried_object();
        if (!$term || !isset($term->term_id)) {
            return $title;
        }

        $meta = $this->get_term_meta($term->term_id, $term->taxonomy);
        if (!empty($meta['title'])) {
            return $meta['title'];
        }

        return $title;
    }

    /**
     * Filter title parts.
     *
     * @param array $title_parts Title parts.
     * @return array Modified title parts.
     */
    public function filter_title_parts($title_parts) {
        if (!is_category() && !is_tag() && !is_tax()) {
            return $title_parts;
        }

        $term = get_queried_object();
        if (!$term || !isset($term->term_id)) {
            return $title_parts;
        }

        $meta = $this->get_term_meta($term->term_id, $term->taxonomy);
        if (!empty($meta['title'])) {
            return array('title' => $meta['title']);
        }

        return $title_parts;
    }

    /**
     * Get all terms with SEO meta for a taxonomy.
     *
     * @param string $taxonomy Taxonomy name.
     * @return array Terms with meta.
     */
    public function get_taxonomy_terms_with_meta($taxonomy) {
        $terms = get_terms(array(
            'taxonomy' => $taxonomy,
            'hide_empty' => false,
        ));

        if (is_wp_error($terms)) {
            return array();
        }

        $result = array();
        foreach ($terms as $term) {
            $meta = $this->get_term_meta($term->term_id, $taxonomy);
            $result[] = array(
                'term_id' => $term->term_id,
                'name' => $term->name,
                'slug' => $term->slug,
                'count' => $term->count,
                'seo' => $meta,
            );
        }

        return $result;
    }
}

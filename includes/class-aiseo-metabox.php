<?php
/**
 * AISEO Post Editor Metabox
 *
 * Adds SEO controls to the post editor
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Metabox {

    /**
     * Initialize metabox.
     */
    public function init() {
        // Add metabox.
        add_action('add_meta_boxes', array($this, 'add_metabox'));

        // Save metabox data.
        add_action('save_post', array($this, 'save_metabox'), 10, 2);

        // Enqueue metabox scripts.
        add_action('admin_enqueue_scripts', array($this, 'enqueue_metabox_scripts'));

        // Ensure shared live analyzer and editor config load before Gutenberg sidebar.
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_block_editor_analyzer'), 5);

        // AJAX handlers for AI generation, keyword uniqueness, and live content analysis.
        add_action('wp_ajax_aiseo_metabox_generate_keyword', array($this, 'ajax_generate_keyword'));
        add_action('wp_ajax_aiseo_metabox_generate_title', array($this, 'ajax_generate_title'));
        add_action('wp_ajax_aiseo_metabox_generate_description', array($this, 'ajax_generate_description'));
        add_action('wp_ajax_aiseo_metabox_analyze_content', array($this, 'ajax_analyze_content'));
        add_action('wp_ajax_aiseo_check_keyword_unique', array($this, 'ajax_check_keyword_unique'));
    }

    /**
     * Enabled post types for the metabox.
     *
     * @return string[]
     */
    private function get_enabled_post_types() {
        $post_types = get_post_types(array('public' => true), 'names');
        unset($post_types['attachment']);
        $enabled = get_option('aiseo_sitemap_post_types', null);
        if (is_array($enabled) && !empty($enabled)) {
            $post_types = array_intersect($post_types, $enabled);
        }
        return array_values($post_types);
    }

    /** Read the editor panel preference before Gutenberg resets the editor URL. */
    public static function should_open_seo_panel() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- This selects a panel without saving data.
        return isset($_GET['aiseo_panel']) && sanitize_text_field(wp_unslash($_GET['aiseo_panel'])) === 'seo';
    }

    /**
     * Sanitize numeric robot directives (-1, 0, positive int, or empty).
     *
     * @param mixed $value Raw value.
     * @return string
     */
    public function sanitize_max_number_meta($value) {
        $raw = trim((string) $value);
        if ($raw === '') {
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
     * Read title separator from AISEO_Title_Templates option.
     *
     * @return string
     */
    private function get_title_separator() {
        $templates = get_option('aiseo_title_templates', array());
        return (is_array($templates) && !empty($templates['separator'])) ? (string) $templates['separator'] : '|';
    }

    /**
     * Determine the current post ID on post editor screens.
     *
     * @return int
     */
    private function get_current_editor_post_id() {
        global $post;
        if ($post instanceof WP_Post && !empty($post->ID)) {
            return absint($post->ID);
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only post ID lookup on post.php editor screen.
        return isset($_GET['post']) ? absint(wp_unslash($_GET['post'])) : 0;
    }

    /**
     * Compute initial focus keyword duplicate data for the current editor post.
     *
     * @return array{count:int|null,first_post_id:int,first_post_title:string}
     */
    private function get_initial_keyword_uniqueness() {
        $post_id = $this->get_current_editor_post_id();
        if (!$post_id || !class_exists('AISEO_Analysis')) {
            return array(
                'count' => null,
                'first_post_id' => 0,
                'first_post_title' => '',
            );
        }
        $focus_keyword = trim((string) get_post_meta($post_id, '_aiseo_focus_keyword', true));
        if ($focus_keyword === '') {
            return array(
                'count' => null,
                'first_post_id' => 0,
                'first_post_title' => '',
            );
        }
        return AISEO_Analysis::count_duplicate_focus_keyword($post_id, $focus_keyword);
    }

    /**
     * Add metabox to post editor.
     */
    public function add_metabox() {
        foreach ($this->get_enabled_post_types() as $post_type) {
            add_meta_box(
                'aiseo_metabox',
                __('AISEO - AI SEO Optimization', 'seo-wordpress'),
                array($this, 'render_metabox'),
                $post_type,
                'normal',
                'high'
            );
        }
    }

    /**
     * Render metabox content.
     *
     * @param WP_Post $post Post object.
     */
    public function render_metabox($post) {
        wp_nonce_field('aiseo_metabox_nonce', 'aiseo_metabox_nonce');

        // Keep raw meta values empty when unset so dynamic title templates are never overwritten on save.
        $meta_title = (string) get_post_meta($post->ID, '_aiseo_meta_title', true);
        $meta_description = (string) get_post_meta($post->ID, '_aiseo_meta_description', true);
        $focus_keyword = (string) get_post_meta($post->ID, '_aiseo_focus_keyword', true);
        $canonical_url = (string) get_post_meta($post->ID, '_aiseo_canonical_url', true);
        $noindex = get_post_meta($post->ID, '_aiseo_noindex', true);
        $nofollow = get_post_meta($post->ID, '_aiseo_nofollow', true);
        $noarchive = get_post_meta($post->ID, '_aiseo_noarchive', true);
        $nosnippet = get_post_meta($post->ID, '_aiseo_nosnippet', true);
        $noimageindex = get_post_meta($post->ID, '_aiseo_noimageindex', true);
        $max_snippet = (string) get_post_meta($post->ID, '_aiseo_max_snippet', true);
        $max_image_preview = (string) get_post_meta($post->ID, '_aiseo_max_image_preview', true);
        $max_video_preview = (string) get_post_meta($post->ID, '_aiseo_max_video_preview', true);

        // Compute display fallbacks for placeholders and SERP/Social previews only.
        $fallback_title = (string) get_the_title($post->ID);
        $fallback_description = (string) $post->post_excerpt;
        if ($fallback_description === '') {
            $plain_content = wp_strip_all_tags((string) $post->post_content);
            $fallback_description = wp_trim_words($plain_content, 25, '...');
        }

        $preview_title = $meta_title !== '' ? $meta_title : $fallback_title;
        $preview_description = $meta_description !== '' ? $meta_description : $fallback_description;
        $permalink = get_permalink($post);
        $default_snippet_url = (string) wp_parse_url($permalink, PHP_URL_HOST) . (string) wp_parse_url($permalink, PHP_URL_PATH);
        $snippet_url = $canonical_url !== '' ? preg_replace('#^https?://#i', '', strtok($canonical_url, '?')) : $default_snippet_url;

        // Get SEO score from unified analyzer.
        $analysis = new AISEO_Analysis();
        $score_data = $analysis->analyze_post($post->ID, $focus_keyword);
        $seo_score = isset($score_data['overall_score']) ? (int) $score_data['overall_score'] : 0;
        $seo_status = isset($score_data['status']) ? (string) $score_data['status'] : 'poor';

        ?>
        <div class="aiseo-metabox" data-post-id="<?php echo esc_attr((string) $post->ID); ?>" data-post-slug="<?php echo esc_attr((string) $post->post_name); ?>" data-permalink="<?php echo esc_url($permalink); ?>">
            <div class="aiseo-metabox-score">
                <div class="aiseo-score-ring-wrap">
                    <div class="aiseo-score-ring">
                        <svg width="70" height="70" viewBox="0 0 70 70" aria-hidden="true">
                            <circle cx="35" cy="35" r="30" fill="none" stroke="#dcdcde" stroke-width="6"/>
                            <circle class="aiseo-score-stroke aiseo-score-stroke-<?php echo esc_attr($seo_status); ?>" cx="35" cy="35" r="30" fill="none" stroke-width="6"
                                    stroke-dasharray="<?php echo esc_attr((string) (($seo_score / 100) * 188)); ?> 188" stroke-linecap="round"/>
                        </svg>
                        <div class="aiseo-score-ring-value">
                            <span class="aiseo-score-ring-number"><?php echo esc_html((string) $seo_score); ?></span>
                            <span class="aiseo-score-ring-max">/100</span>
                        </div>
                    </div>
                    <div class="aiseo-score-ring-copy">
                        <strong><?php esc_html_e('SEO score', 'seo-wordpress'); ?></strong>
                        <p><?php echo esc_html(sprintf(/* translators: %s: good, ok, or poor */ __('Status: %s', 'seo-wordpress'), ucfirst($seo_status))); ?></p>
                    </div>
                </div>
            </div>

            <div class="aiseo-metabox-tabs" role="tablist" aria-label="<?php esc_attr_e('SEO optimization sections', 'seo-wordpress'); ?>">
                <button type="button" class="aiseo-metabox-tab is-active" role="tab" id="aiseo-tab-seo" aria-selected="true" aria-controls="aiseo-panel-seo" tabindex="0"><?php esc_html_e('SEO', 'seo-wordpress'); ?></button>
                <button type="button" class="aiseo-metabox-tab" role="tab" id="aiseo-tab-readability" aria-selected="false" aria-controls="aiseo-panel-readability" tabindex="-1"><?php esc_html_e('Readability', 'seo-wordpress'); ?></button>
                <button type="button" class="aiseo-metabox-tab" role="tab" id="aiseo-tab-social" aria-selected="false" aria-controls="aiseo-panel-social" tabindex="-1"><?php esc_html_e('Social', 'seo-wordpress'); ?></button>
                <button type="button" class="aiseo-metabox-tab" role="tab" id="aiseo-tab-schema" aria-selected="false" aria-controls="aiseo-panel-schema" tabindex="-1"><?php esc_html_e('Schema', 'seo-wordpress'); ?></button>
                <button type="button" class="aiseo-metabox-tab" role="tab" id="aiseo-tab-advanced" aria-selected="false" aria-controls="aiseo-panel-advanced" tabindex="-1"><?php esc_html_e('Advanced', 'seo-wordpress'); ?></button>
            </div>

            <div class="aiseo-metabox-panel is-active" id="aiseo-panel-seo" role="tabpanel" aria-labelledby="aiseo-tab-seo">
                <div class="aiseo-metabox-notice" role="status" aria-live="polite" hidden></div>

                <div class="aiseo-preview-results">
                    <div class="aiseo-preview-head">
                        <h3><?php esc_html_e('Search snippet preview', 'seo-wordpress'); ?></h3>
                        <div class="aiseo-preview-device" role="group" aria-label="<?php esc_attr_e('Preview device', 'seo-wordpress'); ?>">
                            <button type="button" class="aiseo-device-btn is-active" data-device="desktop" aria-pressed="true"><?php esc_html_e('Desktop', 'seo-wordpress'); ?></button>
                            <button type="button" class="aiseo-device-btn" data-device="mobile" aria-pressed="false"><?php esc_html_e('Mobile', 'seo-wordpress'); ?></button>
                        </div>
                    </div>
                    <div class="aiseo-preview-content" data-device="desktop">
                        <div class="aiseo-snippet-url" data-default-url="<?php echo esc_attr($default_snippet_url); ?>"><?php echo esc_html($snippet_url); ?></div>
                        <div class="aiseo-snippet-title"><?php echo esc_html($preview_title !== '' ? $preview_title : __('Untitled', 'seo-wordpress')); ?></div>
                        <div class="aiseo-snippet-description"><?php echo esc_html($preview_description); ?></div>
                    </div>
                </div>

                <div class="aiseo-metabox-field">
                    <label for="aiseo_focus_keyword"><?php esc_html_e('Focus keyword', 'seo-wordpress'); ?></label>
                    <div class="aiseo-metabox-field-row">
                        <input type="text" id="aiseo_focus_keyword" name="aiseo_focus_keyword" value="<?php echo esc_attr($focus_keyword); ?>" class="regular-text" placeholder="<?php esc_attr_e('e.g. wordpress seo', 'seo-wordpress'); ?>" />
                        <button type="button" class="button button-secondary aiseo-generate-btn" data-field="keyword">
                            <span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
                            <?php esc_html_e('Generate with AI', 'seo-wordpress'); ?>
                        </button>
                    </div>
                    <p class="description"><?php esc_html_e('Primary keyword to optimize this post for.', 'seo-wordpress'); ?></p>
                </div>

                <div class="aiseo-metabox-field">
                    <label for="aiseo_additional_keywords"><?php esc_html_e('Secondary keywords', 'seo-wordpress'); ?></label>
                    <textarea id="aiseo_additional_keywords" name="aiseo_additional_keywords" class="large-text" rows="2"><?php echo esc_textarea(implode(', ', AISEO_Helpers::get_additional_keywords($post->ID))); ?></textarea>
                    <p class="description"><?php esc_html_e('Add up to four secondary phrases, separated by commas. The focus keyword above stays primary.', 'seo-wordpress'); ?></p>
                </div>

                <?php if (is_object_in_taxonomy($post->post_type, 'category')) : ?>
                    <?php
                    $primary_category = (int) get_post_meta($post->ID, '_aiseo_primary_category', true);
                    $assigned_categories = array_map('intval', (array) wp_get_post_categories($post->ID, array('fields' => 'ids')));
                    $category_choices = get_terms(array(
                        'taxonomy' => 'category',
                        'hide_empty' => false,
                        'number' => 100,
                    ));
                    ?>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_primary_category"><?php esc_html_e('Primary category', 'seo-wordpress'); ?></label>
                        <select id="aiseo_primary_category" name="aiseo_primary_category" data-assigned-categories="<?php echo esc_attr(wp_json_encode($assigned_categories)); ?>">
                            <option value=""><?php esc_html_e('First category', 'seo-wordpress'); ?></option>
                            <?php if (!is_wp_error($category_choices)) : ?>
                                <?php foreach ($category_choices as $choice) : ?>
                                    <option value="<?php echo esc_attr((string) $choice->term_id); ?>" <?php selected($primary_category, (int) $choice->term_id); ?>>
                                        <?php echo esc_html($choice->name); ?>
                                    </option>
                                <?php endforeach; ?>
                            <?php endif; ?>
                        </select>
                        <p class="description"><?php esc_html_e('Used in breadcrumbs, schema, and the share category. Filtered to categories assigned to this post.', 'seo-wordpress'); ?></p>
                    </div>
                <?php endif; ?>

                <div class="aiseo-metabox-field">
                    <div class="aiseo-metabox-label-row">
                        <label for="aiseo_meta_title"><?php esc_html_e('SEO title', 'seo-wordpress'); ?></label>
                        <span class="aiseo-char-count" data-ideal-min="30" data-ideal-max="60">
                            <span class="aiseo-current-count">0</span> / 60
                            <span class="aiseo-px-count" data-px-max="580"></span>
                        </span>
                    </div>
                    <div class="aiseo-metabox-field-row">
                        <input type="text" id="aiseo_meta_title" name="aiseo_meta_title" value="<?php echo esc_attr($meta_title); ?>" data-fallback="<?php echo esc_attr($fallback_title); ?>" class="aiseo-title-input" placeholder="<?php echo esc_attr($fallback_title !== '' ? $fallback_title : __('Auto-generated from title template if empty', 'seo-wordpress')); ?>" />
                        <button type="button" class="button button-secondary aiseo-generate-btn" data-field="title">
                            <span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
                            <?php esc_html_e('Generate with AI', 'seo-wordpress'); ?>
                        </button>
                    </div>
                    <div class="aiseo-var-chips" role="group" aria-label="<?php esc_attr_e('Insert title variables', 'seo-wordpress'); ?>">
                        <span class="aiseo-var-chips-label"><?php esc_html_e('Insert variable:', 'seo-wordpress'); ?></span>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_title" data-var="%title%">%title%</button>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_title" data-var="%sep%">%sep%</button>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_title" data-var="%sitename%">%sitename%</button>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_title" data-var="%category%">%category%</button>
                    </div>
                    <div class="aiseo-meter-track"><div class="aiseo-meter-fill aiseo-title-meter"></div></div>
                    <p class="description"><?php esc_html_e('Recommended: 30–60 characters (max 580px). Leave empty to use your dynamic title template.', 'seo-wordpress'); ?></p>
                </div>

                <div class="aiseo-metabox-field">
                    <div class="aiseo-metabox-label-row">
                        <label for="aiseo_meta_description"><?php esc_html_e('Meta description', 'seo-wordpress'); ?></label>
                        <span class="aiseo-char-count" data-ideal-min="120" data-ideal-max="160">
                            <span class="aiseo-current-count">0</span> / 160
                            <span class="aiseo-px-count" data-px-max="920"></span>
                        </span>
                    </div>
                    <textarea id="aiseo_meta_description" name="aiseo_meta_description" data-fallback="<?php echo esc_attr($fallback_description); ?>" class="aiseo-description-input large-text" rows="3" placeholder="<?php echo esc_attr($fallback_description !== '' ? $fallback_description : __('Auto-generated if empty', 'seo-wordpress')); ?>"><?php echo esc_textarea($meta_description); ?></textarea>
                    <div class="aiseo-var-chips" role="group" aria-label="<?php esc_attr_e('Insert description variables', 'seo-wordpress'); ?>">
                        <span class="aiseo-var-chips-label"><?php esc_html_e('Insert variable:', 'seo-wordpress'); ?></span>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_description" data-var="%title%">%title%</button>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_description" data-var="%sep%">%sep%</button>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_description" data-var="%sitename%">%sitename%</button>
                        <button type="button" class="aiseo-var-chip" data-target="aiseo_meta_description" data-var="%category%">%category%</button>
                    </div>
                    <div class="aiseo-meter-track"><div class="aiseo-meter-fill aiseo-desc-meter"></div></div>
                    <div class="aiseo-metabox-desc-footer">
                        <p class="description"><?php esc_html_e('Recommended: 120–160 characters (max 920px). Leave empty to use your description template.', 'seo-wordpress'); ?></p>
                        <button type="button" class="button button-secondary aiseo-generate-btn" data-field="description">
                            <span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
                            <?php esc_html_e('Generate with AI', 'seo-wordpress'); ?>
                        </button>
                    </div>
                </div>

                <details class="aiseo-checks-accordion" open>
                    <summary class="aiseo-checks-summary">
                        <span><?php esc_html_e('Live SEO Checklist (20 Checks)', 'seo-wordpress'); ?></span>
                        <span class="aiseo-bucket-badges" id="aiseo-live-badges"></span>
                    </summary>
                    <div id="aiseo-live-checks-buckets">
                        <?php $this->render_checklist($score_data, $preview_title, $preview_description, $focus_keyword); ?>
                    </div>
                </details>

                <div class="aiseo-metabox-actions">
                    <button type="button" class="button aiseo-analyze-btn">
                        <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                        <?php esc_html_e('Analyze Content', 'seo-wordpress'); ?>
                    </button>
                </div>
                <div class="aiseo-analysis-results" hidden>
                    <h3><?php esc_html_e('Server content analysis', 'seo-wordpress'); ?></h3>
                    <div class="aiseo-analysis-content"></div>
                </div>
            </div>

            <div class="aiseo-metabox-panel" id="aiseo-panel-readability" role="tabpanel" aria-labelledby="aiseo-tab-readability" hidden>
                <?php
                $readability = isset($score_data['analyses']['readability']) ? $score_data['analyses']['readability'] : array();
                $sentences = isset($score_data['analyses']['sentence_length']) ? $score_data['analyses']['sentence_length'] : array();
                $paragraphs = isset($score_data['analyses']['paragraph_structure']) ? $score_data['analyses']['paragraph_structure'] : array();
                $passive = isset($score_data['analyses']['passive_voice']) ? $score_data['analyses']['passive_voice'] : array();
                $transitions = isset($score_data['analyses']['transition_words']) ? $score_data['analyses']['transition_words'] : array();
                $subheadings = isset($score_data['analyses']['subheading_distribution']) ? $score_data['analyses']['subheading_distribution'] : array();
                $flesch = isset($readability['flesch_kincaid']) ? (float) $readability['flesch_kincaid'] : 0.0;
                ?>
                <div class="aiseo-readability-score">
                    <strong><?php echo esc_html(sprintf(/* translators: %s: Flesch Reading Ease number */ __('Flesch Reading Ease: %s', 'seo-wordpress'), number_format_i18n($flesch, 1))); ?></strong>
                    <p class="description"><?php esc_html_e('60–80 is a comfortable web reading range. This is a text clarity metric, not a direct search ranking factor.', 'seo-wordpress'); ?></p>
                </div>
                <div class="aiseo-readability-stats" id="aiseo-live-readability-stats"></div>
                <ul class="aiseo-seo-checks aiseo-metabox-checks" id="aiseo-live-readability">
                    <?php
                    foreach (array($readability, $sentences, $paragraphs, $passive, $transitions, $subheadings) as $read_check) {
                        if (empty($read_check['message'])) {
                            continue;
                        }
                        $status = isset($read_check['status']) ? $read_check['status'] : 'warning';
                        $status = in_array($status, array('good', 'ok'), true) ? 'good' : ($status === 'poor' ? 'poor' : 'warning');
                        $icon = $status === 'good' ? 'yes-alt' : ($status === 'poor' ? 'dismiss' : 'warning');
                        echo '<li class="aiseo-check-' . esc_attr($status) . '">';
                        echo '<span class="dashicons dashicons-' . esc_attr($icon) . '" aria-hidden="true"></span> ';
                        echo esc_html($read_check['message']);
                        echo '</li>';
                    }
                    ?>
                </ul>
            </div>

            <div class="aiseo-metabox-panel" id="aiseo-panel-social" role="tabpanel" aria-labelledby="aiseo-tab-social" hidden>
                <?php
                $og_title = get_post_meta($post->ID, '_aiseo_og_title', true);
                $og_description = get_post_meta($post->ID, '_aiseo_og_description', true);
                $og_image_id = absint(get_post_meta($post->ID, '_aiseo_og_image', true));
                $og_image_url = $og_image_id ? (string) wp_get_attachment_image_url($og_image_id, 'medium') : '';
                $featured_image_url = (string) get_the_post_thumbnail_url($post, 'medium');
                $share_title = (is_string($og_title) && $og_title !== '') ? $og_title : $preview_title;
                $share_description = (is_string($og_description) && $og_description !== '') ? $og_description : $preview_description;
                $share_image = $og_image_url !== '' ? $og_image_url : $featured_image_url;
                $twitter_card = get_post_meta($post->ID, '_aiseo_twitter_card_type', true);
                if (!in_array($twitter_card, array('summary', 'summary_large_image'), true)) {
                    $twitter_card = '';
                }
                $card_layout_class = ($twitter_card === 'summary') ? 'aiseo-share-card--summary' : 'aiseo-share-card--large';
                ?>
                <div class="aiseo-metabox-field">
                    <label for="aiseo_og_title"><?php esc_html_e('Social title', 'seo-wordpress'); ?></label>
                    <input type="text" id="aiseo_og_title" name="aiseo_og_title" class="large-text" value="<?php echo esc_attr(is_string($og_title) ? $og_title : ''); ?>" placeholder="<?php echo esc_attr($preview_title); ?>" />
                    <p class="description"><?php esc_html_e('Used for Open Graph and X. Leave blank to use the SEO title.', 'seo-wordpress'); ?></p>
                </div>
                <div class="aiseo-metabox-field">
                    <label for="aiseo_og_description"><?php esc_html_e('Social description', 'seo-wordpress'); ?></label>
                    <textarea id="aiseo_og_description" name="aiseo_og_description" class="large-text" rows="3" placeholder="<?php echo esc_attr($preview_description); ?>"><?php echo esc_textarea(is_string($og_description) ? $og_description : ''); ?></textarea>
                    <p class="description"><?php esc_html_e('Used for Open Graph and X. Leave blank to use the meta description.', 'seo-wordpress'); ?></p>
                </div>
                <div class="aiseo-metabox-field">
                    <label for="aiseo_og_image"><?php esc_html_e('Social image', 'seo-wordpress'); ?></label>
                    <input type="hidden" id="aiseo_og_image" name="aiseo_og_image" value="<?php echo esc_attr((string) $og_image_id); ?>" />
                    <img class="aiseo-og-preview-img" src="<?php echo $og_image_url !== '' ? esc_url($og_image_url) : ''; ?>" alt="" />
                    <div class="aiseo-og-image-tools">
                        <button type="button" class="button aiseo-og-image-select"><?php esc_html_e('Select image', 'seo-wordpress'); ?></button>
                        <button type="button" class="button aiseo-og-image-remove" <?php disabled(!$og_image_id); ?>><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                    </div>
                    <p class="description"><?php esc_html_e('Used for Open Graph and X. Leave empty to use the featured image.', 'seo-wordpress'); ?></p>
                </div>
                <div class="aiseo-metabox-field">
                    <label for="aiseo_twitter_card_type"><?php esc_html_e('X card type', 'seo-wordpress'); ?></label>
                    <select id="aiseo_twitter_card_type" name="aiseo_twitter_card_type">
                        <option value="" <?php selected($twitter_card, ''); ?>><?php esc_html_e('Automatic (large image when a featured or social image is set)', 'seo-wordpress'); ?></option>
                        <option value="summary" <?php selected($twitter_card, 'summary'); ?>><?php esc_html_e('Summary', 'seo-wordpress'); ?></option>
                        <option value="summary_large_image" <?php selected($twitter_card, 'summary_large_image'); ?>><?php esc_html_e('Summary with large image', 'seo-wordpress'); ?></option>
                    </select>
                </div>
                <div class="aiseo-share-preview">
                    <div class="aiseo-preview-head">
                        <h3><?php esc_html_e('Social share preview', 'seo-wordpress'); ?></h3>
                        <div class="aiseo-preview-device aiseo-social-platforms" role="group" aria-label="<?php esc_attr_e('Social platform preview', 'seo-wordpress'); ?>">
                            <button type="button" class="aiseo-social-platform-btn is-active" data-platform="facebook" aria-pressed="true"><?php esc_html_e('Facebook', 'seo-wordpress'); ?></button>
                            <button type="button" class="aiseo-social-platform-btn" data-platform="twitter" aria-pressed="false"><?php esc_html_e('X (Twitter)', 'seo-wordpress'); ?></button>
                        </div>
                    </div>
                    <div class="aiseo-share-card aiseo-share-card--facebook <?php echo esc_attr($card_layout_class); ?>" data-platform="facebook">
                        <img class="aiseo-share-image" src="<?php echo $share_image !== '' ? esc_url($share_image) : ''; ?>" data-fallback-image="<?php echo esc_url($featured_image_url); ?>" alt=""<?php echo $share_image === '' ? ' hidden' : ''; ?> />
                        <div class="aiseo-share-card-body">
                            <div class="aiseo-share-host"><?php echo esc_html((string) wp_parse_url(home_url(), PHP_URL_HOST)); ?></div>
                            <div class="aiseo-share-title"><?php echo esc_html($share_title); ?></div>
                            <div class="aiseo-share-description"><?php echo esc_html($share_description); ?></div>
                        </div>
                    </div>
                </div>
            </div>

            <div class="aiseo-metabox-panel" id="aiseo-panel-schema" role="tabpanel" aria-labelledby="aiseo-tab-schema" hidden>
                <?php
                $schema_type = get_post_meta($post->ID, '_aiseo_schema_type', true);
                $schema_type = is_string($schema_type) ? strtolower($schema_type) : '';
                $schema_choices = array(
                    'auto' => __('Automatic', 'seo-wordpress'),
                    'article' => __('Article', 'seo-wordpress'),
                    'blogposting' => __('Blog posting', 'seo-wordpress'),
                    'webpage' => __('Web page', 'seo-wordpress'),
                    'newsarticle' => __('News article', 'seo-wordpress'),
                    'product' => __('Product', 'seo-wordpress'),
                    'howto' => __('How-to', 'seo-wordpress'),
                    'recipe' => __('Recipe', 'seo-wordpress'),
                    'event' => __('Event', 'seo-wordpress'),
                    'course' => __('Course', 'seo-wordpress'),
                    'jobposting' => __('Job posting', 'seo-wordpress'),
                );
                if ($schema_type === '' || !isset($schema_choices[$schema_type])) {
                    $schema_type = 'auto';
                }
                $stored_faqs = get_post_meta($post->ID, '_aiseo_faqs', true);
                $faq_rows = array();
                if (is_array($stored_faqs)) {
                    foreach ($stored_faqs as $faq_item) {
                        if (!is_array($faq_item)) {
                            continue;
                        }
                        $faq_q = isset($faq_item['question']) ? (string) $faq_item['question'] : '';
                        $faq_a = isset($faq_item['answer']) ? (string) $faq_item['answer'] : '';
                        if ($faq_q !== '' || $faq_a !== '') {
                            $faq_rows[] = array('question' => $faq_q, 'answer' => $faq_a);
                        }
                    }
                }
                if (empty($faq_rows)) {
                    $faq_rows[] = array('question' => '', 'answer' => '');
                }
                $faq_rows = array_slice($faq_rows, 0, 20);
                $event_start = get_post_meta($post->ID, '_aiseo_event_start', true);
                $event_location = get_post_meta($post->ID, '_aiseo_event_location', true);
                $job_location = get_post_meta($post->ID, '_aiseo_job_location', true);
                $job_type = get_post_meta($post->ID, '_aiseo_job_type', true);
                $job_through = get_post_meta($post->ID, '_aiseo_job_through', true);
                if (!is_string($job_type) || $job_type === '') {
                    $job_type = 'FULL_TIME';
                }
                $schema_preview_json = '';
                if (class_exists('AISEO_Schema')) {
                    $schema_gen = new AISEO_Schema();
                    if (method_exists($schema_gen, 'generate_schema')) {
                        $generated_schema = $schema_gen->generate_schema($post->ID, $schema_type);
                        if (!empty($generated_schema)) {
                            $schema_preview_json = (string) wp_json_encode($generated_schema, JSON_PRETTY_PRINT | JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
                        }
                    }
                }
                ?>
                <div class="aiseo-metabox-field">
                    <label for="aiseo_schema_type"><?php esc_html_e('Schema type', 'seo-wordpress'); ?></label>
                    <select id="aiseo_schema_type" name="aiseo_schema_type">
                        <?php foreach ($schema_choices as $schema_value => $schema_label) : ?>
                            <option value="<?php echo esc_attr($schema_value); ?>" <?php selected($schema_type, $schema_value); ?>><?php echo esc_html($schema_label); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('Automatic follows the post type. Product needs WooCommerce. How-to and Recipe use lists in the content.', 'seo-wordpress'); ?></p>
                </div>

                <div class="aiseo-schema-group" data-schema-for="event"<?php echo $schema_type !== 'event' ? ' hidden' : ''; ?>>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_event_start"><?php esc_html_e('Event start', 'seo-wordpress'); ?></label>
                        <input type="datetime-local" id="aiseo_event_start" name="aiseo_event_start" value="<?php echo esc_attr(is_string($event_start) ? $event_start : ''); ?>" />
                    </div>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_event_location"><?php esc_html_e('Event location', 'seo-wordpress'); ?></label>
                        <input type="text" id="aiseo_event_location" name="aiseo_event_location" class="large-text" value="<?php echo esc_attr(is_string($event_location) ? $event_location : ''); ?>" />
                        <p class="description"><?php esc_html_e('Leave blank to use the organization address.', 'seo-wordpress'); ?></p>
                    </div>
                </div>

                <div class="aiseo-schema-group" data-schema-for="jobposting"<?php echo $schema_type !== 'jobposting' ? ' hidden' : ''; ?>>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_job_location"><?php esc_html_e('Job location', 'seo-wordpress'); ?></label>
                        <input type="text" id="aiseo_job_location" name="aiseo_job_location" class="large-text" value="<?php echo esc_attr(is_string($job_location) ? $job_location : ''); ?>" />
                    </div>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_job_type"><?php esc_html_e('Employment type', 'seo-wordpress'); ?></label>
                        <select id="aiseo_job_type" name="aiseo_job_type">
                            <?php
                            $job_types = array(
                                'FULL_TIME' => __('Full time', 'seo-wordpress'),
                                'PART_TIME' => __('Part time', 'seo-wordpress'),
                                'CONTRACTOR' => __('Contractor', 'seo-wordpress'),
                                'TEMPORARY' => __('Temporary', 'seo-wordpress'),
                                'INTERN' => __('Intern', 'seo-wordpress'),
                                'VOLUNTEER' => __('Volunteer', 'seo-wordpress'),
                                'OTHER' => __('Other', 'seo-wordpress'),
                            );
                            foreach ($job_types as $job_value => $job_label) :
                                ?>
                                <option value="<?php echo esc_attr($job_value); ?>" <?php selected($job_type, $job_value); ?>><?php echo esc_html($job_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_job_through"><?php esc_html_e('Application closes', 'seo-wordpress'); ?></label>
                        <input type="datetime-local" id="aiseo_job_through" name="aiseo_job_through" value="<?php echo esc_attr(is_string($job_through) ? $job_through : ''); ?>" />
                    </div>
                </div>

                <fieldset class="aiseo-metabox-field">
                    <legend><?php esc_html_e('FAQ Schema', 'seo-wordpress'); ?></legend>
                    <p class="description"><?php esc_html_e('Included in the JSON-LD graph. Leave a pair blank to skip it.', 'seo-wordpress'); ?></p>
                    <div id="aiseo-faq-rows">
                        <?php foreach ($faq_rows as $faq_index => $faq_row) : ?>
                            <div class="aiseo-faq-row">
                                <div class="aiseo-faq-row-head">
                                    <span><?php echo esc_html(sprintf(/* translators: %d: FAQ item index */ __('Question %d', 'seo-wordpress'), $faq_index + 1)); ?></span>
                                    <button type="button" class="button-link aiseo-faq-remove"><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                                </div>
                                <label class="screen-reader-text" for="<?php echo esc_attr('aiseo_faq_question_' . $faq_index); ?>"><?php esc_html_e('Question', 'seo-wordpress'); ?></label>
                                <input type="text" id="<?php echo esc_attr('aiseo_faq_question_' . $faq_index); ?>" name="aiseo_faq_question[]" class="large-text" value="<?php echo esc_attr((string) $faq_row['question']); ?>" placeholder="<?php esc_attr_e('Question', 'seo-wordpress'); ?>" />
                                <label class="screen-reader-text" for="<?php echo esc_attr('aiseo_faq_answer_' . $faq_index); ?>"><?php esc_html_e('Answer', 'seo-wordpress'); ?></label>
                                <textarea id="<?php echo esc_attr('aiseo_faq_answer_' . $faq_index); ?>" name="aiseo_faq_answer[]" class="large-text" rows="2" placeholder="<?php esc_attr_e('Answer', 'seo-wordpress'); ?>"><?php echo esc_textarea((string) $faq_row['answer']); ?></textarea>
                            </div>
                        <?php endforeach; ?>
                    </div>
                    <p>
                        <button type="button" class="button button-secondary aiseo-faq-add"><?php esc_html_e('+ Add Question', 'seo-wordpress'); ?></button>
                    </p>
                </fieldset>

                <details class="aiseo-schema-preview-box">
                    <summary><?php esc_html_e('Preview JSON-LD', 'seo-wordpress'); ?></summary>
                    <pre class="aiseo-schema-json-preview"><?php echo esc_html($schema_preview_json); ?></pre>
                    <p>
                        <a class="button button-secondary" href="<?php echo esc_url('https://search.google.com/test/rich-results?url=' . rawurlencode($permalink)); ?>" target="_blank" rel="noopener noreferrer">
                            <?php esc_html_e('Test in Google Rich Results', 'seo-wordpress'); ?>
                        </a>
                    </p>
                </details>
            </div>

            <div class="aiseo-metabox-panel" id="aiseo-panel-advanced" role="tabpanel" aria-labelledby="aiseo-tab-advanced" hidden>
                <?php
                $breadcrumb_title = get_post_meta($post->ID, '_aiseo_breadcrumb_title', true);
                $is_cornerstone = in_array(get_post_meta($post->ID, '_aiseo_cornerstone', true), array(true, 1, '1'), true);
                $exclude_sitemap = in_array(get_post_meta($post->ID, '_aiseo_exclude_sitemap', true), array(true, 1, '1'), true);
                ?>
                <div class="aiseo-metabox-field">
                    <label for="aiseo_canonical_url"><?php esc_html_e('Canonical URL', 'seo-wordpress'); ?></label>
                    <input type="url" id="aiseo_canonical_url" name="aiseo_canonical_url" value="<?php echo esc_attr($canonical_url); ?>" class="large-text" placeholder="<?php echo esc_attr($permalink); ?>" />
                    <p class="description"><?php esc_html_e('Leave empty to use the default permalink.', 'seo-wordpress'); ?></p>
                </div>
                <div class="aiseo-metabox-field">
                    <label for="aiseo_breadcrumb_title"><?php esc_html_e('Breadcrumb title', 'seo-wordpress'); ?></label>
                    <input type="text" id="aiseo_breadcrumb_title" name="aiseo_breadcrumb_title" value="<?php echo esc_attr(is_string($breadcrumb_title) ? $breadcrumb_title : ''); ?>" class="regular-text" />
                    <p class="description"><?php esc_html_e('Leave empty to use the post title in the breadcrumb trail.', 'seo-wordpress'); ?></p>
                </div>
                <fieldset class="aiseo-metabox-field">
                    <legend><?php esc_html_e('Robots', 'seo-wordpress'); ?></legend>
                    <label>
                        <input type="checkbox" id="aiseo_noindex" name="aiseo_noindex" value="1" <?php checked(in_array($noindex, array(true, 1, '1'), true)); ?> />
                        <?php esc_html_e('No index', 'seo-wordpress'); ?>
                    </label>
                    <label>
                        <input type="checkbox" id="aiseo_nofollow" name="aiseo_nofollow" value="1" <?php checked(in_array($nofollow, array(true, 1, '1'), true)); ?> />
                        <?php esc_html_e('No follow', 'seo-wordpress'); ?>
                    </label>
                    <label>
                        <input type="checkbox" id="aiseo_noarchive" name="aiseo_noarchive" value="1" <?php checked(in_array($noarchive, array(true, 1, '1'), true)); ?> />
                        <?php esc_html_e('No archive', 'seo-wordpress'); ?>
                    </label>
                    <label>
                        <input type="checkbox" id="aiseo_nosnippet" name="aiseo_nosnippet" value="1" <?php checked(in_array($nosnippet, array(true, 1, '1'), true)); ?> />
                        <?php esc_html_e('No snippet', 'seo-wordpress'); ?>
                    </label>
                    <label>
                        <input type="checkbox" id="aiseo_noimageindex" name="aiseo_noimageindex" value="1" <?php checked(in_array($noimageindex, array(true, 1, '1'), true)); ?> />
                        <?php esc_html_e('Do not index images', 'seo-wordpress'); ?>
                    </label>
                </fieldset>
                <div class="aiseo-robots-limits-grid">
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_max_snippet"><?php esc_html_e('Max snippet (chars)', 'seo-wordpress'); ?></label>
                        <input type="number" id="aiseo_max_snippet" name="aiseo_max_snippet" min="-1" max="320" value="<?php echo esc_attr($max_snippet); ?>" placeholder="-1" class="small-text" />
                        <p class="description"><?php esc_html_e('-1 = unlimited, 0 = none, or max character count.', 'seo-wordpress'); ?></p>
                    </div>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_max_image_preview"><?php esc_html_e('Max image preview', 'seo-wordpress'); ?></label>
                        <select id="aiseo_max_image_preview" name="aiseo_max_image_preview">
                            <option value="" <?php selected($max_image_preview, ''); ?>><?php esc_html_e('Default', 'seo-wordpress'); ?></option>
                            <option value="none" <?php selected($max_image_preview, 'none'); ?>><?php esc_html_e('None', 'seo-wordpress'); ?></option>
                            <option value="standard" <?php selected($max_image_preview, 'standard'); ?>><?php esc_html_e('Standard', 'seo-wordpress'); ?></option>
                            <option value="large" <?php selected($max_image_preview, 'large'); ?>><?php esc_html_e('Large', 'seo-wordpress'); ?></option>
                        </select>
                    </div>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_max_video_preview"><?php esc_html_e('Max video preview (sec)', 'seo-wordpress'); ?></label>
                        <input type="number" id="aiseo_max_video_preview" name="aiseo_max_video_preview" min="-1" value="<?php echo esc_attr($max_video_preview); ?>" placeholder="-1" class="small-text" />
                        <p class="description"><?php esc_html_e('-1 = unlimited, 0 = still image only, or max seconds.', 'seo-wordpress'); ?></p>
                    </div>
                </div>
                <div class="aiseo-metabox-field">
                    <label>
                        <input type="checkbox" id="aiseo_cornerstone" name="aiseo_cornerstone" value="1" <?php checked($is_cornerstone); ?> />
                        <?php esc_html_e('Cornerstone content', 'seo-wordpress'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Raises sitemap priority and prefers this URL in internal link suggestions.', 'seo-wordpress'); ?></p>
                </div>
                <div class="aiseo-metabox-field">
                    <label>
                        <input type="checkbox" id="aiseo_exclude_sitemap" name="aiseo_exclude_sitemap" value="1" <?php checked($exclude_sitemap); ?> />
                        <?php esc_html_e('Exclude from the XML sitemap', 'seo-wordpress'); ?>
                    </label>
                    <p class="description"><?php esc_html_e('Noindex already removes the URL from the sitemap. Use this when the page should stay indexable but not listed.', 'seo-wordpress'); ?></p>
                </div>
                <?php if (current_user_can('aiseo_manage_redirects')) :
                    $redirect_to = get_post_meta($post->ID, '_aiseo_redirect_to', true);
                    $redirect_type = get_post_meta($post->ID, '_aiseo_redirect_type', true);
                    if (!in_array($redirect_type, array('301', '302', '307', '308', '410'), true)) {
                        $redirect_type = '';
                    }
                    ?>
                    <div class="aiseo-metabox-field">
                        <label for="aiseo_redirect_type"><?php esc_html_e('Redirect type', 'seo-wordpress'); ?></label>
                        <select id="aiseo_redirect_type" name="aiseo_redirect_type">
                            <option value="" <?php selected($redirect_type, ''); ?>><?php esc_html_e('No redirect', 'seo-wordpress'); ?></option>
                            <option value="301" <?php selected($redirect_type, '301'); ?>>301 (Permanent)</option>
                            <option value="302" <?php selected($redirect_type, '302'); ?>>302 (Temporary)</option>
                            <option value="307" <?php selected($redirect_type, '307'); ?>>307 (Temporary)</option>
                            <option value="308" <?php selected($redirect_type, '308'); ?>>308 (Permanent)</option>
                            <option value="410" <?php selected($redirect_type, '410'); ?>>410 (Content Deleted)</option>
                        </select>
                        <div class="aiseo-redirect-target-wrap"<?php echo $redirect_type === '410' ? ' hidden' : ''; ?>>
                            <label for="aiseo_redirect_to"><?php esc_html_e('Redirect target URL', 'seo-wordpress'); ?></label>
                            <input type="text" id="aiseo_redirect_to" name="aiseo_redirect_to" class="large-text" value="<?php echo esc_attr(is_string($redirect_to) ? $redirect_to : ''); ?>" placeholder="<?php esc_attr_e('/new-page or https://example.com/page', 'seo-wordpress'); ?>" />
                        </div>
                        <p class="description"><?php esc_html_e('Sends visitors away from this permalink. Leave empty for no redirect.', 'seo-wordpress'); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
        <?php
    }

    /**
     * Save metabox data.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function save_metabox($post_id, $post) {
        // Verify nonce.
        if (!isset($_POST['aiseo_metabox_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aiseo_metabox_nonce'])), 'aiseo_metabox_nonce')) {
            return;
        }

        // Check autosave and revisions.
        if ((defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) || wp_is_post_revision($post_id)) {
            return;
        }

        // Check permissions.
        if (!current_user_can('edit_post', $post_id)) {
            return;
        }

        // During Gutenberg meta-box-loader saves, REST-registered _aiseo_* keys were already saved
        // via WP REST API from core/editor. Avoid overwriting those with stale page-load form values.
        $is_block_loader = isset($_REQUEST['meta-box-loader']);

        if (!$is_block_loader) {
            if (isset($_POST['aiseo_focus_keyword'])) {
                update_post_meta($post_id, '_aiseo_focus_keyword', sanitize_text_field(wp_unslash($_POST['aiseo_focus_keyword'])));
            }
            if (isset($_POST['aiseo_additional_keywords'])) {
                $extra = AISEO_Helpers::parse_additional_keywords(
                    sanitize_text_field(wp_unslash($_POST['aiseo_additional_keywords'])),
                    isset($_POST['aiseo_focus_keyword']) ? sanitize_text_field(wp_unslash($_POST['aiseo_focus_keyword'])) : ''
                );
                if ($extra) {
                    update_post_meta($post_id, '_aiseo_additional_keywords', implode(', ', $extra));
                } else {
                    delete_post_meta($post_id, '_aiseo_additional_keywords');
                }
            }

            if (isset($_POST['aiseo_meta_title'])) {
                $raw_title = sanitize_text_field(wp_unslash($_POST['aiseo_meta_title']));
                if ($raw_title === '') {
                    delete_post_meta($post_id, '_aiseo_meta_title');
                } else {
                    update_post_meta($post_id, '_aiseo_meta_title', $raw_title);
                }
            }

            if (isset($_POST['aiseo_meta_description'])) {
                $raw_desc = sanitize_textarea_field(wp_unslash($_POST['aiseo_meta_description']));
                if ($raw_desc === '') {
                    delete_post_meta($post_id, '_aiseo_meta_description');
                } else {
                    update_post_meta($post_id, '_aiseo_meta_description', $raw_desc);
                }
            }

            if (isset($_POST['aiseo_canonical_url'])) {
                $raw_canonical = esc_url_raw(wp_unslash($_POST['aiseo_canonical_url']));
                if ($raw_canonical === '') {
                    delete_post_meta($post_id, '_aiseo_canonical_url');
                } else {
                    update_post_meta($post_id, '_aiseo_canonical_url', $raw_canonical);
                }
            }

            update_post_meta($post_id, '_aiseo_noindex', isset($_POST['aiseo_noindex']) ? '1' : '0');
            update_post_meta($post_id, '_aiseo_nofollow', isset($_POST['aiseo_nofollow']) ? '1' : '0');
            update_post_meta($post_id, '_aiseo_noarchive', isset($_POST['aiseo_noarchive']) ? '1' : '0');
            update_post_meta($post_id, '_aiseo_nosnippet', isset($_POST['aiseo_nosnippet']) ? '1' : '0');
            update_post_meta($post_id, '_aiseo_noimageindex', isset($_POST['aiseo_noimageindex']) ? '1' : '0');

            if (isset($_POST['aiseo_og_title'])) {
                $og_title = sanitize_text_field(wp_unslash($_POST['aiseo_og_title']));
                if ($og_title === '') {
                    delete_post_meta($post_id, '_aiseo_og_title');
                } else {
                    update_post_meta($post_id, '_aiseo_og_title', $og_title);
                }
            }
            if (isset($_POST['aiseo_og_description'])) {
                $og_description = sanitize_textarea_field(wp_unslash($_POST['aiseo_og_description']));
                if ($og_description === '') {
                    delete_post_meta($post_id, '_aiseo_og_description');
                } else {
                    update_post_meta($post_id, '_aiseo_og_description', $og_description);
                }
            }
            if (isset($_POST['aiseo_og_image'])) {
                $og_image = absint(wp_unslash($_POST['aiseo_og_image']));
                if ($og_image && wp_attachment_is_image($og_image)) {
                    update_post_meta($post_id, '_aiseo_og_image', $og_image);
                } else {
                    delete_post_meta($post_id, '_aiseo_og_image');
                }
            }

            $schema_type = isset($_POST['aiseo_schema_type']) ? sanitize_key(wp_unslash($_POST['aiseo_schema_type'])) : 'auto';
            $allowed_schema = array('auto', 'article', 'blogposting', 'webpage', 'newsarticle', 'product', 'howto', 'recipe', 'event', 'course', 'jobposting');
            if (!in_array($schema_type, $allowed_schema, true)) {
                $schema_type = 'auto';
            }
            if ($schema_type === 'auto') {
                delete_post_meta($post_id, '_aiseo_schema_type');
            } else {
                update_post_meta($post_id, '_aiseo_schema_type', $schema_type);
            }

            if (isset($_POST['aiseo_event_start'])) {
                $event_start = sanitize_text_field(wp_unslash($_POST['aiseo_event_start']));
                if ($event_start === '' || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $event_start)) {
                    delete_post_meta($post_id, '_aiseo_event_start');
                } else {
                    update_post_meta($post_id, '_aiseo_event_start', $event_start);
                }
            }
            if (isset($_POST['aiseo_event_location'])) {
                $event_location = sanitize_text_field(wp_unslash($_POST['aiseo_event_location']));
                if ($event_location === '') {
                    delete_post_meta($post_id, '_aiseo_event_location');
                } else {
                    update_post_meta($post_id, '_aiseo_event_location', $event_location);
                }
            }
            if (isset($_POST['aiseo_job_location'])) {
                $job_location = sanitize_text_field(wp_unslash($_POST['aiseo_job_location']));
                if ($job_location === '') {
                    delete_post_meta($post_id, '_aiseo_job_location');
                } else {
                    update_post_meta($post_id, '_aiseo_job_location', $job_location);
                }
            }
            if (isset($_POST['aiseo_job_type'])) {
                $job_type = strtoupper(str_replace('-', '_', sanitize_key(wp_unslash($_POST['aiseo_job_type']))));
                $allowed_jobs = array('FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'VOLUNTEER', 'OTHER');
                if (in_array($job_type, $allowed_jobs, true)) {
                    update_post_meta($post_id, '_aiseo_job_type', $job_type);
                } else {
                    delete_post_meta($post_id, '_aiseo_job_type');
                }
            }
            if (isset($_POST['aiseo_job_through'])) {
                $job_through = sanitize_text_field(wp_unslash($_POST['aiseo_job_through']));
                if ($job_through === '' || !preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $job_through)) {
                    delete_post_meta($post_id, '_aiseo_job_through');
                } else {
                    update_post_meta($post_id, '_aiseo_job_through', $job_through);
                }
            }

            if (isset($_POST['aiseo_breadcrumb_title'])) {
                $breadcrumb_title = sanitize_text_field(wp_unslash($_POST['aiseo_breadcrumb_title']));
                if ($breadcrumb_title === '') {
                    delete_post_meta($post_id, '_aiseo_breadcrumb_title');
                } else {
                    update_post_meta($post_id, '_aiseo_breadcrumb_title', $breadcrumb_title);
                }
            }

            update_post_meta($post_id, '_aiseo_cornerstone', isset($_POST['aiseo_cornerstone']) ? '1' : '0');
            update_post_meta($post_id, '_aiseo_exclude_sitemap', isset($_POST['aiseo_exclude_sitemap']) ? '1' : '0');

            if (current_user_can('aiseo_manage_redirects') && isset($_POST['aiseo_redirect_type'])) {
                $redirect_type = sanitize_key(wp_unslash($_POST['aiseo_redirect_type']));
                $redirect_to = isset($_POST['aiseo_redirect_to']) ? sanitize_text_field(wp_unslash($_POST['aiseo_redirect_to'])) : '';
                $redirect_to = class_exists('AISEO_Redirects') ? AISEO_Redirects::sanitize_target($redirect_to) : '';
                if (!in_array($redirect_type, array('301', '302', '307', '308', '410'), true) || ($redirect_type !== '410' && $redirect_to === '')) {
                    delete_post_meta($post_id, '_aiseo_redirect_to');
                    delete_post_meta($post_id, '_aiseo_redirect_type');
                } else {
                    update_post_meta($post_id, '_aiseo_redirect_type', $redirect_type);
                    if ($redirect_type === '410') {
                        delete_post_meta($post_id, '_aiseo_redirect_to');
                    } else {
                        update_post_meta($post_id, '_aiseo_redirect_to', $redirect_to);
                    }
                }
            }

            if (isset($_POST['aiseo_twitter_card_type'])) {
                $twitter_card = sanitize_key(wp_unslash($_POST['aiseo_twitter_card_type']));
                if (in_array($twitter_card, array('summary', 'summary_large_image'), true)) {
                    update_post_meta($post_id, '_aiseo_twitter_card_type', $twitter_card);
                } else {
                    delete_post_meta($post_id, '_aiseo_twitter_card_type');
                }
            }

            // Primary category: validate against $_POST['post_category'] in Classic Editor,
            // or wp_get_post_categories($post_id) as fallback. Kept inside !$is_block_loader
            // so Gutenberg meta-box-loader POST never overwrites REST-saved values.
            if (isset($_POST['aiseo_primary_category']) && is_object_in_taxonomy($post->post_type, 'category')) {
                $primary_category = absint(wp_unslash($_POST['aiseo_primary_category']));
                if (isset($_POST['post_category'])) {
                    $valid_categories = array_map('absint', (array) wp_unslash($_POST['post_category']));
                } else {
                    $valid_categories = array_map('absint', (array) wp_get_post_categories($post_id, array('fields' => 'ids')));
                }
                if ($primary_category && in_array($primary_category, $valid_categories, true)) {
                    update_post_meta($post_id, '_aiseo_primary_category', $primary_category);
                } else {
                    delete_post_meta($post_id, '_aiseo_primary_category');
                }
            }

            // Save extended robots directives (Classic Editor only; Gutenberg saves via REST).
            if (isset($_POST['aiseo_max_snippet'])) {
                $max_snippet = $this->sanitize_max_number_meta(sanitize_text_field(wp_unslash($_POST['aiseo_max_snippet'])));
                if ($max_snippet === '') {
                    delete_post_meta($post_id, '_aiseo_max_snippet');
                } else {
                    update_post_meta($post_id, '_aiseo_max_snippet', $max_snippet);
                }
            }
            if (isset($_POST['aiseo_max_image_preview'])) {
                $max_img = $this->sanitize_max_image_preview_meta(sanitize_text_field(wp_unslash($_POST['aiseo_max_image_preview'])));
                if ($max_img === '') {
                    delete_post_meta($post_id, '_aiseo_max_image_preview');
                } else {
                    update_post_meta($post_id, '_aiseo_max_image_preview', $max_img);
                }
            }
            if (isset($_POST['aiseo_max_video_preview'])) {
                $max_vid = $this->sanitize_max_number_meta(sanitize_text_field(wp_unslash($_POST['aiseo_max_video_preview'])));
                if ($max_vid === '') {
                    delete_post_meta($post_id, '_aiseo_max_video_preview');
                } else {
                    update_post_meta($post_id, '_aiseo_max_video_preview', $max_vid);
                }
            }

            // Save FAQ rows (up to 20; Classic Editor only so Gutenberg meta-box-loader never wipes REST-saved FAQs).
            $faqs = array();
            if (isset($_POST['aiseo_faq_question']) && is_array($_POST['aiseo_faq_question'])) {
                $questions = array_map('sanitize_text_field', wp_unslash($_POST['aiseo_faq_question']));
                $answers = array();
                if (isset($_POST['aiseo_faq_answer']) && is_array($_POST['aiseo_faq_answer'])) {
                    $answers = array_map('sanitize_textarea_field', wp_unslash($_POST['aiseo_faq_answer']));
                }
                foreach ($questions as $index => $question) {
                    $answer = isset($answers[$index]) ? $answers[$index] : '';
                    if ($question !== '' && $answer !== '') {
                        $faqs[] = array(
                            'question' => $question,
                            'answer' => $answer,
                        );
                    }
                    if (count($faqs) >= 20) {
                        break;
                    }
                }
            }
            if ($faqs) {
                update_post_meta($post_id, '_aiseo_faqs', $faqs);
            } else {
                delete_post_meta($post_id, '_aiseo_faqs');
            }
        }

        // Optional auto-generation when explicitly enabled in settings.
        if (class_exists('AISEO_Title_Templates') && $post instanceof WP_Post) {
            $templates = new AISEO_Title_Templates();
            $saved_title = get_post_meta($post_id, '_aiseo_meta_title', true);
            if ((string) $saved_title === '' && get_option('aiseo_auto_generate_title') === '1' && !$templates->post_format_uses_public_fields($post, 'title')) {
                $generated_title = $templates->format_post_title($post);
                if ($generated_title !== '') {
                    update_post_meta($post_id, '_aiseo_meta_title', $generated_title);
                }
            }
            $saved_description = get_post_meta($post_id, '_aiseo_meta_description', true);
            if ((string) $saved_description === '' && get_option('aiseo_auto_generate_description') === '1' && !$templates->post_format_uses_public_fields($post, 'description')) {
                $generated_description = $templates->format_post_description($post);
                if ($generated_description !== '') {
                    update_post_meta($post_id, '_aiseo_meta_description', $generated_description);
                }
            }
        }

        // Persist unified SEO score into _aiseo_seo_score.
        if (class_exists('AISEO_Analysis')) {
            $analysis = new AISEO_Analysis();
            $analysis->compute_and_save_score($post_id);
        }

        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');
    }

    /**
     * Enqueue shared live analyzer & editor config for Gutenberg before sidebar executes.
     */
    public function enqueue_block_editor_analyzer() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && !empty($screen->post_type) && !in_array($screen->post_type, $this->get_enabled_post_types(), true)) {
            return;
        }

        wp_enqueue_script(
            'aiseo-live-analyzer',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-live-analyzer.js',
            array('wp-i18n'),
            AISEO_VERSION,
            true
        );
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('aiseo-live-analyzer', 'seo-wordpress');
        }

        $ai_ready = AISEO_Helpers::is_ai_ready();
        $dup_info = $this->get_initial_keyword_uniqueness();
        wp_localize_script('aiseo-live-analyzer', 'aiseoEditorConfig', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'metaboxNonce' => wp_create_nonce('aiseo_metabox_nonce'),
            'adminNonce' => wp_create_nonce('aiseo_admin_nonce'),
            'siteUrl' => home_url('/'),
            'siteName' => get_bloginfo('name'),
            'separator' => $this->get_title_separator(),
            'aiReady' => (bool) $ai_ready,
            'canRedirect' => current_user_can('aiseo_manage_redirects'),
            'duplicateKeywordCount' => $dup_info['count'],
            'duplicatePostTitle' => $dup_info['first_post_title'],
            'duplicatePostId' => $dup_info['first_post_id'],
        ));
    }

    /**
     * Enqueue metabox scripts.
     *
     * @param string $hook Current admin hook.
     */
    public function enqueue_metabox_scripts($hook) {
        if (!in_array($hook, array('post.php', 'post-new.php'), true)) {
            return;
        }

        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && !empty($screen->post_type) && !in_array($screen->post_type, $this->get_enabled_post_types(), true)) {
            return;
        }

        $is_block_editor = $screen && method_exists($screen, 'is_block_editor') && $screen->is_block_editor();

        // Skip heavy wp_enqueue_media() in Block Editor (PluginSidebar uses native MediaUpload).
        if (!$is_block_editor) {
            wp_enqueue_media();
        }

        wp_enqueue_style(
            'aiseo-metabox',
            AISEO_PLUGIN_URL . 'css/aiseo-admin.css',
            array(),
            AISEO_VERSION
        );
        wp_enqueue_script(
            'aiseo-live-analyzer',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-live-analyzer.js',
            array('wp-i18n'),
            AISEO_VERSION,
            true
        );
        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('aiseo-live-analyzer', 'seo-wordpress');
        }
        wp_enqueue_script(
            'aiseo-metabox',
            AISEO_PLUGIN_URL . 'js/aiseo-metabox.js',
            array('jquery', 'aiseo-live-analyzer'),
            AISEO_VERSION,
            true
        );
        $dup_info = $this->get_initial_keyword_uniqueness();
        wp_localize_script('aiseo-metabox', 'aiseoMetaboxConfig', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aiseo_metabox_nonce'),
            'siteUrl' => home_url('/'),
            'siteName' => get_bloginfo('name'),
            'separator' => $this->get_title_separator(),
            'isBlockEditor' => (bool) $is_block_editor,
            'openSeoPanel' => self::should_open_seo_panel(),
            'duplicateKeywordCount' => $dup_info['count'],
            'duplicatePostTitle' => $dup_info['first_post_title'],
            'duplicatePostId' => $dup_info['first_post_id'],
        ));
    }

    /**
     * Local SEO checks shown inside the SEO tab accordion.
     *
     * @param array  $score_data       Result from AISEO_Analysis::analyze_post().
     * @param string $meta_title       Effective SEO title.
     * @param string $meta_description Effective meta description.
     * @param string $focus_keyword    Focus keyword field.
     */
    private function render_checklist($score_data, $meta_title, $meta_description, $focus_keyword) {
        $checks = array();
        $title_length = function_exists('mb_strlen') ? mb_strlen((string) $meta_title, 'UTF-8') : strlen((string) $meta_title);
        $description_length = function_exists('mb_strlen') ? mb_strlen((string) $meta_description, 'UTF-8') : strlen((string) $meta_description);

        $checks[] = array(
            'status' => ($title_length >= 30 && $title_length <= 60) ? 'good' : 'warning',
            'message' => sprintf(
                /* translators: %d: character count */
                __('SEO title length is %d characters. Aim for 30 to 60.', 'seo-wordpress'),
                $title_length
            ),
        );
        $checks[] = array(
            'status' => ($description_length >= 120 && $description_length <= 160) ? 'good' : 'warning',
            'message' => sprintf(
                /* translators: %d: character count */
                __('Meta description length is %d characters. Aim for 120 to 160.', 'seo-wordpress'),
                $description_length
            ),
        );
        if ($focus_keyword !== '') {
            $in_title = stripos($meta_title, $focus_keyword) !== false;
            $checks[] = array(
                'status' => $in_title ? 'good' : 'poor',
                'message' => $in_title
                    ? __('The focus keyword appears in the SEO title.', 'seo-wordpress')
                    : __('The focus keyword does not appear in the SEO title.', 'seo-wordpress'),
            );
        }

        $labels = array(
            'keyword_in_description' => __('Keyword in description', 'seo-wordpress'),
            'keyword_in_slug' => __('Keyword in URL', 'seo-wordpress'),
            'keyword_in_intro' => __('Keyword in introduction', 'seo-wordpress'),
            'keyword_in_headings' => __('Keyword in headings', 'seo-wordpress'),
            'keyword_density' => __('Keyword density', 'seo-wordpress'),
            'keyword_in_image_alt' => __('Keyword in image alt', 'seo-wordpress'),
            'keyword_uniqueness' => __('Keyword uniqueness', 'seo-wordpress'),
            'additional_keywords' => __('Secondary keywords', 'seo-wordpress'),
            'url_length' => __('URL length', 'seo-wordpress'),
            'content_length' => __('Content length', 'seo-wordpress'),
            'internal_links' => __('Internal links', 'seo-wordpress'),
            'external_links' => __('External links', 'seo-wordpress'),
            'images' => __('Images', 'seo-wordpress'),
            'readability' => __('Readability', 'seo-wordpress'),
            'paragraph_structure' => __('Paragraphs', 'seo-wordpress'),
            'sentence_length' => __('Sentence length', 'seo-wordpress'),
            'passive_voice' => __('Passive voice', 'seo-wordpress'),
            'transition_words' => __('Transition words', 'seo-wordpress'),
            'subheading_distribution' => __('Subheadings', 'seo-wordpress'),
        );
        if (!empty($score_data['analyses']) && is_array($score_data['analyses'])) {
            foreach ($labels as $key => $label) {
                if (empty($score_data['analyses'][$key]['message'])) {
                    continue;
                }
                $checks[] = array(
                    'status' => isset($score_data['analyses'][$key]['status']) ? $score_data['analyses'][$key]['status'] : 'warning',
                    'message' => $label . ': ' . $score_data['analyses'][$key]['message'],
                );
            }
        }

        echo '<ul class="aiseo-seo-checks aiseo-metabox-checks" id="aiseo-live-checks">';
        foreach ($checks as $check) {
            $status = in_array($check['status'], array('good', 'ok'), true) ? 'good' : ($check['status'] === 'poor' ? 'poor' : 'warning');
            $icon = $status === 'good' ? 'yes-alt' : ($status === 'poor' ? 'dismiss' : 'warning');
            $prefix = $status === 'good' ? __('Good', 'seo-wordpress') : ($status === 'poor' ? __('Problem', 'seo-wordpress') : __('Needs improvement', 'seo-wordpress'));
            echo '<li class="aiseo-check-' . esc_attr($status) . '">';
            echo '<span class="dashicons dashicons-' . esc_attr($icon) . '" aria-hidden="true"></span> ';
            echo '<span class="screen-reader-text">' . esc_html($prefix) . ': </span>';
            echo esc_html($check['message']);
            echo '</li>';
        }
        echo '</ul>';
    }

    /**
     * AJAX handler for generating keyword.
     */
    public function ajax_generate_keyword() {
        check_ajax_referer('aiseo_metabox_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $post_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;

        if (!$post_id) {
            wp_send_json_error(__('Invalid post ID', 'seo-wordpress'));
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found.', 'seo-wordpress'));
        }

        $live_content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $content_source = trim($live_content) !== '' ? $live_content : (string) $post->post_content;

        if (trim(wp_strip_all_tags($content_source)) === '') {
            wp_send_json_error(__('Post content is required to generate keywords.', 'seo-wordpress'));
        }

        $api = new AISEO_API();
        $prompt = "Analyze this content and suggest the single most important SEO keyword or key phrase (2-4 words maximum) that best represents the main topic. Return only the keyword phrase, nothing else.\n\nContent:\n" . wp_strip_all_tags($content_source);

        $keyword = $api->make_request($prompt, array(
            'max_tokens' => 20,
            'temperature' => 0.3,
        ));

        if (is_wp_error($keyword)) {
            wp_send_json_error($keyword->get_error_message());
        }

        $keyword = trim((string) $keyword, " \t\n\r\0\x0B\"'");
        $keyword = function_exists('mb_strtolower') ? mb_strtolower($keyword, 'UTF-8') : strtolower($keyword);

        wp_send_json_success($keyword);
    }

    /**
     * AJAX handler for generating title.
     */
    public function ajax_generate_title() {
        check_ajax_referer('aiseo_metabox_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $post_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;

        if (!$post_id) {
            wp_send_json_error(__('Invalid post ID', 'seo-wordpress'));
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found.', 'seo-wordpress'));
        }

        $live_content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $content_source = trim($live_content) !== '' ? $live_content : (string) $post->post_content;
        $live_keyword = isset($_POST['focus_keyword']) ? sanitize_text_field(wp_unslash($_POST['focus_keyword'])) : '';
        $keyword = $live_keyword !== '' ? $live_keyword : (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);

        $api = new AISEO_API();
        $title = $api->generate_title($content_source, $keyword);

        if (is_wp_error($title)) {
            wp_send_json_error($title->get_error_message());
        }

        wp_send_json_success($title);
    }

    /**
     * AJAX handler for generating description.
     */
    public function ajax_generate_description() {
        check_ajax_referer('aiseo_metabox_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $post_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;

        if (!$post_id) {
            wp_send_json_error(__('Invalid post ID', 'seo-wordpress'));
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found.', 'seo-wordpress'));
        }

        $live_content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $content_source = trim($live_content) !== '' ? $live_content : (string) $post->post_content;
        $live_keyword = isset($_POST['focus_keyword']) ? sanitize_text_field(wp_unslash($_POST['focus_keyword'])) : '';
        $keyword = $live_keyword !== '' ? $live_keyword : (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);

        $api = new AISEO_API();
        $description = $api->generate_meta_description($content_source, $keyword);

        if (is_wp_error($description)) {
            wp_send_json_error($description->get_error_message());
        }

        wp_send_json_success($description);
    }

    /**
     * AJAX handler for analyzing content (supports unsaved live editor fields).
     */
    public function ajax_analyze_content() {
        check_ajax_referer('aiseo_metabox_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $post_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;

        if (!$post_id) {
            wp_send_json_error(__('Invalid post ID', 'seo-wordpress'));
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        $keyword = isset($_POST['focus_keyword'])
            ? sanitize_text_field(wp_unslash($_POST['focus_keyword']))
            : (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);

        $overrides = array();
        if (isset($_POST['content'])) {
            $overrides['content'] = wp_kses_post(wp_unslash($_POST['content']));
        }
        if (isset($_POST['title'])) {
            $overrides['title'] = sanitize_text_field(wp_unslash($_POST['title']));
        }
        if (isset($_POST['meta_title'])) {
            $overrides['meta_title'] = sanitize_text_field(wp_unslash($_POST['meta_title']));
        }
        if (isset($_POST['meta_description'])) {
            $overrides['meta_description'] = sanitize_textarea_field(wp_unslash($_POST['meta_description']));
        }
        if (isset($_POST['additional_keywords'])) {
            $overrides['additional_keywords'] = sanitize_textarea_field(wp_unslash($_POST['additional_keywords']));
        }
        if (isset($_POST['slug'])) {
            $overrides['slug'] = sanitize_title(wp_unslash($_POST['slug']));
        }

        $analysis = new AISEO_Analysis();
        $results = $analysis->analyze_post($post_id, $keyword, $overrides);

        if (is_wp_error($results)) {
            wp_send_json_error($results->get_error_message());
        }

        wp_send_json_success($results);
    }

    /**
     * AJAX handler for checking focus keyword uniqueness across published posts.
     */
    public function ajax_check_keyword_unique() {
        $nonce = isset($_POST['nonce']) ? sanitize_text_field(wp_unslash($_POST['nonce'])) : '';
        if (!wp_verify_nonce($nonce, 'aiseo_metabox_nonce') && !wp_verify_nonce($nonce, 'aiseo_admin_nonce')) {
            wp_send_json_error(__('Security check failed.', 'seo-wordpress'), 403);
        }

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'), 403);
        }

        $post_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        if ($post_id && !current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'), 403);
        }

        $raw_keyword = '';
        if (isset($_POST['focus_keyword'])) {
            $raw_keyword = sanitize_text_field(wp_unslash($_POST['focus_keyword']));
        } elseif (isset($_POST['keyword'])) {
            $raw_keyword = sanitize_text_field(wp_unslash($_POST['keyword']));
        }
        $keyword = trim($raw_keyword);
        if ($keyword === '') {
            wp_send_json_success(array(
                'count' => null,
                'first_post_id' => 0,
                'first_post_title' => '',
                'duplicate_post_id' => 0,
                'duplicate_post_title' => '',
            ));
        }

        $result = class_exists('AISEO_Analysis')
            ? AISEO_Analysis::count_duplicate_focus_keyword($post_id, $keyword)
            : array(
                'count' => 0,
                'first_post_id' => 0,
                'first_post_title' => '',
            );

        $first_id = isset($result['first_post_id']) ? absint($result['first_post_id']) : 0;
        $first_title = isset($result['first_post_title']) ? (string) $result['first_post_title'] : '';
        $result['duplicate_post_id'] = $first_id;
        $result['duplicate_post_title'] = $first_title;

        wp_send_json_success($result);
    }
}

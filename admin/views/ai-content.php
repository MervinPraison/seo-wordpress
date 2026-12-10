<?php
/**
 * AI Content Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_ai_content_view() {

$ai_ready = class_exists('AISEO_Admin') ? AISEO_Admin::ai_is_ready() : (class_exists('AISEO_Helpers') && !empty(AISEO_Helpers::get_api_key()));
$connectors_url = (class_exists('AISEO_WP_AI') && method_exists('AISEO_WP_AI', 'connectors_url')) ? AISEO_WP_AI::connectors_url() : '';
?>

<div class="aiseo-ai-content">

    <?php if (!$ai_ready) : ?>
        <div class="aiseo-inline-callout aiseo-callout-info aiseo-mb-20">
            <div class="aiseo-callout-copy">
                <strong><?php esc_html_e('Connect an AI provider to use AI Content Studio', 'seo-wordpress'); ?></strong>
                <p><?php esc_html_e('Configure WordPress 7.0 Connectors (Settings → Connectors) or add an OpenAI API key in AISEO Settings. Core SEO features work without AI.', 'seo-wordpress'); ?></p>
            </div>
            <div class="aiseo-callout-actions aiseo-inline-actions">
                <?php if ($connectors_url !== '' && current_user_can('manage_options')) : ?>
                    <a href="<?php echo esc_url($connectors_url); ?>" class="button button-primary">
                        <?php esc_html_e('Open Settings → Connectors', 'seo-wordpress'); ?>
                    </a>
                <?php endif; ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-api')); ?>" class="button <?php echo $connectors_url !== '' ? 'button-secondary' : 'button-primary'; ?>">
                    <?php esc_html_e('Configure AI', 'seo-wordpress'); ?>
                </a>
            </div>
        </div>
    <?php endif; ?>

    <div class="aiseo-subtabs" role="tablist" aria-label="<?php esc_attr_e('AI Content tools', 'seo-wordpress'); ?>">
        <button type="button" class="aiseo-subtab is-active" id="aiseo-ai-tab-creator" role="tab" aria-selected="true" aria-controls="aiseo-tool-creator" tabindex="0" data-panel="aiseo-tool-creator"><?php esc_html_e('Post Creator', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" id="aiseo-ai-tab-rewriter" role="tab" aria-selected="false" aria-controls="aiseo-tool-rewriter" tabindex="-1" data-panel="aiseo-tool-rewriter"><?php esc_html_e('Rewriter', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" id="aiseo-ai-tab-ideas" role="tab" aria-selected="false" aria-controls="aiseo-tool-ideas" tabindex="-1" data-panel="aiseo-tool-ideas"><?php esc_html_e('Content Ideas', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" id="aiseo-ai-tab-outline" role="tab" aria-selected="false" aria-controls="aiseo-tool-outline" tabindex="-1" data-panel="aiseo-tool-outline"><?php esc_html_e('Outline', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" id="aiseo-ai-tab-faq" role="tab" aria-selected="false" aria-controls="aiseo-tool-faq" tabindex="-1" data-panel="aiseo-tool-faq"><?php esc_html_e('FAQ Generator', 'seo-wordpress'); ?></button>
    </div>

    <!-- AI Post Creator -->
    <div class="aiseo-card aiseo-tool-panel is-active" id="aiseo-tool-creator" role="tabpanel" aria-labelledby="aiseo-ai-tab-creator">
        <div class="aiseo-card-header">
            <h3 class="aiseo-card-title">
                <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                <?php esc_html_e('AI Post Creator', 'seo-wordpress'); ?>
                <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
            </h3>
        </div>
        <div class="aiseo-card-body">
            <form id="aiseo-create-post-form" class="aiseo-form">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-content-topic">
                        <?php esc_html_e('Topic or Subject', 'seo-wordpress'); ?>
                        <span class="required">*</span>
                    </label>
                    <textarea id="aiseo-content-topic" name="topic" rows="3" class="large-text" placeholder="<?php esc_attr_e('e.g., Complete Guide to WordPress Core Web Vitals', 'seo-wordpress'); ?>" <?php disabled(!$ai_ready); ?>></textarea>
                    <span class="aiseo-form-description"><?php esc_html_e('Describe what you want the post to cover', 'seo-wordpress'); ?></span>
                </div>

                <div class="aiseo-form-row-3">
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo-creator-keyword"><?php esc_html_e('Focus Keyword (Optional)', 'seo-wordpress'); ?></label>
                        <input type="text" id="aiseo-creator-keyword" name="keyword" class="regular-text" placeholder="<?php esc_attr_e('e.g., wordpress core web vitals', 'seo-wordpress'); ?>" <?php disabled(!$ai_ready); ?>>
                    </div>

                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo-creator-post-type"><?php esc_html_e('Post Type', 'seo-wordpress'); ?></label>
                        <select id="aiseo-creator-post-type" name="post_type" class="regular-text" <?php disabled(!$ai_ready); ?>>
                            <option value="post" selected><?php esc_html_e('Post', 'seo-wordpress'); ?></option>
                            <option value="page"><?php esc_html_e('Page', 'seo-wordpress'); ?></option>
                        </select>
                    </div>

                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo-creator-length"><?php esc_html_e('Content Length', 'seo-wordpress'); ?></label>
                        <select id="aiseo-creator-length" name="content_length" class="regular-text" <?php disabled(!$ai_ready); ?>>
                            <option value="tiny"><?php esc_html_e('Tiny (~100 words)', 'seo-wordpress'); ?></option>
                            <option value="brief"><?php esc_html_e('Brief (~200 words)', 'seo-wordpress'); ?></option>
                            <option value="short"><?php esc_html_e('Short (~500 words)', 'seo-wordpress'); ?></option>
                            <option value="medium" selected><?php esc_html_e('Medium (~1000 words)', 'seo-wordpress'); ?></option>
                            <option value="long"><?php esc_html_e('Long (~2000 words)', 'seo-wordpress'); ?></option>
                        </select>
                    </div>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" id="aiseo-generate-content" class="button button-primary button-large aiseo-generate-post" <?php disabled(!$ai_ready); ?>>
                        <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Post', 'seo-wordpress'); ?>
                    </button>
                </div>
            </form>

            <div id="aiseo-post-creator-results" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                <h4><?php esc_html_e('Generated Content:', 'seo-wordpress'); ?></h4>
                <div class="aiseo-result-content aiseo-result-surface"></div>
                <div class="aiseo-button-group aiseo-mt-15">
                    <select class="aiseo-post-type-select" aria-label="<?php esc_attr_e('Post type to create', 'seo-wordpress'); ?>">
                        <option value="post"><?php esc_html_e('Post', 'seo-wordpress'); ?></option>
                        <option value="page"><?php esc_html_e('Page', 'seo-wordpress'); ?></option>
                    </select>
                    <button type="button" class="button button-primary aiseo-create-post-from-generator">
                        <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                        <?php esc_html_e('Create Post', 'seo-wordpress'); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Content Rewriter -->
    <div class="aiseo-card aiseo-tool-panel" id="aiseo-tool-rewriter" role="tabpanel" aria-labelledby="aiseo-ai-tab-rewriter" hidden>
        <div class="aiseo-card-header">
            <h3 class="aiseo-card-title">
                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                <?php esc_html_e('Content Rewriter', 'seo-wordpress'); ?>
                <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
            </h3>
        </div>
        <div class="aiseo-card-body">
            <form id="aiseo-rewrite-form" class="aiseo-form">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-rewrite-content">
                        <?php esc_html_e('Content to Rewrite', 'seo-wordpress'); ?>
                        <span class="required">*</span>
                    </label>
                    <textarea id="aiseo-rewrite-content" name="content" rows="6" class="large-text" placeholder="<?php esc_attr_e('Paste your content here...', 'seo-wordpress'); ?>" <?php disabled(!$ai_ready); ?>></textarea>
                </div>

                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-rewrite-mode"><?php esc_html_e('Rewrite Mode', 'seo-wordpress'); ?></label>
                    <select id="aiseo-rewrite-mode" name="mode" class="regular-text" <?php disabled(!$ai_ready); ?>>
                        <option value="improve"><?php esc_html_e('Improve - Enhance quality and clarity', 'seo-wordpress'); ?></option>
                        <option value="simplify"><?php esc_html_e('Simplify - Make it easier to understand', 'seo-wordpress'); ?></option>
                        <option value="expand"><?php esc_html_e('Expand - Add more details and depth', 'seo-wordpress'); ?></option>
                        <option value="shorten"><?php esc_html_e('Shorten - Make it more concise', 'seo-wordpress'); ?></option>
                        <option value="professional"><?php esc_html_e('Professional - Formal business tone', 'seo-wordpress'); ?></option>
                        <option value="casual"><?php esc_html_e('Casual - Friendly conversational tone', 'seo-wordpress'); ?></option>
                    </select>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-rewrite-btn" <?php disabled(!$ai_ready); ?>>
                        <span class="dashicons dashicons-update" aria-hidden="true"></span>
                        <?php esc_html_e('Rewrite Content', 'seo-wordpress'); ?>
                    </button>
                </div>

                <div id="aiseo-rewrite-result" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Rewritten Content:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content aiseo-result-surface"></div>
                    <div class="aiseo-button-group aiseo-mt-20">
                        <button type="button" class="button aiseo-copy-result"><?php esc_html_e('Copy to Clipboard', 'seo-wordpress'); ?></button>
                        <select class="aiseo-post-type-select" aria-label="<?php esc_attr_e('Post type to create from rewrite', 'seo-wordpress'); ?>">
                            <option value="post"><?php esc_html_e('Post', 'seo-wordpress'); ?></option>
                            <option value="page"><?php esc_html_e('Page', 'seo-wordpress'); ?></option>
                        </select>
                        <button type="button" class="button button-primary aiseo-create-post-from-result" data-source="rewrite">
                            <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                            <?php esc_html_e('Create Post', 'seo-wordpress'); ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- Content Suggestions -->
    <div class="aiseo-card aiseo-tool-panel" id="aiseo-tool-ideas" role="tabpanel" aria-labelledby="aiseo-ai-tab-ideas" hidden>
        <div class="aiseo-card-header">
            <h3 class="aiseo-card-title">
                <span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
                <?php esc_html_e('Content Suggestions', 'seo-wordpress'); ?>
                <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
            </h3>
        </div>
        <div class="aiseo-card-body">
            <form id="aiseo-suggestions-form" class="aiseo-form">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-suggestions-topic">
                        <?php esc_html_e('Topic or Niche', 'seo-wordpress'); ?>
                        <span class="required">*</span>
                    </label>
                    <input type="text" id="aiseo-suggestions-topic" name="topic" class="regular-text" placeholder="<?php esc_attr_e('e.g., Digital Marketing', 'seo-wordpress'); ?>" <?php disabled(!$ai_ready); ?>>
                    <span class="aiseo-form-description"><?php esc_html_e('Get 5 AI-powered content ideas', 'seo-wordpress'); ?></span>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-suggestions-btn" <?php disabled(!$ai_ready); ?>>
                        <span class="dashicons dashicons-lightbulb" aria-hidden="true"></span>
                        <?php esc_html_e('Get Suggestions', 'seo-wordpress'); ?>
                    </button>
                </div>

                <div id="aiseo-suggestions-result" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Content Ideas:', 'seo-wordpress'); ?></h4>
                    <ul class="aiseo-result-list"></ul>
                </div>
            </form>
        </div>
    </div>

    <!-- Outline Generator -->
    <div class="aiseo-card aiseo-tool-panel" id="aiseo-tool-outline" role="tabpanel" aria-labelledby="aiseo-ai-tab-outline" hidden>
        <div class="aiseo-card-header">
            <h3 class="aiseo-card-title">
                <span class="dashicons dashicons-list-view" aria-hidden="true"></span>
                <?php esc_html_e('Content Outline Generator', 'seo-wordpress'); ?>
                <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
            </h3>
        </div>
        <div class="aiseo-card-body">
            <form id="aiseo-outline-form" class="aiseo-form">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-outline-topic">
                        <?php esc_html_e('Topic', 'seo-wordpress'); ?>
                        <span class="required">*</span>
                    </label>
                    <input type="text" id="aiseo-outline-topic" name="topic" class="regular-text" placeholder="<?php esc_attr_e('e.g., Complete Guide to WordPress SEO', 'seo-wordpress'); ?>" <?php disabled(!$ai_ready); ?>>
                </div>

                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-outline-keyword"><?php esc_html_e('Focus Keyword (Optional)', 'seo-wordpress'); ?></label>
                    <input type="text" id="aiseo-outline-keyword" name="keyword" class="regular-text" placeholder="<?php esc_attr_e('e.g., WordPress SEO', 'seo-wordpress'); ?>" <?php disabled(!$ai_ready); ?>>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-outline-btn" <?php disabled(!$ai_ready); ?>>
                        <span class="dashicons dashicons-list-view" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Outline', 'seo-wordpress'); ?>
                    </button>
                </div>

                <div id="aiseo-outline-result" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Content Outline:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content aiseo-result-surface"></div>
                    <div class="aiseo-button-group aiseo-mt-20">
                        <button type="button" class="button aiseo-copy-result"><?php esc_html_e('Copy to Clipboard', 'seo-wordpress'); ?></button>
                        <select class="aiseo-post-type-select" aria-label="<?php esc_attr_e('Post type to create from outline', 'seo-wordpress'); ?>">
                            <option value="post"><?php esc_html_e('Post', 'seo-wordpress'); ?></option>
                            <option value="page"><?php esc_html_e('Page', 'seo-wordpress'); ?></option>
                        </select>
                        <button type="button" class="button button-primary aiseo-create-post-from-result" data-source="outline">
                            <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                            <?php esc_html_e('Create Post', 'seo-wordpress'); ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

    <!-- FAQ Generator -->
    <div class="aiseo-card aiseo-tool-panel" id="aiseo-tool-faq" role="tabpanel" aria-labelledby="aiseo-ai-tab-faq" hidden>
        <div class="aiseo-card-header">
            <h3 class="aiseo-card-title">
                <span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
                <?php esc_html_e('FAQ Generator', 'seo-wordpress'); ?>
                <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
            </h3>
        </div>
        <div class="aiseo-card-body">
            <form id="aiseo-faq-form" class="aiseo-form">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-faq-content">
                        <?php esc_html_e('Content', 'seo-wordpress'); ?>
                        <span class="required">*</span>
                    </label>
                    <textarea id="aiseo-faq-content" name="content" rows="6" class="large-text" placeholder="<?php esc_attr_e('Paste your content to generate FAQs from...', 'seo-wordpress'); ?>" <?php disabled(!$ai_ready); ?>></textarea>
                </div>

                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-faq-count"><?php esc_html_e('Number of FAQs', 'seo-wordpress'); ?></label>
                    <select id="aiseo-faq-count" name="count" class="regular-text" <?php disabled(!$ai_ready); ?>>
                        <option value="3">3</option>
                        <option value="5" selected>5</option>
                        <option value="10">10</option>
                    </select>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-faq-btn" <?php disabled(!$ai_ready); ?>>
                        <span class="dashicons dashicons-editor-help" aria-hidden="true"></span>
                        <?php esc_html_e('Generate FAQs', 'seo-wordpress'); ?>
                    </button>
                </div>

                <div id="aiseo-faq-result" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Generated FAQs:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content aiseo-result-surface"></div>
                    <div class="aiseo-button-group aiseo-mt-20">
                        <button type="button" class="button aiseo-copy-result"><?php esc_html_e('Copy to Clipboard', 'seo-wordpress'); ?></button>
                        <select class="aiseo-post-type-select" aria-label="<?php esc_attr_e('Post type to create from FAQs', 'seo-wordpress'); ?>">
                            <option value="post"><?php esc_html_e('Post', 'seo-wordpress'); ?></option>
                            <option value="page"><?php esc_html_e('Page', 'seo-wordpress'); ?></option>
                        </select>
                        <button type="button" class="button button-primary aiseo-create-post-from-result" data-source="faq">
                            <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                            <?php esc_html_e('Create Post', 'seo-wordpress'); ?>
                        </button>
                    </div>
                </div>
            </form>
        </div>
    </div>

</div>

<?php
}
aiseo_render_ai_content_view();

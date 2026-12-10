<?php
/**
 * SEO Tools Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_seo_tools_view() {

// Get recent posts for initial selection (dynamic AJAX search supports sites with >20 posts).
$recent_posts = wp_get_recent_posts(array(
    'numberposts' => 20,
    'post_status' => 'publish,draft',
));
?>

<div class="aiseo-seo-tools">
    <div class="aiseo-subtabs" role="tablist" aria-label="<?php esc_attr_e('SEO Tools', 'seo-wordpress'); ?>">
        <button type="button" class="aiseo-subtab is-active" id="aiseo-seotool-tab-meta" role="tab" aria-selected="true" aria-controls="aiseo-seotool-meta" tabindex="0" data-panel="aiseo-seotool-meta"><?php esc_html_e('Meta Generator', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" id="aiseo-seotool-tab-analysis" role="tab" aria-selected="false" aria-controls="aiseo-seotool-analysis" tabindex="-1" data-panel="aiseo-seotool-analysis"><?php esc_html_e('Content Analysis', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" id="aiseo-seotool-tab-linking" role="tab" aria-selected="false" aria-controls="aiseo-seotool-linking" tabindex="-1" data-panel="aiseo-seotool-linking"><?php esc_html_e('Internal Linking', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" id="aiseo-seotool-tab-variations" role="tab" aria-selected="false" aria-controls="aiseo-seotool-variations" tabindex="-1" data-panel="aiseo-seotool-variations"><?php esc_html_e('Meta Variations', 'seo-wordpress'); ?></button>
    </div>

    <!-- Meta Generation Section -->
    <div class="aiseo-form-section aiseo-tool-panel is-active" id="aiseo-seotool-meta" role="tabpanel" aria-labelledby="aiseo-seotool-tab-meta">
        <h2 class="aiseo-section-title"><?php esc_html_e('Meta Generation', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Generate SEO Metadata', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-meta-post-select"><?php esc_html_e('Select Post', 'seo-wordpress'); ?></label>
                    <input type="search" class="regular-text aiseo-post-search-input aiseo-mb-10" data-select="aiseo-meta-post-select" placeholder="<?php esc_attr_e('Search any post by title...', 'seo-wordpress'); ?>" aria-label="<?php esc_attr_e('Search posts for metadata generation', 'seo-wordpress'); ?>" autocomplete="off" />
                    <select id="aiseo-meta-post-select" class="regular-text">
                        <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php foreach ($recent_posts as $post) : ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>">
                                <?php echo esc_html($post['post_title']); ?> (<?php echo esc_html($post['post_status']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-generate-meta" data-field="title">
                        <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Title', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-primary aiseo-generate-meta" data-field="description">
                        <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Description', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary aiseo-generate-meta" data-field="keyword">
                        <span class="dashicons dashicons-tag" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Keyword', 'seo-wordpress'); ?>
                    </button>
                </div>

                <div id="aiseo-meta-results" class="aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Generated Content:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-alert aiseo-alert-success">
                        <div id="aiseo-meta-output"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>

    <!-- Content Analysis Section -->
    <div class="aiseo-form-section aiseo-tool-panel" id="aiseo-seotool-analysis" role="tabpanel" aria-labelledby="aiseo-seotool-tab-analysis" hidden>
        <h2 class="aiseo-section-title"><?php esc_html_e('Content Analysis', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Analyze Post SEO', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-analyze-post-select"><?php esc_html_e('Select Post to Analyze', 'seo-wordpress'); ?></label>
                    <input type="search" class="regular-text aiseo-post-search-input aiseo-mb-10" data-select="aiseo-analyze-post-select" placeholder="<?php esc_attr_e('Search any post by title...', 'seo-wordpress'); ?>" aria-label="<?php esc_attr_e('Search posts to analyze', 'seo-wordpress'); ?>" autocomplete="off" />
                    <select id="aiseo-analyze-post-select" class="regular-text">
                        <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php foreach ($recent_posts as $post) : ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>">
                                <?php echo esc_html($post['post_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <button type="button" class="button button-primary aiseo-analyze-content">
                    <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                    <?php esc_html_e('Analyze Content', 'seo-wordpress'); ?>
                </button>

                <div class="aiseo-analysis-results aiseo-mt-20" aria-live="polite" hidden></div>
            </div>
        </div>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Analysis Features', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <ul class="aiseo-bullet-list">
                    <li><?php esc_html_e('20 unified SEO & readability checks', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Readability metrics (Flesch, passive voice, transition words)', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Keyword placement & density analysis', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Content length and heading structure checks', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Internal & external link balance', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Image alt text coverage', 'seo-wordpress'); ?></li>
                </ul>
            </div>
        </div>
    </div>

    <!-- Internal Linking Section -->
    <div class="aiseo-form-section aiseo-tool-panel" id="aiseo-seotool-linking" role="tabpanel" aria-labelledby="aiseo-seotool-tab-linking" hidden>
        <h2 class="aiseo-section-title"><?php esc_html_e('Internal Linking', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
                    <?php esc_html_e('Internal Linking Suggestions', 'seo-wordpress'); ?>
                    <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
                </h3>
            </div>
            <div class="aiseo-card-body">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-linking-post-select"><?php esc_html_e('Select Post', 'seo-wordpress'); ?></label>
                    <input type="search" class="regular-text aiseo-post-search-input aiseo-mb-10" data-select="aiseo-linking-post-select" placeholder="<?php esc_attr_e('Search any post by title...', 'seo-wordpress'); ?>" aria-label="<?php esc_attr_e('Search posts for internal linking suggestions', 'seo-wordpress'); ?>" autocomplete="off" />
                    <select id="aiseo-linking-post-select" class="regular-text">
                        <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php foreach ($recent_posts as $post) : ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>"><?php echo esc_html($post['post_title']); ?> (<?php echo esc_html($post['post_status']); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-get-linking">
                        <span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
                        <?php esc_html_e('Get Linking Suggestions', 'seo-wordpress'); ?>
                    </button>
                </div>

                <div id="aiseo-linking-results" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Suggested Internal Links:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Meta Variations Section -->
    <div class="aiseo-form-section aiseo-tool-panel" id="aiseo-seotool-variations" role="tabpanel" aria-labelledby="aiseo-seotool-tab-variations" hidden>
        <h2 class="aiseo-section-title"><?php esc_html_e('Meta Variations', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                    <?php esc_html_e('Generate Multiple Variations', 'seo-wordpress'); ?>
                    <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
                </h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Generate 5 variations with AI scoring to pick the best one', 'seo-wordpress'); ?></p>

                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo-variations-post-select"><?php esc_html_e('Select Post', 'seo-wordpress'); ?></label>
                    <input type="search" class="regular-text aiseo-post-search-input aiseo-mb-10" data-select="aiseo-variations-post-select" placeholder="<?php esc_attr_e('Search any post by title...', 'seo-wordpress'); ?>" aria-label="<?php esc_attr_e('Search posts for meta variations', 'seo-wordpress'); ?>" autocomplete="off" />
                    <select id="aiseo-variations-post-select" class="regular-text">
                        <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php foreach ($recent_posts as $post) : ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>"><?php echo esc_html($post['post_title']); ?> (<?php echo esc_html($post['post_status']); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>

                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-get-title-variations">
                        <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Title Variations', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button aiseo-get-desc-variations">
                        <span class="dashicons dashicons-admin-page" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Description Variations', 'seo-wordpress'); ?>
                    </button>
                </div>

                <div id="aiseo-variations-results" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Variations', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content"></div>
                </div>
            </div>
        </div>
    </div>

    <!-- Schema & Tags Section -->
    <div class="aiseo-form-section aiseo-advanced-only">
        <h2 class="aiseo-section-title"><?php esc_html_e('Schema & Social Tags', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Schema Markup', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Automatic JSON-LD schema markup for:', 'seo-wordpress'); ?></p>
                <div class="aiseo-stat-grid">
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('Article', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('BlogPosting', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('WebPage', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('FAQ', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('HowTo', 'seo-wordpress'); ?></div>
                    </div>
                </div>
                <p class="aiseo-mt-20">
                    <em><?php esc_html_e('Schema is automatically added to all posts and pages', 'seo-wordpress'); ?></em>
                </p>
            </div>
        </div>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Social Media Tags', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Automatic Open Graph and Twitter Card tags:', 'seo-wordpress'); ?></p>
                <ul class="aiseo-bullet-list">
                    <li><?php esc_html_e('og:title, og:description, og:image', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('twitter:card, twitter:title, twitter:description', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Automatic image optimization', 'seo-wordpress'); ?></li>
                </ul>
            </div>
        </div>
    </div>
</div>
<?php
}
aiseo_render_seo_tools_view();

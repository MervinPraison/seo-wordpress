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

$tools_easy = class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy';
$recent_posts = wp_get_recent_posts(array(
    'numberposts' => 20,
    'post_status' => 'publish,draft',
));
$recent_posts = array_values(array_filter($recent_posts, function ($post) {
    return is_array($post) && current_user_can('edit_post', (int) $post['ID']);
}));
$tools_post_ids = array();
foreach ($recent_posts as $tools_post) {
    $tools_post_ids[] = (int) $tools_post['ID'];
}
if ($tools_post_ids) {
    update_meta_cache('post', $tools_post_ids);
}
$tools_selected = 0;
$tools_selected_name = '';
$tools_need_title = false;
$tools_need_description = false;
$tools_uses_post = false;
$tools_templates = ($tools_easy && class_exists('AISEO_Title_Templates')) ? new AISEO_Title_Templates() : null;
foreach ($recent_posts as $tools_post) {
    $tools_id = (int) $tools_post['ID'];
    if ($tools_easy && isset($tools_post['post_status']) && $tools_post['post_status'] !== 'publish') {
        continue;
    }
    $tools_object = get_post($tools_id);
    if ($tools_easy && $tools_object instanceof WP_Post && class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($tools_id) || AISEO_Meta::canonical_points_elsewhere($tools_object))) {
        continue;
    }
    $tools_title = get_post_meta($tools_id, '_aiseo_meta_title', true);
    $tools_description = get_post_meta($tools_id, '_aiseo_meta_description', true);
    $missing_title = !is_string($tools_title) || trim($tools_title) === '';
    $missing_description = !is_string($tools_description) || trim($tools_description) === '';
    if ($tools_templates && ($missing_title || $missing_description)) {
        if ($tools_object instanceof WP_Post) {
            if ($missing_title && $tools_templates->format_post_title($tools_object) !== '') {
                $missing_title = false;
                $tools_uses_post = true;
            }
            if ($missing_description && $tools_templates->format_post_description($tools_object) !== '') {
                $missing_description = false;
                $tools_uses_post = true;
            }
        }
    }
    if ($missing_title || $missing_description) {
        $tools_selected = $tools_id;
        $tools_selected_name = isset($tools_post['post_title']) ? (string) $tools_post['post_title'] : '';
        $tools_need_title = $missing_title;
        $tools_need_description = $missing_description;
        break;
    }
}
if (!$tools_selected && $recent_posts) {
    $tools_selected = (int) $recent_posts[0]['ID'];
    $tools_selected_name = isset($recent_posts[0]['post_title']) ? (string) $recent_posts[0]['post_title'] : '';
}
?>

<div class="aiseo-seo-tools">
    <div class="aiseo-subtabs aiseo-easy-hide" role="tablist" aria-label="<?php esc_attr_e('SEO Tools', 'seo-wordpress'); ?>">
        <button type="button" class="aiseo-subtab is-active" role="tab" aria-selected="true" data-panel="aiseo-seotool-meta"><?php esc_html_e('Meta Generator', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" role="tab" aria-selected="false" data-panel="aiseo-seotool-analysis"><?php esc_html_e('Content Analysis', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" role="tab" aria-selected="false" data-panel="aiseo-seotool-linking"><?php esc_html_e('Internal Linking', 'seo-wordpress'); ?></button>
        <button type="button" class="aiseo-subtab" role="tab" aria-selected="false" data-panel="aiseo-seotool-variations"><?php esc_html_e('Meta Variations', 'seo-wordpress'); ?></button>
    </div>

    <!-- Meta Generation Section -->
    <div class="aiseo-form-section aiseo-tool-panel is-active" id="aiseo-seotool-meta" role="tabpanel">
        <h2 class="aiseo-section-title"><?php
            if ($tools_easy && !$tools_need_title && !$tools_need_description && $tools_uses_post) {
                esc_html_e('Search uses each post’s title and text.', 'seo-wordpress');
            } elseif ($tools_easy && !$tools_need_title && !$tools_need_description) {
                esc_html_e('Titles and descriptions', 'seo-wordpress');
            } elseif ($tools_easy && class_exists('AISEO_Admin') && !AISEO_Admin::ai_is_ready()) {
                esc_html_e('This post needs a title and some text', 'seo-wordpress');
            } elseif ($tools_easy) {
                esc_html_e('Suggest a title and description', 'seo-wordpress');
            } else {
                esc_html_e('Meta Generation', 'seo-wordpress');
            }
        ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php echo $tools_easy ? esc_html__('This post', 'seo-wordpress') : esc_html__('Generate SEO Metadata', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <?php if ($tools_easy && !$tools_need_title && !$tools_need_description) : ?>
                    <p><?php echo $tools_uses_post ? esc_html__('Search uses each post’s title and text.', 'seo-wordpress') : esc_html__('Titles and descriptions are filled in.', 'seo-wordpress'); ?></p>
                    <p><a class="button button-primary" href="<?php echo esc_url(admin_url('edit.php')); ?>"><?php esc_html_e('Edit posts', 'seo-wordpress'); ?></a></p>
                <?php elseif ($tools_easy) : ?>
                    <p>
                        <?php
                        echo esc_html(sprintf(
                            /* translators: %s: post title */
                            __('Next: %s', 'seo-wordpress'),
                            $tools_selected_name
                        ));
                        ?>
                    </p>
                <?php endif; ?>
                <div class="aiseo-form-group<?php echo $tools_easy ? ' aiseo-easy-hide' : ''; ?>">
                    <label class="aiseo-form-label" for="aiseo-meta-post-select"><?php echo $tools_easy ? esc_html__('Post', 'seo-wordpress') : esc_html__('Select Post', 'seo-wordpress'); ?></label>
                    <select id="aiseo-meta-post-select" class="regular-text">
                        <?php if (!$tools_easy) : ?>
                            <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php endif; ?>
                        <?php foreach ($recent_posts as $post): ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>" <?php selected($tools_easy && $tools_selected === (int) $post['ID']); ?>>
                                <?php echo esc_html($post['post_title']); ?> (<?php echo esc_html($post['post_status']); ?>)
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="aiseo-button-group">
                    <?php if ($tools_easy && ($tools_need_title || $tools_need_description) && class_exists('AISEO_Admin') && !AISEO_Admin::ai_is_ready()) : ?>
                        <p><?php
                        if ($tools_need_title && $tools_need_description) {
                            esc_html_e('Add a title and some text to the post.', 'seo-wordpress');
                        } elseif ($tools_need_title) {
                            esc_html_e('Add a title to the post.', 'seo-wordpress');
                        } else {
                            esc_html_e('Add some text to the post.', 'seo-wordpress');
                        }
                        ?></p>
                        <?php $tools_edit = $tools_selected ? get_edit_post_link($tools_selected) : ''; ?>
                        <?php if (is_string($tools_edit) && $tools_edit !== '') : ?>
                        <a class="button button-primary" href="<?php echo esc_url($tools_edit); ?>"><?php esc_html_e('Edit this post', 'seo-wordpress'); ?></a>
                        <?php endif; ?>
                    <?php else : ?>
                    <?php if (!$tools_easy || $tools_need_title || $tools_need_description) : ?>
                    <button type="button" class="button button-primary aiseo-easy-only" id="aiseo-suggest-meta" data-need-title="<?php echo $tools_need_title ? '1' : '0'; ?>" data-need-description="<?php echo $tools_need_description ? '1' : '0'; ?>">
                        <?php
                        if ($tools_need_title && $tools_need_description) {
                            esc_html_e('Suggest title and description', 'seo-wordpress');
                        } elseif ($tools_need_title) {
                            esc_html_e('Suggest a title', 'seo-wordpress');
                        } else {
                            esc_html_e('Suggest a description', 'seo-wordpress');
                        }
                        ?>
                    </button>
                    <?php endif; ?>
                    <?php endif; ?>
                    <button type="button" class="button button-primary aiseo-generate-meta aiseo-easy-hide" data-field="title">
                        <span class="dashicons dashicons-edit"></span>
                        <?php esc_html_e('Generate Title', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-primary aiseo-generate-meta aiseo-easy-hide" data-field="description">
                        <span class="dashicons dashicons-edit"></span>
                        <?php esc_html_e('Generate Description', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary aiseo-generate-meta aiseo-easy-hide" data-field="keyword">
                        <span class="dashicons dashicons-tag"></span>
                        <?php esc_html_e('Generate Keyword', 'seo-wordpress'); ?>
                    </button>
                </div>
                
                <div id="aiseo-meta-results" class="aiseo-mt-20 aiseo-hidden-block">
                    <h4><?php esc_html_e('Generated Content:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-alert aiseo-alert-success">
                        <div id="aiseo-meta-output"></div>
                    </div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Content Analysis Section -->
    <div class="aiseo-form-section aiseo-tool-panel aiseo-easy-hide" id="aiseo-seotool-analysis" role="tabpanel" hidden>
        <h2 class="aiseo-section-title"><?php esc_html_e('Content Analysis', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Analyze Post SEO', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label"><?php esc_html_e('Select Post to Analyze', 'seo-wordpress'); ?></label>
                    <select id="aiseo-analyze-post-select" class="regular-text">
                        <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php foreach ($recent_posts as $post): ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>">
                                <?php echo esc_html($post['post_title']); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <button type="button" class="button button-primary aiseo-analyze-content">
                    <span class="dashicons dashicons-chart-bar"></span>
                    <?php esc_html_e('Analyze Content', 'seo-wordpress'); ?>
                </button>
                
                <div class="aiseo-analysis-results aiseo-hidden-block"></div>
            </div>
        </div>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Analysis Features', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <ul class="aiseo-list-compact">
                    <li><?php esc_html_e('11 SEO metrics analyzed', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('6 readability metrics (Flesch, Gunning Fog, SMOG, etc.)', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('40+ advanced SEO factors', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Keyword density analysis', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Content length optimization', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Heading structure analysis', 'seo-wordpress'); ?></li>
                </ul>
            </div>
        </div>
    </div>
    
    <!-- Internal Linking Section -->
    <div class="aiseo-form-section aiseo-tool-panel aiseo-easy-hide" id="aiseo-seotool-linking" role="tabpanel" hidden>
        <h2 class="aiseo-section-title"><?php esc_html_e('Internal Linking', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-admin-links"></span>
                    <?php esc_html_e('Internal Linking Suggestions', 'seo-wordpress'); ?>
                    <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
                </h3>
            </div>
            <div class="aiseo-card-body">
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label"><?php esc_html_e('Select Post', 'seo-wordpress'); ?></label>
                    <select id="aiseo-linking-post-select" class="regular-text">
                        <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php foreach ($recent_posts as $post): ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>"><?php echo esc_html($post['post_title']); ?> (<?php echo esc_html($post['post_status']); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-get-linking">
                        <span class="dashicons dashicons-admin-links"></span>
                        <?php esc_html_e('Get Linking Suggestions', 'seo-wordpress'); ?>
                    </button>
                </div>
                
                <div id="aiseo-linking-results" class="aiseo-result-box aiseo-hidden-block">
                    <h4><?php esc_html_e('Suggested Internal Links:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content"></div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Meta Variations Section -->
    <div class="aiseo-form-section aiseo-tool-panel aiseo-easy-hide" id="aiseo-seotool-variations" role="tabpanel" hidden>
        <h2 class="aiseo-section-title"><?php esc_html_e('Meta Variations', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-admin-page"></span>
                    <?php esc_html_e('Generate Multiple Variations', 'seo-wordpress'); ?>
                    <span class="aiseo-badge aiseo-badge-ai"><?php esc_html_e('AI-Powered', 'seo-wordpress'); ?></span>
                </h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Generate 5 variations with AI scoring to pick the best one', 'seo-wordpress'); ?></p>
                
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label"><?php esc_html_e('Select Post', 'seo-wordpress'); ?></label>
                    <select id="aiseo-variations-post-select" class="regular-text">
                        <option value=""><?php esc_html_e('-- Select a post --', 'seo-wordpress'); ?></option>
                        <?php foreach ($recent_posts as $post): ?>
                            <option value="<?php echo esc_attr($post['ID']); ?>"><?php echo esc_html($post['post_title']); ?> (<?php echo esc_html($post['post_status']); ?>)</option>
                        <?php endforeach; ?>
                    </select>
                </div>
                
                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary aiseo-get-title-variations">
                        <span class="dashicons dashicons-admin-page"></span>
                        <?php esc_html_e('Generate Title Variations', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button aiseo-get-desc-variations">
                        <span class="dashicons dashicons-admin-page"></span>
                        <?php esc_html_e('Generate Description Variations', 'seo-wordpress'); ?>
                    </button>
                </div>
                
                <div id="aiseo-variations-results" class="aiseo-result-box aiseo-hidden-block">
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
                <ul class="aiseo-list-compact">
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

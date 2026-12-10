<?php
/**
 * Bulk Operations Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

function aiseo_render_bulk_operations_view() {

// Get all posts for bulk selection
$bulk_easy = class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy';
$bulk_types = array('post', 'page');
if ($bulk_easy) {
    $bulk_args_status = 'publish';
    $bulk_types = get_post_types(array('public' => true), 'names');
    unset($bulk_types['attachment']);
    $bulk_types = array_values($bulk_types);
}
$bulk_args = array(
    'numberposts' => 100,
    'post_type' => $bulk_types ? $bulk_types : array('post'),
    'post_status' => isset($bulk_args_status) ? $bulk_args_status : array('publish', 'draft', 'pending', 'future', 'private'),
);
if ($bulk_easy) {
    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Easy mode lists posts that still need a title or description.
    $bulk_args['meta_query'] = array(
        'relation' => 'OR',
        array(
            'relation' => 'OR',
            array(
                'key' => '_aiseo_meta_title',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key' => '_aiseo_meta_title',
                'value' => '',
                'compare' => '=',
            ),
        ),
        array(
            'relation' => 'OR',
            array(
                'key' => '_aiseo_meta_description',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key' => '_aiseo_meta_description',
                'value' => '',
                'compare' => '=',
            ),
        ),
    );
}
if (!current_user_can('edit_others_posts')) {
    $bulk_args['author'] = get_current_user_id();
}
$all_posts = array_values(array_filter(get_posts($bulk_args), function ($post) {
    return current_user_can('edit_post', $post->ID);
}));
if ($all_posts) {
    update_meta_cache('post', wp_list_pluck($all_posts, 'ID'));
}
$bulk_covered = false;
$bulk_templates = class_exists('AISEO_Title_Templates') ? new AISEO_Title_Templates() : null;
if ($bulk_easy && $all_posts && $bulk_templates instanceof AISEO_Title_Templates) {
    $bulk_before = count($all_posts);
    $all_posts = array_values(array_filter($all_posts, function ($post) use ($bulk_templates) {
        if (class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($post->ID) || AISEO_Meta::canonical_points_elsewhere($post))) {
            return false;
        }
        $bulk_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
        $bulk_description = get_post_meta($post->ID, '_aiseo_meta_description', true);
        $missing_title = !is_string($bulk_title) || trim($bulk_title) === '';
        $missing_description = !is_string($bulk_description) || trim(wp_strip_all_tags($bulk_description)) === '';
        if ($missing_title && $bulk_templates->format_post_title($post) !== '') {
            $missing_title = false;
        }
        if ($missing_description && $bulk_templates->format_post_description($post) !== '') {
            $missing_description = false;
        }
        return $missing_title || $missing_description;
    }));
    $bulk_covered = $bulk_before > 0 && !$all_posts;
}
$bulk_detected = class_exists('AISEO_Setup') ? AISEO_Setup::detect_other_seo_plugins() : array();
$bulk_detected_slugs = array();
foreach ($bulk_detected as $bulk_source) {
    if (is_array($bulk_source) && !empty($bulk_source['slug'])) {
        $bulk_detected_slugs[] = (string) $bulk_source['slug'];
    }
}
$bulk_first = ($bulk_easy && $bulk_detected && is_array($bulk_detected[0])) ? $bulk_detected[0] : null;
$bulk_imported = get_option('aiseo_easy_imported', array());
if (!is_array($bulk_imported)) {
    $bulk_imported = array();
}
if ($bulk_first && !empty($bulk_imported[$bulk_first['slug']])) {
    $bulk_first = null;
}
?>

<div class="aiseo-bulk-operations">
    
    <!-- Bulk Editor Section -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php
        if ($bulk_easy && $all_posts && $bulk_first) {
            esc_html_e('Import your SEO data', 'seo-wordpress');
        } elseif ($bulk_easy && !$all_posts && $bulk_covered) {
            esc_html_e('Search uses each post’s title and text.', 'seo-wordpress');
        } elseif ($bulk_easy && !$all_posts) {
            esc_html_e('Nothing is waiting for a title or description.', 'seo-wordpress');
        } elseif ($bulk_easy) {
            esc_html_e('Fix missing titles and descriptions', 'seo-wordpress');
        } else {
            esc_html_e('Bulk Editor', 'seo-wordpress');
        }
        ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-easy-hide">
                <h3 class="aiseo-card-title">
                    <?php
                    if ($bulk_easy) {
                        esc_html_e('Fix missing titles and descriptions', 'seo-wordpress');
                    } else {
                        esc_html_e('Select Posts for Bulk Editing', 'seo-wordpress');
                    }
                    ?>
                </h3>
            </div>
            <div class="aiseo-card-body">
                <?php if ($bulk_easy && $all_posts && !$bulk_first && class_exists('AISEO_Admin') && AISEO_Admin::ai_is_ready()) : ?>
                    <p><?php esc_html_e('This writes the missing titles and descriptions.', 'seo-wordpress'); ?></p>
                <?php endif; ?>
                <div class="aiseo-bulk-toolbar aiseo-easy-hide">
                    <label class="aiseo-inline-check">
                        <input type="checkbox" id="aiseo-select-all-posts"> 
                        <strong><?php esc_html_e('Select All', 'seo-wordpress'); ?></strong>
                    </label>
                    <input type="search" id="aiseo-bulk-filter" class="aiseo-inline-search" placeholder="<?php esc_attr_e('Filter posts by title or type...', 'seo-wordpress'); ?>" aria-label="<?php esc_attr_e('Filter posts', 'seo-wordpress'); ?>" />
                    <span class="aiseo-muted aiseo-num" id="aiseo-bulk-selected-count">0 <?php esc_html_e('selected', 'seo-wordpress'); ?></span>
                </div>
                
                <div class="aiseo-scroll-box aiseo-easy-hide">
                    <?php foreach ($all_posts as $post):
                        $bulk_saved_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
                        $bulk_saved_description = get_post_meta($post->ID, '_aiseo_meta_description', true);
                        $bulk_missing_title = !is_string($bulk_saved_title) || trim($bulk_saved_title) === '';
                        $bulk_missing_description = !is_string($bulk_saved_description) || trim(wp_strip_all_tags($bulk_saved_description)) === '';
                        if (class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($post->ID) || AISEO_Meta::canonical_points_elsewhere($post))) {
                            $bulk_missing_title = false;
                            $bulk_missing_description = false;
                        } elseif ($bulk_templates instanceof AISEO_Title_Templates) {
                            if ($bulk_missing_title && $bulk_templates->format_post_title($post) !== '') {
                                $bulk_missing_title = false;
                            }
                            if ($bulk_missing_description && $bulk_templates->format_post_description($post) !== '') {
                                $bulk_missing_description = false;
                            }
                        }
                        ?>
                        <label class="aiseo-checkbox-stack">
                            <input type="checkbox" class="aiseo-bulk-post" value="<?php echo esc_attr($post->ID); ?>" data-missing-title="<?php echo $bulk_missing_title ? '1' : '0'; ?>" data-missing-description="<?php echo $bulk_missing_description ? '1' : '0'; ?>">
                            <?php echo esc_html($post->post_title); ?>
                            <span class="aiseo-muted">(<?php echo esc_html($post->post_type); ?> - <?php echo esc_html($post->post_status); ?>)</span>
                        </label>
                    <?php endforeach; ?>
                </div>
                
                <div class="aiseo-button-group">
                    <?php if ($bulk_easy && count($all_posts) === 100 && class_exists('AISEO_Admin') && AISEO_Admin::ai_is_ready() && !$bulk_first) : ?>
                        <p class="aiseo-easy-only"><?php esc_html_e('This keeps going through the next posts. Stop ends it after the current batch.', 'seo-wordpress'); ?></p>
                    <?php endif; ?>
                    <?php if ($bulk_easy && $all_posts && $bulk_first) : ?>
                        <p><?php
                            echo esc_html(sprintf(
                                /* translators: %s: name of the other SEO plugin */
                                __('Import the titles and descriptions already saved in %s.', 'seo-wordpress'),
                                $bulk_first['label']
                            ));
                        ?></p>
                        <button type="button" class="button button-primary aiseo-import-btn" data-source="<?php echo esc_attr($bulk_first['slug']); ?>">
                            <?php
                            echo esc_html(sprintf(
                                /* translators: %s: name of the other SEO plugin */
                                __('Import from %s', 'seo-wordpress'),
                                $bulk_first['label']
                            ));
                            ?>
                        </button>
                    <?php elseif ($bulk_easy && !$all_posts) : ?>
                    <?php elseif ($bulk_easy && $all_posts && class_exists('AISEO_Admin') && !AISEO_Admin::ai_is_ready()) : ?>
                        <p><?php esc_html_e('These posts need a title and some text.', 'seo-wordpress'); ?></p>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('edit.php')); ?>"><?php esc_html_e('Edit posts', 'seo-wordpress'); ?></a>
                    <?php else : ?>
                    <button type="button" class="button button-primary aiseo-easy-only" id="aiseo-bulk-fix-missing">
                        <?php esc_html_e('Fix missing titles and descriptions', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button aiseo-easy-only aiseo-hidden-block" id="aiseo-bulk-stop">
                        <?php esc_html_e('Stop', 'seo-wordpress'); ?>
                    </button>
                    <?php endif; ?>
                    <button type="button" class="button button-primary aiseo-easy-hide" id="aiseo-bulk-generate-titles">
                        <span class="dashicons dashicons-edit"></span>
                        <?php esc_html_e('Generate Titles for Selected', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-primary aiseo-easy-hide" id="aiseo-bulk-generate-descriptions">
                        <span class="dashicons dashicons-edit"></span>
                        <?php esc_html_e('Generate Descriptions for Selected', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary aiseo-easy-hide" id="aiseo-bulk-analyze">
                        <span class="dashicons dashicons-chart-bar"></span>
                        <?php esc_html_e('Analyze Selected Posts', 'seo-wordpress'); ?>
                    </button>
                </div>
                
                <div id="aiseo-bulk-progress" class="aiseo-hidden-block">
                    <h4><?php esc_html_e('Progress:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-progress-bar">
                        <div class="aiseo-progress-fill" style="width: 0%;">0%</div>
                    </div>
                    <p id="aiseo-bulk-status"></p>
                </div>
                
                <div id="aiseo-bulk-results" class="aiseo-hidden-block">
                    <h4><?php esc_html_e('Review Generated Content:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-button-group aiseo-mb-15">
                        <button type="button" class="button aiseo-easy-hide" id="aiseo-select-all-results"><?php esc_html_e('Select All', 'seo-wordpress'); ?></button>
                        <button type="button" class="button aiseo-easy-hide" id="aiseo-clear-all-results"><?php esc_html_e('Clear All', 'seo-wordpress'); ?></button>
                        <button type="button" class="button button-primary" id="aiseo-save-approved">
                            <span class="dashicons dashicons-yes"></span>
                            <?php esc_html_e('Save Approved Changes', 'seo-wordpress'); ?>
                        </button>
                    </div>
                    <div id="aiseo-results-list" class="aiseo-results-list"></div>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Import/Export Section -->
    <div class="aiseo-form-section<?php echo $bulk_easy ? ' aiseo-easy-hide' : ''; ?>" id="aiseo-import-section">
        <h2 class="aiseo-section-title"><?php echo $bulk_easy ? esc_html__('Import your SEO data', 'seo-wordpress') : esc_html__('Import / Export', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-easy-hide">
                <h3 class="aiseo-card-title"><?php esc_html_e('Import from Other Plugins', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p class="aiseo-easy-hide"><?php esc_html_e('Import SEO data from:', 'seo-wordpress'); ?></p>
                <div class="aiseo-button-group">
                    <button type="button" class="button <?php echo ($bulk_easy && $bulk_first && $bulk_first['slug'] === 'yoast') ? 'button-primary' : 'button-secondary'; ?> aiseo-import-btn<?php echo ($bulk_easy && (!$bulk_first || $bulk_first['slug'] !== 'yoast')) ? ' aiseo-easy-hide' : ''; ?>" data-source="yoast">
                        <span class="dashicons dashicons-download"></span>
                        <?php esc_html_e('Import from Yoast SEO', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button <?php echo ($bulk_easy && $bulk_first && $bulk_first['slug'] === 'rankmath') ? 'button-primary' : 'button-secondary'; ?> aiseo-import-btn<?php echo ($bulk_easy && (!$bulk_first || $bulk_first['slug'] !== 'rankmath')) ? ' aiseo-easy-hide' : ''; ?>" data-source="rankmath">
                        <span class="dashicons dashicons-download"></span>
                        <?php esc_html_e('Import from Rank Math', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button <?php echo ($bulk_easy && $bulk_first && $bulk_first['slug'] === 'aioseo') ? 'button-primary' : 'button-secondary'; ?> aiseo-import-btn<?php echo ($bulk_easy && (!$bulk_first || $bulk_first['slug'] !== 'aioseo')) ? ' aiseo-easy-hide' : ''; ?>" data-source="aioseo">
                        <span class="dashicons dashicons-download"></span>
                        <?php esc_html_e('Import from All in One SEO', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button <?php echo ($bulk_easy && $bulk_first && $bulk_first['slug'] === 'seopress') ? 'button-primary' : 'button-secondary'; ?> aiseo-import-btn<?php echo ($bulk_easy && (!$bulk_first || $bulk_first['slug'] !== 'seopress')) ? ' aiseo-easy-hide' : ''; ?>" data-source="seopress">
                        <span class="dashicons dashicons-download"></span>
                        <?php esc_html_e('Import from SEOPress', 'seo-wordpress'); ?>
                    </button>
                </div>
                <div id="aiseo-import-result" class="aiseo-result-box aiseo-hidden-block">
                    <h4><?php esc_html_e('Import Results:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content"></div>
                </div>
                <details class="aiseo-cli-hint aiseo-easy-hide">
                    <summary><?php esc_html_e('WP-CLI command', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo import --from=yoast</code>
                </details>
            </div>
        </div>
        
        <div class="aiseo-card aiseo-easy-hide">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Export Data', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Export your SEO data:', 'seo-wordpress'); ?></p>
                <div class="aiseo-button-group">
                    <button type="button" class="button button-secondary aiseo-export-btn" data-format="json">
                        <span class="dashicons dashicons-upload"></span>
                        <?php esc_html_e('Export to JSON', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary aiseo-export-btn" data-format="csv">
                        <span class="dashicons dashicons-upload"></span>
                        <?php esc_html_e('Export to CSV', 'seo-wordpress'); ?>
                    </button>
                </div>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo export --format=json > export.json</code><br>
                    <code>wp aiseo export --format=csv > export.csv</code>
                </details>
            </div>
        </div>
    </div>
    
    <!-- Bulk Statistics -->
    <div class="aiseo-form-section aiseo-easy-hide">
        <h2 class="aiseo-section-title"><?php esc_html_e('Bulk Statistics', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-stat-grid">
                <div class="aiseo-stat-item">
                    <div class="aiseo-stat-value"><?php echo esc_html((string) count($all_posts)); ?></div>
                    <div class="aiseo-stat-label"><?php esc_html_e('Total Posts', 'seo-wordpress'); ?></div>
                </div>
                <div class="aiseo-stat-item">
                    <div class="aiseo-stat-value"><?php echo esc_html((string) count(array_filter($all_posts, function($p) { return $p->post_status === 'publish'; }))); ?></div>
                    <div class="aiseo-stat-label"><?php esc_html_e('Published', 'seo-wordpress'); ?></div>
                </div>
                <div class="aiseo-stat-item">
                    <div class="aiseo-stat-value"><?php echo esc_html((string) count(array_filter($all_posts, function($p) { return $p->post_type === 'post'; }))); ?></div>
                    <div class="aiseo-stat-label"><?php esc_html_e('Posts', 'seo-wordpress'); ?></div>
                </div>
                <div class="aiseo-stat-item">
                    <div class="aiseo-stat-value"><?php echo esc_html((string) count(array_filter($all_posts, function($p) { return $p->post_type === 'page'; }))); ?></div>
                    <div class="aiseo-stat-label"><?php esc_html_e('Pages', 'seo-wordpress'); ?></div>
                </div>
            </div>
        </div>
    </div>
    
</div>

<?php
}
aiseo_render_bulk_operations_view();

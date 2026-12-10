<?php
/**
 * Image SEO Admin Page
 *
 * @package AISEO
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_image_seo_page_view($images, $total_images, $missing_total = null, $names_cover = false) {
    $ui_mode = class_exists('AISEO_Admin') ? AISEO_Admin::get_ui_mode() : 'easy';
    $ai_generated = get_transient('aiseo_image_seo_ai_count');
    if ($ai_generated === false) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in 5-minute transient below.
        $ai_generated = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value = %s",
                '_aiseo_ai_generated_alt',
                '1'
            )
        );
        set_transient('aiseo_image_seo_ai_count', $ai_generated, 5 * MINUTE_IN_SECONDS);
    }
    $missing_count = $missing_total === null ? count($images) : (int) $missing_total;
    $covered_count = max(0, (int) $total_images - $missing_count);
    $coverage_pct = $total_images > 0 ? (int) round(($covered_count / $total_images) * 100) : 100;
?>

<div class="wrap aiseo-admin-wrap aiseo-image-seo-page aiseo-mode-<?php echo esc_attr($ui_mode); ?>" data-aiseo-mode="<?php echo esc_attr($ui_mode); ?>">
    <?php
    if (class_exists('AISEO_Admin')) {
        AISEO_Admin::render_shell_header('image-seo');
    }
    ?>

    <div class="aiseo-tab-content aiseo-tab-content-dashboard">
        <div class="aiseo-page-intro">
            <div>
                <?php if ($ui_mode === 'easy' && $names_cover) : ?>
                    <h2 class="aiseo-page-heading"><?php esc_html_e('Search uses the image names.', 'seo-wordpress'); ?></h2>
                <?php elseif ($ui_mode === 'easy' && $missing_count > 0) : ?>
                    <h2 class="aiseo-page-heading"><?php esc_html_e('Images need a description', 'seo-wordpress'); ?></h2>
                <?php elseif ($ui_mode === 'easy') : ?>
                    <h2 class="aiseo-page-heading"><?php esc_html_e('Image descriptions are filled in', 'seo-wordpress'); ?></h2>
                <?php else : ?>
                    <h2 class="aiseo-page-heading"><?php esc_html_e('Image SEO & Alt Text', 'seo-wordpress'); ?></h2>
                    <p class="aiseo-muted"><?php esc_html_e('Keep every image accessible and indexable. Generate descriptive alt text in one click or in bulk.', 'seo-wordpress'); ?></p>
                <?php endif; ?>
            </div>
            <div class="aiseo-page-intro-stat aiseo-easy-hide">
                <span class="aiseo-badge <?php echo $coverage_pct >= 90 ? 'aiseo-badge-success' : ($coverage_pct >= 60 ? 'aiseo-badge-warning' : 'aiseo-badge-error'); ?>">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: %d: percentage of images with alt text */
                        __('%d%% alt text coverage', 'seo-wordpress'),
                        $coverage_pct
                    ));
                    ?>
                </span>
            </div>
        </div>

        <!-- Statistics Dashboard -->
        <div class="aiseo-kpi-grid aiseo-kpi-grid-3 aiseo-easy-hide">
            <div class="aiseo-kpi-card">
                <span class="aiseo-kpi-label"><?php esc_html_e('Total Images', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value"><?php echo esc_html(number_format_i18n($total_images)); ?></strong>
            </div>
            <div class="aiseo-kpi-card<?php echo $missing_count > 0 ? ' is-warn' : ' is-good'; ?>">
                <span class="aiseo-kpi-label"><?php esc_html_e('Missing Alt Text', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value"><?php echo esc_html(number_format_i18n($missing_count)); ?></strong>
            </div>
            <div class="aiseo-kpi-card is-good">
                <span class="aiseo-kpi-label"><?php esc_html_e('AI Generated', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value"><?php echo esc_html(number_format_i18n((int) $ai_generated)); ?></strong>
            </div>
        </div>

        <!-- Missing Alt Text Table -->
        <div class="aiseo-card aiseo-missing-alt-section<?php echo ($ui_mode === 'easy' && empty($images)) ? ' aiseo-easy-hide' : ''; ?>">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title aiseo-easy-hide">
                    <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
                    <?php esc_html_e('Images Missing Alt Text', 'seo-wordpress'); ?>
                </h3>
                <?php if (!empty($images)) : ?>
                    <div class="aiseo-inline-actions">
                        <?php if (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy' && !AISEO_Admin::ai_is_ready()) : ?>
                            <?php
                            $image_edit = isset($images[0]->ID) ? get_edit_post_link((int) $images[0]->ID) : '';
                            if (is_string($image_edit) && $image_edit !== '') :
                            ?>
                            <a class="button button-primary" href="<?php echo esc_url($image_edit); ?>"><?php esc_html_e('Edit this image', 'seo-wordpress'); ?></a>
                            <?php endif; ?>
                        <?php else : ?>
                        <button type="button" class="button button-primary aiseo-easy-only" id="aiseo-fill-missing-alt" data-missing="<?php echo esc_attr((string) (int) $missing_count); ?>">
                            <?php esc_html_e('Fill missing alt text', 'seo-wordpress'); ?>
                        </button>
                        <?php endif; ?>
                        <span class="selected-count aiseo-muted aiseo-easy-hide">0 <?php esc_html_e('selected', 'seo-wordpress'); ?></span>
                        <button type="button" class="button button-primary aiseo-easy-hide" id="bulk-generate-alt" disabled>
                            <?php esc_html_e('Generate Alt Text for Selected', 'seo-wordpress'); ?>
                        </button>
                    </div>
                <?php endif; ?>
            </div>
            <div class="aiseo-card-body">
                <?php if (empty($images)) : ?>
                    <div class="aiseo-empty-state<?php echo $ui_mode === 'easy' ? ' aiseo-easy-hide' : ''; ?>">
                        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                        <h3><?php esc_html_e('All images have alt text', 'seo-wordpress'); ?></h3>
                        <p><?php esc_html_e('Every image in your media library is already accessible and ready for image search.', 'seo-wordpress'); ?></p>
                    </div>
                <?php else : ?>
                    <p class="aiseo-easy-only"><?php
                        echo esc_html(sprintf(
                            /* translators: %s: number of images that still need a description. */
                            _n('%s image needs a description.', '%s images need a description.', $missing_count, 'seo-wordpress'),
                            number_format_i18n($missing_count)
                        ));
                    ?></p>
                    <div class="aiseo-table-wrap aiseo-easy-hide">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th class="aiseo-col-check aiseo-easy-hide"><input type="checkbox" id="select-all-images" aria-label="<?php esc_attr_e('Select all images', 'seo-wordpress'); ?>"></th>
                                <th class="aiseo-col-thumb"><?php esc_html_e('Image', 'seo-wordpress'); ?></th>
                                <th><?php esc_html_e('Filename', 'seo-wordpress'); ?></th>
                                <th><?php esc_html_e('Used In', 'seo-wordpress'); ?></th>
                                <th class="aiseo-col-size"><?php esc_html_e('Size', 'seo-wordpress'); ?></th>
                                <th class="aiseo-col-action"><?php esc_html_e('Actions', 'seo-wordpress'); ?></th>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($images as $image) : ?>
                            <tr data-image-id="<?php echo esc_attr($image->ID); ?>">
                                <td class="aiseo-easy-hide">
                                    <input type="checkbox" class="image-checkbox" value="<?php echo esc_attr($image->ID); ?>" aria-label="<?php echo esc_attr(basename($image->guid)); ?>">
                                </td>
                                <td>
                                    <?php if ($image->thumbnail) : ?>
                                        <img src="<?php echo esc_url($image->thumbnail); ?>" alt="" class="aiseo-img-thumb" loading="lazy">
                                    <?php endif; ?>
                                </td>
                                <td>
                                    <strong><?php echo esc_html(basename($image->guid)); ?></strong>
                                </td>
                                <td>
                                    <?php if ($image->post_parent > 0) : ?>
                                        <a href="<?php echo esc_url($image->parent_url); ?>" target="_blank" rel="noopener noreferrer">
                                            <?php echo esc_html($image->parent_title); ?>
                                        </a>
                                    <?php else : ?>
                                        <span class="aiseo-muted"><?php esc_html_e('Not attached', 'seo-wordpress'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="aiseo-num"><?php echo esc_html($image->filesize); ?></td>
                                <td>
                                    <button type="button" class="button aiseo-generate-single-alt aiseo-easy-hide" data-image-id="<?php echo esc_attr($image->ID); ?>">
                                        <?php esc_html_e('Generate Alt Text', 'seo-wordpress'); ?>
                                    </button>
                                    <span class="spinner"></span>
                                    <span class="alt-text-result"></span>
                                </td>
                            </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                    </div>
                <?php endif; ?>
            </div>
        </div>

        <!-- Progress Bar -->
        <div class="aiseo-card aiseo-progress" hidden>
            <div class="aiseo-card-body">
                <h3><?php esc_html_e('Generating Alt Text...', 'seo-wordpress'); ?></h3>
                <div class="progress-bar">
                    <div class="progress-fill" style="width:0%"></div>
                </div>
                <p class="progress-text">
                    <span class="current">0</span> / <span class="total">0</span> <?php esc_html_e('completed', 'seo-wordpress'); ?>
                </p>
                <button type="button" class="button" id="cancel-bulk"><?php esc_html_e('Cancel', 'seo-wordpress'); ?></button>
            </div>
        </div>
    </div>
</div>
<?php
}

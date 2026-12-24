<?php
/**
 * Bulk Operations Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_bulk_operations_view() {
    $public_post_types = get_post_types(array('public' => true), 'objects');
    unset($public_post_types['attachment']);

    // Accurate site-wide counts across all public non-attachment post types.
    $kpi_total = 0;
    $kpi_published = 0;
    $kpi_posts = 0;
    $kpi_pages = 0;
    $countable_statuses = array('publish', 'draft', 'pending', 'future', 'private');

    foreach ($public_post_types as $pt_slug => $pt_obj) {
        $counts_obj = wp_count_posts($pt_slug);
        if (!is_object($counts_obj)) {
            continue;
        }
        $type_sum = 0;
        foreach ($countable_statuses as $st) {
            if (isset($counts_obj->$st)) {
                $type_sum += (int) $counts_obj->$st;
            }
        }
        $kpi_total += $type_sum;
        if (isset($counts_obj->publish)) {
            $kpi_published += (int) $counts_obj->publish;
        }
        if ($pt_slug === 'post') {
            $kpi_posts = $type_sum;
        } elseif ($pt_slug === 'page') {
            $kpi_pages = $type_sum;
        }
    }

    // Initial page of 25 editable posts for the inline spreadsheet editor.
    $initial_data = array(
        'items' => array(),
        'total' => 0,
        'total_pages' => 1,
        'paged' => 1,
        'per_page' => 25,
    );
    if (class_exists('AISEO_Bulk_Edit')) {
        $bulk_editor = new AISEO_Bulk_Edit();
        $fetched = $bulk_editor->get_posts_for_editing(array(
            'paged' => 1,
            'per_page' => 25,
        ));
        if (is_array($fetched)) {
            $initial_data = wp_parse_args($fetched, $initial_data);
        }
    }

    // Detected SEO metadata counts for migration cards.
    $source_counts = array(
        'yoast' => 0,
        'rankmath' => 0,
        'aioseo' => 0,
        'seopress' => 0,
        'praison' => 0,
    );
    if ((current_user_can('manage_options') || current_user_can('aiseo_manage_settings')) && class_exists('AISEO_Import_Export')) {
        $importer = new AISEO_Import_Export();
        if (method_exists($importer, 'get_source_counts')) {
            $detected = $importer->get_source_counts(true);
            if (is_array($detected)) {
                $source_counts = wp_parse_args($detected, $source_counts);
            }
        }
    }

    $import_sources = array(
        'yoast' => array(
            'label' => __('Yoast SEO', 'seo-wordpress'),
            'desc' => __('Saved search and social text, focus keywords, canonical URLs, indexing controls and assigned primary terms.', 'seo-wordpress'),
        ),
        'rankmath' => array(
            'label' => __('Rank Math', 'seo-wordpress'),
            'desc' => __('Saved search and social text, focus keywords, canonical URLs and supported indexing controls.', 'seo-wordpress'),
        ),
        'aioseo' => array(
            'label' => __('All in One SEO', 'seo-wordpress'),
            'desc' => __('Saved search and social text, focus keywords, canonical URLs, and noindex or nofollow settings.', 'seo-wordpress'),
        ),
        'seopress' => array(
            'label' => __('SEOPress', 'seo-wordpress'),
            'desc' => __('Saved search and social text, target keywords, canonical URLs and supported indexing controls.', 'seo-wordpress'),
        ),
        'praison' => array(
            'label' => __('Legacy Praison SEO', 'seo-wordpress'),
            'desc' => __('Migrate older _praison_seo_* post metadata.', 'seo-wordpress'),
        ),
    );
    if (class_exists('AISEO_Import_Export')) {
        $import_sources += AISEO_Import_Export::additional_sources();
    }
?>

<div class="aiseo-bulk-operations">

    <!-- Accurate Site-Wide KPI Strip -->
    <div class="aiseo-kpi-grid aiseo-kpi-grid-4 aiseo-mb-20">
        <div class="aiseo-kpi-card">
            <span class="aiseo-kpi-label"><?php esc_html_e('Total Content', 'seo-wordpress'); ?></span>
            <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n($kpi_total)); ?></strong>
        </div>
        <div class="aiseo-kpi-card is-good">
            <span class="aiseo-kpi-label"><?php esc_html_e('Published', 'seo-wordpress'); ?></span>
            <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n($kpi_published)); ?></strong>
        </div>
        <div class="aiseo-kpi-card">
            <span class="aiseo-kpi-label"><?php esc_html_e('Posts', 'seo-wordpress'); ?></span>
            <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n($kpi_posts)); ?></strong>
        </div>
        <div class="aiseo-kpi-card">
            <span class="aiseo-kpi-label"><?php esc_html_e('Pages', 'seo-wordpress'); ?></span>
            <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n($kpi_pages)); ?></strong>
        </div>
    </div>

    <?php if (current_user_can('manage_options') || current_user_can('aiseo_manage_settings')) : ?>
        <p><a class="button button-secondary" href="#aiseo-migration"><?php esc_html_e('Jump to migration and backups', 'seo-wordpress'); ?></a></p>
    <?php endif; ?>

    <!-- Inline Spreadsheet Bulk SEO Editor -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Inline Bulk SEO Editor', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-editor-table" aria-hidden="true"></span>
                    <?php esc_html_e('Edit SEO Titles, Descriptions & Keywords Inline', 'seo-wordpress'); ?>
                </h3>
                <button type="button" class="button button-primary aiseo-bulk-save-sticky" id="aiseo-bulk-save-all" disabled>
                    <span class="dashicons dashicons-saved" aria-hidden="true"></span>
                    <?php esc_html_e('Save All Modified', 'seo-wordpress'); ?>
                    (<span id="aiseo-bulk-dirty-count">0</span>)
                </button>
            </div>
            <div class="aiseo-card-body">
                <!-- Filter & Search Toolbar -->
                <div class="aiseo-bulk-toolbar aiseo-bulk-filters">
                    <div class="aiseo-bulk-filter-item">
                        <label class="screen-reader-text" for="aiseo-bulk-search"><?php esc_html_e('Search posts', 'seo-wordpress'); ?></label>
                        <input type="search" id="aiseo-bulk-search" class="aiseo-inline-search" placeholder="<?php esc_attr_e('Search by title or keyword...', 'seo-wordpress'); ?>" autocomplete="off" />
                    </div>
                    <div class="aiseo-bulk-filter-item">
                        <label class="screen-reader-text" for="aiseo-bulk-post-type"><?php esc_html_e('Filter by post type', 'seo-wordpress'); ?></label>
                        <select id="aiseo-bulk-post-type">
                            <option value="all"><?php esc_html_e('All post types', 'seo-wordpress'); ?></option>
                            <?php foreach ($public_post_types as $pt_slug => $pt_obj) : ?>
                                <option value="<?php echo esc_attr($pt_slug); ?>">
                                    <?php echo esc_html(!empty($pt_obj->labels->name) ? $pt_obj->labels->name : $pt_slug); ?>
                                </option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="aiseo-bulk-filter-item">
                        <label class="screen-reader-text" for="aiseo-bulk-status"><?php esc_html_e('Filter by post status', 'seo-wordpress'); ?></label>
                        <select id="aiseo-bulk-status">
                            <option value="any"><?php esc_html_e('All statuses', 'seo-wordpress'); ?></option>
                            <option value="publish"><?php esc_html_e('Published', 'seo-wordpress'); ?></option>
                            <option value="draft"><?php esc_html_e('Draft', 'seo-wordpress'); ?></option>
                            <option value="pending"><?php esc_html_e('Pending', 'seo-wordpress'); ?></option>
                            <option value="future"><?php esc_html_e('Scheduled', 'seo-wordpress'); ?></option>
                            <option value="private"><?php esc_html_e('Private', 'seo-wordpress'); ?></option>
                        </select>
                    </div>
                    <div class="aiseo-bulk-filter-item">
                        <label class="screen-reader-text" for="aiseo-bulk-filter"><?php esc_html_e('Filter by missing metadata', 'seo-wordpress'); ?></label>
                        <select id="aiseo-bulk-filter">
                            <option value="all"><?php esc_html_e('All items', 'seo-wordpress'); ?></option>
                            <option value="missing_title"><?php esc_html_e('Missing SEO Title', 'seo-wordpress'); ?></option>
                            <option value="missing_desc"><?php esc_html_e('Missing Meta Description', 'seo-wordpress'); ?></option>
                            <option value="missing_keyword"><?php esc_html_e('Missing Focus Keyword', 'seo-wordpress'); ?></option>
                        </select>
                    </div>
                    <span class="aiseo-muted aiseo-num" id="aiseo-bulk-selected-count">0 <?php esc_html_e('selected', 'seo-wordpress'); ?></span>
                </div>

                <!-- Bulk AI Actions -->
                <div class="aiseo-button-group aiseo-mb-15">
                    <button type="button" class="button button-primary" id="aiseo-bulk-generate-titles">
                        <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Titles for Selected', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-primary" id="aiseo-bulk-generate-descriptions">
                        <span class="dashicons dashicons-edit" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Descriptions for Selected', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary" id="aiseo-bulk-analyze">
                        <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                        <?php esc_html_e('Analyze Selected Posts', 'seo-wordpress'); ?>
                    </button>
                </div>

                <!-- Bulk Progress Bar -->
                <div id="aiseo-bulk-progress" class="aiseo-hidden-block aiseo-mb-15" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Progress:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-progress-bar" role="progressbar" aria-valuenow="0" aria-valuemin="0" aria-valuemax="100">
                        <div class="aiseo-progress-fill">0%</div>
                    </div>
                    <p id="aiseo-bulk-progress-status" class="aiseo-bulk-status-text" aria-live="polite"></p>
                </div>

                <!-- Bulk AI Review Drawer -->
                <div id="aiseo-bulk-results" class="aiseo-hidden-block aiseo-mb-20" hidden>
                    <h4><?php esc_html_e('Review Generated Content:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-button-group aiseo-mb-15" id="aiseo-bulk-results-actions">
                        <button type="button" class="button" id="aiseo-select-all-results"><?php esc_html_e('Select All', 'seo-wordpress'); ?></button>
                        <button type="button" class="button" id="aiseo-clear-all-results"><?php esc_html_e('Clear All', 'seo-wordpress'); ?></button>
                        <button type="button" class="button button-primary" id="aiseo-save-approved">
                            <span class="dashicons dashicons-yes" aria-hidden="true"></span>
                            <?php esc_html_e('Save Approved Changes', 'seo-wordpress'); ?>
                        </button>
                    </div>
                    <div id="aiseo-results-list" class="aiseo-results-list"></div>
                </div>

                <!-- Spreadsheet Table -->
                <div class="aiseo-table-wrap">
                    <table class="wp-list-table widefat fixed striped aiseo-bulk-table">
                        <thead>
                            <tr>
                                <th scope="col" class="aiseo-col-check">
                                    <input type="checkbox" id="aiseo-select-all-posts" aria-label="<?php esc_attr_e('Select all visible posts', 'seo-wordpress'); ?>" />
                                </th>
                                <th scope="col" class="aiseo-col-post"><?php esc_html_e('Post', 'seo-wordpress'); ?></th>
                                <th scope="col" class="aiseo-col-title"><?php esc_html_e('SEO Title', 'seo-wordpress'); ?></th>
                                <th scope="col" class="aiseo-col-desc"><?php esc_html_e('Meta Description', 'seo-wordpress'); ?></th>
                                <th scope="col" class="aiseo-col-kw"><?php esc_html_e('Focus Keyword', 'seo-wordpress'); ?></th>
                                <th scope="col" class="aiseo-col-status"><?php esc_html_e('Status / AI', 'seo-wordpress'); ?></th>
                            </tr>
                        </thead>
                        <tbody id="aiseo-bulk-table-body">
                            <?php if (!empty($initial_data['items'])) : ?>
                                <?php foreach ($initial_data['items'] as $item) : ?>
                                    <?php
                                    $post_id = (int) $item['ID'];
                                    $post_title = $item['post_title'] !== '' ? (string) $item['post_title'] : __('(no title)', 'seo-wordpress');
                                    $meta_title = (string) $item['meta_title'];
                                    $meta_desc = (string) $item['meta_description'];
                                    $focus_kw = (string) $item['focus_keyword'];
                                    $title_len = mb_strlen($meta_title);
                                    $desc_len = mb_strlen($meta_desc);
                                    $score = $item['seo_score'];
                                    ?>
                                    <tr data-post-id="<?php echo esc_attr((string) $post_id); ?>">
                                        <td>
                                            <input type="checkbox" class="aiseo-bulk-post" value="<?php echo esc_attr((string) $post_id); ?>" aria-label="<?php echo esc_attr($post_title); ?>" />
                                        </td>
                                        <td>
                                            <strong class="aiseo-bulk-post-title">
                                                <?php if (!empty($item['edit_link'])) : ?>
                                                    <a href="<?php echo esc_url($item['edit_link']); ?>"><?php echo esc_html($post_title); ?></a>
                                                <?php else : ?>
                                                    <?php echo esc_html($post_title); ?>
                                                <?php endif; ?>
                                            </strong>
                                            <div class="aiseo-bulk-post-meta">
                                                <span class="aiseo-badge aiseo-badge-info"><?php echo esc_html($item['post_type']); ?></span>
                                                <span class="aiseo-muted"><?php echo esc_html(ucfirst($item['post_status'])); ?></span>
                                            </div>
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                class="aiseo-bulk-input aiseo-bulk-field-title"
                                                data-post-id="<?php echo esc_attr((string) $post_id); ?>"
                                                data-field="meta_title"
                                                data-original="<?php echo esc_attr($meta_title); ?>"
                                                value="<?php echo esc_attr($meta_title); ?>"
                                                placeholder="<?php echo esc_attr($post_title); ?>"
                                                aria-label="<?php echo esc_attr(sprintf(/* translators: %s: post title */ __('SEO title for %s', 'seo-wordpress'), $post_title)); ?>"
                                            />
                                            <span class="aiseo-meter-count aiseo-bulk-char-count<?php echo $title_len > 60 ? ' is-over' : ''; ?>" data-max="60"><?php echo esc_html((string) $title_len); ?>/60</span>
                                        </td>
                                        <td>
                                            <textarea
                                                rows="2"
                                                class="aiseo-bulk-input aiseo-bulk-field-description"
                                                data-post-id="<?php echo esc_attr((string) $post_id); ?>"
                                                data-field="meta_description"
                                                data-original="<?php echo esc_attr($meta_desc); ?>"
                                                placeholder="<?php esc_attr_e('Enter meta description...', 'seo-wordpress'); ?>"
                                                aria-label="<?php echo esc_attr(sprintf(/* translators: %s: post title */ __('Meta description for %s', 'seo-wordpress'), $post_title)); ?>"
                                            ><?php echo esc_textarea($meta_desc); ?></textarea>
                                            <span class="aiseo-meter-count aiseo-bulk-char-count<?php echo $desc_len > 160 ? ' is-over' : ''; ?>" data-max="160"><?php echo esc_html((string) $desc_len); ?>/160</span>
                                        </td>
                                        <td>
                                            <input
                                                type="text"
                                                class="aiseo-bulk-input aiseo-bulk-field-keyword"
                                                data-post-id="<?php echo esc_attr((string) $post_id); ?>"
                                                data-field="focus_keyword"
                                                data-original="<?php echo esc_attr($focus_kw); ?>"
                                                value="<?php echo esc_attr($focus_kw); ?>"
                                                placeholder="<?php esc_attr_e('Focus keyword...', 'seo-wordpress'); ?>"
                                                aria-label="<?php echo esc_attr(sprintf(/* translators: %s: post title */ __('Focus keyword for %s', 'seo-wordpress'), $post_title)); ?>"
                                            />
                                        </td>
                                        <td class="aiseo-bulk-row-actions">
                                            <span class="aiseo-bulk-row-status">
                                                <?php if ($score !== null) : ?>
                                                    <span class="aiseo-badge <?php echo $score >= 80 ? 'aiseo-badge-success' : ($score >= 50 ? 'aiseo-badge-warning' : 'aiseo-badge-error'); ?>">
                                                        <?php echo esc_html((string) $score); ?>/100
                                                    </span>
                                                <?php else : ?>
                                                    <span class="aiseo-muted"><?php esc_html_e('Saved', 'seo-wordpress'); ?></span>
                                                <?php endif; ?>
                                            </span>
                                            <button type="button" class="button button-small aiseo-bulk-row-ai" data-post-id="<?php echo esc_attr((string) $post_id); ?>" title="<?php esc_attr_e('Generate SEO title and description with AI', 'seo-wordpress'); ?>">
                                                <span class="dashicons dashicons-superhero-alt" aria-hidden="true"></span>
                                                <?php esc_html_e('AI Fill', 'seo-wordpress'); ?>
                                            </button>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr>
                                    <td colspan="6" class="aiseo-muted"><?php esc_html_e('No posts match the current filter.', 'seo-wordpress'); ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Pagination -->
                <div
                    id="aiseo-bulk-pagination"
                    class="aiseo-bulk-pagination aiseo-mt-15"
                    data-total="<?php echo esc_attr((string) $initial_data['total']); ?>"
                    data-total-pages="<?php echo esc_attr((string) $initial_data['total_pages']); ?>"
                    data-paged="<?php echo esc_attr((string) $initial_data['paged']); ?>"
                    data-per-page="<?php echo esc_attr((string) $initial_data['per_page']); ?>"
                >
                    <span class="aiseo-muted aiseo-num">
                        <?php
                        echo esc_html(sprintf(
                            /* translators: 1: current page, 2: total pages, 3: total matching items */
                            __('Page %1$d of %2$d (%3$s items)', 'seo-wordpress'),
                            (int) $initial_data['paged'],
                            max(1, (int) $initial_data['total_pages']),
                            number_format_i18n((int) $initial_data['total'])
                        ));
                        ?>
                    </span>
                    <?php if ((int) $initial_data['total_pages'] > 1) : ?>
                        <div class="aiseo-inline-actions">
                            <button type="button" class="button button-small aiseo-bulk-page-btn" data-page="1" disabled>&laquo; <?php esc_html_e('Prev', 'seo-wordpress'); ?></button>
                            <button type="button" class="button button-small aiseo-bulk-page-btn" data-page="2"><?php esc_html_e('Next', 'seo-wordpress'); ?> &raquo;</button>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Import / Export Section -->
    <div class="aiseo-form-section" id="aiseo-import-section">
        <h2 class="aiseo-section-title" id="aiseo-migration"><?php esc_html_e('Import / Export', 'seo-wordpress'); ?></h2>

        <?php if (current_user_can('manage_options') && AISEO_Migration_Standby::sources()) : ?>
            <?php $aiseo_standby_enabled = AISEO_Migration_Standby::active(); ?>
            <form class="aiseo-mb-20" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                <input type="hidden" name="action" value="aiseo_migration_standby" />
                <input type="hidden" name="standby" value="<?php echo $aiseo_standby_enabled ? '0' : '1'; ?>" />
                <?php wp_nonce_field('aiseo_migration_standby'); ?>
                <p><?php
                $aiseo_standby_enabled
                    ? esc_html_e('The active source SEO plugin controls overlapping public output. Praison AI SEO resumes that output when the source is deactivated.', 'seo-wordpress')
                    : esc_html_e('Enable standby to pause overlapping Praison AI SEO output while you migrate from the active source.', 'seo-wordpress');
                ?></p>
                <button type="submit" class="button button-secondary"><?php
                    $aiseo_standby_enabled ? esc_html_e('Turn off migration standby', 'seo-wordpress') : esc_html_e('Enable migration standby', 'seo-wordpress');
                ?></button>
            </form>
        <?php endif; ?>
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Import from Other SEO Plugins', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p class="aiseo-muted aiseo-mb-15"><?php esc_html_e('Preview a source to see which fields are ready to import, which are protected, and which need review.', 'seo-wordpress'); ?></p>
                <p><a href="<?php echo esc_url('https://seo.praison.ai/docs/management/migration'); ?>"><?php esc_html_e('Migration checklist and supported fields', 'seo-wordpress'); ?></a></p>
                <p>
                    <label for="aiseo-import-post-type"><?php esc_html_e('Content type', 'seo-wordpress'); ?></label>
                    <select id="aiseo-import-post-type">
                        <option value="any"><?php esc_html_e('All public content types', 'seo-wordpress'); ?></option>
                        <?php foreach (get_post_types(array('public' => true), 'objects') as $aiseo_post_type) : ?>
                            <?php if ($aiseo_post_type->name !== 'attachment') : ?>
                                <option value="<?php echo esc_attr($aiseo_post_type->name); ?>"><?php echo esc_html($aiseo_post_type->labels->singular_name); ?></option>
                            <?php endif; ?>
                        <?php endforeach; ?>
                    </select>
                </p>
                <p><label><input type="checkbox" id="aiseo-import-published" /> <?php esc_html_e('Published content only', 'seo-wordpress'); ?></label></p>


                <div class="aiseo-form-group aiseo-mb-20">
                    <label class="aiseo-switch-row" for="aiseo-import-overwrite">
                        <span class="aiseo-switch-copy">
                            <strong><?php esc_html_e('Overwrite existing AISEO data', 'seo-wordpress'); ?></strong>
                            <span><?php esc_html_e('Off by default so existing AISEO titles, descriptions, and keywords are preserved.', 'seo-wordpress'); ?></span>
                        </span>
                        <span class="aiseo-switch">
                            <input type="checkbox" id="aiseo-import-overwrite" value="1" />
                            <span class="aiseo-switch-track" aria-hidden="true"></span>
                        </span>
                    </label>
                </div>

                <?php if (current_user_can('manage_options')) : ?>
                    <fieldset class="aiseo-form-group aiseo-mb-20">
                        <legend><?php esc_html_e('Optional migration data', 'seo-wordpress'); ?></legend>
                        <label class="aiseo-switch-row" for="aiseo-import-terms">
                            <span class="aiseo-switch-copy">
                                <strong><?php esc_html_e('Taxonomy metadata', 'seo-wordpress'); ?></strong>
                                <span><?php esc_html_e('Yoast, Rank Math, All in One SEO, SEOPress, and SureRank.', 'seo-wordpress'); ?></span>
                            </span>
                            <span class="aiseo-switch">
                                <input type="checkbox" id="aiseo-import-terms" value="1" />
                                <span class="aiseo-switch-track" aria-hidden="true"></span>
                            </span>
                        </label>
                        <label class="aiseo-switch-row" for="aiseo-import-templates">
                            <span class="aiseo-switch-copy">
                                <strong><?php esc_html_e('Default title and description templates', 'seo-wordpress'); ?></strong>
                                <span><?php esc_html_e('Yoast, Rank Math, All in One SEO, and SEOPress.', 'seo-wordpress'); ?></span>
                            </span>
                            <span class="aiseo-switch">
                                <input type="checkbox" id="aiseo-import-templates" value="1" />
                                <span class="aiseo-switch-track" aria-hidden="true"></span>
                            </span>
                        </label>
                        <label class="aiseo-switch-row" for="aiseo-import-authors">
                            <span class="aiseo-switch-copy">
                                <strong><?php esc_html_e('Author SEO fields', 'seo-wordpress'); ?></strong>
                                <span><?php esc_html_e('Supported fields from Yoast SEO and Rank Math.', 'seo-wordpress'); ?></span>
                            </span>
                            <span class="aiseo-switch">
                                <input type="checkbox" id="aiseo-import-authors" value="1" />
                                <span class="aiseo-switch-track" aria-hidden="true"></span>
                            </span>
                        </label>
                        <label class="aiseo-switch-row" for="aiseo-import-settings">
                            <span class="aiseo-switch-copy">
                                <strong><?php esc_html_e('Verification and indexing settings', 'seo-wordpress'); ?></strong>
                                <span><?php esc_html_e('Copy recognized verification tokens and supported indexing rules for posts, archives and taxonomies. Review these settings before switching.', 'seo-wordpress'); ?></span>
                            </span>
                            <span class="aiseo-switch">
                                <input type="checkbox" id="aiseo-import-settings" value="1" />
                                <span class="aiseo-switch-track" aria-hidden="true"></span>
                            </span>
                        </label>
                    </fieldset>
                <?php endif; ?>

                <div class="aiseo-import-grid">
                    <?php foreach ($import_sources as $source_key => $source_info) : ?>
                        <?php $detected_count = isset($source_counts[$source_key]) ? (int) $source_counts[$source_key] : 0; ?>
                        <div class="aiseo-import-card<?php echo $detected_count > 0 ? ' is-detected' : ' is-empty'; ?>">
                            <div class="aiseo-import-card-head">
                                <strong><?php echo esc_html($source_info['label']); ?></strong>
                                <span class="aiseo-badge <?php echo $detected_count > 0 ? 'aiseo-badge-success' : 'aiseo-badge-info'; ?>">
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: %s: formatted count of posts */
                                        _n('%s post', '%s posts', $detected_count, 'seo-wordpress'),
                                        number_format_i18n($detected_count)
                                    ));
                                    ?>
                                </span>
                            </div>
                            <p class="aiseo-muted"><?php echo esc_html($source_info['desc']); ?></p>
                            <button type="button" class="button <?php echo $detected_count > 0 ? 'button-primary' : 'button-secondary'; ?> aiseo-import-btn" data-source="<?php echo esc_attr($source_key); ?>">
                                <span class="dashicons dashicons-download" aria-hidden="true"></span>
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: %s: plugin name */
                                    $source_key === 'praison' ? __('Import from %s', 'seo-wordpress') : __('Preview import from %s', 'seo-wordpress'),
                                    $source_info['label']
                                ));
                                ?>
                            </button>
                        </div>
                    <?php endforeach; ?>
                </div>

                <div id="aiseo-import-result" class="aiseo-result-box aiseo-hidden-block aiseo-mt-20" aria-live="polite" tabindex="-1" hidden>
                    <h4><?php esc_html_e('Migration report', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content"></div>
                </div>

                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI command', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo import metadata yoast --dry-run --user=&lt;administrator&gt;</code>
                </details>
            </div>
        </div>

        <div class="aiseo-dashboard-split">
            <!-- Restore / Import AISEO JSON -->
            <div class="aiseo-card">
                <div class="aiseo-card-header">
                    <h3 class="aiseo-card-title"><?php esc_html_e('Restore / Import AISEO JSON', 'seo-wordpress'); ?></h3>
                </div>
                <div class="aiseo-card-body">
                    <p class="aiseo-muted"><?php esc_html_e('Upload a JSON backup exported from Praison AI SEO to restore post metadata.', 'seo-wordpress'); ?></p>
                    <form id="aiseo-import-json-form" enctype="multipart/form-data">
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-import-json-file"><?php esc_html_e('AISEO JSON Backup File', 'seo-wordpress'); ?></label>
                            <input type="file" id="aiseo-import-json-file" name="import_file" accept=".json,application/json" required />
                        </div>
                        <p><label><input type="checkbox" id="aiseo-restore-overwrite" /> <?php esc_html_e('Replace existing values with backup values', 'seo-wordpress'); ?></label></p>
                        <details class="aiseo-cli-hint">
                            <summary><?php esc_html_e('How backups restore indexing rules', 'seo-wordpress'); ?></summary>
                            <p><?php esc_html_e('New backups save rules set on each post. With replacement selected, a post that inherited its rules at backup time will use the current site policy again. Older backups may contain inherited noindex values as if they were set on the post. Check important posts on a staging site before restoring an older file.', 'seo-wordpress'); ?></p>
                        </details>
                        <button type="submit" class="button button-secondary">
                            <span class="dashicons dashicons-database-import" aria-hidden="true"></span>
                            <?php esc_html_e('Check JSON Backup', 'seo-wordpress'); ?>
                        </button>
                    </form>
                    <div id="aiseo-restore-result" class="aiseo-mt-20" aria-live="polite"></div>
                </div>
            </div>

            <!-- Export Data -->
            <div class="aiseo-card">
                <div class="aiseo-card-header">
                    <h3 class="aiseo-card-title"><?php esc_html_e('Export SEO Data', 'seo-wordpress'); ?></h3>
                </div>
                <div class="aiseo-card-body">
                    <p class="aiseo-muted"><?php esc_html_e('Download post metadata as JSON for restore, or use CSV to review the current indexing rules in a spreadsheet.', 'seo-wordpress'); ?></p>
                    <div class="aiseo-button-group">
                        <button type="button" class="button button-secondary aiseo-export-btn" data-format="json">
                            <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                            <?php esc_html_e('Export to JSON', 'seo-wordpress'); ?>
                        </button>
                        <button type="button" class="button button-secondary aiseo-export-btn" data-format="json" id="aiseo-export-stream" hidden>
                            <span class="dashicons dashicons-download" aria-hidden="true"></span>
                            <?php esc_html_e('Save Large JSON Backup', 'seo-wordpress'); ?>
                        </button>
                        <button type="button" class="button button-secondary aiseo-export-btn" data-format="csv">
                            <span class="dashicons dashicons-upload" aria-hidden="true"></span>
                            <?php esc_html_e('Export to CSV', 'seo-wordpress'); ?>
                        </button>
                    </div>
                    <div id="aiseo-export-result" class="aiseo-mt-20" aria-live="polite"></div>
                    <details class="aiseo-cli-hint">
                        <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                        <code>wp aiseo export json --user=&lt;administrator&gt; &gt; export.json</code><br>
                        <code>wp aiseo export csv --user=&lt;administrator&gt; &gt; export.csv</code>
                    </details>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
}
aiseo_render_bulk_operations_view();

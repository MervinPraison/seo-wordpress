<?php
/**
 * Technical SEO Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_technical_seo_view() {
?>

<div class="aiseo-technical-seo">

    <!-- Redirects Manager -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Redirects Manager', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Create New Redirect', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <form id="aiseo-redirect-form">
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_from_url"><?php esc_html_e('From URL', 'seo-wordpress'); ?></label>
                        <input type="text" id="aiseo_from_url" name="from_url" class="large-text" placeholder="/old-page" required>
                    </div>
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_to_url"><?php esc_html_e('To URL', 'seo-wordpress'); ?></label>
                        <input type="text" id="aiseo_to_url" name="to_url" class="large-text" placeholder="/new-page">
                    </div>
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_redirect_type"><?php esc_html_e('Type', 'seo-wordpress'); ?></label>
                        <select id="aiseo_redirect_type" name="redirect_type" class="regular-text">
                            <option value="301"><?php esc_html_e('301 (Permanent)', 'seo-wordpress'); ?></option>
                            <option value="302"><?php esc_html_e('302 (Temporary)', 'seo-wordpress'); ?></option>
                            <option value="307"><?php esc_html_e('307 (Temporary Redirect)', 'seo-wordpress'); ?></option>
                            <option value="308"><?php esc_html_e('308 (Permanent Redirect)', 'seo-wordpress'); ?></option>
                            <option value="410"><?php esc_html_e('410 (Gone)', 'seo-wordpress'); ?></option>
                        </select>
                    </div>
                    <div class="aiseo-form-group">
                        <label class="aiseo-switch-row" for="aiseo_is_regex">
                            <span class="aiseo-switch-copy">
                                <strong><?php esc_html_e('From URL is a regular expression', 'seo-wordpress'); ?></strong>
                                <span><?php esc_html_e('Match dynamic URL patterns using regex syntax.', 'seo-wordpress'); ?></span>
                            </span>
                            <span class="aiseo-switch">
                                <input type="checkbox" name="is_regex" id="aiseo_is_regex" value="1" />
                                <span class="aiseo-switch-track" aria-hidden="true"></span>
                            </span>
                        </label>
                    </div>
                    <button type="submit" class="button button-primary">
                        <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                        <?php esc_html_e('Add Redirect', 'seo-wordpress'); ?>
                    </button>
                </form>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo redirects create /old-page /new-page --type=301</code><br>
                    <code>wp aiseo redirects list</code>
                </details>
            </div>
        </div>

        <?php
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice displayed after nonce-verified import.
        if (isset($_GET['aiseo_redirects'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice parameter.
            $redirect_notice = sanitize_key(wp_unslash($_GET['aiseo_redirects']));
            if (in_array($redirect_notice, array('imported', 'partial'), true)) {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only imported row count for status notice.
                $imported_count = isset($_GET['aiseo_imported']) ? absint($_GET['aiseo_imported']) : 0;
                $import_issues = $redirect_notice === 'partial' ? get_transient('aiseo_redirect_import_' . get_current_user_id()) : false;
                echo '<div class="notice ' . esc_attr($redirect_notice === 'partial' ? 'notice-warning' : 'notice-success') . ' is-dismissible"><p>' . esc_html(sprintf(
                    /* translators: %d: number of redirects imported */
                    _n('%d redirect imported.', '%d redirects imported.', $imported_count, 'seo-wordpress'),
                    $imported_count
                )) . '</p>';
                if ($import_issues) {
                    echo '<details><summary>' . esc_html(sprintf(
                        /* translators: %d: number of redirect rules that were skipped. */
                        _n('%d rule skipped', '%d rules skipped', $import_issues['count'], 'seo-wordpress'),
                        $import_issues['count']
                    )) . '</summary><ul>';
                    foreach ($import_issues['sample'] as $issue) {
                        echo '<li>' . esc_html($issue) . '</li>';
                    }
                    echo '</ul></details>';
                }
                echo '</div>';
            } elseif ($redirect_notice === 'missing') {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Choose a CSV or Redirection JSON file to import.', 'seo-wordpress') . '</p></div>';
            } elseif ($redirect_notice === 'too_large') {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The import file is larger than 512 KB.', 'seo-wordpress') . '</p></div>';
            }
        }
        ?>
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Import and export redirects', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p class="description"><?php esc_html_e('Columns: Source URL, Target URL, Type. Type may be 301, 302, 307, 308, or 410.', 'seo-wordpress'); ?></p>
                <p>
                    <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiseo_export_redirects'), 'aiseo_export_redirects')); ?>">
                        <?php esc_html_e('Export redirects', 'seo-wordpress'); ?>
                    </a>
                </p>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" enctype="multipart/form-data">
                    <?php wp_nonce_field('aiseo_import_redirects'); ?>
                    <input type="hidden" name="action" value="aiseo_import_redirects" />
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_redirects_csv"><?php esc_html_e('CSV or Redirection JSON', 'seo-wordpress'); ?></label>
                        <input type="file" name="aiseo_redirects_csv" id="aiseo_redirects_csv" accept=".csv,.json,text/csv,application/json" required />
                    </div>
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_redirect_format"><?php esc_html_e('File format', 'seo-wordpress'); ?></label>
                        <select name="aiseo_redirect_format" id="aiseo_redirect_format">
                            <option value="auto"><?php esc_html_e('Detect automatically', 'seo-wordpress'); ?></option>
                            <option value="seopress"><?php esc_html_e('SEOPress CSV', 'seo-wordpress'); ?></option>
                        </select>
                    </div>
                    <button type="submit" class="button"><?php esc_html_e('Import redirects', 'seo-wordpress'); ?></button>
                </form>
            </div>
        </div>

        <?php if (current_user_can('manage_options') || current_user_can('aiseo_manage_settings')) : ?>
            <?php $native_redirect_report = get_transient('aiseo_native_redirect_report_' . get_current_user_id()); ?>
            <div class="aiseo-card" id="aiseo-native-redirects">
                <div class="aiseo-card-header">
                    <h3 class="aiseo-card-title"><?php esc_html_e('Migrate redirects from a plugin', 'seo-wordpress'); ?></h3>
                </div>
                <div class="aiseo-card-body">
                    <p><?php esc_html_e('Read saved Yoast SEO Premium or Redirection rules directly from this site. Preview each batch and review skipped rules before switching plugins.', 'seo-wordpress'); ?></p>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                        <?php wp_nonce_field('aiseo_migrate_redirects'); ?>
                        <input type="hidden" name="action" value="aiseo_migrate_redirects" />
                        <label for="aiseo_redirect_source"><?php esc_html_e('Source plugin', 'seo-wordpress'); ?></label>
                        <select name="aiseo_redirect_source" id="aiseo_redirect_source">
                            <option value="yoast" <?php selected($native_redirect_report['source'] ?? '', 'yoast'); ?>><?php esc_html_e('Yoast SEO Premium', 'seo-wordpress'); ?></option>
                            <option value="redirection" <?php selected($native_redirect_report['source'] ?? '', 'redirection'); ?>><?php esc_html_e('Redirection', 'seo-wordpress'); ?></option>
                        </select>
                        <button type="submit" class="button" name="aiseo_migrate_mode" value="preview"><?php esc_html_e('Preview first batch', 'seo-wordpress'); ?></button>
                        <?php if (!empty($native_redirect_report['error'])) : ?>
                            <p role="alert"><?php echo esc_html($native_redirect_report['error']); ?></p>
                            <?php if (!empty($native_redirect_report['source'])) : ?>
                                <button type="submit" class="button" name="aiseo_migrate_mode" value="retry"><?php esc_html_e('Preview this batch again', 'seo-wordpress'); ?></button>
                            <?php endif; ?>
                        <?php elseif (is_array($native_redirect_report)) : ?>
                            <p role="status">
                                <?php
                                printf(
                                    /* translators: 1: ready, 2: imported, 3: preserved, 4: review, 5: failed. */
                                    esc_html__('Ready: %1$d. Imported: %2$d. Preserved: %3$d. Review: %4$d. Failed: %5$d.', 'seo-wordpress'),
                                    (int) $native_redirect_report['ready'],
                                    (int) $native_redirect_report['imported'],
                                    (int) $native_redirect_report['preserved'],
                                    (int) $native_redirect_report['review'],
                                    (int) $native_redirect_report['failed']
                                );
                                ?>
                            </p>
                            <?php if ($native_redirect_report['rows']) : ?>
                                <details <?php if ($native_redirect_report['review'] || $native_redirect_report['failed']) { echo 'open'; } ?>>
                                    <summary><?php esc_html_e('Batch results', 'seo-wordpress'); ?></summary>
                                    <ul>
                                        <?php foreach ($native_redirect_report['rows'] as $native_rule) : ?>
                                            <li>
                                                <code><?php echo esc_html($native_rule['source'] ?: $native_rule['record']); ?></code>
                                                <?php if ($native_rule['target'] !== '') : ?>
                                                    &rarr; <code><?php echo esc_html($native_rule['target']); ?></code>
                                                <?php endif; ?>
                                                <?php if ($native_rule['code'] !== '') : ?>
                                                    (<?php echo esc_html($native_rule['code']); ?>)
                                                <?php endif; ?>
                                                <?php echo esc_html($native_rule['message']); ?>
                                            </li>
                                        <?php endforeach; ?>
                                    </ul>
                                </details>
                            <?php endif; ?>
                            <?php if ($native_redirect_report['preview'] && $native_redirect_report['ready'] > 0) : ?>
                                <input type="hidden" name="aiseo_redirect_preview" value="<?php echo esc_attr($native_redirect_report['fingerprint']); ?>" />
                                <button type="submit" class="button button-primary" name="aiseo_migrate_mode" value="apply"><?php esc_html_e('Apply this batch', 'seo-wordpress'); ?></button>
                            <?php endif; ?>
                            <?php if ($native_redirect_report['failed']) : ?>
                                <button type="submit" class="button" name="aiseo_migrate_mode" value="retry"><?php esc_html_e('Preview this batch again', 'seo-wordpress'); ?></button>
                            <?php elseif ($native_redirect_report['next_cursor'] !== null) : ?>
                                <button type="submit" class="button" name="aiseo_migrate_mode" value="next"><?php esc_html_e('Preview next batch', 'seo-wordpress'); ?></button>
                            <?php endif; ?>
                        <?php endif; ?>
                    </form>
                </div>
            </div>
        <?php endif; ?>

        <!-- Existing Redirects List -->
        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title">
                    <?php esc_html_e('Existing Redirects', 'seo-wordpress'); ?>
                </h3>
                <button type="button" class="button button-small" id="aiseo-refresh-redirects">
                    <span class="dashicons dashicons-update" aria-hidden="true"></span>
                    <?php esc_html_e('Refresh', 'seo-wordpress'); ?>
                </button>
            </div>
            <div class="aiseo-card-body">
                <div id="aiseo-redirects-list" aria-live="polite">
                    <p><?php esc_html_e('Loading redirects...', 'seo-wordpress'); ?></p>
                </div>
            </div>
        </div>
    </div>

    <!-- XML Sitemap -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('XML Sitemap', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Sitemap Settings', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Your sitemap is automatically generated at:', 'seo-wordpress'); ?></p>
                <p><a href="<?php echo esc_url(home_url('/sitemap_index.xml')); ?>" target="_blank" rel="noopener noreferrer">
                    <?php echo esc_url(home_url('/sitemap_index.xml')); ?>
                </a></p>
                <p class="description"><?php esc_html_e('/sitemap.xml also works as an alias.', 'seo-wordpress'); ?></p>

                <div class="aiseo-stat-grid aiseo-mt-20">
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('Auto-generated', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('Cache up to 12 hours', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('Selected post types', 'seo-wordpress'); ?></div>
                    </div>
                </div>

                <div class="aiseo-mt-20">
                    <button type="button" class="button button-secondary" id="aiseo-regenerate-sitemap">
                        <span class="dashicons dashicons-update" aria-hidden="true"></span>
                        <?php esc_html_e('Regenerate Sitemap', 'seo-wordpress'); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>

    <!-- Image SEO Shortcut -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Image SEO', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
                    <?php esc_html_e('Image Alt Text & Media Library Audit', 'seo-wordpress'); ?>
                </h3>
                <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-image-seo')); ?>" class="button button-primary">
                    <span class="dashicons dashicons-images-alt2" aria-hidden="true"></span>
                    <?php esc_html_e('Open Image SEO', 'seo-wordpress'); ?>
                </a>
            </div>
            <div class="aiseo-card-body">
                <p class="aiseo-muted"><?php esc_html_e('Audit missing alt text across your media library and generate AI-powered alt text individually or in bulk from the dedicated Image SEO workspace.', 'seo-wordpress'); ?></p>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo image generate-alt --all</code><br>
                    <code>wp aiseo image missing-alt</code>
                </details>
            </div>
        </div>
    </div>

    <!-- Canonical URLs -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Canonical URLs', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Canonical URLs are automatically added to all posts and pages to prevent duplicate content issues.', 'seo-wordpress'); ?></p>
                <div class="aiseo-alert aiseo-alert-success aiseo-mt-20">
                    <strong><?php esc_html_e('Status:', 'seo-wordpress'); ?></strong> <?php esc_html_e('Enabled and working automatically', 'seo-wordpress'); ?>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
}
aiseo_render_technical_seo_view();

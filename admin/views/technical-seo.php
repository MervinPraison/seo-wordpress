<?php
/**
 * Technical SEO Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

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
                            <option value="301">301 (Permanent)</option>
                            <option value="302">302 (Temporary)</option>
                            <option value="307">307 (Temporary Redirect)</option>
                            <option value="308">308 (Permanent Redirect)</option>
                            <option value="410">410 (Gone)</option>
                        </select>
                    </div>
                    <div class="aiseo-form-group">
                        <label>
                            <input type="checkbox" name="is_regex" id="aiseo_is_regex" value="1" />
                            <?php esc_html_e('From URL is a regular expression', 'seo-wordpress'); ?>
                        </label>
                    </div>
                    <button type="submit" class="button button-primary">
                        <span class="dashicons dashicons-plus"></span>
                        <?php esc_html_e('Add Redirect', 'seo-wordpress'); ?>
                    </button>
                </form>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo redirects add /old-page /new-page --type=301</code><br>
                    <code>wp aiseo redirects list</code>
                </details>
            </div>
        </div>

        <?php
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice displayed after nonce-verified import.
        if (isset($_GET['aiseo_redirects'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice parameter.
            $redirect_notice = sanitize_key(wp_unslash($_GET['aiseo_redirects']));
            if ($redirect_notice === 'imported') {
                // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only imported row count for status notice.
                $imported_count = isset($_GET['aiseo_imported']) ? absint($_GET['aiseo_imported']) : 0;
                echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(
                    /* translators: %d: number of redirects imported */
                    _n('%d redirect imported.', '%d redirects imported.', $imported_count, 'seo-wordpress'),
                    $imported_count
                )) . '</p></div>';
            } elseif ($redirect_notice === 'missing') {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('Choose a CSV file to import.', 'seo-wordpress') . '</p></div>';
            } elseif ($redirect_notice === 'too_large') {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The CSV file is larger than 512 KB.', 'seo-wordpress') . '</p></div>';
            } elseif ($redirect_notice === 'redirection_missing') {
                echo '<div class="notice notice-error is-dismissible"><p>' . esc_html__('The Redirection plugin has no saved redirects to import.', 'seo-wordpress') . '</p></div>';
            }
        }
        ?>
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('CSV import and export', 'seo-wordpress'); ?></h3>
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
                        <label class="aiseo-form-label" for="aiseo_redirects_csv"><?php esc_html_e('Import CSV', 'seo-wordpress'); ?></label>
                        <input type="file" name="aiseo_redirects_csv" id="aiseo_redirects_csv" accept=".csv,text/csv" />
                    </div>
                    <button type="submit" class="button"><?php esc_html_e('Import redirects', 'seo-wordpress'); ?></button>
                </form>
                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                    <?php wp_nonce_field('aiseo_import_redirection'); ?>
                    <input type="hidden" name="action" value="aiseo_import_redirection" />
                    <p class="description"><?php esc_html_e('If the Redirection plugin is installed, this copies its enabled 301, 302, 307, 308, and 410 rules. Rules you already have are left as they are.', 'seo-wordpress'); ?></p>
                    <button type="submit" class="button"><?php esc_html_e('Import from Redirection', 'seo-wordpress'); ?></button>
                </form>
            </div>
        </div>
        
        <!-- Existing Redirects List -->
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title">
                    <?php esc_html_e('Existing Redirects', 'seo-wordpress'); ?>
                    <button type="button" class="button button-small" id="aiseo-refresh-redirects" style="margin-left: 10px;">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e('Refresh', 'seo-wordpress'); ?>
                    </button>
                </h3>
            </div>
            <div class="aiseo-card-body">
                <div id="aiseo-redirects-list">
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
                        <div class="aiseo-stat-label"><?php esc_html_e('Cached 24hrs', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('All post types', 'seo-wordpress'); ?></div>
                    </div>
                </div>
                
                <div class="aiseo-mt-20">
                    <button type="button" class="button button-secondary" id="aiseo-regenerate-sitemap">
                        <span class="dashicons dashicons-update"></span>
                        <?php esc_html_e('Regenerate Sitemap', 'seo-wordpress'); ?>
                    </button>
                </div>
            </div>
        </div>
    </div>
    
    <!-- Image SEO -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Image SEO', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Bulk Alt Text Generation', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Generate AI-powered alt text for all images:', 'seo-wordpress'); ?></p>
                <div class="aiseo-button-group">
                    <button type="button" class="button button-primary" id="aiseo-generate-all-alt">
                        <span class="dashicons dashicons-images-alt2"></span>
                        <?php esc_html_e('Generate Alt Text for All Images', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary" id="aiseo-find-missing-alt">
                        <span class="dashicons dashicons-search"></span>
                        <?php esc_html_e('Find Images Missing Alt Text', 'seo-wordpress'); ?>
                    </button>
                </div>
                <div id="aiseo-image-results" style="margin-top:20px;"></div>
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

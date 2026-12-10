<?php
/**
 * Advanced Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_advanced_view() {

if (isset($_POST['aiseo_cpt_form']) && current_user_can('aiseo_manage_settings') && check_admin_referer('aiseo_cpt_settings')) {
    $allowed = get_post_types(array('public' => true), 'names');
    unset($allowed['attachment']);
    $saved_types = array();
    $posted_types = isset($_POST['aiseo_cpt']) && is_array($_POST['aiseo_cpt'])
        ? array_map('sanitize_key', wp_unslash($_POST['aiseo_cpt']))
        : array();
    foreach ($posted_types as $posted_type) {
        if (isset($allowed[$posted_type])) {
            $saved_types[] = $posted_type;
        }
    }
    update_option('aiseo_sitemap_post_types', $saved_types);
    update_option('aiseo_enabled_post_types', $saved_types);

    $allowed_taxes = get_taxonomies(array('public' => true, 'publicly_queryable' => true), 'names');
    unset($allowed_taxes['post_format']);
    $saved_taxes = array();
    $posted_taxes = isset($_POST['aiseo_sitemap_taxonomies']) && is_array($_POST['aiseo_sitemap_taxonomies'])
        ? array_map('sanitize_key', wp_unslash($_POST['aiseo_sitemap_taxonomies']))
        : array();
    foreach ($posted_taxes as $posted_tax) {
        if (isset($allowed_taxes[$posted_tax])) {
            $saved_taxes[] = $posted_tax;
        }
    }
    update_option('aiseo_sitemap_taxonomies', $saved_taxes);
    echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Sitemap inclusion settings saved.', 'seo-wordpress') . '</p></div>';
}

$post_types = get_post_types(array('public' => true), 'objects');
unset($post_types['attachment']);
$enabled_types = get_option('aiseo_sitemap_post_types', null);
if (!is_array($enabled_types)) {
    $enabled_types = array_keys($post_types);
}
$taxonomy_objects = get_taxonomies(array('public' => true, 'publicly_queryable' => true), 'objects');
unset($taxonomy_objects['post_format']);
$enabled_taxes = get_option('aiseo_sitemap_taxonomies', null);
if (!is_array($enabled_taxes)) {
    $enabled_taxes = array_keys($taxonomy_objects);
}
?>

<div class="aiseo-advanced">

    <!-- Custom Post Types -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Custom Post Types', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Enable SEO for Custom Post Types', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Select which post types appear in the XML sitemap and get the SEO metabox:', 'seo-wordpress'); ?></p>
                <form method="post">
                    <?php wp_nonce_field('aiseo_cpt_settings'); ?>
                    <input type="hidden" name="aiseo_cpt_form" value="1" />
                    <div class="aiseo-wizard-toggles">
                        <?php foreach ($post_types as $post_type) : ?>
                            <?php $pt_id = 'aiseo-cpt-' . sanitize_key($post_type->name); ?>
                            <label class="aiseo-switch-row" for="<?php echo esc_attr($pt_id); ?>">
                                <span class="aiseo-switch-copy">
                                    <strong><?php echo esc_html($post_type->label); ?></strong>
                                    <span><?php echo esc_html($post_type->name); ?></span>
                                </span>
                                <span class="aiseo-switch">
                                    <input type="checkbox" id="<?php echo esc_attr($pt_id); ?>" name="aiseo_cpt[]" value="<?php echo esc_attr($post_type->name); ?>" <?php checked(in_array($post_type->name, $enabled_types, true)); ?> />
                                    <span class="aiseo-switch-track" aria-hidden="true"></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <h4 class="aiseo-mt-20"><?php esc_html_e('Taxonomies in the XML sitemap', 'seo-wordpress'); ?></h4>
                    <p class="aiseo-muted"><?php esc_html_e('Toggle off a taxonomy to omit its archive URLs from the sitemap. Noindex settings still take priority.', 'seo-wordpress'); ?></p>
                    <div class="aiseo-wizard-toggles">
                        <?php foreach ($taxonomy_objects as $taxonomy) : ?>
                            <?php $tax_id = 'aiseo-tax-' . sanitize_key($taxonomy->name); ?>
                            <label class="aiseo-switch-row" for="<?php echo esc_attr($tax_id); ?>">
                                <span class="aiseo-switch-copy">
                                    <strong><?php echo esc_html($taxonomy->label); ?></strong>
                                    <span><?php echo esc_html($taxonomy->name); ?></span>
                                </span>
                                <span class="aiseo-switch">
                                    <input type="checkbox" id="<?php echo esc_attr($tax_id); ?>" name="aiseo_sitemap_taxonomies[]" value="<?php echo esc_attr($taxonomy->name); ?>" <?php checked(in_array($taxonomy->name, $enabled_taxes, true)); ?> />
                                    <span class="aiseo-switch-track" aria-hidden="true"></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <button type="submit" class="button button-primary aiseo-mt-20">
                        <?php esc_html_e('Save sitemap inclusion', 'seo-wordpress'); ?>
                    </button>
                </form>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo cpt list</code><br>
                    <code>wp aiseo cpt generate --post-type=product --all</code>
                </details>
            </div>
        </div>
    </div>

    <!-- Multilingual Support -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Multilingual SEO', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Multilingual Plugin Support', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('AISEO automatically detects and supports:', 'seo-wordpress'); ?></p>
                <div class="aiseo-stat-grid">
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('WPML', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('Polylang', 'seo-wordpress'); ?></div>
                    </div>
                    <div class="aiseo-stat-item">
                        <div class="aiseo-stat-label"><?php esc_html_e('TranslatePress', 'seo-wordpress'); ?></div>
                    </div>
                </div>
                <ul class="aiseo-list-compact aiseo-mt-20">
                    <li><?php esc_html_e('Automatic language detection', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Per-language meta tags', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Hreflang tag generation', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Hreflang on posts, pages, and translated archives', 'seo-wordpress'); ?></li>
                </ul>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo multilingual status</code><br>
                    <code>wp aiseo multilingual sync</code>
                </details>
            </div>
        </div>
    </div>

    <!-- Unified Reports -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Unified Reports', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Generate SEO Reports', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Generate comprehensive SEO reports combining:', 'seo-wordpress'); ?></p>
                <ul class="aiseo-bullet-list">
                    <li><?php esc_html_e('Content analysis results', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Readability scores', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Advanced SEO factors', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Historical data', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Recommendations', 'seo-wordpress'); ?></li>
                </ul>
                <div class="aiseo-button-group aiseo-mt-20">
                    <button type="button" class="button button-primary" id="aiseo-generate-report">
                        <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                        <?php esc_html_e('Generate Full Report', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary" id="aiseo-download-pdf">
                        <span class="dashicons dashicons-download" aria-hidden="true"></span>
                        <?php esc_html_e('Export Report (HTML)', 'seo-wordpress'); ?>
                    </button>
                </div>
                <p class="aiseo-muted aiseo-note-inline aiseo-mt-10">
                    <span class="dashicons dashicons-info" aria-hidden="true"></span>
                    <?php esc_html_e('Note: HTML export is available. For PDF export, use WP-CLI:', 'seo-wordpress'); ?> <code>wp aiseo report export report.pdf</code>
                </p>
                <div id="aiseo-report-results" class="aiseo-mt-20" aria-live="polite"></div>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo report generate --format=json</code><br>
                    <code>wp aiseo report export report.pdf</code>
                </details>
            </div>
        </div>
    </div>

    <!-- Keyword Research -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Keyword Research', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Research Keywords', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('AI-powered keyword research and suggestions:', 'seo-wordpress'); ?></p>
                <ul class="aiseo-bullet-list">
                    <li><?php esc_html_e('Keyword suggestions from your AI provider', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Search volume when a data provider is connected', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Difficulty scores', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Related keywords', 'seo-wordpress'); ?></li>
                    <li><?php esc_html_e('Long-tail variations', 'seo-wordpress'); ?></li>
                </ul>
                <div class="aiseo-form-group aiseo-mt-20">
                    <label class="aiseo-form-label" for="aiseo-keyword-input"><?php esc_html_e('Seed Keyword', 'seo-wordpress'); ?></label>
                    <input type="text" id="aiseo-keyword-input" class="large-text" placeholder="<?php esc_attr_e('Enter a keyword...', 'seo-wordpress'); ?>">
                    <div class="aiseo-mt-10">
                        <button type="button" class="button button-primary" id="aiseo-research-keyword">
                            <span class="dashicons dashicons-search" aria-hidden="true"></span>
                            <?php esc_html_e('Research Keyword', 'seo-wordpress'); ?>
                        </button>
                    </div>
                </div>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo keyword research "wordpress seo"</code><br>
                    <code>wp aiseo keyword suggestions "content marketing"</code>
                </details>
                <div class="aiseo-alert aiseo-alert-info aiseo-mt-20">
                    <?php esc_html_e('Note: Requires third-party API integration for volume/difficulty data', 'seo-wordpress'); ?>
                </div>
            </div>
        </div>
    </div>

    <!-- Role Manager -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Role manager', 'seo-wordpress'); ?></h2>
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Who can change AISEO settings', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Administrators always have access. Grant other roles access to AISEO settings, redirects, and SEO tools.', 'seo-wordpress'); ?></p>
                <?php
                settings_errors('aiseo_roles');
                $aiseo_roles = class_exists('AISEO_Roles') ? new AISEO_Roles() : null;
                $wp_roles = wp_roles();
                ?>
                <?php if (current_user_can('manage_options')) : ?>
                    <?php if ($aiseo_roles && $wp_roles) : ?>
                        <?php $role_caps = $aiseo_roles->capabilities(); ?>
                        <form method="post">
                            <?php wp_nonce_field('aiseo_roles_settings'); ?>
                            <div class="aiseo-table-wrap">
                                <table class="widefat striped">
                                    <thead>
                                        <tr>
                                            <th scope="col"><?php esc_html_e('Role', 'seo-wordpress'); ?></th>
                                            <?php foreach ($role_caps as $cap_label) : ?>
                                                <th scope="col"><?php echo esc_html($cap_label); ?></th>
                                            <?php endforeach; ?>
                                        </tr>
                                    </thead>
                                    <tbody>
                                        <?php foreach ($wp_roles->role_objects as $role_key => $role) : ?>
                                            <?php $role_name = isset($wp_roles->role_names[$role_key]) ? translate_user_role($wp_roles->role_names[$role_key]) : $role_key; ?>
                                            <tr>
                                                <th scope="row"><?php echo esc_html($role_name); ?></th>
                                                <?php foreach ($role_caps as $cap => $cap_label) : ?>
                                                    <?php
                                                    $cb_aria = sprintf(
                                                        /* translators: 1: WordPress user role name, 2: capability label */
                                                        __('Allow %1$s to %2$s', 'seo-wordpress'),
                                                        $role_name,
                                                        $cap_label
                                                    );
                                                    ?>
                                                    <td>
                                                        <?php if ($role_key === 'administrator') : ?>
                                                            <input type="checkbox" checked disabled aria-label="<?php echo esc_attr($cb_aria); ?>" />
                                                        <?php else : ?>
                                                            <input type="checkbox" name="<?php echo esc_attr('aiseo_role_caps[' . $role_key . '][]'); ?>" value="<?php echo esc_attr($cap); ?>" <?php checked($role->has_cap($cap)); ?> aria-label="<?php echo esc_attr($cb_aria); ?>" />
                                                        <?php endif; ?>
                                                    </td>
                                                <?php endforeach; ?>
                                            </tr>
                                        <?php endforeach; ?>
                                    </tbody>
                                </table>
                            </div>
                            <p>
                                <button type="submit" name="aiseo_roles_submit" class="button button-primary aiseo-mt-20"><?php esc_html_e('Save role access', 'seo-wordpress'); ?></button>
                            </p>
                        </form>
                    <?php endif; ?>
                <?php else : ?>
                    <div class="notice notice-info inline">
                        <p><?php esc_html_e('Only Site Administrators can edit role permissions.', 'seo-wordpress'); ?></p>
                    </div>
                <?php endif; ?>
            </div>
        </div>
    </div>

    <!-- Content Briefs -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Content Briefs', 'seo-wordpress'); ?></h2>

        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('AI Content Briefs', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Generate detailed content briefs with AI including target keywords, word count, structure, and key topics.', 'seo-wordpress'); ?></p>

                <form id="aiseo-brief-form" class="aiseo-form aiseo-mt-20">
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo-brief-topic">
                            <?php esc_html_e('Topic or Subject', 'seo-wordpress'); ?>
                            <span class="required">*</span>
                        </label>
                        <input type="text" id="aiseo-brief-topic" name="topic" class="regular-text" placeholder="<?php esc_attr_e('e.g., WordPress SEO Best Practices', 'seo-wordpress'); ?>" required>
                        <span class="aiseo-form-description"><?php esc_html_e('Enter the main topic for your content brief', 'seo-wordpress'); ?></span>
                    </div>

                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo-brief-keyword"><?php esc_html_e('Target Keyword (Optional)', 'seo-wordpress'); ?></label>
                        <input type="text" id="aiseo-brief-keyword" name="keyword" class="regular-text" placeholder="<?php esc_attr_e('e.g., wordpress seo', 'seo-wordpress'); ?>">
                        <span class="aiseo-form-description"><?php esc_html_e('Primary keyword to optimize for', 'seo-wordpress'); ?></span>
                    </div>

                    <div class="aiseo-button-group">
                        <button type="submit" class="button button-primary" id="aiseo-generate-brief">
                            <span class="dashicons dashicons-edit-page" aria-hidden="true"></span>
                            <?php esc_html_e('Generate Content Brief', 'seo-wordpress'); ?>
                        </button>
                    </div>
                </form>

                <div id="aiseo-brief-results" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden>
                    <h4><?php esc_html_e('Generated Content Brief:', 'seo-wordpress'); ?></h4>
                    <div class="aiseo-result-content aiseo-result-surface"></div>
                    <div class="aiseo-button-group aiseo-mt-15">
                        <button type="button" class="button button-secondary aiseo-create-post-from-brief" hidden>
                            <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                            <?php esc_html_e('Create Post from Brief', 'seo-wordpress'); ?>
                        </button>
                    </div>
                </div>
            </div>
        </div>
    </div>

</div>

<?php
}
aiseo_render_advanced_view();

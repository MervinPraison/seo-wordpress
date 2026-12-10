<?php
/**
 * Guided 5-step Setup Wizard view.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

if (!function_exists('aiseo_render_setup_view')) {
function aiseo_render_setup_view($step) {
    $step = absint($step);
    if ($step < 1 || $step > 5) {
        $step = 1;
    }
    $steps = array(
        1 => __('Welcome', 'seo-wordpress'),
        2 => __('Site Identity', 'seo-wordpress'),
        3 => __('Core Features', 'seo-wordpress'),
        4 => __('Homepage', 'seo-wordpress'),
        5 => __('Ready', 'seo-wordpress'),
    );
    $ui_mode = class_exists('AISEO_Admin') ? AISEO_Admin::get_ui_mode() : 'easy';
    $details = get_option('aiseo_organization_details', array());
    if (!is_array($details)) {
        $details = array();
    }
    $site_name = get_bloginfo('name');
    $site_tagline = get_bloginfo('description');
    $org_name = !empty($details['name']) ? $details['name'] : $site_name;
    $org_logo_id = isset($details['logo_id']) ? absint($details['logo_id']) : 0;
    $org_logo_src = $org_logo_id ? wp_get_attachment_image_url($org_logo_id, 'medium') : '';
    $represents = get_option('aiseo_site_represents', 'organization');
    $schema_person_id = absint(get_option('aiseo_schema_person_id', 0));
    $home = class_exists('AISEO_Homepage_SEO') ? (new AISEO_Homepage_SEO())->get_settings() : array();
    $home_title = isset($home['home_title']) ? (string) $home['home_title'] : '';
    $home_desc = isset($home['home_description']) ? (string) $home['home_description'] : '';
    $feature_on = static function ($option) {
        return !in_array(get_option($option, '1'), array(false, 0, '0', ''), true);
    };
    $site_is_public = (get_option('blog_public') !== '0');
    $ai_ready = class_exists('AISEO_Admin') ? AISEO_Admin::ai_is_ready() : false;
    $wp_connectors = class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready();
    $connectors_url = (class_exists('AISEO_WP_AI') && method_exists('AISEO_WP_AI', 'connectors_url')) ? AISEO_WP_AI::connectors_url() : '';
    $detected_plugins = class_exists('AISEO_Setup') ? AISEO_Setup::detect_other_seo_plugins() : array();
    $source_counts = array();
    if ($step === 1 && class_exists('AISEO_Import_Export') && method_exists('AISEO_Import_Export', 'get_source_counts')) {
        $fetched_counts = (new AISEO_Import_Export())->get_source_counts();
        if (is_array($fetched_counts)) {
            $source_counts = $fetched_counts;
        }
    }
    $progress_pct = (int) round(($step / count($steps)) * 100);
    $display_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
    ?>
    <div class="wrap aiseo-setup-wrap">
        <div class="aiseo-setup-header">
            <div class="aiseo-setup-brand">
                <span class="aiseo-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="10.5" cy="10.5" r="6.5"></circle>
                        <line x1="15.5" y1="15.5" x2="20" y2="20"></line>
                        <polyline points="7.5 12 9.5 10 11 11 13.5 8.5"></polyline>
                    </svg>
                </span>
                <div>
                    <h1><?php esc_html_e('Praison AI SEO Setup', 'seo-wordpress'); ?></h1>
                    <p class="aiseo-muted"><?php esc_html_e('Get your site search-ready in under a minute.', 'seo-wordpress'); ?></p>
                </div>
            </div>
            <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo')); ?>" class="button-link aiseo-setup-exit">
                <?php esc_html_e('Return to Dashboard', 'seo-wordpress'); ?>
            </a>
        </div>

        <div class="aiseo-setup-progress" role="progressbar" aria-valuenow="<?php echo esc_attr((string) $progress_pct); ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="aiseo-setup-progress-fill" style="--pct: <?php echo esc_attr((string) $progress_pct); ?>%;"></div>
        </div>

        <ol class="aiseo-setup-steps">
            <?php foreach ($steps as $number => $label) : ?>
                <?php
                $state = ($number === $step) ? 'is-current' : ($number < $step ? 'is-done' : '');
                $step_url = admin_url('admin.php?page=aiseo-setup&step=' . $number);
                ?>
                <li class="<?php echo esc_attr($state); ?>">
                    <?php if ($number < $step) : ?>
                        <a href="<?php echo esc_url($step_url); ?>">
                            <span class="aiseo-setup-step-num" aria-hidden="true">&#10003;</span>
                            <span><?php echo esc_html($label); ?></span>
                        </a>
                    <?php else : ?>
                        <span class="aiseo-setup-step-num"><?php echo esc_html((string) $number); ?></span>
                        <span><?php echo esc_html($label); ?></span>
                    <?php endif; ?>
                </li>
            <?php endforeach; ?>
        </ol>

        <div class="aiseo-setup-card">
            <form method="post">
                <?php wp_nonce_field('aiseo_setup', 'aiseo_setup_nonce'); ?>
                <input type="hidden" name="aiseo_setup_step" value="<?php echo esc_attr((string) $step); ?>" />

                <?php if ($step === 1) : ?>
                    <h2><?php esc_html_e('Choose your experience mode', 'seo-wordpress'); ?></h2>
                    <p class="aiseo-setup-lead"><?php esc_html_e('Start simple or show every technical control right away. You can switch anytime from the top bar.', 'seo-wordpress'); ?></p>

                    <div class="aiseo-choice-grid">
                        <label class="aiseo-choice-card<?php echo $ui_mode === 'easy' ? ' is-selected' : ''; ?>">
                            <input type="radio" name="aiseo_ui_mode" value="easy" <?php checked($ui_mode, 'easy'); ?> />
                            <div class="aiseo-choice-head">
                                <strong><?php esc_html_e('Easy Mode', 'seo-wordpress'); ?></strong>
                                <span class="aiseo-badge aiseo-badge-success"><?php esc_html_e('Recommended', 'seo-wordpress'); ?></span>
                            </div>
                            <p><?php esc_html_e('Clean essentials with smart defaults. Great for blogs, business sites, and quick workflows without decision fatigue.', 'seo-wordpress'); ?></p>
                        </label>
                        <label class="aiseo-choice-card<?php echo $ui_mode === 'advanced' ? ' is-selected' : ''; ?>">
                            <input type="radio" name="aiseo_ui_mode" value="advanced" <?php checked($ui_mode, 'advanced'); ?> />
                            <div class="aiseo-choice-head">
                                <strong><?php esc_html_e('Advanced Mode', 'seo-wordpress'); ?></strong>
                            </div>
                            <p><?php esc_html_e('Exposes redirects, custom robots rules, bulk tools, monitoring, and AI tuning controls directly in navigation.', 'seo-wordpress'); ?></p>
                        </label>
                    </div>

                    <?php if (!empty($detected_plugins)) : ?>
                        <div class="aiseo-setup-migration aiseo-setup-migration-list">
                            <div>
                                <strong><?php esc_html_e('Existing SEO data detected', 'seo-wordpress'); ?></strong>
                                <p><?php esc_html_e('Migrate titles, descriptions, and focus keywords in one click without leaving setup.', 'seo-wordpress'); ?></p>
                            </div>
                            <ul class="aiseo-wizard-import-list">
                                <?php foreach ($detected_plugins as $detected_plugin) : ?>
                                    <?php
                                    $plug_slug = isset($detected_plugin['slug']) ? (string) $detected_plugin['slug'] : '';
                                    $plug_label = isset($detected_plugin['label']) ? (string) $detected_plugin['label'] : $plug_slug;
                                    $plug_count = isset($detected_plugin['count'])
                                        ? (int) $detected_plugin['count']
                                        : (isset($source_counts[$plug_slug]) ? (int) $source_counts[$plug_slug] : 0);
                                    ?>
                                    <li class="aiseo-wizard-import-row">
                                        <div>
                                            <strong><?php echo esc_html($plug_label); ?></strong>
                                            <?php if ($plug_count > 0) : ?>
                                                <span class="aiseo-badge aiseo-badge-success">
                                                    <?php
                                                    echo esc_html(sprintf(
                                                        /* translators: %s: formatted count of posts */
                                                        _n('%s post found', '%s posts found', $plug_count, 'seo-wordpress'),
                                                        number_format_i18n($plug_count)
                                                    ));
                                                    ?>
                                                </span>
                                            <?php endif; ?>
                                        </div>
                                        <button type="button" class="button button-secondary aiseo-wizard-import-btn" data-source="<?php echo esc_attr($plug_slug); ?>">
                                            <span class="dashicons dashicons-download" aria-hidden="true"></span>
                                            <?php
                                            echo esc_html(sprintf(
                                                /* translators: %s: plugin name */
                                                __('Import from %s', 'seo-wordpress'),
                                                $plug_label
                                            ));
                                            ?>
                                        </button>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                            <div id="aiseo-wizard-import-status" class="aiseo-wizard-import-status" aria-live="polite" hidden></div>
                        </div>
                    <?php endif; ?>

                    <div class="aiseo-setup-footer">
                        <button type="submit" name="aiseo_setup_action" value="skip" class="button-link"><?php esc_html_e('Skip setup', 'seo-wordpress'); ?></button>
                        <button type="submit" name="aiseo_setup_action" value="save_mode" class="button button-primary button-hero">
                            <?php esc_html_e('Start Setup', 'seo-wordpress'); ?> &rarr;
                        </button>
                    </div>

                <?php elseif ($step === 2) : ?>
                    <?php
                    $schema_people = get_users(array(
                        'capability' => 'edit_posts',
                        'orderby' => 'display_name',
                        'number' => 100,
                    ));
                    ?>
                    <h2><?php esc_html_e('Who does this site represent?', 'seo-wordpress'); ?></h2>
                    <p class="aiseo-setup-lead"><?php esc_html_e('Helps search engines build accurate Knowledge Graph and Organization/Person schema markup.', 'seo-wordpress'); ?></p>

                    <div class="aiseo-choice-grid">
                        <label class="aiseo-choice-card<?php echo $represents === 'organization' ? ' is-selected' : ''; ?>">
                            <input type="radio" name="aiseo_site_represents" value="organization" <?php checked($represents, 'organization'); ?> />
                            <div class="aiseo-choice-head">
                                <strong><?php esc_html_e('Organization or Brand', 'seo-wordpress'); ?></strong>
                            </div>
                            <p><?php esc_html_e('Best for companies, publications, stores, products, and teams.', 'seo-wordpress'); ?></p>
                        </label>
                        <label class="aiseo-choice-card<?php echo $represents === 'person' ? ' is-selected' : ''; ?>">
                            <input type="radio" name="aiseo_site_represents" value="person" <?php checked($represents, 'person'); ?> />
                            <div class="aiseo-choice-head">
                                <strong><?php esc_html_e('Person', 'seo-wordpress'); ?></strong>
                            </div>
                            <p><?php esc_html_e('Best for personal blogs, portfolios, creators, and freelancers.', 'seo-wordpress'); ?></p>
                        </label>
                    </div>

                    <div id="aiseo-setup-org-row" class="aiseo-mt-20" data-depends-on="aiseo_site_represents" data-depends-value="organization"<?php echo $represents !== 'organization' ? ' hidden' : ''; ?>>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo_org_name"><?php esc_html_e('Organization or Brand Name', 'seo-wordpress'); ?></label>
                            <input type="text" class="large-text" id="aiseo_org_name" name="aiseo_org_name" value="<?php echo esc_attr(is_string($org_name) ? $org_name : ''); ?>" placeholder="<?php echo esc_attr($site_name); ?>" />
                            <span class="aiseo-form-description"><?php esc_html_e('Shown in Knowledge Graph structured data and social cards.', 'seo-wordpress'); ?></span>
                        </div>

                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-setup-logo-id"><?php esc_html_e('Organization Logo / Default Social Image', 'seo-wordpress'); ?></label>
                            <input type="hidden" id="aiseo-setup-logo-id" name="aiseo_org_logo_id" value="<?php echo esc_attr((string) $org_logo_id); ?>" />
                            <div class="aiseo-inline-actions">
                                <button type="button" id="aiseo-setup-logo-btn" class="button button-secondary">
                                    <span class="dashicons dashicons-format-image" aria-hidden="true"></span>
                                    <?php esc_html_e('Choose Logo / Image', 'seo-wordpress'); ?>
                                </button>
                                <button type="button" id="aiseo-setup-logo-remove" class="button button-link-delete"<?php echo $org_logo_src ? '' : ' hidden'; ?>>
                                    <?php esc_html_e('Remove', 'seo-wordpress'); ?>
                                </button>
                            </div>
                            <span class="aiseo-form-description"><?php esc_html_e('Used for Organization schema and as the fallback Open Graph image when a post has no featured image.', 'seo-wordpress'); ?></span>
                            <img id="aiseo-setup-logo-preview" class="aiseo-media-preview aiseo-mt-10" src="<?php echo esc_url($org_logo_src ? $org_logo_src : ''); ?>" alt=""<?php echo $org_logo_src ? '' : ' hidden'; ?> />
                        </div>
                    </div>

                    <div id="aiseo-setup-person-row" class="aiseo-mt-20" data-depends-on="aiseo_site_represents" data-depends-value="person"<?php echo $represents !== 'person' ? ' hidden' : ''; ?>>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo_schema_person_id"><?php esc_html_e('Select WordPress User', 'seo-wordpress'); ?></label>
                            <select id="aiseo_schema_person_id" name="aiseo_schema_person_id" class="regular-text">
                                <option value="0"><?php esc_html_e('Select a user', 'seo-wordpress'); ?></option>
                                <?php foreach ($schema_people as $schema_person) : ?>
                                    <option value="<?php echo esc_attr((string) $schema_person->ID); ?>" <?php selected($schema_person_id, (int) $schema_person->ID); ?>>
                                        <?php echo esc_html($schema_person->display_name); ?>
                                    </option>
                                <?php endforeach; ?>
                            </select>
                            <span class="aiseo-form-description"><?php esc_html_e('Their profile name, bio, and avatar will power your site’s Person schema.', 'seo-wordpress'); ?></span>
                        </div>
                    </div>

                    <div class="aiseo-setup-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup&step=1')); ?>" class="button button-secondary">&larr; <?php esc_html_e('Back', 'seo-wordpress'); ?></a>
                        <button type="submit" name="aiseo_setup_action" value="save_representation" class="button button-primary button-large">
                            <?php esc_html_e('Save & Continue', 'seo-wordpress'); ?> &rarr;
                        </button>
                    </div>

                <?php elseif ($step === 3) : ?>
                    <h2><?php esc_html_e('Enable core SEO features', 'seo-wordpress'); ?></h2>
                    <p class="aiseo-setup-lead"><?php esc_html_e('Recommended essentials are pre-enabled. Toggle anything off if another plugin handles it.', 'seo-wordpress'); ?></p>

                    <?php
                    $wizard_features = array(
                        array(
                            'option' => 'aiseo_enable_schema',
                            'title' => __('Schema Markup (JSON-LD)', 'seo-wordpress'),
                            'desc' => __('Adds rich structured data for articles, pages, FAQs, and products.', 'seo-wordpress'),
                        ),
                        array(
                            'option' => 'aiseo_enable_sitemap',
                            'title' => __('XML Sitemaps', 'seo-wordpress'),
                            'desc' => __('Generates /sitemap_index.xml automatically for search engines.', 'seo-wordpress'),
                        ),
                        array(
                            'option' => 'aiseo_enable_llms',
                            'title' => __('llms.txt for AI Discovery', 'seo-wordpress'),
                            'desc' => __('Publishes a clean /llms.txt index so AI assistants understand your site.', 'seo-wordpress'),
                        ),
                        array(
                            'option' => 'aiseo_enable_indexnow',
                            'title' => __('IndexNow Instant Indexing', 'seo-wordpress'),
                            'desc' => __('Notifies participating search engines the moment you publish or update.', 'seo-wordpress'),
                        ),
                        array(
                            'option' => 'aiseo_enable_social_tags',
                            'title' => __('Social Meta Tags', 'seo-wordpress'),
                            'desc' => __('Outputs Open Graph and X/Twitter cards for rich link previews.', 'seo-wordpress'),
                        ),
                    );
                    ?>
                    <div class="aiseo-wizard-toggles">
                        <?php foreach ($wizard_features as $feat) : ?>
                            <label class="aiseo-switch-row">
                                <span class="aiseo-switch-copy">
                                    <strong><?php echo esc_html($feat['title']); ?></strong>
                                    <span><?php echo esc_html($feat['desc']); ?></span>
                                </span>
                                <span class="aiseo-switch">
                                    <input type="checkbox" name="<?php echo esc_attr($feat['option']); ?>" value="1" <?php checked($feature_on($feat['option'])); ?> />
                                    <span class="aiseo-switch-track" aria-hidden="true"></span>
                                </span>
                            </label>
                        <?php endforeach; ?>
                    </div>

                    <div class="aiseo-setup-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup&step=2')); ?>" class="button button-secondary">&larr; <?php esc_html_e('Back', 'seo-wordpress'); ?></a>
                        <button type="submit" name="aiseo_setup_action" value="save_features" class="button button-primary button-large">
                            <?php esc_html_e('Save & Continue', 'seo-wordpress'); ?> &rarr;
                        </button>
                    </div>

                <?php elseif ($step === 4) : ?>
                    <h2><?php esc_html_e('Homepage search preview', 'seo-wordpress'); ?></h2>
                    <p class="aiseo-setup-lead"><?php esc_html_e('See how your homepage appears in Google search results. Leave blank to use your WordPress site title and tagline.', 'seo-wordpress'); ?></p>

                    <div class="aiseo-serp-card aiseo-mb-20">
                        <div class="aiseo-serp-eyebrow"><?php esc_html_e('Live Search Preview', 'seo-wordpress'); ?></div>
                        <div class="aiseo-snippet-url"><?php echo esc_html($display_host); ?></div>
                        <div class="aiseo-snippet-title" id="aiseo-wizard-preview-title" data-fallback="<?php echo esc_attr($site_name); ?>">
                            <?php echo esc_html($home_title !== '' ? $home_title : $site_name); ?>
                        </div>
                        <div class="aiseo-snippet-description" id="aiseo-wizard-preview-desc" data-fallback="<?php echo esc_attr($site_tagline !== '' ? $site_tagline : __('Add a concise description of your site to improve click-through rates from search.', 'seo-wordpress')); ?>">
                            <?php echo esc_html($home_desc !== '' ? $home_desc : ($site_tagline !== '' ? $site_tagline : __('Add a concise description of your site to improve click-through rates from search.', 'seo-wordpress'))); ?>
                        </div>
                    </div>

                    <div class="aiseo-form-group">
                        <div class="aiseo-label-row">
                            <label class="aiseo-form-label" for="aiseo_home_title"><?php esc_html_e('Homepage SEO Title', 'seo-wordpress'); ?></label>
                            <span class="aiseo-meter-count" id="aiseo-wizard-title-count">0 / 60</span>
                        </div>
                        <input type="text" class="large-text" id="aiseo_home_title" name="aiseo_home_title" value="<?php echo esc_attr($home_title); ?>" placeholder="<?php echo esc_attr($site_name); ?>" maxlength="70" />
                        <div class="aiseo-meter-track"><div class="aiseo-meter-fill" id="aiseo-wizard-title-bar"></div></div>
                    </div>

                    <div class="aiseo-form-group">
                        <div class="aiseo-label-row">
                            <label class="aiseo-form-label" for="aiseo_home_description"><?php esc_html_e('Homepage Meta Description', 'seo-wordpress'); ?></label>
                            <span class="aiseo-meter-count" id="aiseo-wizard-desc-count">0 / 160</span>
                        </div>
                        <textarea class="large-text" rows="3" id="aiseo_home_description" name="aiseo_home_description" placeholder="<?php echo esc_attr($site_tagline); ?>" maxlength="200"><?php echo esc_textarea($home_desc); ?></textarea>
                        <div class="aiseo-meter-track"><div class="aiseo-meter-fill" id="aiseo-wizard-desc-bar"></div></div>
                    </div>

                    <div class="aiseo-setup-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup&step=3')); ?>" class="button button-secondary">&larr; <?php esc_html_e('Back', 'seo-wordpress'); ?></a>
                        <button type="submit" name="aiseo_setup_action" value="save_homepage" class="button button-primary button-large">
                            <?php esc_html_e('Save & Continue', 'seo-wordpress'); ?> &rarr;
                        </button>
                    </div>

                <?php else : ?>
                    <?php
                    $enabled_count = 0;
                    foreach (array('aiseo_enable_schema', 'aiseo_enable_sitemap', 'aiseo_enable_llms', 'aiseo_enable_indexnow', 'aiseo_enable_social_tags') as $opt) {
                        if ($feature_on($opt)) {
                            $enabled_count++;
                        }
                    }
                    ?>
                    <h2><?php esc_html_e('Your site is ready for search', 'seo-wordpress'); ?></h2>
                    <p class="aiseo-setup-lead"><?php esc_html_e('Everything essential is configured. You can fine-tune any setting later from the dashboard.', 'seo-wordpress'); ?></p>

                    <?php if (!$site_is_public) : ?>
                        <div class="aiseo-inline-callout aiseo-callout-warn aiseo-mb-20">
                            <div class="aiseo-callout-copy">
                                <strong><?php esc_html_e('Search engines are currently discouraged', 'seo-wordpress'); ?></strong>
                                <p><?php esc_html_e('Uncheck "Discourage search engines from indexing this site" in WordPress Reading settings when you are ready to launch.', 'seo-wordpress'); ?></p>
                            </div>
                            <a href="<?php echo esc_url(admin_url('options-reading.php')); ?>" class="button button-secondary">
                                <?php esc_html_e('Reading Settings', 'seo-wordpress'); ?>
                            </a>
                        </div>
                    <?php endif; ?>

                    <div class="aiseo-wizard-summary">
                        <div class="aiseo-summary-tile">
                            <span class="aiseo-kpi-label"><?php esc_html_e('Search Indexing', 'seo-wordpress'); ?></span>
                            <strong class="<?php echo $site_is_public ? 'is-good' : 'is-warn'; ?>">
                                <?php echo $site_is_public ? esc_html__('Allowed', 'seo-wordpress') : esc_html__('Discouraged', 'seo-wordpress'); ?>
                            </strong>
                        </div>
                        <div class="aiseo-summary-tile">
                            <span class="aiseo-kpi-label"><?php esc_html_e('Core Features', 'seo-wordpress'); ?></span>
                            <strong class="is-good">
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: %d: count of enabled features */
                                    __('%d of 5 active', 'seo-wordpress'),
                                    $enabled_count
                                ));
                                ?>
                            </strong>
                        </div>
                        <div class="aiseo-summary-tile">
                            <span class="aiseo-kpi-label"><?php esc_html_e('Interface Mode', 'seo-wordpress'); ?></span>
                            <strong><?php echo $ui_mode === 'advanced' ? esc_html__('Advanced', 'seo-wordpress') : esc_html__('Easy', 'seo-wordpress'); ?></strong>
                        </div>
                        <div class="aiseo-summary-tile">
                            <span class="aiseo-kpi-label"><?php esc_html_e('AI Assistant', 'seo-wordpress'); ?></span>
                            <strong class="<?php echo $ai_ready ? 'is-good' : ''; ?>">
                                <?php
                                if ($wp_connectors) {
                                    esc_html_e('WP Connectors Ready', 'seo-wordpress');
                                } elseif ($ai_ready) {
                                    esc_html_e('OpenAI Connected', 'seo-wordpress');
                                } else {
                                    esc_html_e('Optional (Configure later)', 'seo-wordpress');
                                }
                                ?>
                            </strong>
                        </div>
                    </div>

                    <?php if (!$ai_ready) : ?>
                        <div class="aiseo-inline-callout aiseo-callout-info aiseo-mt-20">
                            <div class="aiseo-callout-copy">
                                <strong><?php esc_html_e('Optional: Connect an AI provider', 'seo-wordpress'); ?></strong>
                                <p><?php esc_html_e('Enable AI title, meta description, outline, and image alt text generation with WordPress 7.0 Connectors or an OpenAI API key.', 'seo-wordpress'); ?></p>
                            </div>
                            <div class="aiseo-callout-actions aiseo-inline-actions">
                                <?php if ($connectors_url !== '' && current_user_can('manage_options')) : ?>
                                    <a href="<?php echo esc_url($connectors_url); ?>" class="button button-secondary">
                                        <?php esc_html_e('Open Settings → Connectors', 'seo-wordpress'); ?>
                                    </a>
                                <?php endif; ?>
                                <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-api')); ?>" class="button button-secondary">
                                    <?php esc_html_e('AI Settings', 'seo-wordpress'); ?>
                                </a>
                            </div>
                        </div>
                    <?php endif; ?>

                    <div class="aiseo-setup-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup&step=4')); ?>" class="button button-secondary">&larr; <?php esc_html_e('Back', 'seo-wordpress'); ?></a>
                        <div class="aiseo-inline-actions">
                            <?php if ($connectors_url !== '' && current_user_can('manage_options') && $ai_ready) : ?>
                                <a href="<?php echo esc_url($connectors_url); ?>" class="button button-secondary">
                                    <?php esc_html_e('Open Settings → Connectors', 'seo-wordpress'); ?>
                                </a>
                            <?php endif; ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-gsc')); ?>" class="button button-secondary">
                                <?php esc_html_e('Connect Search Console', 'seo-wordpress'); ?>
                            </a>
                            <button type="submit" name="aiseo_setup_action" value="finish" class="button button-primary button-hero">
                                <?php esc_html_e('Open Dashboard', 'seo-wordpress'); ?>
                            </button>
                        </div>
                    </div>
                <?php endif; ?>
            </form>
        </div>
    </div>
    <?php
}
}

aiseo_render_setup_view($step);

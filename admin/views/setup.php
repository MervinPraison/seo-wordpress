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
    $ui_mode = class_exists('AISEO_Admin') ? AISEO_Admin::get_ui_mode() : 'easy';
    $steps = array(
        1 => __('Welcome', 'seo-wordpress'),
        2 => $ui_mode === 'easy' ? __('Site name', 'seo-wordpress') : __('Site Identity', 'seo-wordpress'),
        3 => __('Core Features', 'seo-wordpress'),
        4 => __('Homepage', 'seo-wordpress'),
        5 => __('Ready', 'seo-wordpress'),
    );
    if ($ui_mode === 'easy') {
        unset($steps[3], $steps[5]);
    }
    $details = get_option('aiseo_organization_details', array());
    if (!is_array($details)) {
        $details = array();
    }
    $site_name = get_bloginfo('name');
    $site_tagline = get_bloginfo('description');
    $org_name = !empty($details['name']) ? $details['name'] : $site_name;
    $represents = get_option('aiseo_site_represents', 'organization');
    $home = class_exists('AISEO_Homepage_SEO') ? (new AISEO_Homepage_SEO())->get_settings() : array();
    $home_title = isset($home['home_title']) ? (string) $home['home_title'] : '';
    $home_desc = isset($home['home_description']) ? (string) $home['home_description'] : '';
    $feature_on = static function ($option) {
        return !in_array(get_option($option, '1'), array(false, 0, '0', ''), true);
    };
    $site_is_public = (get_option('blog_public') !== '0');
    $ai_ready = class_exists('AISEO_Admin') ? AISEO_Admin::ai_is_ready() : false;
    $wp_connectors = class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready();
    $detected_plugins = class_exists('AISEO_Setup') ? AISEO_Setup::detect_other_seo_plugins() : array();
    $progress_keys = array_values(array_keys($steps));
    $progress_pos = array_search($step, $progress_keys, true);
    if ($progress_pos === false) {
        $progress_pos = 0;
    }
    $progress_pct = (int) round((($progress_pos + 1) / max(1, count($progress_keys))) * 100);
    $display_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);
    $setup_gap = ($ui_mode === 'easy' && class_exists('AISEO_Setup')) ? (new AISEO_Setup())->easy_setup_gap() : '';
    ?>
    <div class="wrap aiseo-setup-wrap aiseo-mode-<?php echo esc_attr($ui_mode); ?>">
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
            <?php if (!($ui_mode === 'easy' && $step === 1)) : ?>
            <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo')); ?>" class="button-link aiseo-setup-exit">
                <?php esc_html_e('Return to Dashboard', 'seo-wordpress'); ?>
            </a>
            <?php endif; ?>
        </div>

        <?php if (!($ui_mode === 'easy' && $step === 1 && $setup_gap === '')) : ?>
        <div class="aiseo-setup-progress" role="progressbar" aria-valuenow="<?php echo esc_attr((string) $progress_pct); ?>" aria-valuemin="0" aria-valuemax="100">
            <div class="aiseo-setup-progress-fill" style="width: <?php echo esc_attr((string) $progress_pct); ?>%;"></div>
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
        <?php endif; ?>

        <div class="aiseo-setup-card">
            <form method="post">
                <?php wp_nonce_field('aiseo_setup', 'aiseo_setup_nonce'); ?>
                <input type="hidden" name="aiseo_setup_step" value="<?php echo esc_attr((string) $step); ?>" />

                <?php if ($step === 1) : ?>
                    <?php
                    $setup_import = null;
                    if ($ui_mode === 'easy' && !empty($detected_plugins)) {
                        $setup_imported = get_option('aiseo_easy_imported', array());
                        if (!is_array($setup_imported)) {
                            $setup_imported = array();
                        }
                        foreach ($detected_plugins as $setup_detected) {
                            if (!is_array($setup_detected) || empty($setup_detected['slug']) || !empty($setup_imported[$setup_detected['slug']])) {
                                continue;
                            }
                            $setup_import = $setup_detected;
                            break;
                        }
                    }
                    ?>
                    <?php if ($setup_import) : ?>
                        <h2><?php esc_html_e('Import your SEO data', 'seo-wordpress'); ?></h2>
                        <p class="aiseo-setup-lead"><?php
                            echo esc_html(sprintf(
                                /* translators: %s: name of the other SEO plugin */
                                __('Import the titles and descriptions already saved in %s.', 'seo-wordpress'),
                                $setup_import['label']
                            ));
                        ?></p>
                    <?php elseif ($ui_mode === 'easy' && $setup_gap === 'name') : ?>
                        <h2><?php esc_html_e('The site needs a name.', 'seo-wordpress'); ?></h2>
                    <?php elseif ($ui_mode === 'easy' && $setup_gap === 'homepage') : ?>
                        <h2><?php esc_html_e('The homepage needs a description.', 'seo-wordpress'); ?></h2>
                    <?php elseif ($ui_mode === 'easy') : ?>
                        <h2><?php esc_html_e('Your site is ready for search.', 'seo-wordpress'); ?></h2>
                    <?php else : ?>
                        <h2><?php esc_html_e('Every control is on', 'seo-wordpress'); ?></h2>
                        <p class="aiseo-setup-lead"><?php esc_html_e('You can switch to the shorter setup.', 'seo-wordpress'); ?></p>
                        <p>
                            <button type="submit" name="aiseo_setup_action" value="save_easy" class="button-link">
                                <?php esc_html_e('Use Easy mode', 'seo-wordpress'); ?>
                            </button>
                        </p>
                    <?php endif; ?>

                    <?php if (!empty($detected_plugins) && !$setup_import && $ui_mode !== 'easy') : ?>
                        <?php
                        $names = wp_list_pluck($detected_plugins, 'label');
                        ?>
                        <div class="aiseo-setup-migration">
                            <div>
                                <strong><?php esc_html_e('Existing SEO data detected', 'seo-wordpress'); ?></strong>
                                <p>
                                    <?php
                                    echo esc_html(sprintf(
                                        /* translators: %s: comma-separated plugin names */
                                        __('We found saved SEO metadata from %s. You can import titles, descriptions, and keywords in one click.', 'seo-wordpress'),
                                        implode(', ', $names)
                                    ));
                                    ?>
                                </p>
                            </div>
                            <?php if ($ui_mode !== 'easy') : ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations#aiseo-import-section')); ?>" class="button button-secondary">
                                <?php esc_html_e('Import Data', 'seo-wordpress'); ?>
                            </a>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>

                    <div class="aiseo-setup-footer">
                        <?php if (!$setup_import && $ui_mode !== 'easy') : ?>
                        <button type="submit" name="aiseo_setup_action" value="skip" class="button-link"><?php esc_html_e('Skip setup', 'seo-wordpress'); ?></button>
                        <?php endif; ?>
                        <?php if ($setup_import) : ?>
                            <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations#aiseo-import-section')); ?>" class="button button-primary button-hero">
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: %s: name of the other SEO plugin */
                                    __('Import from %s', 'seo-wordpress'),
                                    $setup_import['label']
                                ));
                                ?>
                            </a>
                        <?php else : ?>
                        <button type="submit" name="aiseo_setup_action" value="save_mode" class="button button-primary button-hero">
                            <?php
                            if ($ui_mode === 'easy' && $setup_gap === '') {
                                esc_html_e('Open the dashboard', 'seo-wordpress');
                            } elseif ($ui_mode === 'easy') {
                                esc_html_e('Continue', 'seo-wordpress');
                            } else {
                                esc_html_e('Start Setup', 'seo-wordpress');
                                echo ' →';
                            }
                            ?>
                        </button>
                        <?php endif; ?>
                    </div>

                <?php elseif ($step === 2) : ?>
                    <?php
                    $setup_name = is_string($org_name) ? trim($org_name) : '';
                    $setup_name_ready = $ui_mode === 'easy' && $setup_name !== '';
                    ?>
                    <?php if ($setup_name_ready) : ?>
                        <h2><?php
                            echo esc_html(sprintf(
                                /* translators: %s: site name */
                                __('Search engines will use %s.', 'seo-wordpress'),
                                $setup_name
                            ));
                        ?></h2>
                        <input type="hidden" name="aiseo_org_name" value="<?php echo esc_attr($setup_name); ?>" />
                    <?php elseif ($ui_mode === 'easy') : ?>
                        <h2><?php esc_html_e('What should search engines call this site?', 'seo-wordpress'); ?></h2>
                        <p class="aiseo-setup-lead"><?php esc_html_e('Use the name people should see for this site.', 'seo-wordpress'); ?></p>
                    <?php else : ?>
                        <h2><?php esc_html_e('Who does this site represent?', 'seo-wordpress'); ?></h2>
                        <p class="aiseo-setup-lead"><?php esc_html_e('Helps search engines build accurate Knowledge Graph and Organization/Person schema markup.', 'seo-wordpress'); ?></p>
                    <?php endif; ?>

                    <div class="aiseo-choice-grid aiseo-easy-hide">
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

                    <?php if (!$setup_name_ready) : ?>
                    <div class="aiseo-form-group aiseo-mt-20">
                        <label class="aiseo-form-label" for="aiseo_org_name"><?php echo $ui_mode === 'easy' ? esc_html__('Site name', 'seo-wordpress') : esc_html__('Organization or Person Name', 'seo-wordpress'); ?></label>
                        <input type="text" class="large-text" id="aiseo_org_name" name="aiseo_org_name" value="<?php echo esc_attr(is_string($org_name) ? $org_name : ''); ?>" placeholder="<?php echo esc_attr($site_name); ?>" />
                        <span class="aiseo-form-description<?php echo $ui_mode === 'easy' ? ' aiseo-easy-hide' : ''; ?>"><?php esc_html_e('Shown in structured data and social metadata. You can add a logo and social links in Settings later.', 'seo-wordpress'); ?></span>
                    </div>
                    <?php endif; ?>

                    <div class="aiseo-setup-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup&step=1')); ?>" class="button button-secondary">&larr; <?php esc_html_e('Back', 'seo-wordpress'); ?></a>
                        <button type="submit" name="aiseo_setup_action" value="save_representation" class="button button-primary button-large">
                            <?php echo ($ui_mode === 'easy' && $setup_name_ready) ? esc_html__('Continue', 'seo-wordpress') : esc_html__('Save & Continue', 'seo-wordpress') . ' →'; ?>
                        </button>
                    </div>

                <?php elseif ($step === 3) : ?>
                    <?php if ($ui_mode === 'easy') : ?>
                        <h2><?php esc_html_e('Core SEO is already on', 'seo-wordpress'); ?></h2>
                        <p class="aiseo-setup-lead"><?php esc_html_e('Sitemap, schema, social tags, IndexNow, and llms.txt stay on. Continue when you are ready.', 'seo-wordpress'); ?></p>
                    <?php else : ?>
                        <h2><?php esc_html_e('Enable core SEO features', 'seo-wordpress'); ?></h2>
                        <p class="aiseo-setup-lead"><?php esc_html_e('Recommended essentials are pre-enabled. Toggle anything off if another plugin handles it.', 'seo-wordpress'); ?></p>
                    <?php endif; ?>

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
                    <div class="aiseo-wizard-toggles aiseo-easy-hide">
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
                    <?php
                    $setup_front = get_option('show_on_front');
                    $setup_front_id = (int) get_option('page_on_front');
                    $setup_page_description = ($setup_front === 'page' && $setup_front_id) ? get_post_meta($setup_front_id, '_aiseo_meta_description', true) : '';
                    $setup_home_ready = $ui_mode === 'easy' && (
                        ($setup_front === 'page' && $setup_front_id && is_string($setup_page_description) && trim($setup_page_description) !== '')
                        || ($setup_front !== 'page' && (trim($home_desc) !== '' || trim((string) $site_tagline) !== ''))
                    );
                    $setup_home_page = $ui_mode === 'easy' && $setup_front === 'page' && $setup_front_id && !$setup_home_ready;
                    $setup_page_fill = '';
                    if ($setup_home_page && class_exists('AISEO_Title_Templates')) {
                        $setup_front_post = get_post($setup_front_id);
                        if ($setup_front_post instanceof WP_Post) {
                            $setup_templates = new AISEO_Title_Templates();
                            $setup_page_fill = $setup_templates->format_post_description($setup_front_post);
                        }
                    }
                    $setup_home_will_fill = $setup_home_page && is_string($setup_page_fill) && trim($setup_page_fill) !== '';
                    $setup_edit = '';
                    if ($setup_home_page) {
                        $setup_edit_link = get_edit_post_link($setup_front_id);
                        $setup_edit = is_string($setup_edit_link) ? $setup_edit_link : '';
                    }
                    $setup_home_edit_only = $ui_mode === 'easy' && $setup_home_page && !$setup_home_will_fill && $setup_edit !== '';
                    ?>
                    <?php if ($setup_home_will_fill) : ?>
                        <h2><?php esc_html_e('The homepage description comes from the page.', 'seo-wordpress'); ?></h2>
                    <?php elseif ($setup_home_ready && $setup_front === 'page') : ?>
                        <h2><?php esc_html_e('The homepage description is filled in.', 'seo-wordpress'); ?></h2>
                    <?php elseif ($setup_home_ready) : ?>
                        <h2><?php esc_html_e('The homepage uses your site title and tagline.', 'seo-wordpress'); ?></h2>
                    <?php elseif ($setup_home_page) : ?>
                        <h2><?php esc_html_e('Add a description on the homepage.', 'seo-wordpress'); ?></h2>
                        <?php if ($setup_edit !== '') : ?>
                        <p><a class="button button-primary" href="<?php echo esc_url($setup_edit); ?>"><?php esc_html_e('Edit the homepage', 'seo-wordpress'); ?></a></p>
                        <?php endif; ?>
                    <?php else : ?>
                    <h2><?php echo $ui_mode === 'easy' ? esc_html__('Add a homepage description', 'seo-wordpress') : esc_html__('Homepage search preview', 'seo-wordpress'); ?></h2>
                    <p class="aiseo-setup-lead<?php echo $ui_mode === 'easy' ? ' aiseo-easy-hide' : ''; ?>"><?php esc_html_e('See how your homepage appears in Google search results. Leave blank to use your WordPress site title and tagline.', 'seo-wordpress'); ?></p>

                    <div class="aiseo-serp-card aiseo-mb-20 aiseo-easy-hide">
                        <div class="aiseo-serp-eyebrow"><?php esc_html_e('Live Search Preview', 'seo-wordpress'); ?></div>
                        <div class="aiseo-snippet-url"><?php echo esc_html($display_host); ?></div>
                        <div class="aiseo-snippet-title" id="aiseo-wizard-preview-title" data-fallback="<?php echo esc_attr($site_name); ?>">
                            <?php echo esc_html($home_title !== '' ? $home_title : $site_name); ?>
                        </div>
                        <div class="aiseo-snippet-description" id="aiseo-wizard-preview-desc" data-fallback="<?php echo esc_attr($site_tagline !== '' ? $site_tagline : __('Add a concise description of your site to improve click-through rates from search.', 'seo-wordpress')); ?>">
                            <?php echo esc_html($home_desc !== '' ? $home_desc : ($site_tagline !== '' ? $site_tagline : __('Add a concise description of your site to improve click-through rates from search.', 'seo-wordpress'))); ?>
                        </div>
                    </div>

                    <?php endif; ?>
                    <?php if ($ui_mode === 'easy' && ($setup_home_ready || $setup_home_page || $setup_home_will_fill)) : ?>
                        <input type="hidden" name="aiseo_home_title" value="<?php echo esc_attr($home_title); ?>" />
                        <input type="hidden" name="aiseo_home_description" value="<?php echo esc_attr($home_desc); ?>" />
                    <?php else : ?>
                    <div class="aiseo-form-group<?php echo $ui_mode === 'easy' ? ' aiseo-easy-hide' : ''; ?>">
                        <div class="aiseo-label-row">
                            <label class="aiseo-form-label" for="aiseo_home_title"><?php echo $ui_mode === 'easy' ? esc_html__('Title', 'seo-wordpress') : esc_html__('Homepage SEO Title', 'seo-wordpress'); ?></label>
                            <span class="aiseo-meter-count aiseo-easy-hide" id="aiseo-wizard-title-count">0 / 60</span>
                        </div>
                        <input type="text" class="large-text" id="aiseo_home_title" name="aiseo_home_title" value="<?php echo esc_attr($home_title); ?>" placeholder="<?php echo esc_attr($site_name); ?>" maxlength="70" />
                        <div class="aiseo-meter-track aiseo-easy-hide"><div class="aiseo-meter-fill" id="aiseo-wizard-title-bar"></div></div>
                    </div>

                    <div class="aiseo-form-group">
                        <div class="aiseo-label-row">
                            <label class="aiseo-form-label" for="aiseo_home_description"><?php echo $ui_mode === 'easy' ? esc_html__('Description', 'seo-wordpress') : esc_html__('Homepage Meta Description', 'seo-wordpress'); ?></label>
                            <span class="aiseo-meter-count aiseo-easy-hide" id="aiseo-wizard-desc-count">0 / 160</span>
                        </div>
                        <textarea class="large-text" rows="3" id="aiseo_home_description" name="aiseo_home_description" placeholder="<?php echo esc_attr($site_tagline); ?>" maxlength="200"><?php echo esc_textarea($home_desc); ?></textarea>
                        <div class="aiseo-meter-track aiseo-easy-hide"><div class="aiseo-meter-fill" id="aiseo-wizard-desc-bar"></div></div>
                    </div>
                    <?php endif; ?>

                    <div class="aiseo-setup-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup&step=' . ($ui_mode === 'easy' ? (trim((string) $org_name) === '' ? '2' : '1') : '3'))); ?>" class="button button-secondary">&larr; <?php esc_html_e('Back', 'seo-wordpress'); ?></a>
                        <?php if (!$setup_home_edit_only) : ?>
                        <button type="submit" name="aiseo_setup_action" value="save_homepage" class="button button-primary button-large">
                            <?php echo $ui_mode === 'easy' ? esc_html__('Finish', 'seo-wordpress') : esc_html__('Save & Continue', 'seo-wordpress') . ' →'; ?>
                        </button>
                        <?php endif; ?>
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

                    <div class="aiseo-wizard-summary aiseo-easy-hide">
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

                    <div class="aiseo-setup-footer">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup&step=4')); ?>" class="button button-secondary">&larr; <?php esc_html_e('Back', 'seo-wordpress'); ?></a>
                        <div class="aiseo-inline-actions">
                            <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-gsc')); ?>" class="button button-secondary aiseo-easy-hide">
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

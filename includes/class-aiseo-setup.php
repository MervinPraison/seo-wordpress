<?php
/**
 * First-run setup wizard, matching Yoast, Rank Math and AIOSEO.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Setup {

    /**
     * Register admin UI and activation redirect.
     */
    public function init() {
        add_action('admin_menu', array($this, 'add_page'), 20);
        add_action('admin_init', array($this, 'maybe_redirect'));
        add_action('admin_init', array($this, 'save'));
        add_action('admin_enqueue_scripts', array($this, 'enqueue'));
    }

    /**
     * @return bool
     */
    public function is_complete() {
        $value = get_option('aiseo_setup_complete', '');
        return $value === '1' || $value === 'skipped';
    }

    /**
     * Hidden under the AISEO menu.
     */
    public function add_page() {
        add_submenu_page(
            'aiseo',
            __('Setup wizard', 'seo-wordpress'),
            __('Setup wizard', 'seo-wordpress'),
            'aiseo_manage_settings',
            'aiseo-setup',
            array($this, 'render')
        );
    }

    /**
     * Send a fresh install to the wizard once.
     */
    public function maybe_redirect() {
        if (!get_transient('aiseo_activation_redirect')) {
            return;
        }
        delete_transient('aiseo_activation_redirect');
        if (!current_user_can('aiseo_manage_settings')) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- WordPress core bulk-activation flag, read-only check.
        if (isset($_GET['activate-multi'])) {
            return;
        }
        if (wp_doing_ajax() || (defined('WP_CLI') && WP_CLI)) {
            return;
        }
        wp_safe_redirect(admin_url('admin.php?page=aiseo-setup'));
        exit;
    }

    /**
     * @param string $hook Admin page.
     */
    public function enqueue($hook) {
        if ($hook !== 'aiseo_page_aiseo-setup') {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard step navigation parameter.
        $step = isset($_GET['step']) ? absint($_GET['step']) : 1;
        if ($step < 1 || $step > 5) {
            $step = 1;
        }
        if ($step === 2) {
            wp_enqueue_media();
        }
        wp_enqueue_style(
            'aiseo-admin',
            AISEO_PLUGIN_URL . 'admin/css/aiseo-admin.css',
            array(),
            AISEO_VERSION
        );
        wp_enqueue_script(
            'aiseo-setup',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-setup.js',
            array(),
            AISEO_VERSION,
            true
        );
        wp_localize_script('aiseo-setup', 'aiseoSetup', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aiseo_admin_nonce'),
            'i18n' => array(
                'importing' => __('Importing...', 'seo-wordpress'),
                'imported' => __('Imported', 'seo-wordpress'),
                'posts' => __('posts', 'seo-wordpress'),
                'importSuccess' => __('SEO data imported successfully.', 'seo-wordpress'),
                'importError' => __('Import failed. Please try again.', 'seo-wordpress'),
                'chooseImage' => __('Choose image', 'seo-wordpress'),
                'useImage' => __('Use this image', 'seo-wordpress'),
                'noImage' => __('No image selected', 'seo-wordpress'),
                'remove' => __('Remove', 'seo-wordpress'),
            ),
        ));
    }

    /**
     * Detect if SEO metadata from another plugin is present for 1-click migration.
     *
     * @return array<int,array{slug:string,label:string,count:int}>
     */
    public static function detect_other_seo_plugins() {
        $cached = get_transient('aiseo_detected_seo_plugins');
        if (is_array($cached)) {
            $valid_cache = true;
            foreach ($cached as $item) {
                if (!is_array($item) || !isset($item['slug'], $item['label'], $item['count'])) {
                    $valid_cache = false;
                    break;
                }
            }
            if ($valid_cache) {
                return $cached;
            }
        }
        $sources = array(
            array('slug' => 'yoast', 'label' => 'Yoast SEO', 'field' => '_yoast_wpseo_title'),
            array('slug' => 'rankmath', 'label' => 'Rank Math', 'field' => 'rank_math_title'),
            array('slug' => 'aioseo', 'label' => 'All in One SEO', 'field' => '_aioseo_title'),
            array('slug' => 'seopress', 'label' => 'SEOPress', 'field' => '_seopress_titles_title'),
        );
        $counts = null;
        if (class_exists('AISEO_Import_Export') && method_exists('AISEO_Import_Export', 'get_source_counts')) {
            $counts = (new AISEO_Import_Export())->get_source_counts();
        }
        $found = array();
        if (is_array($counts)) {
            foreach ($sources as $src) {
                $count = isset($counts[$src['slug']]) ? (int) $counts[$src['slug']] : 0;
                if ($count > 0) {
                    $found[] = array(
                        'slug' => $src['slug'],
                        'label' => $src['label'],
                        'count' => $count,
                    );
                }
            }
        } else {
            global $wpdb;
            foreach ($sources as $src) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in 10-minute transient below.
                $count = (int) $wpdb->get_var(
                    $wpdb->prepare(
                        "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key = %s AND meta_value <> ''",
                        $src['field']
                    )
                );
                if ($count > 0) {
                    $found[] = array(
                        'slug' => $src['slug'],
                        'label' => $src['label'],
                        'count' => $count,
                    );
                }
            }
        }
        set_transient('aiseo_detected_seo_plugins', $found, 10 * MINUTE_IN_SECONDS);
        return $found;
    }

    /**
     * Persist one wizard step.
     */
    public function save() {
        if (!isset($_POST['aiseo_setup_nonce']) || !current_user_can('aiseo_manage_settings')) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aiseo_setup_nonce'])), 'aiseo_setup')) {
            return;
        }
        $action = isset($_POST['aiseo_setup_action']) ? sanitize_key(wp_unslash($_POST['aiseo_setup_action'])) : '';
        if ($action === 'skip') {
            update_option('aiseo_setup_complete', 'skipped');
            wp_safe_redirect(admin_url('admin.php?page=aiseo'));
            exit;
        }
        $step = isset($_POST['aiseo_setup_step']) ? absint($_POST['aiseo_setup_step']) : 1;
        if ($action === 'save_mode') {
            $mode = isset($_POST['aiseo_ui_mode']) ? sanitize_key(wp_unslash($_POST['aiseo_ui_mode'])) : 'easy';
            if (!in_array($mode, array('easy', 'advanced'), true)) {
                $mode = 'easy';
            }
            update_option('aiseo_ui_mode', $mode);
            update_user_meta(get_current_user_id(), 'aiseo_ui_mode', $mode);
            $step = 2;
        } elseif ($action === 'save_representation') {
            $represents = isset($_POST['aiseo_site_represents']) ? sanitize_key(wp_unslash($_POST['aiseo_site_represents'])) : 'organization';
            if (!in_array($represents, array('organization', 'person'), true)) {
                $represents = 'organization';
            }
            update_option('aiseo_site_represents', $represents);
            if (isset($_POST['aiseo_schema_person_id'])) {
                update_option('aiseo_schema_person_id', absint($_POST['aiseo_schema_person_id']));
            }
            $details = get_option('aiseo_organization_details', array());
            if (!is_array($details)) {
                $details = array();
            }
            $details['name'] = isset($_POST['aiseo_org_name']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_name'])) : '';
            if (isset($_POST['aiseo_org_logo_id']) || isset($_POST['aiseo_logo_id'])) {
                $logo_id = isset($_POST['aiseo_org_logo_id']) ? absint($_POST['aiseo_org_logo_id']) : absint($_POST['aiseo_logo_id']);
                $details['logo_id'] = $logo_id;
                $logo_url = $logo_id ? wp_get_attachment_image_url($logo_id, 'full') : '';
                $details['logo_url'] = is_string($logo_url) ? esc_url_raw($logo_url) : '';
            }
            if (isset($_POST['aiseo_org_logo_url'])) {
                $posted_logo_url = esc_url_raw(wp_unslash($_POST['aiseo_org_logo_url']));
                if ($posted_logo_url !== '' || empty($details['logo_id'])) {
                    $details['logo_url'] = $posted_logo_url;
                }
            }
            update_option('aiseo_organization_details', $details);
            if (isset($_POST['aiseo_default_og_image'])) {
                update_option('aiseo_default_og_image', absint($_POST['aiseo_default_og_image']));
            } elseif (!empty($details['logo_id']) && !absint(get_option('aiseo_default_og_image', 0))) {
                update_option('aiseo_default_og_image', absint($details['logo_id']));
            }
            $step = 3;
        } elseif ($action === 'save_features') {
            $prev_sitemap = (string) get_option('aiseo_enable_sitemap', '1');
            $prev_llms = (string) get_option('aiseo_enable_llms', '1');
            $new_sitemap = isset($_POST['aiseo_enable_sitemap']) ? '1' : '0';
            $new_llms = isset($_POST['aiseo_enable_llms']) ? '1' : '0';
            update_option('aiseo_enable_schema', isset($_POST['aiseo_enable_schema']) ? '1' : '0');
            update_option('aiseo_enable_sitemap', $new_sitemap);
            update_option('aiseo_enable_llms', $new_llms);
            update_option('aiseo_enable_indexnow', isset($_POST['aiseo_enable_indexnow']) ? '1' : '0');
            update_option('aiseo_enable_social_tags', isset($_POST['aiseo_enable_social_tags']) ? '1' : '0');
            if ($prev_sitemap !== $new_sitemap || $prev_llms !== $new_llms) {
                delete_option('rewrite_rules');
            }
            $step = 4;
        } elseif ($action === 'save_homepage') {
            $home = new AISEO_Homepage_SEO();
            $home->update_settings(array(
                'home_title' => isset($_POST['aiseo_home_title']) ? sanitize_text_field(wp_unslash($_POST['aiseo_home_title'])) : '',
                'home_description' => isset($_POST['aiseo_home_description']) ? sanitize_textarea_field(wp_unslash($_POST['aiseo_home_description'])) : '',
            ));
            $step = 5;
        } elseif ($action === 'finish') {
            update_option('aiseo_setup_complete', '1');
            wp_safe_redirect(admin_url('admin.php?page=aiseo'));
            exit;
        } elseif ($action === 'next') {
            $step = min(5, $step + 1);
        }
        wp_safe_redirect(admin_url('admin.php?page=aiseo-setup&step=' . $step));
        exit;
    }

    /**
     * Wizard screen.
     */
    public function render() {
        if (!current_user_can('aiseo_manage_settings')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'seo-wordpress'));
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only wizard step navigation parameter.
        $step = isset($_GET['step']) ? absint($_GET['step']) : 1;
        if ($step < 1 || $step > 5) {
            $step = 1;
        }
        $view = AISEO_PLUGIN_DIR . 'admin/views/setup.php';
        if (file_exists($view)) {
            require $view;
        }
    }
}

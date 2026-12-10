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
    }

    /**
     * Detect if SEO metadata from another plugin is present for 1-click migration.
     *
     * @return array<int,array{slug:string,label:string}>
     */
    public static function detect_other_seo_plugins() {
        $cached = get_transient('aiseo_detected_seo_plugins');
        if (is_array($cached)) {
            return $cached;
        }
        global $wpdb;
        $sources = array(
            array('slug' => 'yoast', 'label' => 'Yoast SEO', 'field' => '_yoast_wpseo_title'),
            array('slug' => 'rankmath', 'label' => 'Rank Math', 'field' => 'rank_math_title'),
            array('slug' => 'aioseo', 'label' => 'All in One SEO', 'field' => '_aioseo_title'),
            array('slug' => 'seopress', 'label' => 'SEOPress', 'field' => '_seopress_titles_title'),
        );
        $found = array();
        foreach ($sources as $src) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Cached in 10-minute transient below.
            $exists = $wpdb->get_var(
                $wpdb->prepare(
                    "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key = %s LIMIT 1",
                    $src['field']
                )
            );
            if ($exists) {
                $found[] = array(
                    'slug' => $src['slug'],
                    'label' => $src['label'],
                );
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
        if ($action === 'save_advanced' || $action === 'save_easy') {
            $mode = ($action === 'save_advanced') ? 'advanced' : 'easy';
            update_option('aiseo_ui_mode', $mode);
            update_user_meta(get_current_user_id(), 'aiseo_ui_mode', $mode);
            $step = 2;
        } elseif ($action === 'save_mode') {
            if (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy' && $this->easy_site_name() !== '') {
                $this->ensure_easy_site_name();
                if ($this->easy_homepage_covered()) {
                    $this->finish_easy_setup();
                }
                $step = 4;
            } else {
                $step = 2;
            }
        } elseif ($action === 'save_representation') {
            $represents = isset($_POST['aiseo_site_represents']) ? sanitize_key(wp_unslash($_POST['aiseo_site_represents'])) : 'organization';
            if (!in_array($represents, array('organization', 'person'), true)) {
                $represents = 'organization';
            }
            update_option('aiseo_site_represents', $represents);
            $details = get_option('aiseo_organization_details', array());
            if (!is_array($details)) {
                $details = array();
            }
            $details['name'] = isset($_POST['aiseo_org_name']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_name'])) : '';
            update_option('aiseo_organization_details', $details);
            if (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy' && trim((string) $details['name']) !== '' && $this->easy_homepage_covered()) {
                $this->finish_easy_setup();
            }
            $step = (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy') ? 4 : 3;
        } elseif ($action === 'save_features') {
            update_option('aiseo_enable_schema', isset($_POST['aiseo_enable_schema']) ? '1' : '0');
            update_option('aiseo_enable_sitemap', isset($_POST['aiseo_enable_sitemap']) ? '1' : '0');
            update_option('aiseo_enable_llms', isset($_POST['aiseo_enable_llms']) ? '1' : '0');
            update_option('aiseo_enable_indexnow', isset($_POST['aiseo_enable_indexnow']) ? '1' : '0');
            update_option('aiseo_enable_social_tags', isset($_POST['aiseo_enable_social_tags']) ? '1' : '0');
            $step = 4;
        } elseif ($action === 'save_homepage') {
            $home = new AISEO_Homepage_SEO();
            $home->update_settings(array(
                'home_title' => isset($_POST['aiseo_home_title']) ? sanitize_text_field(wp_unslash($_POST['aiseo_home_title'])) : '',
                'home_description' => isset($_POST['aiseo_home_description']) ? sanitize_textarea_field(wp_unslash($_POST['aiseo_home_description'])) : '',
            ));
            if (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy') {
                if (get_option('show_on_front') === 'page' && class_exists('AISEO_Metabox')) {
                    $front_id = (int) get_option('page_on_front');
                    $front_post = $front_id ? get_post($front_id) : null;
                    if ($front_post instanceof WP_Post && current_user_can('edit_post', $front_id)) {
                        $metabox = new AISEO_Metabox();
                        $metabox->fill_empty_seo_fields($front_id, $front_post);
                    }
                }
                update_option('aiseo_setup_complete', '1');
                wp_safe_redirect(admin_url('admin.php?page=aiseo'));
                exit;
            }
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
     * Name search can use, from saved details or the WordPress site title.
     *
     * @return string
     */
    private function easy_site_name() {
        $details = get_option('aiseo_organization_details', array());
        $saved = (is_array($details) && isset($details['name'])) ? trim((string) $details['name']) : '';
        if ($saved !== '') {
            return $saved;
        }
        return trim(wp_strip_all_tags((string) get_bloginfo('name')));
    }

    /**
     * Keep the WordPress site title when Easy setup has not stored a name.
     */
    private function ensure_easy_site_name() {
        $name = $this->easy_site_name();
        if ($name === '') {
            return;
        }
        $details = get_option('aiseo_organization_details', array());
        if (!is_array($details)) {
            $details = array();
        }
        if (trim((string) (isset($details['name']) ? $details['name'] : '')) === '') {
            $details['name'] = sanitize_text_field($name);
            update_option('aiseo_organization_details', $details);
        }
        if (get_option('aiseo_site_represents', '') === '') {
            update_option('aiseo_site_represents', 'organization');
        }
    }

    /**
     * Whether the homepage already has a description Easy setup would accept.
     *
     * @return bool
     */
    private function easy_homepage_covered() {
        if (get_option('show_on_front') === 'page') {
            $front_id = (int) get_option('page_on_front');
            if (!$front_id) {
                return false;
            }
            $meta = get_post_meta($front_id, '_aiseo_meta_description', true);
            if (is_string($meta) && trim($meta) !== '') {
                return true;
            }
            if (!class_exists('AISEO_Title_Templates')) {
                return false;
            }
            $post = get_post($front_id);
            if (!$post instanceof WP_Post) {
                return false;
            }
            $templates = new AISEO_Title_Templates();
            return trim($templates->format_post_description($post)) !== '';
        }
        $home = class_exists('AISEO_Homepage_SEO') ? (new AISEO_Homepage_SEO())->get_settings() : array();
        $description = isset($home['home_description']) ? trim((string) $home['home_description']) : '';
        if ($description !== '') {
            return true;
        }
        return trim(wp_strip_all_tags((string) get_bloginfo('description'))) !== '';
    }

    /**
     * The one thing Easy setup still needs: name, homepage, or nothing.
     *
     * @return string
     */
    public function easy_setup_gap() {
        if ($this->easy_site_name() === '') {
            return 'name';
        }
        if (!$this->easy_homepage_covered()) {
            return 'homepage';
        }
        return '';
    }

    /**
     * Leave Easy setup when the site name and homepage are already covered.
     */
    private function finish_easy_setup() {
        if (get_option('show_on_front') === 'page' && class_exists('AISEO_Metabox')) {
            $front_id = (int) get_option('page_on_front');
            $front_post = $front_id ? get_post($front_id) : null;
            if ($front_post instanceof WP_Post && current_user_can('edit_post', $front_id)) {
                $metabox = new AISEO_Metabox();
                $metabox->fill_empty_seo_fields($front_id, $front_post);
            }
        }
        update_option('aiseo_setup_complete', '1');
        wp_safe_redirect(admin_url('admin.php?page=aiseo'));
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
        if (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy' && ($step === 3 || $step === 5)) {
            wp_safe_redirect(admin_url('admin.php?page=aiseo-setup&step=4'));
            exit;
        }
        $view = AISEO_PLUGIN_DIR . 'admin/views/setup.php';
        if (file_exists($view)) {
            require $view;
        }
    }
}

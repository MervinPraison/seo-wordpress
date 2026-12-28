<?php
/**
 * AISEO Admin Interface
 *
 * Main admin class that handles menu, tabs, and page rendering
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Admin {
    
    /**
     * Current active tab
     */
    private $active_tab;
    
    /**
     * Tab definitions
     */
    private $tabs;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->define_tabs();

        add_action('admin_menu', array($this, 'add_admin_menu'));
        add_action('current_screen', array($this, 'add_migration_help'));
        add_filter('plugin_row_meta', array($this, 'add_docs_link'), 10, 2);
        add_action('admin_enqueue_scripts', array($this, 'enqueue_admin_assets'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_gutenberg_assets'));
        add_action('wp_ajax_aiseo_admin_action', array($this, 'handle_ajax_request'));
        
        // Individual AJAX handlers for UI buttons
        add_action('wp_ajax_aiseo_create_post', array($this, 'ajax_create_post'));
        add_action('wp_ajax_aiseo_generate_title', array($this, 'ajax_generate_title'));
        add_action('wp_ajax_aiseo_generate_description', array($this, 'ajax_generate_description'));
        add_action('wp_ajax_aiseo_generate_keyword', array($this, 'ajax_generate_keyword'));
        add_action('wp_ajax_aiseo_analyze_content', array($this, 'ajax_analyze_post'));
        
        // Technical SEO handlers
        add_action('wp_ajax_aiseo_add_redirect', array($this, 'ajax_add_redirect'));
        add_action('wp_ajax_aiseo_list_redirects', array($this, 'ajax_list_redirects'));
        add_action('wp_ajax_aiseo_delete_redirect', array($this, 'ajax_delete_redirect'));
        add_action('admin_post_aiseo_export_redirects', array($this, 'handle_export_redirects'));
        add_action('admin_post_aiseo_import_redirects', array($this, 'handle_import_redirects'));
        add_action('admin_post_aiseo_migrate_redirects', array($this, 'handle_migrate_redirects'));
        add_action('wp_ajax_aiseo_optimize_permalinks', array($this, 'ajax_optimize_permalinks'));
        add_action('wp_ajax_aiseo_regenerate_sitemap', array($this, 'ajax_regenerate_sitemap'));
        add_action('wp_ajax_aiseo_generate_image_alt', array($this, 'ajax_generate_image_alt'));
        add_action('wp_ajax_aiseo_find_missing_alt', array($this, 'ajax_find_missing_alt'));
        add_action('wp_ajax_aiseo_generate_single_alt', array($this, 'ajax_generate_single_alt'));
        
        // Advanced tab handlers
        add_action('wp_ajax_aiseo_save_cpt_settings', array($this, 'ajax_save_cpt_settings'));
        add_action('wp_ajax_aiseo_generate_report', array($this, 'ajax_generate_report'));
        add_action('wp_ajax_aiseo_keyword_research', array($this, 'ajax_keyword_research'));
        add_action('wp_ajax_aiseo_generate_brief', array($this, 'ajax_generate_brief'));
        
        // AI Content additional features
        add_action('wp_ajax_aiseo_rewrite_content', array($this, 'ajax_rewrite_content'));
        add_action('wp_ajax_aiseo_content_suggestions', array($this, 'ajax_content_suggestions'));
        add_action('wp_ajax_aiseo_generate_outline', array($this, 'ajax_generate_outline'));
        add_action('wp_ajax_aiseo_generate_faq', array($this, 'ajax_generate_faq'));
        
        // SEO Tools additional features
        add_action('wp_ajax_aiseo_internal_linking', array($this, 'ajax_internal_linking'));
        add_action('wp_ajax_aiseo_meta_variations', array($this, 'ajax_meta_variations'));
        
        // Nonce refresh endpoint (no nonce check needed for getting a new nonce)
        add_action('wp_ajax_aiseo_refresh_nonce', array($this, 'ajax_refresh_nonce'));
        
        // SEO Improvement handlers
        add_action('wp_ajax_aiseo_improve_seo_meta', array($this, 'ajax_improve_seo_meta'));
        add_action('wp_ajax_aiseo_improve_content_block', array($this, 'ajax_improve_content_block'));
        
        // Bulk Operations
        add_action('wp_ajax_aiseo_import_seo', array($this, 'ajax_import_seo'));
        add_action('admin_post_aiseo_migration_standby', array($this, 'save_migration_standby'));
        add_action('wp_ajax_aiseo_import_json', array($this, 'ajax_import_json'));
        add_action('wp_ajax_aiseo_export_seo', array($this, 'ajax_export_seo'));
        add_action('wp_ajax_aiseo_save_title', array($this, 'ajax_save_title'));
        add_action('wp_ajax_aiseo_save_description', array($this, 'ajax_save_description'));
        add_action('wp_ajax_aiseo_save_keyword', array($this, 'ajax_save_keyword'));
        add_action('wp_ajax_aiseo_bulk_list_posts', array($this, 'ajax_bulk_list_posts'));
        add_action('wp_ajax_aiseo_bulk_save_rows', array($this, 'ajax_bulk_save_rows'));

        // AI Content live preview, Dashboard & Monitoring utilities, Post Search
        add_action('wp_ajax_aiseo_generate_content', array($this, 'ajax_generate_content'));
        add_action('wp_ajax_aiseo_clear_cache', array($this, 'ajax_clear_cache'));
        add_action('wp_ajax_aiseo_clear_404_log', array($this, 'ajax_clear_404_log'));
        add_action('wp_ajax_aiseo_dashboard_orphans', array($this, 'ajax_dashboard_orphans'));
        add_action('wp_ajax_aiseo_search_posts', array($this, 'ajax_search_posts'));

        // UI Mode & Quick Feature Toggles
        add_action('wp_ajax_aiseo_set_ui_mode', array($this, 'ajax_set_ui_mode'));
        add_action('wp_ajax_aiseo_toggle_feature', array($this, 'ajax_toggle_feature'));

        // WordPress 7.x Command Palette navigation
        add_action('admin_enqueue_scripts', array($this, 'enqueue_command_palette'), 20);
    }

    /**
     * Check whether the current user holds a capability (or any capability in a list).
     *
     * @param string|string[] $capability Single capability or array of acceptable capabilities.
     * @return bool
     */
    private static function user_has_any_cap($capability) {
        if (is_array($capability)) {
            foreach ($capability as $cap) {
                if (is_string($cap) && current_user_can($cap)) {
                    return true;
                }
            }
            return false;
        }
        return is_string($capability) && current_user_can($capability);
    }

    /**
     * Get the current user's preferred UI complexity mode ('easy' or 'advanced').
     *
     * @return string
     */
    public static function get_ui_mode() {
        $user_id = get_current_user_id();
        $mode = $user_id ? get_user_meta($user_id, 'aiseo_ui_mode', true) : '';
        if ($mode !== 'easy' && $mode !== 'advanced') {
            $mode = get_option('aiseo_ui_mode', 'easy');
        }
        return ($mode === 'advanced') ? 'advanced' : 'easy';
    }

    /**
     * Check whether an AI provider is ready via WordPress 7.0+ Connectors or OpenAI API key.
     *
     * @return bool
     */
    public static function ai_is_ready() {
        return AISEO_Helpers::is_ai_ready();
    }

    /**
     * AJAX: Persist Easy / Advanced UI mode per user.
     */
    public function ajax_set_ui_mode() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
        }
        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'easy';
        if (!in_array($mode, array('easy', 'advanced'), true)) {
            $mode = 'easy';
        }
        update_user_meta(get_current_user_id(), 'aiseo_ui_mode', $mode);
        wp_send_json_success(array('mode' => $mode));
    }

    /**
     * AJAX: Toggle one of the core SEO feature modules directly from Dashboard.
     */
    public function ajax_toggle_feature() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        if (!current_user_can('aiseo_manage_settings')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
        }
        $allowed = array(
            'aiseo_enable_schema',
            'aiseo_enable_sitemap',
            'aiseo_enable_llms',
            'aiseo_enable_indexnow',
            'aiseo_enable_social_tags',
        );
        $option = isset($_POST['option']) ? sanitize_key(wp_unslash($_POST['option'])) : '';
        if (!in_array($option, $allowed, true)) {
            wp_send_json_error(__('Invalid feature option.', 'seo-wordpress'), 400);
        }
        $enabled = !empty($_POST['enabled']) && sanitize_text_field(wp_unslash($_POST['enabled'])) !== '0';
        update_option($option, $enabled ? '1' : '0');
        if ($option === 'aiseo_enable_sitemap') {
            delete_option('rewrite_rules');
        }
        if (in_array($option, array('aiseo_enable_schema', 'aiseo_enable_schema_aggregation'), true)) {
            delete_transient('aiseo_schema_aggregation_doc');
        }
        wp_send_json_success(array(
            'option' => $option,
            'enabled' => $enabled,
        ));
    }

    /**
     * Register lightweight WordPress Command Palette (Cmd+K / Ctrl+K) commands.
     *
     * Only loads when wp-commands is already enqueued or on AISEO / block editor screens,
     * never forcing React/wp-commands onto unrelated classic wp-admin screens.
     *
     * @param string $hook Current admin page hook.
     */
    public function enqueue_command_palette($hook = '') {
        if (!current_user_can('edit_posts') || !wp_script_is('wp-commands', 'registered')) {
            return;
        }
        $is_aiseo_screen = is_string($hook) && strpos($hook, 'aiseo') !== false;
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        $is_block_editor = $screen && method_exists($screen, 'is_block_editor') && $screen->is_block_editor();
        if (!wp_script_is('wp-commands', 'enqueued') && !$is_aiseo_screen && !$is_block_editor) {
            return;
        }

        $commands = array(
            array(
                'name' => 'aiseo/dashboard',
                'label' => __('AISEO: Dashboard', 'seo-wordpress'),
                'searchLabel' => 'aiseo seo dashboard overview health score',
                'url' => admin_url('admin.php?page=aiseo&tab=dashboard'),
                'icon' => 'dashboard',
            ),
            array(
                'name' => 'aiseo/seo-tools',
                'label' => __('AISEO: SEO Tools & Content Analysis', 'seo-wordpress'),
                'searchLabel' => 'aiseo seo tools meta title description content analysis',
                'url' => admin_url('admin.php?page=aiseo&tab=seo-tools'),
                'icon' => 'search',
            ),
            array(
                'name' => 'aiseo/ai-content',
                'label' => __('AISEO: AI Content Studio', 'seo-wordpress'),
                'searchLabel' => 'aiseo ai post creator rewrite outline faq',
                'url' => admin_url('admin.php?page=aiseo&tab=ai-content'),
                'icon' => 'edit',
            ),
            array(
                'name' => 'aiseo/bulk',
                'label' => __('AISEO: Bulk Editor & Import/Export', 'seo-wordpress'),
                'searchLabel' => 'aiseo bulk import yoast rank math aioseo seopress export',
                'url' => admin_url('admin.php?page=aiseo&tab=bulk-operations'),
                'icon' => 'admin-page',
            ),
        );
        if (current_user_can('upload_files')) {
            $commands[] = array(
                'name' => 'aiseo/image-seo',
                'label' => __('AISEO: Image SEO & Alt Text', 'seo-wordpress'),
                'searchLabel' => 'aiseo image seo alt text missing images',
                'url' => admin_url('admin.php?page=aiseo-image-seo'),
                'icon' => 'images-alt2',
            );
        }
        if (current_user_can('aiseo_manage_redirects') || current_user_can('aiseo_manage_settings')) {
            $commands[] = array(
                'name' => 'aiseo/technical-seo',
                'label' => __('AISEO: Redirects & Sitemaps', 'seo-wordpress'),
                'searchLabel' => 'aiseo technical seo redirects 301 sitemap canonical',
                'url' => admin_url('admin.php?page=aiseo&tab=technical-seo'),
                'icon' => 'admin-tools',
            );
        }
        if (current_user_can('aiseo_manage_settings')) {
            $commands[] = array(
                'name' => 'aiseo/monitoring',
                'label' => __('AISEO: Monitoring & 404 Log', 'seo-wordpress'),
                'searchLabel' => 'aiseo monitoring gsc search console 404 backlinks competitors',
                'url' => admin_url('admin.php?page=aiseo&tab=monitoring'),
                'icon' => 'chart-line',
            );
            $commands[] = array(
                'name' => 'aiseo/settings',
                'label' => __('AISEO: Settings', 'seo-wordpress'),
                'searchLabel' => 'aiseo settings openai connectors schema sitemap robots',
                'url' => admin_url('admin.php?page=aiseo&tab=settings'),
                'icon' => 'admin-settings',
            );
            $commands[] = array(
                'name' => 'aiseo/advanced',
                'label' => __('AISEO: Advanced & Reports', 'seo-wordpress'),
                'searchLabel' => 'aiseo advanced reports keyword research content brief roles cpt',
                'url' => admin_url('admin.php?page=aiseo&tab=advanced'),
                'icon' => 'admin-generic',
            );
            $commands[] = array(
                'name' => 'aiseo/setup',
                'label' => __('AISEO: Setup Wizard', 'seo-wordpress'),
                'searchLabel' => 'aiseo setup wizard onboarding quick start',
                'url' => admin_url('admin.php?page=aiseo-setup'),
                'icon' => 'randomize',
            );
        }
        wp_enqueue_script(
            'aiseo-commands',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-commands.js',
            array('wp-commands', 'wp-data'),
            AISEO_VERSION,
            true
        );
        wp_localize_script('aiseo-commands', 'aiseoCommands', array(
            'commands' => $commands,
        ));
    }
    
    /**
     * AJAX: Refresh nonce
     * Returns a fresh nonce without requiring nonce verification
     */
    public function ajax_refresh_nonce() {
        check_ajax_referer('aiseo_refresh_nonce', 'nonce');
        if (!is_user_logged_in() || !current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }

        $new_nonce = wp_create_nonce('aiseo_admin_nonce');
        wp_send_json_success(array('nonce' => $new_nonce));
    }
    
    /**
     * Define all tabs
     */
    private function define_tabs() {
        $this->tabs = array(
            'dashboard' => array(
                'title' => __('Dashboard', 'seo-wordpress'),
                'icon' => 'dashicons-dashboard',
                'capability' => 'edit_posts',
                'callback' => array($this, 'render_dashboard_tab'),
            ),
            'settings' => array(
                'title' => __('Settings', 'seo-wordpress'),
                'icon' => 'dashicons-admin-settings',
                'capability' => 'aiseo_manage_settings',
                'callback' => array($this, 'render_settings_tab'),
            ),
            'technical-seo' => array(
                'title' => __('Technical SEO', 'seo-wordpress'),
                'icon' => 'dashicons-admin-tools',
                'capability' => array('aiseo_manage_redirects', 'aiseo_manage_settings'),
                'callback' => array($this, 'render_technical_seo_tab'),
            ),
            'seo-tools' => array(
                'title' => __('SEO Tools', 'seo-wordpress'),
                'icon' => 'dashicons-search',
                'capability' => 'edit_posts',
                'callback' => array($this, 'render_seo_tools_tab'),
            ),
            'bulk-operations' => array(
                'title' => __('Bulk Operations', 'seo-wordpress'),
                'icon' => 'dashicons-admin-page',
                'capability' => 'edit_posts',
                'callback' => array($this, 'render_bulk_operations_tab'),
            ),
            'monitoring' => array(
                'title' => __('Monitoring', 'seo-wordpress'),
                'icon' => 'dashicons-chart-line',
                'capability' => 'aiseo_manage_settings',
                'callback' => array($this, 'render_monitoring_tab'),
            ),
            'advanced' => array(
                'title' => __('Advanced', 'seo-wordpress'),
                'icon' => 'dashicons-admin-generic',
                'capability' => 'aiseo_manage_settings',
                'callback' => array($this, 'render_advanced_tab'),
            ),
            'ai-content' => array(
                'title' => __('AI Content', 'seo-wordpress'),
                'icon' => 'dashicons-edit',
                'capability' => 'edit_posts',
                'callback' => array($this, 'render_ai_content_tab'),
            ),
        );
    }
    
    /**
     * Get active tab from URL
     */
    private function get_active_tab() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab navigation.
        $requested = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : '';

        if ($requested && isset($this->tabs[$requested]) && self::user_has_any_cap($this->tabs[$requested]['capability'])) {
            return $requested;
        }

        foreach ($this->tabs as $tab_key => $tab) {
            if (self::user_has_any_cap($tab['capability'])) {
                return $tab_key;
            }
        }

        return 'dashboard';
    }
    
    /**
     * Add admin menu and sidebar navigation shortcuts.
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Praison AI SEO', 'seo-wordpress'),
            __('AISEO', 'seo-wordpress'),
            'edit_posts',
            'aiseo',
            array($this, 'render_admin_page'),
            'dashicons-chart-line',
            30
        );

        add_submenu_page(
            'aiseo',
            __('Dashboard', 'seo-wordpress'),
            __('Dashboard', 'seo-wordpress'),
            'edit_posts',
            'aiseo',
            array($this, 'render_admin_page')
        );

        $shortcuts = array(
            array(
                'title' => __('AI Content', 'seo-wordpress'),
                'cap' => 'edit_posts',
                'slug' => 'admin.php?page=aiseo&tab=ai-content',
            ),
            array(
                'title' => __('SEO Tools', 'seo-wordpress'),
                'cap' => 'edit_posts',
                'slug' => 'admin.php?page=aiseo&tab=seo-tools',
            ),
            array(
                'title' => __('Bulk Editor', 'seo-wordpress'),
                'cap' => 'edit_posts',
                'slug' => 'admin.php?page=aiseo&tab=bulk-operations',
            ),
            array(
                'title' => __('Technical SEO', 'seo-wordpress'),
                'cap' => current_user_can('aiseo_manage_redirects') ? 'aiseo_manage_redirects' : 'aiseo_manage_settings',
                'slug' => 'admin.php?page=aiseo&tab=technical-seo',
            ),
            array(
                'title' => __('Monitoring', 'seo-wordpress'),
                'cap' => 'aiseo_manage_settings',
                'slug' => 'admin.php?page=aiseo&tab=monitoring',
            ),
            array(
                'title' => __('Advanced', 'seo-wordpress'),
                'cap' => 'aiseo_manage_settings',
                'slug' => 'admin.php?page=aiseo&tab=advanced',
            ),
            array(
                'title' => __('Settings', 'seo-wordpress'),
                'cap' => 'aiseo_manage_settings',
                'slug' => 'admin.php?page=aiseo&tab=settings',
            ),
        );

        if (current_user_can('manage_options') || current_user_can('aiseo_manage_settings')) {
            $shortcuts[] = array(
                'title' => __('Migration', 'seo-wordpress'),
                'cap' => current_user_can('manage_options') ? 'manage_options' : 'aiseo_manage_settings',
                'slug' => 'admin.php?page=aiseo&tab=bulk-operations#aiseo-migration',
            );
        }

        foreach ($shortcuts as $shortcut) {
            add_submenu_page(
                'aiseo',
                $shortcut['title'],
                $shortcut['title'],
                $shortcut['cap'],
                $shortcut['slug']
            );
        }
    }
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        // Only load on AISEO pages (Setup Wizard loads its own lean assets in AISEO_Setup::enqueue).
        if (strpos($hook, 'aiseo') === false || $hook === 'aiseo_page_aiseo-setup') {
            return;
        }
        
        // Styles
        wp_enqueue_style(
            'aiseo-admin',
            AISEO_PLUGIN_URL . 'admin/css/aiseo-admin.css',
            array(),
            AISEO_VERSION
        );
        
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only admin tab selection for conditional asset enqueue.
        $tab = isset($_GET['tab']) ? sanitize_key(wp_unslash($_GET['tab'])) : 'dashboard';

        // Only load the heavy WordPress Media Library on Settings where logo/social pickers live.
        if ($tab === 'settings') {
            wp_enqueue_media();
        }
        wp_enqueue_script(
            'aiseo-admin',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-admin.js',
            array('jquery', 'wp-util'),
            AISEO_VERSION,
            true
        );
        
        // Localize script with nonce refresh support
        wp_localize_script('aiseo-admin', 'aiseoAdmin', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'nonce' => wp_create_nonce('aiseo_admin_nonce'),
            'refreshNonce' => wp_create_nonce('aiseo_refresh_nonce'),
            'nonceRefreshAction' => 'aiseo_refresh_nonce',
            'uiMode' => self::get_ui_mode(),
            'siteName' => get_bloginfo('name'),
            'siteTagline' => get_bloginfo('description'),
            'strings' => array(
                'generating' => __('Generating...', 'seo-wordpress'),
                'success' => __('Success!', 'seo-wordpress'),
                'error' => __('Error occurred', 'seo-wordpress'),
                'confirm' => __('Are you sure?', 'seo-wordpress'),
                'confirmClearCache' => __('Click again to clear caches', 'seo-wordpress'),
                'enterTargetUrl' => __('Please enter a target URL.', 'seo-wordpress'),
                'sessionExpired' => __('Session expired. Please refresh the page.', 'seo-wordpress'),
                'redirectAdded' => __('Redirect added.', 'seo-wordpress'),
                'featureOn' => __('Active', 'seo-wordpress'),
                'featureOff' => __('Off', 'seo-wordpress'),
                'saved' => __('Saved', 'seo-wordpress'),
                'unsavedChanges' => __('You have unsaved changes', 'seo-wordpress'),
                'easyModeEnabled' => __('Easy mode active — showing essentials.', 'seo-wordpress'),
                'advancedModeEnabled' => __('Advanced mode active — all power tools shown.', 'seo-wordpress'),
            ),
        ));

        if ($tab === 'bulk-operations') {
            wp_enqueue_script(
                'aiseo-bulk',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-bulk.js',
                array('jquery', 'aiseo-admin', 'aiseo-backup-reader'),
                AISEO_VERSION,
                true
            );
            wp_enqueue_script(
                'aiseo-backup-reader',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-backup-reader.js',
                array(),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-bulk', 'aiseoBulk', array(
                'canPageBackup' => current_user_can('manage_options'),
                'migrationScope' => get_current_blog_id() . ':' . get_current_user_id(),
                'i18n' => array(
                    'selectPosts' => __('Please select at least one post', 'seo-wordpress'),
                    'processing' => __('Processing', 'seo-wordpress'),
                    'of' => __('of', 'seo-wordpress'),
                    'complete' => __('Complete! Review and approve changes below.', 'seo-wordpress'),
                    'analysisComplete' => __('Analysis complete! Review scores below.', 'seo-wordpress'),
                    'selectSave' => __('Please select at least one item to save', 'seo-wordpress'),
                    'saving' => __('Saving...', 'seo-wordpress'),
                    'saveApproved' => __('Save Approved Changes', 'seo-wordpress'),
                    'saveAllModified' => __('Save All Modified', 'seo-wordpress'),
                    'saved' => __('Saved', 'seo-wordpress'),
                    'modified' => __('Modified', 'seo-wordpress'),
                    'selected' => __('selected', 'seo-wordpress'),
                    'changes' => __('changes successfully!', 'seo-wordpress'),
                    'title' => __('Title', 'seo-wordpress'),
                    'description' => __('Description', 'seo-wordpress'),
                    'keyword' => __('Focus Keyword', 'seo-wordpress'),
                    'analysis' => __('Analysis', 'seo-wordpress'),
                    'newField' => __('New', 'seo-wordpress'),
                    'untitled' => __('(no title)', 'seo-wordpress'),
                    'enterDesc' => __('Enter meta description...', 'seo-wordpress'),
                    'enterKeyword' => __('Focus keyword...', 'seo-wordpress'),
                    'generateRowAi' => __('Generate SEO title and description with AI', 'seo-wordpress'),
                    'aiFill' => __('AI Fill', 'seo-wordpress'),
                    'generating' => __('Generating...', 'seo-wordpress'),
                    'rowGenerated' => __('AI draft filled — click Save All Modified to apply.', 'seo-wordpress'),
                    'loading' => __('Loading posts...', 'seo-wordpress'),
                    'loadError' => __('Could not load posts.', 'seo-wordpress'),
                    'noPostsFound' => __('No posts match the current filter.', 'seo-wordpress'),
                    'items' => __('items', 'seo-wordpress'),
                    'previous' => __('Previous', 'seo-wordpress'),
                    'next' => __('Next', 'seo-wordpress'),
                    'error' => __('Error', 'seo-wordpress'),
                    'unknownError' => __('Unknown error', 'seo-wordpress'),
                    'noResults' => __('No results to display.', 'seo-wordpress'),
                    'sessionError' => __('Session Error: Please log out and log back in to WordPress', 'seo-wordpress'),
                    'connectionError' => __('Connection error', 'seo-wordpress'),
                    'importConfirm' => __('Import SEO data from this plugin? This may take a few minutes.', 'seo-wordpress'),
                    'confirmImport' => __('Click again to import', 'seo-wordpress'),
                    'import' => __('Import', 'seo-wordpress'),
                    'importing' => __('Importing...', 'seo-wordpress'),
                    'importPreview' => __('Previewing import...', 'seo-wordpress'),
                    'importPreviewReady' => __('Preview ready. No data was written.', 'seo-wordpress'),
                    'importApply' => __('Apply this import', 'seo-wordpress'),
                    'importComplete' => __('Import finished.', 'seo-wordpress'),
                    'importBatch' => __('Post batches completed:', 'seo-wordpress'),
                    'importResume' => __('Retry current batch', 'seo-wordpress'),
                    'importPause' => __('Pause after this batch', 'seo-wordpress'),
                    'importPaused' => __('Paused. Resume from the last completed batch.', 'seo-wordpress'),
                    'importResumePaused' => __('Resume migration', 'seo-wordpress'),
                    'importRecovered' => __('Saved progress was found for this tab. Resume from the last completed batch.', 'seo-wordpress'),
                    'importDiscard' => __('Discard saved progress', 'seo-wordpress'),
                    'importDiscarded' => __('Saved progress was discarded. Changes already applied are kept.', 'seo-wordpress'),
                    'importModePreview' => __('Preview', 'seo-wordpress'),
                    'importModeApply' => __('Apply', 'seo-wordpress'),
                    'importInterruptedApply' => __('A request can save fields before its response is interrupted. Those fields may appear as already matching after you resume.', 'seo-wordpress'),
                    'importEarlierReviewRows' => __('The results include totals from before the reload. The CSV and example records cover the batches completed since the reload.', 'seo-wordpress'),
                    'importInterrupted' => __('This step did not finish. Completed batches are kept.', 'seo-wordpress'),
                    'importSettingsStage' => __('Processing author, taxonomy, template and site settings selections…', 'seo-wordpress'),
                    'importPostCount' => __('Posts', 'seo-wordpress'),
                    'importTermCount' => __('Taxonomy terms', 'seo-wordpress'),
                    'importTemplateCount' => __('Default templates', 'seo-wordpress'),
                    'importAuthorCount' => __('Authors', 'seo-wordpress'),
                    'importSettingCount' => __('Site settings', 'seo-wordpress'),
                    'importReviewDownload' => __('Download post review CSV', 'seo-wordpress'),
                    'importFieldReport' => __('Field report', 'seo-wordpress'),
                    'importExamples' => __('Example records', 'seo-wordpress'),
                    'importChanged' => __('Changed', 'seo-wordpress'),
                    'importPlanned' => __('Will change', 'seo-wordpress'),
                    'importPreserved' => __('Preserved', 'seo-wordpress'),
                    'importUnchanged' => __('Already matches', 'seo-wordpress'),
                    'importReview' => __('Needs manual review', 'seo-wordpress'),
                    'importFailedFields' => __('Failed', 'seo-wordpress'),
                    'importUnsupported' => __('This source does not support the following selected data:', 'seo-wordpress'),
                    'selectJsonFile' => __('Please choose a JSON backup file to import.', 'seo-wordpress'),
                    'imported' => __('Imported', 'seo-wordpress'),
                    'itemsFrom' => __('items from', 'seo-wordpress'),
                    'importFailed' => __('Import failed', 'seo-wordpress'),
                    'preparing' => __('Preparing export...', 'seo-wordpress'),
                    'noExport' => __('No data to export.', 'seo-wordpress'),
                    'exportFailed' => __('Export failed', 'seo-wordpress'),
                    'backupRequestFailed' => __('Could not finish this backup step.', 'seo-wordpress'),
                    'backupResume' => __('Resume', 'seo-wordpress'),
                    'backupStop' => __('Stop', 'seo-wordpress'),
                    'backupPaused' => __('Paused. You can resume while this page stays open.', 'seo-wordpress'),
                    'backupChecking' => __('Checking backup file…', 'seo-wordpress'),
                    'backupPostTooLarge' => __('A single backup record exceeds the browser restore limit. Restore the file with WP-CLI.', 'seo-wordpress'),
                    'backupInvalid' => __('This file is not a complete AISEO JSON backup.', 'seo-wordpress'),
                    'backupOverwriteReview' => __('Fields in the backup can replace existing values. Keep a current backup before restoring.', 'seo-wordpress'),
                    'backupPreserveReview' => __('Existing populated fields will be preserved.', 'seo-wordpress'),
                    'backupFileReady' => __('post records checked. Nothing has been written.', 'seo-wordpress'),
                    'backupNoRows' => __('The backup contains no post records.', 'seo-wordpress'),
                    'backupApply' => __('Restore checked file', 'seo-wordpress'),
                    'backupCancel' => __('Cancel', 'seo-wordpress'),
                    'backupRestoreDone' => __('Restore finished.', 'seo-wordpress'),
                    'backupProcessed' => __('records processed', 'seo-wordpress'),
                    'backupUpdated' => __('updated', 'seo-wordpress'),
                    'backupSkipped' => __('skipped', 'seo-wordpress'),
                    'backupFailed' => __('failed', 'seo-wordpress'),
                    'backupRestoreStopped' => __('Restore stopped. Changes already applied are kept.', 'seo-wordpress'),
                    'backupPrepared' => __('post records prepared', 'seo-wordpress'),
                    'backupDownloadReady' => __('Backup download started.', 'seo-wordpress'),
                    'backupFormatChanged' => __('The backup format changed during export. Stop and start a new export.', 'seo-wordpress'),
                    'backupExportStopped' => __('Export stopped. No incomplete backup was saved.', 'seo-wordpress'),
                    'backupFileSaved' => __('Backup saved to the chosen file.', 'seo-wordpress'),
                    'backupFileError' => __('Could not save to the chosen file. Try again or use Export to JSON.', 'seo-wordpress'),
                ),
            ));
        }
        if ($tab === 'technical-seo') {
            wp_enqueue_script(
                'aiseo-technical',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-technical.js',
                array('jquery', 'aiseo-admin'),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-technical', 'aiseoTechnical', array(
                'i18n' => array(
                    'loading' => __('Loading redirects...', 'seo-wordpress'),
                    'from' => __('From URL', 'seo-wordpress'),
                    'to' => __('To URL', 'seo-wordpress'),
                    'type' => __('Type', 'seo-wordpress'),
                    'regex' => __('Regex', 'seo-wordpress'),
                    'hits' => __('Hits', 'seo-wordpress'),
                    'actions' => __('Actions', 'seo-wordpress'),
                    'yes' => __('Yes', 'seo-wordpress'),
                    'no' => __('No', 'seo-wordpress'),
                    'delete' => __('Delete', 'seo-wordpress'),
                    'items' => __('items', 'seo-wordpress'),
                    'previous' => __('Previous', 'seo-wordpress'),
                    'next' => __('Next', 'seo-wordpress'),
                    'of' => __('of', 'seo-wordpress'),
                    'none' => __('No redirects found. Create one above to get started.', 'seo-wordpress'),
                    'loadError' => __('Error loading redirects.', 'seo-wordpress'),
                    'invalidUrl' => __('Destination URL must start with /, http://, or https://.', 'seo-wordpress'),
                    'adding' => __('Adding...', 'seo-wordpress'),
                    'added' => __('Redirect added.', 'seo-wordpress'),
                    'addRedirect' => __('Add Redirect', 'seo-wordpress'),
                    'deleteConfirm' => __('Are you sure you want to delete this redirect?', 'seo-wordpress'),
                    'deleteConfirmShort' => __('Click again to delete', 'seo-wordpress'),
                    'deleting' => __('Deleting...', 'seo-wordpress'),
                    'error' => __('Error', 'seo-wordpress'),
                    'regenerating' => __('Regenerating...', 'seo-wordpress'),
                    'sitemapOk' => __('Sitemap regenerated successfully!', 'seo-wordpress'),
                    'regenerate' => __('Regenerate Sitemap', 'seo-wordpress'),
                    'searching' => __('Searching...', 'seo-wordpress'),
                    'searchingImages' => __('Searching for images without alt text...', 'seo-wordpress'),
                    'found' => __('Found', 'seo-wordpress'),
                    'missingAlt' => __('images without alt text:', 'seo-wordpress'),
                    'image' => __('Image', 'seo-wordpress'),
                    'post' => __('Post', 'seo-wordpress'),
                    'generateAlt' => __('Generate Alt', 'seo-wordpress'),
                    'editPost' => __('Edit Post', 'seo-wordpress'),
                    'allHaveAlt' => __('All images have alt text.', 'seo-wordpress'),
                    'findMissing' => __('Find Images Missing Alt Text', 'seo-wordpress'),
                    'generateAllConfirm' => __('Generate alt text for all images? This may take a while.', 'seo-wordpress'),
                    'generating' => __('Generating...', 'seo-wordpress'),
                    'progress' => __('Generating Alt Text Progress', 'seo-wordpress'),
                    'status' => __('Status', 'seo-wordpress'),
                    'completed' => __('Completed', 'seo-wordpress'),
                    'failed' => __('Failed', 'seo-wordpress'),
                    'noImages' => __('No images found that need alt text.', 'seo-wordpress'),
                    'generateAll' => __('Generate Alt Text for All Images', 'seo-wordpress'),
                ),
            ));
        }
        if ($tab === 'seo-tools') {
            wp_enqueue_script(
                'aiseo-seo-tools',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-seo-tools.js',
                array('jquery', 'aiseo-admin'),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-seo-tools', 'aiseoSeoTools', array(
                'i18n' => array(
                    'selectPost' => __('Please select a post first', 'seo-wordpress'),
                    'selectPostOption' => __('-- Select a post --', 'seo-wordpress'),
                    'generating' => __('Generating...', 'seo-wordpress'),
                    'failed' => __('Failed to generate', 'seo-wordpress'),
                    'connectionError' => __('Connection error', 'seo-wordpress'),
                    'generateTitle' => __('Generate Title', 'seo-wordpress'),
                    'generateDescription' => __('Generate Description', 'seo-wordpress'),
                    'generateKeyword' => __('Generate Keyword', 'seo-wordpress'),
                    'analyzing' => __('Analyzing...', 'seo-wordpress'),
                    'analysisResults' => __('Analysis Results', 'seo-wordpress'),
                    'seoScore' => __('SEO Score', 'seo-wordpress'),
                    'failedAnalyze' => __('Failed to analyze', 'seo-wordpress'),
                    'analyzeContent' => __('Analyze Content', 'seo-wordpress'),
                    'gettingSuggestions' => __('Getting suggestions...', 'seo-wordpress'),
                    'untitled' => __('Untitled', 'seo-wordpress'),
                    'noSuggestions' => __('No suggestions found', 'seo-wordpress'),
                    'getLinking' => __('Get Linking Suggestions', 'seo-wordpress'),
                    'characters' => __('characters', 'seo-wordpress'),
                    'noVariations' => __('No variations generated. Try a different post.', 'seo-wordpress'),
                    'generateTitleVariations' => __('Generate Title Variations', 'seo-wordpress'),
                    'generateDescVariations' => __('Generate Description Variations', 'seo-wordpress'),
                ),
            ));
        }
        if ($tab === 'ai-content') {
            wp_enqueue_script(
                'aiseo-ai-content',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-ai-content.js',
                array('jquery', 'aiseo-admin'),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-ai-content', 'aiseoAiContent', array(
                'i18n' => array(
                    'enterTopic' => __('Please enter a topic', 'seo-wordpress'),
                    'generating' => __('Generating Content...', 'seo-wordpress'),
                    'error' => __('Error:', 'seo-wordpress'),
                    'failedContent' => __('Failed to generate content', 'seo-wordpress'),
                    'connectionError' => __('Connection error', 'seo-wordpress'),
                    'timeout60' => __('Request timed out (60s). Please try again with shorter content.', 'seo-wordpress'),
                    'generatePost' => __('Generate Post', 'seo-wordpress'),
                    'noContent' => __('No content to create post from', 'seo-wordpress'),
                    'creating' => __('Creating Post...', 'seo-wordpress'),
                    'success' => __('Success!', 'seo-wordpress'),
                    'postCreated' => __('Post created!', 'seo-wordpress'),
                    'editPost' => __('Edit post', 'seo-wordpress'),
                    'errorOccurred' => __('Error occurred', 'seo-wordpress'),
                    'timeout30' => __('Request timed out (30s). The post may still be creating in the background.', 'seo-wordpress'),
                    'createPost' => __('Create Post', 'seo-wordpress'),
                    'enterRewrite' => __('Please enter content to rewrite', 'seo-wordpress'),
                    'rewriting' => __('Rewriting...', 'seo-wordpress'),
                    'unexpectedFormat' => __('Rewrite completed but content format is unexpected.', 'seo-wordpress'),
                    'rewriteFailed' => __('Rewrite failed', 'seo-wordpress'),
                    'rewriteContent' => __('Rewrite Content', 'seo-wordpress'),
                    'gettingSuggestions' => __('Getting suggestions...', 'seo-wordpress'),
                    'noSuggestions' => __('No suggestions generated. Try a different topic.', 'seo-wordpress'),
                    'failedSuggestions' => __('Failed to get suggestions', 'seo-wordpress'),
                    'getSuggestions' => __('Get Suggestions', 'seo-wordpress'),
                    'failedOutline' => __('Failed to generate outline', 'seo-wordpress'),
                    'introduction' => __('Introduction', 'seo-wordpress'),
                    'mainSections' => __('Main Sections', 'seo-wordpress'),
                    'section' => __('Section', 'seo-wordpress'),
                    'conclusion' => __('Conclusion', 'seo-wordpress'),
                    'cta' => __('Call to Action', 'seo-wordpress'),
                    'emptyOutline' => __('No outline generated. Try a different topic or check your API key.', 'seo-wordpress'),
                    'generateOutline' => __('Generate Outline', 'seo-wordpress'),
                    'enterContent' => __('Please enter content', 'seo-wordpress'),
                    'failedFaq' => __('Failed to generate FAQs', 'seo-wordpress'),
                    'noQuestion' => __('No question', 'seo-wordpress'),
                    'noAnswer' => __('No answer', 'seo-wordpress'),
                    'emptyFaq' => __('No FAQs generated. Try different content or check your API key.', 'seo-wordpress'),
                    'generateFaqs' => __('Generate FAQs', 'seo-wordpress'),
                    'copied' => __('Copied!', 'seo-wordpress'),
                    'generatedFrom' => __('Generated from', 'seo-wordpress'),
                    'serverError' => __('Server error (500). Check if the post was created anyway.', 'seo-wordpress'),
                ),
            ));
        }
        if ($tab === 'monitoring') {
            wp_enqueue_script(
                'aiseo-monitoring',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-monitoring.js',
                array('jquery', 'aiseo-admin'),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-monitoring', 'aiseoMonitoring', array(
                'restUrl' => rest_url('aiseo/v1/'),
                'restNonce' => wp_create_nonce('wp_rest'),
                'ajaxUrl' => admin_url('admin-ajax.php'),
                'nonce' => wp_create_nonce('aiseo_admin_nonce'),
                'i18n' => array(
                    'loading' => __('Loading...', 'seo-wordpress'),
                    'adding' => __('Adding...', 'seo-wordpress'),
                    'checking' => __('Checking...', 'seo-wordpress'),
                    'analyzing' => __('Analyzing...', 'seo-wordpress'),
                    'comparing' => __('Comparing...', 'seo-wordpress'),
                    'removing' => __('Removing...', 'seo-wordpress'),
                    'clearing' => __('Clearing...', 'seo-wordpress'),
                    'redirectCreated' => __('301 redirect created.', 'seo-wordpress'),
                    'logCleared' => __('404 log cleared.', 'seo-wordpress'),
                    'confirmClear404' => __('Click again to confirm clearing all 404 log entries.', 'seo-wordpress'),
                    'confirmRemove' => __('Click again to confirm removal.', 'seo-wordpress'),
                    'backlinkAdded' => __('Backlink added.', 'seo-wordpress'),
                    'backlinkRemoved' => __('Backlink removed.', 'seo-wordpress'),
                    'backlinkChecked' => __('Backlink status updated.', 'seo-wordpress'),
                    'noBacklinks' => __('No backlinks tracked yet.', 'seo-wordpress'),
                    'competitorAdded' => __('Competitor added.', 'seo-wordpress'),
                    'competitorRemoved' => __('Competitor removed.', 'seo-wordpress'),
                    'competitorAnalyzed' => __('Competitor analysis complete.', 'seo-wordpress'),
                    'noCompetitors' => __('No competitors tracked yet.', 'seo-wordpress'),
                    'no404s' => __('No 404 errors logged.', 'seo-wordpress'),
                    'enterUrl' => __('Please enter a valid http(s) URL.', 'seo-wordpress'),
                    'disavowExported' => __('Disavow file downloaded.', 'seo-wordpress'),
                    'clear404Log' => __('Clear 404 Log', 'seo-wordpress'),
                    'addBacklink' => __('Add Backlink', 'seo-wordpress'),
                    'check' => __('Check', 'seo-wordpress'),
                    'checkAll' => __('Check All', 'seo-wordpress'),
                    'remove' => __('Remove', 'seo-wordpress'),
                    'exportDisavow' => __('Export Disavow', 'seo-wordpress'),
                    'dofollow' => __('Dofollow', 'seo-wordpress'),
                    'nofollow' => __('Nofollow', 'seo-wordpress'),
                    'addCompetitor' => __('Add Competitor', 'seo-wordpress'),
                    'analyze' => __('Analyze', 'seo-wordpress'),
                    'compare' => __('Compare', 'seo-wordpress'),
                    'notAnalyzed' => __('Not analyzed yet', 'seo-wordpress'),
                    'comparisonTitle' => __('Side-by-Side Comparison:', 'seo-wordpress'),
                    'close' => __('Close', 'seo-wordpress'),
                    'metric' => __('Metric', 'seo-wordpress'),
                    'yourPage' => __('Your Page', 'seo-wordpress'),
                    'competitor' => __('Competitor', 'seo-wordpress'),
                    'difference' => __('Difference', 'seo-wordpress'),
                    'titleLength' => __('Title Length (chars)', 'seo-wordpress'),
                    'descriptionLength' => __('Meta Description Length (chars)', 'seo-wordpress'),
                    'wordCount' => __('Word Count', 'seo-wordpress'),
                    'h1Count' => __('H1 Headings', 'seo-wordpress'),
                    'imageCount' => __('Images', 'seo-wordpress'),
                    'linkCount' => __('Links', 'seo-wordpress'),
                    'competitorTitle' => __('Competitor Title:', 'seo-wordpress'),
                    'competitorDescription' => __('Competitor Description:', 'seo-wordpress'),
                    'recommendations' => __('Recommendations', 'seo-wordpress'),
                    'runAnalyzeFirst' => __('Run Analyze first before comparing.', 'seo-wordpress'),
                    'error' => __('Request failed. Please try again.', 'seo-wordpress'),
                ),
            ));
        }
        if ($tab === 'advanced') {
            wp_enqueue_script(
                'aiseo-advanced',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-advanced.js',
                array('jquery', 'aiseo-admin'),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-advanced', 'aiseoAdvanced', array(
                'i18n' => array(
                    'saving' => __('Saving...', 'seo-wordpress'),
                    'saved' => __('Settings saved successfully!', 'seo-wordpress'),
                    'error' => __('Error', 'seo-wordpress'),
                    'saveSettings' => __('Save Post Type Settings', 'seo-wordpress'),
                    'enterKeyword' => __('Please enter a keyword', 'seo-wordpress'),
                    'researching' => __('Researching...', 'seo-wordpress'),
                    'suggestionsFor' => __('Keyword Suggestions for:', 'seo-wordpress'),
                    'researchKeyword' => __('Research Keyword', 'seo-wordpress'),
                    'generating' => __('Generating...', 'seo-wordpress'),
                    'reportTitle' => __('SEO Report Generated', 'seo-wordpress'),
                    'metric' => __('Metric', 'seo-wordpress'),
                    'value' => __('Value', 'seo-wordpress'),
                    'postsAnalyzed' => __('Posts Analyzed', 'seo-wordpress'),
                    'totalPosts' => __('Total Published Posts', 'seo-wordpress'),
                    'postsWithSeo' => __('Posts with SEO Metadata', 'seo-wordpress'),
                    'metadataGenerated' => __('Metadata Generated', 'seo-wordpress'),
                    'aiPosts' => __('AI Posts Created', 'seo-wordpress'),
                    'apiRequests' => __('API Requests', 'seo-wordpress'),
                    'connectionError' => __('Connection error', 'seo-wordpress'),
                    'generateReport' => __('Generate Full Report', 'seo-wordpress'),
                    'noReport' => __('No report data available', 'seo-wordpress'),
                    'reportHeading' => __('AISEO SEO Report', 'seo-wordpress'),
                    'generated' => __('Generated', 'seo-wordpress'),
                    'recentScores' => __('Recent Post Scores', 'seo-wordpress'),
                    'postTitle' => __('Post Title', 'seo-wordpress'),
                    'seoScore' => __('SEO Score', 'seo-wordpress'),
                    'enterTopic' => __('Please enter a topic', 'seo-wordpress'),
                    'generatingBrief' => __('Generating Brief...', 'seo-wordpress'),
                    'targetKeywords' => __('Target keywords', 'seo-wordpress'),
                    'wordCount' => __('Recommended word count', 'seo-wordpress'),
                    'structure' => __('Content structure', 'seo-wordpress'),
                    'keyTopics' => __('Key topics', 'seo-wordpress'),
                    'seoTips' => __('SEO tips', 'seo-wordpress'),
                    'failedBrief' => __('Failed to generate brief', 'seo-wordpress'),
                    'generateBrief' => __('Generate Content Brief', 'seo-wordpress'),
                    'noBrief' => __('No brief content to create post from', 'seo-wordpress'),
                    'creating' => __('Creating Post...', 'seo-wordpress'),
                    'postCreated' => __('Post created. ', 'seo-wordpress'),
                    'editPost' => __('Edit post', 'seo-wordpress'),
                    'fromBrief' => __('Generated from Content Brief', 'seo-wordpress'),
                    'createFromBrief' => __('Create Post from Brief', 'seo-wordpress'),
                ),
            ));
        }
    }
    
    /**
     * Enqueue Gutenberg block editor assets
     */
    public function enqueue_gutenberg_assets() {
        $screen = function_exists('get_current_screen') ? get_current_screen() : null;
        if ($screen && !empty($screen->post_type)) {
            $public_types = get_post_types(array('public' => true), 'names');
            unset($public_types['attachment']);
            $enabled_types = get_option('aiseo_enabled_post_types', null);
            if (!is_array($enabled_types)) {
                $enabled_types = get_option('aiseo_sitemap_post_types', null);
            }
            $allowed_types = is_array($enabled_types)
                ? array_values(array_intersect($public_types, $enabled_types))
                : array_values($public_types);
            if (!in_array($screen->post_type, $allowed_types, true)) {
                return;
            }
        }

        // Load lean editor/sidebar styles instead of the full admin dashboard stylesheet.
        wp_enqueue_style(
            'aiseo-metabox',
            AISEO_PLUGIN_URL . 'css/aiseo-admin.css',
            array(),
            AISEO_VERSION
        );
        // Enqueue the rewrite button script
        wp_enqueue_script(
            'aiseo-gutenberg-rewrite',
            AISEO_PLUGIN_URL . 'admin/js/gutenberg-rewrite-button.js',
            array('wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-hooks', 'wp-i18n', 'wp-compose', 'wp-block-editor'),
            AISEO_VERSION,
            true
        );
        
        // Enqueue the SEO improver script
        wp_enqueue_script(
            'aiseo-seo-improver',
            AISEO_PLUGIN_URL . 'admin/js/gutenberg-seo-improver.js',
            array('wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n'),
            AISEO_VERSION,
            true
        );
        
        // Localize scripts with nonce
        wp_localize_script('aiseo-gutenberg-rewrite', 'aiseoGutenbergData', array(
            'nonce' => wp_create_nonce('aiseo_admin_nonce'),
            'ajaxUrl' => admin_url('admin-ajax.php')
        ));
        
        wp_localize_script('aiseo-seo-improver', 'aiseoSEOImprover', array(
            'nonce' => wp_create_nonce('aiseo_admin_nonce'),
            'ajaxUrl' => admin_url('admin-ajax.php')
        ));

        if (!wp_script_is('aiseo-live-analyzer', 'registered')) {
            wp_register_script(
                'aiseo-live-analyzer',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-live-analyzer.js',
                array(),
                AISEO_VERSION,
                true
            );
        }

        wp_enqueue_script(
            'aiseo-gutenberg-sidebar',
            AISEO_PLUGIN_URL . 'admin/js/gutenberg-seo-sidebar.js',
            array('wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch', 'aiseo-live-analyzer'),
            AISEO_VERSION,
            true
        );

        if (function_exists('wp_set_script_translations')) {
            wp_set_script_translations('aiseo-gutenberg-sidebar', 'seo-wordpress');
            wp_set_script_translations('aiseo-gutenberg-rewrite', 'seo-wordpress');
            wp_set_script_translations('aiseo-seo-improver', 'seo-wordpress');
            wp_set_script_translations('aiseo-live-analyzer', 'seo-wordpress');
        }

        $separator = '|';
        if (class_exists('AISEO_Title_Templates')) {
            $templates_helper = new AISEO_Title_Templates();
            if (method_exists($templates_helper, 'get_templates')) {
                $templates_data = $templates_helper->get_templates();
                if (is_array($templates_data) && !empty($templates_data['separator'])) {
                    $separator = (string) $templates_data['separator'];
                }
            }
        }

        wp_localize_script('aiseo-gutenberg-sidebar', 'aiseoSidebar', array(
            'ajaxUrl' => admin_url('admin-ajax.php'),
            'openSeoPanel' => AISEO_Metabox::should_open_seo_panel(),
            'metaboxNonce' => wp_create_nonce('aiseo_metabox_nonce'),
            'nonce' => wp_create_nonce('aiseo_admin_nonce'),
            'aiReady' => class_exists('AISEO_Helpers') && method_exists('AISEO_Helpers', 'is_ai_ready') ? AISEO_Helpers::is_ai_ready() : self::ai_is_ready(),
            'canRedirect' => current_user_can('aiseo_manage_settings') || current_user_can('aiseo_manage_redirects'),
            'siteUrl' => home_url('/'),
            'siteName' => get_bloginfo('name'),
            'separator' => $separator,
        ));
    }
    
    /**
     * Render unified WordPress-native shell header and navigation bar.
     *
     * Shared across all AISEO admin screens (including Image SEO).
     *
     * @param string $active_key Active tab slug or 'image-seo'.
     */
    public static function render_shell_header($active_key = 'dashboard') {
        $ui_mode = self::get_ui_mode();
        $ai_ready = self::ai_is_ready();

        $primary_nav = array(
            'dashboard' => array(
                'title' => __('Dashboard', 'seo-wordpress'),
                'icon' => 'dashicons-dashboard',
                'cap' => 'edit_posts',
                'url' => admin_url('admin.php?page=aiseo&tab=dashboard'),
            ),
            'seo-tools' => array(
                'title' => __('SEO Tools', 'seo-wordpress'),
                'icon' => 'dashicons-search',
                'cap' => 'edit_posts',
                'url' => admin_url('admin.php?page=aiseo&tab=seo-tools'),
            ),
            'ai-content' => array(
                'title' => __('AI Content', 'seo-wordpress'),
                'icon' => 'dashicons-edit',
                'cap' => 'edit_posts',
                'url' => admin_url('admin.php?page=aiseo&tab=ai-content'),
            ),
            'image-seo' => array(
                'title' => __('Image SEO', 'seo-wordpress'),
                'icon' => 'dashicons-format-image',
                'cap' => 'upload_files',
                'url' => admin_url('admin.php?page=aiseo-image-seo'),
            ),
            'settings' => array(
                'title' => __('Settings', 'seo-wordpress'),
                'icon' => 'dashicons-admin-settings',
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=settings'),
            ),
        );

        $advanced_nav = array(
            'technical-seo' => array(
                'title' => __('Redirects & Sitemaps', 'seo-wordpress'),
                'icon' => 'dashicons-admin-tools',
                'cap' => array('aiseo_manage_redirects', 'aiseo_manage_settings'),
                'url' => admin_url('admin.php?page=aiseo&tab=technical-seo'),
            ),
            'bulk-operations' => array(
                'title' => __('Bulk & Import', 'seo-wordpress'),
                'icon' => 'dashicons-admin-page',
                'cap' => 'edit_posts',
                'url' => admin_url('admin.php?page=aiseo&tab=bulk-operations'),
            ),
            'monitoring' => array(
                'title' => __('Monitoring', 'seo-wordpress'),
                'icon' => 'dashicons-chart-line',
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=monitoring'),
            ),
            'visibility' => array(
                'title' => __('AI visibility & results', 'seo-wordpress'),
                'icon' => 'dashicons-visibility',
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo-visibility'),
            ),
            'advanced' => array(
                'title' => __('Advanced', 'seo-wordpress'),
                'icon' => 'dashicons-admin-generic',
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=advanced'),
            ),
        );

        $more_is_active = isset($advanced_nav[$active_key]);
        ?>
        <header class="aiseo-topbar">
            <div class="aiseo-topbar-brand">
                <span class="aiseo-brand-icon" aria-hidden="true">
                    <svg viewBox="0 0 24 24" width="20" height="20" fill="none" stroke="currentColor" stroke-width="2.2" stroke-linecap="round" stroke-linejoin="round">
                        <circle cx="10.5" cy="10.5" r="6.5"></circle>
                        <line x1="15.5" y1="15.5" x2="20" y2="20"></line>
                        <polyline points="7.5 12 9.5 10 11 11 13.5 8.5"></polyline>
                    </svg>
                </span>
                <h1 class="aiseo-admin-title">
                    <?php esc_html_e('Praison AI SEO', 'seo-wordpress'); ?>
                    <span class="aiseo-version">v<?php echo esc_html(AISEO_VERSION); ?></span>
                </h1>
            </div>
            <div class="aiseo-topbar-actions">
                <div class="aiseo-mode-switch" role="group" aria-label="<?php esc_attr_e('Interface mode', 'seo-wordpress'); ?>">
                    <button type="button" class="aiseo-mode-btn<?php echo $ui_mode === 'easy' ? ' is-active' : ''; ?>" data-mode="easy" aria-pressed="<?php echo $ui_mode === 'easy' ? 'true' : 'false'; ?>">
                        <?php esc_html_e('Easy', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="aiseo-mode-btn<?php echo $ui_mode === 'advanced' ? ' is-active' : ''; ?>" data-mode="advanced" aria-pressed="<?php echo $ui_mode === 'advanced' ? 'true' : 'false'; ?>">
                        <?php esc_html_e('Advanced', 'seo-wordpress'); ?>
                    </button>
                </div>
                <?php if (current_user_can('aiseo_manage_settings')) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup')); ?>" class="button button-secondary aiseo-wizard-shortcut">
                        <span class="dashicons dashicons-welcome-learn-more" aria-hidden="true"></span>
                        <?php esc_html_e('Setup Wizard', 'seo-wordpress'); ?>
                    </a>
                <?php endif; ?>
            </div>
        </header>

        <nav class="aiseo-primary-nav" aria-label="<?php esc_attr_e('Praison AI SEO navigation', 'seo-wordpress'); ?>">
            <div class="aiseo-nav-items">
                <?php
                foreach ($primary_nav as $key => $item) :
                    if (!self::user_has_any_cap($item['cap'])) {
                        continue;
                    }
                    $is_current = ($key === $active_key);
                    ?>
                    <a href="<?php echo esc_url($item['url']); ?>" class="aiseo-nav-link<?php echo $is_current ? ' is-active' : ''; ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>>
                        <span class="dashicons <?php echo esc_attr($item['icon']); ?>" aria-hidden="true"></span>
                        <span><?php echo esc_html($item['title']); ?></span>
                    </a>
                <?php endforeach; ?>

                <?php
                foreach ($advanced_nav as $key => $item) :
                    if (!self::user_has_any_cap($item['cap'])) {
                        continue;
                    }
                    $is_current = ($key === $active_key);
                    ?>
                    <a href="<?php echo esc_url($item['url']); ?>" class="aiseo-nav-link aiseo-nav-advanced-direct<?php echo $is_current ? ' is-active' : ''; ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>>
                        <span class="dashicons <?php echo esc_attr($item['icon']); ?>" aria-hidden="true"></span>
                        <span><?php echo esc_html($item['title']); ?></span>
                    </a>
                <?php endforeach; ?>

                <div class="aiseo-nav-more<?php echo $more_is_active ? ' is-active' : ''; ?>">
                    <button type="button" class="aiseo-nav-link aiseo-nav-more-toggle" aria-expanded="false" aria-haspopup="true" aria-controls="aiseo-nav-more-menu">
                        <span class="dashicons dashicons-ellipsis" aria-hidden="true"></span>
                        <span><?php echo $more_is_active ? esc_html($advanced_nav[$active_key]['title']) : esc_html__('More tools', 'seo-wordpress'); ?></span>
                        <span class="dashicons dashicons-arrow-down-alt2 aiseo-caret" aria-hidden="true"></span>
                    </button>
                    <div id="aiseo-nav-more-menu" class="aiseo-nav-more-menu" hidden>
                        <?php
                        foreach ($advanced_nav as $key => $item) :
                            if (!self::user_has_any_cap($item['cap'])) {
                                continue;
                            }
                            $is_current = ($key === $active_key);
                            ?>
                            <a href="<?php echo esc_url($item['url']); ?>" class="aiseo-nav-dropdown-item<?php echo $is_current ? ' is-active' : ''; ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>>
                                <span class="dashicons <?php echo esc_attr($item['icon']); ?>" aria-hidden="true"></span>
                                <span><?php echo esc_html($item['title']); ?></span>
                            </a>
                        <?php endforeach; ?>
                    </div>
                </div>
            </div>
            <div class="aiseo-nav-status">
                <span class="aiseo-status-pill <?php echo $ai_ready ? 'is-ready' : 'is-neutral'; ?>" title="<?php echo esc_attr($ai_ready ? __('AI generation is ready', 'seo-wordpress') : __('Core SEO active; connect an AI provider for AI writing', 'seo-wordpress')); ?>">
                    <span class="aiseo-status-dot" aria-hidden="true"></span>
                    <?php echo $ai_ready ? esc_html__('AI Ready', 'seo-wordpress') : esc_html__('Core SEO Active', 'seo-wordpress'); ?>
                </span>
            </div>
        </nav>
        <div id="aiseo-toast-region" class="aiseo-toast-region" aria-live="polite" aria-atomic="true"></div>
        <?php
    }

    /**
     * Render main admin page
     */
    public function render_admin_page() {
        $this->active_tab = $this->get_active_tab();

        // Check user capabilities
        if (!current_user_can('edit_posts')) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'seo-wordpress'));
        }

        $ui_mode = self::get_ui_mode();
        ?>
        <div class="wrap aiseo-admin-wrap aiseo-mode-<?php echo esc_attr($ui_mode); ?>" data-aiseo-mode="<?php echo esc_attr($ui_mode); ?>">
            <?php self::render_shell_header($this->active_tab); ?>

            <div class="aiseo-tab-content aiseo-tab-content-<?php echo esc_attr($this->active_tab); ?><?php echo esc_attr(in_array($this->active_tab, array('dashboard', 'settings'), true) ? ' aiseo-tab-content-dashboard' : ''); ?>">
                <?php $this->render_active_tab_content(); ?>
            </div>
        </div>
        <?php
    }

    /**
     * Render active tab content
     */
    private function render_active_tab_content() {
        $tab = $this->tabs[$this->active_tab];
        
        // Check capability
        if (!self::user_has_any_cap($tab['capability'])) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'seo-wordpress'));
        }
        
        // Call tab callback
        if (is_callable($tab['callback'])) {
            call_user_func($tab['callback']);
        }
    }
    
    /**
     * Render Dashboard tab
     */
    public function render_dashboard_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/dashboard.php';
    }
    
    /**
     * Render AI Content tab
     */
    public function render_ai_content_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/ai-content.php';
    }
    
    /**
     * Render SEO Tools tab
     */
    public function render_seo_tools_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/seo-tools.php';
    }
    
    /**
     * Render Bulk Operations tab
     */
    public function render_bulk_operations_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/bulk-operations.php';
    }
    
    /**
     * Render Monitoring tab
     */
    public function render_monitoring_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/monitoring.php';
    }
    
    /**
     * Render Technical SEO tab
     */
    public function render_technical_seo_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/technical-seo.php';
    }
    
    /**
     * Render Advanced tab
     */
    public function render_advanced_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/advanced.php';
    }
    
    /**
     * Render Settings tab
     */
    public function render_settings_tab() {
        require_once AISEO_PLUGIN_DIR . 'admin/views/settings.php';
    }
    
    /**
     * Handle AJAX requests
     */
    public function handle_ajax_request() {
        // Verify nonce
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        // Check capabilities
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'seo-wordpress')));
        }
        
        $action = isset($_POST['action_type']) ? sanitize_key(wp_unslash($_POST['action_type'])) : '';
        
        // Route to appropriate handler with sanitized inputs
        switch ($action) {
            case 'generate_post':
                $topic = isset($_POST['topic']) ? sanitize_textarea_field(wp_unslash($_POST['topic'])) : '';
                $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
                $length = isset($_POST['length']) ? sanitize_key(wp_unslash($_POST['length'])) : 'medium';
                $this->ajax_generate_post($topic, $keyword, $length);
                break;
            case 'generate_meta':
                $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
                $meta_type = isset($_POST['meta_type']) ? sanitize_key(wp_unslash($_POST['meta_type'])) : 'title';
                $this->ajax_generate_meta($post_id, $meta_type);
                break;
            case 'analyze_content':
                $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
                $this->ajax_analyze_content($post_id);
                break;
            case 'get_stats':
                $stat_type = isset($_POST['stat_type']) ? sanitize_key(wp_unslash($_POST['stat_type'])) : 'overview';
                $this->ajax_get_stats($stat_type);
                break;
            default:
                wp_send_json_error(array('message' => __('Invalid action', 'seo-wordpress')));
        }
    }
    
    /**
     * AJAX: Generate post
     *
     * @param string $topic   Post topic.
     * @param string $keyword Focus keyword.
     * @param string $length  Target content length.
     */
    private function ajax_generate_post($topic = '', $keyword = '', $length = 'medium') {
        if (empty($topic)) {
            wp_send_json_error(array('message' => __('Topic is required', 'seo-wordpress')));
        }
        
        $creator = new AISEO_Post_Creator();
        $result = $creator->create_post(array(
            'topic' => $topic,
            'keyword' => $keyword,
            'content_length' => $length,
            'post_status' => 'draft',
        ));
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * AJAX: Generate meta
     *
     * @param int    $post_id   Post ID.
     * @param string $meta_type Meta type (title|description).
     */
    private function ajax_generate_meta($post_id = 0, $meta_type = 'title') {
        if (!$post_id) {
            wp_send_json_error(array('message' => __('Post ID is required', 'seo-wordpress')));
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'seo-wordpress')));
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('message' => __('Post not found', 'seo-wordpress')));
        }
        
        $api = new AISEO_API();
        $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        
        if ($meta_type === 'title') {
            $result = $api->generate_title($post->post_content, $keyword);
        } else {
            $result = $api->generate_meta_description($post->post_content, $keyword);
        }
        
        if (is_wp_error($result)) {
            wp_send_json_error(array('message' => $result->get_error_message()));
        }
        
        wp_send_json_success(array('content' => $result));
    }
    
    /**
     * AJAX: Analyze content
     *
     * @param int $post_id Post ID.
     */
    private function ajax_analyze_content($post_id = 0) {
        if (!$post_id) {
            wp_send_json_error(array('message' => __('Post ID is required', 'seo-wordpress')));
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(array('message' => __('Insufficient permissions', 'seo-wordpress')));
        }
        
        if (!class_exists('AISEO_Analysis')) {
            wp_send_json_error(array('message' => __('Analysis class not found', 'seo-wordpress')));
        }
        
        $analysis = new AISEO_Analysis();
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(array('message' => __('Post not found', 'seo-wordpress')));
        }
        $keyword = (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);
        $results = $analysis->analyze_post($post_id, $keyword);

        wp_send_json_success($results);
    }
    
    /**
     * AJAX: Get statistics
     *
     * @param string $stat_type Statistics category.
     */
    private function ajax_get_stats($stat_type = 'overview') {
        
        $stats = array();
        
        switch ($stat_type) {
            case 'posts':
                if (!current_user_can('edit_others_posts')) {
                    global $wpdb;
                    $current_user_id = get_current_user_id();
                    $stats = array(
                        'total_ai_posts' => 0,
                        'posts_by_status' => array(),
                        'posts_by_type' => array(),
                        'recent_posts' => array(),
                    );
                    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scoped per-author AI post stats.
                    $stats['total_ai_posts'] = (int) $wpdb->get_var(
                        $wpdb->prepare(
                            "SELECT COUNT(*) FROM {$wpdb->posts} p
                             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                             WHERE p.post_author = %d AND pm.meta_key = %s AND pm.meta_value = %s",
                            $current_user_id,
                            '_aiseo_ai_generated_post',
                            '1'
                        )
                    );
                    $status_rows = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT p.post_status, COUNT(*) AS count
                             FROM {$wpdb->posts} p
                             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                             WHERE p.post_author = %d AND pm.meta_key = %s AND pm.meta_value = %s
                             GROUP BY p.post_status",
                            $current_user_id,
                            '_aiseo_ai_generated_post',
                            '1'
                        )
                    );
                    if (is_array($status_rows)) {
                        foreach ($status_rows as $row) {
                            $stats['posts_by_status'][$row->post_status] = (int) $row->count;
                        }
                    }
                    $type_rows = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT p.post_type, COUNT(*) AS count
                             FROM {$wpdb->posts} p
                             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                             WHERE p.post_author = %d AND pm.meta_key = %s AND pm.meta_value = %s
                             GROUP BY p.post_type",
                            $current_user_id,
                            '_aiseo_ai_generated_post',
                            '1'
                        )
                    );
                    if (is_array($type_rows)) {
                        foreach ($type_rows as $row) {
                            $stats['posts_by_type'][$row->post_type] = (int) $row->count;
                        }
                    }
                    $recent_rows = $wpdb->get_results(
                        $wpdb->prepare(
                            "SELECT p.ID, p.post_title, p.post_status, p.post_type, pm.meta_value AS created_at
                             FROM {$wpdb->posts} p
                             INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                             WHERE p.post_author = %d AND pm.meta_key = %s
                             ORDER BY pm.meta_value DESC
                             LIMIT %d",
                            $current_user_id,
                            '_aiseo_generation_timestamp',
                            10
                        )
                    );
                    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching
                    if (is_array($recent_rows)) {
                        foreach ($recent_rows as $recent_row) {
                            $stats['recent_posts'][] = array(
                                'id' => (int) $recent_row->ID,
                                'title' => $recent_row->post_title,
                                'status' => $recent_row->post_status,
                                'type' => $recent_row->post_type,
                                'created_at' => $recent_row->created_at,
                                'url' => get_permalink((int) $recent_row->ID),
                            );
                        }
                    }
                } elseif (class_exists('AISEO_Post_Creator')) {
                    $creator = new AISEO_Post_Creator();
                    $stats = $creator->get_statistics();
                }
                break;
            case 'api':
                $stats = array(
                    'total_requests' => get_option('aiseo_total_api_requests', 0),
                    'tokens_used' => get_option('aiseo_token_usage_total', 0),
                    'monthly_tokens' => get_option('aiseo_tokens_' . current_time('Y_m'), 0),
                );
                break;
            default:
                $stats = array(
                    'posts_analyzed' => get_option('aiseo_posts_analyzed_count', 0),
                    'metadata_generated' => get_option('aiseo_metadata_generated_count', 0),
                    'ai_posts_created' => get_option('aiseo_ai_posts_created_count', 0),
                );
        }
        
        wp_send_json_success($stats);
    }
    
    /**
     * AJAX: Create post from AI Content tab
     */
    public function ajax_create_post() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $topic = isset($_POST['topic']) ? sanitize_textarea_field(wp_unslash($_POST['topic'])) : '';
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'post';
        $meta_title = isset($_POST['meta_title']) ? sanitize_text_field(wp_unslash($_POST['meta_title'])) : '';
        $meta_description = isset($_POST['meta_description']) ? sanitize_textarea_field(wp_unslash($_POST['meta_description'])) : '';
        
        if (empty($topic)) {
            wp_send_json_error(__('Topic is required', 'seo-wordpress'));
            return;
        }
        
        // If content is provided (from FAQ/Outline/Rewrite), use it directly
        if (!empty($content)) {
            // Convert HTML to Gutenberg blocks format
            $block_content = $this->convert_html_to_blocks($content);
            
            // Create post with the provided content
            $post_type_object = get_post_type_object($post_type);
            if (!$post_type_object || empty($post_type_object->cap->create_posts) || !current_user_can($post_type_object->cap->create_posts)) {
                wp_send_json_error(__('Permission denied', 'seo-wordpress'));
                return;
            }

            $post_data = array(
                'post_title' => $topic,
                'post_content' => $block_content,
                'post_status' => 'draft',
                'post_type' => $post_type
            );
            
            $post_id = wp_insert_post($post_data, true);
            
            if (is_wp_error($post_id)) {
                wp_send_json_error($post_id->get_error_message());
                return;
            }
            if (!$post_id) {
                wp_send_json_error(__('Failed to create post', 'seo-wordpress'));
                return;
            }

            if ($meta_title !== '') {
                update_post_meta($post_id, '_aiseo_meta_title', $meta_title);
            }
            if ($meta_description !== '') {
                update_post_meta($post_id, '_aiseo_meta_description', $meta_description);
            }
            
            $result = array(
                'post_id' => $post_id,
                'edit_url' => get_edit_post_link($post_id, 'raw'),
                'message' => __('Post created successfully from generated content', 'seo-wordpress')
            );
            
            wp_send_json_success($result);
            return;
        }
        
        // Fallback: Generate new content using AI (original behavior)
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        $length = isset($_POST['length']) ? sanitize_key(wp_unslash($_POST['length'])) : 'medium';
        
        $creator = new AISEO_Post_Creator();
        $result = $creator->create_post(array(
            'topic' => $topic,
            'keyword' => $keyword,
            'content_length' => $length,
            'post_status' => 'draft',
        ));
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
            return;
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * AJAX: Generate title for SEO Tools tab
     */
    public function ajax_generate_title() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(__('Post ID is required', 'seo-wordpress'));
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found', 'seo-wordpress'));
            return;
        }
        
        try {
            $api = new AISEO_API();
            $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
            $title = $api->generate_title($post->post_content, $keyword);
            
            if (is_wp_error($title)) {
                wp_send_json_error($title->get_error_message());
                return;
            }
            
            wp_send_json_success($title);
        } catch (Exception $e) {
            // Fallback: Generate a simple optimized title
            $title = get_the_title($post_id);
            if (empty($title)) {
                $title = 'Optimized Title for ' . ucwords(str_replace('-', ' ', $post->post_name));
            }
            wp_send_json_success($title . ' | SEO Optimized');
        }
    }
    
    /**
     * AJAX: Generate description for SEO Tools tab
     */
    public function ajax_generate_description() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(__('Post ID is required', 'seo-wordpress'));
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found', 'seo-wordpress'));
            return;
        }
        
        try {
            $api = new AISEO_API();
            $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
            $description = $api->generate_meta_description($post->post_content, $keyword);
            
            if (is_wp_error($description)) {
                wp_send_json_error($description->get_error_message());
                return;
            }
            
            wp_send_json_success($description);
        } catch (Exception $e) {
            // Fallback: Generate a simple description
            $content = wp_strip_all_tags($post->post_content);
            $description = wp_trim_words($content, 20, '...');
            wp_send_json_success($description);
        }
    }
    
    /**
     * AJAX: Generate keyword for SEO Tools tab
     */
    public function ajax_generate_keyword() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(__('Post ID is required', 'seo-wordpress'));
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $post = get_post($post_id);
        if (!$post || empty($post->post_content)) {
            wp_send_json_error(__('Post content is required', 'seo-wordpress'));
        }
        
        $api = new AISEO_API();
        $prompt = "Analyze this content and suggest the single most important SEO keyword or key phrase (2-4 words maximum) that best represents the main topic. Return only the keyword phrase, nothing else.\n\nContent:\n" . wp_strip_all_tags($post->post_content);
        
        $keyword = $api->make_request($prompt, array(
            'max_tokens' => 20,
            'temperature' => 0.3,
        ));
        
        if (is_wp_error($keyword)) {
            wp_send_json_error($keyword->get_error_message());
        }
        
        $keyword = trim(strtolower($keyword));
        wp_send_json_success($keyword);
    }
    
    /**
     * AJAX: Analyze content for SEO Tools tab
     */
    public function ajax_analyze_post() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(__('Post ID is required', 'seo-wordpress'));
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        if (!class_exists('AISEO_Analysis')) {
            wp_send_json_error(__('Analysis class not found', 'seo-wordpress'));
            return;
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found', 'seo-wordpress'));
            return;
        }

        $overrides = array();
        if (isset($_POST['content'])) {
            $overrides['content'] = wp_kses_post(wp_unslash($_POST['content']));
        }
        if (isset($_POST['title'])) {
            $overrides['title'] = sanitize_text_field(wp_unslash($_POST['title']));
        }
        if (isset($_POST['meta_title'])) {
            $overrides['meta_title'] = sanitize_text_field(wp_unslash($_POST['meta_title']));
        }
        if (isset($_POST['meta_description'])) {
            $overrides['meta_description'] = sanitize_textarea_field(wp_unslash($_POST['meta_description']));
        }
        if (isset($_POST['slug'])) {
            $overrides['slug'] = sanitize_title(wp_unslash($_POST['slug']));
        }
        if (isset($_POST['additional_keywords'])) {
            $overrides['additional_keywords'] = sanitize_textarea_field(wp_unslash($_POST['additional_keywords']));
        }
        if (isset($_POST['focus_keyword'])) {
            $keyword = sanitize_text_field(wp_unslash($_POST['focus_keyword']));
        } else {
            $keyword = (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);
        }

        $analysis = new AISEO_Analysis();
        $results = $analysis->analyze_post($post_id, $keyword, $overrides);

        wp_send_json_success($results);
    }
    
    /**
     * AJAX: Add redirect (Technical SEO)
     */
    public function ajax_add_redirect() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_redirects') && !current_user_can('aiseo_manage_settings')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $is_regex = !empty($_POST['is_regex']);
        $from_url = isset($_POST['from_url']) ? sanitize_text_field(wp_unslash($_POST['from_url'])) : '';
        $from_url = $is_regex ? $from_url : AISEO_Redirects::normalize_path($from_url);
        $to_url = isset($_POST['to_url']) ? AISEO_Redirects::sanitize_target(sanitize_text_field(wp_unslash($_POST['to_url']))) : '';
        $type = isset($_POST['redirect_type']) ? sanitize_text_field(wp_unslash($_POST['redirect_type'])) : '301';
        
        if ($from_url === '' || ($type !== '410' && $to_url === '')) {
            wp_send_json_error(__('Both URLs are required', 'seo-wordpress'));
        }
        
        $manager = new AISEO_Redirects();
        $manager->ensure_tables();
        $created = $manager->create_redirect($from_url, $to_url, $type, array('is_regex' => $is_regex));
        if (is_wp_error($created)) {
            wp_send_json_error($created->get_error_message());
        }
        
        wp_send_json_success(array('message' => __('Redirect added successfully', 'seo-wordpress'), 'id' => $created));
    }
    
    /**
     * AJAX: List all redirects
     */
    public function ajax_list_redirects() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_redirects') && !current_user_can('aiseo_manage_settings')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $manager = new AISEO_Redirects();
        $stored = $manager->get_redirects(array('limit' => 500));
        $redirects = array();
        foreach ($stored['redirects'] as $redirect) {
            $redirects[] = array(
                'id' => (string) $redirect['id'],
                'from_url' => $redirect['source_url'],
                'to_url' => $redirect['target_url'],
                'type' => $redirect['redirect_type'],
                'hits' => (int) $redirect['hits'],
                'is_regex' => !empty($redirect['is_regex']),
            );
        }
        
        wp_send_json_success($redirects);
    }
    
    /**
     * AJAX: Delete a redirect
     */
    public function ajax_delete_redirect() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_redirects') && !current_user_can('aiseo_manage_settings')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $redirect_id = isset($_POST['redirect_id']) ? absint($_POST['redirect_id']) : 0;
        
        if (!$redirect_id) {
            wp_send_json_error(__('Redirect ID is required', 'seo-wordpress'));
        }
        
        $manager = new AISEO_Redirects();
        if (!$manager->delete_redirect($redirect_id)) {
            wp_send_json_error(__('Redirect not found', 'seo-wordpress'));
        }
        
        wp_send_json_success(array('message' => __('Redirect deleted successfully', 'seo-wordpress')));
    }

    /**
     * Download stored redirects as CSV.
     */
    public function handle_export_redirects() {
        check_admin_referer('aiseo_export_redirects');
        if (!current_user_can('aiseo_manage_redirects') && !current_user_can('aiseo_manage_settings')) {
            wp_die(esc_html__('Permission denied', 'seo-wordpress'), '', array('response' => 403));
        }
        $csv = (new AISEO_Redirects())->export_redirects();
        nocache_headers();
        header('Content-Type: text/csv; charset=utf-8');
        header('Content-Disposition: attachment; filename="aiseo-redirects.csv"');
        echo $csv; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- CSV download.
        exit;
    }

    /**
     * Import redirects from an uploaded CSV or Redirection JSON file.
     */
    public function handle_import_redirects() {
        check_admin_referer('aiseo_import_redirects');
        if (!current_user_can('aiseo_manage_redirects') && !current_user_can('aiseo_manage_settings')) {
            wp_die(esc_html__('Permission denied', 'seo-wordpress'), '', array('response' => 403));
        }
        $redirect = admin_url('admin.php?page=aiseo&tab=technical-seo');
        $tmp_name = isset($_FILES['aiseo_redirects_csv']['tmp_name']) ? sanitize_text_field($_FILES['aiseo_redirects_csv']['tmp_name']) : '';
        if ($tmp_name === '' || !is_uploaded_file($tmp_name)) {
            wp_safe_redirect(add_query_arg('aiseo_redirects', 'missing', $redirect));
            exit;
        }
        $size = isset($_FILES['aiseo_redirects_csv']['size']) ? (int) $_FILES['aiseo_redirects_csv']['size'] : 0;
        if ($size < 1 || $size > 512000) {
            wp_safe_redirect(add_query_arg('aiseo_redirects', 'too_large', $redirect));
            exit;
        }
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Uploaded tmp file verified with is_uploaded_file().
        $raw = file_get_contents($tmp_name);
        if (!is_string($raw) || $raw === '') {
            wp_safe_redirect(add_query_arg('aiseo_redirects', 'missing', $redirect));
            exit;
        }
        $format = isset($_POST['aiseo_redirect_format']) ? sanitize_key(wp_unslash($_POST['aiseo_redirect_format'])) : 'auto';
        $result = (new AISEO_Redirects())->import_redirect_file($raw, $format);
        $imported = isset($result['imported']) ? (int) $result['imported'] : 0;
        $notice = 'imported';
        $notice_key = 'aiseo_redirect_import_' . get_current_user_id();
        if (!empty($result['errors'])) {
            $notice = 'partial';
            set_transient($notice_key, array('count' => count($result['errors']), 'sample' => array_slice($result['errors'], 0, 20)), 5 * MINUTE_IN_SECONDS);
        } else {
            delete_transient($notice_key);
        }
        wp_safe_redirect(add_query_arg(array('aiseo_redirects' => $notice, 'aiseo_imported' => (string) $imported), $redirect));
        exit;
    }
    
    /** Preview or apply a bounded batch from the current site's native redirect tables. */
    public function handle_migrate_redirects() {
        check_admin_referer('aiseo_migrate_redirects');
        if (!current_user_can('manage_options') && !current_user_can('aiseo_manage_settings')) {
            wp_die(esc_html__('Permission denied', 'seo-wordpress'), '', array('response' => 403));
        }

        $key = 'aiseo_native_redirect_report_' . get_current_user_id();
        $report = get_transient($key);
        $mode = isset($_POST['aiseo_migrate_mode']) ? sanitize_key(wp_unslash($_POST['aiseo_migrate_mode'])) : '';
        $source = isset($_POST['aiseo_redirect_source']) ? sanitize_key(wp_unslash($_POST['aiseo_redirect_source'])) : '';
        $cursor = '';
        $fingerprint = '';
        if (in_array($mode, array('apply', 'next', 'retry'), true)) {
            $source = is_array($report) ? ($report['source'] ?? '') : '';
            if ($mode === 'next') {
                $cursor = $report['next_cursor'] ?? null;
            } else {
                $cursor = $report['cursor'] ?? '';
            }
            $fingerprint = $report['fingerprint'] ?? '';
        }

        $confirmed = isset($_POST['aiseo_redirect_preview']) ? sanitize_text_field(wp_unslash($_POST['aiseo_redirect_preview'])) : '';
        require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-native-redirect-migration.php';
        if (!is_string($cursor) || ($mode === 'apply' && ($fingerprint === '' || !hash_equals($fingerprint, $confirmed)))) {
            $result = new WP_Error('invalid_preview', __('Preview a redirect batch before applying it.', 'seo-wordpress'));
        } else {
            $result = (new AISEO_Native_Redirect_Migration())->run($source, $cursor, $mode === 'apply', $fingerprint);
        }
        if (is_wp_error($result)) {
            $result = array('source' => $source, 'cursor' => $cursor, 'error' => $result->get_error_message());
        }

        set_transient($key, $result, 15 * MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=technical-seo#aiseo-native-redirects'));
        exit;
    }

    /**
     * AJAX: Optimize permalinks (Technical SEO)
     */
    public function ajax_optimize_permalinks() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        if (!class_exists('AISEO_Permalink')) {
            wp_send_json_error(__('Permalink class not found', 'seo-wordpress'));
        }
        
        $permalink = new AISEO_Permalink();
        $posts = get_posts(array(
            'numberposts' => 20,
            'post_status' => 'publish',
            'post_type' => array('post', 'page'),
        ));
        $optimized = 0;
        
        foreach ($posts as $post) {
            if ($permalink->optimize_post_slug($post->ID)) {
                $optimized++;
            }
        }
        
        wp_send_json_success(array(
            'message' => sprintf('%d permalinks optimized', $optimized),
            'count' => $optimized
        ));
    }
    
    /**
     * AJAX: Regenerate sitemap (Technical SEO)
     */
    public function ajax_regenerate_sitemap() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        if (class_exists('AISEO_Sitemap')) {
            $sitemap = new AISEO_Sitemap();
            $sitemap->clear_cache();
        }
        
        wp_send_json_success('Sitemap cache cleared');
    }
    
    /**
     * Alt text for an image URL. Uses the image SEO generator for media-library files.
     *
     * @param string $image_url Image URL.
     * @return string
     */
    private function alt_text_for_image($image_url) {
        $attachment_id = attachment_url_to_postid($image_url);
        if ($attachment_id && class_exists('AISEO_Image_SEO') && current_user_can('edit_post', $attachment_id)) {
            $generator = new AISEO_Image_SEO();
            $generated = $generator->generate_alt_text($attachment_id, array('overwrite' => false));
            if (!is_wp_error($generated) && is_string($generated) && $generated !== '') {
                return $generated;
            }
        }

        $name = basename((string) wp_parse_url($image_url, PHP_URL_PATH));
        $name = preg_replace('/\.[^.]+$/', '', $name);
        $name = str_replace(array('-', '_'), ' ', (string) $name);
        $name = trim($name);

        return $name !== '' ? ucwords($name) : __('Image', 'seo-wordpress');
    }

    /**
     * Safely set or replace the alt attribute on an HTML <img> tag without backreference corruption.
     *
     * @param string $img_tag  Original <img> tag HTML.
     * @param string $alt_text Unescaped alt text string.
     * @return string
     */
    private function set_img_alt_attribute($img_tag, $alt_text) {
        $escaped_alt = esc_attr($alt_text);
        if (preg_match('/\balt\s*=\s*(?:"[^"]*"|\'[^\']*\')/i', $img_tag)) {
            return (string) preg_replace_callback(
                '/\balt\s*=\s*(?:"[^"]*"|\'[^\']*\')/i',
                function () use ($escaped_alt) {
                    return 'alt="' . $escaped_alt . '"';
                },
                $img_tag,
                1
            );
        }
        return (string) preg_replace_callback(
            '/<img\b/i',
            function ($matches) use ($escaped_alt) {
                return $matches[0] . ' alt="' . $escaped_alt . '"';
            },
            $img_tag,
            1
        );
    }

    /**
     * AJAX: Generate image alt text (Technical SEO)
     */
    public function ajax_generate_image_alt() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        // Get bounded batch of published posts with images (scoped to own posts unless user can edit others' posts).
        $query_args = array(
            'post_type' => 'any',
            'posts_per_page' => 100,
            'post_status' => 'publish',
        );
        if (!current_user_can('edit_others_posts')) {
            $query_args['author'] = get_current_user_id();
        }
        $posts = get_posts($query_args);
        
        $results = array();
        $success_count = 0;
        $failed_count = 0;
        
        foreach ($posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) {
                continue;
            }

            // Find images in post content
            preg_match_all('/<img[^>]+>/i', $post->post_content, $matches);
            
            if (!empty($matches[0])) {
                foreach ($matches[0] as $img_tag) {
                    // Check if alt attribute is missing or empty
                    if (!preg_match('/alt=["\']([^"\']*)["\']/', $img_tag, $alt_match) || empty($alt_match[1])) {
                        // Extract src
                        if (preg_match('/src=["\']([^"\']+)["\']/', $img_tag, $src_match)) {
                            $image_url = $src_match[1];
                            
                            $alt_text = $this->alt_text_for_image($image_url);
                            
                            // Update the image tag with alt text safely (replacing empty alt="" instead of duplicating)
                            $new_img_tag = $this->set_img_alt_attribute($img_tag, $alt_text);
                            $new_content = str_replace($img_tag, $new_img_tag, $post->post_content);
                            
                            // Update post (wp_slash preserves backslashes because wp_update_post runs wp_unslash).
                            $updated = wp_update_post(array(
                                'ID' => $post->ID,
                                'post_content' => wp_slash($new_content),
                            ));

                            $saved = !is_wp_error($updated) && $updated > 0;
                            if ($saved) {
                                $post->post_content = $new_content;
                                $success_count++;
                            } else {
                                $failed_count++;
                            }
                            
                            $results[] = array(
                                'post_title' => $post->post_title,
                                'post_id' => $post->ID,
                                'url' => $image_url,
                                'alt_text' => $alt_text,
                                'success' => $saved,
                                'message' => $saved ? 'Updated' : 'Failed'
                            );
                        }
                    }
                }
            }
        }
        
        wp_send_json_success(array(
            'images' => $results,
            'success_count' => $success_count,
            'failed_count' => $failed_count,
            'message' => sprintf('%d images updated, %d failed', $success_count, $failed_count)
        ));
    }
    
    /**
     * AJAX: Save CPT settings (Advanced)
     */
    public function ajax_save_cpt_settings() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $allowed_types = get_post_types(array('public' => true), 'names');
        unset($allowed_types['attachment']);
        $raw_cpts = isset($_POST['aiseo_cpt']) && is_array($_POST['aiseo_cpt'])
            ? array_map('sanitize_key', wp_unslash($_POST['aiseo_cpt']))
            : array();
        $cpt_settings = array();
        foreach ($raw_cpts as $cpt) {
            if (isset($allowed_types[$cpt])) {
                $cpt_settings[] = $cpt;
            }
        }
        update_option('aiseo_enabled_post_types', $cpt_settings);
        
        wp_send_json_success('Custom post type settings saved');
    }
    
    /**
     * AJAX: Generate report (Advanced)
     */
    public function ajax_generate_report() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }

        global $wpdb;
        $public_types = get_post_types(array('public' => true), 'names');
        unset($public_types['attachment']);
        $public_types = array_values($public_types);
        if (empty($public_types)) {
            $public_types = array('post', 'page');
        }
        $placeholders = implode(', ', array_fill(0, count($public_types), '%s'));

        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Admin-only bounded SQL aggregate counts on published public post types.
        $total_posts = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(ID) FROM {$wpdb->posts} WHERE post_status = 'publish' AND post_type IN ({$placeholders})",
                $public_types
            )
        );
        $meta_counts = $wpdb->get_row(
            $wpdb->prepare(
                "SELECT
                    COUNT(DISTINCT CASE WHEN pm.meta_key = '_aiseo_meta_title' AND pm.meta_value <> '' THEN pm.post_id END) AS with_title,
                    COUNT(DISTINCT CASE WHEN pm.meta_key = '_aiseo_meta_description' AND pm.meta_value <> '' THEN pm.post_id END) AS with_desc,
                    COUNT(DISTINCT CASE WHEN pm.meta_key = '_aiseo_focus_keyword' AND pm.meta_value <> '' THEN pm.post_id END) AS with_keyword,
                    COUNT(DISTINCT CASE WHEN pm.meta_value <> '' THEN pm.post_id END) AS with_any
                FROM {$wpdb->postmeta} pm
                INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
                WHERE p.post_status = 'publish'
                    AND p.post_type IN ({$placeholders})
                    AND pm.meta_key IN ('_aiseo_meta_title', '_aiseo_meta_description', '_aiseo_focus_keyword')",
                $public_types
            ),
            ARRAY_A
        );
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare

        $with_title = is_array($meta_counts) && isset($meta_counts['with_title']) ? (int) $meta_counts['with_title'] : 0;
        $with_desc = is_array($meta_counts) && isset($meta_counts['with_desc']) ? (int) $meta_counts['with_desc'] : 0;
        $with_keyword = is_array($meta_counts) && isset($meta_counts['with_keyword']) ? (int) $meta_counts['with_keyword'] : 0;
        $with_any = is_array($meta_counts) && isset($meta_counts['with_any']) ? (int) $meta_counts['with_any'] : 0;
        
        $report = array(
            'generated_at' => current_time('mysql'),
            'posts_analyzed' => $with_keyword,
            'metadata_generated' => $with_title + $with_desc,
            'ai_posts_created' => (int) get_option('aiseo_ai_posts_created_count', 0),
            'api_requests' => (int) get_option('aiseo_total_api_requests', 0),
            'total_posts' => $total_posts,
            'posts_with_seo' => $with_any,
        );
        
        // Get recent published posts with SEO scores
        if (class_exists('AISEO_Analysis')) {
            $analysis = new AISEO_Analysis();
            $posts = get_posts(array(
                'post_type' => $public_types,
                'post_status' => 'publish',
                'posts_per_page' => 10,
                'no_found_rows' => true,
                'update_post_term_cache' => false,
            ));
            $scores = array();
            
            foreach ($posts as $post) {
                $has_stored = metadata_exists('post', $post->ID, '_aiseo_seo_score');
                $stored_score = $has_stored ? get_post_meta($post->ID, '_aiseo_seo_score', true) : '';
                if ($has_stored && is_numeric($stored_score)) {
                    $score_val = (int) $stored_score;
                } else {
                    $keyword = (string) get_post_meta($post->ID, '_aiseo_focus_keyword', true);
                    $analyzed = $analysis->analyze_post($post->ID, $keyword);
                    $score_val = isset($analyzed['overall_score']) ? (int) $analyzed['overall_score'] : 0;
                }
                $scores[] = array(
                    'post_id' => $post->ID,
                    'title' => $post->post_title,
                    'score' => $score_val,
                );
            }
            $report['recent_scores'] = $scores;
        }
        
        wp_send_json_success($report);
    }
    
    /**
     * AJAX: Keyword research (Advanced)
     */
    public function ajax_keyword_research() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        
        if (empty($keyword)) {
            wp_send_json_error(__('Keyword is required', 'seo-wordpress'));
        }
        
        $api = new AISEO_API();
        $prompt = "Provide 10 related keyword suggestions for: '{$keyword}'. Return only a comma-separated list of keywords, nothing else.";
        
        $result = $api->make_request($prompt, array(
            'max_tokens' => 100,
            'temperature' => 0.7,
        ));
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        
        $keywords = array_map('trim', explode(',', $result));
        
        wp_send_json_success(array(
            'keyword' => $keyword,
            'suggestions' => $keywords
        ));
    }
    
    /**
     * AJAX: Generate content brief (Advanced tab)
     */
    public function ajax_generate_brief() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $topic = isset($_POST['topic']) ? sanitize_text_field(wp_unslash($_POST['topic'])) : '';
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        
        if (empty($topic)) {
            wp_send_json_error(__('Topic is required', 'seo-wordpress'));
            return;
        }
        
        // Use structured output API
        $api = new AISEO_API();
        $brief = $api->generate_content_brief($topic, $keyword);
        
        if (is_wp_error($brief)) {
            wp_send_json_error($brief->get_error_message());
            return;
        }
        
        wp_send_json_success($brief);
    }
    
    /**
     * AJAX: Rewrite content (AI Content tab)
     */
    public function ajax_rewrite_content() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'improve';
        
        if (empty($content)) {
            wp_send_json_error(__('Content is required', 'seo-wordpress'));
        }
        
        if (!class_exists('AISEO_Rewriter')) {
            wp_send_json_error(__('Rewriter class not found', 'seo-wordpress'));
        }
        
        $rewriter = new AISEO_Rewriter();
        $result = $rewriter->rewrite($content, array('mode' => $mode));
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        
        $rewritten = (is_array($result) && isset($result['rewritten'])) ? (string) $result['rewritten'] : (string) $result;
        wp_send_json_success($rewritten);
    }
    
    /**
     * AJAX: Content suggestions (AI Content tab)
     */
    public function ajax_content_suggestions() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $topic = isset($_POST['topic']) ? sanitize_text_field(wp_unslash($_POST['topic'])) : '';
        
        if (empty($topic)) {
            wp_send_json_error(__('Topic is required', 'seo-wordpress'));
        }
        
        if (!class_exists('AISEO_Content_Suggestions')) {
            wp_send_json_error(__('Content Suggestions class not found', 'seo-wordpress'));
        }
        
        $suggestions = new AISEO_Content_Suggestions();
        $result = $suggestions->get_suggestions($topic, 5);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * AJAX: Generate outline (AI Content tab)
     */
    public function ajax_generate_outline() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $topic = isset($_POST['topic']) ? sanitize_text_field(wp_unslash($_POST['topic'])) : '';
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        
        if (empty($topic)) {
            wp_send_json_error(__('Topic is required', 'seo-wordpress'));
            return;
        }
        
        // Use structured output API
        $api = new AISEO_API();
        $result = $api->generate_outline($topic, $keyword);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
            return;
        }
        
        // Wrap in 'outline' key for backward compatibility with frontend
        wp_send_json_success(array('outline' => $result));
    }
    
    /**
     * AJAX: Generate FAQ (AI Content tab)
     */
    public function ajax_generate_faq() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $count = isset($_POST['count']) ? absint($_POST['count']) : 5;
        
        if (empty($content)) {
            wp_send_json_error(__('Content is required', 'seo-wordpress'));
            return;
        }
        
        // Use structured output API
        $api = new AISEO_API();
        $result = $api->generate_faq($content, $count);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
            return;
        }
        
        // Return the faqs array safely
        wp_send_json_success(is_array($result) && isset($result['faqs']) ? $result['faqs'] : array());
    }
    
    /**
     * AJAX: Internal linking suggestions (SEO Tools tab)
     */
    public function ajax_internal_linking() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error(__('Post ID is required', 'seo-wordpress'));
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $linking = new AISEO_Internal_Linking();
        $suggestions = $linking->get_suggestions($post_id, array('limit' => 5, 'use_cache' => false));
        
        if (is_wp_error($suggestions)) {
            wp_send_json_error($suggestions->get_error_message());
        }
        
        wp_send_json_success($suggestions);
    }
    
    /**
     * AJAX: Meta variations (SEO Tools tab)
     */
    public function ajax_meta_variations() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $type = isset($_POST['type']) ? sanitize_key(wp_unslash($_POST['type'])) : 'title';
        
        if (!$post_id) {
            wp_send_json_error(__('Post ID is required', 'seo-wordpress'));
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found', 'seo-wordpress'));
            return;
        }

        $variations = new AISEO_Meta_Variations();
        $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);

        if ($type === 'title') {
            wp_send_json_success($variations->title_options($post, $keyword));
        }

        $result = $variations->generate($post->post_content, $keyword, 5);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        $rows = array();
        foreach ($result['variations'] as $item) {
            $text = is_array($item) ? ($item['description'] ?? '') : (string) $item;
            if ($text === '') {
                continue;
            }
            $rows[] = array(
                'text' => $text,
                'length' => strlen($text),
            );
        }
        wp_send_json_success($rows);
    }
    
    public function save_migration_standby() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Only a site administrator can change migration standby.', 'seo-wordpress'), '', array('response' => 403));
        }
        check_admin_referer('aiseo_migration_standby');
        $enabled = isset($_POST['standby']) && is_string($_POST['standby']) && sanitize_key(wp_unslash($_POST['standby'])) === '1';
        update_option(AISEO_Migration_Standby::OPTION, $enabled ? '1' : '0', true);
        delete_option('rewrite_rules');
        wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=bulk-operations#aiseo-migration'));
        exit;
    }

    public function add_docs_link($links, $file) {
        if ($file === plugin_basename(AISEO_PLUGIN_FILE)) {
            $links[] = '<a href="' . esc_url('https://seo.praison.ai/') . '">' .
                esc_html__('Documentation', 'seo-wordpress') . '</a>';
        }
        return $links;
    }

    public function add_migration_help($screen) {
        if (!$screen || $screen->id !== 'toplevel_page_aiseo'
            || (!current_user_can('manage_options') && !current_user_can('aiseo_manage_settings'))) {
            return;
        }
        $screen->add_help_tab(array(
            'id' => 'aiseo-migration',
            'title' => __('Migration', 'seo-wordpress'),
            'content' => '<p><a href="' . esc_url('https://seo.praison.ai/docs/management/migration') . '">' .
                esc_html__('Preview your import and verify SEO after switching.', 'seo-wordpress') . '</a></p>',
        ));
    }

    /**
     * AJAX: Import SEO data (Bulk Operations tab)
     */
    public function ajax_import_seo() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $source = isset($_POST['source']) ? sanitize_key(wp_unslash($_POST['source'])) : '';
        $overwrite = !empty($_POST['overwrite']) && sanitize_text_field(wp_unslash($_POST['overwrite'])) !== '0';
        
        if (empty($source)) {
            wp_send_json_error(__('Source is required', 'seo-wordpress'));
        }
        
        if (!class_exists('AISEO_Import_Export')) {
            wp_send_json_error(__('Import/Export class not found', 'seo-wordpress'));
        }
        
        $importer = new AISEO_Import_Export();
        $dry_run = isset($_POST['dry_run']) && sanitize_key(wp_unslash($_POST['dry_run'])) === '1';
        $options = array(
            'overwrite' => $overwrite,
            'dry_run' => $dry_run,
            'report' => isset($_POST['report']) && sanitize_key(wp_unslash($_POST['report'])) === '1',
            'include_terms' => isset($_POST['include_terms']) && sanitize_key(wp_unslash($_POST['include_terms'])) === '1',
            'include_templates' => isset($_POST['include_templates']) && sanitize_key(wp_unslash($_POST['include_templates'])) === '1',
            'include_authors' => isset($_POST['include_authors']) && sanitize_key(wp_unslash($_POST['include_authors'])) === '1',
            'include_settings' => isset($_POST['include_settings']) && sanitize_key(wp_unslash($_POST['include_settings'])) === '1',
            'post_type' => isset($_POST['post_type']) && is_string($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'any',
            'published_only' => isset($_POST['published_only']) && sanitize_key(wp_unslash($_POST['published_only'])) === '1',
            'skip_posts' => isset($_POST['skip_posts']) && sanitize_key(wp_unslash($_POST['skip_posts'])) === '1',
        );
        if (isset($_POST['batch_size'], $_POST['after_id'])) {
            $options['batch_size'] = absint($_POST['batch_size']);
            $options['after_id'] = absint($_POST['after_id']);
        }

        $result = $importer->import_from($source, $options);
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        if (!$dry_run) {
            delete_transient('aiseo_dashboard_counts');
            delete_transient('aiseo_dashboard_audit');
        }
        
        wp_send_json_success($result);
    }

    /**
     * AJAX: Import AISEO metadata from JSON file upload or raw JSON payload.
     */
    public function ajax_import_json() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        if (!class_exists('AISEO_Import_Export')) {
            wp_send_json_error(__('Import/Export class not found.', 'seo-wordpress'));
            return;
        }

        $max_bytes = 5 * 1024 * 1024;
        $raw_json = '';

        if (isset($_FILES['file']) && !empty($_FILES['file']['tmp_name'])) {
            $tmp_name = sanitize_text_field((string) $_FILES['file']['tmp_name']);
            $file_name = isset($_FILES['file']['name']) ? sanitize_file_name(wp_unslash((string) $_FILES['file']['name'])) : '';
            $file_size = isset($_FILES['file']['size']) ? (int) $_FILES['file']['size'] : 0;

            if ($tmp_name === '' || !is_uploaded_file($tmp_name)) {
                wp_send_json_error(__('Invalid uploaded file.', 'seo-wordpress'), 400);
                return;
            }
            if ($file_size < 1 || $file_size > $max_bytes) {
                wp_send_json_error(__('JSON file must be between 1 byte and 5 MB.', 'seo-wordpress'), 400);
                return;
            }
            $ext = strtolower((string) pathinfo($file_name, PATHINFO_EXTENSION));
            if ($ext !== 'json') {
                wp_send_json_error(__('Only .json files are allowed.', 'seo-wordpress'), 400);
                return;
            }
            // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents, WordPress.WP.AlternativeFunctions.file_get_contents_file_get_contents -- Uploaded tmp file verified with is_uploaded_file().
            $contents = file_get_contents($tmp_name);
            if (!is_string($contents) || $contents === '') {
                wp_send_json_error(__('Unable to read uploaded JSON file.', 'seo-wordpress'), 400);
                return;
            }
            $raw_json = $contents;
        } elseif (isset($_POST['json_data'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Validated via json_decode() below and sanitized per-field inside AISEO_Import_Export::import_from_json().
            $posted = wp_unslash($_POST['json_data']);
            if (!is_string($posted) || strlen($posted) > $max_bytes) {
                wp_send_json_error(__('Invalid or oversized JSON payload.', 'seo-wordpress'), 400);
                return;
            }
            $raw_json = $posted;
        } else {
            wp_send_json_error(__('Please select a JSON file to import.', 'seo-wordpress'), 400);
            return;
        }

        $decoded = json_decode($raw_json, true);
        if (json_last_error() !== JSON_ERROR_NONE || !is_array($decoded)) {
            wp_send_json_error(__('Invalid JSON syntax.', 'seo-wordpress'), 400);
            return;
        }

        if (isset($_POST['batch']) && is_string($_POST['batch']) && sanitize_key(wp_unslash($_POST['batch'])) === '1'
            && (strlen($raw_json) > 1024 * 1024 || !is_array($decoded['posts'] ?? null) || count($decoded['posts']) > 50)) {
            wp_send_json_error(__('Each restore batch must contain at most 50 posts and 1 MB of JSON.', 'seo-wordpress'), 400);
            return;
        }

        $overwrite = !empty($_POST['overwrite']) && sanitize_text_field(wp_unslash($_POST['overwrite'])) !== '0';
        $importer = new AISEO_Import_Export();
        $result = $importer->import_from_json($decoded, array(
            'overwrite' => $overwrite,
            'skip_existing' => !$overwrite,
        ));

        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
            return;
        }

        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');

        if (is_array($result)) {
            $count = isset($result['imported'])
                ? (int) $result['imported']
                : (isset($result['success']) ? (int) $result['success'] : 0);
            $result['imported'] = $count;
            $result['count'] = $count;
        }

        wp_send_json_success($result);
    }
    
    /**
     * AJAX: Export SEO data (Bulk Operations tab)
     */
    public function ajax_export_seo() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $format = isset($_POST['format']) ? sanitize_key(wp_unslash($_POST['format'])) : 'json';
        if (!in_array($format, array('json', 'csv'), true)) {
            wp_send_json_error(__('Unsupported export format. Supported formats: json, csv.', 'seo-wordpress'), 400);
            return;
        }
        
        if (!class_exists('AISEO_Import_Export')) {
            wp_send_json_error(__('Import/Export class not found.', 'seo-wordpress'));
            return;
        }
        
        $exporter = new AISEO_Import_Export();
        if (isset($_POST['batch']) && is_string($_POST['batch']) && sanitize_key(wp_unslash($_POST['batch'])) === '1') {
            $cursor_rules = array('options' => array('min_range' => 0));
            $after_id = isset($_POST['after_id']) && is_string($_POST['after_id'])
                ? filter_var(sanitize_text_field(wp_unslash($_POST['after_id'])), FILTER_VALIDATE_INT, $cursor_rules) : false;
            $through_id = isset($_POST['through_id']) && is_string($_POST['through_id'])
                ? filter_var(sanitize_text_field(wp_unslash($_POST['through_id'])), FILTER_VALIDATE_INT, $cursor_rules) : null;
            if ($after_id === false || $through_id === false || (isset($_POST['through_id']) && $through_id === null)
                || ($through_id === null && $after_id !== 0)) {
                wp_send_json_error(__('Invalid backup cursor.', 'seo-wordpress'), 400);
                return;
            }
            $result = $exporter->export_browser_batch($format, $after_id, $through_id);
        } else {
            $result = $exporter->export_to($format);
        }
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
            return;
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * AJAX: Save approved title
     */
    public function ajax_save_title() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $value = isset($_POST['value']) ? sanitize_text_field(wp_unslash($_POST['value'])) : '';
        
        if (!$post_id || empty($value)) {
            wp_send_json_error(__('Invalid data', 'seo-wordpress'));
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        update_post_meta($post_id, '_aiseo_meta_title', $value);
        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');
        
        wp_send_json_success(array('post_id' => $post_id, 'title' => $value));
    }
    
    /**
     * AJAX: Save approved description
     */
    public function ajax_save_description() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $value = isset($_POST['value']) ? sanitize_textarea_field(wp_unslash($_POST['value'])) : '';
        
        if (!$post_id || empty($value)) {
            wp_send_json_error(__('Invalid data', 'seo-wordpress'));
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        update_post_meta($post_id, '_aiseo_meta_description', $value);
        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');
        
        wp_send_json_success(array('post_id' => $post_id, 'description' => $value));
    }

    /**
     * AJAX: Save approved focus keyword.
     */
    public function ajax_save_keyword() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $value = isset($_POST['value']) ? sanitize_text_field(wp_unslash($_POST['value'])) : '';

        if (!$post_id) {
            wp_send_json_error(__('Invalid data.', 'seo-wordpress'), 400);
            return;
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        update_post_meta($post_id, '_aiseo_focus_keyword', $value);
        if (class_exists('AISEO_Analysis')) {
            (new AISEO_Analysis())->compute_and_save_score($post_id);
        }
        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');

        wp_send_json_success(array('post_id' => $post_id, 'keyword' => $value));
    }

    /**
     * AJAX: Paginated post listing for the inline bulk SEO editor.
     */
    public function ajax_bulk_list_posts() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        if (!class_exists('AISEO_Bulk_Edit')) {
            wp_send_json_error(__('Bulk Edit class not found.', 'seo-wordpress'));
            return;
        }

        $args = array(
            'paged' => isset($_POST['paged']) ? absint($_POST['paged']) : 1,
            'per_page' => isset($_POST['per_page']) ? absint($_POST['per_page']) : 25,
            's' => isset($_POST['s']) ? sanitize_text_field(wp_unslash($_POST['s'])) : '',
            'post_type' => isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'all',
            'post_status' => isset($_POST['post_status']) ? sanitize_key(wp_unslash($_POST['post_status'])) : 'any',
            'filter' => isset($_POST['filter']) ? sanitize_key(wp_unslash($_POST['filter'])) : 'all',
            'orderby' => isset($_POST['orderby']) ? sanitize_key(wp_unslash($_POST['orderby'])) : 'date',
            'order' => isset($_POST['order']) ? sanitize_key(wp_unslash($_POST['order'])) : 'DESC',
        );

        $bulk = new AISEO_Bulk_Edit();
        wp_send_json_success($bulk->get_posts_for_editing($args));
    }

    /**
     * AJAX: Save modified rows from the inline bulk SEO editor.
     */
    public function ajax_bulk_save_rows() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- JSON payload decoded and sanitized per-field below.
        $raw_input = isset($_POST['updates']) ? wp_unslash($_POST['updates']) : (isset($_POST['rows']) ? wp_unslash($_POST['rows']) : null);
        if ($raw_input === null) {
            wp_send_json_error(__('No updates provided.', 'seo-wordpress'), 400);
            return;
        }
        $rows = is_string($raw_input) ? json_decode($raw_input, true) : $raw_input;
        if (!is_array($rows) || empty($rows)) {
            wp_send_json_error(__('Invalid updates payload.', 'seo-wordpress'), 400);
            return;
        }

        $rows = array_slice($rows, 0, 200);
        $sanitized_updates = array();
        $failed = 0;
        $errors = array();

        foreach ($rows as $row) {
            if (!is_array($row)) {
                $failed++;
                continue;
            }
            $pid = isset($row['post_id']) ? absint($row['post_id']) : (isset($row['ID']) ? absint($row['ID']) : 0);
            if (!$pid || !current_user_can('edit_post', $pid)) {
                $failed++;
                $errors[] = sprintf(
                    /* translators: %d: post ID */
                    __('Permission denied for post %d.', 'seo-wordpress'),
                    $pid
                );
                continue;
            }
            $entry = array('post_id' => $pid);
            if (array_key_exists('meta_title', $row)) {
                $entry['meta_title'] = sanitize_text_field((string) $row['meta_title']);
            }
            if (array_key_exists('meta_description', $row)) {
                $entry['meta_description'] = sanitize_textarea_field((string) $row['meta_description']);
            }
            if (array_key_exists('focus_keyword', $row)) {
                $entry['focus_keyword'] = sanitize_text_field((string) $row['focus_keyword']);
            }
            if (count($entry) > 1) {
                $sanitized_updates[] = $entry;
            }
        }

        $updated_count = 0;
        $scores = array();

        if (!empty($sanitized_updates) && class_exists('AISEO_Bulk_Edit')) {
            $bulk = new AISEO_Bulk_Edit();
            $result = $bulk->bulk_update($sanitized_updates);
            if (is_wp_error($result)) {
                wp_send_json_error($result->get_error_message());
                return;
            }
            $updated_count = isset($result['success']) ? (int) $result['success'] : 0;
            $failed += isset($result['failed']) ? (int) $result['failed'] : 0;
            if (!empty($result['errors']) && is_array($result['errors'])) {
                $errors = array_merge($errors, $result['errors']);
            }
            if (!empty($result['updated']) && is_array($result['updated']) && class_exists('AISEO_Analysis')) {
                $analysis = new AISEO_Analysis();
                foreach ($result['updated'] as $updated_item) {
                    $uid = isset($updated_item['post_id']) ? absint($updated_item['post_id']) : 0;
                    if ($uid) {
                        $scores[$uid] = $analysis->compute_and_save_score($uid);
                    }
                }
            }
        } elseif (!empty($sanitized_updates)) {
            $analysis = class_exists('AISEO_Analysis') ? new AISEO_Analysis() : null;
            foreach ($sanitized_updates as $entry) {
                $uid = $entry['post_id'];
                if (isset($entry['meta_title'])) {
                    update_post_meta($uid, '_aiseo_meta_title', $entry['meta_title']);
                }
                if (isset($entry['meta_description'])) {
                    update_post_meta($uid, '_aiseo_meta_description', $entry['meta_description']);
                }
                if (isset($entry['focus_keyword'])) {
                    update_post_meta($uid, '_aiseo_focus_keyword', $entry['focus_keyword']);
                }
                if ($analysis) {
                    $scores[$uid] = $analysis->compute_and_save_score($uid);
                }
                $updated_count++;
            }
        }

        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');

        wp_send_json_success(array(
            'updated' => $updated_count,
            'failed' => $failed,
            'errors' => $errors,
            'scores' => $scores,
        ));
    }

    /**
     * AJAX: Generate AI article preview without creating a draft post prematurely.
     */
    public function ajax_generate_content() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        $topic = isset($_POST['topic']) ? sanitize_textarea_field(wp_unslash($_POST['topic'])) : '';
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'post';
        $length = isset($_POST['length']) ? sanitize_key(wp_unslash($_POST['length'])) : 'medium';
        $tone = isset($_POST['tone']) ? sanitize_key(wp_unslash($_POST['tone'])) : 'professional';

        if ($topic === '') {
            wp_send_json_error(__('Topic is required.', 'seo-wordpress'), 400);
            return;
        }

        $word_targets = array(
            'tiny' => 120,
            'brief' => 250,
            'short' => 400,
            'medium' => 800,
            'long' => 1400,
        );
        $target_words = isset($word_targets[$length]) ? $word_targets[$length] : 800;

        $prompt = sprintf(
            "Write a comprehensive, SEO-optimized %s article about: \"%s\".\nTarget word count: approximately %d words.\nTone: %s.\n",
            $post_type,
            $topic,
            $target_words,
            $tone
        );
        if ($keyword !== '') {
            $prompt .= sprintf("Primary focus keyword: \"%s\" (use naturally in title, intro, and subheadings).\n", $keyword);
        }
        $prompt .= "Format the article content using clean semantic HTML (<h2>, <h3>, <p>, <ul>, <li>). Also provide an SEO meta title (under 60 characters) and meta description (120-160 characters).";

        $schema = array(
            'name' => 'generated_article_preview',
            'schema' => array(
                'type' => 'object',
                'properties' => array(
                    'title' => array('type' => 'string'),
                    'content' => array('type' => 'string'),
                    'meta_title' => array('type' => 'string'),
                    'meta_description' => array('type' => 'string'),
                ),
                'required' => array('title', 'content', 'meta_title', 'meta_description'),
                'additionalProperties' => false,
            ),
        );

        $api = new AISEO_API();
        $structured = $api->make_structured_request($prompt, $schema, array(
            'max_tokens' => 2500,
            'temperature' => 0.7,
            'max_retries' => 2,
        ));

        if (!is_wp_error($structured) && is_array($structured)) {
            wp_send_json_success(array(
                'title' => sanitize_text_field((string) ($structured['title'] ?? $topic)),
                'content' => wp_kses_post((string) ($structured['content'] ?? '')),
                'meta_title' => sanitize_text_field((string) ($structured['meta_title'] ?? $topic)),
                'meta_description' => sanitize_textarea_field((string) ($structured['meta_description'] ?? '')),
            ));
            return;
        }

        // Fall back to plain text generation if structured JSON schema failed (preserve auth/config errors).
        if (is_wp_error($structured) && in_array($structured->get_error_code(), array('no_api_key', 'rate_limit', 'rate_limit_exceeded', 'circuit_breaker', 'circuit_breaker_open'), true)) {
            wp_send_json_error($structured->get_error_message());
            return;
        }

        $fallback_content = $api->make_request($prompt, array(
            'max_tokens' => 2000,
            'temperature' => 0.7,
        ));

        if (is_wp_error($fallback_content)) {
            wp_send_json_error($fallback_content->get_error_message());
            return;
        }

        $clean_content = wp_kses_post(trim((string) $fallback_content));
        $excerpt = AISEO_Helpers::truncate_text(wp_strip_all_tags($clean_content), 155, '');

        wp_send_json_success(array(
            'title' => sanitize_text_field($topic),
            'content' => $clean_content,
            'meta_title' => sanitize_text_field(AISEO_Helpers::truncate_text($topic, 60, '')),
            'meta_description' => sanitize_textarea_field($excerpt),
        ));
    }

    /**
     * AJAX: Clear all AISEO transients and sitemap caches.
     */
    public function ajax_clear_cache() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        $transients = array(
            'aiseo_dashboard_counts',
            'aiseo_dashboard_audit',
            'aiseo_image_seo_ai_count',
            'aiseo_image_seo_stats',
            'aiseo_detected_seo_plugins',
            'aiseo_gsc_summary',
            'aiseo_orphan_posts',
            'aiseo_redirect_stats',
            'aiseo_404_summary',
            'aiseo_regex_redirects',
            'aiseo_sitemap_populated_types',
            'aiseo_schema_aggregation_doc',
        );
        foreach ($transients as $transient) {
            delete_transient($transient);
        }
        AISEO_Llms::clear_cache();

        if (class_exists('AISEO_Sitemap')) {
            (new AISEO_Sitemap())->clear_cache();
        }
        if (class_exists('AISEO_Internal_Linking')) {
            (new AISEO_Internal_Linking())->clear_all_caches();
        }

        wp_send_json_success(array(
            'message' => __('All AISEO caches cleared.', 'seo-wordpress'),
        ));
    }

    /**
     * AJAX: Clear all 404 monitor log entries.
     */
    public function ajax_clear_404_log() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('aiseo_manage_redirects') && !current_user_can('aiseo_manage_settings') && !current_user_can('manage_options')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        if (!class_exists('AISEO_Redirects')) {
            wp_send_json_error(__('Redirects module not found.', 'seo-wordpress'));
            return;
        }

        $cleared = (new AISEO_Redirects())->clear_404_log();
        if (!$cleared) {
            wp_send_json_error(__('Failed to clear 404 log.', 'seo-wordpress'));
            return;
        }

        wp_send_json_success(array(
            'message' => __('404 log cleared.', 'seo-wordpress'),
        ));
    }

    /**
     * AJAX: Load orphan posts asynchronously for the Dashboard audit card.
     */
    public function ajax_dashboard_orphans() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        if (!class_exists('AISEO_Internal_Linking')) {
            wp_send_json_success(array('orphans' => array(), 'total' => 0));
            return;
        }

        $linker = new AISEO_Internal_Linking();
        $report = $linker->detect_orphans(array(
            'limit' => 10,
            'use_cache' => true,
        ));
        $raw_orphans = (is_array($report) && isset($report['orphans']) && is_array($report['orphans'])) ? $report['orphans'] : array();
        $items = array();

        foreach (array_slice($raw_orphans, 0, 10) as $orphan) {
            $pid = isset($orphan['post_id']) ? absint($orphan['post_id']) : 0;
            if (!$pid) {
                continue;
            }
            $edit_url = current_user_can('edit_post', $pid) ? get_edit_post_link($pid, 'raw') : '';
            $permalink = isset($orphan['post_url']) ? (string) $orphan['post_url'] : (string) get_permalink($pid);
            $items[] = array(
                'id' => $pid,
                'title' => sanitize_text_field(isset($orphan['post_title']) ? (string) $orphan['post_title'] : (string) get_the_title($pid)),
                'edit_url' => is_string($edit_url) ? esc_url_raw($edit_url) : '',
                'permalink' => esc_url_raw($permalink),
                'repair_url' => AISEO_Link_Repairs::url(array('target' => $pid)),
            );
        }

        wp_send_json_success(array(
            'orphans' => $items,
            'complete' => !empty($report['complete']),
            'total' => isset($report['total']) ? (int) $report['total'] : count($items),
        ));
    }

    /**
     * AJAX: Search public non-attachment posts for SEO Tools post selector.
     */
    public function ajax_search_posts() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');

        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied.', 'seo-wordpress'), 403);
            return;
        }

        $q = isset($_POST['q']) ? sanitize_text_field(wp_unslash($_POST['q'])) : '';
        $post_types = get_post_types(array('public' => true), 'names');
        unset($post_types['attachment']);
        $post_types = array_values($post_types);
        if (empty($post_types)) {
            $post_types = array('post', 'page');
        }

        $query_args = array(
            'post_type' => $post_types,
            'post_status' => array('publish', 'draft'),
            'posts_per_page' => 30,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
            'update_post_meta_cache' => false,
            'update_post_term_cache' => false,
        );
        if ($q !== '') {
            $query_args['s'] = $q;
        }

        $found_posts = get_posts($query_args);
        $posts = array();
        foreach ($found_posts as $post_obj) {
            if (!current_user_can('edit_post', $post_obj->ID)) {
                continue;
            }
            $posts[] = array(
                'ID' => (int) $post_obj->ID,
                'title' => (string) ($post_obj->post_title !== '' ? $post_obj->post_title : __('(no title)', 'seo-wordpress')),
                'post_type' => (string) $post_obj->post_type,
                'post_status' => (string) $post_obj->post_status,
            );
        }

        wp_send_json_success(array('posts' => $posts));
    }

    /**
     * AJAX: Find images missing alt text
     */
    public function ajax_find_missing_alt() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        // Get bounded batch of published posts with images (scoped to own posts unless user can edit others' posts).
        $query_args = array(
            'post_type' => 'any',
            'posts_per_page' => 100,
            'post_status' => 'publish',
        );
        if (!current_user_can('edit_others_posts')) {
            $query_args['author'] = get_current_user_id();
        }
        $posts = get_posts($query_args);
        
        $images_without_alt = array();
        
        foreach ($posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) {
                continue;
            }
            // Find images in post content
            preg_match_all('/<img[^>]+>/i', $post->post_content, $matches);
            
            if (!empty($matches[0])) {
                foreach ($matches[0] as $img_tag) {
                    // Check if alt attribute is missing or empty
                    if (!preg_match('/alt=["\']([^"\']*)["\']/', $img_tag, $alt_match) || empty($alt_match[1])) {
                        // Extract src
                        if (preg_match('/src=["\']([^"\']+)["\']/', $img_tag, $src_match)) {
                            $images_without_alt[] = array(
                                'url' => $src_match[1],
                                'post_title' => $post->post_title,
                                'post_id' => $post->ID,
                                'edit_url' => get_edit_post_link($post->ID, 'raw')
                            );
                        }
                    }
                }
            }
        }
        
        wp_send_json_success($images_without_alt);
    }
    
    /**
     * AJAX: Generate alt text for single image
     */
    public function ajax_generate_single_alt() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $image_url = isset($_POST['image_url']) ? esc_url_raw(wp_unslash($_POST['image_url'])) : '';
        
        if (!$post_id || !$image_url) {
            wp_send_json_error(__('Invalid data', 'seo-wordpress'));
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found', 'seo-wordpress'));
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        
        // Generate alt text using Image SEO / AI helper
        $alt_text = $this->alt_text_for_image($image_url);
        
        // Find the image tag in post content and add alt attribute
        $content = $post->post_content;
        $image_url_escaped = preg_quote($image_url, '/');
        
        // Match img tag with this src
        $pattern = '/<img([^>]*src=["\']' . $image_url_escaped . '["\'][^>]*)>/i';
        
        if (preg_match($pattern, $content, $matches)) {
            $img_tag = $matches[0];
            
            // Safely set or replace existing alt attribute without backreference corruption
            $new_img_tag = $this->set_img_alt_attribute($img_tag, $alt_text);
            
            // Replace in content
            $new_content = str_replace($img_tag, $new_img_tag, $content);
            
            // Update post (wp_slash preserves backslashes because wp_update_post runs wp_unslash).
            $updated = wp_update_post(array(
                'ID' => $post_id,
                'post_content' => wp_slash($new_content),
            ));
            
            if (is_wp_error($updated) || !$updated) {
                wp_send_json_error(__('Failed to update post', 'seo-wordpress'));
            }
            
            wp_send_json_success(array(
                'alt_text' => $alt_text,
                'post_id' => $post_id
            ));
        } else {
            wp_send_json_error(__('Image not found in post content', 'seo-wordpress'));
        }
    }
    
    /**
     * Convert HTML content to Gutenberg blocks format using WordPress serialize_blocks
     * 
     * @param string $html HTML content
     * @return string Gutenberg blocks formatted content
     */
    private function convert_html_to_blocks($html) {
        if (empty($html)) {
            return '';
        }
        
        // Remove any wrapper divs with inline styles (enhanced content wrappers)
        $html = preg_replace('/<div[^>]*style="background[^"]*"[^>]*>(.*?)<\/div>/is', '$1', $html);
        
        // Check if this is FAQ content and handle specially
        if (strpos($html, 'class="aiseo-faq"') !== false || strpos($html, 'class="faq-item"') !== false) {
            return $this->convert_faq_to_blocks($html);
        }
        
        // If content has no HTML block tags (e.g. Markdown outline/FAQ/brief), use Markdown-aware converter directly.
        if (!preg_match('/<(h[1-6]|p|ul|ol|li|blockquote|div|table|pre)\b/i', $html)) {
            return $this->simple_html_to_blocks($html);
        }

        // Parse HTML into block array
        $block_array = array();
        
        // Wrap in root <div> because LIBXML_HTML_NOIMPLIED omits <html>/<body> wrappers.
        $dom = new DOMDocument();
        $prev_use_errors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . '<div>' . $html . '</div>', LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev_use_errors);
        
        $root = $dom->documentElement;
        if (!$root) {
            return $this->simple_html_to_blocks($html);
        }
        
        foreach ($root->childNodes as $node) {
            if ($node->nodeType === XML_TEXT_NODE) {
                $trimmed_text = trim($node->textContent);
                if ($trimmed_text !== '') {
                    $safe_text = '<p>' . esc_html($trimmed_text) . '</p>';
                    $block_array[] = array(
                        'blockName' => 'core/paragraph',
                        'attrs' => array(),
                        'innerBlocks' => array(),
                        'innerHTML' => $safe_text,
                        'innerContent' => array($safe_text),
                    );
                }
                continue;
            }
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            
            $tagName = strtolower($node->nodeName);
            $content = wp_kses_post($dom->saveHTML($node));
            
            switch ($tagName) {
                case 'h1':
                case 'h2':
                case 'h3':
                case 'h4':
                case 'h5':
                case 'h6':
                    $level = max(1, min(6, (int) substr($tagName, 1)));
                    $text = esc_html($node->textContent);
                    $block_array[] = array(
                        'blockName' => 'core/heading',
                        'attrs' => array('level' => $level),
                        'innerBlocks' => array(),
                        'innerHTML' => "<$tagName>$text</$tagName>",
                        'innerContent' => array("<$tagName>$text</$tagName>")
                    );
                    break;
                    
                case 'p':
                    $block_array[] = array(
                        'blockName' => 'core/paragraph',
                        'attrs' => array(),
                        'innerBlocks' => array(),
                        'innerHTML' => $content,
                        'innerContent' => array($content)
                    );
                    break;
                    
                case 'ul':
                case 'ol':
                    $list_attrs = ($tagName === 'ol') ? array('ordered' => true) : array();
                    $block_array[] = array(
                        'blockName' => 'core/list',
                        'attrs' => $list_attrs,
                        'innerBlocks' => array(),
                        'innerHTML' => $content,
                        'innerContent' => array($content)
                    );
                    break;
                    
                case 'blockquote':
                    $block_array[] = array(
                        'blockName' => 'core/quote',
                        'attrs' => array(),
                        'innerBlocks' => array(),
                        'innerHTML' => $content,
                        'innerContent' => array($content)
                    );
                    break;
                    
                default:
                    // Wrap unknown elements in paragraph block
                    $block_array[] = array(
                        'blockName' => 'core/paragraph',
                        'attrs' => array(),
                        'innerBlocks' => array(),
                        'innerHTML' => $content,
                        'innerContent' => array($content)
                    );
                    break;
            }
        }
        
        if (empty($block_array)) {
            return $this->simple_html_to_blocks($html);
        }

        // Use WordPress serialize_blocks function for proper block format
        return serialize_blocks($block_array);
    }
    
    /**
     * Convert FAQ HTML to Gutenberg blocks
     * 
     * @param string $html FAQ HTML content
     * @return string Gutenberg blocks formatted content
     */
    private function convert_faq_to_blocks($html) {
        $block_array = array();
        
        // Parse FAQ HTML
        $dom = new DOMDocument();
        $prev_use_errors = libxml_use_internal_errors(true);
        $dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_NONET | LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD | LIBXML_NOERROR | LIBXML_NOWARNING);
        libxml_clear_errors();
        libxml_use_internal_errors($prev_use_errors);
        
        // Find all faq-item divs
        $xpath = new DOMXPath($dom);
        $faq_items = $xpath->query("//div[contains(@class, 'faq-item')]");
        
        if ($faq_items && $faq_items->length > 0) {
            foreach ($faq_items as $item) {
                // Get question (h3)
                $h3_nodes = $item->getElementsByTagName('h3');
                if ($h3_nodes->length > 0) {
                    $question = esc_html(trim($h3_nodes->item(0)->textContent));
                    $block_array[] = array(
                        'blockName' => 'core/heading',
                        'attrs' => array('level' => 3),
                        'innerBlocks' => array(),
                        'innerHTML' => "<h3>$question</h3>",
                        'innerContent' => array("<h3>$question</h3>")
                    );
                }
                
                // Get answer (p)
                $p_nodes = $item->getElementsByTagName('p');
                if ($p_nodes->length > 0) {
                    $answer = esc_html(trim($p_nodes->item(0)->textContent));
                    $block_array[] = array(
                        'blockName' => 'core/paragraph',
                        'attrs' => array(),
                        'innerBlocks' => array(),
                        'innerHTML' => "<p>$answer</p>",
                        'innerContent' => array("<p>$answer</p>")
                    );
                }
            }
        } else {
            // Fallback: look for Q: and A: patterns
            $lines = explode("\n", wp_strip_all_tags($html));
            foreach ($lines as $line) {
                $line = trim($line);
                if (empty($line)) continue;
                
                if (preg_match('/^Q:\s*(.+)$/i', $line, $matches)) {
                    $q_text = esc_html($matches[1]);
                    $block_array[] = array(
                        'blockName' => 'core/heading',
                        'attrs' => array('level' => 3),
                        'innerBlocks' => array(),
                        'innerHTML' => "<h3>" . $q_text . "</h3>",
                        'innerContent' => array("<h3>" . $q_text . "</h3>")
                    );
                } elseif (preg_match('/^A:\s*(.+)$/i', $line, $matches)) {
                    $a_text = esc_html($matches[1]);
                    $block_array[] = array(
                        'blockName' => 'core/paragraph',
                        'attrs' => array(),
                        'innerBlocks' => array(),
                        'innerHTML' => "<p>" . $a_text . "</p>",
                        'innerContent' => array("<p>" . $a_text . "</p>")
                    );
                }
            }
        }
        
        return serialize_blocks($block_array);
    }
    
    /**
     * Simple fallback HTML to blocks converter
     * 
     * @param string $html HTML content
     * @return string Gutenberg blocks formatted content
     */
    private function simple_html_to_blocks($html) {
        $lines = preg_split('/\r\n|\r|\n/', trim((string) $html));
        $block_array = array();
        $para_lines = array();
        $list_items = array();
        $list_type = '';

        $flush_para = function () use (&$para_lines, &$block_array) {
            if (empty($para_lines)) {
                return;
            }
            $safe_para = wp_kses_post(implode("\n", $para_lines));
            $block_array[] = array(
                'blockName' => 'core/paragraph',
                'attrs' => array(),
                'innerBlocks' => array(),
                'innerHTML' => "<p>$safe_para</p>",
                'innerContent' => array("<p>$safe_para</p>"),
            );
            $para_lines = array();
        };

        $flush_list = function () use (&$list_items, &$list_type, &$block_array) {
            if (empty($list_items)) {
                return;
            }
            $tag = ($list_type === 'ol') ? 'ol' : 'ul';
            $lis = '';
            foreach ($list_items as $item_text) {
                $lis .= '<li>' . wp_kses_post($item_text) . '</li>';
            }
            $list_html = "<{$tag}>{$lis}</{$tag}>";
            $block_array[] = array(
                'blockName' => 'core/list',
                'attrs' => ($tag === 'ol') ? array('ordered' => true) : array(),
                'innerBlocks' => array(),
                'innerHTML' => $list_html,
                'innerContent' => array($list_html),
            );
            $list_items = array();
            $list_type = '';
        };

        foreach ($lines as $raw_line) {
            $line = trim($raw_line);
            if ($line === '') {
                $flush_para();
                $flush_list();
                continue;
            }

            if (preg_match('/^(#{1,6})\s+(.+)$/', $line, $matches)) {
                $flush_para();
                $flush_list();
                $level = max(1, min(6, strlen($matches[1])));
                $text = esc_html(trim($matches[2]));
                $block_array[] = array(
                    'blockName' => 'core/heading',
                    'attrs' => array('level' => $level),
                    'innerBlocks' => array(),
                    'innerHTML' => "<h{$level}>{$text}</h{$level}>",
                    'innerContent' => array("<h{$level}>{$text}</h{$level}>"),
                );
                continue;
            }

            if (preg_match('/^[-*+]\s+(.+)$/', $line, $matches)) {
                $flush_para();
                if ($list_type !== 'ul') {
                    $flush_list();
                    $list_type = 'ul';
                }
                $list_items[] = trim($matches[1]);
                continue;
            }

            if (preg_match('/^\d+\.\s+(.+)$/', $line, $matches)) {
                $flush_para();
                if ($list_type !== 'ol') {
                    $flush_list();
                    $list_type = 'ol';
                }
                $list_items[] = trim($matches[1]);
                continue;
            }

            $flush_list();
            $para_lines[] = $line;
        }

        $flush_para();
        $flush_list();

        return serialize_blocks($block_array);
    }

    /**
     * Safely extract a numeric sub-score from an analysis payload.
     *
     * @param array  $analysis Decoded analysis array.
     * @param string $key      Analysis metric key.
     * @param int    $default  Fallback score if absent.
     * @return int
     */
    private function extract_analysis_score($analysis, $key, $default = 100) {
        if (!is_array($analysis)) {
            return $default;
        }
        if (isset($analysis['analyses'][$key]) && is_array($analysis['analyses'][$key]) && isset($analysis['analyses'][$key]['score'])) {
            return (int) $analysis['analyses'][$key]['score'];
        }
        if (isset($analysis[$key]) && is_array($analysis[$key]) && isset($analysis[$key]['score'])) {
            return (int) $analysis[$key]['score'];
        }
        if (isset($analysis[$key]) && is_numeric($analysis[$key])) {
            return (int) $analysis[$key];
        }
        return $default;
    }
    
    /**
     * AJAX: Improve SEO Meta (Title & Description)
     */
    public function ajax_improve_seo_meta() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $current_title = isset($_POST['current_title']) ? sanitize_text_field(wp_unslash($_POST['current_title'])) : '';
        $current_description = isset($_POST['current_description']) ? sanitize_textarea_field(wp_unslash($_POST['current_description'])) : '';
        $analysis_raw = isset($_POST['analysis']) ? sanitize_text_field(wp_unslash($_POST['analysis'])) : '';
        $analysis = $analysis_raw !== '' ? json_decode($analysis_raw, true) : array();
        if (!is_array($analysis)) {
            $analysis = array();
        }
        
        if (!$post_id) {
            wp_send_json_error(__('Missing required data', 'seo-wordpress'));
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error(__('Post not found', 'seo-wordpress'));
            return;
        }

        if ($current_title === '') {
            $saved_meta_title = (string) get_post_meta($post_id, '_aiseo_meta_title', true);
            $current_title = $saved_meta_title !== '' ? $saved_meta_title : (string) $post->post_title;
        }
        if ($current_title === '') {
            wp_send_json_error(__('Missing required data', 'seo-wordpress'));
            return;
        }
        if ($current_description === '') {
            $current_description = (string) get_post_meta($post_id, '_aiseo_meta_description', true);
        }
        
        $focus_keyword = isset($_POST['focus_keyword'])
            ? sanitize_text_field(wp_unslash($_POST['focus_keyword']))
            : (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);
        
        // Build improvement prompt based on analysis
        $improvements = array();
        if ($this->extract_analysis_score($analysis, 'keyword_in_title', 100) < 50 && $focus_keyword !== '') {
            $improvements[] = "Include the focus keyword '{$focus_keyword}' in the title";
        }
        
        $prompt = "Improve this SEO meta title: '{$current_title}'\n\n";
        $prompt .= "Requirements:\n";
        $prompt .= "- Keep it between 30 and 60 characters\n";
        $prompt .= "- Make minimal changes\n";
        $prompt .= "- Keep the same meaning\n";
        if (!empty($improvements)) {
            $prompt .= "- " . implode("\n- ", $improvements) . "\n";
        }
        $prompt .= "\nReturn ONLY the improved SEO title, nothing else.";
        
        try {
            $api = new AISEO_API();
            $improved_title = $api->make_request($prompt, array(
                'max_tokens' => 80,
                'temperature' => 0.5,
            ));
            
            if (is_wp_error($improved_title)) {
                wp_send_json_error($improved_title->get_error_message());
                return;
            }
            
            // Clean up the response
            $improved_title = trim(wp_strip_all_tags((string) $improved_title), " \t\n\r\0\x0B\"'");

            $improved_description = $current_description;
            $desc_source = trim((string) $post->post_content) !== '' ? (string) $post->post_content : $current_title;
            $desc_result = $api->generate_meta_description($desc_source, $focus_keyword);
            if (!is_wp_error($desc_result) && is_string($desc_result) && trim($desc_result) !== '') {
                $improved_description = trim(wp_strip_all_tags($desc_result), " \t\n\r\0\x0B\"'");
            }
            
            wp_send_json_success(array(
                'meta_title' => $improved_title,
                'meta_description' => $improved_description,
                'title' => $improved_title,
                'description' => $improved_description,
                'original' => $current_title,
            ));
        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(__('Failed to improve SEO metadata: %s', 'seo-wordpress'), $e->getMessage()));
        }
    }
    
    /**
     * AJAX: Improve Content Block
     */
    public function ajax_improve_content_block() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            return;
        }
        
        $content = isset($_POST['content']) ? sanitize_textarea_field(wp_unslash($_POST['content'])) : '';
        $block_type = isset($_POST['block_type']) ? sanitize_text_field(wp_unslash($_POST['block_type'])) : '';
        $analysis_raw = isset($_POST['analysis']) ? sanitize_text_field(wp_unslash($_POST['analysis'])) : '';
        $analysis = $analysis_raw !== '' ? json_decode($analysis_raw, true) : array();
        if (!is_array($analysis)) {
            $analysis = array();
        }
        
        if (!$content) {
            wp_send_json_error(__('No content provided', 'seo-wordpress'));
            return;
        }
        
        // Build improvement instructions based on analysis
        $instructions = array();
        
        if ($this->extract_analysis_score($analysis, 'readability', 100) < 50) {
            $instructions[] = "Use shorter sentences and simpler words";
        }
        
        if ($this->extract_analysis_score($analysis, 'sentence_length', 100) < 70) {
            $instructions[] = "Shorten long sentences";
        }
        
        if ($this->extract_analysis_score($analysis, 'keyword_density', 100) < 30) {
            $focus_keyword = isset($analysis['focus_keyword']) ? sanitize_text_field((string) $analysis['focus_keyword']) : '';
            if ($focus_keyword !== '') {
                $instructions[] = "Naturally include the keyword '{$focus_keyword}' if relevant";
            }
        }
        
        $prompt = "Improve this content for SEO:\n\n{$content}\n\n";
        $prompt .= "Requirements:\n";
        $prompt .= "- Make MINIMAL changes only\n";
        $prompt .= "- Keep the same structure and length\n";
        $prompt .= "- Preserve the original meaning\n";
        $prompt .= "- Keep the same number of sentences\n";
        
        if (!empty($instructions)) {
            $prompt .= "- " . implode("\n- ", $instructions) . "\n";
        }
        
        $prompt .= "\nReturn ONLY the improved content, nothing else. No explanations.";
        
        try {
            $api = new AISEO_API();
            $improved_content = $api->make_request($prompt, array(
                'max_tokens' => 600,
                'temperature' => 0.5,
            ));
            
            if (is_wp_error($improved_content)) {
                wp_send_json_error($improved_content->get_error_message());
                return;
            }
            
            // Clean up and preserve HTML structure if it was a heading
            $improved_content = trim((string) $improved_content);
            
            if ($block_type === 'core/heading') {
                $improved_content = wp_strip_all_tags($improved_content);
            } else {
                $improved_content = wp_kses_post($improved_content);
            }
            
            wp_send_json_success($improved_content);
        } catch (Exception $e) {
            /* translators: %s: error message */
            wp_send_json_error(sprintf(__('Failed to improve content: %s', 'seo-wordpress'), $e->getMessage()));
        }
    }
}

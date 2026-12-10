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
        add_action('admin_menu', array($this, 'hide_easy_submenus'), 99);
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
        add_action('admin_post_aiseo_import_redirection', array($this, 'handle_import_redirection'));
        add_action('admin_post_aiseo_monitor_backlink', array($this, 'handle_monitor_backlink'));
        add_action('admin_post_aiseo_monitor_competitor', array($this, 'handle_monitor_competitor'));
        add_action('admin_post_aiseo_404_notify', array($this, 'handle_404_notify'));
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
        add_action('wp_ajax_aiseo_fill_missing_format', array($this, 'ajax_fill_missing_format'));
        add_action('wp_ajax_aiseo_export_seo', array($this, 'ajax_export_seo'));
        add_action('wp_ajax_aiseo_save_title', array($this, 'ajax_save_title'));
        add_action('wp_ajax_aiseo_save_description', array($this, 'ajax_save_description'));

        // UI Mode & Quick Feature Toggles
        add_action('wp_ajax_aiseo_set_ui_mode', array($this, 'ajax_set_ui_mode'));
        add_action('wp_ajax_aiseo_toggle_feature', array($this, 'ajax_toggle_feature'));

        // WordPress 7.x Command Palette navigation
        add_action('admin_enqueue_scripts', array($this, 'enqueue_command_palette'), 20);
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
        if (class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready()) {
            return true;
        }
        return class_exists('AISEO_Helpers') && !empty(AISEO_Helpers::get_api_key());
    }

    /**
     * Where Easy mode sends someone who still needs an AI provider.
     *
     * @return string
     */
    public static function connect_ai_url() {
        if (function_exists('wp_ai_client_prompt') && current_user_can('manage_options')) {
            return admin_url('options-connectors.php');
        }
        return admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-api');
    }

    /**
     * Label for the connect step.
     *
     * @return string
     */
    public static function connect_ai_label() {
        if (function_exists('wp_ai_client_prompt') && current_user_can('manage_options')) {
            return __('Open Connectors', 'seo-wordpress');
        }
        return __('Connect AI', 'seo-wordpress');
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
        if (in_array($option, array('aiseo_enable_sitemap', 'aiseo_enable_llms'), true)) {
            flush_rewrite_rules(false);
        }
        wp_send_json_success(array(
            'option' => $option,
            'enabled' => $enabled,
        ));
    }

    /**
     * Register lightweight WordPress Command Palette (Cmd+K / Ctrl+K) commands.
     */
    public function enqueue_command_palette() {
        if (!current_user_can('edit_posts') || !wp_script_is('wp-commands', 'registered')) {
            return;
        }
        $commands = array();
        $commands_easy = self::get_ui_mode() === 'easy';
        if ($commands_easy && current_user_can('aiseo_manage_settings')) {
            $commands = array(
                array(
                    'name' => 'aiseo/dashboard',
                    'label' => __('AISEO: Dashboard', 'seo-wordpress'),
                    'searchLabel' => 'aiseo seo dashboard next step',
                    'url' => admin_url('admin.php?page=aiseo&tab=dashboard'),
                ),
            );
        } elseif (current_user_can('aiseo_manage_settings')) {
            $commands = array(
                array(
                    'name' => 'aiseo/dashboard',
                    'label' => __('AISEO: Dashboard', 'seo-wordpress'),
                    'searchLabel' => 'aiseo seo dashboard overview health score',
                    'url' => admin_url('admin.php?page=aiseo&tab=dashboard'),
                ),
                array(
                    'name' => 'aiseo/seo-tools',
                    'label' => __('AISEO: SEO Tools & Content Analysis', 'seo-wordpress'),
                    'searchLabel' => 'aiseo seo tools meta title description content analysis',
                    'url' => admin_url('admin.php?page=aiseo&tab=seo-tools'),
                ),
                array(
                    'name' => 'aiseo/ai-content',
                    'label' => __('AISEO: AI Content Studio', 'seo-wordpress'),
                    'searchLabel' => 'aiseo ai post creator rewrite outline faq',
                    'url' => admin_url('admin.php?page=aiseo&tab=ai-content'),
                ),
                array(
                    'name' => 'aiseo/bulk',
                    'label' => __('AISEO: Bulk Editor & Import/Export', 'seo-wordpress'),
                    'searchLabel' => 'aiseo bulk import yoast rank math aioseo seopress export',
                    'url' => admin_url('admin.php?page=aiseo&tab=bulk-operations'),
                ),
            );
        } else {
            $commands[] = array(
                'name' => 'aiseo/edit-posts',
                'label' => __('AISEO: Edit a post', 'seo-wordpress'),
                'searchLabel' => 'aiseo seo title description edit post',
                'url' => admin_url('edit.php'),
            );
        }
        if (!$commands_easy && current_user_can('upload_files')) {
            $commands[] = array(
                'name' => 'aiseo/image-seo',
                'label' => __('AISEO: Image SEO & Alt Text', 'seo-wordpress'),
                'searchLabel' => 'aiseo image seo alt text missing images',
                'url' => admin_url('admin.php?page=aiseo-image-seo'),
            );
        }
        if (!$commands_easy && current_user_can('aiseo_manage_settings')) {
            $commands[] = array(
                'name' => 'aiseo/settings',
                'label' => __('AISEO: Settings', 'seo-wordpress'),
                'searchLabel' => 'aiseo settings openai connectors schema sitemap robots',
                'url' => admin_url('admin.php?page=aiseo&tab=settings'),
            );
            $commands[] = array(
                'name' => 'aiseo/technical-seo',
                'label' => __('AISEO: Redirects & Sitemaps', 'seo-wordpress'),
                'searchLabel' => 'aiseo technical seo redirects 301 sitemap canonical',
                'url' => admin_url('admin.php?page=aiseo&tab=technical-seo'),
            );
            $commands[] = array(
                'name' => 'aiseo/setup',
                'label' => __('AISEO: Setup Wizard', 'seo-wordpress'),
                'searchLabel' => 'aiseo setup wizard onboarding quick start',
                'url' => admin_url('admin.php?page=aiseo-setup'),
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
            wp_send_json_error('Permission denied');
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
                'capability' => 'aiseo_manage_settings',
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
                'capability' => 'aiseo_manage_settings',
                'callback' => array($this, 'render_technical_seo_tab'),
            ),
            'seo-tools' => array(
                'title' => __('SEO Tools', 'seo-wordpress'),
                'icon' => 'dashicons-search',
                'capability' => 'aiseo_manage_settings',
                'callback' => array($this, 'render_seo_tools_tab'),
            ),
            'bulk-operations' => array(
                'title' => __('Bulk Operations', 'seo-wordpress'),
                'icon' => 'dashicons-admin-page',
                'capability' => 'aiseo_manage_settings',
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
                'capability' => 'manage_options',
                'callback' => array($this, 'render_advanced_tab'),
            ),
            'ai-content' => array(
                'title' => __('AI Content', 'seo-wordpress'),
                'icon' => 'dashicons-edit',
                'capability' => 'aiseo_manage_settings',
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

        if ($requested && isset($this->tabs[$requested]) && current_user_can($this->tabs[$requested]['capability'])) {
            return $requested;
        }

        foreach ($this->tabs as $tab_key => $tab) {
            if (current_user_can($tab['capability'])) {
                return $tab_key;
            }
        }

        return 'dashboard';
    }
    
    /**
     * Add admin menu
     */
    public function add_admin_menu() {
        add_menu_page(
            __('Praison AI SEO', 'seo-wordpress'),
            __('AISEO', 'seo-wordpress'),
            'aiseo_manage_settings',
            'aiseo',
            array($this, 'render_admin_page'),
            'dashicons-chart-line',
            30
        );
    }

    /**
     * Keep the WordPress menu to one AISEO item in Easy mode.
     * The screens stay available by their own address.
     */
    public function hide_easy_submenus() {
        if (self::get_ui_mode() !== 'easy') {
            return;
        }
        remove_submenu_page('aiseo', 'aiseo-image-seo');
        remove_submenu_page('aiseo', 'aiseo-shop-seo');
        remove_submenu_page('aiseo', 'aiseo-setup');
    }
    
    /**
     * Enqueue admin assets
     */
    public function enqueue_admin_assets($hook) {
        // Only load on AISEO pages
        if (strpos($hook, 'aiseo') === false) {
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
            'strings' => array(
                'generating' => __('Generating...', 'seo-wordpress'),
                'success' => __('Success!', 'seo-wordpress'),
                'error' => __('Error occurred', 'seo-wordpress'),
                'confirm' => __('Are you sure?', 'seo-wordpress'),
                'sessionExpired' => __('Session expired. Please refresh the page.', 'seo-wordpress'),
                'redirectAdded' => __('Redirect added.', 'seo-wordpress'),
                'featureOn' => __('On', 'seo-wordpress'),
                'featureOff' => __('Off', 'seo-wordpress'),
                'saved' => __('Saved', 'seo-wordpress'),
                'unsavedChanges' => __('You have unsaved changes', 'seo-wordpress'),
                'easyModeEnabled' => __('Easy mode active — showing essentials.', 'seo-wordpress'),
                'advancedModeEnabled' => __('Advanced mode active — all power tools shown.', 'seo-wordpress'),
                'showEveryControl' => __('Show every control', 'seo-wordpress'),
                'useEasyMode' => __('Use Easy mode', 'seo-wordpress'),
            ),
        ));

        if ($tab === 'bulk-operations') {
            wp_enqueue_script(
                'aiseo-bulk',
                AISEO_PLUGIN_URL . 'admin/js/aiseo-bulk.js',
                array('jquery', 'aiseo-admin'),
                AISEO_VERSION,
                true
            );
            wp_localize_script('aiseo-bulk', 'aiseoBulk', array(
                'i18n' => array(
                    'selectPosts' => __('Please select at least one post', 'seo-wordpress'),
                    'processing' => __('Processing', 'seo-wordpress'),
                    'of' => __('of', 'seo-wordpress'),
                    'complete' => __('Complete! Review and approve changes below.', 'seo-wordpress'),
                    'selectSave' => __('Please select at least one item to save', 'seo-wordpress'),
                    'saving' => __('Saving...', 'seo-wordpress'),
                    'saveApproved' => __('Save Approved Changes', 'seo-wordpress'),
                    'saved' => __('Saved', 'seo-wordpress'),
                    'changes' => __('changes successfully!', 'seo-wordpress'),
                    'title' => __('Title', 'seo-wordpress'),
                    'description' => __('Description', 'seo-wordpress'),
                    'analysis' => __('Analysis', 'seo-wordpress'),
                    'newField' => __('New', 'seo-wordpress'),
                    'error' => __('Error', 'seo-wordpress'),
                    'unknownError' => __('Unknown error', 'seo-wordpress'),
                    'noResults' => __('No results to display.', 'seo-wordpress'),
                    'sessionError' => __('Session Error: Please log out and log back in to WordPress', 'seo-wordpress'),
                    'connectionError' => __('Connection error', 'seo-wordpress'),
                    'importConfirm' => __('Import SEO data from this plugin? This may take a few minutes.', 'seo-wordpress'),
                    'importing' => __('Importing...', 'seo-wordpress'),
                    'success' => __('Success!', 'seo-wordpress'),
                    'imported' => __('Imported', 'seo-wordpress'),
                    'itemsFrom' => __('items from', 'seo-wordpress'),
                    'importFailed' => __('Import failed', 'seo-wordpress'),
                    'exporting' => __('Exporting...', 'seo-wordpress'),
                    'preparing' => __('Preparing export...', 'seo-wordpress'),
                    'noExport' => __('No data to export.', 'seo-wordpress'),
                    'exported' => __('Exported', 'seo-wordpress'),
                    'postsTo' => __('posts to', 'seo-wordpress'),
                    'exportFailed' => __('Export failed', 'seo-wordpress'),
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
                'easy' => self::get_ui_mode() === 'easy',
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
                    'adding' => __('Adding...', 'seo-wordpress'),
                    'added' => __('Redirect added.', 'seo-wordpress'),
                    'addRedirect' => __('Add Redirect', 'seo-wordpress'),
                    'deleteConfirm' => __('Are you sure you want to delete this redirect?', 'seo-wordpress'),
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
                    'generating' => __('Generating...', 'seo-wordpress'),
                    'failed' => __('Failed to generate', 'seo-wordpress'),
                    'connectionError' => __('Connection error', 'seo-wordpress'),
                    'generateTitle' => __('Generate Title', 'seo-wordpress'),
                    'generateDescription' => __('Generate Description', 'seo-wordpress'),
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
            array('wp-plugins', 'wp-edit-post', 'wp-element', 'wp-components', 'wp-data', 'wp-hooks', 'wp-i18n', 'wp-compose', 'wp-block-editor', 'jquery'),
            AISEO_VERSION,
            true
        );
        
        // Enqueue the SEO improver script
        wp_enqueue_script(
            'aiseo-seo-improver',
            AISEO_PLUGIN_URL . 'admin/js/gutenberg-seo-improver.js',
            array('wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-i18n', 'jquery'),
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

        $sidebar_deps = array('wp-plugins', 'wp-edit-post', 'wp-editor', 'wp-block-editor', 'wp-element', 'wp-components', 'wp-data', 'wp-core-data', 'wp-i18n', 'wp-api-fetch');
        if (wp_script_is('wp-abilities', 'registered')) {
            $sidebar_deps[] = 'wp-abilities';
        }
        wp_enqueue_script(
            'aiseo-gutenberg-sidebar',
            AISEO_PLUGIN_URL . 'admin/js/gutenberg-seo-sidebar.js',
            $sidebar_deps,
            AISEO_VERSION,
            true
        );
        $sidebar_separator = '|';
        $sidebar_title_template = '%title% %sep% %sitename%';
        if (class_exists('AISEO_Title_Templates')) {
            $sidebar_templates = (new AISEO_Title_Templates())->get_templates();
            if (!empty($sidebar_templates['separator']) && is_string($sidebar_templates['separator'])) {
                $sidebar_separator = $sidebar_templates['separator'];
            }
        }
        $builder_text = '';
        $edited = get_post();
        if ($edited instanceof WP_Post && class_exists('AISEO_Helpers')) {
            $builder_text = AISEO_Helpers::builder_plain_text($edited->ID);
            if (function_exists('mb_strlen') && function_exists('mb_substr')) {
                if (mb_strlen($builder_text) > 4000) {
                    $builder_text = mb_substr($builder_text, 0, 4000);
                }
            } elseif (strlen($builder_text) > 4000) {
                $builder_text = substr($builder_text, 0, 4000);
            }
        }
        $sidebar_title_pattern = '';
        $sidebar_description_pattern = '';
        if ($edited instanceof WP_Post && class_exists('AISEO_Title_Templates')) {
            $sidebar_templates_for_pattern = new AISEO_Title_Templates();
            $sidebar_title_pattern = $sidebar_templates_for_pattern->snippet_title_pattern($edited);
            $sidebar_description_pattern = $sidebar_templates_for_pattern->snippet_description_pattern($edited);
        }
        wp_localize_script('aiseo-gutenberg-sidebar', 'aiseoSidebar', array(
            'canRedirect' => current_user_can('aiseo_manage_redirects'),
            'easyMode' => self::get_ui_mode() === 'easy',
            'aiReady' => self::ai_is_ready(),
            'connectUrl' => self::connect_ai_url(),
            'connectLabel' => self::connect_ai_label(),
            'siteName' => get_bloginfo('name'),
            'tagline' => get_bloginfo('description'),
            'separator' => $sidebar_separator,
            'titleTemplate' => ($edited instanceof WP_Post && $edited->post_type === 'page' && isset($sidebar_templates['page_title']) && is_string($sidebar_templates['page_title'])) ? $sidebar_templates['page_title'] : ((isset($sidebar_templates['post_title']) && is_string($sidebar_templates['post_title'])) ? $sidebar_templates['post_title'] : $sidebar_title_template),
            'titlePattern' => $sidebar_title_pattern,
            'descriptionPattern' => $sidebar_description_pattern,
            'builderText' => $builder_text,
            'builderIntro' => ($edited instanceof WP_Post && class_exists('AISEO_Helpers')) ? AISEO_Helpers::builder_first_paragraph($edited->ID) : '',
        ));
    }
    
    /**
     * Whether the current user can open any item in the More tools menu.
     *
     * @param array<string,array<string,string>> $advanced_nav Advanced navigation items.
     * @return bool
     */
    private static function shell_has_advanced_nav($advanced_nav) {
        foreach ($advanced_nav as $item) {
            if (current_user_can($item['cap'])) {
                return true;
            }
        }
        return false;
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
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=dashboard'),
            ),
            'seo-tools' => array(
                'title' => __('SEO Tools', 'seo-wordpress'),
                'icon' => 'dashicons-search',
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=seo-tools'),
            ),
            'ai-content' => array(
                'title' => __('AI Content', 'seo-wordpress'),
                'icon' => 'dashicons-edit',
                'cap' => 'aiseo_manage_settings',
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
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=technical-seo'),
            ),
            'bulk-operations' => array(
                'title' => __('Bulk & Import', 'seo-wordpress'),
                'icon' => 'dashicons-admin-page',
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=bulk-operations'),
            ),
            'monitoring' => array(
                'title' => __('Monitoring', 'seo-wordpress'),
                'icon' => 'dashicons-chart-line',
                'cap' => 'aiseo_manage_settings',
                'url' => admin_url('admin.php?page=aiseo&tab=monitoring'),
            ),
            'advanced' => array(
                'title' => __('Advanced', 'seo-wordpress'),
                'icon' => 'dashicons-admin-generic',
                'cap' => 'manage_options',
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
                <?php if (current_user_can('aiseo_manage_settings')) : ?>
                <div class="aiseo-mode-switch">
                    <?php if ($ui_mode === 'easy') : ?>
                        <button type="button" class="button-link aiseo-mode-btn" data-mode="advanced">
                            <?php esc_html_e('Show every control', 'seo-wordpress'); ?>
                        </button>
                    <?php else : ?>
                        <button type="button" class="button-link aiseo-mode-btn" data-mode="easy">
                            <?php esc_html_e('Use Easy mode', 'seo-wordpress'); ?>
                        </button>
                    <?php endif; ?>
                </div>
                <?php else : ?>
                    <p class="aiseo-author-next">
                        <?php esc_html_e('To set a title and description, open a post and use the SEO box.', 'seo-wordpress'); ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('edit.php')); ?>">
                            <?php esc_html_e('Edit posts', 'seo-wordpress'); ?>
                        </a>
                    </p>
                <?php endif; ?>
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
                    if (!current_user_can($item['cap'])) {
                        continue;
                    }
                    $is_current = ($key === $active_key);
                    $hide_in_easy = !in_array($key, array('dashboard', 'settings'), true) && !$is_current;
                    ?>
                    <a href="<?php echo esc_url($item['url']); ?>" class="aiseo-nav-link<?php echo $is_current ? ' is-active' : ''; ?><?php echo $hide_in_easy ? ' aiseo-nav-easy-extra' : ''; ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>>
                        <span class="dashicons <?php echo esc_attr($item['icon']); ?>" aria-hidden="true"></span>
                        <span><?php echo esc_html($item['title']); ?></span>
                    </a>
                <?php endforeach; ?>

                <?php
                foreach ($advanced_nav as $key => $item) :
                    if (!current_user_can($item['cap'])) {
                        continue;
                    }
                    $is_current = ($key === $active_key);
                    ?>
                    <a href="<?php echo esc_url($item['url']); ?>" class="aiseo-nav-link aiseo-nav-advanced-direct<?php echo $is_current ? ' is-active' : ''; ?>"<?php echo $is_current ? ' aria-current="page"' : ''; ?>>
                        <span class="dashicons <?php echo esc_attr($item['icon']); ?>" aria-hidden="true"></span>
                        <span><?php echo esc_html($item['title']); ?></span>
                    </a>
                <?php endforeach; ?>

                <?php if ($more_is_active || self::shell_has_advanced_nav($advanced_nav)) : ?>
                <div class="aiseo-nav-more<?php echo $more_is_active ? ' is-active' : ''; ?>">
                    <button type="button" class="aiseo-nav-link aiseo-nav-more-toggle" aria-expanded="false" aria-haspopup="true">
                        <span class="dashicons dashicons-ellipsis" aria-hidden="true"></span>
                        <span><?php echo $more_is_active ? esc_html($advanced_nav[$active_key]['title']) : esc_html__('More tools', 'seo-wordpress'); ?></span>
                        <span class="dashicons dashicons-arrow-down-alt2 aiseo-caret" aria-hidden="true"></span>
                    </button>
                    <div class="aiseo-nav-more-menu" hidden>
                        <?php
                        foreach ($advanced_nav as $key => $item) :
                            if (!current_user_can($item['cap'])) {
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
                <?php endif; ?>
            </div>
            <div class="aiseo-nav-status<?php echo $ui_mode === 'easy' ? ' aiseo-easy-hide' : ''; ?>">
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
     * Render API status banner
     */
    private function render_api_status_banner() {
        if (self::ai_is_ready()) {
            return;
        }
        ?>
        <div class="aiseo-inline-callout aiseo-callout-info">
            <div class="aiseo-callout-copy">
                <strong><?php esc_html_e('Connect an AI provider to unlock AI writing', 'seo-wordpress'); ?></strong>
                <p><?php esc_html_e('All core SEO features (titles, sitemaps, schema, redirects, analysis) work without an API key. Add an OpenAI key or enable WordPress Connectors when you want AI-generated content.', 'seo-wordpress'); ?></p>
            </div>
            <div class="aiseo-callout-actions">
                <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-api')); ?>" class="button button-primary">
                    <?php esc_html_e('Configure AI', 'seo-wordpress'); ?>
                </a>
            </div>
        </div>
        <?php
    }
    
    /**
     * Render navigation tabs
     */
    private function render_tabs() {
        foreach ($this->tabs as $tab_key => $tab) {
            // Check capability
            if (!current_user_can($tab['capability'])) {
                continue;
            }
            
            $active_class = ($tab_key === $this->active_tab) ? 'nav-tab-active' : '';
            $url = add_query_arg(array('page' => 'aiseo', 'tab' => $tab_key), admin_url('admin.php'));
            
            printf(
                '<a href="%s" class="nav-tab %s"><span class="dashicons %s" aria-hidden="true"></span> %s</a>',
                esc_url($url),
                esc_attr($active_class),
                esc_attr($tab['icon']),
                esc_html($tab['title'])
            );
        }
    }
    
    /**
     * Render active tab content
     */
    private function render_active_tab_content() {
        $tab = $this->tabs[$this->active_tab];
        
        // Check capability
        if (!current_user_can($tab['capability'])) {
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
        $plain = AISEO_Helpers::post_plain_text($post);
        
        if ($meta_type === 'title') {
            $result = $api->generate_title($plain, $keyword);
        } else {
            $result = $api->generate_meta_description($plain, $keyword);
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
        $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        $plain = AISEO_Helpers::post_plain_text($post);
        
        $results = array(
            'keyword_density' => $analysis->analyze_keyword_density($plain, $keyword),
            'readability' => $analysis->analyze_readability($plain),
            'content_length' => $analysis->analyze_content_length($plain),
        );
        
        $overall_score = $analysis->generate_seo_score($results);
        $results['overall_score'] = $overall_score;
        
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
                if (class_exists('AISEO_Post_Creator')) {
                    $creator = new AISEO_Post_Creator();
                    $stats = $creator->get_statistics();
                }
                break;
            case 'api':
                $stats = array(
                    'total_requests' => get_option('aiseo_total_api_requests', 0),
                    'tokens_used' => get_option('aiseo_token_usage_total', 0),
                    'monthly_tokens' => get_option('aiseo_token_usage_month', 0),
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
            wp_send_json_error('Permission denied');
            return;
        }
        
        $topic = isset($_POST['topic']) ? sanitize_textarea_field(wp_unslash($_POST['topic'])) : '';
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $post_type = isset($_POST['post_type']) ? sanitize_key(wp_unslash($_POST['post_type'])) : 'post';
        
        if (empty($topic)) {
            wp_send_json_error('Topic is required');
            return;
        }
        
        // If content is provided (from FAQ/Outline/Rewrite), use it directly
        if (!empty($content)) {
            // Convert HTML to Gutenberg blocks format
            $block_content = $this->convert_html_to_blocks($content);
            
            // Create post with the provided content
            $post_type_object = get_post_type_object($post_type);
            if (!$post_type_object || empty($post_type_object->cap->create_posts) || !current_user_can($post_type_object->cap->create_posts)) {
                wp_send_json_error('Permission denied');
                return;
            }

            $post_data = array(
                'post_title' => $topic,
                'post_content' => $block_content,
                'post_status' => 'draft',
                'post_type' => $post_type
            );
            
            $post_id = wp_insert_post($post_data);
            
            if (is_wp_error($post_id)) {
                wp_send_json_error($post_id->get_error_message());
                return;
            }
            
            $result = array(
                'post_id' => $post_id,
                'edit_url' => get_edit_post_link($post_id, 'raw'),
                'message' => 'Post created successfully from generated content'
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
            wp_send_json_error('Permission denied');
            return;
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error('Post ID is required');
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
            return;
        }
        
        try {
            $api = new AISEO_API();
            $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
            $title = $api->generate_title(AISEO_Helpers::post_plain_text($post), $keyword);
            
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
            wp_send_json_error('Permission denied');
            return;
        }

        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error('Post ID is required');
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
            return;
        }
        
        try {
            $api = new AISEO_API();
            $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
            $description = $api->generate_meta_description(AISEO_Helpers::post_plain_text($post), $keyword);
            
            if (is_wp_error($description)) {
                wp_send_json_error($description->get_error_message());
                return;
            }
            
            wp_send_json_success($description);
        } catch (Exception $e) {
            // Fallback: Generate a simple description
            $content = AISEO_Helpers::post_plain_text($post);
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
            wp_send_json_error('Permission denied');
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error('Post ID is required');
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
        }
        
        $post = get_post($post_id);
        $plain = $post ? AISEO_Helpers::post_plain_text($post) : '';
        if (!$post || $plain === '') {
            wp_send_json_error('Post content is required');
        }
        
        $api = new AISEO_API();
        $prompt = "Analyze this content and suggest the single most important SEO keyword or key phrase (2-4 words maximum) that best represents the main topic. Return only the keyword phrase, nothing else.\n\nContent:\n" . $plain;
        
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
            wp_send_json_error('Permission denied');
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error('Post ID is required');
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        if (!class_exists('AISEO_Analysis')) {
            wp_send_json_error('Analysis class not found');
            return;
        }
        
        $analysis = new AISEO_Analysis();
        $post = get_post($post_id);
        $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        $plain = $post ? AISEO_Helpers::post_plain_text($post) : '';
        
        $results = array(
            'keyword_density' => $analysis->analyze_keyword_density($plain, $keyword),
            'readability' => $analysis->analyze_readability($plain),
            'content_length' => $analysis->analyze_content_length($plain),
        );
        
        $overall_score = $analysis->generate_seo_score($results);
        $results['overall_score'] = $overall_score;
        
        wp_send_json_success($results);
    }
    
    /**
     * AJAX: Add redirect (Technical SEO)
     */
    public function ajax_add_redirect() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_redirects')) {
            wp_send_json_error('Permission denied');
        }
        
        $is_regex = !empty($_POST['is_regex']);
        $from_url = isset($_POST['from_url']) ? sanitize_text_field(wp_unslash($_POST['from_url'])) : '';
        $from_url = $is_regex ? $from_url : AISEO_Redirects::normalize_path($from_url);
        $to_url = isset($_POST['to_url']) ? AISEO_Redirects::sanitize_target(sanitize_text_field(wp_unslash($_POST['to_url']))) : '';
        $type = isset($_POST['redirect_type']) ? sanitize_text_field(wp_unslash($_POST['redirect_type'])) : '301';
        
        if ($from_url === '' || ($type !== '410' && $to_url === '')) {
            wp_send_json_error('Both URLs are required');
        }
        
        $manager = new AISEO_Redirects();
        $manager->ensure_tables();
        $created = $manager->create_redirect($from_url, $to_url, $type, array('is_regex' => $is_regex));
        if (is_wp_error($created)) {
            wp_send_json_error($created->get_error_message());
        }
        
        wp_send_json_success(array('message' => 'Redirect added successfully', 'id' => $created));
    }
    
    /**
     * AJAX: List all redirects
     */
    public function ajax_list_redirects() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('aiseo_manage_redirects')) {
            wp_send_json_error('Permission denied');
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
        
        if (!current_user_can('aiseo_manage_redirects')) {
            wp_send_json_error('Permission denied');
        }
        
        $redirect_id = isset($_POST['redirect_id']) ? absint($_POST['redirect_id']) : 0;
        
        if (!$redirect_id) {
            wp_send_json_error('Redirect ID is required');
        }
        
        $manager = new AISEO_Redirects();
        if (!$manager->delete_redirect($redirect_id)) {
            wp_send_json_error('Redirect not found');
        }
        
        wp_send_json_success(array('message' => 'Redirect deleted successfully'));
    }

    /**
     * Download stored redirects as CSV.
     */
    public function handle_export_redirects() {
        check_admin_referer('aiseo_export_redirects');
        if (!current_user_can('aiseo_manage_redirects')) {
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
     * Import redirects from an uploaded CSV file.
     */
    public function handle_import_redirects() {
        check_admin_referer('aiseo_import_redirects');
        if (!current_user_can('aiseo_manage_redirects')) {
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
        // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- Uploaded tmp file verified with is_uploaded_file().
        $raw = file_get_contents($tmp_name);
        if (!is_string($raw) || $raw === '') {
            wp_safe_redirect(add_query_arg('aiseo_redirects', 'missing', $redirect));
            exit;
        }
        $result = (new AISEO_Redirects())->bulk_import_redirects($raw);
        $imported = isset($result['imported']) ? (int) $result['imported'] : 0;
        wp_safe_redirect(add_query_arg('aiseo_redirects', 'imported', add_query_arg('aiseo_imported', (string) $imported, $redirect)));
        exit;
    }

    /**
     * Copy enabled redirects from the Redirection plugin.
     */
    public function handle_import_redirection() {
        check_admin_referer('aiseo_import_redirection');
        if (!current_user_can('aiseo_manage_redirects')) {
            wp_die(esc_html__('Permission denied', 'seo-wordpress'), '', array('response' => 403));
        }
        $redirect = admin_url('admin.php?page=aiseo&tab=technical-seo');
        $result = (new AISEO_Redirects())->import_redirection_plugin();
        if (is_wp_error($result)) {
            wp_safe_redirect(add_query_arg('aiseo_redirects', 'redirection_missing', $redirect));
            exit;
        }
        $imported = isset($result['imported']) ? (int) $result['imported'] : 0;
        wp_safe_redirect(add_query_arg('aiseo_redirects', 'imported', add_query_arg('aiseo_imported', (string) $imported, $redirect)));
        exit;
    }

    /**
     * Send the user back to Monitoring with a short result code.
     *
     * @param string $code Result key.
     */
    private function redirect_monitoring($code) {
        wp_safe_redirect(add_query_arg('aiseo_monitor', sanitize_key($code), admin_url('admin.php?page=aiseo&tab=monitoring')));
        exit;
    }

    /**
     * Add or re-check a recorded backlink from the Monitoring tab.
     */
    public function handle_monitor_backlink() {
        check_admin_referer('aiseo_monitor_backlink');
        if (!current_user_can('aiseo_manage_settings') || !class_exists('AISEO_Backlink')) {
            wp_die(esc_html__('Permission denied', 'seo-wordpress'), '', array('response' => 403));
        }
        $tracker = new AISEO_Backlink();
        $action = isset($_POST['aiseo_backlink_action']) ? sanitize_key(wp_unslash($_POST['aiseo_backlink_action'])) : 'add';
        if ($action === 'check') {
            $id = isset($_POST['backlink_id']) ? sanitize_text_field(wp_unslash($_POST['backlink_id'])) : '';
            $result = $tracker->check_backlink_status($id);
            $this->redirect_monitoring(is_wp_error($result) ? 'backlink_error' : 'backlink_checked');
        }
        $source = isset($_POST['source_url']) ? esc_url_raw(wp_unslash($_POST['source_url'])) : '';
        $target = isset($_POST['target_url']) ? esc_url_raw(wp_unslash($_POST['target_url'])) : '';
        $anchor = isset($_POST['anchor_text']) ? sanitize_text_field(wp_unslash($_POST['anchor_text'])) : '';
        $added = $tracker->add_backlink($source, $target, array('anchor_text' => $anchor));
        $this->redirect_monitoring(is_wp_error($added) ? 'backlink_error' : 'backlink_added');
    }

    /**
     * Save a competitor URL and fetch its public on-page SEO.
     */
    public function handle_monitor_competitor() {
        check_admin_referer('aiseo_monitor_competitor');
        if (!current_user_can('aiseo_manage_settings') || !class_exists('AISEO_Competitor')) {
            wp_die(esc_html__('Permission denied', 'seo-wordpress'), '', array('response' => 403));
        }
        $analyzer = new AISEO_Competitor();
        $action = isset($_POST['aiseo_competitor_action']) ? sanitize_key(wp_unslash($_POST['aiseo_competitor_action'])) : 'add';
        $id = isset($_POST['competitor_id']) ? sanitize_text_field(wp_unslash($_POST['competitor_id'])) : '';
        if ($action === 'fetch' && $id !== '') {
            $result = $analyzer->analyze_competitor($id);
            $this->redirect_monitoring(is_wp_error($result) ? 'competitor_error' : 'competitor_fetched');
        }
        $url = isset($_POST['competitor_url']) ? esc_url_raw(wp_unslash($_POST['competitor_url'])) : '';
        $name = isset($_POST['competitor_name']) ? sanitize_text_field(wp_unslash($_POST['competitor_name'])) : '';
        $added = $analyzer->add_competitor($url, $name);
        if (is_wp_error($added)) {
            $this->redirect_monitoring('competitor_error');
        }
        $fetched = $analyzer->analyze_competitor($added);
        $this->redirect_monitoring(is_wp_error($fetched) ? 'competitor_saved' : 'competitor_fetched');
    }

    /**
     * Save the optional address that is emailed the first time a missing URL is seen.
     */
    public function handle_404_notify() {
        check_admin_referer('aiseo_404_notify');
        if (!current_user_can('aiseo_manage_settings')) {
            wp_die(esc_html__('Permission denied', 'seo-wordpress'), '', array('response' => 403));
        }
        $email = isset($_POST['aiseo_404_notify_email']) ? sanitize_email(wp_unslash($_POST['aiseo_404_notify_email'])) : '';
        if ($email !== '' && !is_email($email)) {
            $this->redirect_monitoring('notify_error');
        }
        update_option('aiseo_404_notify_email', $email);
        $this->redirect_monitoring('notify_saved');
    }
    
    /**
     * AJAX: Optimize permalinks (Technical SEO)
     */
    public function ajax_optimize_permalinks() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }
        
        if (!class_exists('AISEO_Permalink')) {
            wp_send_json_error('Permalink class not found');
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
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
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
     * AJAX: Generate image alt text (Technical SEO)
     */
    public function ajax_generate_image_alt() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied');
        }
        
        // Get all posts with images
        $posts = get_posts(array(
            'post_type' => 'any',
            'posts_per_page' => -1,
            'post_status' => 'publish'
        ));
        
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
                            
                            // Update the image tag with alt text
                            $new_img_tag = preg_replace('/<img/', '<img alt="' . esc_attr($alt_text) . '"', $img_tag, 1);
                            $new_content = str_replace($img_tag, $new_img_tag, $post->post_content);
                            
                            // Update post
                            $updated = wp_update_post(array(
                                'ID' => $post->ID,
                                'post_content' => $new_content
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
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }
        
        $cpt_settings = isset($_POST['aiseo_cpt']) ? array_map('sanitize_text_field', wp_unslash($_POST['aiseo_cpt'])) : array();
        update_option('aiseo_enabled_post_types', $cpt_settings);
        
        wp_send_json_success('Custom post type settings saved');
    }
    
    /**
     * AJAX: Generate report (Advanced)
     */
    public function ajax_generate_report() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied');
        }
        
        // Get actual statistics from database
        $posts_with_meta_title = get_posts(array(
            'post_type' => 'any',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only SEO coverage report.
            'meta_query' => array(
                array(
                    'key' => '_aiseo_meta_title',
                    'compare' => 'EXISTS'
                )
            ),
            'fields' => 'ids'
        ));
        
        $posts_with_meta_desc = get_posts(array(
            'post_type' => 'any',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only SEO coverage report.
            'meta_query' => array(
                array(
                    'key' => '_aiseo_meta_description',
                    'compare' => 'EXISTS'
                )
            ),
            'fields' => 'ids'
        ));
        
        $posts_with_keyword = get_posts(array(
            'post_type' => 'any',
            'posts_per_page' => -1,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin-only SEO coverage report.
            'meta_query' => array(
                array(
                    'key' => '_aiseo_focus_keyword',
                    'compare' => 'EXISTS'
                )
            ),
            'fields' => 'ids'
        ));
        
        $all_posts = get_posts(array(
            'post_type' => 'any',
            'posts_per_page' => -1,
            'fields' => 'ids'
        ));
        
        $report = array(
            'generated_at' => current_time('mysql'),
            'posts_analyzed' => count($posts_with_keyword),
            'metadata_generated' => count($posts_with_meta_title) + count($posts_with_meta_desc),
            'ai_posts_created' => get_option('aiseo_ai_posts_created_count', 0),
            'api_requests' => get_option('aiseo_total_api_requests', 0),
            'total_posts' => count($all_posts),
            'posts_with_seo' => count(array_unique(array_merge($posts_with_meta_title, $posts_with_meta_desc, $posts_with_keyword)))
        );
        
        // Get recent posts with SEO scores
        if (class_exists('AISEO_Analysis')) {
            $analysis = new AISEO_Analysis();
            $posts = get_posts(array('numberposts' => 10));
            $scores = array();
            
            foreach ($posts as $post) {
                $keyword = get_post_meta($post->ID, '_aiseo_focus_keyword', true);
                $plain = AISEO_Helpers::post_plain_text($post);
                $results = array(
                    'keyword_density' => $analysis->analyze_keyword_density($plain, $keyword),
                    'readability' => $analysis->analyze_readability($plain),
                    'content_length' => $analysis->analyze_content_length($plain),
                );
                $scores[] = array(
                    'post_id' => $post->ID,
                    'title' => $post->post_title,
                    'score' => $analysis->generate_seo_score($results)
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
            wp_send_json_error('Permission denied');
        }
        
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        
        if (empty($keyword)) {
            wp_send_json_error('Keyword is required');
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
            wp_send_json_error('Permission denied');
            return;
        }
        
        $topic = isset($_POST['topic']) ? sanitize_text_field(wp_unslash($_POST['topic'])) : '';
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        
        if (empty($topic)) {
            wp_send_json_error('Topic is required');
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
            wp_send_json_error('Permission denied');
        }
        
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $mode = isset($_POST['mode']) ? sanitize_key(wp_unslash($_POST['mode'])) : 'improve';
        
        if (empty($content)) {
            wp_send_json_error('Content is required');
        }
        
        if (!class_exists('AISEO_Rewriter')) {
            wp_send_json_error('Rewriter class not found');
        }
        
        $rewriter = new AISEO_Rewriter();
        $result = $rewriter->rewrite($content, $mode);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }
        
        wp_send_json_success($result);
    }
    
    /**
     * AJAX: Content suggestions (AI Content tab)
     */
    public function ajax_content_suggestions() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied');
        }
        
        $topic = isset($_POST['topic']) ? sanitize_text_field(wp_unslash($_POST['topic'])) : '';
        
        if (empty($topic)) {
            wp_send_json_error('Topic is required');
        }
        
        if (!class_exists('AISEO_Content_Suggestions')) {
            wp_send_json_error('Content Suggestions class not found');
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
            wp_send_json_error('Permission denied');
            return;
        }
        
        $topic = isset($_POST['topic']) ? sanitize_text_field(wp_unslash($_POST['topic'])) : '';
        $keyword = isset($_POST['keyword']) ? sanitize_text_field(wp_unslash($_POST['keyword'])) : '';
        
        if (empty($topic)) {
            wp_send_json_error('Topic is required');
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
            wp_send_json_error('Permission denied');
        }
        
        $content = isset($_POST['content']) ? wp_kses_post(wp_unslash($_POST['content'])) : '';
        $count = isset($_POST['count']) ? absint($_POST['count']) : 5;
        
        if (empty($content)) {
            wp_send_json_error('Content is required');
            return;
        }
        
        // Use structured output API
        $api = new AISEO_API();
        $result = $api->generate_faq($content, $count);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
            return;
        }
        
        // Return the faqs array directly
        wp_send_json_success($result['faqs']);
    }
    
    /**
     * AJAX: Internal linking suggestions (SEO Tools tab)
     */
    public function ajax_internal_linking() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied');
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        
        if (!$post_id) {
            wp_send_json_error('Post ID is required');
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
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
            wp_send_json_error('Permission denied');
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $type = isset($_POST['type']) ? sanitize_key($_POST['type']) : 'title';
        
        if (!$post_id) {
            wp_send_json_error('Post ID is required');
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
            return;
        }

        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
            return;
        }

        $variations = new AISEO_Meta_Variations();
        $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);

        if ($type === 'title') {
            wp_send_json_success($variations->title_options($post, $keyword));
        }

        $result = $variations->generate(AISEO_Helpers::post_plain_text($post), $keyword, 5);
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
    
    /**
     * AJAX: Import SEO data (Bulk Operations tab)
     */
    public function ajax_import_seo() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
        }
        
        $source = isset($_POST['source']) ? sanitize_key($_POST['source']) : '';
        
        if (empty($source)) {
            wp_send_json_error('Source is required');
        }
        
        if (!class_exists('AISEO_Import_Export')) {
            wp_send_json_error('Import/Export class not found');
        }
        
        $importer = new AISEO_Import_Export();
        $result = $importer->import_from($source);
        
        if (is_wp_error($result)) {
            wp_send_json_error($result->get_error_message());
        }

        if (self::get_ui_mode() === 'easy') {
            $imported = get_option('aiseo_easy_imported', array());
            if (!is_array($imported)) {
                $imported = array();
            }
            $imported[$source] = '1';
            update_option('aiseo_easy_imported', $imported);
        }
        
        wp_send_json_success($result);
    }

    /**
     * Fill empty titles and descriptions from the title format. No AI call.
     */
    public function ajax_fill_missing_format() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        if (!current_user_can('edit_posts') || self::get_ui_mode() !== 'easy' || !class_exists('AISEO_Metabox')) {
            wp_send_json_error(__('Permission denied', 'seo-wordpress'));
        }
        $only_id = isset($_POST['post_id']) ? absint(wp_unslash($_POST['post_id'])) : 0;
        if ($only_id) {
            $only_post = get_post($only_id);
            if (!$only_post instanceof WP_Post || !current_user_can('edit_post', $only_id)) {
                wp_send_json_error(__('Permission denied', 'seo-wordpress'));
            }
            $metabox = new AISEO_Metabox();
            $metabox->fill_empty_seo_fields($only_id, $only_post);
            wp_send_json_success(array(
                'filled' => 1,
                'batch' => 1,
            ));
        }
        $types = get_post_types(array('public' => true), 'names');
        unset($types['attachment']);
        $args = array(
            'numberposts' => 50,
            'post_type' => array_values($types),
            'post_status' => 'publish',
            'has_password' => false,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Easy mode fills posts that still need a title or description.
            'meta_query' => array(
                'relation' => 'OR',
                array(
                    'relation' => 'OR',
                    array(
                        'key' => '_aiseo_meta_title',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key' => '_aiseo_meta_title',
                        'value' => '',
                        'compare' => '=',
                    ),
                ),
                array(
                    'relation' => 'OR',
                    array(
                        'key' => '_aiseo_meta_description',
                        'compare' => 'NOT EXISTS',
                    ),
                    array(
                        'key' => '_aiseo_meta_description',
                        'value' => '',
                        'compare' => '=',
                    ),
                ),
            ),
        );
        if (!current_user_can('edit_others_posts')) {
            $args['author'] = get_current_user_id();
        }
        $posts = get_posts($args);
        $metabox = new AISEO_Metabox();
        $filled = 0;
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post || !current_user_can('edit_post', $post->ID)) {
                continue;
            }
            if (class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($post->ID) || AISEO_Meta::canonical_points_elsewhere($post))) {
                continue;
            }
            $before_title = (string) get_post_meta($post->ID, '_aiseo_meta_title', true);
            $before_description = (string) get_post_meta($post->ID, '_aiseo_meta_description', true);
            $metabox->fill_empty_seo_fields($post->ID, $post);
            $after_title = (string) get_post_meta($post->ID, '_aiseo_meta_title', true);
            $after_description = (string) get_post_meta($post->ID, '_aiseo_meta_description', true);
            if ($after_title !== $before_title || $after_description !== $before_description) {
                $filled++;
            }
        }
        wp_send_json_success(array(
            'filled' => $filled,
            'batch' => count($posts),
        ));
    }
    
    /**
     * AJAX: Export SEO data (Bulk Operations tab)
     */
    public function ajax_export_seo() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('manage_options')) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $format = isset($_POST['format']) ? sanitize_key($_POST['format']) : 'json';
        
        if (!class_exists('AISEO_Import_Export')) {
            try {
                // Start with a very small query to test
                $args = array(
                    'post_type' => array('post', 'page'),
                    'posts_per_page' => 100, // Reduced from 1000
                    'post_status' => array('publish', 'draft'),
                    'orderby' => 'date',
                    'order' => 'DESC',
                    'fields' => 'ids' // Only get IDs first to reduce memory
                );
                
                $post_ids = get_posts($args);
                
                if (empty($post_ids)) {
                    wp_send_json_success(array());
                    return;
                }
                
                $export_data = array();
                
                // Process posts one by one
                foreach ($post_ids as $post_id) {
                    $post = get_post($post_id);
                    if (!$post) {
                        continue;
                    }
                    
                    $meta_title = get_post_meta($post_id, '_aiseo_meta_title', true);
                    $meta_desc = get_post_meta($post_id, '_aiseo_meta_description', true);
                    $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
                    
                    // Only include posts with SEO data
                    if ($meta_title || $meta_desc || $keyword) {
                        $export_data[] = array(
                            'post_id' => $post_id,
                            'post_title' => $post->post_title ? $post->post_title : 'Untitled',
                            'post_type' => $post->post_type,
                            'post_status' => $post->post_status,
                            'meta_title' => $meta_title ? $meta_title : '',
                            'meta_description' => $meta_desc ? $meta_desc : '',
                            'focus_keyword' => $keyword ? $keyword : '',
                            'seo_score' => get_post_meta($post_id, '_aiseo_seo_score', true),
                        );
                    }
                }
                
                // If no posts with SEO data, return empty array
                if (empty($export_data)) {
                    wp_send_json_success(array());
                    return;
                }
                
                wp_send_json_success($export_data);
                return;
            } catch (Exception $e) {
                AISEO_Helpers::log('ERROR', 'export', 'AISEO Export Error: ' . $e->getMessage());
                wp_send_json_error('Export failed: ' . $e->getMessage());
                return;
            } catch (Error $e) {
                AISEO_Helpers::log('ERROR', 'export', 'AISEO Export Fatal Error: ' . $e->getMessage());
                wp_send_json_error('Export failed: Fatal error occurred');
                return;
            }
        }
        
        $exporter = new AISEO_Import_Export();
        $result = $exporter->export_to($format);
        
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
            wp_send_json_error('Permission denied');
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $value = isset($_POST['value']) ? sanitize_text_field(wp_unslash($_POST['value'])) : '';
        
        if (!$post_id || empty($value)) {
            wp_send_json_error('Invalid data');
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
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
            wp_send_json_error('Permission denied');
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $value = isset($_POST['value']) ? sanitize_textarea_field(wp_unslash($_POST['value'])) : '';
        
        if (!$post_id || empty($value)) {
            wp_send_json_error('Invalid data');
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
        }
        
        update_post_meta($post_id, '_aiseo_meta_description', $value);
        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');
        
        wp_send_json_success(array('post_id' => $post_id, 'description' => $value));
    }
    
    /**
     * AJAX: Find images missing alt text
     */
    public function ajax_find_missing_alt() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied');
        }
        
        // Get all posts with images
        $posts = get_posts(array(
            'post_type' => 'any',
            'posts_per_page' => -1,
            'post_status' => 'publish'
        ));
        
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
            wp_send_json_error('Permission denied');
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $image_url = isset($_POST['image_url']) ? esc_url_raw(wp_unslash($_POST['image_url'])) : '';
        
        if (!$post_id || !$image_url) {
            wp_send_json_error('Invalid data');
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
        }

        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
        }
        
        // Generate alt text from image filename
        $alt_text = 'AI-generated: ' . basename($image_url, '.' . pathinfo($image_url, PATHINFO_EXTENSION));
        $alt_text = str_replace(array('-', '_'), ' ', $alt_text);
        $alt_text = ucwords($alt_text);
        
        // Find the image tag in post content and add alt attribute
        $content = $post->post_content;
        $image_url_escaped = preg_quote($image_url, '/');
        
        // Match img tag with this src
        $pattern = '/<img([^>]*src=["\']' . $image_url_escaped . '["\'][^>]*)>/i';
        
        if (preg_match($pattern, $content, $matches)) {
            $img_tag = $matches[0];
            
            // Add or update alt attribute
            if (preg_match('/alt=["\'][^"\']*["\']/', $img_tag)) {
                // Update existing alt
                $new_img_tag = preg_replace('/alt=["\'][^"\']*["\']/', 'alt="' . esc_attr($alt_text) . '"', $img_tag);
            } else {
                // Add new alt attribute
                $new_img_tag = preg_replace('/<img/', '<img alt="' . esc_attr($alt_text) . '"', $img_tag);
            }
            
            // Replace in content
            $new_content = str_replace($img_tag, $new_img_tag, $content);
            
            // Update post
            $updated = wp_update_post(array(
                'ID' => $post_id,
                'post_content' => $new_content
            ));
            
            if (is_wp_error($updated) || !$updated) {
                wp_send_json_error('Failed to update post');
            }
            
            wp_send_json_success(array(
                'alt_text' => $alt_text,
                'post_id' => $post_id
            ));
        } else {
            wp_send_json_error('Image not found in post content');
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
        
        // Parse HTML into block array
        $block_array = array();
        
        // Split by paragraphs and headings
        $dom = new DOMDocument();
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        
        $body = $dom->getElementsByTagName('body')->item(0);
        if (!$body) {
            // Fallback: simple paragraph wrapping
            return $this->simple_html_to_blocks($html);
        }
        
        foreach ($body->childNodes as $node) {
            if ($node->nodeType !== XML_ELEMENT_NODE) {
                continue;
            }
            
            $tagName = strtolower($node->nodeName);
            $content = $dom->saveHTML($node);
            
            switch ($tagName) {
                case 'h1':
                case 'h2':
                case 'h3':
                case 'h4':
                case 'h5':
                case 'h6':
                    $level = (int)substr($tagName, 1);
                    $text = $node->textContent;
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
                    $block_array[] = array(
                        'blockName' => 'core/list',
                        'attrs' => array(),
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
        @$dom->loadHTML('<?xml encoding="UTF-8">' . $html, LIBXML_HTML_NOIMPLIED | LIBXML_HTML_NODEFDTD);
        
        // Find all faq-item divs
        $xpath = new DOMXPath($dom);
        $faq_items = $xpath->query("//div[contains(@class, 'faq-item')]");
        
        if ($faq_items->length > 0) {
            foreach ($faq_items as $item) {
                // Get question (h3)
                $h3_nodes = $item->getElementsByTagName('h3');
                if ($h3_nodes->length > 0) {
                    $question = $h3_nodes->item(0)->textContent;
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
                    $answer = $p_nodes->item(0)->textContent;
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
                    $block_array[] = array(
                        'blockName' => 'core/heading',
                        'attrs' => array('level' => 3),
                        'innerBlocks' => array(),
                        'innerHTML' => "<h3>" . $matches[1] . "</h3>",
                        'innerContent' => array("<h3>" . $matches[1] . "</h3>")
                    );
                } elseif (preg_match('/^A:\s*(.+)$/i', $line, $matches)) {
                    $block_array[] = array(
                        'blockName' => 'core/paragraph',
                        'attrs' => array(),
                        'innerBlocks' => array(),
                        'innerHTML' => "<p>" . $matches[1] . "</p>",
                        'innerContent' => array("<p>" . $matches[1] . "</p>")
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
        // Split by double line breaks
        $paragraphs = preg_split('/\n\n+/', trim($html));
        $block_array = array();
        
        foreach ($paragraphs as $para) {
            $para = trim($para);
            if (empty($para)) {
                continue;
            }
            
            // Check if it's a heading
            if (preg_match('/^#+\s+(.+)$/', $para, $matches)) {
                $level = strlen(str_replace(' ', '', $matches[0])) - strlen($matches[1]);
                $text = $matches[1];
                $block_array[] = array(
                    'blockName' => 'core/heading',
                    'attrs' => array('level' => $level),
                    'innerBlocks' => array(),
                    'innerHTML' => "<h$level>$text</h$level>",
                    'innerContent' => array("<h$level>$text</h$level>")
                );
            } else {
                // Regular paragraph
                $block_array[] = array(
                    'blockName' => 'core/paragraph',
                    'attrs' => array(),
                    'innerBlocks' => array(),
                    'innerHTML' => "<p>$para</p>",
                    'innerContent' => array("<p>$para</p>")
                );
            }
        }
        
        return serialize_blocks($block_array);
    }
    
    /**
     * AJAX: Improve SEO Meta (Title & Description)
     */
    public function ajax_improve_seo_meta() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $post_id = isset($_POST['post_id']) ? absint($_POST['post_id']) : 0;
        $current_title = isset($_POST['current_title']) ? sanitize_text_field(wp_unslash($_POST['current_title'])) : '';
        $analysis_raw = isset($_POST['analysis']) ? sanitize_text_field(wp_unslash($_POST['analysis'])) : '';
        $analysis = $analysis_raw !== '' ? json_decode($analysis_raw, true) : array();
        if (!is_array($analysis)) {
            $analysis = array();
        }
        
        if (!$post_id || !$current_title) {
            wp_send_json_error('Missing required data');
            return;
        }
        if (!current_user_can('edit_post', $post_id)) {
            wp_send_json_error('Permission denied');
            return;
        }
        
        $post = get_post($post_id);
        if (!$post) {
            wp_send_json_error('Post not found');
            return;
        }
        
        $focus_keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        
        // Build improvement prompt based on analysis
        $improvements = array();
        if (isset($analysis['keyword_in_title']) && $analysis['keyword_in_title'] < 50 && $focus_keyword) {
            $improvements[] = "Include the focus keyword '{$focus_keyword}' in the title";
        }
        
        $prompt = "Improve this SEO title: '{$current_title}'\n\n";
        $prompt .= "Requirements:\n";
        $prompt .= "- Keep it under 60 characters\n";
        $prompt .= "- Make minimal changes\n";
        $prompt .= "- Keep the same meaning\n";
        if (!empty($improvements)) {
            $prompt .= "- " . implode("\n- ", $improvements) . "\n";
        }
        $prompt .= "\nReturn ONLY the improved title, nothing else.";
        
        try {
            $api = new AISEO_API();
            $improved_title = $api->generate_content($prompt, 'short');
            
            if (is_wp_error($improved_title)) {
                wp_send_json_error($improved_title->get_error_message());
                return;
            }
            
            // Clean up the response
            $improved_title = trim(wp_strip_all_tags($improved_title));
            
            wp_send_json_success(array(
                'title' => $improved_title,
                'original' => $current_title
            ));
        } catch (Exception $e) {
            wp_send_json_error('Failed to improve title: ' . $e->getMessage());
        }
    }
    
    /**
     * AJAX: Improve Content Block
     */
    public function ajax_improve_content_block() {
        check_ajax_referer('aiseo_admin_nonce', 'nonce');
        
        if (!current_user_can('edit_posts')) {
            wp_send_json_error('Permission denied');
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
            wp_send_json_error('No content provided');
            return;
        }
        
        // Build improvement instructions based on analysis
        $instructions = array();
        
        if (isset($analysis['readability']) && $analysis['readability'] < 50) {
            $instructions[] = "Use shorter sentences and simpler words";
        }
        
        if (isset($analysis['sentence_length']) && $analysis['sentence_length'] < 70) {
            $instructions[] = "Shorten long sentences";
        }
        
        if (isset($analysis['keyword_density']) && $analysis['keyword_density'] < 30) {
            $focus_keyword = isset($analysis['focus_keyword']) ? sanitize_text_field($analysis['focus_keyword']) : '';
            if ($focus_keyword) {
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
            $improved_content = $api->generate_content($prompt, 'medium');
            
            if (is_wp_error($improved_content)) {
                wp_send_json_error($improved_content->get_error_message());
                return;
            }
            
            // Clean up and preserve HTML structure if it was a heading
            $improved_content = trim($improved_content);
            
            if ($block_type === 'core/heading') {
                $improved_content = wp_strip_all_tags($improved_content);
            }
            
            wp_send_json_success($improved_content);
        } catch (Exception $e) {
            wp_send_json_error('Failed to improve content: ' . $e->getMessage());
        }
    }
}

<?php
/**
 * AISEO Core Plugin Class
 *
 * Central initialization and coordination
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Core {
    private const IMPORT_PRESENTATION_META = array(
        '_aiseo_meta_title', '_aiseo_meta_description', '_aiseo_og_title', '_aiseo_og_description',
        '_aiseo_og_image', '_aiseo_twitter_title', '_aiseo_twitter_description', '_aiseo_twitter_image',
        '_aiseo_breadcrumb_title', '_aiseo_focus_keyword', '_aiseo_canonical_url', '_aiseo_primary_category',
        '_aiseo_primary_topic', '_aiseo_cornerstone', '_aiseo_additional_keywords',
    );
    private static $migration_cache_scopes = array();

    
    /**
     * Plugin components
     */
    private $api;
    private $rest;
    private $meta;
    private $analysis;
    private $schema;
    private $sitemap;
    private $redirects;
    private $social;
    private $admin;
    private $metabox;
    private $admin_columns;
    private $image_seo;
    private $homepage_seo;
    private $taxonomy_seo;
    private $webmaster;
    private $analytics;
    private $title_templates;
    private $robots;
    private $llms;
    private $agent_discovery;
    private $indexnow;
    private $html_sitemap;
    private $multilingual;
    private $breadcrumbs;
    private $rss;
    private $search_console;
    private $roles;
    private $setup;
    private $abilities;
    private $wp_ai;
    private $blocks;
    private $frontend_options_primed = false;
    
    /**
     * Constructor
     */
    public function __construct() {
        // Components will be loaded on init
    }
    
    /**
     * Initialize the plugin
     */
    public function init() {
        $this->load_dependencies();
        $this->init_hooks();
        $this->define_admin_hooks();
        $this->define_public_hooks();
    }
    
    /**
     * Load required dependencies
     */
    private function load_dependencies() {
        // Core components are autoloaded; non-frontend components are instantiated lazily.
        $this->meta = new AISEO_Meta();
        $this->social = new AISEO_Social();
        $this->sitemap = new AISEO_Sitemap();
        $this->schema = new AISEO_Schema();
        
        $standby = AISEO_Migration_Standby::active();
        $this->meta->init(!$standby);
        $this->sitemap->init();
        $this->taxonomy_seo = new AISEO_Taxonomy_SEO();
        $this->taxonomy_seo->init(!$standby);
        $this->breadcrumbs = new AISEO_Breadcrumbs();
        $this->breadcrumbs->init(!$standby);
        (new AISEO_Builder_Editor())->init();

        $this->redirects = new AISEO_Redirects();
        $this->redirects->init();
        $this->analytics = new AISEO_Analytics();
        $this->analytics->init();

        $this->llms = new AISEO_Llms();
        $this->indexnow = new AISEO_IndexNow();
        $this->html_sitemap = new AISEO_Html_Sitemap();
        $this->html_sitemap->init();
        $this->image_seo = new AISEO_Image_SEO();
        $this->image_seo->init();

        if (!$standby) {
            $this->init_public_output();
        }
        if (is_admin() && AISEO_Migration_Standby::sources()) {
            add_action('admin_notices', array($this, 'show_migration_standby'));
        }

        $this->abilities = new AISEO_Abilities();
        $this->abilities->init();

        $this->wp_ai = new AISEO_WP_AI();
        $this->wp_ai->init();

        $this->blocks = new AISEO_Blocks();
        $this->blocks->init();
        
        // Initialize admin-only components
        if (is_admin()) {
            $this->search_console = new AISEO_Search_Console();
            $this->search_console->init();

            $this->roles = new AISEO_Roles();
            $this->roles->init();

            $this->setup = new AISEO_Setup();
            $this->setup->init();

            $this->metabox = new AISEO_Metabox();
            $this->metabox->init();

            $this->admin_columns = new AISEO_Admin_Columns();
            $this->admin_columns->init();
            
            $this->image_seo->init_admin();
        }
    }
    
    /** Register components that affect the public output of an SEO plugin. */
    private function init_public_output() {
        $this->social->init_embeds();
        if (!in_array(get_option('aiseo_enable_social_tags', '1'), array(false, 0, '0', ''), true)) {
            $this->social->init();
        }
        $this->schema->init();
        $this->homepage_seo = new AISEO_Homepage_SEO();
        $this->homepage_seo->init();
        (new AISEO_Taxonomy_Base())->init();
        (new AISEO_Crawl())->init();

        $this->webmaster = new AISEO_Webmaster();
        $this->webmaster->init();
        $this->title_templates = new AISEO_Title_Templates();
        $this->title_templates->init();
        $this->robots = new AISEO_Robots();
        $this->robots->init();
        $this->llms->init();
        $this->agent_discovery = new AISEO_Agent_Discovery();
        $this->agent_discovery->init();
        if (AISEO_Public_API::enabled()) {
            (new AISEO_Public_API())->init();
            AISEO_Public_Skills::init();
        }
        $this->indexnow->init();
        $this->multilingual = new AISEO_Multilingual();
        $this->multilingual->init();
        $this->rss = new AISEO_RSS();
        $this->rss->init();
    }

    public function show_migration_standby() {
        if (!current_user_can('manage_options') && !current_user_can('aiseo_manage_settings')) {
            return;
        }
        $message = AISEO_Migration_Standby::active()
            /* translators: %s: comma-separated list of active SEO plugins. */
            ? __('Praison AI SEO is in migration standby while %s is active. You can preview and import its settings.', 'seo-wordpress')
            /* translators: %s: comma-separated list of active SEO plugins. */
            : __('%s and Praison AI SEO are both active. Enable migration standby in Migration to pause overlapping Praison SEO output.', 'seo-wordpress');
        echo '<div class="notice notice-warning"><p>' . esc_html(sprintf(
            $message, implode(', ', AISEO_Migration_Standby::sources())
        )) . ' <a href="' . esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations#aiseo-migration')) . '">' .
            esc_html__('Open migration', 'seo-wordpress') . '</a></p></div>';
    }

    /**
     * Register WordPress hooks
     */
    private function init_hooks() {
        AISEO_Editorial_History::init();
        AISEO_Local_Stores::init();
        AISEO_Link_Repairs::init();
        (new AISEO_Visibility())->init();
        (new AISEO_Rank_Monitor())->init();

        // Register REST API routes lazily on rest_api_init.
        add_action('rest_api_init', array($this, 'register_rest_routes'));

        // Always register score persistence hooks so Gutenberg REST saves update _aiseo_seo_score.
        if (class_exists('AISEO_Analysis')) {
            AISEO_Analysis::register_score_hooks();
        }

        // Active log cleanup cron handler.
        add_action('aiseo_cleanup_logs', array($this, 'cleanup_old_logs'));

        // Background Search Console cache refresh cron handler.
        add_action('aiseo_gsc_refresh_cache', array($this, 'refresh_gsc_cache'));
        add_action(AISEO_Search_Console::WATCH_HOOK, array($this, 'run_gsc_watch'));
        foreach (array('aiseo_gsc_property', 'aiseo_gsc_client_id', 'aiseo_gsc_client_secret', 'aiseo_gsc_refresh_token') as $option) {
            foreach (array('add', 'update', 'delete') as $event) {
                add_action($event . '_option_' . $option, array('AISEO_Search_Console', 'invalidate_connection'), 10, 0);
            }
        }

        // Invalidate cached orphan post detection on content mutations.
        add_action('save_post', array($this, 'invalidate_orphan_cache'));
        add_action('delete_post', array($this, 'invalidate_orphan_cache'));

        // Invalidate cached llms.txt and schema aggregation documents on content/visibility mutations.
        add_action('save_post', array($this, 'invalidate_discovery_caches'));
        add_action('delete_post', array($this, 'invalidate_discovery_caches'));
        foreach (array('added', 'updated', 'deleted') as $event) {
            add_action($event . '_post_meta', array($this, 'invalidate_discovery_meta'), 10, 3);
        }
        foreach (array('aiseo_organization_details', 'aiseo_robots_settings', 'woocommerce_cart_page_id',
            'woocommerce_checkout_page_id', 'woocommerce_myaccount_page_id', 'blog_public') as $option) {
            foreach (array('add_option_', 'update_option_', 'delete_option_') as $hook) {
                add_action($hook . $option, array($this, 'invalidate_discovery_caches_on_option'));
            }
        }
        add_action('set_object_terms', array($this, 'invalidate_discovery_caches'));

        add_action('admin_bar_menu', array($this, 'admin_bar_menu'), 95);
        add_action('activated_plugin', array($this, 'reset_migration_rewrites'), 10, 2);
        add_action('deactivated_plugin', array($this, 'reset_migration_rewrites'), 10, 2);
    }

    /**
     * Lazily instantiate AISEO_REST and register routes.
     */
    public function register_rest_routes() {
        if ($this->rest === null) {
            $this->rest = new AISEO_REST();
        }
        $this->rest->register_routes();
    }

    /**
     * Background WP-Cron handler for Search Console cache refresh.
     */
    public function refresh_gsc_cache() {
        if (class_exists('AISEO_Search_Console')) {
            $gsc = $this->search_console instanceof AISEO_Search_Console ? $this->search_console : new AISEO_Search_Console();
            if ($gsc->is_connected()) {
                $gsc->refresh();
            }
        }
    }

    public function run_gsc_watch() {
        (new AISEO_Search_Console())->run_watch();
    }

    /**
     * Invalidate cached orphan detection results when posts change.
     *
     * @param int $post_id Post ID.
     */
    public function invalidate_orphan_cache($post_id = 0) {
        if ($post_id && (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id))) {
            return;
        }
        delete_transient('aiseo_orphan_posts');
    }

    /**
     * Invalidate cached llms.txt and schema aggregation documents when posts change.
     *
     * @param int $post_id Post ID.
     */
    public function invalidate_discovery_caches($post_id = 0) {
        if ($post_id && (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id))) {
            return;
        }
        self::clear_discovery_transients();
    }

    /**
     * Invalidate cached llms.txt and schema aggregation documents when site visibility changes.
     */
    public function invalidate_discovery_caches_on_option() {
        self::clear_discovery_transients();
    }

    public function invalidate_discovery_meta($meta_id, $post_id, $key) {
        if ($key === AISEO_Editorial_History::KEY) {
            return;
        }
        if (self::is_bulk_migrating() && in_array($key, self::IMPORT_PRESENTATION_META, true)) {
            $site_id = get_current_blog_id();
            if (empty(self::$migration_cache_scopes[$site_id]['discovery'])) {
                self::$migration_cache_scopes[$site_id]['discovery'] = true;
                self::clear_discovery_transients();
            }
            return;
        }
        if (strpos($key, '_aiseo_') === 0 || in_array($key, array('_thumbnail_id', '_stock_status', '_wp_attachment_image_alt'), true)) {
            $this->invalidate_discovery_caches($post_id);
        }
    }

    /**
     * Flush shared caches once after a batch, including partial writes if it fails.
     * Discovery metadata that controls visibility continues to invalidate immediately.
     */
    public static function with_migration_cache_flush(callable $apply) {
        $site_id = get_current_blog_id();
        if (isset(self::$migration_cache_scopes[$site_id])) {
            return $apply();
        }

        self::$migration_cache_scopes[$site_id] = array();
        try {
            return $apply();
        } finally {
            $dirty = self::$migration_cache_scopes[$site_id];
            unset(self::$migration_cache_scopes[$site_id]);
            if (!empty($dirty['discovery'])) {
                self::clear_discovery_transients();
            }
            if (!empty($dirty['sitemap'])) {
                (new AISEO_Sitemap())->clear_cache();
            }
            if (!empty($dirty['reports'])) {
                AISEO_Unified_Report::clear_all_cache();
                delete_transient('aiseo_dashboard_audit');
                delete_transient('aiseo_dashboard_counts');
            }
        }
    }

    /** Whether the current site is writing a migration batch. */
    public static function is_bulk_migrating() {
        return self::$migration_cache_scopes && isset(self::$migration_cache_scopes[get_current_blog_id()]);
    }

    public static function defer_migration_sitemap_flush() {
        if (!self::is_bulk_migrating()) {
            return false;
        }
        self::$migration_cache_scopes[get_current_blog_id()]['sitemap'] = true;
        return true;
    }

    public static function defer_migration_report_flush() {
        if (!self::is_bulk_migrating()) {
            return false;
        }
        self::$migration_cache_scopes[get_current_blog_id()]['reports'] = true;
        return true;
    }

    /**
     * Delete cached discovery document transients.
     */
    private static function clear_discovery_transients() {
        AISEO_Llms::clear_cache();
        delete_transient('aiseo_schema_aggregation_doc');
    }

    /**
     * Admin bar shortcuts, matching the Yoast-style front-end SEO menu.
     *
     * @param WP_Admin_Bar $wp_admin_bar Toolbar.
     */
    public function admin_bar_menu($wp_admin_bar) {
        if (!is_object($wp_admin_bar) || !current_user_can('edit_posts')) {
            return;
        }

        $parent_title = __('AISEO', 'seo-wordpress');
        if (!is_admin() && is_singular()) {
            $bar_post = get_queried_object_id();
            if ($bar_post && class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($bar_post)) {
                $parent_title = __('AISEO: noindex', 'seo-wordpress');
            }
        }
        $wp_admin_bar->add_node(array(
            'id' => 'aiseo',
            'title' => $parent_title,
            'href' => admin_url('admin.php?page=aiseo'),
        ));

        if (current_user_can('aiseo_manage_settings')) {
            $wp_admin_bar->add_node(array(
                'parent' => 'aiseo',
                'id' => 'aiseo-settings',
                'title' => __('Settings', 'seo-wordpress'),
                'href' => admin_url('admin.php?page=aiseo&tab=settings'),
            ));
            $wp_admin_bar->add_node(array(
                'parent' => 'aiseo',
                'id' => 'aiseo-setup',
                'title' => __('Setup wizard', 'seo-wordpress'),
                'href' => admin_url('admin.php?page=aiseo-setup'),
            ));
            if (!in_array(get_option('aiseo_enable_sitemap', '1'), array(false, 0, '0', ''), true)) {
                $wp_admin_bar->add_node(array(
                    'parent' => 'aiseo',
                    'id' => 'aiseo-sitemap',
                    'title' => __('XML sitemap', 'seo-wordpress'),
                    'href' => home_url('/sitemap_index.xml'),
                    'meta' => array('target' => '_blank', 'rel' => 'noopener noreferrer'),
                ));
            }
            if (AISEO_Llms::enabled()) {
                $wp_admin_bar->add_node(array(
                    'parent' => 'aiseo',
                    'id' => 'aiseo-llms',
                    'title' => __('llms.txt', 'seo-wordpress'),
                    'href' => home_url('/llms.txt'),
                    'meta' => array('target' => '_blank', 'rel' => 'noopener noreferrer'),
                ));
            }
            if ($this->schema instanceof AISEO_Schema && $this->schema->aggregation_is_enabled()) {
                $wp_admin_bar->add_node(array(
                    'parent' => 'aiseo',
                    'id' => 'aiseo-schema-map',
                    'title' => __('Schema map', 'seo-wordpress'),
                    'href' => home_url('/aiseo-schema.json'),
                    'meta' => array('target' => '_blank', 'rel' => 'noopener noreferrer'),
                ));
            }
        }

        if (!is_admin() && (is_singular() || (function_exists('is_shop') && is_shop()))) {
            $post_id = is_singular() ? get_queried_object_id() : (int) wc_get_page_id('shop');
            if ($post_id && current_user_can('edit_post', $post_id)) {
                $edit_link = get_edit_post_link($post_id, 'raw');
                if ($edit_link) {
                    $score = get_post_meta($post_id, '_aiseo_seo_score', true);
                    if (is_numeric($score)) {
                        $wp_admin_bar->add_node(array(
                            'parent' => 'aiseo', 'id' => 'aiseo-score',
                            /* translators: %d: SEO score from 0 to 100. */
                            'title' => sprintf(__('SEO score: %d', 'seo-wordpress'), (int) $score),
                            'href' => $edit_link,
                        ));
                    }
                    $wp_admin_bar->add_node(array(
                        'parent' => 'aiseo',
                        'id' => 'aiseo-edit',
                        'title' => __('Edit SEO', 'seo-wordpress'),
                        'href' => $edit_link,
                    ));
                }
            }
        }
    }
    
    /**
     * Define admin-specific hooks
     */
    private function define_admin_hooks() {
        if (!is_admin()) {
            return;
        }
        
        add_action('admin_init', array($this, 'maybe_upgrade_db_and_crons'));
    }
    
    public function reset_migration_rewrites($file, $network_wide = false) {
        if (!isset(AISEO_Migration_Standby::SOURCES[$file])) {
            return;
        }
        if ($network_wide && is_multisite()) {
            foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
                delete_blog_option((int) $site_id, 'rewrite_rules');
            }
            return;
        }
        delete_option('rewrite_rules');
    }

    /**
     * Define public-facing hooks
     */
    private function define_public_hooks() {
        if (is_admin() || AISEO_Migration_Standby::active()) {
            return;
        }

        // Batch-prime front-end options in 1 combined query before template_redirect/wp_head.
        add_action('wp', array($this, 'prime_frontend_options'), 1);
        add_action('template_redirect', array($this, 'prime_frontend_options'), -1);
    }

    /**
     * Prime front-end options in a single combined SQL query when supported (WP 6.4+).
     */
    public function prime_frontend_options() {
        if ($this->frontend_options_primed || is_admin() || !function_exists('wp_prime_option_caches')) {
            return;
        }
        $this->frontend_options_primed = true;
        wp_prime_option_caches(array(
            'aiseo_title_templates',
            'aiseo_robots_settings',
            'aiseo_breadcrumbs_settings',
            'aiseo_site_represents',
            'aiseo_schema_person_id',
            'aiseo_organization_details',
            'aiseo_organization_sameas',
            'aiseo_twitter_site',
            'aiseo_twitter_card_default',
            'aiseo_default_og_image',
            'aiseo_ga_enabled',
            'aiseo_redirects_count',
            'aiseo_enable_404_logging',
            'aiseo_enable_schema',
            'aiseo_enable_schema_aggregation',
            'aiseo_enable_social_tags',
            'aiseo_enable_sitemap',
            'aiseo_enable_llms',
            'aiseo_enable_llms_full',
            'aiseo_agent_settings',
            'site_logo',
        ));
    }

    /**
     * Run pending upgrades and keep log retention scheduled on admin requests.
     */
    public function maybe_upgrade_db_and_crons() {
        if (get_option('aiseo_db_version') !== '4' && function_exists('aiseo_create_tables')) {
            aiseo_create_tables();
        }
        if (get_option('aiseo_cron_cleaned_v2') !== '1') {
            wp_clear_scheduled_hook('aiseo_cache_warming');
            wp_clear_scheduled_hook('aiseo_process_queue');
            update_option('aiseo_cron_cleaned_v2', '1', true);
        }
        self::ensure_cleanup_schedule();
        if (get_option('aiseo_options_migrated_v51') !== '1') {
            $legacy_max_tokens = get_option('aiseo_max_tokens', false);
            if ($legacy_max_tokens !== false) {
                update_option('aiseo_api_max_tokens', max(100, min(4000, absint($legacy_max_tokens))), true);
            }
            $legacy_temperature = get_option('aiseo_temperature', false);
            if ($legacy_temperature !== false) {
                update_option('aiseo_api_temperature', (string) max(0.0, min(2.0, floatval($legacy_temperature))), true);
            }
            $legacy_rate_limit = get_option('aiseo_rate_limit', false);
            if ($legacy_rate_limit !== false) {
                update_option('aiseo_rate_limit_per_minute', max(1, min(60, absint($legacy_rate_limit))), true);
            }
            update_option('aiseo_options_migrated_v51', '1', true);
        }
        if (defined('AISEO_VERSION') && get_option('aiseo_version') !== AISEO_VERSION) {
            update_option('aiseo_version', AISEO_VERSION, true);
        }
    }

    /** Restore missing cleanup events and replace legacy schedules. */
    public static function ensure_cleanup_schedule() {
        $hook = 'aiseo_cleanup_logs';
        $event = wp_get_scheduled_event($hook);
        if ($event && $event->schedule === 'daily') {
            return;
        }
        if ($event && wp_clear_scheduled_hook($hook) === false) {
            return;
        }

        // Admin requests repairing the schedule at the same time use the same event key.
        $timestamp = intdiv(time(), MINUTE_IN_SECONDS) * MINUTE_IN_SECONDS + HOUR_IN_SECONDS;
        wp_schedule_event($timestamp, 'daily', $hook);
    }

    /**
     * Prune 404 logs (>30 days, capped at latest 5,000 rows) and legacy logs (>30 days).
     */
    public function cleanup_old_logs() {
        global $wpdb;

        $cutoff = gmdate('Y-m-d H:i:s', time() - (30 * DAY_IN_SECONDS));
        $table_404 = $wpdb->prefix . 'aiseo_404_log';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled log retention pruning.
        $has_404_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_404)));
        if ($has_404_table === $table_404) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled log retention pruning.
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->prefix}aiseo_404_log WHERE timestamp < %s",
                    $cutoff
                )
            );
            // Cap table to latest 5,000 rows.
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled log retention cap.
            $threshold_id = $wpdb->get_var(
                "SELECT id FROM {$wpdb->prefix}aiseo_404_log ORDER BY id DESC LIMIT 1 OFFSET 5000"
            );
            if ($threshold_id) {
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled log retention cap.
                $wpdb->query(
                    $wpdb->prepare(
                        "DELETE FROM {$wpdb->prefix}aiseo_404_log WHERE id <= %d",
                        absint($threshold_id)
                    )
                );
            }
            delete_transient('aiseo_redirect_stats');
            delete_transient('aiseo_404_summary');
        }

        // Prune legacy wp_aiseo_logs table if it exists from an older install.
        $table_logs = $wpdb->prefix . 'aiseo_logs';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled legacy log pruning.
        $has_logs_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table_logs)));
        if ($has_logs_table === $table_logs) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Scheduled legacy log pruning.
            $wpdb->query(
                $wpdb->prepare(
                    "DELETE FROM {$wpdb->prefix}aiseo_logs WHERE timestamp < %s",
                    $cutoff
                )
            );
        }
    }
    
    /**
     * Get API instance lazily.
     *
     * @return AISEO_API
     */
    public function get_api() {
        if ($this->api === null) {
            $this->api = new AISEO_API();
        }
        return $this->api;
    }

    /**
     * Get Analysis instance lazily.
     *
     * @return AISEO_Analysis
     */
    public function get_analysis() {
        if ($this->analysis === null) {
            $this->analysis = new AISEO_Analysis();
        }
        return $this->analysis;
    }
}

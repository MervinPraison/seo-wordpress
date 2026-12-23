<?php
/**
 * Plugin Name: Praison AI SEO
 * Plugin URI: https://seo.praison.ai
 * Description: All-in-one free AI SEO plugin: real-time 20-check analysis, XML sitemaps, schema, redirects, llms.txt, Markdown twins & WP 7.0 AI Connectors.
 * Version: 5.6.3
 * Author: MervinPraison
 * Author URI: https://mer.vin
 * License: GPL-2.0-or-later
 * License URI: https://www.gnu.org/licenses/gpl-2.0.html
 * Text Domain: seo-wordpress
 * Requires at least: 5.4
 * Requires PHP: 7.4
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

// Define plugin constants
define('AISEO_VERSION', '5.6.3');

// Register AJAX actions immediately, before init hooks. Guard so aiseo_init() does not construct AISEO_Admin twice.
if (is_admin() && defined('DOING_AJAX') && DOING_AJAX) {
    require_once dirname(__FILE__) . '/admin/class-aiseo-admin.php';
    if (class_exists('AISEO_Admin') && !defined('AISEO_ADMIN_LOADED')) {
        define('AISEO_ADMIN_LOADED', true);
        new AISEO_Admin();
    }
}
define('AISEO_PLUGIN_FILE', __FILE__);
define('AISEO_PLUGIN_DIR', dirname(__FILE__) . '/');
define('AISEO_PLUGIN_URL', function_exists('plugin_dir_url') ? plugin_dir_url(__FILE__) : '');

/**
 * Load optional local .env values. Not shipped on WordPress.org.
 */
function aiseo_load_env_file() {
    if (!file_exists(AISEO_PLUGIN_DIR . '.env')) {
        return;
    }
    // phpcs:ignore WordPress.WP.AlternativeFunctions.file_system_operations_file_get_contents -- Optional local .env, not shipped.
    $aiseo_env_file = file_get_contents(AISEO_PLUGIN_DIR . '.env');
    if (!is_string($aiseo_env_file) || $aiseo_env_file === '') {
        return;
    }
    $aiseo_env_lines = explode("\n", $aiseo_env_file);
    foreach ($aiseo_env_lines as $aiseo_env_line) {
        $aiseo_env_line = trim($aiseo_env_line);
        if ($aiseo_env_line === '' || strpos($aiseo_env_line, '#') === 0) {
            continue;
        }
        if (strpos($aiseo_env_line, '=') === false) {
            continue;
        }
        list($aiseo_env_key, $aiseo_env_value) = explode('=', $aiseo_env_line, 2);
        $aiseo_env_key = trim($aiseo_env_key);
        $aiseo_env_value = trim(trim($aiseo_env_value), '"\'');
        if ($aiseo_env_key === '') {
            continue;
        }
        if ($aiseo_env_key === 'AISEO_ENCRYPTION_KEY' && !defined('AISEO_ENCRYPTION_KEY')) {
            define('AISEO_ENCRYPTION_KEY', $aiseo_env_value);
        } elseif ($aiseo_env_key === 'AISEO_DEBUG' && !defined('AISEO_DEBUG')) {
            define('AISEO_DEBUG', $aiseo_env_value);
        } elseif ($aiseo_env_key === 'OPENAI_API_KEY' && !defined('OPENAI_API_KEY')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Optional local .env key, never shipped on WordPress.org.
            define('OPENAI_API_KEY', $aiseo_env_value);
        }
    }
}
aiseo_load_env_file();

/**
 * Autoloader for plugin classes
 */
spl_autoload_register(function ($class) {
    // Only autoload our classes
    if (strpos($class, 'AISEO_') !== 0) {
        return;
    }
    
    // Convert class name to file name
    $class_file = 'class-' . strtolower(str_replace('_', '-', $class)) . '.php';
    $file_path = AISEO_PLUGIN_DIR . 'includes/' . $class_file;
    
    if (file_exists($file_path)) {
        require_once $file_path;
    }
});

/**
 * Plugin activation hook
 *
 * @param bool $network_wide Whether the plugin is being activated network-wide.
 */
function aiseo_activate($network_wide = false) {
    if ($network_wide && is_multisite()) {
        $site_ids = get_sites(array(
            'fields' => 'ids',
            'number' => 0,
        ));
        foreach ($site_ids as $site_id) {
            switch_to_blog((int) $site_id);
            aiseo_activate_site();
            restore_current_blog();
        }
        return;
    }

    aiseo_activate_site();
}
register_activation_hook(__FILE__, 'aiseo_activate');

/** Initialize newly created sites when AISEO is active on their network. */
function aiseo_initialize_network_site($site) {
    $network_plugins = (array) get_network_option((int) $site->site_id, 'active_sitewide_plugins', array());
    if (!isset($network_plugins[plugin_basename(__FILE__)]) || !wp_is_site_initialized($site)) {
        return;
    }

    switch_to_blog((int) $site->blog_id);
    try {
        aiseo_activate_site();
    } finally {
        restore_current_blog();
    }
}
add_action('wp_initialize_site', 'aiseo_initialize_network_site', 100);

/**
 * Run activation routines for the current site.
 */
function aiseo_activate_site() {
    // Load required classes
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-helpers.php';
    $aiseo_had_version = get_option('aiseo_version') !== false;
    
    // Set default options (small autoloaded defaults to avoid per-request missing-option queries)
    $defaults = array(
        'aiseo_api_model' => 'gpt-4o-mini',
        'aiseo_api_timeout' => 45,
        'aiseo_api_max_tokens' => 1000,
        'aiseo_api_temperature' => '0.7',  // Store as string, convert to float when using
        'aiseo_enable_sitemap' => true,
        'aiseo_enable_schema' => true,
        'aiseo_enable_social_tags' => true,
        'aiseo_auto_generate' => false,
        'aiseo_enable_image_alt' => true,
        'aiseo_rate_limit_per_minute' => 10,
        'aiseo_rate_limit_per_hour' => 60,
        'aiseo_monthly_token_limit' => 0,
        'aiseo_version' => AISEO_VERSION,
        'aiseo_install_date' => current_time('mysql'),
        'aiseo_enable_404_logging' => '1',
        'aiseo_ga_enabled' => '0',
        'aiseo_site_represents' => 'organization',
        'aiseo_twitter_site' => '',
        'aiseo_twitter_card_default' => '',
        'aiseo_default_og_image' => '',
        'aiseo_organization_details' => array(),
        'aiseo_organization_sameas' => array(),
        'aiseo_title_templates' => array(),
        'aiseo_robots_settings' => array(),
        'aiseo_breadcrumbs_settings' => array(),
        'aiseo_enable_llms' => $aiseo_had_version ? '1' : '0',
        'aiseo_enable_llms_full' => '0',
        'aiseo_enable_schema_aggregation' => '0',
        'aiseo_agent_settings' => array(
            'link_headers' => $aiseo_had_version ? '1' : '0',
            'markdown_twins' => '0',
            'accept_markdown' => '0',
            'public_api' => '0',
            'api_fallback' => '0',
            'mcp_server_card' => '0',
            'mcp_endpoint_url' => '',
            'content_signal' => '0',
            'signal_search' => 'yes',
            'signal_ai_input' => 'yes',
            'signal_ai_train' => 'no',
        ),
    );
    
    if (!$aiseo_had_version) {
        $defaults['aiseo_enable_indexnow'] = '0';
        $defaults[AISEO_Migration_Standby::OPTION] = '1';
    }
    foreach ($defaults as $key => $value) {
        if (get_option($key) === false) {
            add_option($key, $value, '', 'yes');
        }
    }

    // During a new activation or reactivation, let any active source retain public output.
    if ($aiseo_had_version && AISEO_Migration_Standby::sources()) {
        update_option(AISEO_Migration_Standby::OPTION, '1', true);
    }
    update_option('aiseo_version', AISEO_VERSION, true);
    
    // Generate encryption keys if not exists
    AISEO_Helpers::generate_encryption_keys();
    
    // Create custom tables
    aiseo_create_tables();

    // Remove legacy orphaned crons and schedule active log cleanup cron.
    wp_clear_scheduled_hook('aiseo_cache_warming');
    wp_clear_scheduled_hook('aiseo_process_queue');
    if (!wp_next_scheduled('aiseo_cleanup_logs')) {
        wp_schedule_event(time() + HOUR_IN_SECONDS, 'daily', 'aiseo_cleanup_logs');
    }
    update_option('aiseo_cron_cleaned_v2', '1', true);
    (new AISEO_Search_Console())->resume_watch();
    AISEO_Rank_Monitor::resume_schedules();

    if (is_multisite()) {
        // Rebuild on the target site's own request using its permalink structure and active plugins.
        delete_option('rewrite_rules');
    } else {
        $sitemap = new AISEO_Sitemap();
        $sitemap->add_rewrite_rules();
        flush_rewrite_rules();
    }

    if (class_exists('AISEO_Roles')) {
        $roles = new AISEO_Roles();
        $roles->ensure_administrator_caps();
    }

    if (!$aiseo_had_version && get_option('aiseo_setup_complete', '') === '') {
        set_transient('aiseo_activation_redirect', 1, 60);
    }
}

/**
 * Plugin deactivation hook
 */
function aiseo_deactivate($network_wide = false) {
    if ($network_wide && is_multisite()) {
        foreach (get_sites(array('fields' => 'ids', 'number' => 0)) as $site_id) {
            switch_to_blog((int) $site_id);
            try {
                aiseo_deactivate_site();
            } finally {
                restore_current_blog();
            }
        }
    } else {
        aiseo_deactivate_site();
    }
}

function aiseo_deactivate_site() {
    wp_clear_scheduled_hook('aiseo_cache_warming');
    wp_clear_scheduled_hook('aiseo_process_queue');
    wp_clear_scheduled_hook('aiseo_cleanup_logs');
    wp_clear_scheduled_hook('aiseo_gsc_refresh_cache');
    wp_clear_scheduled_hook(AISEO_Search_Console::WATCH_HOOK);
    wp_unschedule_hook('aiseo_indexnow_submit');
    wp_unschedule_hook('aiseo_index_link_batch');
    wp_unschedule_hook('aiseo_run_link_crawl');
    wp_clear_scheduled_hook(AISEO_Rank_Monitor::HOOK);
    
    // Regenerate after WordPress stops loading this plugin and its rewrite hooks.
    delete_option('rewrite_rules');
}
register_deactivation_hook(__FILE__, 'aiseo_deactivate');

/**
 * Create custom database tables
 */
function aiseo_create_tables() {
    global $wpdb;
    $charset_collate = $wpdb->get_charset_collate();
    
    require_once(ABSPATH . 'wp-admin/includes/upgrade.php');
    
    // 404 errors log table
    $table_name = $wpdb->prefix . 'aiseo_404_log';
    $sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        url VARCHAR(500) NOT NULL,
        referrer VARCHAR(500),
        user_agent VARCHAR(255),
        ip_address VARCHAR(45),
        timestamp DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY url (url(191)),
        KEY timestamp (timestamp)
    ) $charset_collate;";
    dbDelta($sql);
    
    // Redirects table
    $table_name = $wpdb->prefix . 'aiseo_redirects';
    $sql = "CREATE TABLE $table_name (
        id BIGINT(20) UNSIGNED NOT NULL AUTO_INCREMENT,
        source_url VARCHAR(500) NOT NULL,
        target_url VARCHAR(500) NOT NULL,
        redirect_type VARCHAR(10) DEFAULT '301',
        is_regex TINYINT(1) DEFAULT 0,
        managed_object VARCHAR(40) NOT NULL DEFAULT '',
        source_match VARCHAR(650) NOT NULL DEFAULT '',
        hits INT DEFAULT 0,
        created_at DATETIME NOT NULL,
        PRIMARY KEY (id),
        KEY source_url (source_url(191)),
        KEY managed_object (managed_object),
        KEY is_regex_source (is_regex, source_url(191)),
        KEY hits (hits)
    ) $charset_collate;";
    dbDelta($sql);

    // dbDelta() can return after a failed ALTER. Retry on a later request in that case.
    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Verify the required column after a schema migration.
    if (!$wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}aiseo_redirects LIKE 'managed_object'") ||
        !$wpdb->get_var("SHOW COLUMNS FROM {$wpdb->prefix}aiseo_redirects LIKE 'source_match'")) {
        return;
    }
    update_option('aiseo_db_version', '4', true);

    if (get_option('aiseo_redirects_count') === false) {
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time table creation/upgrade count sync.
        $redirect_count = (int) $wpdb->get_var("SELECT COUNT(*) FROM {$wpdb->prefix}aiseo_redirects");
        add_option('aiseo_redirects_count', $redirect_count, '', 'yes');
    }
}

/**
 * Initialize the plugin
 */
function aiseo_init() {
    // Initialize core plugin class
    if (class_exists('AISEO_Core')) {
        $aiseo = new AISEO_Core();
        $aiseo->init();
    }
    
    // Initialize admin interface (wp-admin only; skipped for front-end and WP-CLI)
    if (is_admin() && file_exists(AISEO_PLUGIN_DIR . 'admin/class-aiseo-admin.php') && !defined('AISEO_ADMIN_LOADED')) {
        require_once AISEO_PLUGIN_DIR . 'admin/class-aiseo-admin.php';
        if (class_exists('AISEO_Admin')) {
            define('AISEO_ADMIN_LOADED', true);
            new AISEO_Admin();
        }
    }
}
add_action('init', 'aiseo_init', 1); // Priority 1 to run early

/**
 * Register WP-CLI commands
 */
if (defined('WP_CLI') && WP_CLI) {
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-image-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-advanced-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-bulk-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-import-export-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-unified-report-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-multilingual-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-cpt-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-competitor-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-keyword-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-backlink-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-rank-tracker-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-internal-linking.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-internal-linking-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-content-suggestions.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-content-suggestions-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-redirects.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-redirects-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-permalink-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-readability-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-faq-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-outline-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-rewriter-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-meta-variations-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-post-creator.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-post-creator-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-homepage-seo.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-homepage-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-taxonomy-seo.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-taxonomy-cli.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-webmaster.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-analytics.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-title-templates.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-robots.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-breadcrumbs.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-rss.php';
    require_once AISEO_PLUGIN_DIR . 'includes/class-aiseo-importer.php';
}

<?php
/**
 * Dual-Surface Agent Discovery & Virtual Endpoints Router.
 *
 * Handles:
 * - RFC 8288 Link discovery headers (for enabled machine-readable endpoints only)
 * - Opt-in Markdown twins (/*.md, /index.md, ?aiseo_format=markdown)
 * - Opt-in Experimental Accept: text/markdown content negotiation (with strict cache bypass)
 * - Opt-in MCP Server Card (/.well-known/mcp/server-card.json & /.well-known/mcp.json)
 * - Shared public-exposal guardrails reused by llms.txt and Markdown endpoints
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Agent_Discovery {

    /**
     * Autoloaded grouped option key for agent readiness settings.
     */
    const OPTION_KEY = 'aiseo_agent_settings';

    /**
     * Maximum byte length of the combined RFC 8288 Link header value.
     */
    const MAX_LINK_HEADER_BYTES = 1024;

    /**
     * Default settings for the agent readiness subsystem.
     *
     * @return array<string, string>
     */
    public static function defaults() {
        return array(
            'link_headers'     => '0',
            'markdown_twins'   => '0',
            'accept_markdown'  => '0',
            'public_api'       => '0',
            'api_fallback'     => '0',
            'mcp_server_card'  => '0',
            'mcp_endpoint_url' => '',
            'content_signal'   => '0',
            'signal_search'    => 'yes',
            'signal_ai_input'  => 'yes',
            'signal_ai_train'  => 'no',
        );
    }

    /**
     * Retrieve merged agent readiness settings.
     *
     * @return array<string, string>
     */
    public static function get_settings() {
        $saved = get_option(self::OPTION_KEY, array());
        if (!is_array($saved)) {
            $saved = array();
        }
        $defaults = self::defaults();
        if (!array_key_exists('link_headers', $saved) && get_option('aiseo_version', false)) {
            $defaults['link_headers'] = '1';
        }
        return wp_parse_args($saved, $defaults);
    }

    /**
     * Strictly sanitize agent readiness settings against allowlists.
     *
     * @param mixed $input Raw posted or imported settings.
     * @return array<string, string>
     */
    public static function sanitize_settings($input) {
        $defaults = self::defaults();
        if (!is_array($input)) {
            return $defaults;
        }

        $sanitized = $defaults;

        $bool_keys = array(
            'link_headers',
            'markdown_twins',
            'accept_markdown',
            'public_api',
            'api_fallback',
            'mcp_server_card',
            'content_signal',
        );
        foreach ($bool_keys as $key) {
            if (array_key_exists($key, $input)) {
                $val = $input[$key];
                $sanitized[$key] = in_array($val, array(true, 1, '1', 'on', 'yes'), true) ? '1' : '0';
            }
        }

        if (array_key_exists('mcp_endpoint_url', $input)) {
            $sanitized['mcp_endpoint_url'] = self::sanitize_https_url($input['mcp_endpoint_url']);
        }

        $signal_keys = array(
            'signal_search',
            'signal_ai_input',
            'signal_ai_train',
        );
        foreach ($signal_keys as $key) {
            if (isset($input[$key]) && is_string($input[$key])) {
                $val = strtolower(trim((string) $input[$key]));
                if (in_array($val, array('yes', 'no', ''), true)) {
                    $sanitized[$key] = $val;
                }
            }
        }

        return $sanitized;
    }

    /**
     * Whether the site is public (Reading -> Discourage search engines is unchecked).
     *
     * @return bool
     */
    public static function is_site_public() {
        return (string) get_option('blog_public', '1') !== '0';
    }

    /** A missing native WordPress slug may still belong to a virtual endpoint. */
    public static function is_unclaimed_404_query() {
        global $wp;
        if (!is_404()) {
            return false;
        }

        $vars = (array) $wp->query_vars;
        $allowed = array('name', 'pagename', 'page', 'attachment', 'error', 'category_name', 'author_name');
        if (isset($vars['post_type'])) {
            if (!is_string($vars['post_type']) || !is_string($vars['name'] ?? null) || $vars['name'] === '') {
                return false;
            }
            $type = get_post_type_object($vars['post_type']);
            if (!$type || !$type->public || !is_post_type_viewable($type)) {
                return false;
            }
            $allowed[] = 'post_type';
            if (is_string($type->query_var) && ($vars[$type->query_var] ?? null) === $vars['name']) {
                $allowed[] = $type->query_var;
            }
        }

        return !array_diff(array_keys($vars), $allowed);
    }

    /** Earlier route handlers can claim a response through a redirect or a specific media type. */
    public static function has_unclaimed_headers() {
        if (headers_sent()) {
            return false;
        }
        foreach (headers_list() as $line) {
            if (stripos($line, 'Location:') === 0
                || (stripos($line, 'Content-Type:') === 0 && stripos($line, 'text/html') === false)) {
                return false;
            }
        }
        return true;
    }

    /**
     * Determine whether a post may be exposed to AI agents.
     *
     * @param mixed $post       Post object.
     * @param bool  $allow_gone Allow a retired URL to be submitted to IndexNow.
     * @return bool
     */
    public static function is_post_publicly_exposable($post, $allow_gone = false) {
        // 1. Site visibility.
        if (!self::is_site_public()) {
            return false;
        }

        // 2. Valid published WP_Post.
        if (!$post instanceof WP_Post || $post->post_status !== 'publish') {
            return false;
        }

        if (!$allow_gone && (AISEO_Redirects::resolve_post_redirect($post->ID)['status'] ?? 0) === 410) {
            return false;
        }

        // 3. No password protection.
        if ($post->post_password !== '') {
            return false;
        }

        // 4. Publicly viewable post type (excluding attachments).
        if ($post->post_type === 'attachment' || !is_post_type_viewable($post->post_type)) {
            return false;
        }

        // 5. Honor indexing and excerpt preferences.
        if (self::is_post_noindex($post->ID)
            || in_array(get_post_meta($post->ID, '_aiseo_nosnippet', true), array(true, 1, '1'), true)
            || in_array(get_post_meta($post->ID, '_aiseo_max_snippet', true), array(0, '0'), true)
        ) {
            return false;
        }

        // 6. Not excluded from sitemap.
        $exclude_sitemap = get_post_meta($post->ID, '_aiseo_exclude_sitemap', true);
        if (in_array($exclude_sitemap, array(true, 1, '1'), true)) {
            return false;
        }

        // 7. WooCommerce transactional pages and catalog-hidden products.
        if (function_exists('wc_get_page_id')) {
            foreach (array('cart', 'checkout', 'myaccount') as $wc_page) {
                $wc_page_id = (int) wc_get_page_id($wc_page);
                if ($wc_page_id > 0 && (int) $post->ID === $wc_page_id) {
                    return false;
                }
            }
        }
        if (
            $post->post_type === 'product'
            && function_exists('has_term')
            && taxonomy_exists('product_visibility')
            && has_term('exclude-from-catalog', 'product_visibility', $post->ID)
        ) {
            return false;
        }

        // 8. Anonymous access, including membership and paywall plugins.
        if (!self::anonymous_post_access_allowed($post)) {
            return false;
        }

        // 9. Extensible site-owner filter.
        /**
         * Filter whether a post can be exposed via Markdown endpoints and llms.txt.
         *
         * @param bool    $can_expose Default true after built-in guardrails pass.
         * @param WP_Post $post       Post object.
         */
        return (bool) apply_filters('aiseo_markdown_can_expose_post', true, $post);
    }

    /** Check whether password filters and known paywalls allow guest access. */
    public static function anonymous_post_access_allowed(WP_Post $post) {
        if ($post->post_password !== '') {
            return false;
        }
        $password_filter = has_filter('post_password_required');
        $memberpress = class_exists('MeprRule') && method_exists('MeprRule', 'is_locked');
        $woo_memberships = function_exists('wc_memberships_is_post_content_restricted');
        $paid_memberships = function_exists('pmpro_has_membership_access');
        $restrict_content = function_exists('rcp_is_restricted_content');
        $unmapped_rules = self::has_unmapped_membership_rules();
        if (!$password_filter && !$memberpress && !$woo_memberships && !$paid_memberships && !$restrict_content && !$unmapped_rules) {
            return true;
        }

        // Several providers use the current user even when called with a zero user ID.
        $user_id = get_current_user_id();
        if ($user_id) {
            wp_set_current_user(0);
        }
        try {
            if (($password_filter && post_password_required($post))
                || ($memberpress && MeprRule::is_locked($post))
                || ($woo_memberships && wc_memberships_is_post_content_restricted($post->ID))
                || ($paid_memberships && !pmpro_has_membership_access($post->ID, 0))
                || ($restrict_content && rcp_is_restricted_content($post->ID))) {
                return false;
            }
            return !$unmapped_rules || (bool) apply_filters('aiseo_agent_membership_allows_public_post', false, $post);
        } finally {
            if ($user_id) {
                wp_set_current_user($user_id);
            }
        }
    }

    /** Rules that can change independently of post metadata and site settings. */
    public static function has_dynamic_visibility() {
        return has_filter('aiseo_markdown_can_expose_post')
            || class_exists('MeprRule')
            || function_exists('wc_memberships_is_post_content_restricted')
            || function_exists('pmpro_has_membership_access')
            || function_exists('rcp_is_restricted_content')
            || self::has_unmapped_membership_rules();
    }

    /** Detect membership plugins for which a safe anonymous visibility decision cannot be inferred. */
    public static function has_unmapped_membership_rules() {
        if (defined('LEARNDASH_VERSION') || defined('LLMS_VERSION')) {
            return true;
        }
        $paths = (array) get_option('active_plugins', array());
        if (is_multisite()) {
            $paths = array_merge($paths, array_keys((array) get_site_option('active_sitewide_plugins', array())));
        }
        $memberships = array(
            'sfwd-lms', 'learndash', 'lifterlms', 'suremembers', 'ultimate-member', 'wishlist-member',
            'buddyboss-platform', 's2member', 'paid-member-subscriptions', 'paid-member-subscriptions-pro',
            'content-control', 'content-control-pro',
        );
        foreach ($paths as $path) {
            if (in_array(dirname($path), $memberships, true)) {
                return true;
            }
        }
        return false;
    }

    /** Tell cooperative origin page caches not to store a machine-readable response. */
    public static function prevent_page_cache() {
        if (!defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard WordPress page-cache bypass constant.
            define('DONOTCACHEPAGE', true);
        }
        if (!defined('LSCACHE_NO_CACHE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard LiteSpeed cache bypass constant.
            define('LSCACHE_NO_CACHE', true);
        }
    }

    /**
     * Build the Markdown twin URL for a given post.
     *
     * Uses clean `.md` paths when pretty permalinks are enabled, else `?aiseo_format=markdown`.
     *
     * @param WP_Post|int $post Post object or ID.
     * @return string
     */
    public static function markdown_url_for_post($post) {
        if (is_numeric($post)) {
            $post = get_post((int) $post);
        }
        if (!$post instanceof WP_Post) {
            return '';
        }

        $permalink = get_permalink($post);
        if (!is_string($permalink) || $permalink === '') {
            return '';
        }

        $has_pretty = get_option('permalink_structure', '') !== '';
        if (!$has_pretty || strpos($permalink, '?') !== false) {
            return esc_url_raw(add_query_arg('aiseo_format', 'markdown', $permalink));
        }

        if (get_option('show_on_front') === 'page' && (int) get_option('page_on_front', 0) === (int) $post->ID) {
            return esc_url_raw(home_url('/index.md'));
        }

        $trimmed = untrailingslashit($permalink);
        if ($trimmed === untrailingslashit(home_url('/'))) {
            return esc_url_raw(home_url('/index.md'));
        }

        if (strtolower(substr($trimmed, -3)) === '.md') {
            return esc_url_raw($trimmed);
        }

        return esc_url_raw($trimmed . '.md');
    }

    /**
     * Parse an HTTP Accept header and return true ONLY when `text/markdown` is explicitly
     * requested with quality q > 0 and preferred over `text/html`.
     * Never matches wildcard media ranges (any-type or text-wildcard).
     *
     * @param string $accept_header Raw HTTP Accept header value.
     * @return bool
     */
    public static function accepts_markdown($accept_header) {
        if (!is_string($accept_header) || trim($accept_header) === '') {
            return false;
        }
        if (stripos($accept_header, 'text/markdown') === false) {
            return false;
        }

        $weights = array();
        $positions = array();
        foreach (explode(',', $accept_header) as $idx => $entry) {
            $segments = explode(';', $entry);
            $media = strtolower(trim(array_shift($segments)));
            if (!in_array($media, array('text/markdown', 'text/html', 'text/*', '*/*'), true)) {
                continue;
            }

            $weight = null;
            foreach ($segments as $param) {
                $param = trim($param);
                if (!preg_match('/^q(?:\s*=|$)/i', $param)) {
                    continue;
                }
                // Fail closed on ambiguous, malformed or out-of-range quality values.
                if ($weight !== null || !preg_match('/^q\s*=\s*(0(?:\.[0-9]{0,3})?|1(?:\.0{0,3})?)$/i', $param, $match)) {
                    return false;
                }
                $weight = (float) $match[1];
            }
            $weight = $weight ?? 1.0;
            if (!isset($weights[$media]) || $weight > $weights[$media]) {
                $weights[$media] = $weight;
                $positions[$media] = $idx;
            }
        }

        // Wildcards can express an HTML preference, but never opt a client into Markdown.
        $md = $weights['text/markdown'] ?? 0.0;
        $html = $weights['text/html'] ?? $weights['text/*'] ?? $weights['*/*'] ?? 0.0;
        return $md > 0.0 && ($md > $html || ($md === $html && (
            !isset($positions['text/html']) || $positions['text/markdown'] < $positions['text/html']
        )));
    }

    /**
     * Resolve the active MCP endpoint URL (explicit HTTPS setting or active MCP Adapter).
     *
     * @param array|null $settings Optional preloaded settings.
     * @return string
     */
    public static function active_mcp_endpoint($settings = null) {
        if (!is_array($settings)) {
            $settings = self::get_settings();
        }
        if (!empty($settings['mcp_endpoint_url'])) {
            return self::sanitize_https_url($settings['mcp_endpoint_url']);
        }
        if (class_exists('AISEO_Abilities') && AISEO_Abilities::adapter_is_active()) {
            return esc_url_raw((string) AISEO_Abilities::adapter_endpoint());
        }
        if (($settings['public_api'] ?? '0') === '1' && self::is_site_public()) {
            return esc_url_raw(home_url(AISEO_Public_API::MCP));
        }
        return '';
    }

    /**
     * Build the MCP Server Card payload array.
     *
     * @param array|null $settings Optional preloaded settings.
     * @return array<string, mixed>
     */
    public static function build_mcp_server_card($settings = null) {
        if (!is_array($settings)) {
            $settings = self::get_settings();
        }
        $endpoint = self::active_mcp_endpoint($settings);
        $site_name = trim(wp_strip_all_tags((string) get_bloginfo('name')));
        $site_desc = trim(wp_strip_all_tags((string) get_bloginfo('description')));
        $llms_enabled = AISEO_Llms::enabled();

        $card = array(
            'serverInfo' => array(
                'name'        => $site_name !== '' ? $site_name : 'WordPress MCP Server',
                'version'     => defined('AISEO_VERSION') ? (string) AISEO_VERSION : '1.0.0',
                'description' => $site_desc,
            ),
            'endpoint' => $endpoint,
            'transport' => array(
                'type'     => 'streamable-http',
                'endpoint' => $endpoint,
            ),
            'capabilities' => array(
                'tools' => array(
                    'listChanged' => false,
                ),
            ),
            'authentication' => array(
                'type' => 'wordpress',
                'note' => 'Requires authenticated WordPress credentials or an Application Password with the required SEO capabilities.',
            ),
            'documentationUrl' => esc_url_raw($llms_enabled ? home_url('/llms.txt') : home_url('/')),
        );

        /**
         * Filter the MCP Server Card JSON payload.
         *
         * @param array<string, mixed> $card     Server Card payload.
         * @param array<string, string> $settings Agent discovery settings.
         */
        return (array) apply_filters('aiseo_mcp_server_card', $card, $settings);
    }

    /**
     * Build compact, strictly sanitized RFC 8288 Link header values for the current request.
     * Never emits rel="sitemap". Total combined length is capped at 1024 bytes.
     *
     * @param array|null $settings Optional preloaded settings.
     * @return string[]
     */
    public static function build_discovery_links($settings = null) {
        if (!is_array($settings)) {
            $settings = self::get_settings();
        }
        if ($settings['link_headers'] !== '1' || !self::is_site_public()) {
            return array();
        }

        $post = is_singular() ? get_queried_object() : null;
        if ($post instanceof WP_Post && !self::is_post_publicly_exposable($post)) {
            return array();
        }

        $candidates = array();

        // 1. /llms.txt when enabled.
        $llms_enabled = AISEO_Llms::enabled();
        if ($llms_enabled) {
            $llms_path = self::relative_home_path('/llms.txt');
            $candidates[] = self::format_link_entry($llms_path, 'describedby', 'text/markdown');
        }

        // 2. Post .md twin on singular exposable posts when markdown_twins is enabled.
        if ($settings['markdown_twins'] === '1' && $post instanceof WP_Post) {
            $md_url = self::markdown_url_for_post($post);
            if ($md_url !== '') {
                $candidates[] = self::format_link_entry($md_url, 'alternate', 'text/markdown');
            }
        }

        // 3. MCP Server Card when enabled AND an active endpoint exists.
        if ($settings['mcp_server_card'] === '1' && self::active_mcp_endpoint($settings) !== '') {
            $card_path = self::relative_home_path('/.well-known/mcp/server-card.json');
            $candidates[] = self::format_link_entry($card_path, 'describedby', 'application/json');
        }

        // 4. Aggregated schema JSON-LD when both schema and schema aggregation are enabled.
        $schema_on = !in_array(get_option('aiseo_enable_schema', '1'), array(false, 0, '0', ''), true);
        $agg_on = !in_array(get_option('aiseo_enable_schema_aggregation', '0'), array(false, 0, '0', ''), true);
        if ($schema_on && $agg_on) {
            $schema_path = self::relative_home_path('/aiseo-schema.json');
            $candidates[] = self::format_link_entry($schema_path, 'describedby', 'application/ld+json');
        }

        $links = array();
        $total_bytes = 0;
        foreach ($candidates as $entry) {
            if ($entry === '') {
                continue;
            }
            $addition = ($links ? 2 : 0) + strlen($entry);
            if ($total_bytes + $addition > self::MAX_LINK_HEADER_BYTES) {
                break;
            }
            $links[] = $entry;
            $total_bytes += $addition;
        }

        return $links;
    }

    /**
     * Register WordPress hooks.
     */
    public function init() {
        add_filter('redirect_canonical', array($this, 'prevent_canonical_redirect'), 10, 2);
        add_action('template_redirect', array($this, 'maybe_serve_virtual_endpoints'), 0);
        add_action('template_redirect', array($this, 'maybe_serve_markdown_twin'), 11);
        // Let sitemaps, redirects and other virtual routes claim their responses first.
        add_action('template_redirect', array($this, 'maybe_send_discovery_headers'), 12);
    }

    /**
     * Prevent WordPress canonical redirects on .md and MCP Server Card paths.
     *
     * @param string|false $redirect_url  Proposed redirect destination.
     * @param string       $requested_url Original requested URL.
     * @return string|false
     */
    public function prevent_canonical_redirect($redirect_url, $requested_url) {
        $path = $this->extract_path((string) $requested_url);
        if ($path === '') {
            $path = $this->current_request_path();
        }

        if (strpos($path, '/.well-known/') !== false && !$this->is_mcp_card_path($path)) {
            return $redirect_url;
        }
        if ($this->is_mcp_card_path($path)) {
            return false;
        }

        if ((($this->is_markdown_path($path) && self::is_unclaimed_404_query()) || $this->is_markdown_query())
            && self::is_site_public() && self::get_settings()['markdown_twins'] === '1') {
            return false;
        }

        return $redirect_url;
    }

    /** Whether the visitor requested an explicit Markdown twin. */
    private function is_markdown_query() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public read-only format query parameter.
        $format = isset($_GET['aiseo_format']) && is_string($_GET['aiseo_format']) ? sanitize_key(wp_unslash($_GET['aiseo_format'])) : '';
        return $format === 'markdown';
    }

    /**
     * Serve the MCP Server Card without changing its existing route priority.
     */
    public function maybe_serve_virtual_endpoints() {
        if (is_admin() || wp_doing_ajax()) {
            return;
        }

        $path = $this->current_request_path();

        if (strpos($path, '/.well-known/mcp') !== false && $this->is_mcp_card_path($path)) {
            $this->serve_mcp_server_card();
        }
    }

    /** Handle explicit Markdown after WordPress and custom virtual routes have had their turn. */
    public function maybe_serve_markdown_twin() {
        $path = $this->current_request_path();
        $is_md_path = $this->is_markdown_path($path);
        if ((!$is_md_path && !$this->is_markdown_query()) || strpos($path, '/.well-known/') !== false) {
            return;
        }

        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if (is_admin() || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)
            || !in_array($method, array('GET', 'HEAD'), true) || !self::has_unclaimed_headers()
            || ($is_md_path && (http_response_code() !== 404 || !self::is_unclaimed_404_query()))) {
            return;
        }

        $this->serve_markdown_twin($path, $is_md_path, $method);
    }

    /**
     * Negotiate only public HTML views. Vary both responses, including 404s, so a
     * cached HTML page cannot satisfy a later Markdown request to the same URL.
     */
    public function maybe_send_discovery_headers() {
        $method = isset($_SERVER['REQUEST_METHOD']) ? sanitize_text_field(wp_unslash($_SERVER['REQUEST_METHOD'])) : '';
        if (
            headers_sent() || !in_array($method, array('GET', 'HEAD'), true)
            || is_admin() || is_feed() || is_preview() || is_embed() || is_trackback()
            || is_robots() || (function_exists('is_favicon') && is_favicon())
            || wp_doing_ajax() || (defined('REST_REQUEST') && REST_REQUEST)
            || !self::is_site_public()
            || (function_exists('is_cart') && is_cart())
            || (function_exists('is_checkout') && is_checkout())
            || (function_exists('is_account_page') && is_account_page())
        ) {
            return;
        }

        $settings = self::get_settings();
        if ($settings['accept_markdown'] === '1' && $this->is_current_request_negotiable_html()) {
            header('Vary: Accept', false);
            $accept = isset($_SERVER['HTTP_ACCEPT']) ? sanitize_text_field(wp_unslash($_SERVER['HTTP_ACCEPT'])) : '';
            if (self::accepts_markdown($accept)) {
                $this->serve_negotiated_markdown($method);
            }
        }

        if (is_404()) {
            return;
        }

        if ($settings['link_headers'] === '1') {
            $links = self::build_discovery_links($settings);
            if ($links) {
                header('Link: ' . implode(', ', $links), false);
            }
        }
    }

    /**
     * Serve the MCP Server Card JSON response when enabled and backed by an active endpoint.
     */
    private function serve_mcp_server_card() {
        if (!self::is_site_public()) {
            return;
        }
        $settings = self::get_settings();
        if ($settings['mcp_server_card'] !== '1') {
            return;
        }
        if (self::active_mcp_endpoint($settings) === '') {
            return;
        }

        $card = self::build_mcp_server_card($settings);
        $json = wp_json_encode($card, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        if (!is_string($json)) {
            return;
        }

        self::prevent_page_cache();
        status_header(200);
        header('Content-Type: application/json; charset=utf-8');
        header('X-Robots-Tag: noindex');
        if (is_user_logged_in()) {
            header('Cache-Control: private, no-store');
        } else {
            header('Cache-Control: public, max-age=3600');
        }
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON encoded via wp_json_encode().
        exit;
    }

    /**
     * Serve a Markdown twin response for /*.md, /index.md, or ?aiseo_format=markdown.
     *
     * @param string $path       Normalized request path.
     * @param bool   $is_md_path Whether the request used a `.md` path suffix.
     * @param string $method     GET or HEAD.
     */
    private function serve_markdown_twin($path, $is_md_path, $method) {
        if (!self::is_site_public()) {
            return;
        }
        $settings = self::get_settings();
        if ($settings['markdown_twins'] !== '1') {
            return;
        }

        $home_path = rtrim((string) wp_parse_url(home_url('/'), PHP_URL_PATH), '/');
        if ($is_md_path && $home_path !== '' && strpos($path, $home_path . '/') !== 0) {
            return;
        }
        $index = false;
        $post = null;
        $posts_page_id = get_option('show_on_front') === 'page' ? (int) get_option('page_for_posts') : 0;
        if ($is_md_path) {
            $rel = substr($path, strlen($home_path));
            if ($rel === '' || $rel[0] !== '/') {
                $rel = '/' . ltrim($rel, '/');
            }

            $index = strtolower($rel) === '/index.md';
            if (!$index) {
                $html_rel = substr($rel, 0, -3);
                $candidate_url = home_url($html_rel);
                $post_id = url_to_postid($candidate_url);
                if (!$post_id) {
                    $post_id = url_to_postid(trailingslashit($candidate_url));
                }
                // The static posts page is an archive to WordPress, so url_to_postid() skips it.
                if (!$post_id && $posts_page_id && untrailingslashit((string) get_permalink($posts_page_id)) === untrailingslashit($candidate_url)) {
                    $post_id = $posts_page_id;
                }
                if (!$post_id) {
                    return;
                }
                $post = get_post($post_id);
            }
        } elseif (!is_404() && !is_feed() && !is_preview()) {
            if (is_singular()) {
                $post = get_queried_object();
            } elseif (is_front_page()) {
                $index = true;
            } elseif (is_home()) {
                $post = get_queried_object();
            }
        }

        // Visibility filters and conversion always see an anonymous visitor.
        $user_id = get_current_user_id();
        if ($user_id) {
            wp_set_current_user(0);
        }
        $markdown = '';
        $canonical = '';
        try {
            if ($index) {
                $markdown = (new AISEO_Markdown())->render_index();
                $canonical = esc_url_raw(home_url('/'));
            } elseif ($post instanceof WP_Post && self::is_post_publicly_exposable($post)) {
                $converter = new AISEO_Markdown();
                $markdown = (int) $post->ID === $posts_page_id ? $converter->render_index($post) : $converter->render_post($post);
                $canonical = self::canonical_url_for_post($post);
            }
        } finally {
            if ($user_id) {
                wp_set_current_user($user_id);
            }
        }

        if (trim($markdown) === '') {
            $this->send_not_found($method);
        }
        self::prevent_page_cache();
        status_header(200);
        header('X-Content-Type-Options: nosniff');
        header('Content-Type: text/markdown; charset=utf-8');
        header('x-markdown-tokens: ' . AISEO_Markdown::estimate_tokens($markdown));
        header('X-Robots-Tag: noindex');
        $canonical_link = self::format_link_entry($canonical, 'canonical', '');
        if ($canonical_link !== '') {
            header('Link: ' . $canonical_link, false);
        }
        header('Cache-Control: private, no-store');
        if ($method !== 'HEAD') {
            echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown document we assembled.
        }
        exit;
    }

    /**
     * Serve same-URL negotiated Markdown when Accept: text/markdown is explicitly preferred.
     * Always defines cache-bypass constants and sends strict non-cacheable headers so
     * CDNs and page caches never serve Markdown to HTML browsers.
     *
     * @param string $method GET or HEAD.
     */
    private function serve_negotiated_markdown($method) {
        $converter = new AISEO_Markdown();
        $canonical = '';
        if (is_404()) {
            $markdown = $converter->render_not_found();
        } elseif (is_singular()) {
            $post = get_queried_object();
            $markdown = $converter->render_post($post);
            $canonical = self::canonical_url_for_post($post);
        } else {
            $posts_page = is_front_page() ? null : get_queried_object();
            $markdown = $converter->render_index($posts_page);
            $canonical = $posts_page ? self::canonical_url_for_post($posts_page) : esc_url_raw(home_url('/'));
        }
        if (trim($markdown) === '') {
            return;
        }

        self::prevent_page_cache();
        if (!defined('DONOTCACHEOBJECT')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Standard WordPress object cache bypass constant.
            define('DONOTCACHEOBJECT', true);
        }
        status_header(is_404() ? 404 : 200);
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store, no-cache, must-revalidate');
        header('Pragma: no-cache');
        header('X-LiteSpeed-Cache-Control: no-cache');
        header('Content-Type: text/markdown; charset=utf-8');
        header('x-markdown-tokens: ' . AISEO_Markdown::estimate_tokens($markdown));
        header('X-Robots-Tag: noindex');
        $canonical_link = self::format_link_entry($canonical, 'canonical', '');
        if ($canonical_link !== '') {
            header('Link: ' . $canonical_link, false);
        }
        if ($method !== 'HEAD') {
            echo $markdown; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown document we assembled.
        }
        exit;
    }

    /**
     * Send a clean 404 response for non-exposable or missing Markdown twin requests.
     */
    private function send_not_found($method) {
        self::prevent_page_cache();
        status_header(404);
        nocache_headers();
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex');
        if ($method !== 'HEAD') {
            echo 'Not Found';
        }
        exit;
    }

    /**
     * Check whether the current HTML view is eligible for Accept: text/markdown negotiation.
     *
     * @return bool
     */
    private function is_current_request_negotiable_html() {
        if (is_user_logged_in() || is_paged()) {
            return false;
        }
        // Never replace explicit twins, API responses or machine-readable files with a generic 404.
        $path = $this->current_request_path();
        if ($this->is_markdown_path($path) || $this->is_markdown_query()
            || preg_match('~/(?:wp-admin|wp-json|\.well-known)(?:/|$)|\.(?:xml|json|txt|php|ico|css|js)/?$~i', $path)
        ) {
            return false;
        }
        if (is_404()) {
            return true;
        }
        if (is_home() && is_front_page()) {
            return true;
        }
        if (is_singular() || is_home()) {
            $post = get_queried_object();
            return $post instanceof WP_Post && self::is_post_publicly_exposable($post);
        }
        return false;
    }

    /**
     * Extract current request URI path safely.
     *
     * @return string
     */
    private function current_request_path() {
        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        return $this->extract_path($uri);
    }

    /**
     * Extract the path component from a URL or URI string.
     *
     * @param string $url URL or request URI.
     * @return string
     */
    private function extract_path($url) {
        if (!is_string($url) || $url === '') {
            return '';
        }
        $path = wp_parse_url($url, PHP_URL_PATH);
        return is_string($path) ? $path : '';
    }

    /**
     * Whether a path targets a Markdown twin (/*.md or /index.md).
     *
     * @param string $path Request path.
     * @return bool
     */
    private function is_markdown_path($path) {
        return is_string($path) && strlen($path) > 3 && strtolower(substr($path, -3)) === '.md';
    }

    /**
     * Whether a path matches /.well-known/mcp/server-card.json or /.well-known/mcp.json,
     * supporting WordPress subdirectory installations.
     *
     * @param string $path Request path.
     * @return bool
     */
    private function is_mcp_card_path($path) {
        if (!is_string($path) || $path === '') {
            return false;
        }
        $normalized = untrailingslashit($path);
        $targets = array(
            '/.well-known/mcp/server-card.json',
            '/.well-known/mcp.json',
        );
        foreach ($targets as $target) {
            $expected = (string) wp_parse_url(home_url($target), PHP_URL_PATH);
            if ($expected === '') {
                $expected = $target;
            }
            if ($normalized === untrailingslashit($expected)) {
                return true;
            }
        }
        return false;
    }

    /**
     * Return a subdirectory-aware root-relative path for a home URL suffix.
     *
     * @param string $suffix Path suffix starting with '/'.
     * @return string
     */
    private static function relative_home_path($suffix) {
        $path = (string) wp_parse_url(home_url($suffix), PHP_URL_PATH);
        if ($path === '' || substr($path, 0, 1) !== '/') {
            return '/' . ltrim($suffix, '/');
        }
        return $path;
    }

    /**
     * Format a single RFC 8288 Link header entry with strict CRLF/host sanitization.
     *
     * @param string $url  Relative path or same-host absolute URL.
     * @param string $rel  Relation type (never 'sitemap').
     * @param string $type Optional MIME type.
     * @return string
     */
    private static function format_link_entry($url, $rel, $type) {
        $rel = strtolower(trim((string) $rel));
        if ($rel === '' || $rel === 'sitemap') {
            return '';
        }
        $safe_url = self::sanitize_header_url($url);
        if ($safe_url === '') {
            return '';
        }
        $entry = '<' . $safe_url . '>; rel="' . $rel . '"';
        if (is_string($type) && $type !== '') {
            $clean_type = preg_replace('/[^a-z0-9.\/+-]/i', '', $type);
            if (is_string($clean_type) && $clean_type !== '') {
                $entry .= '; type="' . $clean_type . '"';
            }
        }
        return $entry;
    }

    /**
     * Sanitize a URL for safe inclusion inside an HTTP Link header (no CR/LF/control chars,
     * same-host check for absolute URLs, single-leading-slash check for relative paths).
     *
     * @param string $url Raw URL or path.
     * @return string
     */
    private static function sanitize_header_url($url) {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        $url = preg_replace('/[\x00-\x1F\x7F<>]/', '', $url);
        if (!is_string($url) || $url === '') {
            return '';
        }

        // Allow subdirectory-aware single-slash relative paths (reject protocol-relative //).
        if (substr($url, 0, 1) === '/') {
            if (substr($url, 0, 2) === '//') {
                return '';
            }
            return str_replace(' ', '%20', $url);
        }

        $clean = esc_url_raw($url, array('http', 'https'));
        if ($clean === '') {
            return '';
        }
        $clean = preg_replace('/[\x00-\x1F\x7F<>]/', '', $clean);
        if (!is_string($clean) || $clean === '') {
            return '';
        }

        $home_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $url_host = strtolower((string) wp_parse_url($clean, PHP_URL_HOST));
        if ($home_host !== '' && $url_host !== '' && $url_host !== $home_host) {
            return '';
        }

        return $clean;
    }

    /**
     * Sanitize an optional explicit HTTPS URL via esc_url_raw() and wp_http_validate_url().
     *
     * @param mixed $raw Raw URL input.
     * @return string
     */
    private static function sanitize_https_url($raw) {
        $url = is_string($raw) ? trim($raw) : '';
        if ($url === '') {
            return '';
        }
        $url = preg_replace('/[\x00-\x1F\x7F]/', '', $url);
        if (!is_string($url) || $url === '') {
            return '';
        }
        $clean = esc_url_raw($url, array('https'));
        if ($clean === '' || stripos($clean, 'https://') !== 0) {
            return '';
        }
        // This URL is published verbatim. Only permit WordPress's plain permalink query.
        $parts = wp_parse_url($clean);
        if (!is_array($parts) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
            || (isset($parts['query']) && !preg_match('~^rest_route=/[a-z0-9_./-]+$~iD', rawurldecode($parts['query'])))) {
            return '';
        }
        if (!AISEO_Helpers::is_public_http_url($clean)) {
            return '';
        }
        return $clean;
    }

    /**
     * Resolve raw canonical URL for a post.
     *
     * @param WP_Post $post Post object.
     * @return string
     */
    private static function canonical_url_for_post(WP_Post $post) {
        if (class_exists('AISEO_Meta') && method_exists('AISEO_Meta', 'canonical_url_raw')) {
            $raw = (string) AISEO_Meta::canonical_url_raw($post);
            if ($raw !== '') {
                return esc_url_raw($raw);
            }
        }
        $custom = get_post_meta($post->ID, '_aiseo_canonical_url', true);
        if (is_string($custom) && trim($custom) !== '') {
            $sanitized = esc_url_raw(trim($custom));
            if ($sanitized !== '') {
                return $sanitized;
            }
        }
        return esc_url_raw((string) get_permalink($post));
    }

    /**
     * Check whether a post is noindexed, delegating to AISEO_Meta when available.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private static function is_post_noindex($post_id) {
        if (class_exists('AISEO_Meta') && method_exists('AISEO_Meta', 'post_is_noindex')) {
            return AISEO_Meta::post_is_noindex($post_id);
        }
        if (in_array(get_post_meta($post_id, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
            return true;
        }
        return get_post_meta($post_id, '_aiseo_robots_index', true) === 'noindex';
    }
}

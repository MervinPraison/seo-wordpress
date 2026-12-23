<?php
/**
 * AISEO Global Robots Settings
 *
 * Handles global robots meta settings for different page types
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Robots {
    
    /**
     * Option key for robots settings
     */
    const OPTION_KEY = 'aiseo_robots_settings';
    
    /**
     * Default settings
     */
    private $defaults = array(
        // Archive types
        'noindex_categories' => false,
        'noindex_tags' => false,
        'noindex_post_types' => array(),
        'noindex_singular_post_types' => array(),
        'noindex_taxonomies' => array(),
        'noindex_author_archives' => false,
        'noindex_date_archives' => true,
        'noindex_search_results' => true,
        'noindex_paginated' => false,
        
        // NoFollow settings
        'nofollow_categories' => false,
        'nofollow_tags' => false,
        'nofollow_author_archives' => false,
        'nofollow_date_archives' => false,
        'nofollow_external_links' => false,
        'external_links_sponsored' => false,
        'external_links_new_tab' => false,
        'external_links_ugc' => false,
        'external_link_exceptions' => '',
        
        // Other settings
        'noindex_empty_taxonomies' => true,
        'noindex_attachment_pages' => true,
        'attachment_redirect_target' => 'parent',
        'add_noodp' => false,
        'add_noydir' => false,
        'block_ai_crawlers' => false,
        'noindex_out_of_stock' => false,
    );
    
    /**
     * Initialize robots settings
     */
    public function init() {
        // Control the core search-specific rule without removing other directives.
        if (remove_filter('wp_robots', 'wp_robots_noindex_search')) {
            add_filter('wp_robots', array($this, 'filter_core_search_robots'));
        }
        add_filter('wp_robots', array($this, 'filter_wp_robots'), 20);
        add_filter('wp_robots', array($this, 'filter_public_robots'), PHP_INT_MAX);
        add_filter('robots_txt', array($this, 'block_ai_crawlers'), 15, 2);
        add_filter('robots_txt', array($this, 'woocommerce_paths'), 16, 2);
        add_filter('robots_txt', array($this, 'append_content_signal'), 25, 2);
        add_filter('robots_txt', array($this, 'append_extra_rules'), 30, 2);
        add_action('template_redirect', array($this, 'redirect_attachment_page'), 1);
        add_action('pre_get_posts', array($this, 'exclude_noindex_from_feed'));
        
        // Filter external links
        foreach (array('the_content', 'get_the_excerpt', 'comment_text', 'comment_excerpt', 'get_the_author_description',
            'widget_text_content', 'widget_block_content', 'widget_custom_html_content', 'term_description',
            'walker_nav_menu_start_el', 'render_block_core/navigation-link') as $hook) {
            add_filter($hook, array($this, 'filter_external_links'), 99);
        }
    }
    
    /**
     * Get all settings
     *
     * @return array Settings
     */
    public function get_settings() {
        $settings = get_option(self::OPTION_KEY, array());
        return wp_parse_args($settings, $this->defaults);
    }
    
    /**
     * Update settings
     *
     * @param array $settings Settings to update
     * @return bool Success
     */
    public function update_settings($settings) {
        $current = $this->get_settings();
        
        // Sanitize and merge
        foreach ($settings as $key => $value) {
            if (in_array($key, array('noindex_post_types', 'noindex_singular_post_types', 'noindex_taxonomies'), true)) {
                if (is_array($value)) {
                    $current[$key] = array_values(array_intersect(array_keys(self::indexing_choices($key)), array_filter($value, 'is_string')));
                }
            } elseif ($key === 'attachment_redirect_target') {
                $current[$key] = $value === 'file' ? 'file' : 'parent';
            } elseif (array_key_exists($key, $this->defaults)) {
                $current[$key] = $key === 'external_link_exceptions' ? sanitize_textarea_field($value) : (bool) $value;
            }
        }
        
        return update_option(self::OPTION_KEY, $current);
    }
    
    /** Public SEO scopes shown in Search Appearance settings. */
    public static function indexing_choices($setting) {
        if ($setting === 'noindex_post_types' || $setting === 'noindex_singular_post_types') {
            $objects = array_filter(get_post_types(array('public' => true), 'objects'), 'is_post_type_viewable');
            unset($objects['attachment']);
        } else {
            $objects = array_filter(get_taxonomies(array('public' => true, '_builtin' => false), 'objects'), 'is_taxonomy_viewable');
        }
        return wp_list_pluck($objects, 'label');
    }

    /** Whether the administrator suppressed indexing for every item in a scope. */
    public static function scope_is_noindex($setting, $slug) {
        $settings = get_option(self::OPTION_KEY, array());
        $hidden = $settings[$setting] ?? array();
        return is_array($hidden) && in_array($slug, $hidden, true);
    }

    /** Check individual content while preserving separately indexed archive pages. */
    public static function singular_type_is_noindex($slug) {
        return self::scope_is_noindex('noindex_post_types', $slug)
            || self::scope_is_noindex('noindex_singular_post_types', $slug);
    }

    public function filter_public_robots($robots) {
        if (!has_filter('aiseo_robots')) {
            return $robots;
        }
        $filtered = apply_filters('aiseo_robots', $robots, get_queried_object());
        if (is_string($filtered)) {
            $directives = array();
            foreach (explode(',', $filtered) as $directive) {
                $pair = array_map('trim', explode(':', trim($directive), 2));
                $directives[strtolower($pair[0])] = $pair[1] ?? true;
            }
            $filtered = $directives;
        }
        if (!is_array($filtered)) {
            return $robots;
        }
        $result = array();
        foreach ($filtered as $directive => $value) {
            if (is_string($directive) && preg_match('/^[a-z][a-z0-9-]*$/D', $directive)
                && (is_bool($value) || (is_string($value) && preg_match('/^[a-z0-9-]+$/iD', $value)))) {
                $result[$directive] = $value;
            }
        }
        if (!empty($result['noindex'])) {
            unset($result['index']);
        }
        if (!empty($result['nofollow'])) {
            unset($result['follow']);
        }
        return $result;
    }

    /** Apply the core search rule only when search results are set to noindex. */
    public function filter_core_search_robots($robots) {
        if (function_exists('wp_robots_noindex_search') && is_search() && $this->get_settings()['noindex_search_results']) {
            return wp_robots_noindex_search($robots);
        }
        return $robots;
    }

    /**
     * Output robots meta tag
     */
    public function filter_wp_robots($robots) {
        if (is_404()) {
            $robots['noindex'] = true;
            return $robots;
        }
        if (function_exists('is_cart') && (is_cart() || is_checkout() || is_account_page())) {
            $robots['noindex'] = true;
            $robots['nofollow'] = true;
            return $robots;
        }
        if (is_singular() && !is_attachment()) {
            return $robots;
        }
        
        $settings = $this->get_settings();
        $directives = array();
        
        if (is_category() || is_tag() || is_tax()) {
            $term = get_queried_object();
            if ($term instanceof WP_Term && self::scope_is_noindex('noindex_taxonomies', $term->taxonomy)) {
                $directives[] = 'noindex';
            }
            $group = is_category() ? 'categories' : (is_tag() ? 'tags' : '');
            if ($group !== '') {
                foreach (array('noindex', 'nofollow') as $directive) {
                    if ($settings[$directive . '_' . $group]) {
                        $directives[] = $directive;
                    }
                }
            }

            global $wp_query;
            // Use the displayed archive, including taxonomy and language filters.
            if ($settings['noindex_empty_taxonomies'] && $wp_query instanceof WP_Query && !$wp_query->posts) {
                $directives[] = 'noindex';
            }
        }

        if (is_post_type_archive() && !is_search()) {
            $type = get_queried_object();
            if ($type instanceof WP_Post_Type) {
                $archive = (new AISEO_CPT())->get_archive_seo($type->name);
                if ($archive['robots_index'] === 'noindex' || self::scope_is_noindex('noindex_post_types', $type->name)) {
                    $directives[] = 'noindex';
                }
                if ($archive['robots_follow'] === 'nofollow') {
                    $directives[] = 'nofollow';
                }
            }
        }

        if (is_author()) {
            if ($settings['noindex_author_archives']) {
                $directives[] = 'noindex';
            }
            $author = get_queried_object();
            if ($author instanceof WP_User) {
                $author_noindex = get_user_meta($author->ID, '_aiseo_noindex', true);
                if (in_array($author_noindex, array(true, 1, '1'), true)) {
                    $directives[] = 'noindex';
                }
            }
            if ($settings['nofollow_author_archives']) {
                $directives[] = 'nofollow';
            }
        }
        
        if (is_date()) {
            if ($settings['noindex_date_archives']) {
                $directives[] = 'noindex';
            }
            if ($settings['nofollow_date_archives']) {
                $directives[] = 'nofollow';
            }
        }
        
        if (is_search() && $settings['noindex_search_results']) {
            $directives[] = 'noindex';
        }
        
        if (is_attachment()) {
            if ($settings['noindex_attachment_pages']) {
                $directives[] = 'noindex';
            }
        }
        
        if (is_paged() && $settings['noindex_paginated']) {
            $directives[] = 'noindex';
        }

        if (function_exists('is_shop') && (is_shop() || is_product_taxonomy())) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Public WooCommerce catalog filter query parameters.
            if (isset($_GET['orderby']) || isset($_GET['min_price']) || isset($_GET['max_price']) || isset($_GET['filtering'])) {
                $directives[] = 'noindex';
            }
        }
        
        if ($settings['add_noodp']) {
            $directives[] = 'noodp';
        }
        if ($settings['add_noydir']) {
            $directives[] = 'noydir';
        }
        
        foreach (array_unique($directives) as $directive) {
            $robots[$directive] = true;
            if ($directive === 'noindex') {
                unset($robots['index']);
            }
            if ($directive === 'nofollow') {
                unset($robots['follow']);
            }
        }
        
        return $robots;
    }

    /**
     * Legacy default training AI crawlers (used only before an admin explicitly saves the list).
     *
     * @return string[]
     */
    private function get_legacy_ai_crawlers() {
        return array(
            'GPTBot',
            'ChatGPT-User',
            'Google-Extended',
            'Google-CloudVertexBot',
            'ClaudeBot',
            'anthropic-ai',
            'CCBot',
            'Bytespider',
            'PerplexityBot',
            'Applebot-Extended',
            'meta-externalagent',
            'FacebookBot',
            'cohere-ai',
            'Diffbot',
            'Amazonbot',
        );
    }

    /**
     * Known AI crawlers with human-readable labels distinguishing Training vs Search/User bots.
     *
     * @return array<string, string>
     */
    public function get_known_ai_crawler_labels() {
        return array(
            // AI training crawlers
            'GPTBot'                => __('GPTBot (OpenAI — Training)', 'seo-wordpress'),
            'Google-Extended'       => __('Google-Extended (Google — training and grounding outside Search)', 'seo-wordpress'),
            'Google-CloudVertexBot' => __('Google-CloudVertexBot (Google Cloud — Training)', 'seo-wordpress'),
            'ClaudeBot'             => __('ClaudeBot (Anthropic — Training)', 'seo-wordpress'),
            'anthropic-ai'          => __('anthropic-ai (Anthropic — Training)', 'seo-wordpress'),
            'CCBot'                 => __('CCBot (Common Crawl — Training)', 'seo-wordpress'),
            'Bytespider'            => __('Bytespider (ByteDance — Training)', 'seo-wordpress'),
            'Applebot-Extended'     => __('Applebot-Extended (Apple — Training)', 'seo-wordpress'),
            'meta-externalagent'    => __('meta-externalagent (Meta — Training)', 'seo-wordpress'),
            'FacebookBot'           => __('FacebookBot (Meta — Training)', 'seo-wordpress'),
            'cohere-ai'             => __('cohere-ai (Cohere — Training)', 'seo-wordpress'),
            'Diffbot'               => __('Diffbot (Diffbot — Training)', 'seo-wordpress'),
            'Amazonbot'             => __('Amazonbot (Amazon — Training)', 'seo-wordpress'),
            'AI2Bot'                => __('AI2Bot (AllenAI — Training)', 'seo-wordpress'),
            // AI search & live user-fetch bots
            'OAI-SearchBot'         => __('OAI-SearchBot (OpenAI — Search)', 'seo-wordpress'),
            'ChatGPT-User'          => __('ChatGPT-User (OpenAI — User Fetch)', 'seo-wordpress'),
            'Claude-SearchBot'      => __('Claude-SearchBot (Anthropic — Search)', 'seo-wordpress'),
            'Claude-User'           => __('Claude-User (Anthropic — User Fetch)', 'seo-wordpress'),
            'PerplexityBot'         => __('PerplexityBot (Perplexity — Search)', 'seo-wordpress'),
            'Perplexity-User'       => __('Perplexity-User (Perplexity — User Fetch)', 'seo-wordpress'),
            'DuckAssistBot'         => __('DuckAssistBot (DuckDuckGo — Search/Assist)', 'seo-wordpress'),
            'Meta-ExternalFetcher'  => __('Meta-ExternalFetcher (Meta — User Fetch)', 'seo-wordpress'),
            'MistralAI-User'        => __('MistralAI-User (Mistral — User Fetch)', 'seo-wordpress'),
        );
    }

    /**
     * Known AI crawlers grouped by Training vs Search/User category for Settings UI.
     *
     * @return array<string, array<string, string>>
     */
    public function get_known_ai_crawlers_by_category() {
        $labels = $this->get_known_ai_crawler_labels();
        $search_tokens = array(
            'OAI-SearchBot',
            'ChatGPT-User',
            'Claude-SearchBot',
            'Claude-User',
            'PerplexityBot',
            'Perplexity-User',
            'DuckAssistBot',
            'Meta-ExternalFetcher',
            'MistralAI-User',
        );
        $grouped = array(
            'training' => array(),
            'search'   => array(),
        );
        foreach ($labels as $token => $label) {
            if (in_array($token, $search_tokens, true)) {
                $grouped['search'][$token] = $label;
            } else {
                $grouped['training'][$token] = $label;
            }
        }
        return $grouped;
    }

    /**
     * Known AI crawler user-agent tokens (Training + Search/User bots).
     *
     * @return string[]
     */
    public function get_known_ai_crawlers() {
        return array_keys($this->get_known_ai_crawler_labels());
    }

    /**
     * Agents selected in Settings.
     * Honors an explicitly saved empty list (`aiseo_blocked_ai_agents_set === '1'`).
     *
     * @return string[]
     */
    public function get_blocked_ai_crawlers() {
        $known = $this->get_known_ai_crawlers();
        $explicitly_set = get_option('aiseo_blocked_ai_agents_set', '') === '1';
        $saved = get_option('aiseo_blocked_ai_agents', null);

        if ($explicitly_set) {
            if (!is_array($saved) || !$saved) {
                return array();
            }
            return array_values(array_intersect($saved, $known));
        }

        if (!is_array($saved) || !$saved) {
            return $this->get_legacy_ai_crawlers();
        }
        return array_values(array_intersect($saved, $known));
    }

    /**
     * Persist selected AI crawler blocks, storing an explicit-set marker so unchecking all
     * bots does not revert to the legacy default list.
     *
     * @param string[] $agents Posted agent names.
     */
    public function save_blocked_ai_crawlers($agents) {
        if (!is_array($agents)) {
            $agents = array();
        }
        $agents = array_values(array_intersect($agents, $this->get_known_ai_crawlers()));
        update_option('aiseo_blocked_ai_agents_set', '1');
        update_option('aiseo_blocked_ai_agents', $agents);
    }

    /**
     * Optionally refuse selected AI crawlers in robots.txt when the site is public.
     *
     * @param string $output Existing robots.txt body.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function block_ai_crawlers($output, $public) {
        if (!$public) {
            return $output;
        }
        $settings = $this->get_settings();
        if (empty($settings['block_ai_crawlers'])) {
            return $output;
        }
        $agents = $this->get_blocked_ai_crawlers();
        if (!$agents) {
            return $output;
        }
        $block = "\n# AI crawlers (Praison AI SEO)\n";
        foreach ($agents as $agent) {
            $block .= 'User-agent: ' . $agent . "\nDisallow: /\n\n";
        }
        return rtrim((string) $output) . "\n" . $block;
    }

    /**
     * Append opt-in Content-Signal directive to robots.txt when the site is public.
     *
     * @param string $output Existing robots.txt body.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function append_content_signal($output, $public) {
        if (!$public || !class_exists('AISEO_Agent_Discovery')) {
            return $output;
        }
        $settings = AISEO_Agent_Discovery::get_settings();
        if (empty($settings['content_signal']) || $settings['content_signal'] !== '1') {
            return $output;
        }

        $map = array(
            'signal_search'   => 'search',
            'signal_ai_input' => 'ai-input',
            'signal_ai_train' => 'ai-train',
        );
        $signals = array();
        foreach ($map as $option_key => $directive_key) {
            $val = isset($settings[$option_key]) ? strtolower(trim((string) $settings[$option_key])) : '';
            if ($val === 'yes' || $val === 'no') {
                $signals[] = $directive_key . '=' . $val;
            }
        }
        if (!$signals) {
            return $output;
        }

        $block = "\n# Content Signals (Praison AI SEO)\nUser-agent: *\nContent-Signal: " . implode(', ', $signals) . "\n";
        return rtrim((string) $output) . "\n" . $block;
    }

    /**
     * Keep WooCommerce cart, checkout, and account URLs out of crawlers.
     *
     * @param string $output Existing robots.txt body.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function woocommerce_paths($output, $public) {
        if (!$public || !function_exists('wc_get_page_id')) {
            return $output;
        }
        $paths = array();
        foreach (array('cart', 'checkout', 'myaccount') as $page) {
            $page_id = (int) wc_get_page_id($page);
            if ($page_id < 1) {
                continue;
            }
            $permalink = get_permalink($page_id);
            $path = is_string($permalink) ? wp_parse_url($permalink, PHP_URL_PATH) : '';
            if (!is_string($path) || $path === '' || $path === '/') {
                continue;
            }
            $paths[] = untrailingslashit($path) . '/';
        }
        $paths = array_unique($paths);
        if (!$paths) {
            return $output;
        }
        $block = "\n# WooCommerce (Praison AI SEO)\nUser-agent: *\n";
        foreach ($paths as $path) {
            $block .= 'Disallow: ' . $path . "\n";
        }
        return rtrim((string) $output) . "\n" . $block;
    }

    /**
     * Extra robots.txt lines from Settings, like Yoast and Rank Math.
     *
     * @param string $output Existing body.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function append_extra_rules($output, $public) {
        if (!$public) {
            return $output;
        }
        $extra = $this->get_extra_rules();
        if ($extra === '') {
            return $output;
        }
        return rtrim((string) $output) . "\n\n# Extra rules (Praison AI SEO)\n" . $extra . "\n";
    }

    /**
     * @return string
     */
    public function get_extra_rules() {
        $extra = get_option('aiseo_robots_extra', '');
        return is_string($extra) ? $this->sanitize_extra_rules($extra) : '';
    }

    /**
     * @param string $raw Posted or stored rules.
     * @return string
     */
    public function sanitize_extra_rules($raw) {
        $raw = sanitize_textarea_field($raw);
        $raw = str_replace(array('<?', "\0"), '', $raw);
        $lines = preg_split('/\r\n|\r|\n/', $raw);
        $kept = array();
        foreach ($lines as $line) {
            $line = trim($line);
            if ($line === '') {
                $kept[] = '';
                continue;
            }
            if ($line[0] === '#') {
                $kept[] = $line;
                continue;
            }
            if (!preg_match('/^(User-agent|Disallow|Allow|Crawl-delay|Sitemap|Host|Content-Signal)\s*:/i', $line)) {
                continue;
            }
            $kept[] = $line;
            if (count($kept) >= 80) {
                break;
            }
        }
        return trim(implode("\n", $kept));
    }

    /**
     * Send attachment pages to the parent post, or to the file when there is no parent.
     */
    public function redirect_attachment_page() {
        if (!is_attachment() || is_feed() || is_preview()) {
            return;
        }
        $settings = $this->get_settings();
        if (empty($settings['noindex_attachment_pages'])) {
            return;
        }
        $attachment_id = get_queried_object_id();
        if (!$attachment_id) {
            return;
        }
        $parent_id = $settings['attachment_redirect_target'] === 'file' ? 0 : wp_get_post_parent_id($attachment_id);
        $parent = $parent_id ? get_post($parent_id) : null;
        $target = $parent && $parent->post_status === 'publish' && $parent->post_password === '' && is_post_type_viewable($parent->post_type)
            ? get_permalink($parent) : wp_get_attachment_url($attachment_id);
        if (!is_string($target) || wp_validate_redirect($target, '') === '') {
            return;
        }
        if (wp_safe_redirect($target, 301)) {
            exit;
        }
    }

    /**
     * Keep noindex posts out of the RSS and Atom feeds.
     *
     * @param WP_Query $query Query.
     */
    public function exclude_noindex_from_feed($query) {
        if (!$query instanceof WP_Query || is_admin() || !$query->is_main_query() || !$query->is_feed() || $query->is_comment_feed()) {
            return;
        }
        $meta_query = $query->get('meta_query');
        if (!is_array($meta_query)) {
            $meta_query = array();
        }
        $visibility = array(
            'relation' => 'OR',
            array(
                'key' => '_aiseo_noindex',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key' => '_aiseo_noindex',
                'value' => array('1', 'true'),
                'compare' => 'NOT IN',
            ),
        );
        $combined = array('relation' => 'AND', $visibility, array(
            'relation' => 'OR',
            array('key' => '_aiseo_robots_index', 'compare' => 'NOT EXISTS'),
            array('key' => '_aiseo_robots_index', 'value' => 'noindex', 'compare' => '!='),
        ));
        if ($meta_query) {
            $combined[] = $meta_query;
        }
        $query->set('meta_query', $combined);
        $query->set('has_password', false);
        if (taxonomy_exists('product_visibility')) {
            $visibility = array('exclude-from-catalog');
            if ($this->get_settings()['noindex_out_of_stock']) {
                $visibility[] = 'outofstock';
            }
            $filters = array(array('taxonomy' => 'product_visibility', 'field' => 'name', 'terms' => $visibility, 'operator' => 'NOT IN'));
            if ($query->get('tax_query')) {
                $filters[] = $query->get('tax_query');
            }
            $query->set('tax_query', $filters);
        }
        if (function_exists('wc_get_page_id')) {
            $utility = array_filter(array_map('wc_get_page_id', array('cart', 'checkout', 'myaccount')), static function ($id) { return $id > 0; });
            $query->set('post__not_in', array_merge((array) $query->get('post__not_in'), $utility));
        }

    }

    /**
     * Filter external links to add nofollow
     *
     * @param string $content Content
     * @return string Modified content
     */
    public function filter_external_links($content) {
        if (!is_string($content) || $content === '') {
            return $content;
        }
        $settings = $this->get_settings();
        $add = array();
        if ($settings['nofollow_external_links']) {
            $add[] = 'nofollow';
        }
        if ($settings['external_links_sponsored']) {
            $add[] = 'sponsored';
        }
        if ($settings['external_links_ugc'] && in_array(current_filter(), array('comment_text', 'comment_excerpt'), true)) {
            $add[] = 'ugc';
        }
        $new_tab = !empty($settings['external_links_new_tab']);
        if (!$add && !$new_tab) {
            return $content;
        }
        $add[] = 'noopener';
        $internal = preg_split('/[\s,]+/', strtolower($settings['external_link_exceptions']), -1, PREG_SPLIT_NO_EMPTY);
        $internal[] = preg_replace('/^www\./i', '', (string) wp_parse_url(home_url('/'), PHP_URL_HOST));

        if (class_exists('WP_HTML_Tag_Processor')) {
            $tags = new WP_HTML_Tag_Processor($content);
            while ($tags->next_tag('A')) {
                if (!$this->external_host($tags->get_attribute('href'), $internal)) {
                    continue;
                }
                $tags->set_attribute('rel', $this->link_rel($tags->get_attribute('rel'), $add));
                if ($new_tab && $tags->get_attribute('target') === null) {
                    $tags->set_attribute('target', '_blank');
                }
            }
            return $tags->get_updated_html();
        }

        // WordPress 5.4–6.1 predates the HTML tag processor.
        $parts = wp_html_split($content);
        foreach ($parts as &$tag) {
            if (!preg_match('/^<a\s+(.*)>$/is', $tag, $match)) {
                continue;
            }
            $attrs = wp_kses_hair($match[1], wp_allowed_protocols());
            if (!$this->external_host(html_entity_decode($attrs['href']['value'] ?? '', ENT_QUOTES, 'UTF-8'), $internal)) {
                continue;
            }
            $rel = $this->link_rel($attrs['rel']['value'] ?? '', $add);
            $attrs['rel']['whole'] = 'rel="' . esc_attr($rel) . '"';
            if ($new_tab && !isset($attrs['target'])) {
                $attrs['target']['whole'] = 'target="_blank"';
            }
            $tag = '<a ' . implode(' ', wp_list_pluck($attrs, 'whole')) . '>';
        }
        return implode('', $parts);
    }

    private function link_rel($existing, $add) {
        $tokens = is_string($existing) ? preg_split('/\s+/', trim($existing), -1, PREG_SPLIT_NO_EMPTY) : array();
        return implode(' ', array_merge($tokens, array_diff($add, array_map('strtolower', $tokens))));
    }

    private function external_host($url, $internal) {
        if (!is_string($url) || !preg_match('#^(?:https?:)?//#i', $url)) {
            return false;
        }
        $host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        foreach ($internal as $domain) {
            $domain = strtolower(trim($domain, '.'));
            if ($domain !== '' && ($host === $domain || substr($host, -strlen('.' . $domain)) === '.' . $domain)) {
                return false;
            }
        }
        return $host !== '';
    }
}

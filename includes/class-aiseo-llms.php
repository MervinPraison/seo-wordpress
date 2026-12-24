<?php
/**
 * llms.txt and llms-full.txt for AI agents and crawlers.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Llms {

    /**
     * Transient keys for cached llms documents.
     */
    const CACHE_KEY_SHORT = 'aiseo_llms_doc_v5';
    const CACHE_KEY_FULL = 'aiseo_llms_full_doc_v5';
    const CACHE_GENERATION_OPTION = 'aiseo_llms_cache_generation';

    /**
     * Register the front-end endpoints, robots.txt pointer, and cache invalidation hooks.
     */
    public function init() {
        add_action('template_redirect', array($this, 'maybe_serve'), 0);
        add_filter('robots_txt', array($this, 'robots_pointer'), 20, 2);

        add_action('deleted_post', array(__CLASS__, 'clear_cache'));
        add_action('trashed_post', array(__CLASS__, 'clear_cache'));
        add_action('untrashed_post', array(__CLASS__, 'clear_cache'));
        $options = array(
            'aiseo_agent_settings', 'aiseo_llms_extra', 'aiseo_llms_types', 'aiseo_llms_limit',
            'aiseo_enable_llms', 'aiseo_enable_llms_full', 'aiseo_enable_schema_aggregation',
            'aiseo_sitemap_post_types', 'wp_page_for_privacy_policy', 'show_on_front', 'page_on_front', 'page_for_posts',
        );
        foreach (array('add_option_', 'update_option_', 'delete_option_') as $hook) {
            foreach ($options as $option) {
                add_action($hook . $option, array(__CLASS__, 'clear_cache'));
            }
        }
    }

    /**
     * Invalidate cached llms.txt and llms-full.txt transients.
     */
    public static function clear_cache() {
        // Advance the shared generation so other home URLs and locales on this database expire too.
        update_option(self::CACHE_GENERATION_OPTION, wp_generate_uuid4(), false);
        delete_transient(self::cache_key(false));
        delete_transient(self::cache_key(true));
        delete_transient(self::CACHE_KEY_SHORT);
        delete_transient(self::CACHE_KEY_FULL);
    }

    /** Scope each projection to WordPress's site URL (including a subdirectory) and locale. */
    public static function cache_key($full) {
        $prefix = $full ? self::CACHE_KEY_FULL : self::CACHE_KEY_SHORT;
        return $prefix . '_' . substr(hash('sha256', home_url('/') . '|' . get_locale()), 0, 24);
    }

    /**
     * Whether /llms.txt is enabled.
     *
     * @return bool
     */
    public function is_enabled() {
        return self::enabled();
    }

    /** Read the publication setting consistently on front-end and settings screens. */
    public static function enabled() {
        $enabled = get_option('aiseo_enable_llms', null);
        if ($enabled === null) {
            // Preserve the original default for sites installed before this option existed.
            return (bool) get_option('aiseo_version', false);
        }
        return !in_array($enabled, array(false, 0, '0', ''), true);
    }

    /**
     * Optional longer Markdown file for assistants that want full excerpts.
     *
     * @return bool
     */
    public function full_is_enabled() {
        return $this->is_enabled() && !in_array(get_option('aiseo_enable_llms_full', '0'), array(false, 0, '0', ''), true);
    }

    /**
     * Append llms.txt pointer comments to robots.txt when the site is public.
     *
     * @param string $output Existing robots.txt body.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function robots_pointer($output, $public) {
        if (!$public || !$this->is_enabled()) {
            return $output;
        }
        $output = rtrim($output) . "\n\n# llms.txt: " . esc_url_raw(home_url('/llms.txt')) . "\n";
        if ($this->full_is_enabled()) {
            $output .= '# llms-full.txt: ' . esc_url_raw(home_url('/llms-full.txt')) . "\n";
        }
        return $output;
    }

    /**
     * Serve /llms.txt or /llms-full.txt.
     */
    public function maybe_serve() {
        $is_full = $this->is_request('/llms-full.txt');
        $is_short = !$is_full && $this->is_request('/llms.txt');
        if (!$is_full && !$is_short) {
            return;
        }
        if ((string) get_option('blog_public', '1') === '0') {
            return;
        }
        if ($is_full && !$this->full_is_enabled()) {
            return;
        }
        if ($is_short && !$this->is_enabled()) {
            return;
        }

        AISEO_Agent_Discovery::prevent_page_cache();
        $body = $is_full ? $this->document_full() : $this->document();
        status_header(200);
        header('Content-Type: text/markdown; charset=utf-8');
        header('X-Robots-Tag: noindex');
        header('x-markdown-tokens: ' . AISEO_Markdown::estimate_tokens($body));
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        echo $body; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Markdown document we assembled.
        exit;
    }

    /**
     * Match a virtual endpoint path against the current request, supporting subdirectory installs.
     *
     * @param string $path Request path to match (e.g. '/llms.txt').
     * @return bool
     */
    private function is_request($path) {
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $current = (string) wp_parse_url($requested, PHP_URL_PATH);
        $expected = (string) wp_parse_url(home_url($path), PHP_URL_PATH);
        if ($expected === '') {
            $expected = $path;
        }
        return untrailingslashit($current) === untrailingslashit($expected);
    }

    /**
     * Check whether a post is publicly exposable using shared Agent Discovery guardrails.
     *
     * @param WP_Post $post Post object.
     * @return bool
     */
    private function is_post_exposable($post) {
        if (class_exists('AISEO_Agent_Discovery')) {
            return AISEO_Agent_Discovery::is_post_publicly_exposable($post);
        }
        if (!$post instanceof WP_Post || $post->post_status !== 'publish' || $post->post_password !== '') {
            return false;
        }
        if (class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post->ID)) {
            return false;
        }
        if (in_array(get_post_meta($post->ID, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
            return false;
        }
        if (in_array(get_post_meta($post->ID, '_aiseo_exclude_sitemap', true), array(true, 1, '1'), true)
            || in_array(get_post_meta($post->ID, '_aiseo_nosnippet', true), array(true, 1, '1'), true)) {
            return false;
        }
        return true;
    }

    /**
     * Public, viewable post types included in llms.txt.
     *
     * @return string[]
     */
    public function included_post_types() {
        $all = get_post_types(array('public' => true), 'names');
        unset($all['attachment']);
        $all = array_values(array_filter($all, 'is_post_type_viewable'));
        $saved = get_option('aiseo_llms_types', null);
        if (!is_array($saved)) {
            $saved = get_option('aiseo_sitemap_post_types', null);
        }
        if (!is_array($saved)) {
            return $all;
        }
        return array_values(array_intersect($saved, $all));
    }

    /**
     * Max items per post type, 1–500.
     *
     * @return int
     */
    public function item_limit() {
        $limit = absint(get_option('aiseo_llms_limit', 100));
        if ($limit < 1) {
            $limit = 100;
        }
        if ($limit > 500) {
            $limit = 500;
        }
        return $limit;
    }

    /**
     * Markdown document of the site's public posts and pages.
     * Cached for one hour on sites with static visibility rules.
     *
     * @return string
     */
    public function document() {
        return $this->public_document(false);
    }

    /** Never populate a shared transient with the access rights of its first reader. */
    private function public_document($full) {
        $user_id = get_current_user_id();
        if ($user_id) {
            wp_set_current_user(0);
        }
        try {
            if ((string) get_option('blog_public', '1') === '0') {
                return '';
            }
            if (class_exists('AISEO_Agent_Discovery') && AISEO_Agent_Discovery::has_unmapped_membership_rules()
                && !has_filter('aiseo_agent_membership_allows_public_post')) {
                return $full ? $this->full_document(array(), array()) : $this->build_short_document(array(), array());
            }
            // Membership and site-specific rules can change without a post save.
            $cacheable = class_exists('AISEO_Agent_Discovery') && !AISEO_Agent_Discovery::has_dynamic_visibility()
                && !has_filter('aiseo_public_skills_enabled') && !has_filter('privacy_policy_url');
            if ($cacheable) {
                $key = self::cache_key($full);
                $generation = get_option(self::CACHE_GENERATION_OPTION, '');
                $cached = get_transient($key);
                if (is_array($cached) && ($cached['generation'] ?? null) === $generation
                    && is_string($cached['body'] ?? null) && $cached['body'] !== '') {
                    return $cached['body'];
                }
            }
            $objects = get_post_types(array('public' => true), 'objects');
            $posts = $this->query_exposable_posts($objects);
            $doc = $full ? $this->full_document($posts, $objects) : $this->build_short_document($posts, $objects);
            if ($cacheable) {
                set_transient($key, array('generation' => $generation, 'body' => $doc), HOUR_IN_SECONDS);
            }
            return $doc;
        } finally {
            if ($user_id) {
                wp_set_current_user($user_id);
            }
        }
    }

    /**
     * Longer Markdown file with clean Markdown excerpts (single query pass per CPT).
     * Cached for one hour on sites with static visibility rules.
     *
     * @return string
     */
    public function document_full() {
        return $this->public_document(true);
    }

    private function full_document(array $posts_by_type, array $objects) {
        $summaries = array();
        $converter = new AISEO_Markdown();
        $agent_settings = class_exists('AISEO_Agent_Discovery')
            ? AISEO_Agent_Discovery::get_settings()
            : array('markdown_twins' => '0');
        $use_md_links = isset($agent_settings['markdown_twins']) && $agent_settings['markdown_twins'] === '1';

        $lines = array('', '', '---', '', '# Full excerpts', '');

        foreach ($posts_by_type as $post_type => $posts) {
            if (!$posts || !isset($objects[$post_type])) {
                continue;
            }
            $items = array();
            foreach ($posts as $post) {
                $title = $this->clean_title($post->post_title);
                if ($title === '') {
                    continue;
                }
                $url = $this->post_link_url($post, $use_md_links);
                if ($url === '') {
                    continue;
                }
                $body_md = $converter->post_body_to_markdown($post);
                $summaries[$post->ID] = $converter->public_summary($post, $body_md);
                $excerpt = $this->trim_markdown_excerpt($body_md, 120);
                $block = '### [' . $title . '](' . $url . ')';
                if ($excerpt !== '') {
                    $block .= "\n\n" . $excerpt;
                }
                $items[] = $block;
            }
            if ($items) {
                $lines[] = '## ' . $this->clean_line($objects[$post_type]->labels->name);
                $lines[] = '';
                $lines[] = implode("\n\n", $items);
                $lines[] = '';
            }
        }

        $short_doc = $this->build_short_document($posts_by_type, $objects, $summaries);
        return $short_doc . rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * Query exposable posts once per included post type with lean WP_Query flags.
     *
     * @param array<string, WP_Post_Type> $objects Public post type objects.
     * @return array<string, WP_Post[]>
     */
    private function query_exposable_posts(array $objects) {
        $result = array();
        $limit = $this->item_limit();

        foreach ($this->included_post_types() as $post_type) {
            if (!isset($objects[$post_type])) {
                continue;
            }
            $filtered = array();
            $batch_size = max(50, $limit);
            // Restriction plugins can hide candidates after the query. Look past recent excluded posts
            // without allowing an anonymous request to scan every post of a large site.
            for ($page = 1; $page <= 5; $page++) {
                $posts = get_posts(array(
                    'post_type'              => $post_type,
                    'post_status'            => 'publish',
                    'posts_per_page'         => $batch_size,
                    'paged'                  => $page,
                    'orderby'                => array('modified' => 'DESC', 'ID' => 'DESC'),
                    'has_password'           => false,
                    'suppress_filters'       => false,
                    'no_found_rows'          => true,
                    'update_post_term_cache' => false,
                ));
                foreach ($posts as $post) {
                    if ($post instanceof WP_Post && $this->is_post_exposable($post)) {
                        $filtered[] = $post;
                        if (count($filtered) >= $limit) {
                            break 2;
                        }
                    }
                }
                if (count($posts) < $batch_size) {
                    break;
                }
            }
            if ($filtered) {
                $result[$post_type] = $filtered;
            }
        }

        return $result;
    }

    /**
     * Assemble the short /llms.txt Markdown document from pre-queried posts.
     *
     * @param array<string, WP_Post[]>    $posts_by_type Exposable posts grouped by post type.
     * @param array<string, WP_Post_Type> $objects       Public post type objects.
     * @param array<int, string>          $summaries     Already-rendered summaries for full indexes.
     * @return string
     */
    private function build_short_document(array $posts_by_type, array $objects, array $summaries = array()) {
        $converter = new AISEO_Markdown();
        $site_name = $this->clean_line((string) get_bloginfo('name'));
        $lines = array('# ' . $site_name);
        $tagline = $this->clean_line((string) get_bloginfo('description'));
        if ($tagline !== '') {
            $lines[] = '> ' . $tagline;
        }
        $lines[] = '';

        $extra = get_option('aiseo_llms_extra', '');
        if (is_string($extra) && trim($extra) !== '') {
            $lines[] = trim($extra);
            $lines[] = '';
        }

        $agent_settings = class_exists('AISEO_Agent_Discovery')
            ? AISEO_Agent_Discovery::get_settings()
            : array('markdown_twins' => '0', 'mcp_server_card' => '0', 'mcp_endpoint_url' => '');
        $use_md_links = isset($agent_settings['markdown_twins']) && $agent_settings['markdown_twins'] === '1';

        if (!is_string($extra) || !preg_match('/^#{1,6}\s+when to use\b/im', $extra)) {
            $lines[] = '## When to use this site';
            $lines[] = '';
            $lines[] = '- [Public content](' . esc_url_raw(home_url('/')) . '): Use this index to find relevant articles, then open the linked page to verify details before citing it.';
            if (($agent_settings['accept_markdown'] ?? '0') === '1') {
                $lines[] = '- [Markdown homepage](' . esc_url_raw(home_url('/')) . '): Request Accept: text/markdown for a text version of the homepage or a listed article.';
            }
            $lines[] = '';
        }

        $references = $this->machine_readable_references($agent_settings);
        if ($references) {
            $lines[] = '## Machine-Readable References';
            $lines[] = '';
            $lines = array_merge($lines, $references);
            $lines[] = '';
        }

        foreach ($posts_by_type as $post_type => $posts) {
            if (!$posts || !isset($objects[$post_type])) {
                continue;
            }
            $heading = $this->clean_line($objects[$post_type]->labels->name);
            $items = array();
            foreach ($posts as $post) {
                $title = $this->clean_title($post->post_title);
                if ($title === '') {
                    continue;
                }
                $url = $this->post_link_url($post, $use_md_links);
                if ($url === '') {
                    continue;
                }
                $summary = $this->clean_line($summaries[$post->ID] ?? $converter->public_summary($post));
                $line = '- [' . $title . '](' . $url . ')';
                if ($summary !== '') {
                    $line .= ': ' . $summary;
                }
                $items[] = $line;
            }
            if ($items) {
                $lines[] = '## ' . $heading;
                $lines[] = '';
                $lines = array_merge($lines, $items);
                $lines[] = '';
            }
        }

        return rtrim(implode("\n", $lines)) . "\n";
    }

    /**
     * Build the optional Machine-Readable References list for enabled endpoints.
     *
     * @param array<string, string> $agent_settings Agent discovery settings.
     * @return string[]
     */
    private function machine_readable_references(array $agent_settings) {
        $refs = array();

        // Respect the owner's chosen page, its visibility rules and index exclusions.
        $policy_id = absint(get_option('wp_page_for_privacy_policy', 0));
        if ($policy_id && in_array('page', $this->included_post_types(), true)) {
            $policy = get_post($policy_id);
            if ($policy instanceof WP_Post && $policy->post_type === 'page' && $this->is_post_exposable($policy)) {
                $url = get_privacy_policy_url();
                if (is_string($url) && $url !== '' && $url === get_permalink($policy)) {
                    $refs[] = '- [Privacy policy](' . esc_url_raw($url) . ')';
                }
            }
        }

        if (($agent_settings['public_api'] ?? '0') === '1' && AISEO_Public_API::enabled()) {
            $refs[] = '- [Public API documentation](' . esc_url_raw(home_url(AISEO_Public_API::DOCS)) . '): Read site resources and recent posts without a key.';
            $refs[] = '- [OpenAPI specification](' . esc_url_raw(home_url(AISEO_Public_API::SPEC)) . '): Inspect operations, parameters and responses.';
            if (class_exists('AISEO_Public_Skills') && AISEO_Public_Skills::enabled()) {
                $refs[] = '- [Agent skills](' . esc_url_raw(home_url(AISEO_Public_Skills::INDEX_PATH)) . '): Find instructions for reading public posts.';
            }
            $refs[] = '- [MCP server](' . esc_url_raw(home_url(AISEO_Public_API::MCP)) . '): Use Streamable HTTP to list public resources or recent posts.';
        }

        if ($this->full_is_enabled()) {
            $refs[] = '- [Full Site Excerpts](' . esc_url_raw(home_url('/llms-full.txt')) . '): Extended Markdown excerpts for public posts and pages';
        }

        if (isset($agent_settings['markdown_twins']) && $agent_settings['markdown_twins'] === '1') {
            $front_id = get_option('show_on_front') === 'page' ? absint(get_option('page_on_front')) : 0;
            if (!$front_id || $this->is_post_exposable(get_post($front_id))) {
                $refs[] = '- [Markdown Index](' . esc_url_raw(home_url('/index.md')) . '): Machine-readable Markdown representation of the homepage';
            }
        }

        if (
            isset($agent_settings['mcp_server_card'])
            && $agent_settings['mcp_server_card'] === '1'
            && class_exists('AISEO_Agent_Discovery')
            && AISEO_Agent_Discovery::active_mcp_endpoint($agent_settings) !== ''
        ) {
            $refs[] = '- [MCP Server Card](' . esc_url_raw(home_url('/.well-known/mcp/server-card.json')) . '): Model Context Protocol server discovery metadata';
        }

        $schema_on = !in_array(get_option('aiseo_enable_schema', '1'), array(false, 0, '0', ''), true);
        $agg_on = !in_array(get_option('aiseo_enable_schema_aggregation', '0'), array(false, 0, '0', ''), true);
        if ($schema_on && $agg_on) {
            $refs[] = '- [Aggregated Schema JSON-LD](' . esc_url_raw(home_url('/aiseo-schema.json')) . '): Site-wide structured data graph';
        }

        return $refs;
    }

    /**
     * Resolve the URL to link for a post (Markdown twin when enabled, else canonical permalink).
     *
     * @param WP_Post $post         Post object.
     * @param bool    $use_md_links Whether Markdown twins are enabled.
     * @return string
     */
    private function post_link_url(WP_Post $post, $use_md_links) {
        if ($use_md_links && class_exists('AISEO_Agent_Discovery')) {
            $md_url = AISEO_Agent_Discovery::markdown_url_for_post($post);
            if ($md_url !== '') {
                return $md_url;
            }
        }
        return esc_url_raw((string) get_permalink($post));
    }

    /**
     * Strip shortcodes/tags, decode HTML entities, and normalize whitespace/newlines.
     *
     * @param string $text Raw text.
     * @return string
     */
    private function clean_line($text) {
        $text = strip_shortcodes((string) $text);
        $text = wp_strip_all_tags($text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\r\n\t\s]+/u', ' ', $text);
        return trim((string) $text);
    }

    /**
     * Clean a post title for safe Markdown link syntax (no brackets or line breaks).
     *
     * @param string $title Raw post title.
     * @return string
     */
    private function clean_title($title) {
        $clean = $this->clean_line($title);
        return trim(str_replace(array('[', ']'), '', $clean));
    }

    /**
     * Trim a Markdown body to approximately $max_words without slicing code fences or tables.
     *
     * @param string $markdown  Clean Markdown content.
     * @param int    $max_words Approximate maximum word count.
     * @return string
     */
    private function trim_markdown_excerpt($markdown, $max_words = 120) {
        $markdown = trim((string) $markdown);
        if ($markdown === '') {
            return '';
        }

        $blocks = preg_split("/\n{2,}/", $markdown);
        if (!is_array($blocks)) {
            return wp_trim_words($markdown, $max_words, '');
        }

        $kept = array();
        $word_count = 0;

        foreach ($blocks as $block) {
            $block = trim($block);
            if ($block === '') {
                continue;
            }
            $is_structured = substr($block, 0, 3) === '```' || substr($block, 0, 1) === '|';
            $words = preg_split('/\s+/u', $block, -1, PREG_SPLIT_NO_EMPTY);
            $block_words = is_array($words) ? count($words) : 0;

            if ($word_count + $block_words <= $max_words) {
                $kept[] = $block;
                $word_count += $block_words;
                continue;
            }

            $remaining = $max_words - $word_count;
            if (!$is_structured && $remaining >= 15) {
                $kept[] = wp_trim_words($block, $remaining, '...');
            } elseif (!$kept) {
                $kept[] = $is_structured ? $block : wp_trim_words($block, $max_words, '...');
            }
            break;
        }

        return implode("\n\n", $kept);
    }
}

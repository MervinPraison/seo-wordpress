<?php
/**
 * AISEO Schema Markup Generator
 *
 * Generates JSON-LD structured data for better search engine understanding
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Schema {
    private const VISITOR_PROJECTION_VERSION = 2;

    /**
     * Per-request memoized organization/person schema.
     *
     * @var array|null
     */
    private $organization_schema_cache = null;

    /**
     * Per-request memoized parsed blocks keyed by post ID.
     *
     * @var array<int,array>
     */
    private $parsed_blocks_cache = array();

    /**
     * Per-request memoized post image schema keyed by post ID.
     *
     * @var array<int,array|false>
     */
    private $post_image_cache = array();

    /**
     * Print JSON-LD for the current public singular page.
     */
    public function init() {
        add_action('wp_head', array($this, 'print_post_schema'), 20);
        add_action('wp_head', array($this, 'print_archive_schema'), 20);
        add_action('wp_head', array($this, 'print_front_schema'), 20);
        add_action('template_redirect', array($this, 'maybe_serve_aggregation'), 0);
        add_action('rest_api_init', array($this, 'register_aggregation_route'));
        add_filter('robots_txt', array($this, 'robots_pointer'), 21, 2);
    }

    /**
     * Opt-in site-wide schema map for AI systems (Yoast Schema Aggregation equivalent).
     *
     * @return bool
     */
    public function aggregation_is_enabled() {
        $enabled = get_option('aiseo_enable_schema_aggregation', '0');
        return $this->schema_is_enabled() && ! in_array($enabled, array(false, 0, '0', ''), true);
    }

    /**
     * @return string
     */
    public function aggregation_url() {
        return home_url('/aiseo-schema.json');
    }

    /**
     * Point crawlers at the schema map when it is on.
     *
     * @param string $output Existing robots.txt body.
     * @param bool   $public Whether the site is public.
     * @return string
     */
    public function robots_pointer($output, $public) {
        if (!$public || !$this->aggregation_is_enabled()) {
            return $output;
        }
        return rtrim($output) . "\n\n# aiseo-schema.json: " . esc_url_raw($this->aggregation_url()) . "\n";
    }

    /**
     * Serve /aiseo-schema.json.
     */
    public function maybe_serve_aggregation() {
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $current = wp_parse_url($requested, PHP_URL_PATH);
        $expected = wp_parse_url($this->aggregation_url(), PHP_URL_PATH);
        if (untrailingslashit((string) $current) !== untrailingslashit((string) $expected)) {
            return;
        }
        if (!$this->aggregation_is_enabled() || !AISEO_Agent_Discovery::is_site_public()) {
            return;
        }
        $json = wp_json_encode($this->aggregation_document(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || $json === '') {
            return;
        }
        AISEO_Agent_Discovery::prevent_page_cache();
        status_header(200);
        header('Content-Type: application/ld+json; charset=utf-8');
        header('X-Content-Type-Options: nosniff');
        header('Cache-Control: private, no-store');
        header('X-Robots-Tag: noindex');
        echo $json; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON from wp_json_encode.
        exit;
    }

    /**
     * Public REST copy of the schema map.
     */
    public function register_aggregation_route() {
        register_rest_route('aiseo/v1', '/schema-aggregation', array(
            'methods' => 'GET',
            'callback' => array($this, 'rest_aggregation'),
            'permission_callback' => array($this, 'rest_aggregation_permission'),
        ));
    }

    /**
     * Public only when the map is on and the site is indexable.
     *
     * @return bool
     */
    public function rest_aggregation_permission() {
        return $this->aggregation_is_enabled() && AISEO_Agent_Discovery::is_site_public();
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rest_aggregation() {
        if (!$this->aggregation_is_enabled() || !AISEO_Agent_Discovery::is_site_public()) {
            return new WP_Error(
                'aiseo_schema_aggregation_off',
                __('Schema aggregation is off.', 'seo-wordpress'),
                array('status' => 404)
            );
        }
        $response = rest_ensure_response($this->aggregation_document());
        $response->header('Cache-Control', 'private, no-store');
        return $response;
    }

    /**
     * Deduplicated @graph of the site and recent public posts.
     *
     * @param bool $force_refresh Whether to bypass the cached transient.
     * @return array
     */
    public function aggregation_document($force_refresh = false) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only cache bypass parameter restricted to authorized managers.
        $bypass = (bool) $force_refresh || (isset($_GET['refresh']) && (current_user_can('aiseo_manage_settings') || current_user_can('manage_options')));
        $user_id = get_current_user_id();
        if ($user_id) {
            wp_set_current_user(0);
        }
        try {
            if (!AISEO_Agent_Discovery::is_site_public()) {
                return array('@context' => 'https://schema.org', '@graph' => array());
            }
            $cacheable = !AISEO_Agent_Discovery::has_dynamic_visibility();
            $graph = $this->site_graph_nodes();
            if ($cacheable && !$bypass) {
                $cached = get_transient('aiseo_schema_aggregation_doc');
                // Reject older projections and stale publisher details after an identity change.
                if (is_array($cached) && ($cached['_visitor_projection'] ?? null) === self::VISITOR_PROJECTION_VERSION && isset($cached['@context'], $cached['@graph'][1])
                    && $cached['@graph'][1] === $graph[1]) {
                    unset($cached['_visitor_projection']);
                    return $cached;
                }
            }
            $types = get_post_types(array('public' => true), 'names');
            unset($types['attachment']);
            $types = array_filter($types, 'is_post_type_viewable');
            $document = $this->build_aggregation($graph, $types);
            if ($cacheable) {
                set_transient('aiseo_schema_aggregation_doc', $document + array('_visitor_projection' => self::VISITOR_PROJECTION_VERSION), HOUR_IN_SECONDS);
            }
            return $document;
        } finally {
            if ($user_id) {
                wp_set_current_user($user_id);
            }
        }
    }

    /** Build the public graph without invoking callbacks for excluded content. */
    private function build_aggregation(array $graph, array $types) {
        if ($types) {
            $posts = get_posts(array(
                'post_type' => array_values($types),
                'post_status' => 'publish',
                'posts_per_page' => 50,
                'orderby' => 'modified',
                'order' => 'DESC',
                'has_password' => false,
                'suppress_filters' => false,
                'no_found_rows' => true,
            ));
            foreach ($posts as $post) {
                if (!AISEO_Agent_Discovery::is_post_publicly_exposable($post)) {
                    continue;
                }
                if (AISEO_Markdown::requires_filtered_summary($post->post_content) || AISEO_Markdown::requires_filtered_summary($post->post_excerpt)) {
                    // Raw recipe, video, FAQ and image extractors cannot distinguish hidden descendants.
                    $url = AISEO_Meta::canonical_url_raw($post);
                    if ($url !== '') {
                        $graph[] = array_filter(array(
                            '@type' => 'WebPage', '@id' => $url, 'url' => $url,
                            'name' => wp_strip_all_tags($post->post_title),
                            'description' => (new AISEO_Markdown())->public_summary($post),
                            'isPartOf' => array('@id' => home_url('/') . '#website'),
                        ));
                    }
                    continue;
                }
                $generated = $this->generate_schema($post->ID, 'auto');
                if (empty($generated['main']) || !is_array($generated['main'])) {
                    continue;
                }
                $graph = array_merge($graph, $this->connected_post_graph($post, $generated));
            }
        }
        $by_id = array();
        $plain = array();
        foreach ($graph as $node) {
            if (!is_array($node)) {
                continue;
            }
            unset($node['@context']);
            if (!empty($node['@id']) && is_string($node['@id'])) {
                $by_id[$node['@id']] = $node;
            } else {
                $plain[] = $node;
            }
        }
        $document = array(
            '@context' => 'https://schema.org',
            '@graph' => array_merge(array_values($by_id), $plain),
        );
        return $document;
    }

    /**
     * Whether the schema setting is on.
     *
     * @return bool
     */
    private function schema_is_enabled() {
        $enabled = get_option('aiseo_enable_schema', '1');

        return ! in_array($enabled, array(false, 0, '0', ''), true);
    }

    /**
     * Output one schema graph for the queried post.
     */
    public function print_post_schema() {
        if (is_admin() || is_feed() || ! is_singular() || ! $this->schema_is_enabled()) {
            return;
        }

        $post_id = get_queried_object_id();
        $post = $post_id ? get_post($post_id) : null;
        if (! $post || $post->post_status !== 'publish' || $post->post_password !== '' || post_password_required($post)) {
            return;
        }

        $generated = $this->generate_schema($post_id, 'auto');
        if (empty($generated['main']) || ! is_array($generated['main'])) {
            return;
        }

        if ($post->post_type === 'product' && (in_array($generated['main']['@type'] ?? '', array('Product', 'ProductGroup'), true) || has_term('exclude-from-catalog', 'product_visibility', $post))) {
            // Suppress only WooCommerce's copy for the queried product. Keep other WooCommerce entities.
            add_filter('woocommerce_structured_data_product', static function ($markup, $product) use ($post_id) {
                return $product && $product->get_id() === $post_id ? array() : $markup;
            }, 99, 2);
        }
        $graph = array_merge($this->connected_post_graph($post, $generated), $this->site_graph_nodes());
        if ($post->post_type === 'page') {
            $branch = AISEO_Local_Stores::node($post_id);
            if ($branch) {
                $graph[] = $branch;
            }
        }
        $this->echo_graph($graph);
    }

    /**
     * WebPage, article, breadcrumb and FAQ nodes with matching @id links.
     *
     * @param WP_Post $post      Post.
     * @param array   $generated generate_schema() result.
     * @return array
     */
    private function connected_post_graph($post, $generated) {
        $main = $generated['main'];
        unset($main['@context']);
        $permalink = AISEO_Meta::filter_public_canonical(AISEO_Meta::canonical_url_raw($post), $post);
        if (! is_string($permalink) || $permalink === '') {
            return array($main);
        }
        $home = home_url('/');
        $page_id = $permalink;
        $main_type = isset($generated['main']['@type']) ? $generated['main']['@type'] : '';
        $article_id = $permalink . '#article';
        if (in_array($main_type, array('Product', 'ProductGroup'), true)) {
            $article_id = $permalink . '#product';
        } elseif ($main_type === 'HowTo') {
            $article_id = $permalink . '#howto';
        } elseif ($main_type === 'Recipe') {
            $article_id = $permalink . '#recipe';
        } elseif ($main_type === 'Event') {
            $article_id = $permalink . '#event';
        } elseif ($main_type === 'Course') {
            $article_id = $permalink . '#course';
        } elseif ($main_type === 'JobPosting') {
            $article_id = $permalink . '#job';
        }
        $org_id = $this->site_entity_id();
        $website_id = $home . '#website';
        $type = isset($main['@type']) ? $main['@type'] : '';
        if (!in_array($type, array('Product', 'ProductGroup'), true)) {
            $main['publisher'] = array('@id' => $org_id);
        }

        $graph = array();
        if ($type === 'WebPage') {
            $main['@id'] = $page_id;
            $main['isPartOf'] = array('@id' => $website_id);
            if (! empty($generated['breadcrumb'])) {
                $main['breadcrumb'] = array('@id' => $permalink . '#breadcrumb');
            }
            $graph[] = $main;
        } else {
            $headline = isset($main['headline']) ? $main['headline'] : (isset($main['name']) ? $main['name'] : $this->get_seo_title($post));
            $webpage = array(
                '@type' => 'WebPage',
                '@id' => $page_id,
                'url' => $permalink,
                'name' => $headline,
                'isPartOf' => array('@id' => $website_id),
                'primaryImageOfPage' => isset($main['image']) ? $main['image'] : null,
                'breadcrumb' => array('@id' => $permalink . '#breadcrumb'),
            );
            if (empty($webpage['primaryImageOfPage'])) {
                unset($webpage['primaryImageOfPage']);
            }
            if (! empty($main['description'])) {
                $webpage['description'] = $main['description'];
            }
            $language = get_bloginfo('language');
            if (is_string($language) && $language !== '') {
                $webpage['inLanguage'] = $language;
            }
            $main['@id'] = $article_id;
            $main['isPartOf'] = array('@id' => $page_id);
            $main['mainEntityOfPage'] = array('@id' => $page_id);
            $webpage['mainEntity'] = array('@id' => $article_id);
            $graph[] = $webpage;
            $graph[] = $main;
        }

        if (! empty($generated['breadcrumb']) && is_array($generated['breadcrumb'])) {
            $breadcrumb = $generated['breadcrumb'];
            unset($breadcrumb['@context']);
            $breadcrumb['@id'] = $permalink . '#breadcrumb';
            $graph[] = $breadcrumb;
        }

        $faq_node = $this->faq_graph_node($post, $page_id);
        if ($faq_node) {
            $graph[] = $faq_node;
        }

        $video_node = $this->video_graph_node($post);
        if ($video_node) {
            $graph[] = $video_node;
        }

        return $graph;
    }

    /**
     * VideoObject when the post embeds a YouTube or Vimeo video that readers can see.
     *
     * @param WP_Post $post Post.
     * @return array|null
     */
    private function video_graph_node($post) {
        $video_url = $this->first_video_url($post);
        if ($video_url === '') {
            return null;
        }
        $thumb = '';
        $image = $this->get_post_image($post->ID);
        if (is_array($image) && ! empty($image['url']) && wp_parse_url($image['url'], PHP_URL_HOST)) {
            $thumb = $image['url'];
        }
        if ($thumb === '' && preg_match('#^https://www\.youtube\.com/embed/([A-Za-z0-9_-]{11})$#D', $video_url, $youtube)) {
            $thumb = 'https://img.youtube.com/vi/' . $youtube[1] . '/hqdefault.jpg';
        }
        if ($thumb === '') {
            return null;
        }
        $title = $this->get_seo_title($post);
        $description = $this->get_seo_description($post);
        $node = array(
            '@type' => 'VideoObject',
            '@id' => get_permalink($post) . '#video',
            'name' => $title,
            'description' => $description !== '' ? $description : $title,
            'thumbnailUrl' => $thumb,
            'uploadDate' => get_the_date('c', $post),
        );
        $node['embedUrl'] = $video_url;
        return $node;
    }

    /**
     * @param WP_Post $post Post.
     * @return string
     */
    /**
     * Public wrapper for the video sitemap.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    public function video_url_for_post($post) {
        return $this->first_video_url($post);
    }

    /**
     * Memoized parse_blocks() per post ID (skips classic posts without block comments).
     *
     * @param WP_Post $post Post object.
     * @return array
     */
    private function get_parsed_blocks($post) {
        if (!function_exists('parse_blocks') || !is_string($post->post_content) || $post->post_content === '') {
            return array();
        }
        if (strpos($post->post_content, '<!-- wp:') === false) {
            return array();
        }
        $post_id = isset($post->ID) ? (int) $post->ID : 0;
        if ($post_id > 0 && isset($this->parsed_blocks_cache[$post_id])) {
            return $this->parsed_blocks_cache[$post_id];
        }
        $blocks = parse_blocks($post->post_content);
        if ($post_id > 0) {
            $this->parsed_blocks_cache[$post_id] = $blocks;
        }
        return $blocks;
    }

    private function first_video_url($post) {
        if (! is_string($post->post_content) || $post->post_content === '') {
            return '';
        }
        $blocks = $this->get_parsed_blocks($post);
        if (!empty($blocks)) {
            $from_blocks = $this->video_url_from_blocks($blocks);
            if ($from_blocks !== '') {
                return $from_blocks;
            }
        }
        if (preg_match_all('~https?://[^\s<>"\x27]+~i', $post->post_content, $matches)) {
            foreach ($matches[0] as $candidate) {
                $video = $this->video_player_url(html_entity_decode($candidate, ENT_QUOTES, 'UTF-8'));
                if ($video !== '') {
                    return $video;
                }
            }
        }
        return '';
    }

    /**
     * @param array $blocks Gutenberg blocks.
     * @return string
     */
    private function video_url_from_blocks($blocks) {
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }
            $name = isset($block['blockName']) ? $block['blockName'] : '';
            $attrs = (isset($block['attrs']) && is_array($block['attrs'])) ? $block['attrs'] : array();
            $url = '';
            if ($name === 'core/embed' && ! empty($attrs['url'])) {
                $url = (string) $attrs['url'];
            } elseif ($name === 'core/video' && ! empty($attrs['src'])) {
                $url = (string) $attrs['src'];
            }
            $url = $this->video_player_url($url);
            if ($url !== '') {
                return $url;
            }
            if (! empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                $nested = $this->video_url_from_blocks($block['innerBlocks']);
                if ($nested !== '') {
                    return $nested;
                }
            }
        }
        return '';
    }

    /**
     * @param string $url Video URL.
     * @return string Canonical embed URL, or an empty string.
     */
    private function video_player_url($url) {
        $parts = wp_parse_url($url);
        if (empty($parts['host']) || !in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true)) {
            return '';
        }
        $host = strtolower($parts['host']);
        $path = trim($parts['path'] ?? '', '/');
        $id = '';
        if (in_array($host, array('youtube.com', 'www.youtube.com', 'm.youtube.com', 'www.youtube-nocookie.com'), true)) {
            if ($path === 'watch') {
                wp_parse_str($parts['query'] ?? '', $query);
                $id = $query['v'] ?? '';
            } elseif (preg_match('~^(?:embed|shorts)/([a-zA-Z0-9_-]+)$~D', $path, $match)) {
                $id = $match[1];
            }
        } elseif ($host === 'youtu.be') {
            $id = $path;
        } elseif (in_array($host, array('vimeo.com', 'www.vimeo.com', 'player.vimeo.com'), true)
            && preg_match('~^(?:video/)?([0-9]+)$~D', $path, $match)) {
            return 'https://player.vimeo.com/video/' . $match[1];
        }
        return is_string($id) && preg_match('/^[a-zA-Z0-9_-]{11}$/D', $id) ? 'https://www.youtube.com/embed/' . $id : '';
    }

    /**
     * FAQPage node when the post has stored or block FAQs that readers can see.
     *
     * @param WP_Post $post    Post.
     * @param string  $page_id WebPage @id.
     * @return array|null
     */
    private function faq_graph_node($post, $page_id) {
        $faqs = $this->faqs_for_post($post);
        if (! $faqs) {
            return null;
        }
        $questions = array();
        foreach ($faqs as $faq) {
            $questions[] = array(
                '@type' => 'Question',
                'name' => $faq['question'],
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text' => $faq['answer'],
                ),
            );
        }
        return array(
            '@type' => 'FAQPage',
            '@id' => get_permalink($post) . '#faq',
            'isPartOf' => array('@id' => $page_id),
            'mainEntity' => $questions,
        );
    }

    /**
     * Saved FAQs plus Yoast/Rank Math FAQ blocks in the content.
     *
     * @param WP_Post $post Post.
     * @return array
     */
    private function faqs_for_post($post) {
        $faqs = array();
        $stored = get_post_meta($post->ID, '_aiseo_faqs', true);
        if (is_array($stored)) {
            foreach ($stored as $key => $item) {
                $question = '';
                $answer = '';
                if (is_array($item)) {
                    $question = isset($item['question']) ? $item['question'] : (isset($item['q']) ? $item['q'] : '');
                    $answer = isset($item['answer']) ? $item['answer'] : (isset($item['a']) ? $item['a'] : '');
                } elseif (is_string($key) && ! is_numeric($key) && is_string($item)) {
                    $question = $key;
                    $answer = $item;
                }
                $question = wp_strip_all_tags((string) $question);
                $answer = wp_strip_all_tags((string) $answer);
                if ($question !== '' && $answer !== '') {
                    $faqs[] = array(
                        'question' => $question,
                        'answer' => $answer,
                    );
                }
            }
        }
        $blocks = $this->get_parsed_blocks($post);
        if (!empty($blocks)) {
            $faqs = array_merge($faqs, $this->faqs_from_blocks($blocks));
        }
        $unique = array();
        $seen = array();
        foreach ($faqs as $faq) {
            $key = strtolower($faq['question']);
            if (isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $unique[] = $faq;
        }
        return $unique;
    }

    /**
     * @param array $blocks Gutenberg blocks.
     * @return array
     */
    private function faqs_from_blocks($blocks) {
        $faqs = array();
        foreach ($blocks as $block) {
            if (! is_array($block)) {
                continue;
            }
            $name = isset($block['blockName']) ? $block['blockName'] : '';
            $attrs = (isset($block['attrs']) && is_array($block['attrs'])) ? $block['attrs'] : array();
            $items = (isset($attrs['questions']) && is_array($attrs['questions'])) ? $attrs['questions'] : array();
            if ($name === 'rank-math/faq-block') {
                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $question = isset($item['title']) ? wp_strip_all_tags((string) $item['title']) : '';
                    $answer = isset($item['content']) ? wp_strip_all_tags((string) $item['content']) : '';
                    if ($question !== '' && $answer !== '') {
                        $faqs[] = array(
                            'question' => $question,
                            'answer' => $answer,
                        );
                    }
                }
            }
            if ($name === 'aiseo/faq') {
                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $question = isset($item['question']) ? wp_strip_all_tags((string) $item['question']) : '';
                    $answer = isset($item['answer']) ? wp_strip_all_tags((string) $item['answer']) : '';
                    if ($question !== '' && $answer !== '') {
                        $faqs[] = array(
                            'question' => $question,
                            'answer' => $answer,
                        );
                    }
                }
            }
            if ($name === 'yoast/faq-block') {
                foreach ($items as $item) {
                    if (! is_array($item)) {
                        continue;
                    }
                    $question = $this->yoast_faq_text(isset($item['question']) ? $item['question'] : '');
                    $answer = $this->yoast_faq_text(isset($item['answer']) ? $item['answer'] : '');
                    if ($question !== '' && $answer !== '') {
                        $faqs[] = array(
                            'question' => $question,
                            'answer' => $answer,
                        );
                    }
                }
            }
            if (! empty($block['innerBlocks']) && is_array($block['innerBlocks'])) {
                $faqs = array_merge($faqs, $this->faqs_from_blocks($block['innerBlocks']));
            }
        }
        return $faqs;
    }

    /**
     * @param mixed $value Yoast FAQ attribute.
     * @return string
     */
    private function yoast_faq_text($value) {
        if (is_string($value)) {
            return wp_strip_all_tags($value);
        }
        if (! is_array($value)) {
            return '';
        }
        $parts = array();
        array_walk_recursive(
            $value,
            static function ($item) use (&$parts) {
                if (is_string($item) && $item !== '') {
                    $parts[] = $item;
                }
            }
        );
        return wp_strip_all_tags(implode(' ', $parts));
    }

    /**
     * Output a collection or profile graph for an archive.
     */
    public function print_archive_schema() {
        if (is_admin() || is_feed() || is_singular() || is_search() || is_404() || ! $this->schema_is_enabled()) {
            return;
        }
        $is_blog = is_home() && ! is_front_page();
        if (! $is_blog && ! is_date() && ! is_category() && ! is_tag() && ! is_tax() && ! is_author() && ! is_post_type_archive()) {
            if (! is_front_page() && ! is_preview() && has_filter('aiseo_schema_graph')) {
                $this->echo_graph(array());
            }
            return;
        }

        $name = '';
        $description = '';
        $url = '';
        $type = 'CollectionPage';
        $profile = null;

        if ($is_blog) {
            $posts_page = (int) get_option('page_for_posts');
            if (! $posts_page) {
                return;
            }
            $name = wp_get_document_title();
            $description = get_option('aiseo_blog_description', '');
            $url = get_permalink($posts_page);
        } elseif (is_date()) {
            $name = wp_get_document_title();
            $url = get_pagenum_link(1, false);
        } elseif (is_post_type_archive()) {
            $post_type = get_queried_object();
            if (! $post_type instanceof WP_Post_Type) {
                return;
            }
            $name = $post_type->labels->name;
            $description = AISEO_Meta::post_type_archive_description($post_type);
            $archive = get_post_type_archive_link($post_type->name);
            if (! is_string($archive)) {
                return;
            }
            $url = $archive;
        } elseif (is_author()) {
            $user = get_queried_object();
            if (! $user instanceof WP_User) {
                return;
            }
            $type = 'ProfilePage';
            $name = $user->display_name;
            $description = get_user_meta($user->ID, 'description', true);
            $url = AISEO_Meta::author_url($user->ID);
            $profile = $this->generate_author_schema_for_user($user);
        } else {
            $term = get_queried_object();
            if (! $term instanceof WP_Term) {
                return;
            }
            $meta = class_exists('AISEO_Taxonomy_SEO') ? (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy) : array();
            $name = $term->name;
            $description = ! empty($meta['description']) ? $meta['description'] : $term->description;
            $term_link = get_term_link($term);
            if (is_wp_error($term_link)) {
                return;
            }
            $url = $term_link;
        }

        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        if ($paged > 1) {
            $url = get_pagenum_link($paged, false);
        }
        $url = is_string($url) ? AISEO_Meta::filter_public_canonical($url, get_queried_object()) : '';
        if ($name === '' || $url === '') {
            return;
        }
        $description = is_string($description) ? wp_strip_all_tags($description) : '';

        $items = array();
        $position = 1;
        global $wp_query;
        $archive_posts = ($wp_query instanceof WP_Query) ? (array) $wp_query->posts : array();
        foreach ($archive_posts as $archive_post) {
            $permalink = get_permalink($archive_post);
            $permalink = is_string($permalink) ? esc_url_raw(html_entity_decode($permalink, ENT_QUOTES | ENT_HTML5, 'UTF-8')) : '';
            if ($permalink === '') {
                continue;
            }
            $items[] = array(
                '@type' => 'ListItem',
                'position' => $position,
                'name' => html_entity_decode(get_the_title($archive_post), ENT_QUOTES | ENT_HTML5, 'UTF-8'),
                'url' => $permalink,
            );
            $position++;
        }

        $graph = array(
            array(
                '@type' => $type,
                'name' => $name,
                'url' => $url,
                'isPartOf' => array('@id' => home_url('/') . '#website'),
            ),
            array(
                '@type' => 'BreadcrumbList',
                'itemListElement' => array(
                    array(
                        '@type' => 'ListItem',
                        'position' => 1,
                        'name' => $this->breadcrumb_home_name(),
                        'item' => home_url('/'),
                    ),
                    array(
                        '@type' => 'ListItem',
                        'position' => 2,
                        'name' => $name,
                        'item' => $url,
                    ),
                ),
            ),
        );
        if ($profile) {
            $graph[0]['mainEntity'] = $profile;
        }
        if ($description !== '') {
            $graph[0]['description'] = $description;
        }
        if ($items) {
            $graph[] = array(
                '@type' => 'ItemList',
                'itemListElement' => $items,
            );
        }

        $this->echo_graph(array_merge($graph, $this->site_graph_nodes()));
    }

    /**
     * WebSite and Organization on the posts homepage.
     * A static front page already includes these nodes with the page schema.
     */
    public function print_front_schema() {
        if (is_admin() || is_feed() || is_singular() || ! $this->schema_is_enabled()) {
            return;
        }
        if (! is_front_page()) {
            return;
        }
        $this->echo_graph($this->site_graph_nodes());
    }

    /**
     * Site identity and the on-site search action.
     *
     * @return array
     */
    private function site_graph_nodes() {
        $home = home_url('/');
        $website = array(
            '@type' => 'WebSite',
            '@id' => $home . '#website',
            'name' => get_bloginfo('name'),
            'url' => $home,
            'potentialAction' => array(
                '@type' => 'SearchAction',
                'target' => array(
                    '@type' => 'EntryPoint',
                    'urlTemplate' => $home . '?s={search_term_string}',
                ),
                'query-input' => 'required name=search_term_string',
            ),
        );
        $description = $this->site_description();
        if ($description !== '') {
            $website['description'] = $description;
        }
        $organization = $this->generate_organization_schema();
        $organization['@id'] = $this->site_entity_id();
        $website['publisher'] = array('@id' => $organization['@id']);
        return array($website, $organization);
    }

    /** Use the same public summary as the homepage, including the tagline fallback. */
    private function site_description() {
        $raw = AISEO_Homepage_SEO::format_home_value(get_option('aiseo_home_description', ''));
        $description = is_string($raw) ? trim(wp_strip_all_tags($raw, true)) : '';
        return $description !== '' ? $description : trim(wp_strip_all_tags(get_bloginfo('description'), true));
    }

    /**
     * @return string WebSite publisher @id.
     */
    private function site_entity_id() {
        $fragment = $this->site_person_user() ? '#person' : '#organization';
        return home_url('/') . $fragment;
    }

    /**
     * User chosen when the site represents a person.
     *
     * @return WP_User|null
     */
    private function site_person_user() {
        if (get_option('aiseo_site_represents', 'organization') !== 'person') {
            return null;
        }
        $user_id = absint(get_option('aiseo_schema_person_id', 0));
        if (! $user_id) {
            return null;
        }
        $user = get_userdata($user_id);
        return ($user instanceof WP_User) ? $user : null;
    }

    /**
     * Print one JSON-LD graph.
     *
     * @param array $graph Schema nodes.
     */
    private function echo_graph($graph) {
        $context = get_queried_object();
        $filtered = apply_filters('aiseo_schema_graph', $graph, $context);
        $clean = array();
        foreach (is_array($filtered) ? $filtered : $graph as $node) {
            if (! is_array($node)) {
                continue;
            }
            $type = $node['@type'] ?? '';
            if (in_array($type, array('WebPage', 'CollectionPage', 'ProfilePage'), true)) {
                $node = apply_filters('aiseo_schema_webpage', $node, $context);
            } elseif ($type === 'BreadcrumbList') {
                $node = apply_filters('aiseo_schema_breadcrumb', $node, $context);
            }
            if (is_array($node) && $node) {
                unset($node['@context']);
                $clean[] = $node;
            }
        }
        if (! $clean) {
            return;
        }
        $json = wp_json_encode(
            array(
                '@context' => 'https://schema.org',
                '@graph' => $clean,
            ),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE | JSON_HEX_TAG
        );
        if (! $json) {
            return;
        }
        echo '<script type="application/ld+json">' . $json . '</script>' . "\n"; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- JSON from wp_json_encode.
    }
    
    /**
     * Generate schema markup for a post
     *
     * @param int $post_id Post ID
     * @param string $schema_type Schema type (auto, article, blogposting, webpage)
     * @return array|false Schema markup array or false on failure
     */
    public function generate_schema($post_id, $schema_type = 'auto') {
        $post = get_post($post_id);
        
        if (!$post) {
            return false;
        }
        
        // Auto-detect schema type if needed
        if ($schema_type === 'auto') {
            $schema_type = $this->detect_schema_type($post);
        }
        
        // Generate base schema
        $schema = array(
            '@context' => 'https://schema.org',
        );
        
        // Generate specific schema based on type
        switch ($schema_type) {
            case 'article':
                $schema = array_merge($schema, $this->generate_article_schema($post));
                break;
            case 'newsarticle':
                $schema = array_merge($schema, $this->generate_article_schema($post));
                $schema['@type'] = 'NewsArticle';
                break;
            case 'blogposting':
                $schema = array_merge($schema, $this->generate_blogposting_schema($post));
                break;
            case 'webpage':
                $schema = array_merge($schema, $this->generate_webpage_schema($post));
                break;
            case 'product':
                $schema = array_merge($schema, $this->generate_product_schema($post));
                break;
            case 'howto':
                $howto = $this->howto_from_post($post);
                $schema = array_merge($schema, $howto ? $howto : $this->generate_article_schema($post));
                break;
            case 'recipe':
                $recipe = $this->recipe_from_post($post);
                $schema = array_merge($schema, $recipe ? $recipe : $this->generate_article_schema($post));
                break;
            case 'event':
                $event = $this->event_from_post($post);
                $schema = array_merge($schema, $event ? $event : $this->generate_article_schema($post));
                break;
            case 'course':
                $schema = array_merge($schema, $this->course_from_post($post));
                break;
            case 'jobposting':
                $schema = array_merge($schema, $this->jobposting_from_post($post));
                break;
            default:
                $schema = array_merge($schema, $this->generate_article_schema($post));
        }
        
        if ($schema_type !== 'product') {
            $schema['publisher'] = $this->generate_organization_schema();
        }
        $language = get_bloginfo('language');
        if (is_string($language) && $language !== '') {
            $schema['inLanguage'] = $language;
        }
        
        // Add breadcrumb schema if applicable
        $breadcrumb = $this->generate_breadcrumb_schema($post);
        
        // Return as array of schemas
        return array(
            'main' => $schema,
            'breadcrumb' => $breadcrumb,
        );
    }
    
    /**
     * Detect appropriate schema type for post
     *
     * @param WP_Post $post Post object
     * @return string Schema type
     */
    private function detect_schema_type($post) {
        $saved = get_post_meta($post->ID, '_aiseo_schema_type', true);
        if (is_string($saved) && $saved !== '') {
            $saved = strtolower(preg_replace('/[^a-z]/', '', $saved));
            $allowed = array('article', 'blogposting', 'webpage', 'newsarticle', 'product', 'howto', 'recipe', 'event', 'course', 'jobposting');
            if (in_array($saved, $allowed, true)) {
                return $saved;
            }
        }

        // Check post type
        if ($post->post_type === 'page') {
            return 'webpage';
        }

        if ($post->post_type === 'news') {
            return 'newsarticle';
        }

        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            return 'product';
        }
        
        // Check if it's a blog post
        if ($post->post_type === 'post') {
            // Check word count - longer posts are articles
            $word_count = str_word_count(wp_strip_all_tags($post->post_content));
            
            if ($word_count > 1000) {
                return 'article';
            } else {
                return 'blogposting';
            }
        }
        
        return 'article';
    }
    
    /**
     * Generate Article schema
     *
     * @param WP_Post $post Post object
     * @return array Schema data
     */
    private function generate_article_schema($post) {
        $schema = array(
            '@type' => 'Article',
            'headline' => $this->get_seo_title($post),
            'description' => $this->get_seo_description($post),
            'url' => AISEO_Meta::canonical_url_raw($post),
            'datePublished' => get_the_date('c', $post->ID),
            'dateModified' => get_the_modified_date('c', $post->ID),
            'author' => $this->generate_author_schema($post),
            'mainEntityOfPage' => array(
                '@type' => 'WebPage',
                '@id' => AISEO_Meta::canonical_url_raw($post),
            ),
        );
        
        // Add image if available
        $image = $this->get_post_image($post->ID);
        if ($image) {
            $schema['image'] = $image;
        }
        
        // Add word count
        $word_count = str_word_count(wp_strip_all_tags($post->post_content));
        $schema['wordCount'] = $word_count;
        if ($word_count > 0) {
            $schema['timeRequired'] = 'PT' . (int) ceil($word_count / 200) . 'M';
        }
        
        $category = class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::primary_category($post->ID) : null;
        if (!$category && class_exists('AISEO_Breadcrumbs')) {
            $category = AISEO_Breadcrumbs::assigned_topic($post->ID, get_post_meta($post->ID, '_aiseo_primary_topic', true));
        }
        if ($category) {
            $schema['articleSection'] = $category->name;
        }
        
        return $schema;
    }
    
    /**
     * Generate BlogPosting schema
     *
     * @param WP_Post $post Post object
     * @return array Schema data
     */
    private function generate_blogposting_schema($post) {
        $schema = array(
            '@type' => 'BlogPosting',
            'headline' => $this->get_seo_title($post),
            'description' => $this->get_seo_description($post),
            'url' => AISEO_Meta::canonical_url_raw($post),
            'datePublished' => get_the_date('c', $post->ID),
            'dateModified' => get_the_modified_date('c', $post->ID),
            'author' => $this->generate_author_schema($post),
            'mainEntityOfPage' => array(
                '@type' => 'WebPage',
                '@id' => AISEO_Meta::canonical_url_raw($post),
            ),
        );
        
        // Add image if available
        $image = $this->get_post_image($post->ID);
        if ($image) {
            $schema['image'] = $image;
        }
        
        // Add word count
        $word_count = str_word_count(wp_strip_all_tags($post->post_content));
        $schema['wordCount'] = $word_count;
        if ($word_count > 0) {
            $schema['timeRequired'] = 'PT' . (int) ceil($word_count / 200) . 'M';
        }

        $category = class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::primary_category($post->ID) : null;
        if (!$category && class_exists('AISEO_Breadcrumbs')) {
            $category = AISEO_Breadcrumbs::assigned_topic($post->ID, get_post_meta($post->ID, '_aiseo_primary_topic', true));
        }
        if ($category) {
            $schema['articleSection'] = $category->name;
        }
        
        return $schema;
    }
    
    /**
     * Generate WebPage schema
     *
     * @param WP_Post $post Post object
     * @return array Schema data
     */
    private function generate_webpage_schema($post) {
        $schema = array(
            '@type' => 'WebPage',
            'name' => $this->get_seo_title($post),
            'description' => $this->get_seo_description($post),
            'url' => AISEO_Meta::canonical_url_raw($post),
            'datePublished' => get_the_date('c', $post->ID),
            'dateModified' => get_the_modified_date('c', $post->ID),
        );
        
        // Add image if available
        $image = $this->get_post_image($post->ID);
        if ($image) {
            $schema['image'] = $image;
        }
        
        return $schema;
    }

    /**
     * WooCommerce Product schema when the shop plugin is active.
     *
     * @param WP_Post $post Product post.
     * @return array
     */
    private function generate_product_schema($post) {
        if (!function_exists('wc_get_product')) {
            return $this->generate_webpage_schema($post);
        }
        if (has_term('exclude-from-catalog', 'product_visibility', $post)) {
            return $this->generate_webpage_schema($post);
        }

        $product = wc_get_product($post->ID);
        if (!$product) {
            return $this->generate_webpage_schema($post);
        }

        $description = $this->get_seo_description($post);
        if ($description === '') {
            $description = $product->get_short_description() ? $product->get_short_description() : $product->get_description();
        }
        $schema = array(
            '@type' => 'Product',
            'name' => $product->get_name(),
            'description' => wp_strip_all_tags($description),
            'url' => AISEO_Meta::canonical_url_raw($post),
        );
        $sku = $product->get_sku();
        if (is_string($sku) && $sku !== '') {
            $schema['sku'] = $sku;
        }

        $images = $this->product_images($post->ID, $product);
        if (count($images) === 1) {
            $schema['image'] = $images[0];
        } elseif ($images) {
            $schema['image'] = $images;
        }

        $category = $this->product_category_name($post->ID);
        if ($category !== '') {
            $schema['category'] = $category;
        }

        $schema = $this->attach_measurements($schema, $product);

        $brand = get_post_meta($post->ID, '_aiseo_product_brand', true);
        if (!is_string($brand) || trim($brand) === '') {
            $brand = $this->woocommerce_brand($product);
        }
        if (is_string($brand) && trim($brand) !== '') {
            $schema['brand'] = array(
                '@type' => 'Brand',
                'name' => trim($brand),
            );
        }
        $gtin = get_post_meta($post->ID, '_aiseo_product_gtin', true);
        if (!is_string($gtin) || trim($gtin) === '') {
            $gtin = $this->woocommerce_gtin($product);
        }
        if (is_string($gtin) && trim($gtin) !== '') {
            $schema[$this->gtin_property($gtin)] = trim($gtin);
        }
        $mpn = get_post_meta($post->ID, '_aiseo_product_mpn', true);
        if (is_string($mpn) && trim($mpn) !== '') {
            $schema['mpn'] = trim($mpn);
        }

        if ($product->get_reviews_allowed()) {
            $review_count = (int) $product->get_review_count();
            $rating = $product->get_average_rating();
            if ($review_count > 0 && $rating !== '') {
                $schema['aggregateRating'] = array(
                    '@type' => 'AggregateRating',
                    'ratingValue' => $rating,
                    'reviewCount' => $review_count,
                    'bestRating' => 5,
                    'worstRating' => 1,
                );
            }
        }

        $variants = $this->product_variants($product, $schema['url']);
        if ($variants) {
            $schema['@type'] = 'ProductGroup';
            $schema['productGroupID'] = (is_string($sku) && $sku !== '') ? $sku : 'product-' . $post->ID;
            $schema['hasVariant'] = $variants['items'];
            if ($variants['variesBy']) {
                $schema['variesBy'] = $variants['variesBy'];
            }
        }

        if (!$variants) {
            $offer = $this->product_offer($product, $schema['url']);
            if ($this->offer_has_price($offer)) {
                $schema['offers'] = $offer;
            }
        }
        foreach (array('color', 'size', 'material', 'mpn') as $attribute) {
            $value = $product->get_attribute($attribute);
            if (!isset($schema[$attribute]) && is_string($value) && trim($value) !== '') {
                $schema[$attribute] = wp_strip_all_tags($value);
            }
        }
        return $schema;
    }

    /**
     * Brand saved by WooCommerce when the product field is empty.
     *
     * @param WC_Product $product Product.
     * @return string
     */
    private function woocommerce_brand($product) {
        if (taxonomy_exists('product_brand')) {
            $terms = get_the_terms($product->get_id(), 'product_brand');
            if (is_array($terms) && isset($terms[0]) && $terms[0] instanceof WP_Term) {
                return $terms[0]->name;
            }
        }
        if (method_exists($product, 'get_attribute')) {
            foreach (array('brand', 'pa_brand') as $attribute) {
                $value = $product->get_attribute($attribute);
                if (is_string($value) && $value !== '') {
                    return $value;
                }
            }
        }
        return '';
    }

    /**
     * GTIN saved by WooCommerce when the product field is empty.
     *
     * @param WC_Product $product Product.
     * @return string
     */
    private function woocommerce_gtin($product) {
        if (method_exists($product, 'get_global_unique_id')) {
            $value = $product->get_global_unique_id();
            if (is_string($value) && $value !== '') {
                return $value;
            }
        }
        $value = get_post_meta($product->get_id(), '_global_unique_id', true);
        return is_string($value) ? $value : '';
    }

    /**
     * Schema property for a GTIN, chosen from the digit length.
     *
     * @param string $gtin Identifier.
     * @return string
     */
    private function gtin_property($gtin) {
        $digits = preg_replace('/\s+/', '', $gtin);
        $lengths = array(
            8 => 'gtin8',
            12 => 'gtin12',
            13 => 'gtin13',
            14 => 'gtin14',
        );
        if (is_string($digits) && ctype_digit($digits) && isset($lengths[strlen($digits)])) {
            return $lengths[strlen($digits)];
        }
        return 'gtin';
    }

    /**
     * Add weight and dimensions when the product has them.
     *
     * @param array      $node    Schema node.
     * @param WC_Product $product Product or variation.
     * @return array
     */
    private function attach_measurements($node, $product) {
        $weight_units = array(
            'kg' => 'KGM',
            'g' => 'GRM',
            'lbs' => 'LBR',
            'oz' => 'ONZ',
        );
        $dimension_units = array(
            'm' => 'MTR',
            'cm' => 'CMT',
            'mm' => 'MMT',
            'in' => 'INH',
            'yd' => 'YRD',
        );
        $weight_unit = get_option('woocommerce_weight_unit', 'kg');
        $dimension_unit = get_option('woocommerce_dimension_unit', 'cm');
        if (isset($weight_units[$weight_unit]) && method_exists($product, 'get_weight')) {
            $weight = $this->quantitative_value($product->get_weight(), $weight_units[$weight_unit]);
            if ($weight) {
                $node['weight'] = $weight;
            }
        }
        if (isset($dimension_units[$dimension_unit])) {
            $sides = array(
                'width' => 'get_width',
                'height' => 'get_height',
                'depth' => 'get_length',
            );
            foreach ($sides as $property => $method) {
                if (!method_exists($product, $method)) {
                    continue;
                }
                $measure = $this->quantitative_value($product->$method(), $dimension_units[$dimension_unit]);
                if ($measure) {
                    $node[$property] = $measure;
                }
            }
        }
        return $node;
    }

    /**
     * A measurement Google can read, or null when it is empty.
     *
     * @param mixed  $value Stored measurement.
     * @param string $unit  UN/CEFACT unit code.
     * @return array|null
     */
    private function quantitative_value($value, $unit) {
        if ($value === '' || $value === null || !is_numeric($value) || (float) $value <= 0) {
            return null;
        }
        return array(
            '@type' => 'QuantitativeValue',
            'value' => (string) $value,
            'unitCode' => $unit,
        );
    }

    /**
     * Featured image and WooCommerce gallery images.
     *
     * @param int        $post_id Post ID.
     * @param WC_Product $product Product.
     * @return array
     */
    private function product_images($post_id, $product) {
        if (get_post_meta($post_id, '_aiseo_noimageindex', true)) {
            return array();
        }
        $images = array();
        $seen = array();
        $featured = $this->get_post_image($post_id);
        if ($featured) {
            $images[] = $featured;
            $seen[] = $featured['url'];
        }

        $gallery_ids = method_exists($product, 'get_gallery_image_ids') ? $product->get_gallery_image_ids() : array();
        foreach ($gallery_ids as $attachment_id) {
            $image = wp_get_attachment_image_src($attachment_id, 'full');
            if (!$image || in_array($image[0], $seen, true)) {
                continue;
            }
            $seen[] = $image[0];
            $images[] = array(
                '@type' => 'ImageObject',
                'url' => $image[0],
                'width' => $image[1],
                'height' => $image[2],
            );
        }

        return $images;
    }

    /**
     * Purchasable variations of a variable product.
     *
     * @param WC_Product $product Product.
     * @param string     $url     Canonical product URL.
     * @return array
     */
    private function product_variants($product, $url) {
        if (!$product->is_type('variable') || !method_exists($product, 'get_children')) {
            return array();
        }
        $items = array();
        $varies = array();
        foreach ($product->get_children() as $child_id) {
            $variation = function_exists('wc_get_product') ? wc_get_product($child_id) : null;
            if (!$variation || !method_exists($variation, 'variation_is_visible') || !$variation->variation_is_visible()) {
                continue;
            }
            $offer = $this->product_offer($variation, get_permalink($variation->get_id()));
            if (!$this->offer_has_price($offer)) {
                continue;
            }
            $node = array(
                '@type' => 'Product',
                'name' => $variation->get_name(),
                'offers' => $offer,
            );
            $child_sku = $variation->get_sku();
            if (is_string($child_sku) && $child_sku !== '') {
                $node['sku'] = $child_sku;
            }
            $child_gtin = $this->woocommerce_gtin($variation);
            if (is_string($child_gtin) && trim($child_gtin) !== '') {
                $node[$this->gtin_property($child_gtin)] = trim($child_gtin);
            }
            $child_mpn = get_post_meta($variation->get_id(), '_aiseo_product_mpn', true);
            if (is_string($child_mpn) && trim($child_mpn) !== '') {
                $node['mpn'] = trim($child_mpn);
            }
            $node = $this->attach_measurements($node, $variation);
            $image_id = method_exists($variation, 'get_image_id') ? (int) $variation->get_image_id() : 0;
            if ($image_id && !get_post_meta($product->get_id(), '_aiseo_noimageindex', true)) {
                $image = wp_get_attachment_image_url($image_id, 'full');
                if ($image) {
                    $node['image'] = $image;
                }
            }
            $attributes = method_exists($variation, 'get_variation_attributes') ? $variation->get_variation_attributes() : array();
            $extra = array();
            if (is_array($attributes)) {
                foreach ($attributes as $key => $value) {
                    if (!is_string($value) || $value === '') {
                        continue;
                    }
                    $label = $this->variation_attribute_label($key, $value);
                    $property = $this->variant_property($key);
                    if ($property !== '') {
                        $node[basename($property)] = $label;
                    } else {
                        $property = '';
                        $extra[] = array(
                            '@type' => 'PropertyValue',
                            'name' => $this->attribute_name($key),
                            'value' => $label,
                        );
                    }
                    if ($property !== '') {
                        $varies[$property] = $property;
                    }
                }
            }
            if ($extra) {
                $node['additionalProperty'] = $extra;
            }
            $items[] = $node;
        }
        if (!$items) {
            return array();
        }
        return array(
            'items' => $items,
            'variesBy' => array_values($varies),
        );
    }

    /**
     * Schema.org condition for a product offer.
     *
     * @param int $product_id Product ID.
     * @return string
     */
    private function offer_condition($product_id) {
        $condition = get_post_meta($product_id, '_aiseo_product_condition', true);
        if (!is_string($condition) || $condition === '') {
            $condition = get_option('aiseo_product_condition', 'omit');
        }
        $conditions = array(
            'new' => 'https://schema.org/NewCondition',
            'used' => 'https://schema.org/UsedCondition',
            'refurbished' => 'https://schema.org/RefurbishedCondition',
        );
        return isset($conditions[$condition]) ? $conditions[$condition] : '';
    }

    /**
     * Human label for a variation attribute value.
     *
     * @param string $key   Attribute key.
     * @param string $value Attribute value or slug.
     * @return string
     */
    private function variation_attribute_label($key, $value) {
        $taxonomy = str_replace('attribute_', '', $key);
        if (taxonomy_exists($taxonomy)) {
            $term = get_term_by('slug', $value, $taxonomy);
            if ($term && !is_wp_error($term)) {
                return $term->name;
            }
        }
        return $value;
    }

    /**
     * Attribute name shown for a custom variation property.
     *
     * @param string $key Attribute key.
     * @return string
     */
    private function attribute_name($key) {
        $taxonomy = str_replace('attribute_', '', $key);
        if (function_exists('wc_attribute_label')) {
            return wc_attribute_label($taxonomy);
        }
        return $taxonomy;
    }

    /**
     * Schema.org property a variation attribute varies by.
     *
     * @param string $key Attribute key.
     * @return string
     */
    private function variant_property($key) {
        $name = strtolower(str_replace('attribute_', '', $key));
        $name = preg_replace('/^pa_/', '', $name);
        $name = str_replace(array('-', '_', ' '), '', $name);
        $map = array(
            'color' => 'https://schema.org/color',
            'colour' => 'https://schema.org/color',
            'size' => 'https://schema.org/size',
            'material' => 'https://schema.org/material',
            'pattern' => 'https://schema.org/pattern',
            'gender' => 'https://schema.org/suggestedGender',
            'suggestedgender' => 'https://schema.org/suggestedGender',
            'age' => 'https://schema.org/suggestedAge',
            'suggestedage' => 'https://schema.org/suggestedAge',
        );
        return isset($map[$name]) ? $map[$name] : '';
    }

    /**
     * Offer or AggregateOffer for a WooCommerce product.
     *
     * @param WC_Product $product Product.
     * @param string     $url     Product URL.
     * @return array
     */
    private function product_offer($product, $url) {
        $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
        $availability = 'https://schema.org/OutOfStock';

        if ($product->is_type('variable') || $product->is_type('grouped')) {
            $amounts = array();
            $in_stock = false;
            $backorder = false;
            foreach ($product->get_children() as $child_id) {
                $variation = function_exists('wc_get_product') ? wc_get_product($child_id) : null;
                $visible = $variation && (
                    ($product->is_type('variable') && method_exists($variation, 'variation_is_visible') && $variation->variation_is_visible())
                    || ($product->is_type('grouped') && method_exists($variation, 'is_visible') && $variation->is_visible())
                );
                if (!$visible) {
                    continue;
                }
                $price = AISEO_Helpers::displayed_price($variation);
                if ($price !== '' && $price !== null) {
                    $amounts[] = $price;
                }
                if (method_exists($variation, 'is_on_backorder') && $variation->is_on_backorder()) {
                    $backorder = true;
                } elseif ($variation->is_in_stock()) {
                    $in_stock = true;
                }
            }
            if ($in_stock) {
                $availability = 'https://schema.org/InStock';
            } elseif ($backorder) {
                $availability = 'https://schema.org/BackOrder';
            }
            $offer = array(
                '@type' => 'AggregateOffer',
                'offerCount' => count($amounts),
                'priceCurrency' => $currency,
                'availability' => $availability,
                'url' => $url,
                'seller' => array('@id' => $this->site_entity_id()),
            );
            if ($amounts) {
                $offer['lowPrice'] = min($amounts);
                $offer['highPrice'] = max($amounts);
            }
        } else {
            if (method_exists($product, 'is_on_backorder') && $product->is_on_backorder()) {
                $availability = 'https://schema.org/BackOrder';
            } elseif ($product->is_in_stock()) {
                $availability = 'https://schema.org/InStock';
            }
            $offer = array(
                '@type' => 'Offer',
                'priceCurrency' => $currency,
                'availability' => $availability,
                'url' => $url,
                'seller' => array('@id' => $this->site_entity_id()),
            );
            $price = AISEO_Helpers::displayed_price($product);
            if ($price !== '' && $price !== null) {
                $offer['price'] = $price;
            }
        }
        $condition_url = $this->offer_condition($product->get_id());
        if ($condition_url !== '') {
            $offer['itemCondition'] = $condition_url;
        }
        if (method_exists($product, 'get_date_on_sale_to')) {
            $until = $product->get_date_on_sale_to();
            if ($until && method_exists($until, 'date')) {
                $offer['priceValidUntil'] = $until->date('Y-m-d');
            }
        }
        if ($product->is_type('external') && method_exists($product, 'get_product_url')) {
            $external = $product->get_product_url();
            if (is_string($external) && preg_match('#^https?://#i', $external)) {
                $offer['url'] = esc_url_raw($external);
            }
        }
        return array_merge($offer, $this->offer_merchant_details($currency));
    }

    /**
     * Whether an offer includes a price Google can read.
     *
     * @param array $offer Offer data.
     * @return bool
     */
    private function offer_has_price($offer) {
        if (!is_array($offer)) {
            return false;
        }
        if (isset($offer['price']) && $offer['price'] !== '' && $offer['price'] !== null) {
            return true;
        }
        return isset($offer['lowPrice']) && $offer['lowPrice'] !== '' && $offer['lowPrice'] !== null;
    }

    /**
     * Return policy and shipping details the site has actually entered.
     *
     * @param string $currency Offer currency.
     * @return array
     */
    private function offer_merchant_details($currency) {
        $details = array();
        $country = $this->shop_country();
        if ($country === '') {
            return $details;
        }
        $days = absint(get_option('aiseo_return_days', 0));
        if ($days > 0) {
            $fees = get_option('aiseo_return_fees', 'free') === 'customer'
                ? 'https://schema.org/ReturnFeesCustomerResponsibility'
                : 'https://schema.org/FreeReturn';
            $details['hasMerchantReturnPolicy'] = array(
                '@type' => 'MerchantReturnPolicy',
                'applicableCountry' => $country,
                'returnPolicyCategory' => 'https://schema.org/MerchantReturnFiniteReturnWindow',
                'merchantReturnDays' => $days,
                'returnMethod' => 'https://schema.org/ReturnByMail',
                'returnFees' => $fees,
            );
        }
        $rate = get_option('aiseo_shipping_rate', '');
        if ($rate !== '' && is_numeric($rate) && (float) $rate >= 0) {
            $handling = absint(get_option('aiseo_shipping_handling_days', 1));
            $transit = absint(get_option('aiseo_shipping_transit_days', 5));
            if ($transit < 1) {
                $transit = 1;
            }
            $details['shippingDetails'] = array(
                '@type' => 'OfferShippingDetails',
                'shippingRate' => array(
                    '@type' => 'MonetaryAmount',
                    'value' => (string) $rate,
                    'currency' => $currency,
                ),
                'shippingDestination' => array(
                    '@type' => 'DefinedRegion',
                    'addressCountry' => $country,
                ),
                'deliveryTime' => array(
                    '@type' => 'ShippingDeliveryTime',
                    'handlingTime' => array(
                        '@type' => 'QuantitativeValue',
                        'minValue' => 0,
                        'maxValue' => $handling,
                        'unitCode' => 'DAY',
                    ),
                    'transitTime' => array(
                        '@type' => 'QuantitativeValue',
                        'minValue' => 1,
                        'maxValue' => $transit,
                        'unitCode' => 'DAY',
                    ),
                ),
            );
        }
        return $details;
    }

    /**
     * Two-letter country for product offers.
     *
     * @return string
     */
    private function shop_country() {
        $details = get_option('aiseo_organization_details', array());
        $country = strtoupper(trim((string) ($details['country'] ?? '')));
        if (preg_match('/^[A-Z]{2}$/D', $country)) {
            return $country;
        }
        if (function_exists('wc_get_base_location')) {
            $base = wc_get_base_location();
            if (!empty($base['country']) && strlen($base['country']) === 2) {
                return strtoupper($base['country']);
            }
        }
        return '';
    }

    private function product_category_name($post_id) {
        if (!taxonomy_exists('product_cat')) {
            return '';
        }
        $terms = get_the_terms($post_id, 'product_cat');
        if (empty($terms) || is_wp_error($terms)) {
            return '';
        }

        $primary_id = (int) get_post_meta($post_id, '_aiseo_primary_category', true);
        if ($primary_id > 0) {
            foreach ($terms as $term) {
                if ((int) $term->term_id === $primary_id) {
                    return $term->name;
                }
            }
        }

        $chosen = $terms[0];
        $depth = -1;
        foreach ($terms as $term) {
            $term_depth = count(get_ancestors($term->term_id, 'product_cat'));
            if ($term_depth > $depth) {
                $depth = $term_depth;
                $chosen = $term;
            }
        }

        return $chosen->name;
    }

    /**
     * Generate Organization schema
     *
     * @return array Schema data
     */
    private function generate_organization_schema() {
        $person = $this->site_person_user();
        if (!$person && get_option('aiseo_site_represents', 'organization') === 'person') {
            // A missing or deleted Person must not republish hidden organization details.
            return array('@type' => 'Organization', 'name' => get_bloginfo('name'), 'url' => home_url('/'));
        }
        if ($this->organization_schema_cache !== null) {
            return $this->organization_schema_cache;
        }

        $same_as = array();
        if ($person) {
            $schema = array(
                '@type' => 'Person',
                'name' => $person->display_name,
                'url' => get_author_posts_url($person->ID),
            );
            $website = $person->user_url;
            if (is_string($website) && wp_http_validate_url($website)) {
                $same_as[] = $website;
            }
        } else {
            $schema = array(
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'url' => home_url('/'),
            );
        }

        $details = get_option('aiseo_organization_details', array());
        // Never publish hidden organisation fields on the selected Person.
        $details = !$person && is_array($details) ? array_filter($details, 'is_scalar') : array();
        if (!empty($details['name'])) {
            $schema['name'] = $details['name'];
        }
        if (!empty($details['legal_name'])) {
            $schema['legalName'] = $details['legal_name'];
        }
        if (!$person) {
            $description = $this->site_description();
            if ($description !== '') {
                $schema['description'] = $description;
            }
            $logo = AISEO_Social::get_brand_image();
            if ($logo) {
                $schema['logo'] = array('@type' => 'ImageObject', 'url' => $logo['url']);
                foreach (array('width', 'height') as $dimension) {
                    if (!empty($logo[$dimension])) {
                        $schema['logo'][$dimension] = (int) $logo[$dimension];
                    }
                }
                $schema['image'] = $schema['logo'];
            }
        }
        $contact = array();
        if (!empty($details['phone'])) {
            $schema['telephone'] = $details['phone'];
            $contact['telephone'] = $details['phone'];
        }
        if (!empty($details['email']) && is_email($details['email'])) {
            $schema['email'] = $details['email'];
            $contact['email'] = $details['email'];
        }
        if ($contact) {
            $schema['contactPoint'] = array('@type' => 'ContactPoint', 'contactType' => 'general inquiries') + $contact;
        }
        $address = array();
        foreach (array(
            'street' => 'streetAddress',
            'locality' => 'addressLocality',
            'region' => 'addressRegion',
            'postal' => 'postalCode',
            'country' => 'addressCountry',
        ) as $detail_key => $schema_key) {
            if (!empty($details[$detail_key])) {
                $address[$schema_key] = $details[$detail_key];
            }
        }
        if ($address) {
            $address['@type'] = 'PostalAddress';
            $schema['address'] = $address;
            if (!$person && !empty($address['streetAddress']) && !empty($address['addressLocality'])) {
                $schema['@type'] = array('Organization', 'LocalBusiness');
                $hours = $this->opening_hours($details['opening_hours'] ?? '');
                if ($hours) {
                    $schema['openingHoursSpecification'] = $hours;
                }
                $lat = $this->coordinate($details['latitude'] ?? '', -90, 90);
                $lng = $this->coordinate($details['longitude'] ?? '', -180, 180);
                if ($lat !== null && $lng !== null) {
                    $schema['geo'] = array('@type' => 'GeoCoordinates', 'latitude' => $lat, 'longitude' => $lng);
                }
                if (isset($details['price_range']) && $details['price_range'] !== '') {
                    $schema['priceRange'] = $details['price_range'];
                }
            }
        }

        $stored = get_option('aiseo_organization_sameas', array());
        if (is_array($stored)) {
            foreach ($stored as $url) {
                if (is_string($url) && wp_http_validate_url($url)) {
                    $same_as[] = $url;
                }
            }
        }
        $twitter = get_option('aiseo_twitter_site', '');
        if (is_string($twitter) && preg_match('/^@([A-Za-z0-9_]{1,15})$/', $twitter, $handle)) {
            $same_as[] = 'https://x.com/' . $handle[1];
        }
        $same_as = array_values(array_unique($same_as));
        if ($same_as) {
            $schema['sameAs'] = $same_as;
        }
        
        $this->organization_schema_cache = $schema;

        return $schema;
    }
    
    private function opening_hours($raw) {
        if (!is_string($raw) || trim($raw) === '') {
            return array();
        }
        $days = array(
            'mo' => 'Monday',
            'tu' => 'Tuesday',
            'we' => 'Wednesday',
            'th' => 'Thursday',
            'fr' => 'Friday',
            'sa' => 'Saturday',
            'su' => 'Sunday',
        );
        $order = array_keys($days);
        $specs = array();
        foreach (preg_split('/\r\n|\r|\n/', $raw) as $line) {
            if (!preg_match('/^([A-Za-z]{2})(?:-([A-Za-z]{2}))?\s+(\d{2}:\d{2})-(\d{2}:\d{2})$/', trim($line), $match)) {
                continue;
            }
            if (!$this->clock_time($match[3]) || !$this->clock_time($match[4])) {
                continue;
            }
            $start = strtolower($match[1]);
            $end = $match[2] !== '' ? strtolower($match[2]) : $start;
            $from = array_search($start, $order, true);
            $to = array_search($end, $order, true);
            if ($from === false || $to === false) {
                continue;
            }
            $ranges = ($to < $from) ? array(array($from, count($order) - 1), array(0, $to)) : array(array($from, $to));
            foreach ($ranges as $range) {
                $day_list = array();
                for ($index = $range[0]; $index <= $range[1]; $index++) {
                    $day_list[] = 'https://schema.org/' . $days[$order[$index]];
                }
                $specs[] = array(
                    '@type' => 'OpeningHoursSpecification',
                    'dayOfWeek' => $day_list,
                    'opens' => $match[3],
                    'closes' => $match[4],
                );
            }
        }
        return $specs;
    }

    /**
     * Whether a value is a 24-hour clock time.
     *
     * @param string $time Time.
     * @return bool
     */
    private function clock_time($time) {
        return (bool) preg_match('/^(?:[01]\d|2[0-3]):[0-5]\d$/', $time);
    }

    /**
     * A latitude or longitude inside its allowed range.
     *
     * @param mixed $value Saved value.
     * @param float $min   Lowest allowed value.
     * @param float $max   Highest allowed value.
     * @return float|null
     */
    private function coordinate($value, $min, $max) {
        if (!is_string($value) && !is_numeric($value)) {
            return null;
        }
        $value = str_replace(',', '.', trim((string) $value));
        if ($value === '' || !is_numeric($value)) {
            return null;
        }
        $number = (float) $value;
        if ($number < $min || $number > $max) {
            return null;
        }
        return $number;
    }

    /**
     * Generate Author/Person schema
     *
     * @param WP_Post $post Post object
     * @return array Schema data
     */
    private function generate_author_schema($post) {
        return $this->generate_author_schema_for_user(get_userdata($post->post_author));
    }

    /** Public Person data shared by articles and ProfilePage markup. */
    private function generate_author_schema_for_user($author) {
        if (!$author) {
            return array(
                '@type' => 'Person',
                'name' => 'Unknown',
            );
        }
        
        $author_id = $author->ID;
        $schema = array(
            '@type' => 'Person',
            'name' => $author->display_name,
            'url' => AISEO_Meta::author_url($author_id),
        );

        $website = $author->user_url;
        if (is_string($website) && wp_http_validate_url($website) && untrailingslashit($website) !== untrailingslashit($schema['url'])) {
            $schema['sameAs'] = array($website);
        }
        $image = get_user_meta($author_id, 'aiseo_author_og_image', true);
        if ($image !== '') {
            $schema['image'] = esc_url_raw($image);
        } else {
            $avatar = get_avatar_data($author_id, array('size' => 256));
            if (!empty($avatar['found_avatar']) && !empty($avatar['url']) && wp_http_validate_url($avatar['url'])) {
                $schema['image'] = $avatar['url'];
            }
        }

        $description = get_user_meta($author_id, 'description', true);
        if (is_string($description) && trim($description) !== '') {
            $schema['description'] = wp_strip_all_tags($description);
        }
        
        return $schema;
    }
    
    /**
     * Generate BreadcrumbList schema
     *
     * @param WP_Post $post Post object
     * @return array|false Schema data or false
     */
    /**
     * Home label shared with the visible breadcrumb trail.
     *
     * @return string
     */
    private function breadcrumb_home_name() {
        if (class_exists('AISEO_Breadcrumbs')) {
            $settings = (new AISEO_Breadcrumbs())->get_settings();
            if (!empty($settings['home_text']) && is_string($settings['home_text'])) {
                return $settings['home_text'];
            }
        }
        return __('Home', 'seo-wordpress');
    }

    private function generate_breadcrumb_schema($post) {
        $breadcrumbs = array();
        
        // Home
        $breadcrumbs[] = array(
            '@type' => 'ListItem',
            'position' => 1,
            'name' => $this->breadcrumb_home_name(),
            'item' => home_url('/'),
        );
        
        $position = 2;
        
        // Add categories for posts
        if ($post->post_type === 'post') {
            $category = class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::primary_category($post->ID) : null;
            if ($category) {
                $breadcrumbs[] = array(
                    '@type' => 'ListItem',
                    'position' => $position++,
                    'name' => $category->name,
                    'item' => get_category_link($category->term_id),
                );
            }
        } elseif ($post->post_type !== 'page') {
            $post_type = get_post_type_object($post->post_type);
            if ($post_type && !empty($post_type->has_archive)) {
                $archive = get_post_type_archive_link($post->post_type);
                if (is_string($archive) && $archive !== '') {
                    $breadcrumbs[] = array(
                        '@type' => 'ListItem',
                        'position' => $position++,
                        'name' => $post_type->labels->name,
                        'item' => $archive,
                    );
                }
            }
        }
        
        if (class_exists('AISEO_Breadcrumbs')) {
            foreach (AISEO_Breadcrumbs::topic_trail($post) as $topic) {
                $breadcrumbs[] = array(
                    '@type' => 'ListItem',
                    'position' => $position++,
                    'name' => $topic['title'],
                    'item' => $topic['url'],
                );
            }
        }

        // Add parent pages
        if ($post->post_parent) {
            $parent_id = $post->post_parent;
            $parents = array();
            
            while ($parent_id) {
                $parent = get_post($parent_id);
                if ($parent) {
                    $parents[] = $parent;
                    $parent_id = $parent->post_parent;
                } else {
                    break;
                }
            }
            
            // Reverse to get correct order
            $parents = array_reverse($parents);
            
            foreach ($parents as $parent) {
                $breadcrumbs[] = array(
                    '@type' => 'ListItem',
                    'position' => $position++,
                    'name' => $parent->post_title,
                    'item' => get_permalink($parent->ID),
                );
            }
        }
        
        // Current page
        $breadcrumbs[] = array(
            '@type' => 'ListItem',
            'position' => $position,
            'name' => $post->post_title,
            'item' => get_permalink($post->ID),
        );
        
        return array(
            '@context' => 'https://schema.org',
            '@type' => 'BreadcrumbList',
            'itemListElement' => $breadcrumbs,
        );
    }
    
    /**
     * Generate FAQ schema
     *
     * @param array $faqs Array of FAQ items (question => answer)
     * @return array Schema data
     */
    public function generate_faq_schema($faqs) {
        if (empty($faqs)) {
            return false;
        }
        
        $questions = array();
        
        foreach ($faqs as $question => $answer) {
            $questions[] = array(
                '@type' => 'Question',
                'name' => $question,
                'acceptedAnswer' => array(
                    '@type' => 'Answer',
                    'text' => $answer,
                ),
            );
        }
        
        return array(
            '@context' => 'https://schema.org',
            '@type' => 'FAQPage',
            'mainEntity' => $questions,
        );
    }
    
    /**
     * Generate HowTo schema
     *
     * @param string $name How-to name
     * @param array $steps Array of steps
     * @param array $options Additional options
     * @return array Schema data
     */
    public function generate_howto_schema($name, $steps, $options = array()) {
        if (empty($steps)) {
            return false;
        }
        
        $schema = array(
            '@context' => 'https://schema.org',
            '@type' => 'HowTo',
            'name' => $name,
        );
        
        // Add description if provided
        if (isset($options['description'])) {
            $schema['description'] = $options['description'];
        }
        
        // Add total time if provided
        if (isset($options['total_time'])) {
            $schema['totalTime'] = $options['total_time']; // ISO 8601 duration format
        }
        
        // Add steps
        $step_items = array();
        $position = 1;
        
        foreach ($steps as $step) {
            $step_item = array(
                '@type' => 'HowToStep',
                'position' => $position++,
                'name' => $step['name'],
                'text' => $step['text'],
            );
            
            // Add image if provided
            if (isset($step['image'])) {
                $step_item['image'] = $step['image'];
            }
            
            $step_items[] = $step_item;
        }
        
        $schema['step'] = $step_items;
        
        return $schema;
    }

    /**
     * HowTo markup from the first ordered list in the post.
     *
     * @param WP_Post $post Post.
     * @return array|false
     */
    private function howto_from_post($post) {
        $steps = array();
        if (!is_string($post->post_content) || $post->post_content === '') {
            return false;
        }
        if (preg_match_all('/<ol\b[^>]*>(.*?)<\/ol>/is', $post->post_content, $lists)) {
            foreach ($lists[1] as $list) {
                if (!preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $list, $items)) {
                    continue;
                }
                foreach ($items[1] as $item) {
                    $text = trim(wp_strip_all_tags($item));
                    if ($text === '') {
                        continue;
                    }
                    $steps[] = array(
                        'name' => wp_trim_words($text, 8, ''),
                        'text' => $text,
                    );
                }
                if (count($steps) >= 2) {
                    break;
                }
                $steps = array();
            }
        }
        if (count($steps) < 2) {
            return false;
        }
        $generated = $this->generate_howto_schema(
            $this->get_seo_title($post),
            $steps,
            array('description' => $this->get_seo_description($post))
        );
        if (!is_array($generated)) {
            return false;
        }
        unset($generated['@context']);
        return $generated;
    }

    /**
     * Recipe markup from the first unordered list (ingredients) and ordered list (steps).
     *
     * @param WP_Post $post Post.
     * @return array|false
     */
    private function recipe_from_post($post) {
        $ingredients = $this->list_item_texts($post->post_content, 'ul');
        $steps = $this->list_item_texts($post->post_content, 'ol');
        if (count($ingredients) < 2 || count($steps) < 2) {
            return false;
        }
        $schema = array(
            '@type' => 'Recipe',
            'name' => $this->get_seo_title($post),
            'description' => $this->get_seo_description($post),
            'recipeIngredient' => $ingredients,
            'recipeInstructions' => array(),
        );
        foreach ($steps as $index => $text) {
            $schema['recipeInstructions'][] = array(
                '@type' => 'HowToStep',
                'position' => $index + 1,
                'text' => $text,
            );
        }
        $image = get_the_post_thumbnail_url($post, 'full');
        if (is_string($image) && $image !== '') {
            $schema['image'] = $image;
        }
        $author = get_userdata($post->post_author);
        if ($author) {
            $schema['author'] = array(
                '@type' => 'Person',
                'name' => $author->display_name,
            );
        }
        return $schema;
    }

    /** Interpret editor times in the site's timezone, keeping explicit offsets from imports. */
    private static function event_start_iso($value) {
        if (!is_string($value) || !preg_match('/^(\d{4})-(\d{2})-(\d{2})(?:T(\d{2}:\d{2})(?::(\d{2}))?(Z|[+-](?:(?:0\d|1[0-3]):?[0-5]\d|14:?00))?)?$/D', $value, $parts)
            || !checkdate((int) $parts[2], (int) $parts[3], (int) $parts[1])) {
            return '';
        }
        if (!isset($parts[4])) {
            return $value;
        }

        $local = substr($value, 0, 16) . ':' . (isset($parts[5]) && $parts[5] !== '' ? $parts[5] : '00');
        $offset = $parts[6] ?? '';
        $format = '!Y-m-d\TH:i:s' . ($offset === '' ? '' : 'P');
        $date = DateTimeImmutable::createFromFormat($format, $local . $offset, wp_timezone());
        // PHP normalizes invalid clock times and nonexistent spring-forward hours.
        return $date && $date->format('Y-m-d\TH:i:s') === $local ? $date->format(DATE_ATOM) : '';
    }

    /**
     * Event markup from post meta, with organisation address as location fallback.
     *
     * @param WP_Post $post Post.
     * @return array|false
     */
    private function event_from_post($post) {
        $start = get_post_meta($post->ID, '_aiseo_event_start', true);
        $start_iso = $start === '' ? get_post_time('c', true, $post) : self::event_start_iso($start);
        if (!is_string($start_iso) || $start_iso === '') {
            return false;
        }
        $location_name = get_post_meta($post->ID, '_aiseo_event_location', true);
        if (!is_string($location_name) || $location_name === '') {
            $org = $this->generate_organization_schema();
            $location_name = isset($org['name']) ? $org['name'] : get_bloginfo('name');
        }
        $schema = array(
            '@type' => 'Event',
            'name' => $this->get_seo_title($post),
            'description' => $this->get_seo_description($post),
            'startDate' => $start_iso,
            'eventAttendanceMode' => 'https://schema.org/OfflineEventAttendanceMode',
            'eventStatus' => 'https://schema.org/EventScheduled',
            'location' => array(
                '@type' => 'Place',
                'name' => $location_name,
            ),
        );
        $image = get_the_post_thumbnail_url($post, 'full');
        if (is_string($image) && $image !== '') {
            $schema['image'] = $image;
        }
        return $schema;
    }

    /**
     * Course markup with the organisation as provider.
     *
     * @param WP_Post $post Post.
     * @return array
     */
    private function course_from_post($post) {
        $org = $this->generate_organization_schema();
        $schema = array(
            '@type' => 'Course',
            'name' => $this->get_seo_title($post),
            'description' => $this->get_seo_description($post),
            'provider' => array(
                '@type' => isset($org['@type']) ? $org['@type'] : 'Organization',
                'name' => isset($org['name']) ? $org['name'] : get_bloginfo('name'),
            ),
        );
        $url = get_permalink($post);
        if (is_string($url) && $url !== '') {
            $schema['url'] = $url;
        }
        return $schema;
    }

    /**
     * JobPosting markup from post meta, with organisation as employer.
     *
     * @param WP_Post $post Post.
     * @return array
     */
    private function jobposting_from_post($post) {
        $org = $this->generate_organization_schema();
        $location = get_post_meta($post->ID, '_aiseo_job_location', true);
        if (!is_string($location) || $location === '') {
            $location = isset($org['name']) ? $org['name'] : get_bloginfo('name');
        }
        $type = get_post_meta($post->ID, '_aiseo_job_type', true);
        $allowed = array('FULL_TIME', 'PART_TIME', 'CONTRACTOR', 'TEMPORARY', 'INTERN', 'VOLUNTEER', 'OTHER');
        if (!is_string($type) || !in_array($type, $allowed, true)) {
            $type = 'FULL_TIME';
        }
        $schema = array(
            '@type' => 'JobPosting',
            'title' => $this->get_seo_title($post),
            'description' => wp_kses_post($post->post_content ? $post->post_content : $this->get_seo_description($post)),
            'datePosted' => get_post_time('c', true, $post),
            'employmentType' => $type,
            'hiringOrganization' => array(
                '@type' => isset($org['@type']) ? $org['@type'] : 'Organization',
                'name' => isset($org['name']) ? $org['name'] : get_bloginfo('name'),
            ),
            'jobLocation' => array(
                '@type' => 'Place',
                'address' => array(
                    '@type' => 'PostalAddress',
                    'addressLocality' => $location,
                ),
            ),
        );
        $through = get_post_meta($post->ID, '_aiseo_job_through', true);
        if (is_string($through) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $through)) {
            $timestamp = strtotime($through);
            if ($timestamp) {
                $schema['validThrough'] = gmdate('c', $timestamp);
            }
        }
        return $schema;
    }

    /**
     * @param string $content HTML.
     * @param string $tag     ul or ol.
     * @return string[]
     */
    private function list_item_texts($content, $tag) {
        $texts = array();
        if (!is_string($content) || $content === '' || !in_array($tag, array('ul', 'ol'), true)) {
            return $texts;
        }
        if (!preg_match_all('/<' . $tag . '\b[^>]*>(.*?)<\/' . $tag . '>/is', $content, $lists)) {
            return $texts;
        }
        foreach ($lists[1] as $list) {
            if (!preg_match_all('/<li\b[^>]*>(.*?)<\/li>/is', $list, $items)) {
                continue;
            }
            $batch = array();
            foreach ($items[1] as $item) {
                $text = trim(wp_strip_all_tags($item));
                if ($text !== '') {
                    $batch[] = $text;
                }
            }
            if (count($batch) >= 2) {
                return $batch;
            }
        }
        return $texts;
    }
    
    /**
     * Get SEO title for post
     *
     * @param WP_Post $post Post object
     * @return string SEO title
     */
    private function get_seo_title($post) {
        // Check for custom SEO title
        $seo_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
        
        if (!empty($seo_title)) {
            return $seo_title;
        }
        
        // Fallback to post title
        return $post->post_title;
    }
    
    /**
     * Get SEO description for post
     *
     * @param WP_Post $post Post object
     * @return string SEO description
     */
    private function get_seo_description($post) {
        return (new AISEO_Meta())->get_meta_description($post);
    }
    
    /**
     * Get post featured image
     *
     * @param int $post_id Post ID
     * @return array|false Image data or false
     */
    private function get_post_image($post_id) {
        $post_id = (int) $post_id;
        if (get_post_meta($post_id, '_aiseo_noimageindex', true)) {
            return false;
        }
        if (array_key_exists($post_id, $this->post_image_cache)) {
            return $this->post_image_cache[$post_id];
        }

        $thumbnail_id = get_post_thumbnail_id($post_id);
        if ($thumbnail_id) {
            $image = $this->image_object_from_attachment($thumbnail_id);
            if ($image) {
                $this->post_image_cache[$post_id] = $image;
                return $image;
            }
        }

        $post = get_post($post_id);
        if (!$post || !preg_match('/<img\b[^>]*>/i', $post->post_content, $img_tag)) {
            $this->post_image_cache[$post_id] = false;
            return false;
        }

        // Fast path: resolve attachment ID directly from Gutenberg/WP wp-image-{ID} class with 0 SQL.
        if (preg_match('/\bwp-image-(\d+)\b/i', $img_tag[0], $class_match)) {
            $image = $this->image_object_from_attachment((int) $class_match[1]);
            if ($image) {
                $this->post_image_cache[$post_id] = $image;
                return $image;
            }
        }

        if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $img_tag[0], $matches)) {
            $this->post_image_cache[$post_id] = false;
            return false;
        }

        $url = $matches[1];
        if (stripos($url, 'data:') === 0 || stripos($url, 'javascript:') === 0) {
            $this->post_image_cache[$post_id] = false;
            return false;
        }
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        } elseif (isset($url[0]) && $url[0] === '/') {
            $url = home_url($url);
        }
        $url = esc_url_raw($url);
        if (!is_string($url) || !wp_http_validate_url($url)) {
            $this->post_image_cache[$post_id] = false;
            return false;
        }

        // Only run attachment_url_to_postid() for local site/upload hosts; skip external URLs.
        $url_host = strtolower((string) wp_parse_url($url, PHP_URL_HOST));
        $site_host = strtolower((string) wp_parse_url(home_url('/'), PHP_URL_HOST));
        $upload_dir = wp_upload_dir();
        $upload_host = !empty($upload_dir['baseurl']) ? strtolower((string) wp_parse_url($upload_dir['baseurl'], PHP_URL_HOST)) : '';

        if ($url_host !== '' && ($url_host === $site_host || ($upload_host !== '' && $url_host === $upload_host))) {
            $attachment_id = attachment_url_to_postid($url);
            if ($attachment_id) {
                $image = $this->image_object_from_attachment($attachment_id);
                if ($image) {
                    $this->post_image_cache[$post_id] = $image;
                    return $image;
                }
            }
        }

        $fallback = array(
            '@type' => 'ImageObject',
            'url' => $url,
        );
        $this->post_image_cache[$post_id] = $fallback;
        return $fallback;
    }

    /**
     * @param int $attachment_id Attachment ID.
     * @return array|false
     */
    private function image_object_from_attachment($attachment_id) {
        $image = wp_get_attachment_image_src($attachment_id, 'full');
        if (!$image) {
            return false;
        }
        return array(
            '@type' => 'ImageObject',
            'url' => $image[0],
            'width' => $image[1],
            'height' => $image[2],
        );
    }
    
    /**
     * Output schema markup as JSON-LD
     *
     * @param array $schema Schema data
     * @return string JSON-LD script tag
     */
    public function output_schema($schema) {
        if (empty($schema)) {
            return '';
        }
        
        $output = '<script type="application/ld+json">' . "\n";
        $output .= wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
        $output .= "\n" . '</script>' . "\n";
        
        return $output;
    }
    
    /**
     * Get schema markup for post (for display/testing)
     *
     * @param int $post_id Post ID
     * @param string $schema_type Schema type
     * @return string JSON string
     */
    public function get_schema_json($post_id, $schema_type = 'auto') {
        $schema = $this->generate_schema($post_id, $schema_type);
        
        if (!$schema) {
            return '';
        }
        
        return wp_json_encode($schema, JSON_UNESCAPED_SLASHES | JSON_PRETTY_PRINT);
    }
}

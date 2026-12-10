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

    /**
     * Print JSON-LD for the current public singular page.
     */
    public function init() {
        add_action('wp_head', array($this, 'print_post_schema'), 20);
        add_action('wp_head', array($this, 'print_archive_schema'), 20);
        add_action('wp_head', array($this, 'print_front_schema'), 20);
        add_filter('woocommerce_structured_data_product', array($this, 'quiet_woocommerce_product_schema'));
        add_filter('woocommerce_structured_data_breadcrumblist', array($this, 'quiet_woocommerce_product_schema'));
        add_filter('woocommerce_structured_data_website', array($this, 'quiet_woocommerce_website_schema'));
        add_action('woocommerce_product_options_inventory_product_data', array($this, 'product_identifier_fields'));
        add_action('woocommerce_admin_process_product_object', array($this, 'save_product_identifiers'));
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
        $requested_early = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        if (strpos($requested_early, 'aiseo-schema') === false) {
            return;
        }
        if (!$this->aggregation_is_enabled() || get_option('blog_public') === '0') {
            return;
        }
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $current = wp_parse_url($requested, PHP_URL_PATH);
        if (untrailingslashit((string) $current) !== untrailingslashit(wp_parse_url($this->aggregation_url(), PHP_URL_PATH))) {
            return;
        }
        $json = wp_json_encode($this->aggregation_document(), JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE);
        if (!is_string($json) || $json === '') {
            return;
        }
        status_header(200);
        header('Content-Type: application/ld+json; charset=utf-8');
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
        return $this->aggregation_is_enabled() && get_option('blog_public') !== '0';
    }

    /**
     * @return WP_REST_Response|WP_Error
     */
    public function rest_aggregation() {
        if (!$this->aggregation_is_enabled() || get_option('blog_public') === '0') {
            return new WP_Error(
                'aiseo_schema_aggregation_off',
                __('Schema aggregation is off.', 'seo-wordpress'),
                array('status' => 404)
            );
        }
        return rest_ensure_response($this->aggregation_document());
    }

    /**
     * Deduplicated @graph of the site and recent public posts.
     *
     * @return array
     */
    public function aggregation_document() {
        $graph = $this->site_graph_nodes();
        $types = get_post_types(array('public' => true), 'names');
        unset($types['attachment']);
        if ($types) {
            $posts = get_posts(array(
                'post_type' => array_values($types),
                'post_status' => 'publish',
                'posts_per_page' => 50,
                'orderby' => 'modified',
                'order' => 'DESC',
                'has_password' => false,
                'no_found_rows' => true,
            ));
            foreach ($posts as $post) {
                if (class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post->ID)) {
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
        return array(
            '@context' => 'https://schema.org',
            '@graph' => array_merge(array_values($by_id), $plain),
        );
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
     * Skip JSON-LD when this view is already hidden from search.
     *
     * @return bool
     */
    private function view_is_hidden_from_search() {
        if ('0' === (string) get_option('blog_public')) {
            return true;
        }
        if (is_singular()) {
            $post_id = get_queried_object_id();
            if ($post_id && class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post_id)) {
                return true;
            }
        }
        $robots = array();
        if (class_exists('AISEO_Robots')) {
            $robots = (new AISEO_Robots())->filter_wp_robots($robots);
        }
        if (class_exists('AISEO_Taxonomy_SEO')) {
            $robots = (new AISEO_Taxonomy_SEO())->filter_term_robots($robots);
        }
        return is_array($robots) && !empty($robots['noindex']);
    }

    /**
     * WooCommerce prints its own Product and breadcrumb graph on a product page.
     *
     * @param array $markup WooCommerce schema.
     * @return array
     */
    public function quiet_woocommerce_product_schema($markup) {
        if (!$this->schema_is_enabled() || !function_exists('is_product') || !is_product()) {
            return $markup;
        }
        return array();
    }

    /**
     * WooCommerce also prints a WebSite graph. This plugin already prints one.
     *
     * @param array $markup WooCommerce schema.
     * @return array
     */
    public function quiet_woocommerce_website_schema($markup) {
        if (!$this->schema_is_enabled()) {
            return $markup;
        }
        return array();
    }

    /**
     * Output one schema graph for the queried post.
     */
    public function print_post_schema() {
        if (is_admin() || is_feed() || ! is_singular() || ! $this->schema_is_enabled() || $this->view_is_hidden_from_search()) {
            return;
        }

        $post_id = get_queried_object_id();
        $post = $post_id ? get_post($post_id) : null;
        if (! $post || $post->post_status !== 'publish' || post_password_required($post)) {
            return;
        }
        if (class_exists('AISEO_Meta') && AISEO_Meta::canonical_points_elsewhere($post)) {
            return;
        }

        $generated = $this->generate_schema($post_id, 'auto');
        if (empty($generated['main']) || ! is_array($generated['main'])) {
            return;
        }

        $this->echo_graph(array_merge(
            $this->connected_post_graph($post, $generated),
            $this->site_graph_nodes()
        ));
    }

    /**
     * The URL of this view. A later page of a split post keeps its own address.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private function current_page_url($post) {
        if (class_exists('AISEO_Meta')) {
            $url = AISEO_Meta::canonical_url($post);
            if (is_string($url) && $url !== '') {
                return $url;
            }
        }
        $permalink = get_permalink($post instanceof WP_Post ? $post->ID : 0);
        return is_string($permalink) ? $permalink : '';
    }

    /**
     * Page 2 or later of this same post.
     *
     * @param WP_Post $post Post.
     * @return bool
     */
    private function view_is_later_page_of_post($post) {
        if (! $post instanceof WP_Post || ! is_singular()) {
            return false;
        }
        if ((int) get_queried_object_id() !== (int) $post->ID) {
            return false;
        }
        return (int) get_query_var('page') > 1;
    }

    /**
     * Entity URL. A later page of this post keeps the permalink.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private function schema_entity_url($post) {
        $page_url = $this->current_page_url($post);
        if (! $this->view_is_later_page_of_post($post)) {
            return $page_url;
        }
        $permalink = get_permalink($post);
        if (! is_string($permalink) || $permalink === '') {
            return $page_url;
        }
        return $permalink;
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
        $permalink = get_permalink($post);
        $page_url = $this->current_page_url($post);
        if (! is_string($permalink) || $permalink === '') {
            $permalink = $page_url;
        }
        if ($page_url === '') {
            return array($main);
        }
        $main['url'] = $page_url;
        $home = home_url('/');
        $page_id = $page_url;
        $main_type = isset($generated['main']['@type']) ? $generated['main']['@type'] : '';
        $article_id = $permalink . '#article';
        if ($main_type === 'Product') {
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
        if (in_array($type, array('Article', 'BlogPosting', 'NewsArticle', 'Product', 'HowTo', 'Recipe', 'Event', 'Course', 'JobPosting'), true) && $this->view_is_later_page_of_post($post)) {
            $main['url'] = $permalink;
        }
        if ($type !== 'Product') {
            $main['publisher'] = array('@id' => $org_id);
        }

        $graph = array();
        if ($type === 'WebPage') {
            $main['@id'] = $page_id;
            $main['isPartOf'] = array('@id' => $website_id);
            if (! empty($generated['breadcrumb'])) {
                $main['breadcrumb'] = array('@id' => $page_url . '#breadcrumb');
            }
            $graph[] = $main;
        } else {
            $headline = isset($main['headline']) ? $main['headline'] : (isset($main['name']) ? $main['name'] : $this->get_seo_title($post));
            $webpage = array(
                '@type' => 'WebPage',
                '@id' => $page_id,
                'url' => $page_url,
                'name' => $headline,
                'isPartOf' => array('@id' => $website_id),
                'primaryImageOfPage' => isset($main['image']) ? $main['image'] : null,
                'breadcrumb' => array('@id' => $page_url . '#breadcrumb'),
            );
            if (empty($webpage['primaryImageOfPage'])) {
                unset($webpage['primaryImageOfPage']);
            }
            if (! empty($main['description'])) {
                $webpage['description'] = $main['description'];
            }
            $language = $this->schema_language();
            if ($language !== '') {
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
            $breadcrumb['@id'] = $page_url . '#breadcrumb';
            $graph[] = $breadcrumb;
        }

        $faq_node = $this->faq_graph_node($post, $page_id);
        if ($faq_node) {
            $graph[] = $faq_node;
        }

        $video_node = $this->video_graph_node($post, $page_url);
        if ($video_node) {
            $graph[] = $video_node;
        }

        return $graph;
    }

    /**
     * VideoObject when the post embeds a YouTube or Vimeo video that readers can see.
     *
     * @param WP_Post $post     Post.
     * @param string  $page_url Current page URL, including a later split page.
     * @return array|null
     */
    private function video_graph_node($post, $page_url) {
        $video_url = $this->first_video_url($post);
        if ($video_url === '') {
            return null;
        }
        $thumb = '';
        $image = $this->get_post_image($post->ID);
        if (is_array($image) && ! empty($image['url']) && wp_http_validate_url($image['url'])) {
            $thumb = $image['url'];
        }
        if ($thumb === '' && preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/)([A-Za-z0-9_-]{11})#', $video_url, $youtube)) {
            $thumb = 'https://img.youtube.com/vi/' . $youtube[1] . '/hqdefault.jpg';
        }
        if ($thumb === '') {
            return null;
        }
        $title = $this->get_seo_title($post);
        $description = $this->get_seo_description($post);
        $node = array(
            '@type' => 'VideoObject',
            '@id' => $page_url . '#video',
            'isPartOf' => array('@id' => $page_url),
            'name' => $title,
            'description' => $description !== '' ? $description : $title,
            'thumbnailUrl' => $thumb,
            'uploadDate' => get_the_date('c', $post),
        );
        if (preg_match('#(?:youtube\.com/watch\?v=|youtu\.be/)([A-Za-z0-9_-]{11})#', $video_url, $youtube)) {
            $node['embedUrl'] = 'https://www.youtube.com/embed/' . $youtube[1];
        } else {
            $node['contentUrl'] = $video_url;
        }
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

    private function first_video_url($post) {
        if (! $post instanceof WP_Post) {
            return '';
        }
        $content = is_string($post->post_content) ? $post->post_content : '';
        if ($content !== '' && function_exists('parse_blocks')) {
            $from_blocks = $this->video_url_from_blocks(parse_blocks($content));
            if ($from_blocks !== '') {
                return $from_blocks;
            }
        }
        $found = $this->video_url_in_text($content);
        if ($found !== '') {
            return $found;
        }
        $file = $this->self_hosted_video_url($content);
        if ($file !== '') {
            return $file;
        }
        foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
            $raw = get_post_meta($post->ID, $key, true);
            if (is_array($raw)) {
                $file = $this->builder_widget_video_url($raw);
                if ($file !== '') {
                    return $file;
                }
                continue;
            }
            if (! is_string($raw) || $raw === '') {
                continue;
            }
            $text = str_replace('\\/', '/', $raw);
            $found = $this->video_url_in_text($text);
            if ($found !== '') {
                return $found;
            }
            $file = $this->self_hosted_video_url($text);
            if ($file !== '') {
                return $file;
            }
            $decoded = json_decode($raw, true);
            if (! is_array($decoded)) {
                $decoded = json_decode($text, true);
            }
            if (is_array($decoded)) {
                $file = $this->builder_widget_video_url($decoded);
                if ($file !== '') {
                    return $file;
                }
            }
        }
        return '';
    }

    /**
     * @param string $text Content or builder JSON.
     * @return string
     */
    private function video_url_in_text($text) {
        if (! is_string($text) || $text === '') {
            return '';
        }
        if (preg_match('#https?://(?:www\.)?(?:youtube\.com/(?:watch\?v=|embed/)|youtu\.be/)[A-Za-z0-9_-]{11}|https?://(?:www\.)?vimeo\.com/(?:video/)?[0-9]+#i', $text, $match)) {
            return esc_url_raw($match[0]);
        }
        return '';
    }

    /**
     * An mp4, webm, or ogg file from a video tag or a Divi video shortcode.
     * A link in a paragraph is not a video.
     *
     * @param string $text Content or builder data.
     * @return string
     */
    private function self_hosted_video_url($text) {
        if (! is_string($text) || $text === '') {
            return '';
        }
        $text = str_replace(array('\\/', '\\"'), array('/', '"'), $text);
        if (preg_match('/<video\b[^>]*\bsrc=["\']([^"\']+)["\']/i', $text, $match)) {
            $url = $this->video_file_url($match[1]);
            if ($url !== '') {
                return $url;
            }
        }
        if (preg_match_all('/\[et_pb_video(?:_slider(?:_item)?)?(?=[\s\]])([^\]]*)\]/i', $text, $shortcodes)) {
            foreach ($shortcodes[1] as $attrs) {
                if (! preg_match('/\bsrc=["\']([^"\']+)["\']/i', $attrs, $src)) {
                    continue;
                }
                $url = $this->video_file_url($src[1]);
                if ($url !== '') {
                    return $url;
                }
            }
        }
        return '';
    }

    /**
     * @param string $url Address from a video src.
     * @return string
     */
    private function video_file_url($url) {
        $url = esc_url_raw(html_entity_decode(str_replace('\\/', '/', (string) $url)));
        if ($url === '' || ! wp_http_validate_url($url)) {
            return '';
        }
        $path = (string) wp_parse_url($url, PHP_URL_PATH);
        if (! preg_match('/\.(mp4|webm|ogg)$/i', $path)) {
            return '';
        }
        return $url;
    }

    /**
     * The file URL stored on an Elementor or Bricks video widget.
     * Background video, images, and links in text are not the video.
     *
     * @param mixed $value Builder JSON.
     * @return string
     */
    private function builder_widget_video_url($value) {
        if (! is_array($value)) {
            return '';
        }
        $type = '';
        if (isset($value['widgetType']) && is_string($value['widgetType'])) {
            $type = $value['widgetType'];
        } elseif (isset($value['name']) && is_string($value['name'])) {
            $type = $value['name'];
        }
        if ($type === 'video') {
            $settings = (isset($value['settings']) && is_array($value['settings'])) ? $value['settings'] : array();
            $file = $this->widget_video_file($settings);
            if ($file !== '') {
                return $file;
            }
        }
        foreach ($value as $child) {
            if (! is_array($child)) {
                continue;
            }
            $found = $this->builder_widget_video_url($child);
            if ($found !== '') {
                return $found;
            }
        }
        return '';
    }

    /**
     * @param array $settings Video widget settings.
     * @return string
     */
    private function widget_video_file($settings) {
        foreach (array('hosted_url', 'external_url', 'fileUrl', 'videoFile', 'file', 'media') as $key) {
            if (! isset($settings[$key])) {
                continue;
            }
            $value = $settings[$key];
            $url = '';
            if (is_string($value)) {
                $url = $value;
            } elseif (is_array($value) && isset($value['url']) && is_string($value['url'])) {
                $url = $value['url'];
            }
            $file = $this->video_file_url($url);
            if ($file !== '') {
                return $file;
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
            $allowed = false;
            if ($name === 'core/embed' && ! empty($attrs['url'])) {
                $url = (string) $attrs['url'];
                $allowed = $this->is_supported_video_url($url);
            } elseif ($name === 'core/video' && ! empty($attrs['src'])) {
                $url = (string) $attrs['src'];
                $allowed = $this->is_supported_video_url($url) || $this->video_file_url($url) !== '';
            }
            $url = esc_url_raw($url);
            if ($allowed && $url !== '' && wp_http_validate_url($url)) {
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
     * @return bool
     */
    private function is_supported_video_url($url) {
        return (bool) preg_match('#(?:youtube\.com/|youtu\.be/|vimeo\.com/|vimeo\.com/video/)#i', $url);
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
            '@id' => $page_id . '#faq',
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
        if (function_exists('parse_blocks') && is_string($post->post_content) && $post->post_content !== '') {
            $faqs = array_merge($faqs, $this->faqs_from_blocks(parse_blocks($post->post_content)));
        }
        $faqs = array_merge($faqs, $this->builder_faq_items($post));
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
     * Visible questions from an Elementor accordion, a Bricks accordion, or Divi toggles.
     * A single toggle, a menu, or an image is not an FAQ.
     *
     * @param WP_Post $post Post.
     * @return array<int,array{question:string,answer:string}>
     */
    private function builder_faq_items($post) {
        $items = array();
        $raw = get_post_meta($post->ID, '_elementor_data', true);
        $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
        if (! is_array($decoded) && is_string($raw)) {
            $decoded = json_decode(str_replace('\\/', '/', $raw), true);
        }
        if (is_array($decoded)) {
            $this->collect_elementor_faqs($decoded, $items);
        }
        $content = is_string($post->post_content) ? $post->post_content : '';
        $items = array_merge($items, $this->divi_toggle_faqs($content));
        $items = array_merge($items, $this->bricks_accordion_faqs(get_post_meta($post->ID, '_bricks_page_content_2', true)));
        if (count($items) < 2) {
            return array();
        }
        return $items;
    }

    /**
     * @param mixed $value Builder JSON.
     * @param array $items Collected questions.
     */
    private function collect_elementor_faqs($value, &$items) {
        if (! is_array($value)) {
            return;
        }
        $type = (isset($value['widgetType']) && is_string($value['widgetType'])) ? $value['widgetType'] : '';
        $settings = (isset($value['settings']) && is_array($value['settings'])) ? $value['settings'] : array();
        $pairs = array();
        if ($type === 'accordion' || $type === 'toggle') {
            $tabs = (isset($settings['tabs']) && is_array($settings['tabs'])) ? $settings['tabs'] : array();
            foreach ($tabs as $tab) {
                if (! is_array($tab)) {
                    continue;
                }
                $question = isset($tab['tab_title']) ? trim(wp_strip_all_tags((string) $tab['tab_title'])) : '';
                $answer = isset($tab['tab_content']) ? trim(wp_strip_all_tags((string) $tab['tab_content'])) : '';
                if ($question === '' || $answer === '') {
                    continue;
                }
                $pairs[] = array(
                    'question' => $question,
                    'answer' => $answer,
                );
            }
        } elseif ($type === 'nested-accordion') {
            $titles = (isset($settings['items']) && is_array($settings['items'])) ? $settings['items'] : array();
            $children = (isset($value['elements']) && is_array($value['elements'])) ? array_values($value['elements']) : array();
            foreach ($titles as $index => $item) {
                if (! is_array($item)) {
                    continue;
                }
                $title = isset($item['item_title']) ? $item['item_title'] : (isset($item['title']) ? $item['title'] : '');
                $question = trim(wp_strip_all_tags((string) $title));
                $answer = isset($children[$index]) ? $this->element_visible_text($children[$index]) : '';
                if ($question === '' || $answer === '') {
                    continue;
                }
                $pairs[] = array(
                    'question' => $question,
                    'answer' => $answer,
                );
            }
        }
        foreach ($pairs as $pair) {
            $items[] = $pair;
        }
        foreach ($value as $child) {
            if (is_array($child)) {
                $this->collect_elementor_faqs($child, $items);
            }
        }
    }

    /**
     * Visible text inside a nested accordion item. Images and menus are skipped.
     *
     * @param mixed $value Builder element.
     * @return string
     */
    private function element_visible_text($value) {
        if (! is_array($value)) {
            return '';
        }
        $type = (isset($value['widgetType']) && is_string($value['widgetType'])) ? $value['widgetType'] : '';
        if (in_array($type, array('image', 'image-box', 'image-carousel', 'video', 'nav-menu', 'icon', 'divider', 'spacer', 'button'), true)) {
            return '';
        }
        $parts = array();
        $settings = (isset($value['settings']) && is_array($value['settings'])) ? $value['settings'] : array();
        $field = '';
        if ($type === 'text-editor' && isset($settings['editor'])) {
            $field = $settings['editor'];
        } elseif ($type === 'heading' && isset($settings['title'])) {
            $field = $settings['title'];
        } elseif ($type === 'html' && isset($settings['html'])) {
            $field = $settings['html'];
        }
        if (is_string($field)) {
            $text = trim(wp_strip_all_tags($field));
            if ($text !== '') {
                $parts[] = $text;
            }
        }
        if (isset($value['elements']) && is_array($value['elements'])) {
            foreach ($value['elements'] as $child) {
                $text = $this->element_visible_text($child);
                if ($text !== '') {
                    $parts[] = $text;
                }
            }
        }
        return trim(implode(' ', $parts));
    }

    /**
     * @param string $content Post content.
     * @return array<int,array{question:string,answer:string}>
     */
    private function divi_toggle_faqs($content) {
        $items = array();
        if (! preg_match_all('/\[et_pb_toggle\b([^\]]*)\](.*?)\[\/et_pb_toggle\]/is', (string) $content, $matches, PREG_SET_ORDER)) {
            return $items;
        }
        foreach ($matches as $match) {
            if (! preg_match('/\btitle=["\']([^"\']*)["\']/i', $match[1], $title)) {
                continue;
            }
            $question = trim(wp_strip_all_tags(html_entity_decode($title[1])));
            $answer = trim(wp_strip_all_tags(strip_shortcodes($match[2])));
            if ($question === '' || $answer === '') {
                continue;
            }
            $items[] = array(
                'question' => $question,
                'answer' => $answer,
            );
        }
        return $items;
    }

    /**
     * Visible Bricks accordion pairs. A single item is left out.
     *
     * @param mixed $raw Bricks page content.
     * @return array<int,array{question:string,answer:string}>
     */
    private function bricks_accordion_faqs($raw) {
        $decoded = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
        if (! is_array($decoded) && is_string($raw)) {
            $decoded = json_decode(str_replace('\\/', '/', $raw), true);
        }
        if (! is_array($decoded)) {
            return array();
        }
        $by_id = array();
        $this->index_bricks_elements($decoded, $by_id);
        $items = array();
        $this->walk_bricks_accordions($decoded, $by_id, $items, $this->bricks_children_are_ids($decoded));
        return $items;
    }

    /**
     * @param mixed $nodes  Bricks elements.
     * @param array $by_id  Elements keyed by id.
     */
    private function index_bricks_elements($nodes, &$by_id) {
        if (! is_array($nodes)) {
            return;
        }
        if (isset($nodes['id']) && is_string($nodes['id'])) {
            $by_id[$nodes['id']] = $nodes;
        }
        foreach ($nodes as $node) {
            if (is_array($node)) {
                $this->index_bricks_elements($node, $by_id);
            }
        }
    }

    /**
     * @param mixed $nodes Bricks elements.
     * @return bool
     */
    private function bricks_children_are_ids($nodes) {
        if (! is_array($nodes)) {
            return false;
        }
        $list = (isset($nodes['name']) || isset($nodes['id'])) ? array($nodes) : $nodes;
        foreach ($list as $node) {
            if (! is_array($node)) {
                continue;
            }
            $children = isset($node['children']) && is_array($node['children']) ? $node['children'] : array();
            foreach ($children as $child) {
                if (is_string($child)) {
                    return true;
                }
            }
        }
        return false;
    }

    /**
     * @param mixed $nodes Bricks elements.
     * @param array $by_id Elements keyed by id.
     * @param array $items Collected questions.
     * @param bool  $flat  Children are ids in one list.
     */
    private function walk_bricks_accordions($nodes, $by_id, &$items, $flat) {
        if (! is_array($nodes)) {
            return;
        }
        $list = (isset($nodes['name']) || isset($nodes['id'])) ? array($nodes) : $nodes;
        foreach ($list as $element) {
            if (! is_array($element)) {
                continue;
            }
            $name = (isset($element['name']) && is_string($element['name'])) ? $element['name'] : '';
            if ($name === 'accordion') {
                $this->append_bricks_accordion($element, $by_id, $items);
            }
            if (! $flat) {
                $this->walk_bricks_accordions($this->bricks_children($element, $by_id), $by_id, $items, false);
            }
        }
    }

    /**
     * @param array $element Accordion element.
     * @param array $by_id   Elements keyed by id.
     * @param array $items   Collected questions.
     */
    private function append_bricks_accordion($element, $by_id, &$items) {
        $settings = (isset($element['settings']) && is_array($element['settings'])) ? $element['settings'] : array();
        $pairs = array();
        foreach (array('accordions', 'items') as $key) {
            if (! isset($settings[$key]) || ! is_array($settings[$key]) || $settings[$key] === array()) {
                continue;
            }
            foreach ($settings[$key] as $row) {
                if (! is_array($row)) {
                    continue;
                }
                $question = $this->bricks_row_text($row, array('title', 'heading', 'question'));
                $answer = $this->bricks_row_text($row, array('content', 'text', 'answer', 'description'));
                if ($question === '' || $answer === '') {
                    continue;
                }
                $pairs[] = array(
                    'question' => $question,
                    'answer' => $answer,
                );
            }
            break;
        }
        if ($pairs === array()) {
            $children = $this->bricks_children($element, $by_id);
            $uses_classes = false;
            foreach ($children as $child) {
                $classes = $this->bricks_classes($child);
                if (strpos($classes, 'accordion-title') !== false || strpos($classes, 'accordion-content') !== false) {
                    $uses_classes = true;
                    break;
                }
            }
            if ($uses_classes) {
                $question = '';
                foreach ($children as $child) {
                    $classes = $this->bricks_classes($child);
                    if (strpos($classes, 'accordion-title') !== false) {
                        $question = $this->bricks_visible_text($child, $by_id);
                        continue;
                    }
                    if (strpos($classes, 'accordion-content') === false || $question === '') {
                        continue;
                    }
                    $answer = $this->bricks_visible_text($child, $by_id);
                    if ($answer !== '') {
                        $pairs[] = array(
                            'question' => $question,
                            'answer' => $answer,
                        );
                    }
                    $question = '';
                }
            } else {
                $count = count($children);
                for ($index = 0; $index + 1 < $count; $index += 2) {
                    $question = $this->bricks_visible_text($children[$index], $by_id);
                    $answer = $this->bricks_visible_text($children[$index + 1], $by_id);
                    if ($question === '' || $answer === '') {
                        continue;
                    }
                    $pairs[] = array(
                        'question' => $question,
                        'answer' => $answer,
                    );
                }
            }
        }
        if (count($pairs) < 2) {
            return;
        }
        foreach ($pairs as $pair) {
            $items[] = $pair;
        }
    }

    /**
     * @param array $element Bricks element.
     * @param array $by_id   Elements keyed by id.
     * @return array<int,array>
     */
    private function bricks_children($element, $by_id) {
        $children = array();
        if (isset($element['children']) && is_array($element['children'])) {
            $children = $element['children'];
        } elseif (isset($element['elements']) && is_array($element['elements'])) {
            $children = $element['elements'];
        }
        $resolved = array();
        foreach ($children as $child) {
            if (is_array($child)) {
                $resolved[] = $child;
            } elseif (is_string($child) && isset($by_id[$child]) && is_array($by_id[$child])) {
                $resolved[] = $by_id[$child];
            }
        }
        return $resolved;
    }

    /**
     * @param array $element Bricks element.
     * @return string
     */
    private function bricks_classes($element) {
        $settings = (isset($element['settings']) && is_array($element['settings'])) ? $element['settings'] : array();
        $classes = '';
        foreach (array('_cssClasses', '_cssClass') as $key) {
            if (isset($settings[$key]) && is_string($settings[$key])) {
                $classes .= ' ' . $settings[$key];
            }
        }
        $hidden = (isset($settings['_hidden']) && is_array($settings['_hidden'])) ? $settings['_hidden'] : array();
        foreach (array('_cssClasses', '_cssClass') as $key) {
            if (isset($hidden[$key]) && is_string($hidden[$key])) {
                $classes .= ' ' . $hidden[$key];
            }
        }
        return $classes;
    }

    /**
     * @param array $row    Repeater row.
     * @param array $fields Field names, first match wins.
     * @return string
     */
    private function bricks_row_text($row, $fields) {
        foreach ($fields as $field) {
            if (! isset($row[$field]) || ! is_string($row[$field])) {
                continue;
            }
            $text = trim(wp_strip_all_tags($row[$field]));
            if ($text !== '') {
                return $text;
            }
        }
        return '';
    }

    /**
     * Visible text in a Bricks element. Images and menus are skipped.
     *
     * @param array $element Bricks element.
     * @param array $by_id   Elements keyed by id.
     * @return string
     */
    private function bricks_visible_text($element, $by_id) {
        if (! is_array($element)) {
            return '';
        }
        $name = (isset($element['name']) && is_string($element['name'])) ? $element['name'] : '';
        if ($name === 'accordion' || in_array($name, array('image', 'svg', 'icon', 'video', 'nav-menu', 'nav-nested', 'dropdown', 'logo'), true)) {
            return '';
        }
        $parts = array();
        $settings = (isset($element['settings']) && is_array($element['settings'])) ? $element['settings'] : array();
        if (in_array($name, array('heading', 'text', 'text-basic', 'text-link', 'rich-text'), true)) {
            foreach (array('text', 'content', 'title') as $key) {
                if (! isset($settings[$key]) || ! is_string($settings[$key])) {
                    continue;
                }
                $text = trim(wp_strip_all_tags($settings[$key]));
                if ($text !== '') {
                    $parts[] = $text;
                    break;
                }
            }
        }
        foreach ($this->bricks_children($element, $by_id) as $child) {
            $text = $this->bricks_visible_text($child, $by_id);
            if ($text !== '') {
                $parts[] = $text;
            }
        }
        return trim(implode(' ', $parts));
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
        if (is_admin() || is_feed() || is_singular() || ! $this->schema_is_enabled() || $this->view_is_hidden_from_search()) {
            return;
        }
        if (! is_category() && ! is_tag() && ! is_tax() && ! is_author() && ! is_post_type_archive() && ! is_home() && ! is_date()) {
            return;
        }
        if (is_home() && is_front_page()) {
            return;
        }

        $name = '';
        $description = '';
        $url = '';
        $type = 'CollectionPage';
        $keep_saved_canonical = false;

        if (is_home()) {
            $posts_page = (int) get_option('page_for_posts');
            $name = $posts_page ? get_the_title($posts_page) : get_bloginfo('name');
            $seo_title = $posts_page ? get_post_meta($posts_page, '_aiseo_meta_title', true) : '';
            $blog_title = get_option('aiseo_blog_title', '');
            if (is_string($seo_title) && trim($seo_title) !== '') {
                $name = $seo_title;
            } elseif (is_string($blog_title) && trim($blog_title) !== '') {
                $name = $blog_title;
            }
            $saved = $posts_page ? get_post_meta($posts_page, '_aiseo_meta_description', true) : '';
            if (is_string($saved) && $saved !== '') {
                $description = $saved;
            } else {
                $description = (string) get_option($posts_page ? 'aiseo_blog_description' : 'aiseo_home_description', '');
            }
            if (trim($description) === '' && class_exists('AISEO_Homepage_SEO')) {
                $description = AISEO_Homepage_SEO::posts_page_description($posts_page);
            }
            $posts_url = $posts_page ? get_permalink($posts_page) : home_url('/');
            $url = is_string($posts_url) ? $posts_url : '';
            $custom = $posts_page ? get_post_meta($posts_page, '_aiseo_canonical_url', true) : '';
            if (is_string($custom) && trim($custom) !== '') {
                $same = class_exists('AISEO_Meta') && is_string($posts_url) && $posts_url !== '' && AISEO_Meta::urls_are_same($custom, $posts_url);
                if (! $same && class_exists('AISEO_Meta') && is_string($posts_url) && $posts_url !== '') {
                    return;
                }
                if (! $same) {
                    $url = $custom;
                    $keep_saved_canonical = true;
                }
            }
        } elseif (is_post_type_archive()) {
            $post_type = get_queried_object();
            if (! $post_type instanceof WP_Post_Type) {
                return;
            }
            $name = $post_type->labels->name;
            $description = class_exists('AISEO_Meta') ? AISEO_Meta::post_type_archive_description($post_type) : $post_type->description;
            $archive = get_post_type_archive_link($post_type->name);
            if (! is_string($archive)) {
                return;
            }
            $url = $archive;
            if (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_id')) {
                $shop_id = (int) wc_get_page_id('shop');
                if ($shop_id > 0) {
                    $page_title = get_post_meta($shop_id, '_aiseo_meta_title', true);
                    $page_description = get_post_meta($shop_id, '_aiseo_meta_description', true);
                    $shop_title = get_option('aiseo_shop_title', '');
                    $shop_description = get_option('aiseo_shop_description', '');
                    if (is_string($page_title) && trim($page_title) !== '') {
                        $name = $page_title;
                    } elseif (is_string($shop_title) && trim($shop_title) !== '') {
                        $name = $shop_title;
                    }
                    if (is_string($page_description) && trim($page_description) !== '') {
                        $description = $page_description;
                    } elseif (is_string($shop_description) && trim($shop_description) !== '') {
                        $description = $shop_description;
                    } elseif (trim(wp_strip_all_tags((string) $description)) === '' && class_exists('AISEO_Shop_SEO')) {
                        $shop_fallback = (new AISEO_Shop_SEO())->fallback_description();
                        if ($shop_fallback !== '') {
                            $description = $shop_fallback;
                        }
                    }
                    $custom = get_post_meta($shop_id, '_aiseo_canonical_url', true);
                    $shop_link = get_permalink($shop_id);
                    if (is_string($custom) && trim($custom) !== '') {
                        $same = class_exists('AISEO_Meta') && is_string($shop_link) && $shop_link !== '' && AISEO_Meta::urls_are_same($custom, $shop_link);
                        if (! $same && class_exists('AISEO_Meta') && is_string($shop_link) && $shop_link !== '') {
                            return;
                        }
                        if (! $same) {
                            $url = $custom;
                            $keep_saved_canonical = true;
                        }
                    } elseif (is_string($shop_link) && $shop_link !== '') {
                        $url = $shop_link;
                    }
                }
            }
        } elseif (is_author()) {
            $user = get_queried_object();
            if (! $user instanceof WP_User) {
                return;
            }
            $type = 'ProfilePage';
            $name = $user->display_name;
            $description = class_exists('AISEO_Meta') ? AISEO_Meta::author_archive_description($user) : '';
            $url = get_author_posts_url($user->ID);
        } elseif (is_date() && class_exists('AISEO_Meta')) {
            $name = AISEO_Meta::date_archive_label();
            $description = AISEO_Meta::date_archive_description();
            $url = AISEO_Meta::date_archive_url();
        } else {
            $term = get_queried_object();
            if (! $term instanceof WP_Term) {
                return;
            }
            $meta = class_exists('AISEO_Taxonomy_SEO') ? (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy) : array();
            $name = $term->name;
            $description = ! empty($meta['description']) ? $meta['description'] : '';
            if ($term->taxonomy === 'product_cat' && ! empty($meta['title'])) {
                $name = $meta['title'];
            }
            if ($description === '' && class_exists('AISEO_Title_Templates')) {
                $description = (new AISEO_Title_Templates())->format_term_description($term);
            }
            if ($description === '') {
                $description = $term->description;
            }
            $term_link = get_term_link($term);
            if (is_wp_error($term_link)) {
                return;
            }
            $custom_canonical = isset($meta['canonical']) && is_string($meta['canonical']) ? trim($meta['canonical']) : '';
            if ($custom_canonical !== '' && class_exists('AISEO_Meta') && ! AISEO_Meta::urls_are_same($custom_canonical, $term_link)) {
                return;
            }
            $url = $term_link;
        }

        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        if ($paged > 1 && ! $keep_saved_canonical) {
            $url = get_pagenum_link($paged);
        }
        if (class_exists('AISEO_Meta')) {
            $url = AISEO_Meta::clean_canonical_url($url);
        }
        $url = esc_url($url);
        if ($name === '' || $url === '') {
            return;
        }
        $description = is_string($description) ? wp_strip_all_tags($description) : '';
        if (class_exists('AISEO_Meta')) {
            $description = AISEO_Meta::description_for_page($description);
        }
        $name = $this->later_page_label($name, true);

        $items = array();
        $position = 1;
        global $wp_query;
        $archive_posts = ($wp_query instanceof WP_Query) ? $wp_query->posts : array();
        $title_templates = class_exists('AISEO_Title_Templates') ? new AISEO_Title_Templates() : null;
        foreach ($archive_posts as $archive_post) {
            if (! $archive_post instanceof WP_Post) {
                continue;
            }
            if (class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($archive_post->ID) || AISEO_Meta::canonical_points_elsewhere($archive_post))) {
                continue;
            }
            $permalink = get_permalink($archive_post);
            if (! $permalink) {
                continue;
            }
            $item_name = get_post_meta($archive_post->ID, '_aiseo_meta_title', true);
            if (! is_string($item_name) || trim($item_name) === '') {
                $item_name = $title_templates ? $title_templates->format_post_title($archive_post) : '';
                if (! is_string($item_name) || $item_name === '') {
                    $item_name = $archive_post->post_title;
                }
            }
            $items[] = array(
                '@type' => 'ListItem',
                'position' => $position,
                'name' => $item_name,
                'url' => $permalink,
            );
            $position++;
        }

        $graph = array(
            array(
                '@type' => $type,
                'name' => $name,
                'url' => $url,
                'isPartOf' => array(
                    '@type' => 'WebSite',
                    'name' => get_bloginfo('name'),
                    'url' => home_url('/'),
                ),
            ),
            array(
                '@type' => 'BreadcrumbList',
                'itemListElement' => $this->breadcrumb_later_page($this->archive_breadcrumb_items(isset($term) ? $term : null, $name, $url)),
            ),
        );
        if ($description !== '') {
            $graph[0]['description'] = $description;
        }
        $language = $this->schema_language();
        if ($language !== '') {
            $graph[0]['inLanguage'] = $language;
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
        if (is_admin() || is_feed() || is_singular() || ! $this->schema_is_enabled() || $this->view_is_hidden_from_search()) {
            return;
        }
        if (! is_front_page()) {
            return;
        }
        $graph = $this->site_graph_nodes();
        if (is_home() && class_exists('AISEO_Homepage_SEO') && isset($graph[0]) && is_array($graph[0]) && empty($graph[0]['description'])) {
            $description = AISEO_Homepage_SEO::latest_posts_description();
            if ($description !== '' && class_exists('AISEO_Meta')) {
                $description = AISEO_Meta::description_for_page($description);
            }
            if ($description !== '') {
                $graph[0]['description'] = $description;
            }
        }
        $this->echo_graph($graph);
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
        $description = wp_strip_all_tags(get_bloginfo('description'));
        if ($description !== '') {
            $website['description'] = $description;
        }
        $language = $this->schema_language();
        if ($language !== '') {
            $website['inLanguage'] = $language;
        }
        $organization = $this->generate_organization_schema();
        $organization['@id'] = $this->site_entity_id();
        $website['publisher'] = array('@id' => $organization['@id']);
        return array($website, $organization);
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
        $clean = array();
        foreach ($graph as $node) {
            if (! is_array($node)) {
                continue;
            }
            unset($node['@context']);
            $clean[] = $node;
        }
        if (! $clean) {
            return;
        }
        $json = wp_json_encode(
            array(
                '@context' => 'https://schema.org',
                '@graph' => $clean,
            ),
            JSON_UNESCAPED_SLASHES | JSON_UNESCAPED_UNICODE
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
        $language = $this->schema_language();
        if ($language !== '') {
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
            $word_count = str_word_count(AISEO_Helpers::post_plain_text($post));
            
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
            'url' => $this->schema_entity_url($post),
            'datePublished' => get_the_date('c', $post->ID),
            'dateModified' => get_the_modified_date('c', $post->ID),
            'author' => $this->generate_author_schema($post),
            'mainEntityOfPage' => array(
                '@type' => 'WebPage',
                '@id' => $this->current_page_url($post),
            ),
        );
        
        // Add image if available
        $image = $this->get_post_image($post->ID);
        if ($image) {
            $schema['image'] = $image;
        }
        
        // Add word count
        $word_count = str_word_count(AISEO_Helpers::post_plain_text($post));
        $schema['wordCount'] = $word_count;
        
        $category = class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::primary_category($post->ID) : null;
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
            'url' => $this->schema_entity_url($post),
            'datePublished' => get_the_date('c', $post->ID),
            'dateModified' => get_the_modified_date('c', $post->ID),
            'author' => $this->generate_author_schema($post),
            'mainEntityOfPage' => array(
                '@type' => 'WebPage',
                '@id' => $this->current_page_url($post),
            ),
        );
        
        // Add image if available
        $image = $this->get_post_image($post->ID);
        if ($image) {
            $schema['image'] = $image;
        }
        
        // Add word count
        $word_count = str_word_count(AISEO_Helpers::post_plain_text($post));
        $schema['wordCount'] = $word_count;

        $category = class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::primary_category($post->ID) : null;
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
            'url' => $this->current_page_url($post),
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
     * Featured, gallery, and variation image URLs for a product.
     *
     * @param WP_Post    $post    Product post.
     * @param WC_Product $product Product.
     * @return array
     */
    private function product_image_urls($post, $product) {
        $urls = array();
        $add = function ($url) use (&$urls) {
            if (count($urls) >= 10 || !is_string($url) || $url === '' || in_array($url, $urls, true)) {
                return;
            }
            $urls[] = $url;
        };
        $featured = $this->get_post_image($post->ID);
        if (is_array($featured) && !empty($featured['url']) && is_string($featured['url'])) {
            $add($featured['url']);
        }
        if ($product && method_exists($product, 'get_gallery_image_ids')) {
            foreach ($product->get_gallery_image_ids() as $attachment_id) {
                $add(wp_get_attachment_image_url((int) $attachment_id, 'full'));
            }
        }
        if ($product && method_exists($product, 'is_type') && $product->is_type('variable') && method_exists($product, 'get_children') && function_exists('wc_get_product')) {
            foreach ($product->get_children() as $child_id) {
                $child = wc_get_product($child_id);
                if ($child && method_exists($child, 'get_image_id')) {
                    $add(wp_get_attachment_image_url((int) $child->get_image_id(), 'full'));
                }
            }
        }
        return $urls;
    }

    /**
     * WooCommerce Product schema when the shop plugin is active.
     *
     * @param WP_Post $post Product post.
     * @return array
     */
    private function generate_product_schema($post) {
        if (! function_exists('wc_get_product')) {
            return $this->generate_webpage_schema($post);
        }
        $product = wc_get_product($post->ID);
        if (! $product) {
            return $this->generate_webpage_schema($post);
        }

        $product_url = class_exists('AISEO_Meta') ? AISEO_Meta::canonical_url($post) : '';
        if (!is_string($product_url) || $product_url === '') {
            $product_url = get_permalink($post->ID);
        }
        $schema = array(
            '@type' => 'Product',
            'name' => $product->get_name(),
            'description' => $this->get_seo_description($post),
            'url' => $product_url,
        );
        $sku = $product->get_sku();
        if (is_string($sku) && $sku !== '') {
            $schema['sku'] = $sku;
        }
        $brand = self::product_brand_name($post->ID, $product);
        if (is_string($brand) && trim($brand) !== '') {
            $schema['brand'] = array(
                '@type' => 'Brand',
                'name' => wp_strip_all_tags($brand),
            );
        }
        foreach (array('color', 'size', 'material', 'mpn') as $attr) {
            $value = $product->get_attribute($attr);
            if (is_string($value) && trim($value) !== '') {
                $schema[$attr] = wp_strip_all_tags($value);
            }
        }
        $gtin = '';
        if (method_exists($product, 'get_global_unique_id')) {
            $stored_gtin = $product->get_global_unique_id();
            if (is_string($stored_gtin)) {
                $gtin = $stored_gtin;
            }
        }
        if ($gtin === '') {
            $fallback_gtin = get_post_meta($post->ID, '_aiseo_product_gtin', true);
            $gtin = is_string($fallback_gtin) ? $fallback_gtin : '';
        }
        if ($gtin !== '') {
            $schema['gtin'] = $gtin;
        }
        $images = $this->product_image_urls($post, $product);
        if (count($images) > 1) {
            $schema['image'] = $images;
        } else {
            $image = $this->get_post_image($post->ID);
            if ($image) {
                $schema['image'] = $image;
            } elseif ($images) {
                $schema['image'] = $images[0];
            }
        }

        $availability = 'https://schema.org/OutOfStock';
        if (method_exists($product, 'is_on_backorder') && $product->is_on_backorder()) {
            $availability = 'https://schema.org/BackOrder';
        } elseif ($product->is_in_stock()) {
            $availability = 'https://schema.org/InStock';
        }
        $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : 'USD';
        $offer = array();
        if ($product->is_type('variable') && method_exists($product, 'get_variation_price')) {
            $low = $product->get_variation_price('min', true);
            $high = $product->get_variation_price('max', true);
            if (is_numeric($low) && is_numeric($high)) {
                $offer = array(
                    '@type' => 'AggregateOffer',
                    'url' => $product_url,
                    'lowPrice' => (string) $low,
                    'highPrice' => (string) $high,
                    'priceCurrency' => $currency,
                    'availability' => $availability,
                );
                if (method_exists($product, 'get_visible_children')) {
                    $children = $product->get_visible_children();
                    if (is_array($children) && $children) {
                        $offer['offerCount'] = count($children);
                    }
                }
            }
        } elseif ($product->is_type('grouped') && method_exists($product, 'get_children') && function_exists('wc_get_product')) {
            $low = null;
            $high = null;
            $priced = 0;
            foreach ($product->get_children() as $child_id) {
                $child = wc_get_product($child_id);
                if (!$child || !method_exists($child, 'get_price')) {
                    continue;
                }
                $child_price = $child->get_price();
                if ($child_price === '' || $child_price === null || !is_numeric($child_price)) {
                    continue;
                }
                $priced++;
                if ($low === null || (float) $child_price < (float) $low) {
                    $low = (string) $child_price;
                }
                if ($high === null || (float) $child_price > (float) $high) {
                    $high = (string) $child_price;
                }
            }
            if ($low !== null && $high !== null) {
                $offer = array(
                    '@type' => 'AggregateOffer',
                    'url' => $product_url,
                    'lowPrice' => $low,
                    'highPrice' => $high,
                    'priceCurrency' => $currency,
                    'availability' => $availability,
                    'offerCount' => $priced,
                );
            }
        } else {
            $price = $product->get_price();
            if ($price !== '' && $price !== null && is_numeric($price)) {
                $offer = array(
                    '@type' => 'Offer',
                    'url' => $product_url,
                    'price' => (string) $price,
                    'availability' => $availability,
                    'priceCurrency' => $currency,
                );
            }
        }
        if ($offer && method_exists($product, 'is_on_sale') && $product->is_on_sale() && method_exists($product, 'get_date_on_sale_to')) {
            $sale_to = $product->get_date_on_sale_to();
            if (is_object($sale_to) && method_exists($sale_to, 'date')) {
                $offer['priceValidUntil'] = $sale_to->date('Y-m-d');
            }
        }
        if ($offer) {
            $schema['offers'] = $offer;
        }

        $rating_count = (int) $product->get_rating_count();
        $average = (float) $product->get_average_rating();
        if ($rating_count > 0 && $average > 0) {
            $schema['aggregateRating'] = array(
                '@type' => 'AggregateRating',
                'ratingValue' => (string) $average,
                'reviewCount' => $rating_count,
            );
        }

        return $schema;
    }

    /**
     * Brand name from the product brand taxonomy, a brand attribute, or the extra field.
     *
     * @param int             $post_id Product ID.
     * @param WC_Product|null $product Product.
     * @return string
     */
    public static function product_brand_name($post_id, $product = null) {
        $post_id = (int) $post_id;
        if ($post_id > 0 && taxonomy_exists('product_brand')) {
            $terms = get_the_terms($post_id, 'product_brand');
            if (is_array($terms)) {
                foreach ($terms as $term) {
                    if ($term instanceof WP_Term && is_string($term->name) && trim($term->name) !== '') {
                        return $term->name;
                    }
                }
            }
        }
        if ($product && method_exists($product, 'get_attribute')) {
            $attribute = $product->get_attribute('brand');
            if (is_string($attribute) && trim($attribute) !== '') {
                return $attribute;
            }
        }
        $saved = get_post_meta($post_id, '_aiseo_product_brand', true);
        return is_string($saved) ? $saved : '';
    }

    /**
     * Brand and GTIN fields when WooCommerce does not already store them.
     */
    public function product_identifier_fields() {
        if (!function_exists('woocommerce_wp_text_input')) {
            return;
        }
        global $post;
        if (!$post instanceof WP_Post || !function_exists('wc_get_product')) {
            return;
        }
        $product = wc_get_product($post->ID);
        if (!$product) {
            return;
        }
        if (class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy') {
            return;
        }
        $brand = taxonomy_exists('product_brand') ? 'set' : $product->get_attribute('brand');
        if (!taxonomy_exists('product_brand') && (!is_string($brand) || trim($brand) === '')) {
            woocommerce_wp_text_input(array(
                'id' => '_aiseo_product_brand',
                'label' => __('Brand', 'seo-wordpress'),
                'description' => __('Shown in Product schema. Hidden when WooCommerce already has a brand.', 'seo-wordpress'),
                'desc_tip' => true,
                'value' => get_post_meta($post->ID, '_aiseo_product_brand', true),
            ));
        }
        $gtin = method_exists($product, 'get_global_unique_id') ? $product->get_global_unique_id() : '';
        if (!is_string($gtin) || $gtin === '') {
            woocommerce_wp_text_input(array(
                'id' => '_aiseo_product_gtin',
                'label' => __('GTIN', 'seo-wordpress'),
                'description' => __('Shown in Product schema. Hidden when WooCommerce already has a GTIN.', 'seo-wordpress'),
                'desc_tip' => true,
                'value' => get_post_meta($post->ID, '_aiseo_product_gtin', true),
            ));
        }
    }

    /**
     * Save brand and GTIN entered on the product inventory panel.
     *
     * @param WC_Product $product Product being saved.
     */
    public function save_product_identifiers($product) {
        if (!is_object($product) || !method_exists($product, 'get_id') || !method_exists($product, 'update_meta_data')) {
            return;
        }
        $product_id = (int) $product->get_id();
        if ($product_id < 1 || !current_user_can('edit_post', $product_id)) {
            return;
        }
        $nonce = isset($_POST['woocommerce_meta_nonce']) ? sanitize_text_field(wp_unslash($_POST['woocommerce_meta_nonce'])) : '';
        if ($nonce === '' || !wp_verify_nonce($nonce, 'woocommerce_save_data')) {
            return;
        }
        if (isset($_POST['_aiseo_product_brand'])) {
            $product->update_meta_data('_aiseo_product_brand', sanitize_text_field(wp_unslash($_POST['_aiseo_product_brand'])));
        }
        if (isset($_POST['_aiseo_product_gtin'])) {
            $gtin = preg_replace('/[^0-9]/', '', sanitize_text_field(wp_unslash($_POST['_aiseo_product_gtin'])));
            $product->update_meta_data('_aiseo_product_gtin', is_string($gtin) ? substr($gtin, 0, 14) : '');
        }
    }
    
    /**
     * Generate Organization schema
     *
     * @return array Schema data
     */
    private function generate_organization_schema() {
        $person = $this->site_person_user();
        $same_as = array();
        if ($person) {
            $person_url = $this->author_public_url($person);
            $schema = array(
                '@type' => 'Person',
                'name' => $person->display_name,
            );
            if ($person_url !== '') {
                $schema['url'] = $person_url;
            }
            $website = $person->user_url;
            if (is_string($website) && wp_http_validate_url($website) && ($person_url === '' || untrailingslashit($website) !== untrailingslashit($person_url))) {
                $same_as[] = $website;
            }
        } else {
            $schema = array(
                '@type' => 'Organization',
                'name' => get_bloginfo('name'),
                'url' => get_site_url(),
            );
        }

        $details = get_option('aiseo_organization_details', array());
        if (!is_array($details)) {
            $details = array();
        }
        if (!$person && !empty($details['name'])) {
            $schema['name'] = $details['name'];
        }
        if (!$person && !empty($details['legal_name'])) {
            $schema['legalName'] = $details['legal_name'];
        }
        if (!$person) {
            $logo_id = !empty($details['logo_id']) ? absint($details['logo_id']) : (int) get_theme_mod('custom_logo');
            if ($logo_id) {
                $logo = $this->image_object_from_attachment($logo_id);
                if ($logo) {
                    $schema['logo'] = $logo;
                }
            }
        }
        if (!empty($details['phone'])) {
            $schema['telephone'] = $details['phone'];
        }
        if (!empty($details['email']) && is_email($details['email'])) {
            $schema['email'] = $details['email'];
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
        
        return $schema;
    }
    
    /**
     * BCP 47 language of the current page, including the active translation.
     *
     * @return string
     */
    private function schema_language() {
        if (class_exists('AISEO_Multilingual')) {
            $languages = (new AISEO_Multilingual())->get_languages();
            if (is_array($languages)) {
                foreach ($languages as $language) {
                    if (! is_array($language) || empty($language['active'])) {
                        continue;
                    }
                    $code = '';
                    if (! empty($language['locale']) && is_string($language['locale'])) {
                        $code = $language['locale'];
                    } elseif (! empty($language['code']) && is_string($language['code'])) {
                        $code = $language['code'];
                    }
                    $code = strtolower(str_replace('_', '-', trim($code)));
                    if ($code !== '' && $code !== 'x-default') {
                        return $code;
                    }
                }
            }
        }
        $language = get_bloginfo('language');
        return is_string($language) ? $language : '';
    }

    /**
     * Public address for a person. The author archive is used only when search may index it.
     *
     * @param WP_User $user User.
     * @return string
     */
    private function author_public_url($user) {
        if (! $user instanceof WP_User) {
            return '';
        }
        $hidden = false;
        if (class_exists('AISEO_Robots')) {
            $settings = (new AISEO_Robots())->get_settings();
            $hidden = ! empty($settings['noindex_author_archives']);
        }
        if (! $hidden && in_array(get_user_meta($user->ID, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
            $hidden = true;
        }
        if (! $hidden) {
            $archive = get_author_posts_url($user->ID);
            if (is_string($archive) && $archive !== '') {
                return $archive;
            }
        }
        $website = $user->user_url;
        if (is_string($website) && wp_http_validate_url($website)) {
            return $website;
        }
        return '';
    }

    /**
     * Generate Author/Person schema
     *
     * @param WP_Post $post Post object
     * @return array Schema data
     */
    private function generate_author_schema($post) {
        $author_id = $post->post_author;
        $author = get_userdata($author_id);
        
        if (!$author) {
            return array(
                '@type' => 'Person',
                'name' => 'Unknown',
            );
        }
        
        $author_url = $this->author_public_url($author);
        $schema = array(
            '@type' => 'Person',
            'name' => $author->display_name,
        );
        if ($author_url !== '') {
            $schema['url'] = $author_url;
        }

        $website = $author->user_url;
        if (is_string($website) && wp_http_validate_url($website) && ($author_url === '' || untrailingslashit($website) !== untrailingslashit($author_url))) {
            $schema['sameAs'] = array($website);
        }
        $avatar = get_avatar_data($author_id, array('size' => 256));
        if (!empty($avatar['found_avatar']) && !empty($avatar['url']) && wp_http_validate_url($avatar['url'])) {
            $schema['image'] = $avatar['url'];
        }
        
        $description = get_user_meta($author_id, 'description', true);
        if (is_string($description) && trim($description) !== '') {
            $schema['description'] = wp_strip_all_tags($description);
        }
        
        return $schema;
    }
    
    /**
     * A category or tag that search is told to ignore, or that points at another address.
     *
     * @param WP_Term $term Term.
     * @return bool
     */
    private function term_hidden_from_search($term) {
        if (! $term instanceof WP_Term) {
            return true;
        }
        if (class_exists('AISEO_Robots')) {
            $settings = (new AISEO_Robots())->get_settings();
            if ($term->taxonomy === 'category' && ! empty($settings['noindex_categories'])) {
                return true;
            }
            if ($term->taxonomy === 'post_tag' && ! empty($settings['noindex_tags'])) {
                return true;
            }
        }
        if (! class_exists('AISEO_Taxonomy_SEO')) {
            return false;
        }
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
        if (! empty($meta['noindex'])) {
            return true;
        }
        $custom = isset($meta['canonical']) && is_string($meta['canonical']) ? trim($meta['canonical']) : '';
        if ($custom === '') {
            return false;
        }
        $link = get_term_link($term);
        if (is_wp_error($link) || ! is_string($link) || $link === '') {
            return true;
        }
        return class_exists('AISEO_Meta') && ! AISEO_Meta::urls_are_same($custom, $link);
    }

    /**
     * Archive breadcrumb items, in the same order as the trail on the page.
     *
     * @param WP_Term|null $term Current term, when this is a taxonomy archive.
     * @param string       $name Current archive name.
     * @param string       $url  Current archive URL.
     * @return array
     */
    private function archive_breadcrumb_items($term, $name, $url) {
        $items = array(
            array(
                '@type' => 'ListItem',
                'position' => 1,
                'name' => $this->breadcrumb_home_name(),
                'item' => home_url('/'),
            ),
        );
        $position = 2;
        if ($term instanceof WP_Term) {
            if ($term->taxonomy === 'product_cat' && function_exists('wc_get_page_id') && class_exists('AISEO_Breadcrumbs')) {
                $shop_id = (int) wc_get_page_id('shop');
                $shop = $shop_id > 0 ? get_post($shop_id) : null;
                $shop_hidden = $shop instanceof WP_Post && class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($shop->ID) || AISEO_Meta::canonical_points_elsewhere($shop));
                if ($shop instanceof WP_Post && ! $shop_hidden) {
                    $items[] = array(
                        '@type' => 'ListItem',
                        'position' => $position++,
                        'name' => AISEO_Breadcrumbs::post_title($shop),
                        'item' => get_permalink($shop->ID),
                    );
                }
            }
            foreach (array_reverse(get_ancestors($term->term_id, $term->taxonomy)) as $parent_id) {
                $this->push_breadcrumb_term($items, $position, get_term($parent_id, $term->taxonomy));
            }
            $link = get_term_link($term);
            $items[] = array(
                '@type' => 'ListItem',
                'position' => $position,
                'name' => $term->name,
                'item' => (is_wp_error($link) || ! is_string($link) || $link === '') ? $url : $link,
            );
            return $items;
        }
        if (is_date()) {
            $year = (int) get_query_var('year');
            $month = (int) get_query_var('monthnum');
            $day = (int) get_query_var('day');
            if ($year && (is_month() || is_day())) {
                $items[] = array(
                    '@type' => 'ListItem',
                    'position' => $position++,
                    'name' => (string) $year,
                    'item' => get_year_link($year),
                );
            }
            if ($year && $month && is_day()) {
                $items[] = array(
                    '@type' => 'ListItem',
                    'position' => $position++,
                    'name' => date_i18n('F', mktime(0, 0, 0, $month, 1, $year)),
                    'item' => get_month_link($year, $month),
                );
            }
            if (is_day() && $day) {
                $name = (string) $day;
            } elseif (is_month() && $month && $year) {
                $name = date_i18n('F', mktime(0, 0, 0, $month, 1, $year));
            } elseif ($year) {
                $name = (string) $year;
            }
        }
        if (is_home() && ! (int) get_option('page_for_posts')) {
            $name = __('Blog', 'seo-wordpress');
        }
        if (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_id') && class_exists('AISEO_Breadcrumbs')) {
            $shop_id = (int) wc_get_page_id('shop');
            if ($shop_id > 0) {
                $name = AISEO_Breadcrumbs::post_title($shop_id);
            }
        }
        $items[] = array(
            '@type' => 'ListItem',
            'position' => $position,
            'name' => $name,
            'item' => $url,
        );
        return $items;
    }

    /**
     * Add a category and its visible parents, in the same order as the page trail.
     *
     * @param array        $breadcrumbs Crumbs.
     * @param int          $position    Next position.
     * @param WP_Term|null $term        Term.
     */
    private function push_breadcrumb_ancestors(&$breadcrumbs, &$position, $term) {
        if (! $term instanceof WP_Term) {
            return;
        }
        $parents = array_reverse(get_ancestors($term->term_id, $term->taxonomy));
        foreach ($parents as $parent_id) {
            $parent = get_term($parent_id, $term->taxonomy);
            $this->push_breadcrumb_term($breadcrumbs, $position, $parent);
        }
        $this->push_breadcrumb_term($breadcrumbs, $position, $term);
    }

    /**
     * Add one visible category crumb.
     *
     * @param array   $breadcrumbs Crumbs.
     * @param int     $position    Next position.
     * @param WP_Term $term        Term.
     */
    private function push_breadcrumb_term(&$breadcrumbs, &$position, $term) {
        if (! $term instanceof WP_Term || is_wp_error($term) || $this->term_hidden_from_search($term)) {
            return;
        }
        $link = get_term_link($term);
        if (is_wp_error($link) || ! is_string($link) || $link === '') {
            return;
        }
        $breadcrumbs[] = array(
            '@type' => 'ListItem',
            'position' => $position++,
            'name' => $term->name,
            'item' => $link,
        );
    }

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

    /**
     * On page 2 or later, name the current page and point the previous crumb at page 1.
     *
     * @param array $items Breadcrumb list items.
     * @return array
     */
    private function breadcrumb_later_page($items) {
        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        if ($paged < 2 || ! is_array($items) || ! $items) {
            return $items;
        }
        $last = count($items) - 1;
        $current = $this->breadcrumb_page_url($paged);
        $first = $this->breadcrumb_page_url(1);
        $item_url = isset($items[$last]['item']) ? (string) $items[$last]['item'] : '';
        $points_here = ! is_string($current) || $current === '' || $item_url === '' || $this->breadcrumb_urls_match($item_url, $current);
        if ($points_here && is_string($first) && $first !== '') {
            $items[$last]['item'] = $first;
        }
        $position = isset($items[$last]['position']) ? ((int) $items[$last]['position'] + 1) : ($last + 2);
        $page_item = array(
            '@type' => 'ListItem',
            'position' => $position,
            'name' => sprintf(
                /* translators: %d: page number. */
                __('Page %d', 'seo-wordpress'),
                $paged
            ),
        );
        if (is_string($current) && $current !== '') {
            $page_item['item'] = $current;
        }
        $items[] = $page_item;
        return $items;
    }

    /**
     * Address of one page in this view. A split post uses /2/, not the archive page base.
     *
     * @param int $page Page number.
     * @return string
     */
    private function breadcrumb_page_url($page) {
        $page = (int) $page;
        if (is_singular()) {
            $post = get_queried_object();
            if ($post instanceof WP_Post) {
                $link = get_permalink($post);
                if (!is_string($link) || $link === '') {
                    return '';
                }
                if ($page < 2) {
                    return $link;
                }
                $view = max((int) get_query_var('page'), (int) get_query_var('paged'));
                if ($page === $view && class_exists('AISEO_Meta')) {
                    $canonical = AISEO_Meta::canonical_url($post);
                    if (is_string($canonical) && $canonical !== '') {
                        return $canonical;
                    }
                }
                if (get_option('permalink_structure') === '') {
                    return add_query_arg('page', $page, $link);
                }
                global $wp_rewrite;
                if ('page' === get_option('show_on_front') && (int) get_option('page_on_front') === (int) $post->ID) {
                    $base = ($wp_rewrite instanceof WP_Rewrite && is_string($wp_rewrite->pagination_base) && $wp_rewrite->pagination_base !== '')
                        ? $wp_rewrite->pagination_base
                        : 'page';
                    $suffix = $base . '/' . $page;
                } else {
                    $suffix = (string) $page;
                }
                return trailingslashit($link) . user_trailingslashit($suffix, 'single_paged');
            }
        }
        $url = get_pagenum_link(max(1, $page));
        return is_string($url) ? $url : '';
    }

    /**
     * @param string $left  URL.
     * @param string $right URL.
     * @return bool
     */
    private function breadcrumb_urls_match($left, $right) {
        if (class_exists('AISEO_Meta')) {
            return AISEO_Meta::urls_are_same($left, $right);
        }
        return untrailingslashit($left) === untrailingslashit($right);
    }

    /**
     * Generate BreadcrumbList schema.
     *
     * @param WP_Post $post Post object.
     * @return array
     */
    private function generate_breadcrumb_schema($post) {
        $breadcrumbs = array();
        
        // Home
        $breadcrumbs[] = array(
            '@type' => 'ListItem',
            'position' => 1,
            'name' => $this->breadcrumb_home_name(),
            'item' => get_site_url(),
        );
        
        $position = 2;
        
        // Add categories for posts
        if ($post->post_type === 'post') {
            $category = class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::primary_category($post->ID) : null;
            $this->push_breadcrumb_ancestors($breadcrumbs, $position, $category);
        } elseif ($post->post_type === 'product' && class_exists('AISEO_Breadcrumbs')) {
            if (function_exists('wc_get_page_id')) {
                $shop_id = (int) wc_get_page_id('shop');
                $shop = $shop_id > 0 ? get_post($shop_id) : null;
                $shop_hidden = $shop instanceof WP_Post && class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($shop->ID) || AISEO_Meta::canonical_points_elsewhere($shop));
                if ($shop instanceof WP_Post && !$shop_hidden) {
                    $breadcrumbs[] = array(
                        '@type' => 'ListItem',
                        'position' => $position++,
                        'name' => AISEO_Breadcrumbs::post_title($shop),
                        'item' => get_permalink($shop->ID),
                    );
                }
            }
            $this->push_breadcrumb_ancestors($breadcrumbs, $position, AISEO_Breadcrumbs::primary_product_category($post->ID));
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
                if (class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($parent->ID) || AISEO_Meta::canonical_points_elsewhere($parent))) {
                    continue;
                }
                $breadcrumbs[] = array(
                    '@type' => 'ListItem',
                    'position' => $position++,
                    'name' => class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::post_title($parent) : $parent->post_title,
                    'item' => get_permalink($parent->ID),
                );
            }
        }
        
        // Current page
        $breadcrumbs[] = array(
            '@type' => 'ListItem',
            'position' => $position,
            'name' => class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::post_title($post) : $post->post_title,
            'item' => get_permalink($post->ID),
        );
        $breadcrumbs = $this->breadcrumb_later_page($breadcrumbs);
        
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
        $content = $this->markup_with_lists($post);
        if ($content === '') {
            return false;
        }
        if (preg_match_all('/<ol\b[^>]*>(.*?)<\/ol>/is', $content, $lists)) {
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
        $markup = $this->markup_with_lists($post);
        $ingredients = $this->list_item_texts($markup, 'ul');
        $steps = $this->list_item_texts($markup, 'ol');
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
        $image = $this->schema_image_url($post);
        if ($image !== '') {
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

    /**
     * Event markup from post meta, with organisation address as location fallback.
     *
     * @param WP_Post $post Post.
     * @return array|false
     */
    private function event_from_post($post) {
        $start = get_post_meta($post->ID, '_aiseo_event_start', true);
        $start_iso = '';
        if (is_string($start) && preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}$/', $start)) {
            $timestamp = strtotime($start);
            if ($timestamp) {
                $start_iso = gmdate('c', $timestamp);
            }
        }
        if ($start_iso === '') {
            $start_iso = get_post_time('c', true, $post);
        }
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
        $image = $this->schema_image_url($post);
        if ($image !== '') {
            $schema['image'] = $image;
        }
        return $schema;
    }

    /**
     * Post body plus Elementor or Bricks HTML that contains a list.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private function markup_with_lists($post) {
        $content = is_string($post->post_content) ? $post->post_content : '';
        if (class_exists('AISEO_Helpers')) {
            $builder = AISEO_Helpers::builder_list_markup($post->ID);
            if ($builder !== '') {
                $content .= "\n" . $builder;
            }
        }
        return $content;
    }

    /**
     * Featured image, then a content or builder image.
     *
     * @param WP_Post $post Post.
     * @return string
     */
    private function schema_image_url($post) {
        $image = $this->get_post_image($post->ID);
        if (!is_array($image) || empty($image['url']) || !is_string($image['url'])) {
            return '';
        }
        return $image['url'];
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
        $url = $this->current_page_url($post);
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
            return AISEO_Meta::title_for_later_page($seo_title);
        }

        if (class_exists('AISEO_Homepage_SEO')) {
            $home_title = AISEO_Homepage_SEO::saved_front_title($post);
            if ($home_title !== '') {
                return AISEO_Meta::title_for_later_page($home_title);
            }
        }

        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_title($post);
            if ($formatted !== '') {
                return AISEO_Meta::title_for_later_page($formatted);
            }
        }

        $site_name = get_bloginfo('name');
        return AISEO_Meta::title_for_later_page($post->post_title . ' - ' . $site_name);
    }
    
    /**
     * Get SEO description for post
     *
     * @param WP_Post $post Post object
     * @return string SEO description
     */
    private function get_seo_description($post) {
        // Check for custom SEO description
        $seo_description = get_post_meta($post->ID, '_aiseo_meta_description', true);
        
        if (!empty($seo_description)) {
            return AISEO_Meta::description_for_page($seo_description);
        }

        if (class_exists('AISEO_Homepage_SEO')) {
            $home_description = AISEO_Homepage_SEO::saved_front_description($post);
            if ($home_description !== '') {
                return AISEO_Meta::description_for_page($home_description);
            }
        }

        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_description($post);
            if ($formatted !== '') {
                return AISEO_Meta::description_for_page($formatted);
            }
        }
        
        // Fallback to excerpt or content
        if (!empty($post->post_excerpt)) {
            return AISEO_Meta::description_for_page(AISEO_Helpers::truncate_text($post->post_excerpt, 160));
        }
        
        return AISEO_Meta::description_for_page(AISEO_Helpers::truncate_text(AISEO_Helpers::post_plain_text($post), 160));
    }

    /**
     * A later page names itself once. A title uses the title separator.
     *
     * @param string $text           Title or description.
     * @param bool   $with_separator Whether to insert the title separator.
     * @return string
     */
    private function later_page_label($text, $with_separator) {
        $text = is_string($text) ? trim(wp_strip_all_tags($text)) : '';
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($page < 2 || $text === '') {
            return $text;
        }
        $suffix = sprintf(
            /* translators: %d: page number. */
            __('Page %d', 'seo-wordpress'),
            $page
        );
        if (stripos($text, $suffix) !== false) {
            return $text;
        }
        if (!$with_separator) {
            return $text . ' ' . $suffix;
        }
        $separator = '|';
        if (class_exists('AISEO_Title_Templates')) {
            $templates = (new AISEO_Title_Templates())->get_templates();
            if (!empty($templates['separator']) && is_string($templates['separator'])) {
                $separator = $templates['separator'];
            }
        }
        return $text . ' ' . $separator . ' ' . $suffix;
    }
    
    /**
     * Get post featured image
     *
     * @param int $post_id Post ID
     * @return array|false Image data or false
     */
    private function get_post_image($post_id) {
        $thumbnail_id = get_post_thumbnail_id($post_id);
        if ($thumbnail_id) {
            $image = $this->image_object_from_attachment($thumbnail_id);
            if ($image) {
                return $image;
            }
        }

        $post = get_post($post_id);
        $content = $post ? (string) $post->post_content : '';
        $url = '';
        $alt = '';
        if ($content !== '' && preg_match('/<img\b[^>]*>/i', $content, $tag)) {
            if (preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag[0], $matches)) {
                $url = $matches[1];
            }
            if (preg_match('/\balt=["\']([^"\']*)["\']/i', $tag[0], $alt_match)) {
                $alt = trim($alt_match[1]);
            }
        }
        if ($url === '') {
            $alt = '';
        }
        if ($url === '' && $content !== '' && preg_match('/\bsrc=["\'](https?:\/\/[^"\']+\.(?:jpe?g|png|gif|webp)(?:\?[^"\']*)?)["\']/i', $content, $matches)) {
            $url = $matches[1];
        }
        if ($url === '' && preg_match('/\[et_pb_(?:fullwidth_)?image\b([^\]]*)\]/i', $content, $divi)) {
            if (preg_match('/\bsrc=["\']([^"\']+)["\']/i', $divi[1], $src)) {
                $url = $src[1];
            }
            if (preg_match('/\balt=["\']([^"\']*)["\']/i', $divi[1], $alt_match)) {
                $alt = trim(html_entity_decode($alt_match[1]));
            }
            if ($url === '') {
                $alt = '';
            }
        }
        if ($url === '' && preg_match('/\[et_pb_gallery\b([^\]]*)\]/i', $content, $gallery) && preg_match('/\bgallery_ids=["\']([0-9,\s]+)["\']/i', $gallery[1], $ids)) {
            foreach (preg_split('/\s*,\s*/', $ids[1]) as $gallery_id) {
                $gallery_id = (int) $gallery_id;
                if ($gallery_id < 1) {
                    continue;
                }
                $gallery_url = wp_get_attachment_image_url($gallery_id, 'full');
                if (!is_string($gallery_url) || $gallery_url === '') {
                    continue;
                }
                $url = $gallery_url;
                $stored = get_post_meta($gallery_id, '_wp_attachment_image_alt', true);
                $alt = is_string($stored) ? trim($stored) : '';
                break;
            }
        }
        if ($url === '' && preg_match('/\[gallery\b([^\]]*)\]/i', $content, $wp_gallery) && preg_match('/\bids=["\']([0-9,\s]+)["\']/i', $wp_gallery[1], $wp_ids)) {
            foreach (preg_split('/\s*,\s*/', $wp_ids[1]) as $gallery_id) {
                $gallery_id = (int) $gallery_id;
                if ($gallery_id < 1) {
                    continue;
                }
                $gallery_url = wp_get_attachment_image_url($gallery_id, 'full');
                if (!is_string($gallery_url) || $gallery_url === '') {
                    continue;
                }
                $url = $gallery_url;
                $stored = get_post_meta($gallery_id, '_wp_attachment_image_alt', true);
                $alt = is_string($stored) ? trim($stored) : '';
                break;
            }
        }
        if ($url === '' && class_exists('AISEO_Helpers')) {
            $url = AISEO_Helpers::builder_image_url($post_id);
            $builder_alts = AISEO_Helpers::builder_image_alts($post_id);
            if ($alt === '' && is_array($builder_alts) && isset($builder_alts[0]) && is_string($builder_alts[0])) {
                $alt = trim($builder_alts[0]);
            }
        }
        if ($url === '') {
            return false;
        }
        if (stripos($url, 'data:') === 0 || stripos($url, 'javascript:') === 0) {
            return false;
        }
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        } elseif (isset($url[0]) && $url[0] === '/') {
            $url = home_url($url);
        }
        $url = esc_url_raw($url);
        if (!is_string($url) || !wp_http_validate_url($url)) {
            return false;
        }
        $attachment_id = attachment_url_to_postid($url);
        if ($attachment_id) {
            $image = $this->image_object_from_attachment($attachment_id);
            if ($image) {
                return $image;
            }
        }
        $object = array(
            '@type' => 'ImageObject',
            'url' => $url,
        );
        if ($alt !== '') {
            $object['caption'] = $alt;
        }
        return $object;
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
        $caption = wp_get_attachment_caption($attachment_id);
        if (!is_string($caption) || trim($caption) === '') {
            $alt = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
            $caption = is_string($alt) ? $alt : '';
        }
        $object = array(
            '@type' => 'ImageObject',
            'url' => $image[0],
            'width' => $image[1],
            'height' => $image[2],
        );
        if (is_string($caption) && trim($caption) !== '') {
            $object['caption'] = $caption;
        }
        return $object;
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

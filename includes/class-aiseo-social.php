<?php
/**
 * AISEO Social Media Tags Handler
 *
 * Generates Open Graph and Twitter Card meta tags for social media sharing
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Social {

    /**
     * Per-request memoized OG image results keyed by post ID.
     *
     * @var array<int,array|false>
     */
    private $og_image_cache = array();

    /**
     * Reused title templates helper instance.
     *
     * @var AISEO_Title_Templates|null
     */
    private $title_templates = null;

    /**
     * Get shared AISEO_Title_Templates instance for this request.
     *
     * @return AISEO_Title_Templates|null
     */
    private function get_title_templates() {
        if ($this->title_templates === null && class_exists('AISEO_Title_Templates')) {
            $this->title_templates = new AISEO_Title_Templates();
        }
        return $this->title_templates;
    }
    
    /**
     * Initialize social media tags handler
     */
    public function init() {
        // Hook into wp_head to inject social media tags
        add_action('wp_head', array($this, 'inject_social_tags'), 5);
    }
    
    public function init_embeds() {
        add_filter('oembed_response_data', array($this, 'embed_response'), 10, 2);
        add_filter('the_excerpt_embed', array($this, 'embed_excerpt'));
        add_filter('embed_thumbnail_id', array($this, 'embed_thumbnail'));
    }

    public function embed_response($data, $post) {
        if (!$post instanceof WP_Post || !is_array($data) || !AISEO_Agent_Discovery::is_post_publicly_exposable($post)) {
            return $data;
        }
        $data['title'] = wp_strip_all_tags((new AISEO_Meta())->get_meta_title($post));
        $image = $this->get_og_image($post);
        if ($image && !empty($image['url'])) {
            $data['thumbnail_url'] = $image['url'];
            unset($data['thumbnail_width'], $data['thumbnail_height']);
            foreach (array('width', 'height') as $dimension) {
                if (!empty($image[$dimension])) {
                    $data['thumbnail_' . $dimension] = (int) $image[$dimension];
                }
            }
        }
        if (get_post_meta($post->ID, '_aiseo_noimageindex', true)) {
            unset($data['thumbnail_url'], $data['thumbnail_width'], $data['thumbnail_height']);
        }
        if (!empty($data['html'])) {
            $target = AISEO_Meta::canonical_url_raw($post);
            $data['html'] = preg_replace_callback(
                '~(<blockquote\b[^>]*class="wp-embedded-content"[^>]*>\s*<a href=")[^"]*(">).*?(</a>)~s',
                static function ($match) use ($data, $target) {
                    return $match[1] . esc_url($target) . $match[2] . esc_html($data['title']) . $match[3];
                },
                $data['html'], 1
            );
        }
        return $data;
    }

    public function embed_excerpt($excerpt) {
        $post = get_post();
        if (!$post || $post->post_password !== '') {
            return $excerpt;
        }
        $description = (new AISEO_Meta())->get_meta_description($post);
        return $description !== '' ? esc_html(wp_strip_all_tags($description)) : $excerpt;
    }

    public function embed_thumbnail($id) {
        $post = get_post();
        if (!$post || $post->post_password !== '') {
            return $id;
        }
        if (get_post_meta($post->ID, '_aiseo_noimageindex', true)) {
            return 0;
        }
        $image = absint(get_post_meta($post->ID, '_aiseo_og_image', true));
        return $image ?: ($id ?: absint(get_option('aiseo_default_og_image')));
    }

    /**
     * Inject all social media tags into head
     */
    public function inject_social_tags() {
        if (!is_singular()) {
            $this->output_archive_social_tags();
            return;
        }
        
        global $post;
        
        if (!$post || $post->post_password !== '') {
            return;
        }
        
        // Jetpack uses priority 10. Defer only on responses where we actually emit share tags.
        remove_action('wp_head', 'jetpack_og_tags');
        add_filter('jetpack_disable_twitter_cards', '__return_true', 99);
        // Output Open Graph tags
        $this->output_open_graph_tags($post);
        
        // Output Twitter Card tags
        $this->output_twitter_card_tags($post);
    }

    /**
     * Share tags for category, tag, and author archives.
     */
    private function output_archive_social_tags() {
        if ((is_front_page() && !is_singular()) || (is_home() && !is_front_page())) {
            $title = wp_get_document_title();
            if (is_front_page()) {
                $description = AISEO_Homepage_SEO::format_home_value(get_option('aiseo_home_description', ''));
            } else {
                $description = get_option('aiseo_blog_description', '');
            }
            if (!is_string($description) || trim(wp_strip_all_tags($description)) === '') {
                $description = get_bloginfo('description');
            }
            $this->output_website_social_tags($title, $description, AISEO_Meta::archive_canonical_url());
            return;
        }

        if (is_search() || is_404()) {
            return;
        }
        if (!is_category() && !is_tag() && !is_tax() && !is_author() && !is_post_type_archive() && !is_date()
            && !has_filter('aiseo_opengraph_url') && !has_filter('aiseo_canonical')) {
            return;
        }

        $title = wp_get_document_title();
        $description = '';
        $image = null;

        if (is_post_type_archive()) {
            $post_type = get_queried_object();
            if ($post_type instanceof WP_Post_Type) {
                $description = AISEO_Meta::post_type_archive_description($post_type);
            }
        } elseif (is_author()) {
            $user = get_queried_object();
            if ($user instanceof WP_User) {
                $share_title = get_user_meta($user->ID, 'aiseo_author_og_title', true);
                if ($share_title !== '') {
                    $title = $share_title;
                }
                $description = get_user_meta($user->ID, 'aiseo_author_og_description', true);
                if ($description === '') {
                    $description = get_user_meta($user->ID, '_aiseo_description', true);
                }
                if ($description === '') {
                    $description = get_user_meta($user->ID, 'description', true);
                }
                $image_url = get_user_meta($user->ID, 'aiseo_author_og_image', true);
                if ($image_url !== '') {
                    $image = array('url' => $image_url);
                }
            }
        } else {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                $meta = array();
                if (class_exists('AISEO_Taxonomy_SEO')) {
                    $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
                }
                if (!empty($meta['og_title'])) {
                    $title = $meta['og_title'];
                } elseif (!empty($meta['title'])) {
                    $title = $meta['title'];
                }
                if (!empty($meta['og_description'])) {
                    $description = $meta['og_description'];
                } elseif (!empty($meta['description'])) {
                    $description = $meta['description'];
                } else {
                    $description = $term->description;
                }
                if (!empty($meta['og_image'])) {
                    $term_image = $this->get_image_data(absint($meta['og_image']));
                    if ($term_image) {
                        $image = $term_image;
                    }
                }
            }
        }

        $this->output_website_social_tags($title, $description, AISEO_Meta::archive_canonical_url(), $image);
    }

    /**
     * Open Graph and Twitter tags for a website-type URL.
     *
     * @param string     $title       Share title.
     * @param string     $description Share description.
     * @param string     $url         Canonical URL.
     * @param array|null $image       Optional image array (url, width, height, alt).
     */
    private function output_website_social_tags($title, $description, $url, $image = null) {
        $description = is_string($description) ? AISEO_Helpers::truncate_text(wp_strip_all_tags($description), 160) : '';
        $context = get_queried_object();
        $canonical = AISEO_Meta::filter_public_canonical($url, $context);
        $og_url = esc_url($this->share_string('aiseo_opengraph_url', $canonical, $context));
        $og_title = $this->share_string('aiseo_opengraph_title', $title, $context);
        $og_description = $this->share_string('aiseo_opengraph_desc', $description, $context);
        if ($og_title === '' || $og_url === '') {
            return;
        }

        remove_action('wp_head', 'jetpack_og_tags');
        add_filter('jetpack_disable_twitter_cards', '__return_true', 99);
        echo "\n<!-- Archive social tags -->\n";
        echo '<meta property="og:type" content="website">' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($og_title) . '">' . "\n";
        if ($og_description !== '') {
            echo '<meta property="og:description" content="' . esc_attr($og_description) . '">' . "\n";
        }
        echo '<meta property="og:url" content="' . esc_url($og_url) . '">' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr(get_bloginfo('name')) . '">' . "\n";
        if (!$image) {
            $image = $this->get_site_logo_image();
        }
        $og_image = $this->share_image('aiseo_opengraph_image', $image, $context);
        if ($og_image) {
            echo '<meta property="og:image" content="' . esc_url($og_image['url']) . '">' . "\n";
            if (!empty($og_image['width'])) {
                echo '<meta property="og:image:width" content="' . esc_attr($og_image['width']) . '">' . "\n";
            }
            if (!empty($og_image['height'])) {
                echo '<meta property="og:image:height" content="' . esc_attr($og_image['height']) . '">' . "\n";
            }
            if (isset($og_image['alt']) && $og_image['alt'] !== '') {
                echo '<meta property="og:image:alt" content="' . esc_attr($og_image['alt']) . '">' . "\n";
            }
        }
        $twitter_title = $this->share_string('aiseo_twitter_title', $title, $context);
        $twitter_description = $this->share_string('aiseo_twitter_description', $description, $context);
        $twitter_image = $this->share_image('aiseo_twitter_image', $image, $context);
        echo '<meta name="twitter:card" content="' . esc_attr($twitter_image ? 'summary_large_image' : 'summary') . '">' . "\n";
        $twitter_site = get_option('aiseo_twitter_site');
        if (is_string($twitter_site) && preg_match('/^@[A-Za-z0-9_]{1,15}$/', $twitter_site)) {
            echo '<meta name="twitter:site" content="' . esc_attr($twitter_site) . '">' . "\n";
        }
        echo '<meta name="twitter:title" content="' . esc_attr($twitter_title) . '">' . "\n";
        if ($twitter_image) {
            echo '<meta name="twitter:image" content="' . esc_url($twitter_image['url']) . '">' . "\n";
        }
        if ($twitter_description !== '') {
            echo '<meta name="twitter:description" content="' . esc_attr($twitter_description) . '">' . "\n";
        }
    }
    
    private function share_string($hook, $value, $context) {
        // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.DynamicHooknameFound -- Callers provide fixed aiseo_* filter names.
        $filtered = apply_filters($hook, $value, $context);
        return is_string($filtered) ? $filtered : $value;
    }

    /** Share image hooks receive URLs and can replace or suppress the chosen image. */
    private function share_image($hook, $image, $context) {
        $url = $image['url'] ?? '';
        $filtered = $this->share_string($hook, $url, $context);
        if ($filtered === $url) {
            return $image;
        }
        $filtered = esc_url_raw($filtered, array('http', 'https'));
        return $filtered !== '' ? array('url' => $filtered) : null;
    }

    /**
     * Output Open Graph tags
     *
     * @param WP_Post $post Post object
     */
    private function output_open_graph_tags($post) {
        echo "\n<!-- Open Graph Meta Tags -->\n";
        
        // og:type
        $og_type = $this->get_og_type($post);
        echo '<meta property="og:type" content="' . esc_attr($og_type) . '">' . "\n";
        
        // og:title
        $og_title = $this->share_string('aiseo_opengraph_title', $this->get_og_title($post), $post);
        echo '<meta property="og:title" content="' . esc_attr($og_title) . '">' . "\n";
        
        // og:description
        $og_description = $this->share_string('aiseo_opengraph_desc', $this->get_og_description($post), $post);
        if (is_string($og_description) && $og_description !== '') {
            echo '<meta property="og:description" content="' . esc_attr($og_description) . '">' . "\n";
        }
        
        $canonical = AISEO_Meta::filter_public_canonical(AISEO_Meta::canonical_url_raw($post), $post);
        $og_url = $this->share_string('aiseo_opengraph_url', $canonical, $post);
        if ($og_url !== '') {
            echo '<meta property="og:url" content="' . esc_url($og_url) . '">' . "\n";
        }
        
        // og:site_name
        $site_name = get_bloginfo('name');
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
        
        // og:image
        $og_image = $this->share_image('aiseo_opengraph_image', $this->get_og_image($post), $post);
        if ($og_image) {
            echo '<meta property="og:image" content="' . esc_url($og_image['url']) . '">' . "\n";
            
            if (isset($og_image['width'])) {
                echo '<meta property="og:image:width" content="' . esc_attr($og_image['width']) . '">' . "\n";
            }
            
            if (isset($og_image['height'])) {
                echo '<meta property="og:image:height" content="' . esc_attr($og_image['height']) . '">' . "\n";
            }
            
            if (isset($og_image['alt'])) {
                echo '<meta property="og:image:alt" content="' . esc_attr($og_image['alt']) . '">' . "\n";
            }
        }
        
        // og:locale
        $locale = get_locale();
        echo '<meta property="og:locale" content="' . esc_attr($locale) . '">' . "\n";
        
        // Article-specific tags
        if ($og_type === 'article') {
            // article:published_time
            echo '<meta property="article:published_time" content="' . esc_attr(get_the_date('c', $post->ID)) . '">' . "\n";
            
            // article:modified_time
            echo '<meta property="article:modified_time" content="' . esc_attr(get_the_modified_date('c', $post->ID)) . '">' . "\n";
            
            // article:author
            $author_id = $post->post_author;
            $author = get_userdata($author_id);
            if ($author) {
                echo '<meta property="article:author" content="' . esc_attr($author->display_name) . '">' . "\n";
            }
            
            $category = class_exists('AISEO_Breadcrumbs') ? AISEO_Breadcrumbs::primary_category($post->ID) : null;
            if ($category) {
                echo '<meta property="article:section" content="' . esc_attr($category->name) . '">' . "\n";
            }
            
            // article:tag (tags)
            $tags = get_the_tags($post->ID);
            if ($tags) {
                foreach (array_slice($tags, 0, 5) as $tag) {
                    echo '<meta property="article:tag" content="' . esc_attr($tag->name) . '">' . "\n";
                }
            }
        }

        if ($og_type === 'product' && function_exists('wc_get_product')) {
            $product = wc_get_product($post->ID);
            if ($product) {
                $price = $product->is_type('variable') ? $product->get_variation_price('min', true) : AISEO_Helpers::displayed_price($product);
                if ($price !== '' && $price !== null && is_numeric($price)) {
                    echo '<meta property="product:price:amount" content="' . esc_attr((string) $price) . '">' . "\n";
                }
                $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '';
                if (is_string($currency) && $currency !== '') {
                    echo '<meta property="product:price:currency" content="' . esc_attr($currency) . '">' . "\n";
                }
                $availability = $product->is_on_backorder() ? 'available for order' : ($product->is_in_stock() ? 'instock' : 'oos');
                echo '<meta property="product:availability" content="' . esc_attr($availability) . '">' . "\n";
                $sku = $product->get_sku();
                if (is_string($sku) && $sku !== '') {
                    echo '<meta property="product:retailer_item_id" content="' . esc_attr($sku) . '">' . "\n";
                }
            }
        }
    }
    
    /**
     * Output Twitter Card tags
     *
     * @param WP_Post $post Post object
     */
    private function output_twitter_card_tags($post) {
        echo "\n<!-- Twitter Card Meta Tags -->\n";
        
        $canonical = AISEO_Meta::filter_public_canonical(AISEO_Meta::canonical_url_raw($post), $post);
        if ($canonical !== '') {
            echo '<meta name="twitter:url" content="' . esc_url($canonical) . '">' . "\n";
        }
        // twitter:card
        $card_type = $this->get_twitter_card_type($post);
        echo '<meta name="twitter:card" content="' . esc_attr($card_type) . '">' . "\n";
        
        // twitter:title
        $twitter_title = $this->share_string('aiseo_twitter_title', $this->get_twitter_title($post), $post);
        echo '<meta name="twitter:title" content="' . esc_attr($twitter_title) . '">' . "\n";
        
        // twitter:description
        $twitter_description = $this->share_string('aiseo_twitter_description', $this->get_twitter_description($post), $post);
        if (is_string($twitter_description) && $twitter_description !== '') {
            echo '<meta name="twitter:description" content="' . esc_attr($twitter_description) . '">' . "\n";
        }
        
        // twitter:image
        $twitter_image = $this->share_image('aiseo_twitter_image', $this->get_twitter_image($post), $post);
        if ($twitter_image) {
            echo '<meta name="twitter:image" content="' . esc_url($twitter_image['url']) . '">' . "\n";
            
            if (isset($twitter_image['alt'])) {
                echo '<meta name="twitter:image:alt" content="' . esc_attr($twitter_image['alt']) . '">' . "\n";
            }
        }
        
        // twitter:site (optional - site's Twitter handle)
        $twitter_site = get_option('aiseo_twitter_site');
        if (!empty($twitter_site)) {
            echo '<meta name="twitter:site" content="' . esc_attr($twitter_site) . '">' . "\n";
        }
        
        // twitter:creator (author's Twitter handle)
        $author_id = $post->post_author;
        $twitter_creator = get_user_meta($author_id, 'twitter', true);
        if (!empty($twitter_creator)) {
            // Ensure it starts with @
            if (strpos($twitter_creator, '@') !== 0) {
                $twitter_creator = '@' . $twitter_creator;
            }
            echo '<meta name="twitter:creator" content="' . esc_attr($twitter_creator) . '">' . "\n";
        }
    }
    
    /**
     * Get Open Graph type
     *
     * @param WP_Post $post Post object
     * @return string OG type
     */
    private function get_og_type($post) {
        if ($post->post_type === 'product' && has_term('exclude-from-catalog', 'product_visibility', $post)) {
            return 'website';
        }
        // Check for custom OG type
        $custom_type = get_post_meta($post->ID, '_aiseo_og_type', true);
        
        if (!empty($custom_type)) {
            return $custom_type;
        }
        
        // Default based on post type
        if ($post->post_type === 'page') {
            return 'website';
        }

        if ($post->post_type === 'product') {
            return 'product';
        }
        
        return 'article';
    }
    
    /**
     * Get Open Graph title
     *
     * @param WP_Post $post Post object
     * @return string OG title
     */
    private function get_og_title($post) {
        // Check for custom OG title
        $custom_title = get_post_meta($post->ID, '_aiseo_og_title', true);
        
        if (is_string($custom_title) && $custom_title !== '') {
            return $custom_title;
        }
        
        // Use SEO title if available
        $seo_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
        
        if (is_string($seo_title) && $seo_title !== '') {
            return $seo_title;
        }

        $templates = $this->get_title_templates();
        if ($templates !== null) {
            $formatted = $templates->format_post_title($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        
        return $post->post_title;
    }
    
    /**
     * Get Open Graph description
     *
     * @param WP_Post $post Post object
     * @return string OG description
     */
    private function get_og_description($post) {
        // Check for custom OG description
        $custom_description = get_post_meta($post->ID, '_aiseo_og_description', true);
        
        if (is_string($custom_description) && $custom_description !== '') {
            return $custom_description;
        }
        
        return (new AISEO_Meta())->get_meta_description($post);
    }
    
    /**
     * Get Open Graph image
     *
     * @param WP_Post $post Post object
     * @return array|false Image data or false
     */
    private function get_og_image($post) {
        $post_id = (int) $post->ID;
        if (get_post_meta($post_id, '_aiseo_noimageindex', true)) {
            return false;
        }
        if (array_key_exists($post_id, $this->og_image_cache)) {
            return $this->og_image_cache[$post_id];
        }

        // Check for custom OG image
        $custom_image_id = get_post_meta($post_id, '_aiseo_og_image', true);
        
        if ($custom_image_id && ($image = $this->get_image_data($custom_image_id))) {
            $this->og_image_cache[$post_id] = $image;
            return $this->og_image_cache[$post_id];
        }
        
        // Use featured image
        $thumbnail_id = get_post_thumbnail_id($post_id);
        
        if ($thumbnail_id && ($image = $this->get_image_data($thumbnail_id))) {
            $this->og_image_cache[$post_id] = $image;
            return $this->og_image_cache[$post_id];
        }
        
        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            $product = wc_get_product($post_id);
            foreach ($product ? $product->get_gallery_image_ids() : array() as $id) {
                $image = $this->get_image_data($id);
                if ($image) {
                    $this->og_image_cache[$post_id] = $image;
                    return $image;
                }
            }
        }

        // Fallback to first image in content
        $first_image = $this->get_first_content_image($post);
        
        if ($first_image) {
            $this->og_image_cache[$post_id] = $first_image;
            return $this->og_image_cache[$post_id];
        }
        
        $this->og_image_cache[$post_id] = $this->get_site_logo_image();
        return $this->og_image_cache[$post_id];
    }

    /** Prefer a social image chosen for sharing, even on the posts homepage. */
    private function get_site_logo_image() {
        $default = get_option('aiseo_default_og_image');
        $image = $default ? self::get_image_data($default) : false;
        return $image ?: self::get_brand_image();
    }

    /** Shared public branding for publisher schema and social image fallback. */
    public static function get_brand_image() {
        $details = get_option('aiseo_organization_details', array());
        $logo_id = is_array($details) ? ($details['logo_id'] ?? 0) : 0;
        foreach (array($logo_id, get_theme_mod('custom_logo')) as $id) {
            if ($id && ($image = self::get_image_data($id))) {
                return $image;
            }
        }

        // Themes may supply the icon by URL without a Media Library attachment.
        $icon = get_site_icon_url(512);
        $url = self::image_url($icon, home_url('/'));
        return $url ? array('url' => $url) : false;
    }

    /** Resolve root-relative image URLs without making a network request. */
    private static function image_url($url, $base) {
        if (!is_string($url) || trim($url) === '' || !$base) {
            return '';
        }
        $url = html_entity_decode(trim($url), ENT_QUOTES, 'UTF-8');
        if (strpos($url, '/') === 0) {
            $url = WP_Http::make_absolute_url($url, $base);
        }
        $parts = wp_parse_url($url);
        if (empty($parts['host']) || isset($parts['user']) || !in_array(strtolower($parts['scheme'] ?? ''), array('https', 'http'), true)) {
            return '';
        }
        return esc_url_raw($url, array('https', 'http'));
    }

    /**
     * Get Twitter Card type
     *
     * @param WP_Post $post Post object
     * @return string Card type
     */
    private function get_twitter_card_type($post) {
        // Check for custom card type
        $custom_type = get_post_meta($post->ID, '_aiseo_twitter_card_type', true);
        
        if (!empty($custom_type)) {
            return $custom_type;
        }

        $site_default = get_option('aiseo_twitter_card_default', '');
        if (in_array($site_default, array('summary', 'summary_large_image'), true)) {
            return $site_default;
        }
        
        // Default to summary_large_image if there's a featured image
        if (has_post_thumbnail($post->ID)) {
            return 'summary_large_image';
        }
        
        return 'summary';
    }
    
    /**
     * Get Twitter title
     *
     * @param WP_Post $post Post object
     * @return string Twitter title
     */
    private function get_twitter_title($post) {
        // Check for custom Twitter title
        $custom_title = get_post_meta($post->ID, '_aiseo_twitter_title', true);
        
        if (is_string($custom_title) && $custom_title !== '') {
            return $custom_title;
        }
        
        // Use OG title
        return $this->get_og_title($post);
    }
    
    /**
     * Get Twitter description
     *
     * @param WP_Post $post Post object
     * @return string Twitter description
     */
    private function get_twitter_description($post) {
        // Check for custom Twitter description
        $custom_description = get_post_meta($post->ID, '_aiseo_twitter_description', true);
        
        if (is_string($custom_description) && $custom_description !== '') {
            return $custom_description;
        }
        
        // Use OG description
        return $this->get_og_description($post);
    }
    
    /**
     * Get Twitter image
     *
     * @param WP_Post $post Post object
     * @return array|false Image data or false
     */
    private function get_twitter_image($post) {
        if (get_post_meta($post->ID, '_aiseo_noimageindex', true)) {
            return false;
        }
        // Check for custom Twitter image
        $custom_image_id = get_post_meta($post->ID, '_aiseo_twitter_image', true);
        
        if ($custom_image_id && ($image = $this->get_image_data($custom_image_id))) {
            return $image;
        }
        
        // Use OG image
        return $this->get_og_image($post);
    }
    
    /**
     * Get image data from attachment ID
     *
     * @param int $attachment_id Attachment ID
     * @return array|false Image data or false
     */
    private static function get_image_data($attachment_id) {
        if (!is_numeric($attachment_id) || (int) $attachment_id < 1) {
            return false;
        }
        $image = wp_get_attachment_image_src($attachment_id, 'full');
        
        if (!$image || !($url = self::image_url($image[0], home_url('/')))) {
            return false;
        }

        $alt_text = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        
        return array(
            'url' => $url,
            'width' => $image[1],
            'height' => $image[2],
            'alt' => $alt_text ?: '',
        );
    }
    
    /**
     * Get first image from post content
     *
     * @param WP_Post $post Post to inspect
     * @return array|false Image data or false
     */
    private function get_first_content_image($post) {
        $base = get_permalink($post);
        foreach ($this->content_image_attributes($post->post_content) as $attributes) {
            $url = self::image_url($attributes['src'], $base);
            if ($url === '') {
                continue;
            }

            $attachment = false;
            if (is_string($attributes['class']) && preg_match('/(?:^|\s)wp-image-([0-9]+)(?:\s|$)/', $attributes['class'], $match)) {
                $attachment = self::get_image_data((int) $match[1]);
            }
            // Attachment dimensions apply to the full-size URL, and remain accurate if markup resizes it.
            if ($attachment && $attachment['url'] !== $url) {
                $attachment = false;
            }
            $alt = $attributes['alt'];
            $image = array('url' => $url, 'alt' => is_string($alt) ? $alt : ($attachment['alt'] ?? ''));
            foreach (array('width', 'height') as $dimension) {
                $value = !empty($attachment[$dimension]) ? $attachment[$dimension] : $attributes[$dimension];
                if ((is_string($value) || is_int($value)) && preg_match('/^\s*[0-9]+\s*$/D', (string) $value) && (int) $value > 0) {
                    $image[$dimension] = (int) $value;
                }
            }
            return $image;
        }
        return false;
    }

    /** Read matching image attributes together, including on WordPress 5.4–6.1. */
    private function content_image_attributes($content) {
        $names = array('src', 'alt', 'class', 'width', 'height');
        if (class_exists('WP_HTML_Tag_Processor')) {
            $tags = new WP_HTML_Tag_Processor($content);
            while ($tags->next_tag('IMG')) {
                $attributes = array();
                foreach ($names as $name) {
                    $attributes[$name] = $tags->get_attribute($name);
                }
                yield $attributes;
            }
            return;
        }

        // Scan whole tags so a quoted attribute may contain an apostrophe or >.
        $pattern = <<<'REGEX'
~<!--.*?(?:-->|$)|<(script|style|textarea|title)\b[^>]*>.*?(?:</\1\s*>|$)|<img\s+((?:[^"'<>]++|"[^"]*"|'[^']*')*)>|<(?:[^"'<>]++|"[^"]*"|'[^']*')+>~is
REGEX;
        $offset = 0;
        while (preg_match($pattern, $content, $match, PREG_OFFSET_CAPTURE, $offset)) {
            $offset = $match[0][1] + strlen($match[0][0]);
            if (!isset($match[2])) {
                continue;
            }
            $parsed = wp_kses_hair($match[2][0], wp_allowed_protocols());
            $attributes = array();
            foreach ($names as $name) {
                $attributes[$name] = isset($parsed[$name]['value'])
                    ? html_entity_decode($parsed[$name]['value'], ENT_QUOTES | ENT_HTML5, 'UTF-8') : null;
            }
            yield $attributes;
        }
    }
    
    /**
     * Get all social media tags for a post (for testing/display)
     *
     * @param int $post_id Post ID
     * @return array Social media tags
     */
    public function get_social_tags($post_id) {
        $post = get_post($post_id);
        
        if (!$post) {
            return array();
        }
        
        $og_image = $this->get_og_image($post);
        $twitter_image = $this->get_twitter_image($post);
        
        return array(
            'open_graph' => array(
                'og:type' => $this->get_og_type($post),
                'og:title' => $this->get_og_title($post),
                'og:description' => $this->get_og_description($post),
                'og:url' => get_permalink($post_id),
                'og:site_name' => get_bloginfo('name'),
                'og:image' => $og_image ? $og_image['url'] : '',
                'og:locale' => get_locale(),
            ),
            'twitter' => array(
                'twitter:card' => $this->get_twitter_card_type($post),
                'twitter:title' => $this->get_twitter_title($post),
                'twitter:description' => $this->get_twitter_description($post),
                'twitter:image' => $twitter_image ? $twitter_image['url'] : '',
                'twitter:site' => get_option('aiseo_twitter_site', ''),
            ),
        );
    }
}

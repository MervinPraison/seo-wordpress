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
     * Initialize social media tags handler
     */
    public function init() {
        // Hook into wp_head to inject social media tags
        add_action('wp_head', array($this, 'inject_social_tags'), 5);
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
        
        if (!$post) {
            return;
        }
        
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
            $image_post = null;
            $keep_canonical = false;
            if (is_front_page()) {
                $description = get_option('aiseo_home_description', '');
                $url = home_url('/');
            } else {
                $posts_page = (int) get_option('page_for_posts');
                $image_post = $posts_page ? get_post($posts_page) : null;
                $page_description = ($image_post instanceof WP_Post) ? get_post_meta($image_post->ID, '_aiseo_meta_description', true) : '';
                if (is_string($page_description) && trim(wp_strip_all_tags($page_description)) !== '') {
                    $description = $page_description;
                } else {
                    $description = get_option('aiseo_blog_description', '');
                }
                $posts_url = ($image_post instanceof WP_Post) ? get_permalink($image_post) : '';
                $url = is_string($posts_url) ? $posts_url : '';
                $custom = ($image_post instanceof WP_Post) ? get_post_meta($image_post->ID, '_aiseo_canonical_url', true) : '';
                if (is_string($custom) && trim($custom) !== '' && !(class_exists('AISEO_Meta') && AISEO_Meta::urls_are_same($custom, $url))) {
                    $url = $custom;
                    $keep_canonical = true;
                }
            }
            if (!is_string($description) || trim(wp_strip_all_tags($description)) === '') {
                if (!is_front_page() && class_exists('AISEO_Homepage_SEO')) {
                    $description = AISEO_Homepage_SEO::posts_page_description((int) get_option('page_for_posts'));
                } else {
                    $description = get_bloginfo('description');
                    if (is_front_page() && class_exists('AISEO_Homepage_SEO') && trim(wp_strip_all_tags((string) $description)) === '') {
                        $description = AISEO_Homepage_SEO::latest_posts_description();
                    }
                }
            }
            $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
            if ($paged > 1 && !$keep_canonical) {
                $url = get_pagenum_link($paged);
            }
            if (class_exists('AISEO_Meta')) {
                $url = AISEO_Meta::clean_canonical_url($url);
            }
            if (class_exists('AISEO_Meta')) {
                $description = AISEO_Meta::description_for_page($description);
            }
            $this->output_website_social_tags($title, $description, $url, $image_post);
            return;
        }

        if (!is_category() && !is_tag() && !is_tax() && !is_author() && !is_post_type_archive() && !is_date()) {
            return;
        }

        $title = wp_get_document_title();
        $description = '';
        $url = '';
        $points_elsewhere = false;

        if (is_post_type_archive()) {
            $post_type = get_queried_object();
            if ($post_type instanceof WP_Post_Type) {
                $description = class_exists('AISEO_Meta') ? AISEO_Meta::post_type_archive_description($post_type) : $post_type->description;
                $archive = get_post_type_archive_link($post_type->name);
                $url = is_string($archive) ? $archive : '';
            }
            if (function_exists('is_shop') && is_shop() && function_exists('wc_get_page_id')) {
                $shop_id = (int) wc_get_page_id('shop');
                $page_description = $shop_id ? get_post_meta($shop_id, '_aiseo_meta_description', true) : '';
                $shop_description = get_option('aiseo_shop_description', '');
                if (is_string($page_description) && trim(wp_strip_all_tags($page_description)) !== '') {
                    $description = $page_description;
                } elseif (is_string($shop_description) && trim(wp_strip_all_tags($shop_description)) !== '') {
                    $description = $shop_description;
                } elseif (trim(wp_strip_all_tags((string) $description)) === '' && class_exists('AISEO_Shop_SEO')) {
                    $shop_fallback = (new AISEO_Shop_SEO())->fallback_description();
                    if ($shop_fallback !== '') {
                        $description = $shop_fallback;
                    }
                }
                $custom = $shop_id ? get_post_meta($shop_id, '_aiseo_canonical_url', true) : '';
                $shop_link = $shop_id ? get_permalink($shop_id) : '';
                if (is_string($custom) && trim($custom) !== '' && !(class_exists('AISEO_Meta') && is_string($shop_link) && AISEO_Meta::urls_are_same($custom, $shop_link))) {
                    $url = $custom;
                    $points_elsewhere = true;
                } elseif (is_string($shop_link) && $shop_link !== '') {
                    $url = $shop_link;
                }
            }
        } elseif (is_author()) {
            $user = get_queried_object();
            if ($user instanceof WP_User) {
                $description = class_exists('AISEO_Meta') ? AISEO_Meta::author_archive_description($user) : '';
                $url = get_author_posts_url($user->ID);
            }
        } elseif (is_date() && class_exists('AISEO_Meta')) {
            $description = AISEO_Meta::date_archive_description();
            $url = AISEO_Meta::date_archive_url();
        } else {
            $term = get_queried_object();
            if ($term instanceof WP_Term) {
                $meta = array();
                if (class_exists('AISEO_Taxonomy_SEO')) {
                    $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
                }
                $description = !empty($meta['description']) ? $meta['description'] : '';
                if ((!is_string($description) || trim(wp_strip_all_tags($description)) === '') && class_exists('AISEO_Title_Templates')) {
                    $description = (new AISEO_Title_Templates())->format_term_description($term);
                }
                if (!is_string($description) || trim(wp_strip_all_tags($description)) === '') {
                    $description = $term->description;
                }
                $term_link = get_term_link($term);
                $url = is_wp_error($term_link) ? '' : $term_link;
                $custom = isset($meta['canonical']) && is_string($meta['canonical']) ? trim($meta['canonical']) : '';
                $points_elsewhere = $custom !== '' && is_string($url) && $url !== '' && class_exists('AISEO_Meta') && !AISEO_Meta::urls_are_same($custom, $url);
                if ($points_elsewhere) {
                    $url = $custom;
                }
            }
        }

        $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
        if ($paged > 1 && $url !== '' && empty($points_elsewhere)) {
            $url = get_pagenum_link($paged);
        }
        if (class_exists('AISEO_Meta')) {
            $url = AISEO_Meta::clean_canonical_url($url);
        }
        if (class_exists('AISEO_Meta')) {
            $description = AISEO_Meta::description_for_page($description);
        }
        $this->output_website_social_tags($title, $description, $url);
    }

    /**
     * Open Graph and Twitter tags for a website-type URL.
     *
     * @param string       $title       Share title.
     * @param string       $description Share description.
     * @param string       $url         Canonical URL.
     * @param WP_Post|null $image_post  Post whose image should be shared.
     */
    private function output_website_social_tags($title, $description, $url, $image_post = null) {
        $description = is_string($description) ? AISEO_Helpers::truncate_text(wp_strip_all_tags($description), 160) : '';
        $url = esc_url($url);
        if ($title === '' || $url === '') {
            return;
        }

        echo "\n<!-- Archive social tags -->\n";
        echo '<meta property="og:type" content="website">' . "\n";
        echo '<meta property="og:title" content="' . esc_attr($title) . '">' . "\n";
        if ($description !== '') {
            echo '<meta property="og:description" content="' . esc_attr($description) . '">' . "\n";
        }
        echo '<meta property="og:url" content="' . esc_url($url) . '">' . "\n";
        echo '<meta property="og:site_name" content="' . esc_attr(get_bloginfo('name')) . '">' . "\n";
        $this->output_locale_tags();
        $image = ($image_post instanceof WP_Post) ? $this->get_og_image($image_post) : $this->get_site_logo_image();
        if ($image) {
            echo '<meta property="og:image" content="' . esc_url($image['url']) . '">' . "\n";
            if (!empty($image['width'])) {
                echo '<meta property="og:image:width" content="' . esc_attr($image['width']) . '">' . "\n";
            }
            if (!empty($image['height'])) {
                echo '<meta property="og:image:height" content="' . esc_attr($image['height']) . '">' . "\n";
            }
            if (!empty($image['alt'])) {
                echo '<meta property="og:image:alt" content="' . esc_attr($image['alt']) . '">' . "\n";
            }
        }
        echo '<meta name="twitter:card" content="' . esc_attr($image ? 'summary_large_image' : 'summary') . '">' . "\n";
        $twitter_site = get_option('aiseo_twitter_site');
        if (is_string($twitter_site) && preg_match('/^@[A-Za-z0-9_]{1,15}$/', $twitter_site)) {
            echo '<meta name="twitter:site" content="' . esc_attr($twitter_site) . '">' . "\n";
        }
        echo '<meta name="twitter:title" content="' . esc_attr($title) . '">' . "\n";
        if ($image) {
            echo '<meta name="twitter:image" content="' . esc_url($image['url']) . '">' . "\n";
        }
        if ($description !== '') {
            echo '<meta name="twitter:description" content="' . esc_attr($description) . '">' . "\n";
        }
    }
    
    /**
     * Current Open Graph locale, plus alternates when a multilingual plugin is active.
     */
    private function output_locale_tags() {
        $current = $this->og_locale(get_locale());
        $alternates = array();
        if (class_exists('AISEO_Multilingual')) {
            $languages = (new AISEO_Multilingual())->get_languages();
            if (is_array($languages)) {
                foreach ($languages as $language) {
                    if (!is_array($language)) {
                        continue;
                    }
                    $raw = '';
                    if (!empty($language['locale']) && is_string($language['locale'])) {
                        $raw = $language['locale'];
                    } elseif (!empty($language['code']) && is_string($language['code'])) {
                        $raw = $language['code'];
                    }
                    $locale = $this->og_locale($raw);
                    if ($locale === '') {
                        continue;
                    }
                    if (!empty($language['active'])) {
                        $current = $locale;
                    } elseif ($locale !== $current) {
                        $alternates[$locale] = $locale;
                    }
                }
            }
        }
        if ($current === '') {
            return;
        }
        echo '<meta property="og:locale" content="' . esc_attr($current) . '">' . "\n";
        foreach ($alternates as $alternate) {
            if ($alternate === $current) {
                continue;
            }
            echo '<meta property="og:locale:alternate" content="' . esc_attr($alternate) . '">' . "\n";
        }
    }

    /**
     * Open Graph locale, such as en_GB.
     *
     * @param string $locale Locale or language code.
     * @return string
     */
    private function og_locale($locale) {
        $locale = is_string($locale) ? trim($locale) : '';
        if ($locale === '' || strtolower($locale) === 'x-default') {
            return '';
        }
        $locale = str_replace('-', '_', $locale);
        if (!preg_match('/^[A-Za-z]{2,3}(_[A-Za-z0-9]{2,8})?$/', $locale)) {
            return '';
        }
        $parts = explode('_', $locale);
        $parts[0] = strtolower($parts[0]);
        if (isset($parts[1])) {
            $parts[1] = strtoupper($parts[1]);
        }
        return implode('_', $parts);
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
        $og_title = $this->title_for_later_page($this->get_og_title($post));
        echo '<meta property="og:title" content="' . esc_attr($og_title) . '">' . "\n";
        
        // og:description
        $og_description = $this->get_og_description($post);
        if (class_exists('AISEO_Meta')) {
            $og_description = AISEO_Meta::description_for_page($og_description);
        }
        if (!empty($og_description)) {
            echo '<meta property="og:description" content="' . esc_attr($og_description) . '">' . "\n";
        }
        
        $og_url = class_exists('AISEO_Meta') ? AISEO_Meta::canonical_url($post) : get_permalink($post->ID);
        echo '<meta property="og:url" content="' . esc_url($og_url) . '">' . "\n";
        
        // og:site_name
        $site_name = get_bloginfo('name');
        echo '<meta property="og:site_name" content="' . esc_attr($site_name) . '">' . "\n";
        
        // og:image
        $og_image = $this->get_og_image($post);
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

        $this->output_video_tags($post);
        
        $this->output_locale_tags();
        
        // Article-specific tags
        if ($og_type === 'article') {
            // article:published_time
            echo '<meta property="article:published_time" content="' . esc_attr(get_the_date('c', $post->ID)) . '">' . "\n";
            
            // article:modified_time
            echo '<meta property="article:modified_time" content="' . esc_attr(get_the_modified_date('c', $post->ID)) . '">' . "\n";
            
            // article:author
            $author_id = $post->post_author;
            $author = get_userdata($author_id);
            $author_hidden = false;
            if (class_exists('AISEO_Robots')) {
                $robots = (new AISEO_Robots())->get_settings();
                $author_hidden = !empty($robots['noindex_author_archives']);
            }
            if (!$author_hidden && $author && in_array(get_user_meta($author->ID, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
                $author_hidden = true;
            }
            if ($author && !$author_hidden) {
                $author_url = get_author_posts_url($author->ID);
                if (is_string($author_url) && $author_url !== '') {
                    echo '<meta property="article:author" content="' . esc_url($author_url) . '">' . "\n";
                }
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
                $price = $product->get_price();
                if (($price === '' || $price === null || !is_numeric($price)) && $product->is_type('variable') && method_exists($product, 'get_variation_price')) {
                    $price = $product->get_variation_price('min', true);
                }
                if ($price !== '' && $price !== null && is_numeric($price)) {
                    echo '<meta property="product:price:amount" content="' . esc_attr((string) $price) . '">' . "\n";
                    $currency = function_exists('get_woocommerce_currency') ? get_woocommerce_currency() : '';
                    if (is_string($currency) && $currency !== '') {
                        echo '<meta property="product:price:currency" content="' . esc_attr($currency) . '">' . "\n";
                    }
                }
                $availability = 'oos';
                if (method_exists($product, 'is_on_backorder') && $product->is_on_backorder()) {
                    $availability = 'pending';
                } elseif ($product->is_in_stock()) {
                    $availability = 'instock';
                }
                echo '<meta property="product:availability" content="' . esc_attr($availability) . '">' . "\n";
                $sku = $product->get_sku();
                if (is_string($sku) && $sku !== '') {
                    echo '<meta property="product:retailer_item_id" content="' . esc_attr($sku) . '">' . "\n";
                }
                if (class_exists('AISEO_Schema')) {
                    $brand = AISEO_Schema::product_brand_name($post->ID, $product);
                    if (is_string($brand) && trim($brand) !== '') {
                        echo '<meta property="product:brand" content="' . esc_attr(wp_strip_all_tags($brand)) . '">' . "\n";
                    }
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
        
        // twitter:card
        $card_type = $this->get_twitter_card_type($post);
        echo '<meta name="twitter:card" content="' . esc_attr($card_type) . '">' . "\n";
        
        // twitter:title
        $twitter_title = $this->title_for_later_page($this->get_twitter_title($post));
        echo '<meta name="twitter:title" content="' . esc_attr($twitter_title) . '">' . "\n";
        
        // twitter:description
        $twitter_description = $this->get_twitter_description($post);
        if (class_exists('AISEO_Meta')) {
            $twitter_description = AISEO_Meta::description_for_page($twitter_description);
        }
        if (!empty($twitter_description)) {
            echo '<meta name="twitter:description" content="' . esc_attr($twitter_description) . '">' . "\n";
        }
        
        // twitter:image
        $twitter_image = $this->get_twitter_image($post);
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
     * Share the same video the sitemap uses, when the page has one.
     *
     * @param WP_Post $post Post.
     */
    private function output_video_tags($post) {
        if (!class_exists('AISEO_Schema')) {
            return;
        }
        $url = (new AISEO_Schema())->video_url_for_post($post);
        if (!is_string($url) || $url === '') {
            return;
        }
        echo '<meta property="og:video" content="' . esc_url($url) . '">' . "\n";
        if (stripos($url, 'https://') === 0) {
            echo '<meta property="og:video:secure_url" content="' . esc_url($url) . '">' . "\n";
        }
        $type = '';
        if (preg_match('/\.mp4(\?|#|$)/i', $url)) {
            $type = 'video/mp4';
        } elseif (preg_match('/\.webm(\?|#|$)/i', $url)) {
            $type = 'video/webm';
        } elseif (preg_match('/\.ogg(\?|#|$)/i', $url)) {
            $type = 'video/ogg';
        }
        if ($type !== '') {
            echo '<meta property="og:video:type" content="' . esc_attr($type) . '">' . "\n";
        }
    }
    
    /**
     * Get Open Graph type
     *
     * @param WP_Post $post Post object
     * @return string OG type
     */
    private function get_og_type($post) {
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
        
        if (!empty($custom_title)) {
            return $custom_title;
        }
        
        // Use SEO title if available
        $seo_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
        
        if (!empty($seo_title)) {
            return $seo_title;
        }

        if (class_exists('AISEO_Homepage_SEO')) {
            $home_title = AISEO_Homepage_SEO::saved_front_title($post);
            if ($home_title !== '') {
                return $home_title;
            }
        }

        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_title($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        
        return $post->post_title;
    }

    /**
     * A later page of a split post names that page, once.
     *
     * @param string $title Share title.
     * @return string
     */
    private function title_for_later_page($title) {
        $title = is_string($title) ? trim($title) : '';
        $page = max((int) get_query_var('paged'), (int) get_query_var('page'));
        if ($page < 2 || $title === '') {
            return $title;
        }
        $suffix = sprintf(
            /* translators: %d: page number. */
            __('Page %d', 'seo-wordpress'),
            $page
        );
        if (stripos($title, $suffix) !== false) {
            return $title;
        }
        $separator = '|';
        if (class_exists('AISEO_Title_Templates')) {
            $templates = (new AISEO_Title_Templates())->get_templates();
            if (!empty($templates['separator']) && is_string($templates['separator'])) {
                $separator = $templates['separator'];
            }
        }
        return $title . ' ' . $separator . ' ' . $suffix;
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
        
        if (!empty($custom_description)) {
            return $custom_description;
        }
        
        // Use SEO description if available
        $seo_description = get_post_meta($post->ID, '_aiseo_meta_description', true);
        
        if (!empty($seo_description)) {
            return $seo_description;
        }

        if (class_exists('AISEO_Homepage_SEO')) {
            $home_description = AISEO_Homepage_SEO::saved_front_description($post);
            if ($home_description !== '') {
                return $home_description;
            }
        }

        if (class_exists('AISEO_Title_Templates')) {
            $formatted = (new AISEO_Title_Templates())->format_post_description($post);
            if ($formatted !== '') {
                return $formatted;
            }
        }
        
        // Fallback to excerpt or content
        if (!empty($post->post_excerpt)) {
            return AISEO_Helpers::truncate_text($post->post_excerpt, 200);
        }
        
        return AISEO_Helpers::truncate_text(AISEO_Helpers::post_plain_text($post), 200);
    }
    
    /**
     * Get Open Graph image
     *
     * @param WP_Post $post Post object
     * @return array|false Image data or false
     */
    private function get_og_image($post) {
        // Check for custom OG image
        $custom_image_id = get_post_meta($post->ID, '_aiseo_og_image', true);
        
        if ($custom_image_id) {
            return $this->get_image_data($custom_image_id);
        }
        
        // Use featured image
        $thumbnail_id = get_post_thumbnail_id($post->ID);
        
        if ($thumbnail_id) {
            return $this->get_image_data($thumbnail_id);
        }

        $product_image = $this->product_share_image($post);
        if ($product_image) {
            return $product_image;
        }
        
        // Fallback to first image in content
        $first_image = $this->get_first_content_image($post->post_content);
        
        if ($first_image) {
            return $first_image;
        }

        if (class_exists('AISEO_Helpers')) {
            $builder_image = AISEO_Helpers::builder_image_url($post->ID);
            if ($builder_image !== '') {
                $builder_alts = AISEO_Helpers::builder_image_alts($post->ID);
                $builder_alt = (is_array($builder_alts) && isset($builder_alts[0]) && is_string($builder_alts[0])) ? $builder_alts[0] : '';
                return array(
                    'url' => $builder_image,
                    'alt' => $builder_alt,
                );
            }
        }
        
        // Fallback to default site image
        $default_image_id = get_option('aiseo_default_og_image');
        
        if ($default_image_id) {
            return $this->get_image_data($default_image_id);
        }

        return $this->get_site_logo_image();
    }

    /**
     * Gallery or variation image when a product has no featured image.
     *
     * @param WP_Post $post Post.
     * @return array|false
     */
    private function product_share_image($post) {
        if (!$post instanceof WP_Post || $post->post_type !== 'product' || !function_exists('wc_get_product')) {
            return false;
        }
        $product = wc_get_product($post->ID);
        if (!$product) {
            return false;
        }
        if (method_exists($product, 'get_gallery_image_ids')) {
            foreach ($product->get_gallery_image_ids() as $attachment_id) {
                $image = $this->get_image_data((int) $attachment_id);
                if ($image) {
                    return $image;
                }
            }
        }
        if (method_exists($product, 'is_type') && $product->is_type('variable') && method_exists($product, 'get_children')) {
            foreach ($product->get_children() as $child_id) {
                $child = wc_get_product($child_id);
                if (!$child || !method_exists($child, 'get_image_id')) {
                    continue;
                }
                $image = $this->get_image_data((int) $child->get_image_id());
                if ($image) {
                    return $image;
                }
            }
        }
        return false;
    }

    /**
     * Site logo, or the default social image, for pages without their own image.
     *
     * @return array|false
     */
    private function get_site_logo_image() {
        $logo_id = (int) get_theme_mod('custom_logo');
        if (!$logo_id) {
            $logo_id = (int) get_option('aiseo_default_og_image');
        }
        if (!$logo_id) {
            return false;
        }
        return $this->get_image_data($logo_id);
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
        if (has_post_thumbnail($post->ID) || $this->product_share_image($post)) {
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
        
        if (!empty($custom_title)) {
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
        
        if (!empty($custom_description)) {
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
        // Check for custom Twitter image
        $custom_image_id = get_post_meta($post->ID, '_aiseo_twitter_image', true);
        
        if ($custom_image_id) {
            return $this->get_image_data($custom_image_id);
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
    private function get_image_data($attachment_id) {
        $image = wp_get_attachment_image_src($attachment_id, 'full');
        
        if (!$image) {
            return false;
        }
        
        $alt_text = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
        if ((!is_string($alt_text) || trim($alt_text) === '') && class_exists('AISEO_Image_SEO')) {
            $alt_text = AISEO_Image_SEO::name_alt($attachment_id);
        }
        
        return array(
            'url' => $image[0],
            'width' => $image[1],
            'height' => $image[2],
            'alt' => $alt_text ?: '',
        );
    }
    
    /**
     * Get first image from post content
     *
     * @param string $content Post content
     * @return array|false Image data or false
     */
    private function get_first_content_image($content) {
        $content = (string) $content;
        $tag = '';
        if (preg_match('/<img\b[^>]*>/i', $content, $tag_match)) {
            $tag = $tag_match[0];
        }
        if ($tag === '') {
            $divi = $this->first_divi_share_image($content);
            if ($divi) {
                return $divi;
            }
            $gallery = $this->first_gallery_share_image($content);
            if ($gallery) {
                return $gallery;
            }
        }
        $src = '';
        if ($tag !== '' && preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $matches)) {
            $src = $matches[1];
        }
        if ($src === '') {
            preg_match('/\bsrc=["\'](https?:\/\/[^"\']+\.(?:jpe?g|png|gif|webp)(?:\?[^"\']*)?)["\']/i', $content, $matches);
            $src = !empty($matches[1]) ? $matches[1] : '';
        }
        if ($src === '') {
            return false;
        }
        $alt_text = '';
        if ($tag !== '' && preg_match('/\balt=["\']([^"\']*)["\']/i', $tag, $alt_matches)) {
            $alt_text = trim($alt_matches[1]);
        }
        if ($alt_text === '') {
            $attachment_id = attachment_url_to_postid($src);
            if ($attachment_id) {
                $stored = get_post_meta($attachment_id, '_wp_attachment_image_alt', true);
                if (is_string($stored) && trim($stored) !== '') {
                    $alt_text = trim($stored);
                } elseif (class_exists('AISEO_Image_SEO')) {
                    $named = AISEO_Image_SEO::name_alt($attachment_id);
                    $alt_text = is_string($named) ? $named : '';
                }
            }
        }
        return array(
            'url' => $src,
            'alt' => $alt_text,
        );
    }

    /**
     * First Divi image module when the content has no img tag.
     * The caption is the shortcode alt. A filename is not used as alt text.
     *
     * @param string $content Post content.
     * @return array|false
     */
    private function first_divi_share_image($content) {
        if (preg_match('/\[et_pb_(?:fullwidth_)?image\b([^\]]*)\]/i', (string) $content, $divi)
            && preg_match('/\bsrc=["\']([^"\']+)["\']/i', $divi[1], $src) && $src[1] !== '') {
            $alt = '';
            if (preg_match('/\balt=["\']([^"\']*)["\']/i', $divi[1], $alt_match)) {
                $alt = trim(html_entity_decode($alt_match[1]));
            }
            return array(
                'url' => $src[1],
                'alt' => $alt,
            );
        }
        return $this->first_divi_gallery_image($content);
    }

    /**
     * First picture in a Divi gallery when the page has no image module.
     *
     * @param string $content Post content.
     * @return array|false
     */
    private function first_divi_gallery_image($content) {
        if (!preg_match('/\[et_pb_gallery\b([^\]]*)\]/i', (string) $content, $gallery)) {
            return false;
        }
        if (!preg_match('/\bgallery_ids=["\']([0-9,\s]+)["\']/i', $gallery[1], $ids)) {
            return false;
        }
        foreach (preg_split('/\s*,\s*/', $ids[1]) as $id) {
            $id = (int) $id;
            if ($id < 1) {
                continue;
            }
            $url = wp_get_attachment_image_url($id, 'full');
            if (!is_string($url) || $url === '') {
                continue;
            }
            $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
            return array(
                'url' => $url,
                'alt' => is_string($stored) ? trim($stored) : '',
            );
        }
        return false;
    }

    /**
     * First picture in a WordPress gallery shortcode.
     *
     * @param string $content Post content.
     * @return array|false
     */
    private function first_gallery_share_image($content) {
        if (!preg_match('/\[gallery\b([^\]]*)\]/i', (string) $content, $gallery)) {
            return false;
        }
        if (!preg_match('/\bids=["\']([0-9,\s]+)["\']/i', $gallery[1], $ids)) {
            return false;
        }
        foreach (preg_split('/\s*,\s*/', $ids[1]) as $id) {
            $id = (int) $id;
            if ($id < 1) {
                continue;
            }
            $url = wp_get_attachment_image_url($id, 'full');
            if (!is_string($url) || $url === '') {
                continue;
            }
            $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
            return array(
                'url' => $url,
                'alt' => is_string($stored) ? trim($stored) : '',
            );
        }
        return false;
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
                'og:url' => class_exists('AISEO_Meta') ? AISEO_Meta::canonical_url($post) : get_permalink($post_id),
                'og:site_name' => get_bloginfo('name'),
                'og:image' => $og_image ? $og_image['url'] : '',
                'og:locale' => $this->og_locale(get_locale()),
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

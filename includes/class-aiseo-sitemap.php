<?php
/**
 * AISEO XML Sitemap Generator
 *
 * Generates and manages XML sitemaps for search engines
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Sitemap {
    
    /**
     * Sitemap cache key
     */
    const CACHE_KEY = 'aiseo_sitemap_cache';
    
    /**
     * Cache duration (12 hours)
     */
    const CACHE_DURATION = 43200;

    /**
     * URLs in one post-type sitemap file.
     */
    const URLS_PER_SITEMAP = 1000;
    
    public function init() {
        if (!$this->is_enabled()) {
            return;
        }
        // Disable WordPress core sitemaps (we're replacing them)
        add_filter('wp_sitemaps_enabled', '__return_false');
        
        // Prevent trailing slash redirect for sitemap URLs
        add_filter('redirect_canonical', array($this, 'prevent_sitemap_redirect'), 10, 2);
        
        // Add rewrite rules for sitemap
        add_action('init', array($this, 'add_rewrite_rules'));
        
        // Handle sitemap requests
        add_action('template_redirect', array($this, 'handle_sitemap_request'));
        
        // Clear cache on post save/delete
        add_action('save_post', array($this, 'clear_cache'));
        add_action('delete_post', array($this, 'clear_cache'));
        
        // Add sitemap to robots.txt
        add_filter('robots_txt', array($this, 'add_sitemap_to_robots'), 10, 2);
    }

    /**
     * Whether the XML sitemap is switched on.
     *
     * @return bool
     */
    public function is_enabled() {
        $enabled = get_option('aiseo_enable_sitemap', '1');
        return !in_array($enabled, array(false, 0, '0', ''), true);
    }
    
    /**
     * Add rewrite rules for sitemap
     */
    public function add_rewrite_rules() {
        // Add query vars
        add_filter('query_vars', array($this, 'register_query_vars'));
        add_filter('rewrite_rules_array', array($this, 'register_rewrite_rules'));
    }

    /**
     * @param array $vars Query vars.
     * @return array
     */
    public function register_query_vars($vars) {
        $vars[] = 'aiseo_sitemap';
        $vars[] = 'aiseo_sitemap_type';
        return $vars;
    }

    /**
     * @param array $rules Existing rewrite rules.
     * @return array
     */
    public function register_rewrite_rules($rules) {
        $new_rules = array(
            '^sitemap_index\.xml$' => 'index.php?aiseo_sitemap=index',
            '^post-sitemap\.xml$' => 'index.php?aiseo_sitemap=posts-post-1',
            '^page-sitemap\.xml$' => 'index.php?aiseo_sitemap=posts-page-1',
            '^google-news-sitemap\.xml$' => 'index.php?aiseo_sitemap=newsfeed',
            '^video-sitemap\.xml$' => 'index.php?aiseo_sitemap=videofeed',
            '^image-sitemap\.xml$' => 'index.php?aiseo_sitemap=imagefeed',
            '^([a-z0-9_-]+)-sitemap\.xml$' => 'index.php?aiseo_sitemap=posts-$matches[1]-1',
            '^category-sitemap\.xml$' => 'index.php?aiseo_sitemap=taxonomies-category-1',
            '^post_tag-sitemap\.xml$' => 'index.php?aiseo_sitemap=taxonomies-post_tag-1',
            '^wp-sitemap\.xml$' => 'index.php?aiseo_sitemap=index',
            '^sitemap\.xml$' => 'index.php?aiseo_sitemap=index',
            '^wp-sitemap-posts-([^-]+)-([0-9]+)\.xml$' => 'index.php?aiseo_sitemap=posts-$matches[1]-$matches[2]',
            '^wp-sitemap-taxonomies-([^-]+)-([0-9]+)\.xml$' => 'index.php?aiseo_sitemap=taxonomies-$matches[1]-$matches[2]',
            '^wp-sitemap-users-([0-9]+)\.xml$' => 'index.php?aiseo_sitemap=users-$matches[1]',
        );
        return $new_rules + $rules;
    }
    
    /**
     * Handle sitemap requests
     */
    public function handle_sitemap_request() {
        $requested = isset($_SERVER['REQUEST_URI']) ? (string) wp_unslash($_SERVER['REQUEST_URI']) : '';
        if (strpos($requested, 'sitemap') === false || !$this->is_enabled()) {
            return;
        }
        $sitemap = $this->sitemap_var_from_request();
        if ($sitemap === '') {
            $query_sitemap = get_query_var('aiseo_sitemap');
            $sitemap = is_string($query_sitemap) ? $query_sitemap : '';
        }
        
        if ($sitemap === '') {
            return;
        }

        status_header(200);
        if (isset($GLOBALS['wp_query']) && $GLOBALS['wp_query'] instanceof WP_Query) {
            $GLOBALS['wp_query']->is_404 = false;
        }
        
        // Generate sitemap
        if ($sitemap === '1' || $sitemap === 'index') {
            $this->output_sitemap_index();
        } elseif ($sitemap === 'newsfeed') {
            $this->output_news_sitemap();
        } elseif ($sitemap === 'videofeed' || strpos($sitemap, 'videofeed-') === 0) {
            $video_page = $sitemap === 'videofeed' ? 1 : (int) substr($sitemap, strlen('videofeed-'));
            $this->output_video_sitemap(max(1, $video_page));
        } elseif ($sitemap === 'imagefeed' || strpos($sitemap, 'imagefeed-') === 0) {
            $image_page = $sitemap === 'imagefeed' ? 1 : (int) substr($sitemap, strlen('imagefeed-'));
            $this->output_image_sitemap(max(1, $image_page));
        } else {
            // Parse WordPress standard format: posts-{type}-{page} or taxonomies-{type}-{page} or users-{page}
            $parts = explode('-', $sitemap);
            if (count($parts) >= 3 && $parts[0] === 'posts') {
                $page = intval(array_pop($parts));
                array_shift($parts);
                $post_type = implode('-', $parts);
                $this->output_sitemap($post_type, max(1, $page));
            } elseif (count($parts) >= 3 && $parts[0] === 'taxonomies') {
                $page = intval(array_pop($parts));
                array_shift($parts);
                $taxonomy = implode('-', $parts);
                $this->output_taxonomy_sitemap($taxonomy, max(1, $page));
            } elseif (count($parts) >= 2 && $parts[0] === 'users') {
                // users-1 format
                $page = isset($parts[1]) ? intval($parts[1]) : 1;
                $this->output_users_sitemap($page);
            } else {
                // Legacy format support
                $this->output_sitemap($sitemap);
            }
        }
        
        exit;
    }

    /**
     * Read a sitemap address directly from the request path.
     * This still serves the file when the rewrite rules have not been flushed.
     *
     * @return string Sitemap query value, or an empty string.
     */
    private function sitemap_var_from_request() {
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = wp_parse_url($requested, PHP_URL_PATH);
        $path = trim((string) $path, '/');

        if ($path === 'sitemap_index.xml' || $path === 'sitemap.xml' || $path === 'wp-sitemap.xml') {
            return 'index';
        }
        if ($path === 'google-news-sitemap.xml') {
            return 'newsfeed';
        }
        if ($path === 'video-sitemap.xml') {
            return 'videofeed';
        }
        if (preg_match('/^video-sitemap([2-9][0-9]*)\.xml$/', $path, $matches)) {
            return 'videofeed-' . $matches[1];
        }
        if ($path === 'image-sitemap.xml') {
            return 'imagefeed';
        }
        if (preg_match('/^image-sitemap([2-9][0-9]*)\.xml$/', $path, $matches)) {
            return 'imagefeed-' . $matches[1];
        }
        if (preg_match('/^wp-sitemap-posts-([a-z0-9_-]+)-([0-9]+)\.xml$/', $path, $matches)) {
            return 'posts-' . $matches[1] . '-' . $matches[2];
        }
        if (preg_match('/^wp-sitemap-taxonomies-([a-z0-9_-]+)-([0-9]+)\.xml$/', $path, $matches)) {
            return 'taxonomies-' . $matches[1] . '-' . $matches[2];
        }
        if (preg_match('/^wp-sitemap-users-([0-9]+)\.xml$/', $path, $matches)) {
            return 'users-' . $matches[1];
        }
        if ($path === 'author-sitemap.xml') {
            return 'users-1';
        }
        if (preg_match('/^([a-z0-9_-]+)-sitemap\.xml$/', $path, $matches)) {
            if (taxonomy_exists($matches[1]) && !post_type_exists($matches[1])) {
                return 'taxonomies-' . $matches[1] . '-1';
            }
            return 'posts-' . $matches[1] . '-1';
        }
        return '';
    }
    
    /**
     * Output sitemap index
     */
    private function output_sitemap_index() {
        $this->cached_xml('index', function () {
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<?xml-stylesheet type="text/xsl" href="' . esc_url(plugins_url('assets/sitemap.xsl', dirname(__FILE__))) . '"?>' . "\n";
        echo '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        
        // Get enabled post types
        $post_types = $this->get_enabled_post_types();
        
        foreach ($post_types as $post_type) {
            $lastmod = $this->get_post_type_lastmod($post_type);
            if (!$lastmod) {
                continue;
            }
            $pages = (int) ceil($this->count_sitemap_posts($post_type) / self::URLS_PER_SITEMAP);
            if ($pages < 1) {
                continue;
            }
            for ($page = 1; $page <= $pages; $page++) {
                echo "\t<sitemap>\n";
                echo "\t\t<loc>" . esc_url($this->post_sitemap_loc($post_type, $page)) . "</loc>\n";
                echo "\t\t<lastmod>" . esc_html($lastmod) . "</lastmod>\n";
                echo "\t</sitemap>\n";
            }
        }
        
        // Add taxonomy sitemaps
        $taxonomies = $this->get_enabled_taxonomies();
        
        foreach ($taxonomies as $taxonomy) {
            $lastmod = $this->get_taxonomy_lastmod($taxonomy);
            if (!$lastmod) {
                continue;
            }
            $count = $this->listed_term_count($taxonomy);
            $pages = (int) ceil($count / self::URLS_PER_SITEMAP);
            if ($pages < 1) {
                continue;
            }
            for ($page = 1; $page <= $pages; $page++) {
                echo "\t<sitemap>\n";
                echo "\t\t<loc>" . esc_url($this->taxonomy_sitemap_loc($taxonomy, $page)) . "</loc>\n";
                echo "\t\t<lastmod>" . esc_html($lastmod) . "</lastmod>\n";
                echo "\t</sitemap>\n";
            }
        }

        $robots = class_exists('AISEO_Robots') ? (new AISEO_Robots())->get_settings() : array();
        if (empty($robots['noindex_author_archives'])) {
            $author_pages = (int) ceil($this->author_count() / self::URLS_PER_SITEMAP);
            for ($page = 1; $page <= $author_pages; $page++) {
                echo "\t<sitemap>\n";
                echo "\t\t<loc>" . esc_url($this->author_sitemap_loc($page)) . "</loc>\n";
                echo "\t</sitemap>\n";
            }
        }

        if ($this->news_sitemap_count() > 0) {
            echo "\t<sitemap>\n";
            echo "\t\t<loc>" . esc_url(home_url('/google-news-sitemap.xml')) . "</loc>\n";
            echo "\t</sitemap>\n";
        }
        $video_pages = (int) ceil($this->video_post_count() / self::URLS_PER_SITEMAP);
        for ($page = 1; $page <= $video_pages; $page++) {
            echo "\t<sitemap>\n";
            echo "\t\t<loc>" . esc_url($this->video_sitemap_loc($page)) . "</loc>\n";
            echo "\t</sitemap>\n";
        }
        $image_pages = (int) ceil($this->image_sitemap_count() / self::URLS_PER_SITEMAP);
        for ($page = 1; $page <= $image_pages; $page++) {
            echo "\t<sitemap>\n";
            echo "\t\t<loc>" . esc_url($this->image_sitemap_loc($page)) . "</loc>\n";
            echo "\t</sitemap>\n";
        }
        
        echo '</sitemapindex>';
        });
    }

    /**
     * Serve generated XML from a transient so crawlers do not rebuild it.
     *
     * @param string   $suffix   Cache key suffix.
     * @param callable $builder  Prints the XML body.
     * @param int|null $duration Cache lifetime in seconds.
     */
    private function cached_xml($suffix, $builder, $duration = null) {
        $cache_key = $this->cache_key($suffix);
        $cached = get_transient($cache_key);
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, follow');
        if (is_string($cached) && $cached !== '') {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML sitemap output with proper content-type header
            echo $cached;
            return;
        }
        ob_start();
        $builder();
        $xml = ob_get_clean();
        if (!is_string($xml) || $xml === '') {
            return;
        }
        set_transient($cache_key, $xml, $duration === null ? self::CACHE_DURATION : (int) $duration);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML sitemap output with proper content-type header
        echo $xml;
    }

    /**
     * Google News sitemap of recent items from the news post type.
     */
    private function output_news_sitemap() {
        $this->cached_xml('news', function () {
        $language = get_option('aiseo_news_language', '');
        if (!is_string($language) || $language === '') {
            $language = get_bloginfo('language');
        }
        $language = strtolower(str_replace('_', '-', (string) $language));
        $primary = strstr($language, '-', true);
        if (is_string($primary) && $primary !== '') {
            $language = $primary;
        }
        if (!preg_match('/^[a-z]{2,3}$/', $language)) {
            $language = 'en';
        }
        $publication = get_option('aiseo_news_publication', '');
        if (!is_string($publication) || $publication === '') {
            $publication = wp_strip_all_tags(get_bloginfo('name'));
        } else {
            $publication = wp_strip_all_tags($publication);
        }

        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:news="http://www.google.com/schemas/sitemap-news/0.9">' . "\n";
        foreach ($this->get_news_posts() as $post) {
            $loc = get_permalink($post);
            if (! is_string($loc) || $loc === '') {
                continue;
            }
            $title = wp_strip_all_tags(get_the_title($post));
            $published = get_post_time('c', true, $post);
            echo "\t<url>\n";
            echo "\t\t<loc>" . esc_url($loc) . "</loc>\n";
            echo "\t\t<news:news>\n";
            echo "\t\t\t<news:publication>\n";
            echo "\t\t\t\t<news:name>" . esc_html($publication) . "</news:name>\n";
            echo "\t\t\t\t<news:language>" . esc_html($language) . "</news:language>\n";
            echo "\t\t\t</news:publication>\n";
            echo "\t\t\t<news:publication_date>" . esc_html($published) . "</news:publication_date>\n";
            echo "\t\t\t<news:title>" . esc_html($title) . "</news:title>\n";
            echo "\t\t</news:news>\n";
            echo "\t</url>\n";
        }
        echo '</urlset>';
        }, HOUR_IN_SECONDS);
    }

    /**
     * @return string News post type name, or empty.
     */
    public function news_post_type() {
        return post_type_exists('news') ? 'news' : 'post';
    }

    /**
     * News URLs the news sitemap file would list.
     *
     * @return int
     */
    private function news_sitemap_count() {
        $count = 0;
        foreach ($this->get_news_posts() as $post) {
            $loc = get_permalink($post);
            if (is_string($loc) && $loc !== '') {
                $count++;
            }
        }
        return $count;
    }

    /**
     * News items from the last two days (Google News limit).
     *
     * @return WP_Post[]
     */
    private function get_news_posts() {
        $types = get_post_types(array('public' => true), 'names');
        unset($types['attachment']);
        if (!$types) {
            return array();
        }
        $posts = get_posts(array(
            'post_type' => array_values($types),
            'post_status' => 'publish',
            'posts_per_page' => 200,
            'orderby' => 'date',
            'order' => 'DESC',
            'has_password' => false,
            'date_query' => array(
                array(
                    'after' => '48 hours ago',
                    'inclusive' => true,
                ),
            ),
        ));
        $kept = array();
        foreach ($posts as $post) {
            $exclude_sitemap = get_post_meta($post->ID, '_aiseo_exclude_sitemap', true);
            if ($this->post_is_noindex($post->ID) || (class_exists('AISEO_Meta') && AISEO_Meta::canonical_points_elsewhere($post)) || in_array($exclude_sitemap, array(true, 1, '1'), true)) {
                continue;
            }
            $schema_type = strtolower((string) get_post_meta($post->ID, '_aiseo_schema_type', true));
            if ($post->post_type !== 'news' && $schema_type !== 'newsarticle') {
                continue;
            }
            $kept[] = $post;
        }
        return $kept;
    }

    /**
     * Video sitemap for posts that embed YouTube or Vimeo.
     */
    private function output_video_sitemap($page = 1) {
        $page = max(1, (int) $page);
        $this->cached_xml('videos_' . $page, function () use ($page) {
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:video="http://www.google.com/schemas/sitemap-video/1.1">' . "\n";
        $schema = class_exists('AISEO_Schema') ? new AISEO_Schema() : null;
        foreach ($this->get_video_posts($page) as $post) {
            $loc = get_permalink($post);
            $video_url = $schema ? $schema->video_url_for_post($post) : '';
            if (!is_string($loc) || $loc === '' || !is_string($video_url) || $video_url === '') {
                continue;
            }
            $title = $this->video_title($post);
            $thumb = $this->video_thumbnail($post, $video_url);
            $description = $this->video_description($post, $title);
            if ($thumb === '' || $title === '' || $description === '') {
                continue;
            }
            $published = get_post_time('c', true, $post);
            echo "\t<url>\n";
            echo "\t\t<loc>" . esc_url($loc) . "</loc>\n";
            echo "\t\t<video:video>\n";
            echo "\t\t\t<video:thumbnail_loc>" . esc_url($thumb) . "</video:thumbnail_loc>\n";
            echo "\t\t\t<video:title>" . esc_html($title) . "</video:title>\n";
            echo "\t\t\t<video:description>" . esc_html($description) . "</video:description>\n";
            $location = $this->video_is_file($video_url) ? 'video:content_loc' : 'video:player_loc';
            echo "\t\t\t<" . $location . ">" . esc_url($video_url) . "</" . $location . ">\n";
            if (is_string($published) && $published !== '') {
                echo "\t\t\t<video:publication_date>" . esc_html($published) . "</video:publication_date>\n";
            }
            echo "\t\t</video:video>\n";
            echo "\t</url>\n";
        }
        echo '</urlset>';
        });
    }

    /**
     * @param WP_Post $post      Post.
     * @param string  $video_url Player URL.
     * @return string
     */
    private function video_thumbnail($post, $video_url) {
        $thumb = get_the_post_thumbnail_url($post, 'full');
        if (!is_string($thumb) || $thumb === '') {
            $thumb = class_exists('AISEO_Helpers') ? AISEO_Helpers::builder_image_url($post->ID) : '';
        }
        if (is_string($thumb) && $thumb !== '') {
            return $thumb;
        }
        if (preg_match('#(?:watch\?v=|embed/|youtu\.be/)([A-Za-z0-9_-]{11})#', $video_url, $id)) {
            return 'https://i.ytimg.com/vi/' . $id[1] . '/hqdefault.jpg';
        }
        $logo_id = (int) get_theme_mod('custom_logo');
        if ($logo_id) {
            $logo = wp_get_attachment_image_url($logo_id, 'full');
            if (is_string($logo) && $logo !== '') {
                return $logo;
            }
        }
        return '';
    }

    /**
     * @param WP_Post $post Post.
     * @return string
     */
    private function video_title($post) {
        $saved = get_post_meta($post->ID, '_aiseo_meta_title', true);
        $title = (is_string($saved) && trim($saved) !== '') ? $saved : get_the_title($post);
        return wp_strip_all_tags((string) $title);
    }

    /**
     * @param WP_Post $post  Post.
     * @param string  $title Video title used when the post has no description.
     * @return string
     */
    private function video_description($post, $title) {
        $saved = get_post_meta($post->ID, '_aiseo_meta_description', true);
        $text = is_string($saved) ? trim(wp_strip_all_tags($saved)) : '';
        if ($text === '' && class_exists('AISEO_Title_Templates')) {
            $text = (new AISEO_Title_Templates())->format_post_description($post);
        }
        if ($text === '') {
            $text = is_string($post->post_excerpt) ? $post->post_excerpt : '';
        }
        if ($text === '' && class_exists('AISEO_Helpers')) {
            $text = AISEO_Helpers::post_plain_text($post);
        }
        $text = class_exists('AISEO_Helpers') ? AISEO_Helpers::truncate_text(wp_strip_all_tags((string) $text), 160) : wp_strip_all_tags((string) $text);
        if (!is_string($text) || $text === '') {
            return $title;
        }
        return $text;
    }

    /**
     * A file address uses content_loc. YouTube and Vimeo keep player_loc.
     *
     * @param string $url Video address.
     * @return bool
     */
    private function video_is_file($url) {
        $path = (string) wp_parse_url((string) $url, PHP_URL_PATH);
        return (bool) preg_match('/\.(mp4|webm|ogg)$/i', $path);
    }

    /**
     * Page 1 keeps the existing video-sitemap.xml address.
     *
     * @param int $page Page number.
     * @return string
     */
    private function video_sitemap_loc($page) {
        $page = max(1, (int) $page);
        if ($page === 1) {
            return home_url('/video-sitemap.xml');
        }
        return home_url('/video-sitemap' . $page . '.xml');
    }

    /**
     * Image sitemap of featured, gallery and in-content images, like Rank Math.
     */
    private function output_image_sitemap($page = 1) {
        $page = max(1, (int) $page);
        $this->cached_xml('images_' . $page, function () use ($page) {
        echo '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        $exclude = $this->sitemap_excluded_ids('page');
        foreach ($this->image_sitemap_posts($page) as $post) {
            if (!$post instanceof WP_Post || isset($exclude[(int) $post->ID])) {
                continue;
            }
            $images = $this->get_post_images($post);
            if (!$images) {
                continue;
            }
            $loc = get_permalink($post);
            if (!is_string($loc) || $loc === '') {
                continue;
            }
            echo "\t<url>\n";
            echo "\t\t<loc>" . esc_url($loc) . "</loc>\n";
            foreach ($images as $image) {
                echo "\t\t<image:image>\n";
                echo "\t\t\t<image:loc>" . esc_url($image['url']) . "</image:loc>\n";
                if (!empty($image['title'])) {
                    echo "\t\t\t<image:title>" . esc_html($image['title']) . "</image:title>\n";
                }
                if (!empty($image['caption'])) {
                    echo "\t\t\t<image:caption>" . esc_html($image['caption']) . "</image:caption>\n";
                }
                echo "\t\t</image:image>\n";
            }
            echo "\t</url>\n";
        }
        echo '</urlset>';
        });
    }

    /**
     * @param int $page Page number.
     * @return WP_Post[]
     */
    private function image_sitemap_posts($page) {
        $ids = $this->image_sitemap_ids();
        $page = max(1, (int) $page);
        $slice = array_slice($ids, ($page - 1) * self::URLS_PER_SITEMAP, self::URLS_PER_SITEMAP);
        $posts = array();
        foreach ($slice as $id) {
            $post = get_post($id);
            if ($post instanceof WP_Post) {
                $posts[] = $post;
            }
        }
        return $posts;
    }

    /**
     * Posts the image sitemap lists. A post with no images is not a URL.
     *
     * @return int
     */
    private function image_sitemap_count() {
        return count($this->image_sitemap_ids());
    }

    /**
     * Published posts that have at least one image the sitemap can list.
     *
     * @return int[]
     */
    private function image_sitemap_ids() {
        $args = $this->image_sitemap_args(1);
        if (!$args) {
            return array();
        }
        $args['posts_per_page'] = -1;
        $args['paged'] = 1;
        $args['fields'] = 'ids';
        $args['no_found_rows'] = true;
        $query = new WP_Query($args);
        $ids = is_array($query->posts) ? $query->posts : array();
        $exclude = $this->sitemap_excluded_ids('page');
        $listed = array();
        foreach ($ids as $id) {
            $post = get_post((int) $id);
            if (!$post instanceof WP_Post || isset($exclude[(int) $post->ID]) || !$this->keep_sitemap_post($post)) {
                continue;
            }
            if (!$this->get_post_images($post)) {
                continue;
            }
            $loc = get_permalink($post);
            if (!is_string($loc) || $loc === '') {
                continue;
            }
            $listed[] = (int) $post->ID;
        }
        return $listed;
    }

    /**
     * @param int $page Page number.
     * @return array
     */
    private function image_sitemap_args($page) {
        $types = array_values($this->get_enabled_post_types());
        if (!$types) {
            return array();
        }
        $args = $this->sitemap_post_args($types[0], $page);
        $args['post_type'] = $types;
        unset($args['tax_query']);
        return $args;
    }

    /**
     * Page 1 keeps the existing image-sitemap.xml address.
     *
     * @param int $page Page number.
     * @return string
     */
    private function image_sitemap_loc($page) {
        $page = max(1, (int) $page);
        if ($page === 1) {
            return home_url('/image-sitemap.xml');
        }
        return home_url('/image-sitemap' . $page . '.xml');
    }

    /**
     * @return WP_Post[]
     */
    private function get_video_posts($page = 1) {
        $page = max(1, (int) $page);
        return array_slice($this->video_sitemap_posts(), ($page - 1) * self::URLS_PER_SITEMAP, self::URLS_PER_SITEMAP);
    }

    /**
     * Posts the video sitemap file would list.
     *
     * @return int
     */
    private function video_post_count() {
        return count($this->video_sitemap_posts());
    }

    /**
     * Published posts that produce a video sitemap URL.
     *
     * @return WP_Post[]
     */
    private function video_sitemap_posts() {
        global $wpdb;
        $types = array_values($this->get_enabled_post_types());
        if (!$types) {
            return array();
        }
        list($where, $args) = $this->video_match_clause($types);
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Cached video sitemap lookup. Placeholders are built to match the arguments.
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT p.ID FROM {$wpdb->posts} p WHERE {$where} ORDER BY p.post_modified_gmt DESC",
            ...$args
        ));
        $schema = class_exists('AISEO_Schema') ? new AISEO_Schema() : null;
        $kept = array();
        if (!is_array($ids) || !$schema) {
            return $kept;
        }
        foreach ($ids as $id) {
            $post = get_post((int) $id);
            if (!$post instanceof WP_Post) {
                continue;
            }
            $exclude_sitemap = get_post_meta($post->ID, '_aiseo_exclude_sitemap', true);
            if ($this->post_is_noindex($post->ID) || (class_exists('AISEO_Meta') && AISEO_Meta::canonical_points_elsewhere($post)) || in_array($exclude_sitemap, array(true, 1, '1'), true)) {
                continue;
            }
            $loc = get_permalink($post);
            $video_url = $schema->video_url_for_post($post);
            if (!is_string($loc) || $loc === '' || !is_string($video_url) || $video_url === '') {
                continue;
            }
            $title = $this->video_title($post);
            if ($title === '' || $this->video_thumbnail($post, $video_url) === '' || $this->video_description($post, $title) === '') {
                continue;
            }
            $kept[] = $post;
        }
        return $kept;
    }

    /**
     * SQL that finds posts whose body or builder data may contain a video.
     *
     * @param string[] $types Public post types.
     * @return array{0: string, 1: array}
     */
    private function video_match_clause($types) {
        global $wpdb;
        $type_placeholders = implode(', ', array_fill(0, count($types), '%s'));
        $needles = array('youtu', 'vimeo.com', '.mp4', '.webm', '.ogg', 'et_pb_video', 'wp:video');
        $likes = array();
        foreach ($needles as $needle) {
            $likes[] = '%' . $wpdb->esc_like($needle) . '%';
        }
        $content_likes = implode(' OR ', array_fill(0, count($likes), 'p.post_content LIKE %s'));
        $meta_likes = implode(' OR ', array_fill(0, count($likes), 'm.meta_value LIKE %s'));
        $where = "p.post_status = 'publish' AND p.post_password = '' AND p.post_type IN ({$type_placeholders}) AND (
            {$content_likes}
            OR EXISTS (
                SELECT 1 FROM {$wpdb->postmeta} m
                WHERE m.post_id = p.ID
                AND m.meta_key IN ('_elementor_data', '_bricks_page_content_2')
                AND ({$meta_likes})
            )
        )";
        $args = array_merge($types, $likes, $likes);
        return array($where, $args);
    }
    
    /**
     * Get enabled taxonomies for sitemap
     *
     * @return array Taxonomy names
     */
    private function get_enabled_taxonomies() {
        $taxonomies = get_taxonomies(array(
            'public' => true,
            'publicly_queryable' => true,
        ), 'names');
        unset($taxonomies['post_format']);
        $saved = get_option('aiseo_sitemap_taxonomies', null);
        if (is_array($saved)) {
            $taxonomies = array_intersect($taxonomies, $saved);
        }
        foreach (array_keys($taxonomies) as $taxonomy) {
            if ($this->taxonomy_is_noindex($taxonomy)) {
                unset($taxonomies[$taxonomy]);
            }
        }
        return apply_filters('aiseo_sitemap_taxonomies', array_values($taxonomies));
    }

    /**
     * Whether a post is excluded from XML sitemaps by noindex flags.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private function post_is_noindex($post_id) {
        if (class_exists('AISEO_Meta')) {
            return AISEO_Meta::post_is_noindex($post_id);
        }
        return in_array(get_post_meta($post_id, '_aiseo_noindex', true), array(true, 1, '1'), true);
    }
    
    /**
     * Get taxonomy last modified date
     *
     * @param string $taxonomy Taxonomy name
     * @return string|null ISO 8601 date or null
     */
    private function get_taxonomy_lastmod($taxonomy) {
        global $wpdb;
        
        $terms = get_terms(array(
            'taxonomy' => $taxonomy,
            'hide_empty' => true,
            'number' => 1,
            'orderby' => 'count',
            'order' => 'DESC',
        ));
        
        if (empty($terms) || is_wp_error($terms)) {
            return null;
        }
        
        // Get most recent post in this taxonomy
        $term = $terms[0];
        $posts = get_posts(array(
            'post_type' => 'any',
            'posts_per_page' => 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Cached sitemap lastmod lookup for a single taxonomy term.
            'tax_query' => array(
                array(
                    'taxonomy' => $taxonomy,
                    'field' => 'term_id',
                    'terms' => $term->term_id,
                ),
            ),
        ));
        
        if (!empty($posts)) {
            return gmdate('c', strtotime($posts[0]->post_modified_gmt));
        }
        
        return null;
    }

    /**
     * Output a taxonomy sitemap, excluding terms marked noindex.
     *
     * @param string $taxonomy Taxonomy name.
     * @param int    $page     Page number.
     */
    private function output_taxonomy_sitemap($taxonomy, $page = 1) {
        $cache_key = $this->cache_key('tax_' . $taxonomy . '_' . (int) $page);
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            $this->send_sitemap_xml($cached);
            return;
        }
        $xml = $this->generate_taxonomy_sitemap($taxonomy, (int) $page);
        set_transient($cache_key, $xml, self::CACHE_DURATION);
        $this->send_sitemap_xml($xml);
    }

    /**
     * Output an author sitemap when author archives are indexable.
     *
     * @param int $page Page number.
     */
    private function output_users_sitemap($page = 1) {
        $cache_key = $this->cache_key('users_' . (int) $page);
        $cached = get_transient($cache_key);
        if ($cached !== false) {
            $this->send_sitemap_xml($cached);
            return;
        }
        $xml = $this->generate_users_sitemap((int) $page);
        set_transient($cache_key, $xml, self::CACHE_DURATION);
        $this->send_sitemap_xml($xml);
    }

    /**
     * @param string $taxonomy Taxonomy name.
     * @param int    $page     Page number.
     * @return string
     */
    private function generate_taxonomy_sitemap($taxonomy, $page) {
        $xml = $this->urlset_open();
        $page = max(1, (int) $page);
        if (!taxonomy_exists($taxonomy) || $this->taxonomy_is_noindex($taxonomy)) {
            return $xml . '</urlset>';
        }
        $terms = get_terms(array(
            'taxonomy' => $taxonomy,
            'hide_empty' => true,
            'number' => self::URLS_PER_SITEMAP,
            'offset' => ($page - 1) * self::URLS_PER_SITEMAP,
            'orderby' => 'term_id',
            'order' => 'ASC',
            'exclude' => $this->unlisted_term_ids($taxonomy),
        ));
        if (is_wp_error($terms) || !$terms) {
            return $xml . '</urlset>';
        }
        $term_ids = array();
        foreach ($terms as $term) {
            $term_ids[] = (int) $term->term_id;
        }
        $lastmods = $this->term_lastmod_map($taxonomy, $term_ids);
        update_termmeta_cache($term_ids);
        foreach ($terms as $term) {
            if ($this->term_is_noindex($term) || $this->term_canonical_points_elsewhere($term)) {
                continue;
            }
            $link = get_term_link($term);
            if (is_wp_error($link)) {
                continue;
            }
            $modified = isset($lastmods[(int) $term->term_id]) ? $lastmods[(int) $term->term_id] : '';
            $lastmod = is_string($modified) && $modified !== '' ? gmdate('c', strtotime($modified . ' GMT')) : '';
            $xml .= $this->sitemap_url_entry($link, $lastmod);
        }
        return $xml . '</urlset>';
    }

    /**
     * Non-empty terms the taxonomy sitemap actually lists.
     *
     * @param string $taxonomy Taxonomy name.
     * @return int
     */
    private function listed_term_count($taxonomy) {
        if (!taxonomy_exists($taxonomy) || $this->taxonomy_is_noindex($taxonomy)) {
            return 0;
        }
        $count = wp_count_terms(array(
            'taxonomy' => $taxonomy,
            'hide_empty' => true,
            'exclude' => $this->unlisted_term_ids($taxonomy),
        ));
        return is_wp_error($count) ? 0 : (int) $count;
    }

    /**
     * Terms the sitemap file skips: noindex, or a canonical that names another address.
     *
     * @param string $taxonomy Taxonomy name.
     * @return int[]
     */
    private function unlisted_term_ids($taxonomy) {
        if (!class_exists('AISEO_Taxonomy_SEO')) {
            return array();
        }
        $meta = get_option(AISEO_Taxonomy_SEO::OPTION_KEY, array());
        if (!is_array($meta) || empty($meta[$taxonomy]) || !is_array($meta[$taxonomy])) {
            return array();
        }
        $ids = array();
        foreach ($meta[$taxonomy] as $term_id => $values) {
            $term_id = (int) $term_id;
            if (!$term_id || !is_array($values)) {
                continue;
            }
            if (!empty($values['noindex'])) {
                $ids[] = $term_id;
                continue;
            }
            $canonical = isset($values['canonical']) && is_string($values['canonical']) ? trim($values['canonical']) : '';
            if ($canonical === '') {
                continue;
            }
            $term = get_term($term_id, $taxonomy);
            if ($term instanceof WP_Term && $this->term_canonical_points_elsewhere($term)) {
                $ids[] = $term_id;
            }
        }
        return $ids;
    }

    /**
     * Newest published post time for each term, in one query.
     *
     * @param string $taxonomy Taxonomy name.
     * @param int[]  $term_ids Term IDs on this page.
     * @return array<int, string>
     */
    private function term_lastmod_map($taxonomy, $term_ids) {
        global $wpdb;
        $term_ids = array_values(array_filter(array_map('intval', $term_ids)));
        if (!$term_ids) {
            return array();
        }
        $placeholders = implode(', ', array_fill(0, count($term_ids), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Cached taxonomy sitemap lastmod. Placeholders are built to match the arguments.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT tt.term_id, MAX(p.post_modified_gmt) AS modified
            FROM {$wpdb->term_relationships} tr
            INNER JOIN {$wpdb->term_taxonomy} tt ON tt.term_taxonomy_id = tr.term_taxonomy_id
            INNER JOIN {$wpdb->posts} p ON p.ID = tr.object_id
            WHERE p.post_status = 'publish' AND p.post_password = '' AND tt.taxonomy = %s AND tt.term_id IN ({$placeholders})
            GROUP BY tt.term_id",
            ...array_merge(array($taxonomy), $term_ids)
        ));
        $map = array();
        if (!is_array($rows)) {
            return $map;
        }
        foreach ($rows as $row) {
            if (isset($row->term_id, $row->modified) && is_string($row->modified)) {
                $map[(int) $row->term_id] = $row->modified;
            }
        }
        return $map;
    }

    /**
     * Page 1 keeps the existing category-sitemap.xml address.
     *
     * @param string $taxonomy Taxonomy name.
     * @param int    $page     Page number.
     * @return string
     */
    private function taxonomy_sitemap_loc($taxonomy, $page) {
        $page = max(1, (int) $page);
        if ($page === 1) {
            return home_url('/' . $taxonomy . '-sitemap.xml');
        }
        return home_url('/wp-sitemap-taxonomies-' . $taxonomy . '-' . $page . '.xml');
    }

    /**
     * @param int $page Page number.
     * @return string
     */
    private function generate_users_sitemap($page) {
        $xml = $this->urlset_open();
        $page = max(1, (int) $page);
        $robots = class_exists('AISEO_Robots') ? (new AISEO_Robots())->get_settings() : array();
        if (!empty($robots['noindex_author_archives'])) {
            return $xml . '</urlset>';
        }
        $author_types = $this->author_post_types();
        $users = get_users(array(
            'has_published_posts' => $author_types,
            'fields' => array('ID'),
            'number' => self::URLS_PER_SITEMAP,
            'offset' => ($page - 1) * self::URLS_PER_SITEMAP,
            'orderby' => 'ID',
            'order' => 'ASC',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Same author set as the sitemap index. Cached with the sitemap.
            'meta_query' => $this->indexable_author_meta_query(),
        ));
        $ids = array();
        foreach ($users as $user) {
            $ids[] = (int) $user->ID;
        }
        if ($ids) {
            update_meta_cache('user', $ids);
        }
        $lastmods = $this->author_lastmod_map($author_types, $ids);
        foreach ($users as $user) {
            $user_id = (int) $user->ID;
            if (in_array(get_user_meta($user_id, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
                continue;
            }
            $modified = isset($lastmods[$user_id]) ? $lastmods[$user_id] : '';
            $lastmod = is_string($modified) && $modified !== '' ? gmdate('c', strtotime($modified . ' GMT')) : '';
            $xml .= $this->sitemap_url_entry(get_author_posts_url($user_id), $lastmod);
        }
        return $xml . '</urlset>';
    }

    /**
     * @return string[]
     */
    private function author_post_types() {
        $types = array('post');
        if (post_type_exists('product')) {
            $types[] = 'product';
        }
        return $types;
    }

    /**
     * Authors whose archives are listed. Hidden author archives are left out,
     * matching the author sitemap file.
     *
     * @return int
     */
    private function author_count() {
        $query = new WP_User_Query(array(
            'has_published_posts' => $this->author_post_types(),
            'fields' => 'ID',
            'number' => 1,
            'count_total' => true,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Index page count must match listed authors. Cached with the sitemap index.
            'meta_query' => $this->indexable_author_meta_query(),
        ));
        return (int) $query->get_total();
    }

    /**
     * User meta clause for authors that are not marked noindex.
     *
     * @return array
     */
    private function indexable_author_meta_query() {
        return array(
            'relation' => 'OR',
            array(
                'key' => '_aiseo_noindex',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key' => '_aiseo_noindex',
                'value' => array('1'),
                'compare' => 'NOT IN',
            ),
        );
    }

    /**
     * Newest published post time for each author, in one query.
     *
     * @param string[] $post_types Post types that count as published work.
     * @param int[]    $user_ids   Author IDs on this page.
     * @return array<int, string>
     */
    private function author_lastmod_map($post_types, $user_ids) {
        global $wpdb;
        $post_types = array_values(array_filter($post_types, 'is_string'));
        $user_ids = array_values(array_filter(array_map('intval', $user_ids)));
        if (!$post_types || !$user_ids) {
            return array();
        }
        $type_placeholders = implode(', ', array_fill(0, count($post_types), '%s'));
        $user_placeholders = implode(', ', array_fill(0, count($user_ids), '%d'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders -- Cached author sitemap lastmod. Placeholders are built to match the arguments.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT post_author, MAX(post_modified_gmt) AS modified
            FROM {$wpdb->posts}
            WHERE post_status = 'publish' AND post_password = '' AND post_type IN ({$type_placeholders}) AND post_author IN ({$user_placeholders})
            GROUP BY post_author",
            ...array_merge($post_types, $user_ids)
        ));
        $map = array();
        if (!is_array($rows)) {
            return $map;
        }
        foreach ($rows as $row) {
            if (isset($row->post_author, $row->modified) && is_string($row->modified)) {
                $map[(int) $row->post_author] = $row->modified;
            }
        }
        return $map;
    }

    /**
     * Page 1 keeps the existing author-sitemap.xml address.
     *
     * @param int $page Page number.
     * @return string
     */
    private function author_sitemap_loc($page) {
        $page = max(1, (int) $page);
        if ($page === 1) {
            return home_url('/author-sitemap.xml');
        }
        return home_url('/wp-sitemap-users-' . $page . '.xml');
    }

    /**
     * @param string $taxonomy Taxonomy name.
     * @return bool
     */
    private function taxonomy_is_noindex($taxonomy) {
        if (!class_exists('AISEO_Robots')) {
            return false;
        }
        $settings = (new AISEO_Robots())->get_settings();
        if ($taxonomy === 'category') {
            return !empty($settings['noindex_categories']);
        }
        if ($taxonomy === 'post_tag') {
            return !empty($settings['noindex_tags']);
        }
        return false;
    }

    /**
     * @param WP_Term $term Term object.
     * @return bool
     */
    private function term_is_noindex($term) {
        if (!class_exists('AISEO_Taxonomy_SEO')) {
            return false;
        }
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
        return !empty($meta['noindex']);
    }

    /**
     * A term whose canonical names a different address does not belong in the sitemap.
     *
     * @param WP_Term $term Term.
     * @return bool
     */
    private function term_canonical_points_elsewhere($term) {
        if (!$term instanceof WP_Term || !class_exists('AISEO_Taxonomy_SEO') || !class_exists('AISEO_Meta')) {
            return false;
        }
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
        $custom = isset($meta['canonical']) && is_string($meta['canonical']) ? trim($meta['canonical']) : '';
        if ($custom === '') {
            return false;
        }
        $link = get_term_link($term);
        if (is_wp_error($link) || !is_string($link) || $link === '') {
            return true;
        }
        return !AISEO_Meta::urls_are_same($custom, $link);
    }

    /**
     * @return string
     */
    /**
     * Latest published post modification time in GMT.
     *
     * @param array $query_args Extra query arguments.
     * @return string ISO 8601 time, or an empty string.
     */
    private function latest_modified_gmt($query_args) {
        $posts = get_posts(array_merge(array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
            'fields' => 'ids',
        ), $query_args));
        if (!$posts) {
            return '';
        }
        $modified = get_post_modified_time('c', true, $posts[0]);
        return is_string($modified) ? $modified : '';
    }

    /**
     * @param string $loc     Public URL.
     * @param string $lastmod ISO 8601 time.
     * @return string
     */
    private function sitemap_url_entry($loc, $lastmod) {
        $xml = "\t<url>\n\t\t<loc>" . esc_url($loc) . "</loc>\n";
        if ($lastmod !== '') {
            $xml .= "\t\t<lastmod>" . esc_html($lastmod) . "</lastmod>\n";
        }
        return $xml . "\t</url>\n";
    }

    private function urlset_open() {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        return $xml;
    }

    /**
     * @param string $xml Sitemap document.
     */
    private function send_sitemap_xml($xml) {
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, follow');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML sitemap output with proper content-type header
        echo $xml;
    }
    
    /**
     * Output sitemap for specific post type
     *
     * @param string $post_type Post type
     * @param int $page Page number (default 1)
     */
    private function output_sitemap($post_type, $page = 1) {
        $page = max(1, (int) $page);
        $cache_key = $this->cache_key($post_type . '_' . $page);
        $cached = get_transient($cache_key);
        
        if ($cached !== false) {
            header('Content-Type: application/xml; charset=utf-8');
            header('X-Robots-Tag: noindex, follow');
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML sitemap output with proper content-type header
            echo $cached;
            return;
        }
        
        // Generate sitemap
        $sitemap = $this->generate_sitemap($post_type, $page);
        
        // Cache it
        set_transient($cache_key, $sitemap, self::CACHE_DURATION);
        
        // Output
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, follow');
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- XML sitemap output with proper content-type header
        echo $sitemap;
    }
    
    /**
     * Generate sitemap XML for post type
     *
     * @param string $post_type Post type.
     * @param int    $page      Page number. Each page holds URLS_PER_SITEMAP posts.
     * @return string Sitemap XML
     */
    public function generate_sitemap($post_type, $page = 1) {
        $xml = '<?xml version="1.0" encoding="UTF-8"?>' . "\n";
        $xml .= '<?xml-stylesheet type="text/xsl" href="' . esc_url(plugins_url('assets/sitemap.xsl', dirname(__FILE__))) . '"?>' . "\n";
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9"';
        $xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        
        $posts = $this->get_posts_for_sitemap($post_type, $page);
        
        foreach ($posts as $post) {
            $xml .= $this->generate_url_entry($post);
        }
        
        $xml .= '</urlset>';
        
        return $xml;
    }
    
    /**
     * Generate URL entry for post
     *
     * @param WP_Post $post Post object
     * @return string URL entry XML
     */
    private function generate_url_entry($post) {
        $xml = "\t<url>\n";
        
        // Location
        $xml .= "\t\t<loc>" . esc_url(get_permalink($post->ID)) . "</loc>\n";
        
        // Last modified
        $lastmod = get_post_modified_time('c', false, $post);
        $xml .= "\t\t<lastmod>" . esc_html($lastmod) . "</lastmod>\n";
        
        // Change frequency
        $changefreq = $this->get_changefreq($post);
        $xml .= "\t\t<changefreq>" . esc_html($changefreq) . "</changefreq>\n";
        
        // Priority
        $priority = $this->get_priority($post);
        $xml .= "\t\t<priority>" . esc_html($priority) . "</priority>\n";
        
        // Images
        $images = $this->get_post_images($post);
        foreach ($images as $image) {
            $xml .= "\t\t<image:image>\n";
            $xml .= "\t\t\t<image:loc>" . esc_url($image['url']) . "</image:loc>\n";
            if (!empty($image['title'])) {
                $xml .= "\t\t\t<image:title>" . esc_html($image['title']) . "</image:title>\n";
            }
            if (!empty($image['caption'])) {
                $xml .= "\t\t\t<image:caption>" . esc_html($image['caption']) . "</image:caption>\n";
            }
            $xml .= "\t\t</image:image>\n";
        }
        
        $xml .= "\t</url>\n";
        
        return $xml;
    }
    
    /**
     * Get posts for sitemap
     *
     * @param string $post_type Post type.
     * @param int    $page      Page number.
     * @return array Posts
     */
    private function get_posts_for_sitemap($post_type, $page = 1) {
        $args = $this->limit_sitemap_query($this->sitemap_post_args($post_type, $page), $post_type);
        $exclude = $this->sitemap_excluded_ids($post_type);
        
        $query = new WP_Query($args);
        $posts = is_array($query->posts) ? $query->posts : array();
        return array_values(array_filter($posts, function ($item) use ($exclude) {
            return $this->keep_sitemap_post($item, $exclude);
        }));
    }

    /**
     * A published post that search is allowed to index and that is not removed from the sitemap.
     *
     * @param mixed $post    Post.
     * @param array $exclude IDs to leave out, such as cart and checkout.
     * @return bool
     */
    private function keep_sitemap_post($post, $exclude = array()) {
        if (!$post instanceof WP_Post) {
            return false;
        }
        if (isset($exclude[$post->ID])) {
            return false;
        }
        if ($this->post_is_noindex($post->ID)) {
            return false;
        }
        if (class_exists('AISEO_Meta') && AISEO_Meta::canonical_points_elsewhere($post)) {
            return false;
        }
        $excluded = get_post_meta($post->ID, '_aiseo_exclude_sitemap', true);
        return !in_array($excluded, array(true, 1, '1'), true);
    }

    /**
     * Query arguments for one page of a post-type sitemap.
     *
     * @param string $post_type Post type.
     * @param int    $page      Page number.
     * @return array
     */
    private function sitemap_post_args($post_type, $page) {
        $args = array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => self::URLS_PER_SITEMAP,
            'paged' => max(1, (int) $page),
            'orderby' => array(
                'modified' => 'DESC',
                'ID' => 'DESC',
            ),
            'no_found_rows' => true,
            'has_password' => false,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
        );

        // Exclude posts marked noindex or explicitly removed from the sitemap.
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Necessary for sitemap generation, results are cached
        $args['meta_query'] = array(
            'relation' => 'AND',
            array(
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
            ),
            array(
                'relation' => 'OR',
                array(
                    'key' => '_aiseo_exclude_sitemap',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key' => '_aiseo_exclude_sitemap',
                    'value' => array('1', 'true'),
                    'compare' => 'NOT IN',
                ),
            ),
            array(
                'relation' => 'OR',
                array(
                    'key' => '_aiseo_robots_index',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key' => '_aiseo_robots_index',
                    'value' => 'noindex',
                    'compare' => '!=',
                ),
            ),
        );

        if ($post_type === 'product' && $this->noindex_out_of_stock_products()) {
            $args['meta_query'][] = array(
                'relation' => 'OR',
                array(
                    'key' => '_stock_status',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key' => '_stock_status',
                    'value' => 'outofstock',
                    'compare' => '!=',
                ),
            );
        }

        if ($post_type === 'product' && taxonomy_exists('product_visibility')) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Cached WooCommerce product sitemap visibility filter.
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'product_visibility',
                    'field' => 'name',
                    'terms' => array('exclude-from-catalog'),
                    'operator' => 'NOT IN',
                ),
            );
        }

        return $args;
    }

    /**
     * WooCommerce cart, checkout, and account pages are not public content.
     *
     * @param string $post_type Post type.
     * @return array<int, bool>
     */
    private function sitemap_excluded_ids($post_type) {
        $exclude = array();
        if ($post_type !== 'page' || !function_exists('wc_get_page_id')) {
            return $exclude;
        }
        foreach (array('cart', 'checkout', 'myaccount') as $wc_page) {
            $page_id = wc_get_page_id($wc_page);
            if ($page_id > 0) {
                $exclude[(int) $page_id] = true;
            }
        }
        return $exclude;
    }

    /**
     * Published posts the post sitemap actually lists.
     *
     * @param string $post_type Post type.
     * @return int
     */
    private function count_sitemap_posts($post_type) {
        $args = $this->limit_sitemap_query($this->sitemap_post_args($post_type, 1), $post_type);
        $args['posts_per_page'] = 1;
        $args['fields'] = 'ids';
        $args['no_found_rows'] = false;
        $args['update_post_meta_cache'] = false;
        $query = new WP_Query($args);
        return (int) $query->found_posts;
    }

    /**
     * Leave out cart, checkout, account, and posts whose canonical names another address.
     *
     * @param array  $args      Query arguments.
     * @param string $post_type Post type.
     * @return array
     */
    private function limit_sitemap_query($args, $post_type) {
        $removed = $this->sitemap_unlisted_ids($post_type);
        if ($removed) {
            $args['post__not_in'] = $removed;
        }
        return $args;
    }

    /**
     * Posts the sitemap file drops after the query: shop pages, and a foreign canonical.
     *
     * @param string $post_type Post type.
     * @return int[]
     */
    private function sitemap_unlisted_ids($post_type) {
        $ids = array_map('intval', array_keys($this->sitemap_excluded_ids($post_type)));
        if (!class_exists('AISEO_Meta')) {
            return array_values(array_filter($ids));
        }
        $query = new WP_Query(array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => -1,
            'fields' => 'ids',
            'no_found_rows' => true,
            'has_password' => false,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Posts with a custom canonical, cached with the sitemap.
            'meta_query' => array(
                array(
                    'key' => '_aiseo_canonical_url',
                    'compare' => 'EXISTS',
                ),
            ),
        ));
        $canonical_ids = is_array($query->posts) ? $query->posts : array();
        foreach ($canonical_ids as $post_id) {
            if (AISEO_Meta::canonical_points_elsewhere((int) $post_id)) {
                $ids[] = (int) $post_id;
            }
        }
        return array_values(array_unique(array_filter($ids)));
    }

    /**
     * @return bool
     */
    private function noindex_out_of_stock_products() {
        $robots = get_option('aiseo_robots_settings', array());
        return is_array($robots) && !empty($robots['noindex_out_of_stock']);
    }

    /**
     * Public address of one post-type sitemap page.
     * Page 1 keeps the existing post-sitemap.xml address.
     *
     * @param string $post_type Post type.
     * @param int    $page      Page number.
     * @return string
     */
    private function post_sitemap_loc($post_type, $page) {
        $page = max(1, (int) $page);
        if ($page === 1) {
            return home_url('/' . $post_type . '-sitemap.xml');
        }
        return home_url('/wp-sitemap-posts-' . $post_type . '-' . $page . '.xml');
    }

    /**
     * Transient name. Saving a post bumps the version so every page is rebuilt.
     *
     * @param string $suffix Key suffix.
     * @return string
     */
    private function cache_key($suffix) {
        $version = get_option('aiseo_sitemap_cache_version', '1');
        if (!is_string($version) || $version === '') {
            $version = '1';
        }
        return self::CACHE_KEY . '_' . $version . '_' . $suffix;
    }
    
    /**
     * Get change frequency for post
     *
     * @param WP_Post $post Post object
     * @return string Change frequency
     */
    private function get_changefreq($post) {
        // Check for custom changefreq
        $custom = get_post_meta($post->ID, '_aiseo_sitemap_changefreq', true);
        
        if (!empty($custom)) {
            return $custom;
        }
        
        // Calculate based on post age
        $post_age_days = (time() - strtotime($post->post_date)) / DAY_IN_SECONDS;
        
        if ($post_age_days < 7) {
            return 'daily';
        } elseif ($post_age_days < 30) {
            return 'weekly';
        } elseif ($post_age_days < 365) {
            return 'monthly';
        } else {
            return 'yearly';
        }
    }
    
    /**
     * Get priority for post
     *
     * @param WP_Post $post Post object
     * @return string Priority (0.0 - 1.0)
     */
    private function get_priority($post) {
        // Check for custom priority
        $custom = get_post_meta($post->ID, '_aiseo_sitemap_priority', true);
        
        if (!empty($custom)) {
            return $custom;
        }

        if (get_post_meta($post->ID, '_aiseo_cornerstone', true) === '1') {
            return '0.9';
        }
        
        // Calculate based on post type and homepage
        if ($post->post_type === 'page') {
            // Homepage gets highest priority
            if (get_option('page_on_front') == $post->ID) {
                return '1.0';
            }
            return '0.8';
        }
        
        // Posts get medium-high priority
        if ($post->post_type === 'post') {
            return '0.6';
        }
        
        // Other post types get medium priority
        return '0.5';
    }
    
    /**
     * A title someone set on the attachment. A file name is left blank.
     *
     * @param int $attachment_id Attachment ID.
     * @return string
     */
    private function attachment_image_title($attachment_id) {
        $attachment = get_post($attachment_id);
        if (!$attachment instanceof WP_Post || !is_string($attachment->post_title)) {
            return '';
        }
        $title = trim($attachment->post_title);
        $slug = is_string($attachment->post_name) ? $attachment->post_name : '';
        if ($title === '' || $title === $slug) {
            return '';
        }
        $plain = strtolower(str_replace(array('-', '_', ' '), '', $title));
        $slug_plain = strtolower(str_replace(array('-', '_'), '', $slug));
        if ($plain !== '' && $plain === $slug_plain) {
            return '';
        }
        $file = get_attached_file($attachment_id);
        if (is_string($file) && $file !== '') {
            $base = strtolower(str_replace(array('-', '_', ' '), '', pathinfo($file, PATHINFO_FILENAME)));
            if ($base !== '' && $base === $plain) {
                return '';
            }
        }
        return $title;
    }

    /**
     * Get images from post
     *
     * @param WP_Post $post Post object
     * @return array Images
     */
    private function get_post_images($post) {
        $images = array();
        $seen = array();
        $image_limit = ($post->post_type === 'product') ? 50 : 5;
        $add = function ($url, $title, $caption) use (&$images, &$seen, $image_limit) {
            if (count($images) >= $image_limit) {
                return;
            }
            $url = $this->absolute_image_url($url);
            if ($url === '' || isset($seen[$url])) {
                return;
            }
            $seen[$url] = true;
            $images[] = array(
                'url' => $url,
                'title' => is_string($title) ? $title : '',
                'caption' => is_string($caption) ? $caption : '',
            );
        };

        $thumbnail_id = get_post_thumbnail_id($post->ID);
        if ($thumbnail_id) {
            $caption = wp_get_attachment_caption($thumbnail_id);
            if (!is_string($caption) || $caption === '') {
                $alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
                $caption = is_string($alt) ? $alt : '';
            }
            $add(wp_get_attachment_image_url($thumbnail_id, 'full'), $this->attachment_image_title($thumbnail_id), $caption);
        }

        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            $product = wc_get_product($post->ID);
            if ($product && method_exists($product, 'get_gallery_image_ids')) {
                foreach ($product->get_gallery_image_ids() as $gallery_id) {
                    $gallery_id = (int) $gallery_id;
                    if ($gallery_id < 1) {
                        continue;
                    }
                    $caption = wp_get_attachment_caption($gallery_id);
                    if (!is_string($caption) || $caption === '') {
                        $alt = get_post_meta($gallery_id, '_wp_attachment_image_alt', true);
                        $caption = is_string($alt) ? $alt : '';
                    }
                    $add(wp_get_attachment_image_url($gallery_id, 'full'), $this->attachment_image_title($gallery_id), $caption);
                }
            }
            if ($product && $product->is_type('variable') && method_exists($product, 'get_children')) {
                foreach ($product->get_children() as $child_id) {
                    $child = wc_get_product($child_id);
                    if (!$child || !method_exists($child, 'get_image_id')) {
                        continue;
                    }
                    $image_id = (int) $child->get_image_id();
                    if ($image_id < 1) {
                        continue;
                    }
                    $caption = wp_get_attachment_caption($image_id);
                    if (!is_string($caption) || $caption === '') {
                        $alt = get_post_meta($image_id, '_wp_attachment_image_alt', true);
                        $caption = is_string($alt) ? $alt : '';
                    }
                    $add(wp_get_attachment_image_url($image_id, 'full'), $this->attachment_image_title($image_id), $caption);
                }
            }
        }

        if (preg_match_all('/<img\b[^>]*>/i', $post->post_content, $tags)) {
            foreach ($tags[0] as $tag) {
                if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $src)) {
                    continue;
                }
                $alt = '';
                if (preg_match('/\balt=["\']([^"\']*)["\']/i', $tag, $alt_match)) {
                    $alt = $alt_match[1];
                }
                if (trim($alt) === '') {
                    $content_url = $this->absolute_image_url($src[1]);
                    $content_id = $content_url !== '' ? attachment_url_to_postid($content_url) : 0;
                    if ($content_id) {
                        $stored = get_post_meta($content_id, '_wp_attachment_image_alt', true);
                        $alt = is_string($stored) ? trim($stored) : '';
                    }
                }
                $add($src[1], '', $alt);
            }
        }

        if (preg_match_all('/\[et_pb_(?:fullwidth_)?image\b([^\]]*)\]/i', $post->post_content, $divi_images)) {
            foreach ($divi_images[1] as $attrs) {
                if (!preg_match('/\bsrc=["\']([^"\']+)["\']/i', $attrs, $src)) {
                    continue;
                }
                $alt = '';
                if (preg_match('/\balt=["\']([^"\']*)["\']/i', $attrs, $alt_match)) {
                    $alt = html_entity_decode($alt_match[1]);
                }
                $add($src[1], '', $alt);
            }
        }

        if (preg_match_all('/\[et_pb_gallery\b([^\]]*)\]/i', $post->post_content, $divi_galleries)) {
            foreach ($divi_galleries[1] as $attrs) {
                if (!preg_match('/\bgallery_ids=["\']([0-9,\s]+)["\']/i', $attrs, $ids)) {
                    continue;
                }
                foreach (preg_split('/\s*,\s*/', $ids[1]) as $raw_id) {
                    $id = (int) $raw_id;
                    if ($id < 1) {
                        continue;
                    }
                    $url = wp_get_attachment_image_url($id, 'full');
                    if (!is_string($url) || $url === '') {
                        continue;
                    }
                    $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
                    $add($url, '', is_string($stored) ? trim(wp_strip_all_tags($stored)) : '');
                }
            }
        }

        if (preg_match_all('/\[gallery\b([^\]]*)\]/i', $post->post_content, $wp_galleries)) {
            foreach ($wp_galleries[1] as $attrs) {
                if (!preg_match('/\bids=["\']([0-9,\s]+)["\']/i', $attrs, $ids)) {
                    continue;
                }
                foreach (preg_split('/\s*,\s*/', $ids[1]) as $raw_id) {
                    $id = (int) $raw_id;
                    if ($id < 1) {
                        continue;
                    }
                    $url = wp_get_attachment_image_url($id, 'full');
                    if (!is_string($url) || $url === '') {
                        continue;
                    }
                    $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
                    $add($url, '', is_string($stored) ? trim(wp_strip_all_tags($stored)) : '');
                }
            }
        }

        $this->add_builder_images($post->ID, $add);

        return $images;
    }

    /**
     * Each Elementor or Bricks image, up to the limit already applied by $add.
     * The caption is stored alt text. A filename is not used as alt text.
     *
     * @param int      $post_id Post ID.
     * @param callable $add     Adds a URL that is not already listed.
     */
    private function add_builder_images($post_id, $add) {
        foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
            $raw = get_post_meta($post_id, $key, true);
            $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
            if (!is_array($decoded) && is_string($raw)) {
                $decoded = json_decode(str_replace('\\/', '/', $raw), true);
            }
            if (is_array($decoded)) {
                $this->collect_sitemap_builder_images($decoded, $add, '');
            }
        }
    }

    /**
     * @param mixed    $value      Builder JSON.
     * @param callable $add        Adds a URL that is not already listed.
     * @param string   $parent_alt Alt stored beside this value.
     */
    private function collect_sitemap_builder_images($value, $add, $parent_alt) {
        if (is_string($value)) {
            $url = $this->builder_image_file_url($value);
            if ($url !== '') {
                $add($url, '', $parent_alt);
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        $local_alt = '';
        foreach (array('alt', 'altText', 'alt_text') as $key) {
            if (isset($value[$key]) && is_string($value[$key]) && trim(wp_strip_all_tags($value[$key])) !== '') {
                $local_alt = trim(wp_strip_all_tags($value[$key]));
                break;
            }
        }
        $url = '';
        foreach (array('url', 'full', 'src') as $key) {
            if (isset($value[$key]) && is_string($value[$key])) {
                $url = $this->builder_image_file_url($value[$key]);
                if ($url !== '') {
                    break;
                }
            }
        }
        $id = (isset($value['id']) && is_numeric($value['id'])) ? (int) $value['id'] : 0;
        $is_image = $url !== '' || ($id > 0 && (isset($value['filename']) || isset($value['size']) || isset($value['source'])));
        if ($is_image) {
            if ($url === '' && $id > 0) {
                $attachment = wp_get_attachment_image_url($id, 'full');
                $url = is_string($attachment) ? $attachment : '';
            }
            $caption = $local_alt !== '' ? $local_alt : $parent_alt;
            if ($caption === '' && $id > 0) {
                $stored = get_post_meta($id, '_wp_attachment_image_alt', true);
                if (is_string($stored)) {
                    $caption = trim(wp_strip_all_tags($stored));
                }
            }
            if ($url !== '') {
                $add($url, '', $caption);
            }
            $skip = array('url', 'full', 'src', 'id', 'alt', 'altText', 'alt_text', 'source', 'size', 'filename', 'width', 'height', 'sizes', 'mime', 'mime_type');
            foreach ($value as $key => $child) {
                if (is_string($key) && in_array($key, $skip, true)) {
                    continue;
                }
                $this->collect_sitemap_builder_images($child, $add, '');
            }
            return;
        }
        foreach ($value as $child) {
            $this->collect_sitemap_builder_images($child, $add, $local_alt);
        }
    }

    /**
     * @param string $value Possible image address.
     * @return string
     */
    private function builder_image_file_url($value) {
        if (!is_string($value)) {
            return '';
        }
        $value = trim(str_replace('\\/', '/', $value));
        if (preg_match('#^https?://#i', $value) && preg_match('#\.(jpe?g|png|gif|webp)(\?|$)#i', $value)) {
            return $value;
        }
        return '';
    }

    /**
     * Accept only a normal image address, and make a root-relative one absolute.
     *
     * @param string $url Image address.
     * @return string
     */
    private function absolute_image_url($url) {
        if (!is_string($url)) {
            return '';
        }
        $url = trim($url);
        if ($url === '' || stripos($url, 'data:') === 0 || stripos($url, 'javascript:') === 0) {
            return '';
        }
        if (strpos($url, '//') === 0) {
            $url = 'https:' . $url;
        } elseif (isset($url[0]) && $url[0] === '/') {
            $url = home_url($url);
        } elseif (!preg_match('#^https?://#i', $url)) {
            return '';
        }
        $safe = esc_url_raw($url);
        return is_string($safe) ? $safe : '';
    }
    
    /**
     * Get enabled post types for sitemap
     *
     * @return array Post types
     */
    public function get_enabled_post_types() {
        $public_types = get_post_types(array('public' => true), 'names');
        unset($public_types['attachment']);
        $saved = get_option('aiseo_sitemap_post_types', null);
        if (!is_array($saved)) {
            $saved = $public_types;
        }
        return array_values(array_intersect($saved, $public_types));
    }

    /**
     * Public post types that have at least one published item.
     *
     * @return array
     */
    public function get_populated_post_types() {
        $types = array();
        foreach ($this->get_enabled_post_types() as $post_type) {
            if ($this->get_post_type_lastmod($post_type)) {
                $types[] = $post_type;
            }
        }
        return $types;
    }
    
    /**
     * Get last modified date for post type
     *
     * @param string $post_type Post type
     * @return string|false Last modified date or false
     */
    private function get_post_type_lastmod($post_type) {
        $args = array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'fields' => 'ids',
        );
        
        $query = new WP_Query($args);
        
        if (!empty($query->posts)) {
            $post = get_post($query->posts[0]);
            return get_post_modified_time('c', false, $post);
        }
        
        return false;
    }
    
    /**
     * Clear sitemap cache
     */
    public function clear_cache() {
        update_option('aiseo_sitemap_cache_version', (string) time(), false);
    }
    
    /**
     * Prevent trailing slash redirect for sitemap URLs
     *
     * @param string $redirect_url The redirect URL
     * @param string $requested_url The requested URL
     * @return string|false Modified redirect URL or false to prevent redirect
     */
    public function prevent_sitemap_redirect($redirect_url, $requested_url) {
        // Check if this is a sitemap request
        if (strpos($requested_url, 'wp-sitemap') !== false || 
            strpos($requested_url, 'sitemap') !== false && strpos($requested_url, '.xml') !== false) {
            // Prevent redirect
            return false;
        }
        
        return $redirect_url;
    }
    
    /**
     * Add sitemap to robots.txt
     *
     * @param string $output Robots.txt output
     * @param bool $public Whether site is public
     * @return string Modified output
     */
    public function add_sitemap_to_robots($output, $public) {
        if ($public) {
            $output .= "\n# AISEO Sitemap\n";
            // Use old-style URL as primary for migration compatibility
            $output .= "Sitemap: " . home_url('/sitemap_index.xml') . "\n";
            $output .= "# Also available at:\n";
            $output .= "# " . home_url('/sitemap.xml') . "\n";
            $output .= "# " . home_url('/wp-sitemap.xml') . "\n";
        }
        
        return $output;
    }
    
    /**
     * Ping search engines about sitemap update
     */
    public function ping_search_engines() {
        // Use old-style URL as primary
        $sitemap_url = urlencode(home_url('/sitemap_index.xml'));
        
        // Google
        wp_remote_get("https://www.google.com/ping?sitemap={$sitemap_url}");
        
        // Bing
        wp_remote_get("https://www.bing.com/ping?sitemap={$sitemap_url}");
    }
    
    /**
     * Get sitemap statistics
     *
     * @return array Statistics
     */
    public function get_sitemap_stats() {
        $stats = array(
            'post_types' => array(),
            'total_urls' => 0,
            'last_generated' => '',
        );
        
        $post_types = $this->get_enabled_post_types();
        
        foreach ($post_types as $post_type) {
            $count = $this->count_sitemap_posts($post_type);
            $stats['post_types'][$post_type] = $count;
            $stats['total_urls'] += $count;
        }
        
        $cache_key = $post_types ? $this->cache_key($post_types[0] . '_1') : '';
        $cached = $cache_key !== '' ? get_transient($cache_key) : false;
        
        if ($cached !== false) {
            $stats['last_generated'] = 'Cached';
        } else {
            $stats['last_generated'] = 'Not cached';
        }
        
        return $stats;
    }
}

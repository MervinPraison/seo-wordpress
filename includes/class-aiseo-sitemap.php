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
    const CACHE_KEY = 'aiseo_sitemap_cache_v11';
    
    /**
     * Cache duration (12 hours)
     */
    const CACHE_DURATION = 43200;
    private $languages;
    private $redirect_manager;
    private $archive_route_urls;

    const IMAGES_PER_URL = 1000;
    const URLS_PER_PAGE = 1000;
    const ARCHIVE_MAP_PREFIX = 'wp-sitemap-archives';
    private const INDEX_ELIGIBILITY_LIMIT = 50;
    
    public function init() {
        // Hook unconditionally so toggling aiseo_enable_sitemap 0->1 or 1->0 flushes cleanly on first save.
        add_filter('wp_sitemaps_enabled', array($this, 'filter_wp_sitemaps_enabled'));
        
        // Prevent trailing slash redirect for sitemap URLs
        add_filter('redirect_canonical', array($this, 'prevent_sitemap_redirect'), 10, 2);
        
        // Register query vars and rewrite rules unconditionally (checked inside register_rewrite_rules).
        $this->add_rewrite_rules();
        
        // Handle sitemap requests
        add_action('template_redirect', array($this, 'handle_sitemap_request'), 5);

        // Jetpack serves the shared sitemap.xml address before template_redirect.
        add_action('wp_loaded', array($this, 'claim_jetpack_sitemap_alias'), 0);
        add_filter('jetpack_sitemap_include_in_robotstxt', array($this, 'filter_jetpack_sitemap_discovery'));
        
        // Clear cache on post save/delete
        add_action('clean_post_cache', array($this, 'clear_cache'));
        add_action('clean_term_cache', array($this, 'clear_cache'));
        add_action('clean_user_cache', array($this, 'clear_cache'));
        add_action('set_object_terms', array($this, 'clear_cache'));
        foreach (array('added', 'updated', 'deleted') as $event) {
            add_action($event . '_post_meta', array($this, 'clear_meta_cache'), 10, 3);
            add_action($event . '_user_meta', array($this, 'clear_meta_cache'), 10, 3);
        }
        foreach (array('aiseo_robots_settings', AISEO_Taxonomy_SEO::OPTION_KEY, 'permalink_structure', 'home', 'aiseo_sitemap_post_types', 'aiseo_sitemap_taxonomies', AISEO_Taxonomy_Base::OPTION_KEY, AISEO_Taxonomy_Base::RULES_VERSION_OPTION) as $option) {
            add_action('update_option_' . $option, array($this, 'clear_cache'));
            add_action('add_option_' . $option, array($this, 'clear_cache'));
            add_action('delete_option_' . $option, array($this, 'clear_cache'));
        }

        // Changing the front page or an archive setting changes the XML index.
        add_action('update_option_show_on_front', array($this, 'clear_cache'));
        foreach (array('added_option', 'updated_option', 'deleted_option') as $hook) {
            add_action($hook, array($this, 'clear_archive_cache'));
        }

        // Add sitemap to robots.txt
        add_filter('robots_txt', array($this, 'add_sitemap_to_robots'), 90, 2);
    }

    /**
     * Disable WordPress core sitemaps when AISEO XML sitemaps are enabled.
     *
     * @param bool $enabled Current WP sitemaps status.
     * @return bool
     */
    public function filter_wp_sitemaps_enabled($enabled) {
        return $this->is_enabled() ? false : $enabled;
    }

    /** Publish only the AISEO general sitemap index in robots.txt while it is active. */
    public function filter_jetpack_sitemap_discovery($discover) {
        return $this->is_enabled() ? false : $discover;
    }

    /** Keep the shared alias on the normal WordPress sitemap route. */
    public function claim_jetpack_sitemap_alias() {
        global $wp_filter;
        if (!class_exists('Jetpack_Sitemap_Manager', false) || !$this->is_enabled()) {
            return;
        }

        $uri = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = wp_parse_url($uri, PHP_URL_PATH);
        $sitemap_path = wp_parse_url(home_url('/sitemap.xml'), PHP_URL_PATH);
        if (!is_string($path) || untrailingslashit($path) !== $sitemap_path) {
            return;
        }

        $hook = $wp_filter['wp_loaded'] ?? null;
        if (!$hook instanceof WP_Hook) {
            return;
        }
        // Jetpack registers an instance method and uses different priorities on hosted sites.
        foreach ($hook->callbacks as $priority => $callbacks) {
            foreach ($callbacks as $entry) {
                $callback = $entry['function'];
                if (is_array($callback) && $callback[0] instanceof Jetpack_Sitemap_Manager
                    && $callback[1] === 'callback_action_catch_sitemap_urls') {
                    remove_action('wp_loaded', $callback, $priority);
                }
            }
        }
    }

    /**
     * Whether the XML sitemap is switched on.
     *
     * @return bool
     */
    public function is_enabled() {
        $enabled = get_option('aiseo_enable_sitemap', '1');
        return !AISEO_Migration_Standby::active() && !in_array($enabled, array(false, 0, '0', ''), true);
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
        if (!$this->is_enabled()) {
            return $rules;
        }
        $new_rules = array(
            '^sitemap_index\.xml$' => 'index.php?aiseo_sitemap=index',
            '^post-sitemap\.xml$' => 'index.php?aiseo_sitemap=posts-post-1',
            '^page-sitemap\.xml$' => 'index.php?aiseo_sitemap=posts-page-1',
            '^google-news-sitemap\.xml$' => 'index.php?aiseo_sitemap=newsfeed',
            '^video-sitemap\.xml$' => 'index.php?aiseo_sitemap=videofeed',
            '^wp-sitemap-(image|video|news)-([1-9][0-9]*)\.xml$' => 'index.php?aiseo_sitemap=$matches[1]feed-$matches[2]',
            '^image-sitemap\.xml$' => 'index.php?aiseo_sitemap=imagefeed',
            '^category-sitemap\.xml$' => 'index.php?aiseo_sitemap=taxonomies-category-1',
            '^post_tag-sitemap\.xml$' => 'index.php?aiseo_sitemap=taxonomies-post_tag-1',
            '^wp-sitemap\.xml$' => 'index.php?aiseo_sitemap=index',
            '^sitemap\.xml$' => 'index.php?aiseo_sitemap=index',
            '^wp-sitemap-posts-([a-z0-9_-]+)-([0-9]+)\.xml$' => 'index.php?aiseo_sitemap=posts-$matches[1]-$matches[2]',
            '^wp-sitemap-taxonomies-([a-z0-9_-]+)-([0-9]+)\.xml$' => 'index.php?aiseo_sitemap=taxonomies-$matches[1]-$matches[2]',
            '^wp-sitemap-users-([0-9]+)\.xml$' => 'index.php?aiseo_sitemap=users-$matches[1]',
            '^' . self::ARCHIVE_MAP_PREFIX . '-([1-9][0-9]{0,8})\.xml$' => 'index.php?aiseo_sitemap=archives-$matches[1]',
            '^([a-z0-9_-]+)-sitemap\.xml$' => 'index.php?aiseo_sitemap=posts-$matches[1]-1',
        );
        return $new_rules + $rules;
    }
    
    /**
     * Handle sitemap requests
     */
    public function handle_sitemap_request() {
        $sitemap = $this->sitemap_var_from_request();
        if ($sitemap === '') {
            $query_sitemap = get_query_var('aiseo_sitemap');
            $sitemap = is_string($query_sitemap) ? $query_sitemap : '';
        }
        
        if ($sitemap === '') {
            return;
        }
        if (!$this->is_enabled()) {
            return;
        }

        if (!AISEO_Agent_Discovery::is_site_public()) {
            nocache_headers();
            status_header(404);
            exit;
        }
        if (!defined('DONOTCACHEPAGE')) {
            // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedConstantFound -- Shared page-cache plugin API.
            define('DONOTCACHEPAGE', true);
        }
        nocache_headers();
        if (isset($GLOBALS['wp_query']) && $GLOBALS['wp_query'] instanceof WP_Query) {
            $GLOBALS['wp_query']->is_404 = false;
        }

        // Generate sitemap
        if ($sitemap === '1' || $sitemap === 'index') {
            $this->output_sitemap_index();
        } elseif (preg_match('/^archives-([1-9][0-9]{0,8})$/D', $sitemap, $archive)) {
            $this->output_archives_sitemap((int) $archive[1], true);
        } elseif (preg_match('/^(news|video|image)feed(?:-([1-9][0-9]{0,8}))?$/D', $sitemap, $media)) {
            $page = isset($media[2]) ? (int) $media[2] : 1;
            // Google expects a submitted News map to stay valid between recent articles.
            $this->{'output_' . $media[1] . '_sitemap'}($page, $media[1] !== 'news' || $page > 1);
        } else {
            if (preg_match('/^(posts|taxonomies)-([a-z0-9_-]+)-([1-9][0-9]{0,8})$/D', $sitemap, $parts)) {
                if ($parts[1] === 'posts' && in_array($parts[2], $this->get_enabled_post_types(), true)) {
                    $this->output_sitemap($parts[2], (int) $parts[3], true);
                } elseif ($parts[1] === 'taxonomies' && in_array($parts[2], $this->get_enabled_taxonomies(), true)) {
                    $this->output_taxonomy_sitemap($parts[2], (int) $parts[3], true);
                } else {
                    status_header(404);
                }
            } elseif (preg_match('/^users-([1-9][0-9]{0,8})$/D', $sitemap, $parts)) {
                $this->output_users_sitemap((int) $parts[1], true);
            } elseif (in_array($sitemap, $this->get_enabled_post_types(), true)) {
                $this->output_sitemap($sitemap, 1, true);
            } else {
                status_header(404);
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
        return $this->sitemap_var_from_url($requested);
    }

    private function sitemap_var_from_url($requested) {
        $path = wp_parse_url($requested, PHP_URL_PATH);
        if (!is_string($path) || substr(rtrim($path, '/'), -4) !== '.xml') {
            return '';
        }
        $home_path = trailingslashit((string) wp_parse_url(home_url('/'), PHP_URL_PATH));
        if (strpos($path, $home_path) !== 0) {
            return '';
        }
        $path = trim(substr($path, strlen($home_path)), '/');

        if ($path === 'sitemap_index.xml' || $path === 'sitemap.xml' || $path === 'wp-sitemap.xml') {
            return 'index';
        }
        if (preg_match('/^wp-sitemap-(image|video|news)-([1-9][0-9]{0,8})\.xml$/D', $path, $media)) {
            return $media[1] . 'feed-' . $media[2];
        }
        if (preg_match('/^' . self::ARCHIVE_MAP_PREFIX . '-([1-9][0-9]{0,8})\.xml$/D', $path, $archive)) {
            return 'archives-' . $archive[1];
        }
        if ($path === 'google-news-sitemap.xml') {
            return 'newsfeed';
        }
        if ($path === 'video-sitemap.xml') {
            return 'videofeed';
        }
        if ($path === 'image-sitemap.xml') {
            return 'imagefeed';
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
        if (preg_match('/^([a-z0-9_-]+)-sitemap([1-9][0-9]{0,8})?\.xml$/D', $path, $matches)) {
            $name = $matches[1];
            $page = $matches[2] ?? '1';
            if ($name === 'author') {
                return 'users-' . $page;
            }
            if ($name === 'image' || $name === 'video' || $name === 'google-news') {
                return ($name === 'google-news' ? 'news' : $name) . 'feed-' . $page;
            }
            if (taxonomy_exists($name) && !post_type_exists($name)) {
                return 'taxonomies-' . $name . '-' . $page;
            }
            return 'posts-' . $name . '-' . $page;
        }
        return '';
    }
    
    /**
     * Output sitemap index
     */
    private function output_sitemap_index() {
        $cache_key = $this->cache_key('index', 1);
        $generation = get_option('aiseo_sitemap_generation', 'v2');
        $xml = $this->cached_xml($cache_key, $generation);
        if ($xml === false) {
            $xml = $this->generate_sitemap_index();
            // Refresh time-based news eligibility even if no post or setting changes.
            $this->cache_xml($cache_key, $xml, $generation, 5 * MINUTE_IN_SECONDS);
        }
        $this->send_sitemap_xml($xml);
    }

    private function generate_sitemap_index() {
        $links = array();
        
        // Get enabled post types
        $post_types = $this->get_enabled_post_types();
        
        foreach ($post_types as $post_type) {
            $query = $this->post_summary($post_type);
            if (!$query->posts) {
                continue;
            }
            $count = (int) $query->found_posts;
            $newest = get_post($query->posts[0]);
            $eligible = $newest && $this->is_index_post_eligible($newest) ? $newest : null;
            if (!$eligible && $count > 0 && $count <= self::INDEX_ELIGIBILITY_LIMIT) {
                $posts = $this->post_index_candidates($post_type, $count + 1);
                $this->prime_post_routes($posts);
                foreach ($posts as $post) {
                    if ($this->is_index_post_eligible($post)) {
                        $eligible = $post;
                        break;
                    }
                }
                // An integration can supply virtual URLs when the child is generated.
                if (!$eligible && count($posts) === $count && !has_filter('aiseo_sitemap_post_type_urls')) {
                    continue;
                }
            }
            $lastmod = $eligible ? get_post_modified_time('c', true, $eligible) : '';
            $this->add_index_pages($links, $this->first_map_path('posts', $post_type), 'wp-sitemap-posts-' . $post_type, $count, $lastmod);
        }

        $this->add_index_pages($links, self::ARCHIVE_MAP_PREFIX . '-1.xml', self::ARCHIVE_MAP_PREFIX, count($this->archive_urls()));

        foreach ($this->get_enabled_taxonomies() as $taxonomy) {
            if ($this->taxonomy_is_noindex($taxonomy)) {
                continue;
            }
            $count = get_terms(array_merge(AISEO_Multilingual::sitemap_language_args(),
                array('taxonomy' => $taxonomy, 'hide_empty' => true, 'fields' => 'count')));
            if (!is_wp_error($count)) {
                $this->add_index_pages($links, $this->first_map_path('taxonomies', $taxonomy), 'wp-sitemap-taxonomies-' . $taxonomy, (int) $count);
            }
        }
        $robots = (new AISEO_Robots())->get_settings();
        $author_args = $this->author_args();
        if (empty($robots['noindex_author_archives']) && $author_args['has_published_posts']) {
            $authors = new WP_User_Query(array_merge($author_args, array('number' => 1, 'count_total' => true)));
            $this->add_index_pages($links, 'author-sitemap.xml', 'wp-sitemap-users', $authors->get_total());
        }

        if ($post_types) {
            foreach (array('image' => 'image-sitemap.xml', 'news' => 'google-news-sitemap.xml') as $kind => $filename) {
                $items = $this->media_query($post_types, 1, $kind, true);
                $this->add_index_pages($links, $filename, 'wp-sitemap-' . $kind, $items->found_posts);
            }
            $videos = $this->media_query($post_types, 1, 'video', true);
            $pages = (int) ceil($videos->found_posts / self::URLS_PER_PAGE);
            $schema = new AISEO_Schema();
            for ($page = 1; $page <= $pages; $page++) {
                if ($this->has_video_entries($post_types, $page, $schema)) {
                    $path = $page === 1 ? 'video-sitemap.xml' : 'wp-sitemap-video-' . $page . '.xml';
                    $links[] = array('loc' => home_url('/' . $path), 'lastmod' => '');
                }
            }
        }

        $filtered = apply_filters('aiseo_sitemap_index_links', $links);
        $xml = $this->xml_prolog() . '<sitemapindex xmlns="http://www.sitemaps.org/schemas/sitemap/0.9">' . "\n";
        foreach (is_array($filtered) ? $filtered : $links as $link) {
            if (!is_array($link) || !AISEO_Meta::is_site_url($link['loc'] ?? '')) {
                continue;
            }
            $xml .= '<sitemap><loc>' . esc_url($link['loc']) . '</loc>';
            if (!empty($link['lastmod']) && is_string($link['lastmod'])) {
                $xml .= '<lastmod>' . esc_html($link['lastmod']) . '</lastmod>';
            }
            $xml .= "</sitemap>\n";
        }
        return $xml . '</sitemapindex>';
    }

    /** Keep content maps distinct from core, media, author and Jetpack news routes. */
    private function first_map_path($kind, $name) {
        if (in_array($name, array('wp', 'author', 'image', 'video', 'news', 'google-news'), true)
            || ($kind === 'taxonomies' && post_type_exists($name))) {
            return 'wp-sitemap-' . $kind . '-' . $name . '-1.xml';
        }
        return $name . '-sitemap.xml';
    }

    private function add_index_pages(&$links, $first, $prefix, $count, $lastmod = '') {
        $pages = (int) ceil($count / self::URLS_PER_PAGE);
        for ($page = 1; $page <= $pages; $page++) {
            $path = $page === 1 ? $first : $prefix . '-' . $page . '.xml';
            $links[] = array('loc' => home_url('/' . $path), 'lastmod' => $lastmod);
        }
    }

    /** Keep archive URLs separate so existing post sitemap pagination stays stable. */
    private function archive_urls() {
        $urls = array();
        if (get_option('show_on_front') === 'posts') {
            $home = home_url('/');
            $url = $this->sitemap_entry_url($home, '', null);
            if ($this->is_sitemap_destination($url)) {
                $urls[$url] = $url;
            }
        }
        foreach ($this->configured_post_types() as $type) {
            $object = get_post_type_object($type);
            $url = $this->post_type_archive_sitemap_url($object, true);
            if ($url !== '') {
                $urls[$url] = $url;
            }
        }
        return array_values($urls);
    }

    /** Check the public CPT archive address in both XML and HTML sitemaps. */
    public function post_type_archive_sitemap_url($object, $xml = false) {
        if (!$object instanceof WP_Post_Type || !$object->has_archive || !is_post_type_viewable($object)
            || AISEO_Robots::scope_is_noindex('noindex_post_types', $object->name)) {
            return '';
        }
        $settings = (new AISEO_CPT())->get_archive_seo($object->name);
        if (empty($settings['show_in_sitemap']) || $settings['robots_index'] === 'noindex') {
            return '';
        }
        $url = get_post_type_archive_link($object->name);
        if (!$this->is_sitemap_destination($url) || url_to_postid($url)) {
            return '';
        }
        return $xml ? $this->sitemap_entry_url($url, '', $object) : $url;
    }

    private function output_archives_sitemap($page = 1, $require_entries = false) {
        $xml = $this->urlset_open();
        foreach (array_slice($this->archive_urls(), ($page - 1) * self::URLS_PER_PAGE, self::URLS_PER_PAGE) as $url) {
            $xml .= $this->sitemap_url_entry($url, '');
        }
        $this->send_sitemap_xml($xml . '</urlset>', $require_entries);
    }

    /** Decode HTML-only named entities and strip characters forbidden by XML 1.0. */
    private function xml_text($value) {
        $text = html_entity_decode((string) $value, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return htmlspecialchars($text, ENT_XML1 | ENT_QUOTES | ENT_SUBSTITUTE | ENT_DISALLOWED, 'UTF-8');
    }

    /**
     * Google News sitemap of recent items from the news post type.
     */
    private function output_news_sitemap($page = 1, $require_entries = false) {
        $this->send_media_sitemap_xml(
            'xmlns:news="http://www.google.com/schemas/sitemap-news/0.9"',
            $this->news_sitemap_entries($page),
            $require_entries
        );
    }

    private function news_sitemap_entries($page) {
        $language = self::normalize_news_language(get_option('aiseo_news_language')) ?: self::default_news_language();
        $publication = get_option('aiseo_news_publication', '');
        $publication = wp_strip_all_tags(is_string($publication) && $publication !== '' ? $publication : get_bloginfo('name'));

        $posts = $this->get_news_posts($page);
        $this->prime_post_routes($posts);
        foreach ($posts as $post) {
            $loc = $this->post_sitemap_url($post);
            if ($loc === '') {
                continue;
            }
            $title = get_post_meta($post->ID, '_aiseo_meta_title', true);
            $title = wp_strip_all_tags(is_string($title) && $title !== '' ? $title : get_the_title($post));
            $published = get_post_time('c', true, $post);
            yield "\t<url>\n\t\t<loc>" . esc_url($loc) . "</loc>\n"
                . "\t\t<news:news>\n\t\t\t<news:publication>\n"
                . "\t\t\t\t<news:name>" . $this->xml_text($publication) . "</news:name>\n"
                . "\t\t\t\t<news:language>" . $this->xml_text($language) . "</news:language>\n"
                . "\t\t\t</news:publication>\n"
                . "\t\t\t<news:publication_date>" . $this->xml_text($published) . "</news:publication_date>\n"
                . "\t\t\t<news:title>" . $this->xml_text($title) . "</news:title>\n"
                . "\t\t</news:news>\n\t</url>\n";
        }
    }

    /**
     * Normalize a WordPress locale or a saved language to Google's news format.
     * Return an empty string when the input is not language-code shaped.
     */
    public static function normalize_news_language($locale) {
        $locale = is_string($locale) ? strtolower(str_replace('_', '-', trim($locale))) : '';
        if (!preg_match('/^([a-z]{2,3})(?:-[a-z0-9]{2,8})*$/D', $locale, $match)) {
            return '';
        }
        if ($match[1] !== 'zh') {
            return $match[1];
        }
        $subtags = array_slice(explode('-', $locale), 1);
        // An explicit script takes precedence over the locale's region.
        if (in_array('hans', $subtags, true)) {
            return 'zh-cn';
        }
        return array_intersect($subtags, array('hant', 'tw', 'hk', 'mo')) ? 'zh-tw' : 'zh-cn';
    }

    public static function default_news_language() {
        return self::normalize_news_language(get_bloginfo('language')) ?: 'en';
    }

    /**
     * @return string News post type name, or empty.
     */
    public function news_post_type() {
        return post_type_exists('news') ? 'news' : 'post';
    }

    /**
     * News items from the last two days (Google News limit).
     *
     * @return WP_Post[]
     */
    private function get_news_posts($page) {
        $types = $this->get_enabled_post_types();
        $posts = $types ? $this->media_query($types, $page, 'news')->posts : array();
        $kept = array();
        foreach ($posts as $post) {
            if ($this->media_post_is_excluded($post->ID)) {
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
    private function output_video_sitemap($page = 1, $require_entries = false) {
        $this->send_media_sitemap_xml(
            'xmlns:video="http://www.google.com/schemas/sitemap-video/1.1"',
            $this->video_sitemap_entries($page),
            $require_entries
        );
    }

    private function video_sitemap_entries($page) {
        $types = $this->get_enabled_post_types();
        if (!$types) {
            return;
        }
        $schema = new AISEO_Schema();
        $meta = new AISEO_Meta();
        $posts = $this->media_query($types, $page, 'video')->posts;
        $this->prime_post_routes($posts);
        foreach ($posts as $post) {
            $entry = $this->video_entry($post, $schema, $meta);
            if ($entry) {
                yield "\t<url>\n\t\t<loc>" . esc_url($entry['loc']) . "</loc>\n"
                    . "\t\t<video:video>\n"
                    . "\t\t\t<video:thumbnail_loc>" . esc_url($entry['thumb']) . "</video:thumbnail_loc>\n"
                    . "\t\t\t<video:title>" . $this->xml_text($entry['title']) . "</video:title>\n"
                    . "\t\t\t<video:description>" . $this->xml_text($entry['description']) . "</video:description>\n"
                    . "\t\t\t<video:player_loc>" . esc_url($entry['video_url']) . "</video:player_loc>\n"
                    . "\t\t</video:video>\n\t</url>\n";
            }
        }
    }

    private function video_entry($post, $schema, $meta) {
        if ($this->media_post_is_excluded($post->ID) || get_post_meta($post->ID, '_aiseo_noimageindex', true)) {
            return null;
        }
        $video_url = $schema->video_url_for_post($post);
        $loc = $video_url === '' ? '' : $this->post_sitemap_url($post);
        if ($loc === '') {
            return null;
        }
        $thumb = get_the_post_thumbnail_url($post, 'full');
        if (!$thumb && preg_match('~^https://www\.youtube\.com/embed/([a-zA-Z0-9_-]{11})$~D', $video_url, $match)) {
            $thumb = 'https://i.ytimg.com/vi/' . $match[1] . '/hqdefault.jpg';
        }
        $title = wp_strip_all_tags(get_the_title($post));
        $description = $meta->get_meta_description($post);
        if (!is_string($thumb) || esc_url($thumb) === '' || $title === '' || $description === '') {
            return null;
        }
        return compact('loc', 'thumb', 'title', 'description', 'video_url');
    }

    /**
     * Find the first renderable video in this child map. Query in batches so sites
     * with few videos do not load a full sitemap or hide videos farther down.
     */
    private function has_video_entries($types, $page, $schema) {
        $chunk = 50;
        $offset = ($page - 1) * self::URLS_PER_PAGE;
        $end = $offset + self::URLS_PER_PAGE;
        $meta = new AISEO_Meta();
        for (; $offset < $end; $offset += $chunk) {
            $posts = $this->media_query($types, $page, 'video', false, array(
                'offset' => $offset,
                'posts_per_page' => min($chunk, $end - $offset),
            ))->posts;
            $this->prime_post_routes($posts);
            foreach ($posts as $post) {
                if ($this->video_entry($post, $schema, $meta)) {
                    return true;
                }
            }
            if (count($posts) < $chunk) {
                break;
            }
        }
        return false;
    }

    /** Image sitemap of featured, gallery and in-content images. */
    private function output_image_sitemap($page = 1, $require_entries = false) {
        $this->send_media_sitemap_xml(
            'xmlns:image="http://www.google.com/schemas/sitemap-image/1.1"',
            $this->image_sitemap_entries($page),
            $require_entries
        );
    }

    private function image_sitemap_entries($page) {
        $types = $this->get_enabled_post_types();
        if (!$types) {
            return;
        }
        $posts = $this->media_query($types, $page, 'image')->posts;
        $this->prime_post_routes($posts);
        foreach ($posts as $post) {
            if ($this->media_post_is_excluded($post->ID)) {
                continue;
            }
            $images = $this->get_post_images($post);
            $loc = $images ? $this->post_sitemap_url($post) : '';
            if ($loc !== '') {
                yield "\t<url>\n\t\t<loc>" . esc_url($loc) . "</loc>\n" . $this->image_entries_xml($images) . "\t</url>\n";
            }
        }
    }

    private function media_post_is_excluded($post_id) {
        return $this->post_is_noindex($post_id)
            || in_array(get_post_meta($post_id, '_aiseo_exclude_sitemap', true), array(true, 1, '1'), true);
    }

    private function image_entries_xml($images) {
        $xml = '';
        foreach ($images as $image) {
            $xml .= "\t\t<image:image>\n\t\t\t<image:loc>" . esc_url($image['url']) . "</image:loc>\n";
            if ($image['title'] !== '') {
                $xml .= "\t\t\t<image:title>" . $this->xml_text($image['title']) . "</image:title>\n";
            }
            if ($image['caption'] !== '') {
                $xml .= "\t\t\t<image:caption>" . $this->xml_text($image['caption']) . "</image:caption>\n";
            }
            $xml .= "\t\t</image:image>\n";
        }
        return $xml;
    }

    /** Page through candidates in a stable order, including media in older posts. */
    private function media_query($types, $page, $kind, $count = false, $overrides = array()) {
        $args = array_merge($this->post_args($types), array(
            'posts_per_page' => $count ? 1 : self::URLS_PER_PAGE, 'paged' => $page,
            'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
            'ignore_sticky_posts' => true, 'no_found_rows' => !$count,
        ));
        if ($count) {
            $args['fields'] = 'ids';
        }
        if ($kind === 'news') {
            $args['date_query'] = array(array('after' => '48 hours ago', 'inclusive' => true));
        }
        // Filter before pagination so thousands of ordinary posts do not generate empty media maps.
        $args['aiseo_media_kind'] = $kind;
        return $this->query_xml_posts(array_merge($args, $overrides));
    }

    /** XML queries are discovery lists, separate from the theme's front-end views. */
    private function query_xml_posts($args, $query = null) {
        $args['aiseo_xml_sitemap'] = true;
        return $this->query_posts_for_map($args, $query);
    }

    /**
     * Apply exclusions before counting and paging, without joining every postmeta
     * row three times. Restrict the filter to this query, including in nested hooks.
     */
    public function query_posts_for_map($args, $query = null) {
        $query = $query ?? new WP_Query();
        // WordPress classifies secondary lists as home or archive by default.
        // Mark only this XML query before front-end category filters run. Keep
        // existing taxonomy constraints and independent access filters intact.
        $classify = static function ($current) use ($query) {
            if ($current === $query && $current->get('aiseo_xml_sitemap')) {
                $current->is_home = false;
                $current->is_archive = false;
            }
        };
        $filter = function ($where, $current) use ($query) {
            if ($current !== $query) {
                return $where;
            }
            global $wpdb;
            $where .= " AND NOT EXISTS (
                SELECT 1 FROM {$wpdb->postmeta} AS excluded
                WHERE excluded.post_id = {$wpdb->posts}.ID AND (
                    (excluded.meta_key IN ('_aiseo_noindex', '_aiseo_exclude_sitemap') AND excluded.meta_value IN ('1','true'))
                    OR (excluded.meta_key = '_aiseo_robots_index' AND excluded.meta_value = 'noindex')
                )
            )";
            return $this->media_where($where, $current);
        };
        add_action('parse_query', $classify, 0);
        add_filter('posts_where', $filter, 10, 2);
        try {
            $args['suppress_filters'] = false;
            $query->query($args);
            return $query;
        } finally {
            remove_action('parse_query', $classify, 0);
            remove_filter('posts_where', $filter, 10);
        }
    }

    public function media_where($where, $query) {
        global $wpdb;
        switch ($query->get('aiseo_media_kind')) {
            case 'news':
                return $where . " AND ({$wpdb->posts}.post_type = 'news' OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = {$wpdb->posts}.ID AND m.meta_key = '_aiseo_schema_type' AND LOWER(m.meta_value) = 'newsarticle'))";
            case 'image':
                return $where . " AND ({$wpdb->posts}.post_content LIKE '%<img%' OR EXISTS (SELECT 1 FROM {$wpdb->postmeta} m WHERE m.post_id = {$wpdb->posts}.ID AND m.meta_key IN ('_thumbnail_id','_product_image_gallery') AND m.meta_value NOT IN ('','0')))";
            case 'video':
                // Match provider video paths, then let the shared schema parser validate the URL.
                return $where . " AND {$wpdb->posts}.post_content REGEXP '(youtube(-nocookie)?[.]com/+(watch|embed/|shorts/)|youtu[.]be/+[a-zA-Z0-9_-]{11}|vimeo[.]com/+(video/)?[0-9])'";
            default:
                return $where;
        }
    }

    /**
     * Get enabled taxonomies for sitemap
     *
     * @return array Taxonomy names
     */
    public function get_enabled_taxonomies() {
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
        return array_values(array_filter((array) apply_filters('aiseo_sitemap_taxonomies', array_values($taxonomies)), 'is_taxonomy_viewable'));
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
     * Output a taxonomy sitemap, excluding terms marked noindex.
     *
     * @param string $taxonomy Taxonomy name.
     * @param int    $page     Page number.
     */
    private function output_taxonomy_sitemap($taxonomy, $page = 1, $require_entries = false) {
        $cache_key = $this->cache_key('tax_' . $taxonomy, $page);
        $generation = get_option('aiseo_sitemap_generation', 'v2');
        $cached = $this->cached_xml($cache_key, $generation);
        if ($cached !== false) {
            $this->send_sitemap_xml($cached, $require_entries);
            return;
        }
        $xml = $this->generate_taxonomy_sitemap($taxonomy, (int) $page);
        if (strpos($xml, '<url>') !== false) {
            $this->cache_xml($cache_key, $xml, $generation);
        }
        $this->send_sitemap_xml($xml, $require_entries);
    }

    /**
     * Output an author sitemap when author archives are indexable.
     *
     * @param int $page Page number.
     */
    private function output_users_sitemap($page = 1, $require_entries = false) {
        $cache_key = $this->cache_key('users', $page);
        $generation = get_option('aiseo_sitemap_generation', 'v2');
        $cached = $this->cached_xml($cache_key, $generation);
        if ($cached !== false) {
            $this->send_sitemap_xml($cached, $require_entries);
            return;
        }
        $xml = $this->generate_users_sitemap((int) $page);
        if (strpos($xml, '<url>') !== false) {
            $this->cache_xml($cache_key, $xml, $generation);
        }
        $this->send_sitemap_xml($xml, $require_entries);
    }

    /**
     * @param string $taxonomy Taxonomy name.
     * @param int    $page     Page number.
     * @return string
     */
    private function generate_taxonomy_sitemap($taxonomy, $page) {
        $xml = $this->urlset_open();
        if (taxonomy_exists($taxonomy) && !$this->taxonomy_is_noindex($taxonomy)) {
            $term_args = array_merge(AISEO_Multilingual::sitemap_language_args(), array(
                'taxonomy' => $taxonomy,
                'hide_empty' => true,
            ));
            $terms = get_terms(array_merge($term_args, array(
                'number' => self::URLS_PER_PAGE,
                'offset' => ($page - 1) * self::URLS_PER_PAGE,
                'orderby' => 'term_id',
            )));
            if (!is_wp_error($terms) && $terms) {
                $groups = array();
                $terms_by_id = array_column($terms, null, 'term_id');
                $missing_ids = array();
                foreach ($terms as $term) {
                    $group = $this->languages()->sitemap_term_translations($term);
                    if (count($group) > 1) {
                        $groups[$term->term_id] = $group;
                        foreach ($group as $translation) {
                            $missing_ids[$translation['term_id']] = true;
                        }
                    }
                }
                $missing_ids = array_keys(array_diff_key($missing_ids, $terms_by_id));
                $candidates = $terms_by_id;
                foreach (array_chunk($missing_ids, self::URLS_PER_PAGE) as $ids) {
                    $siblings = get_terms(array_merge($term_args, array('include' => $ids)));
                    if (is_array($siblings)) {
                        $candidates += array_column($siblings, null, 'term_id');
                    }
                }
                $this->prime_term_routes($candidates);
                $lastmods = $this->taxonomy_last_modified($taxonomy, $candidates);
                $entries = array();
                $locations = array();
                foreach ($candidates as $term) {
                    $entry = $this->term_entry($term, true, $lastmods === null ? null : ($lastmods[$term->term_id] ?? ''));
                    if ($entry) {
                        $entries[$term->term_id] = $entry;
                        $locations[$term->term_id] = $entry['url'];
                    }
                }
                foreach (array_intersect_key($entries, $terms_by_id) as $id => $entry) {
                    $alternates = $this->languages()->sitemap_alternates($groups[$id] ?? array(), $locations, 'term_id', $entry['url']);
                    $xml .= $this->sitemap_url_entry($entry['url'], $entry['lastmod'], $alternates);
                }
            }
        }
        return $xml . '</urlset>';
    }

    /**
     * @param int $page Page number.
     * @return string
     */
    private function generate_users_sitemap($page) {
        $xml = $this->urlset_open();
        $robots = class_exists('AISEO_Robots') ? (new AISEO_Robots())->get_settings() : array();
        $author_args = $this->author_args();
        if (empty($robots['noindex_author_archives']) && $author_args['has_published_posts']) {
            $users = get_users(array_merge($author_args, array(
                'number' => self::URLS_PER_PAGE,
                'offset' => ($page - 1) * self::URLS_PER_PAGE,
            )));
            $lastmods = array();
            if ($users) {
                cache_users(wp_list_pluck($users, 'ID'));
                $this->prime_author_routes($users);
                $lastmods = $this->author_last_modified($users);
            }
            foreach ($users as $user) {
                $entry = $this->author_entry($user->ID, true, $lastmods === null ? null : ($lastmods[$user->ID] ?? ''));
                if ($entry) {
                    $xml .= $this->sitemap_url_entry($entry['url'], $entry['lastmod']);
                }
            }
        }
        return $xml . '</urlset>';
    }

    public function author_args() {
        $types = post_type_exists('product') ? array('post', 'product') : array('post');
        $types = array_values(array_filter($types, static function ($type) {
            return !AISEO_Robots::singular_type_is_noindex($type);
        }));
        return array(
            'has_published_posts' => $types,
            'fields' => array('ID'),
            'orderby' => 'ID',
            'order' => 'ASC',
        );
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
        return AISEO_Robots::scope_is_noindex('noindex_taxonomies', $taxonomy);
    }

    /** Resolve a visible term archive. XML lists the archive only at its own URL. */
    public function term_entry($term, $xml = false, $lastmod = null) {
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
        if (!empty($meta['noindex']) || $this->taxonomy_is_noindex($term->taxonomy)) {
            return array();
        }
        $url = $xml
            ? $this->sitemap_entry_url(get_term_link($term), $meta['canonical'], $term)
            : ($meta['canonical'] !== '' ? $meta['canonical'] : get_term_link($term));
        if (!$this->is_sitemap_destination($url)) {
            return array();
        }
        $types = array_intersect(get_taxonomy($term->taxonomy)->object_type, $this->get_enabled_post_types());
        if (!$types) {
            return array();
        }
        $lastmod = $lastmod ?? $this->latest_modified_gmt(array_merge($xml ? AISEO_Multilingual::sitemap_language_args() : array(), array(
            'post_type' => array_values($types),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Find the newest indexable post in this term.
            'tax_query' => array(array('taxonomy' => $term->taxonomy, 'terms' => $term->term_id)),
        )));
        return $lastmod ? array('url' => $url, 'lastmod' => $lastmod) : array();
    }

    public function author_entry($id, $xml = false, $lastmod = null) {
        $robots = (new AISEO_Robots())->get_settings();
        if ($robots['noindex_author_archives'] || in_array(get_user_meta($id, '_aiseo_noindex', true), array(true, 1, '1'), true)) {
            return array();
        }
        $url = AISEO_Meta::author_url($id);
        if ($xml) {
            $url = $this->sitemap_entry_url(get_author_posts_url($id), $url, get_userdata($id));
        }
        if (!$this->is_sitemap_destination($url)) {
            return array();
        }
        if ($lastmod === null) {
            $types = $this->author_args()['has_published_posts'];
            $lastmod = $types ? $this->latest_modified_gmt(array('author' => $id, 'post_type' => $types)) : '';
        }
        return $lastmod ? array('url' => $url, 'lastmod' => $lastmod) : array();
    }

    /** Resolve the newest eligible post for each listed term, including its descendants. */
    private function taxonomy_last_modified($taxonomy, $terms) {
        global $wpdb;
        $types = array_values(array_intersect(get_taxonomy($taxonomy)->object_type, $this->get_enabled_post_types()));
        if (!$types) {
            return array();
        }
        $groups = array();
        $all_ids = array();
        foreach ($terms as $term) {
            $children = is_taxonomy_hierarchical($taxonomy) ? get_term_children($term->term_id, $taxonomy) : array();
            $groups[$term->term_id] = array_merge(array($term->term_id), is_array($children) ? $children : array());
            foreach ($groups[$term->term_id] as $id) {
                $all_ids[(int) $id] = (int) $id;
            }
        }

        $newest = array();
        foreach (array_chunk($all_ids, self::URLS_PER_PAGE) as $ids) {
            // Each ID comes from WordPress term APIs and is cast to an integer above.
            $in = implode(',', $ids);
            $join = " INNER JOIN {$wpdb->term_relationships} AS aiseo_rel ON aiseo_rel.object_id = {$wpdb->posts}.ID"
                . $wpdb->prepare(" INNER JOIN {$wpdb->term_taxonomy} AS aiseo_term ON aiseo_term.term_taxonomy_id = aiseo_rel.term_taxonomy_id AND aiseo_term.taxonomy = %s", $taxonomy)
                . " AND aiseo_term.term_id IN ($in)";
            $latest = $this->grouped_last_modified(array_merge($this->post_args($types), AISEO_Multilingual::sitemap_language_args()), 'aiseo_term.term_id', $join);
            if ($latest === null) {
                return null;
            }
            $newest += $latest;
        }

        $lastmods = array();
        foreach ($groups as $id => $children) {
            $lastmod = '';
            foreach ($children as $child) {
                $lastmod = max($lastmod, $newest[$child] ?? '');
            }
            if ($lastmod !== '') {
                $lastmods[$id] = $lastmod;
            }
        }
        return $lastmods;
    }

    private function author_last_modified($users) {
        global $wpdb;
        $args = $this->post_args($this->author_args()['has_published_posts']);
        $args['author__in'] = wp_list_pluck($users, 'ID');
        return $this->grouped_last_modified($args, $wpdb->posts . '.post_author');
    }

    /**
     * Select only the newest date per group using the same visibility and query
     * filters as the post sitemap. Fall back if another integration supplies
     * its own post results or requests custom SQL grouping.
     */
    private function grouped_last_modified($args, $column, $join = '') {
        global $wpdb;
        $query = new WP_Query();
        $lastmods = null;
        $grouped = false;
        $clauses_filter = static function ($clauses, $current) use ($query, $wpdb, $column, $join, &$grouped) {
            if ($current === $query && in_array($clauses['groupby'], array('', $wpdb->posts . '.ID'), true)) {
                $grouped = true;
                $clauses['fields'] = "$column AS object_id, MAX({$wpdb->posts}.post_modified_gmt) AS modified";
                $clauses['join'] .= $join;
                $clauses['groupby'] = $column;
                $clauses['orderby'] = '';
                $clauses['limits'] = '';
            }
            return $clauses;
        };
        $read = static function ($posts, $current) use ($query, $wpdb, &$grouped, &$lastmods) {
            if ($current !== $query || $posts !== null || !$grouped) {
                return $posts;
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.NotPrepared, PluginCheck.Security.DirectDB.UnescapedDBParameter -- Execute the prepared WP_Query SQL for custom aggregate result fields. XML output is generation-cached.
            $rows = $wpdb->get_results($current->request);
            if ($wpdb->last_error === '') {
                $lastmods = array();
                foreach ($rows as $row) {
                    $timestamp = strtotime($row->modified . ' UTC');
                    if ($timestamp !== false && $row->modified !== '0000-00-00 00:00:00') {
                        $lastmods[(int) $row->object_id] = gmdate('c', $timestamp);
                    }
                }
            }
            return array();
        };
        add_filter('posts_clauses', $clauses_filter, PHP_INT_MAX, 2);
        add_filter('posts_pre_query', $read, PHP_INT_MAX, 2);
        try {
            $this->query_xml_posts(array_merge($args, array(
                'fields' => 'ids',
                'cache_results' => false,
                'update_post_meta_cache' => false,
            )), $query);
        } finally {
            remove_filter('posts_pre_query', $read, PHP_INT_MAX);
            remove_filter('posts_clauses', $clauses_filter, PHP_INT_MAX);
        }
        return $lastmods;
    }

    private function latest_modified_gmt($query_args) {
        $args = $this->post_args($query_args['post_type']);
        if (isset($args['tax_query'], $query_args['tax_query'])) {
            $args['tax_query'][] = $query_args['tax_query'];
            unset($query_args['tax_query']);
        }
        $posts = $this->query_xml_posts(array_merge($args, array(
            'post_status' => 'publish',
            'posts_per_page' => 1,
            'orderby' => 'modified',
            'order' => 'DESC',
            'no_found_rows' => true,
            'fields' => 'ids',
        ), $query_args))->posts;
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
    private function languages() {
        if ($this->languages === null) {
            $this->languages = new AISEO_Multilingual();
        }
        return $this->languages;
    }

    private function alternate_xml($links) {
        $xml = '';
        foreach ($links as $link) {
            $xml .= '<xhtml:link rel="alternate" hreflang="' . esc_attr($link['hreflang']) . '" href="' . esc_url($link['href']) . '" />';
        }
        return $xml;
    }

    private function sitemap_url_entry($loc, $lastmod, $alternates = array()) {
        $xml = "\t<url>\n\t\t<loc>" . esc_url($loc) . "</loc>\n";
        if ($lastmod !== '') {
            $xml .= "\t\t<lastmod>" . esc_html($lastmod) . "</lastmod>\n";
        }
        return $xml . $this->alternate_xml($alternates) . "\t</url>\n";
    }

    /** Shared XML declaration and browser stylesheet for every sitemap. */
    private function xml_prolog() {
        return '<?xml version="1.0" encoding="UTF-8"?>' . "\n"
            . '<?xml-stylesheet type="text/css" href="' . esc_url(AISEO_PLUGIN_URL . 'assets/sitemap.css') . '"?>' . "\n";
    }

    private function urlset_open() {
        $xml = $this->xml_prolog();
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml">' . "\n";
        return $xml;
    }

    /** Set HTTP status before the first XML byte reaches the client. */
    private function send_sitemap_headers($found) {
        status_header($found ? 200 : 404);
        header('Content-Type: application/xml; charset=utf-8');
        header('X-Robots-Tag: noindex, follow');
    }

    private function send_sitemap_xml($xml, $require_entries = false) {
        $this->send_sitemap_headers(!$require_entries || strpos($xml, '<url>') !== false);
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Escaped XML output with XML content type.
        echo $xml;
    }

    private function send_media_sitemap_xml($namespace, $entries, $require_entries) {
        $this->send_sitemap_headers(!$require_entries || $entries->valid());
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- The stylesheet URL is escaped in xml_prolog().
        echo $this->xml_prolog();
        // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Namespace is a fixed declaration from the media sitemap renderer.
        echo '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" ' . $namespace . ">\n";
        for (; $entries->valid(); $entries->next()) {
            // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- Each entry's text and URLs are escaped for XML.
            echo $entries->current();
        }
        echo '</urlset>';
    }

    /**
     * Output sitemap for a specific post type.
     *
     * @param string $post_type Post type.
     * @param int    $page Page number.
     * @param bool   $require_entries Return 404 for an empty public child map.
     */
    private function output_sitemap($post_type, $page = 1, $require_entries = false) {
        $cache_key = $this->cache_key('posts_' . $post_type, $page);
        $generation = get_option('aiseo_sitemap_generation', 'v2');
        $xml = $this->cached_xml($cache_key, $generation);
        if ($xml === false) {
            $xml = $this->generate_sitemap($post_type, $page);
            if (strpos($xml, '<url>') !== false) {
                $this->cache_xml($cache_key, $xml, $generation);
            }
        }
        $this->send_sitemap_xml($xml, $require_entries);
    }

    /**
     * Generate sitemap XML for post type
     *
     * @param string $post_type Post type
     * @return string Sitemap XML
     */
    public function generate_sitemap($post_type, $page = 1) {
        $xml = $this->xml_prolog();
        $xml .= '<urlset xmlns="http://www.sitemaps.org/schemas/sitemap/0.9" xmlns:xhtml="http://www.w3.org/1999/xhtml"';
        $xml .= ' xmlns:image="http://www.google.com/schemas/sitemap-image/1.1">' . "\n";
        
        // Get posts
        $enabled = in_array($post_type, $this->get_enabled_post_types(), true);
        $post_args = $enabled ? array_merge($this->post_args($post_type), AISEO_Multilingual::sitemap_language_args()) : array();
        $posts = $enabled ? $this->query_xml_posts(array_merge($post_args, array('paged' => max(1, (int) $page))))->posts : array();
        $this->prime_post_routes($posts);
        
        if ($enabled && has_filter('aiseo_sitemap_post_type_urls')) {
            $indexed = array();
            foreach ($posts as $post) {
                $url = $this->post_sitemap_url($post);
                if ($url !== '' && !$this->post_is_noindex($post->ID)) {
                    $indexed[$url] = $post;
                }
            }
            $urls = apply_filters('aiseo_sitemap_post_type_urls', array_keys($indexed), $post_type, (int) $page);
            $urls = is_array($urls) ? array_filter($urls, array('AISEO_Meta', 'is_site_url')) : array_keys($indexed);
            $additional = array_diff($urls, array_keys($indexed));
            $this->redirect_manager()->prime_sitemap_redirects($additional);
            foreach (array_slice(array_unique($urls), 0, self::URLS_PER_PAGE) as $url) {
                if (isset($indexed[$url])) {
                    $xml .= $this->generate_url_entry($indexed[$url], $url);
                } elseif ($this->is_sitemap_destination($url)) {
                    $xml .= $this->sitemap_url_entry($url, '');
                }
            }
        } else {
            $locations = $groups = array();
            foreach ($posts as $post) {
                $url = $this->post_sitemap_url($post);
                if ($url !== '' && !$this->post_is_noindex($post->ID)) {
                    $locations[$post->ID] = $url;
                }
            }
            if ($locations && $this->languages()->supports_xml_alternates()) {
                $groups = $this->post_translation_groups($locations, $post_args, $posts);
            }
            foreach ($posts as $post) {
                if (isset($locations[$post->ID])) {
                    $xml .= $this->generate_url_entry($post, $locations[$post->ID], $groups[$post->ID] ?? array());
                }
            }
        }
        
        $xml .= '</urlset>';
        
        return $xml;
    }

    /** Check off-page siblings in batches using the same query and eligibility rules as their own sitemap row. */
    private function post_translation_groups($locations, $post_args, $posts) {
        $groups = array();
        $missing_ids = array();
        foreach ($locations as $id => $url) {
            $group = $this->languages()->get_post_translations($id);
            if (count($group) > 1) {
                $groups[$id] = $group;
                foreach ($group as $translation) {
                    $missing_ids[$translation['post_id']] = true;
                }
            }
        }
        if (!$groups) {
            return array();
        }
        $missing_ids = array_diff(array_keys($missing_ids), wp_list_pluck($posts, 'ID'), $post_args['post__not_in'] ?? array());
        foreach (array_chunk($missing_ids, self::URLS_PER_PAGE) as $ids) {
            $siblings = $this->query_xml_posts(array_merge($post_args, array('post__in' => $ids)))->posts;
            $this->prime_post_routes($siblings);
            foreach ($siblings as $sibling) {
                $url = $this->post_sitemap_url($sibling);
                if ($url !== '' && !$this->post_is_noindex($sibling->ID)) {
                    $locations[$sibling->ID] = $url;
                }
            }
        }
        foreach ($groups as $id => $group) {
            $groups[$id] = $this->languages()->sitemap_alternates($group, $locations, 'post_id', $locations[$id]);
        }
        return $groups;
    }
    
    /** Resolve a public post's sitemap location using the same redirect priority as the frontend. */
    public function post_sitemap_url($post, $xml = true) {
        $permalink = get_permalink($post);
        if (!AISEO_Meta::is_site_url($permalink) || $this->page_is_shadowed($post, $permalink)) {
            return '';
        }
        if (!AISEO_Migration_Standby::active()) {
            $editor = AISEO_Redirects::resolve_post_redirect($post->ID, $permalink);
            $editor_applies = $editor && ($editor['status'] === 410 || wp_validate_redirect($editor['target'], '') !== '');
            $permanent = $editor_applies
                ? in_array($editor['status'], array(301, 308, 410), true)
                : $this->redirect_manager()->permanent_sitemap_redirect($permalink);
            if ($permanent) {
                return '';
            }
        }
        if ($xml) {
            return $this->sitemap_entry_url($permalink, AISEO_Meta::saved_canonical_url($post->ID), $post);
        }
        $url = AISEO_Meta::local_canonical_url($post);
        return $url === $permalink || $this->is_sitemap_destination($url) ? $url : '';
    }

    private function page_is_shadowed($post, $permalink) {
        if ($post->post_type !== 'page') {
            return false;
        }
        if ($this->archive_route_urls === null) {
            $this->archive_route_urls = array();
            foreach (get_post_types(array('public' => true, '_builtin' => false), 'objects') as $type) {
                if ($type->has_archive && is_post_type_viewable($type)) {
                    $archive = get_post_type_archive_link($type->name);
                    if (is_string($archive) && AISEO_Meta::is_site_url($archive)) {
                        $key = self::archive_route_key($archive);
                        $this->archive_route_urls[$key] = true;
                    }
                }
            }
        }
        return isset($this->archive_route_urls[self::archive_route_key($permalink)])
            && (int) url_to_postid($permalink) !== (int) $post->ID;
    }

    private static function archive_route_key($url) {
        return AISEO_Redirects::normalize_path($url) . '?' . (string) wp_parse_url($url, PHP_URL_QUERY);
    }

    public function is_sitemap_destination($url) {
        return AISEO_Meta::is_site_url($url) && !$this->redirect_manager()->permanent_sitemap_redirect($url);
    }

    private function redirect_manager() {
        if ($this->redirect_manager === null) {
            $this->redirect_manager = new AISEO_Redirects();
        }
        return $this->redirect_manager;
    }

    public function prime_post_routes($posts, $xml = true) {
        if (!$posts || !$this->redirect_manager()->has_sitemap_redirects()) {
            return;
        }
        $urls = array();
        foreach ($posts as $post) {
            $urls[] = get_permalink($post);
            if (!$xml) {
                $urls[] = AISEO_Meta::local_canonical_url($post);
            }
        }
        $this->redirect_manager()->prime_sitemap_redirects($urls);
    }

    public function prime_term_routes($terms, $xml = true) {
        if (!$terms || !$this->redirect_manager()->has_sitemap_redirects()) {
            return;
        }
        $urls = array();
        $tax_seo = new AISEO_Taxonomy_SEO();
        foreach ($terms as $term) {
            $urls[] = get_term_link($term);
            if (!$xml) {
                $urls[] = $tax_seo->get_term_meta($term->term_id, $term->taxonomy)['canonical'];
            }
        }
        $this->redirect_manager()->prime_sitemap_redirects($urls);
    }

    public function prime_author_routes($authors) {
        if (!$authors || !$this->redirect_manager()->has_sitemap_redirects()) {
            return;
        }
        $urls = array();
        foreach ($authors as $author) {
            $urls[] = AISEO_Meta::author_url($author->ID);
        }
        $this->redirect_manager()->prime_sitemap_redirects($urls);
    }

    /** Only the record that owns a URL can list it in XML. */
    private function sitemap_entry_url($url, $canonical, $context) {
        $url = is_string($url) ? esc_url_raw($url) : '';
        if (!AISEO_Meta::is_site_url($url)) {
            return '';
        }
        if (has_filter('aiseo_canonical')) {
            // Use the record's base URL. The main query belongs to the XML route.
            $canonical = AISEO_Meta::filter_public_canonical($canonical !== '' ? $canonical : $url, $context);
        }
        // Suppressing the HTML tag does not nominate a different URL.
        if ($canonical === '') {
            return $url;
        }
        if (!is_string($canonical)) {
            return '';
        }
        $canonical = esc_url_raw($canonical);
        return $this->url_identity($url) === $this->url_identity($canonical) ? $url : '';
    }

    /** Compare equivalent origins without collapsing distinct paths, queries or fragments. */
    private function url_identity($url) {
        $parts = wp_parse_url($url);
        if (empty($parts['scheme']) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
            return array();
        }
        $scheme = strtolower($parts['scheme']);
        return array($scheme, strtolower($parts['host']), $parts['port'] ?? ($scheme === 'https' ? 443 : 80),
            $parts['path'] ?? '/', $parts['query'] ?? null, $parts['fragment'] ?? null);
    }

    /**
     * Generate URL entry for post
     *
     * @param WP_Post $post Post object
     * @return string URL entry XML
     */
    private function generate_url_entry($post, $url, $alternates = array()) {
        $xml = "\t<url>\n";
        // Location
        $xml .= "\t\t<loc>" . esc_url($url) . "</loc>\n";
        
        $xml .= $this->alternate_xml($alternates);
        // Last modified
        $lastmod = get_post_modified_time('c', true, $post);
        if ($lastmod) {
            $xml .= "\t\t<lastmod>" . esc_html($lastmod) . "</lastmod>\n";
        }
        
        // Change frequency
        $changefreq = $this->get_changefreq($post);
        $xml .= "\t\t<changefreq>" . esc_html($changefreq) . "</changefreq>\n";
        
        // Priority
        $priority = $this->get_priority($post);
        $xml .= "\t\t<priority>" . esc_html($priority) . "</priority>\n";
        
        $xml .= $this->image_entries_xml($this->get_post_images($post));

        $xml .= "\t</url>\n";
        
        return $xml;
    }
    
    /**
     * Get posts for sitemap
     *
     * @param string $post_type Post type
     * @return array Posts
     */
    public function post_args($post_type) {
        $args = array(
            'post_type' => $post_type,
            'post_status' => 'publish',
            'posts_per_page' => self::URLS_PER_PAGE,
            'ignore_sticky_posts' => true,
            'orderby' => array('modified' => 'DESC', 'ID' => 'DESC'),
            'no_found_rows' => true,
            'has_password' => false,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
        );
        
        $exclude = array();
        foreach ((array) apply_filters('aiseo_sitemap_exclude_post_ids', array(), $post_type) as $id) {
            if ((is_int($id) || (is_string($id) && ctype_digit($id))) && (int) $id > 0) {
                $exclude[(int) $id] = true;
            }
        }
        if (in_array('page', (array) $post_type, true) && function_exists('wc_get_page_id')) {
            foreach (array('cart', 'checkout', 'myaccount') as $wc_page) {
                $page_id = wc_get_page_id($wc_page);
                if ($page_id > 0) {
                    $exclude[(int) $page_id] = true;
                }
            }
        }
        if (in_array('product', (array) $post_type, true) && taxonomy_exists('product_visibility')) {
            $visibility = array('exclude-from-catalog');
            if (!empty((new AISEO_Robots())->get_settings()['noindex_out_of_stock'])) {
                $visibility[] = 'outofstock';
            }
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_tax_query -- Cached WooCommerce product sitemap visibility filter.
            $args['tax_query'] = array(
                array(
                    'taxonomy' => 'product_visibility',
                    'field' => 'name',
                    'terms' => $visibility,
                    'operator' => 'NOT IN',
                ),
            );
        }
        
        if ($exclude) {
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- At most three WooCommerce utility page IDs.
            $args['post__not_in'] = array_keys($exclude);
        }
        return $args;
    }

    private function post_summary($post_type) {
        return $this->query_xml_posts(array_merge($this->post_args($post_type), AISEO_Multilingual::sitemap_language_args(), array(
            'posts_per_page' => 1, 'fields' => 'ids', 'no_found_rows' => false,
        )));
    }

    private function post_index_candidates($post_type, $limit) {
        $query = $this->query_xml_posts(array_merge($this->post_args($post_type), AISEO_Multilingual::sitemap_language_args(), array(
            'posts_per_page' => $limit,
        )));
        return array_slice($query->posts, 0, $limit);
    }

    private function is_index_post_eligible($post) {
        return !$this->post_is_noindex($post->ID) && $this->post_sitemap_url($post) !== '';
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
     * Get images from post
     *
     * @param WP_Post $post Post object
     * @return array Images
     */
    private function get_post_images($post) {
        if (get_post_meta($post->ID, '_aiseo_noimageindex', true)) {
            return array();
        }
        $images = array();
        $seen = array();
        $add = function ($url, $title, $caption) use (&$images, &$seen, $post) {
            if (count($images) >= self::IMAGES_PER_URL) {
                return;
            }
            $url = $this->absolute_image_url($url, $post);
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
            $add(wp_get_attachment_image_url($thumbnail_id, 'full'), get_the_title($thumbnail_id), $caption);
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
                    $add(wp_get_attachment_image_url($gallery_id, 'full'), get_the_title($gallery_id), $caption);
                }
            }
        }

        if (class_exists('WP_HTML_Tag_Processor')) {
            $tags = new WP_HTML_Tag_Processor($post->post_content);
            while (count($images) < self::IMAGES_PER_URL && $tags->next_tag('IMG')) {
                $add($tags->get_attribute('src'), '', $tags->get_attribute('alt'));
            }
        } else {
            foreach (wp_html_split($post->post_content) as $tag) {
                if (preg_match('/^<img\s+(.*)>$/is', $tag, $match)) {
                    $attrs = wp_kses_hair($match[1], wp_allowed_protocols());
                    $add(html_entity_decode($attrs['src']['value'] ?? '', ENT_QUOTES, 'UTF-8'), '',
                        html_entity_decode($attrs['alt']['value'] ?? '', ENT_QUOTES, 'UTF-8'));
                }
                if (count($images) >= self::IMAGES_PER_URL) {
                    break;
                }
            }
        }

        return $images;
    }

    /**
     * Accept only a normal image address, and make a root-relative one absolute.
     *
     * @param string $url Image address.
     * @return string
     */
    private function absolute_image_url($url, $post) {
        if (!is_string($url)) {
            return '';
        }
        $url = trim($url);
        if ($url === '' || in_array($url[0], array('#', '?'), true)) {
            return '';
        }
        if (!wp_parse_url($url, PHP_URL_SCHEME)) {
            $url = WP_Http::make_absolute_url($url, get_permalink($post));
        }
        return wp_parse_url($url, PHP_URL_HOST) ? esc_url_raw($url, array('http', 'https')) : '';
    }
    
    /**
     * Get enabled post types for sitemap
     *
     * @return array Post types
     */
    public function get_enabled_post_types() {
        return array_values(array_filter($this->configured_post_types(), static function ($type) {
            return !AISEO_Robots::singular_type_is_noindex($type);
        }));
    }

    private function configured_post_types() {
        $public_types = get_post_types(array('public' => true), 'names');
        unset($public_types['attachment']);
        $public_types = array_filter($public_types, 'is_post_type_viewable');
        $saved = get_option('aiseo_sitemap_post_types', null);
        if (!is_array($saved)) {
            $saved = $public_types;
        }
        $enabled = array_values(array_intersect($saved, $public_types));
        $filtered = apply_filters('aiseo_sitemap_post_types', $enabled);
        if (is_array($filtered)) {
            $enabled = array_intersect(array_filter($filtered, 'is_string'), $public_types);
        }
        return array_values($enabled);
    }

    /**
     * Public post types that have at least one published item.
     *
     * @return array
     */
    public function get_populated_post_types() {
        $cached = get_transient('aiseo_sitemap_populated_types');
        if (is_array($cached)) {
            return $cached;
        }
        $types = array();
        foreach ($this->get_enabled_post_types() as $post_type) {
            if ($this->latest_modified_gmt(array('post_type' => $post_type))) {
                $types[] = $post_type;
            }
        }
        set_transient('aiseo_sitemap_populated_types', $types, 15 * MINUTE_IN_SECONDS);
        return $types;
    }
    
    /**
     * Clear sitemap cache
     */
    public function clear_cache() {
        if (class_exists('AISEO_Core') && AISEO_Core::defer_migration_sitemap_flush()) {
            return;
        }
        update_option('aiseo_sitemap_generation', wp_generate_uuid4(), false);
        delete_transient('aiseo_sitemap_populated_types');
    }

    public function clear_archive_cache($option) {
        if (strpos($option, 'aiseo_archive_') === 0) {
            $this->clear_cache();
        }
    }

    public function clear_meta_cache($meta_id, $object_id, $key) {
        if (strpos($key, '_aiseo_') === 0 || strpos($key, 'aiseo_author_') === 0 || in_array($key, array('_thumbnail_id', '_stock_status', '_product_image_gallery', '_wp_attachment_image_alt', '_wp_attachment_metadata'), true)) {
            $this->clear_cache();
        }
    }

    private function cached_xml($key, $generation) {
        // A site's callback may change without a corresponding WordPress data update.
        if (has_filter('aiseo_canonical')) {
            return false;
        }
        $record = get_transient($key);
        return is_array($record) && ($record['generation'] ?? null) === $generation ? $record['xml'] : false;
    }

    private function cache_xml($key, $xml, $generation, $duration = self::CACHE_DURATION) {
        if (!has_filter('aiseo_canonical')) {
            set_transient($key, array('generation' => $generation, 'xml' => $xml), $duration);
        }
    }

    private function cache_key($section, $page) {
        return self::CACHE_KEY . '_' . md5(home_url('/') . get_locale()) . '_' . $section . '_' . $page;
    }

    /**
     * Prevent trailing slash redirect for sitemap URLs
     *
     * @param string $redirect_url The redirect URL
     * @param string $requested_url The requested URL
     * @return string|false Modified redirect URL or false to prevent redirect
     */
    public function prevent_sitemap_redirect($redirect_url, $requested_url) {
        if ($this->sitemap_var_from_url($requested_url) !== '' && $this->is_enabled()) {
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
        if ($public && $this->is_enabled()) {
            $url = home_url('/sitemap_index.xml');
            $directive = '~^[ \t]*(?i:sitemap)[ \t]*:[ \t]*' . preg_quote($url, '~') . '[ \t]*(?:#[^\r\n]*)?\r?$~m';
            if (preg_match($directive, $output)) {
                return $output;
            }
            $output .= "\n# AISEO Sitemap\n";
            // Use the existing address for migration compatibility.
            $output .= "Sitemap: " . $url . "\n";
            $output .= "# Also available at:\n";
            $output .= "# " . home_url('/sitemap.xml') . "\n";
            $output .= "# " . home_url('/wp-sitemap.xml') . "\n";
        }
        
        return $output;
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
            $count = (int) $this->post_summary($post_type)->found_posts;
            
            $stats['post_types'][$post_type] = $count;
            $stats['total_urls'] += $count;
        }
        
        // Check if cached
        $cached = $post_types ? $this->cached_xml($this->cache_key('posts_' . $post_types[0], 1), get_option('aiseo_sitemap_generation', 'v2')) : false;
        
        if ($cached !== false) {
            $stats['last_generated'] = 'Cached';
        } else {
            $stats['last_generated'] = 'Not cached';
        }
        
        return $stats;
    }
}

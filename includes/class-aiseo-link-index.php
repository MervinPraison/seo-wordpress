<?php
/** Shared incoming content links. One row per source and destination. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class AISEO_Link_Index {
    const STATE = 'aiseo_link_index';
    const HOOK = 'aiseo_index_link_batch';

    public static function init() {
        add_action('save_post', array(__CLASS__, 'changed'), 100, 2);
        add_action('deleted_post', array(__CLASS__, 'changed'), 10, 1);
        add_action(self::HOOK, array(__CLASS__, 'advance'));
        foreach (array('permalink_structure', 'home', 'page_on_front', 'show_on_front', 'category_base') as $name) {
            add_action('update_option_' . $name, array(__CLASS__, 'reset'), 10, 0);
        }
    }

    public static function types() {
        return array_values(array_diff(get_post_types(array('public' => true), 'names'), array('attachment')));
    }

    public static function eligible($post) {
        return $post instanceof WP_Post && $post->post_status === 'publish' && $post->post_password === ''
            && in_array($post->post_type, self::types(), true);
    }

    public static function install() {
        global $wpdb;
        if (get_option('aiseo_link_tables') === '1') {
            return true;
        }
        require_once ABSPATH . 'wp-admin/includes/upgrade.php';
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        $charset = $wpdb->get_charset_collate();
        dbDelta("CREATE TABLE {$wpdb->prefix}aiseo_link_edges (
            source_id bigint(20) unsigned NOT NULL,
            target_hash char(32) NOT NULL,
            target_url text NOT NULL,
            PRIMARY KEY  (source_id,target_hash),
            KEY incoming (target_hash,source_id)
        ) $charset;");
        dbDelta("CREATE TABLE {$wpdb->prefix}aiseo_crawl_urls (
            id bigint(20) unsigned NOT NULL AUTO_INCREMENT,
            url_hash char(32) NOT NULL,
            url text NOT NULL,
            post_id bigint(20) unsigned NOT NULL DEFAULT 0,
            kind varchar(20) NOT NULL DEFAULT 'link',
            listed tinyint NOT NULL DEFAULT 0,
            state varchar(20) NOT NULL DEFAULT 'pending',
            status smallint NOT NULL DEFAULT 0,
            template varchar(150) NOT NULL DEFAULT '',
            title_hash char(32) NOT NULL DEFAULT '',
            detail text NOT NULL,
            PRIMARY KEY  (id),
            UNIQUE KEY address (url_hash),
            KEY queue (state,kind,id),
            KEY posts (post_id),
            KEY titles (title_hash)
        ) $charset;");
        foreach (array('aiseo_link_edges', 'aiseo_crawl_urls') as $name) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($wpdb->prefix . $name))) !== $wpdb->prefix . $name) {
                return false;
            }
        }
        update_option('aiseo_link_tables', '1', false);
        return true;
    }

    /** Fragments are not separate pages. Preserve routing parameters on plain permalinks. */
    public static function resolve($href, $base) {
        $href = trim(explode('#', html_entity_decode((string) $href, ENT_QUOTES | ENT_HTML5, 'UTF-8'), 2)[0]);
        if ($href === '' || strlen($href) > 2048 || preg_match('/[\\\\\x00-\x1f]/', $href)) {
            return '';
        }
        $url = WP_Http::make_absolute_url($href, $base);
        if (!AISEO_Meta::is_site_url($url)) {
            return '';
        }
        $parts = wp_parse_url($url);
        $path = $parts['path'] ?? '/';
        $segments = array();
        foreach (explode('/', $path) as $part) {
            $decoded = rawurldecode($part);
            if ($decoded === '..') {
                array_pop($segments);
            } elseif ($part !== '' && $decoded !== '.') {
                $segments[] = $part;
            }
        }
        $path = '/' . implode('/', $segments);
        if (substr($parts['path'] ?? '', -1) === '/' && $path !== '/') {
            $path .= '/';
        }
        $root = wp_parse_url(home_url('/'));
        $url = $root['scheme'] . '://' . $root['host'] . (isset($root['port']) ? ':' . $root['port'] : '') . $path;
        if (!AISEO_Meta::is_site_url($url)) {
            return '';
        }
        if (!empty($parts['query'])) {
            wp_parse_str($parts['query'], $params);
            $route = array_intersect_key($params, array_flip(array('p','page_id','attachment_id','post_type','name','pagename','cat','tag','product')));
            $route = array_filter($route, 'is_string');
            ksort($route);
            if ($route) {
                $url .= '?' . http_build_query($route);
            }
        }
        return $url;
    }

    public static function key($url) {
        $parts = explode('?', $url, 2);
        return md5(untrailingslashit($parts[0]) . (isset($parts[1]) ? '?' . $parts[1] : ''));
    }

    /** Read link attributes without rendering blocks or executing shortcodes. */
    private static function anchors($content) {
        $html = (string) preg_replace('~<!--.*?-->|<(script|style|textarea|pre|code)\b[^>]*>.*?</\1\s*>~is', '', (string) $content);
        if (class_exists('WP_HTML_Tag_Processor')) {
            $tags = new WP_HTML_Tag_Processor($html);
            while ($tags->next_tag('A')) {
                $href = $tags->get_attribute('href');
                if (is_string($href)) {
                    yield array($href, (string) $tags->get_attribute('rel'));
                }
            }
        } else {
            foreach (wp_html_split($html) as $token) {
                if (preg_match('~^<a\s+(.+)>$~is', $token, $match)) {
                    $attrs = wp_kses_hair($match[1], wp_allowed_protocols());
                    // Read the original href so a disallowed scheme cannot become a relative link.
                    if (isset($attrs['href']) && preg_match('~(?:^|\s)href\s*=\s*(?:"([^"]*)"|\x27([^\x27]*)\x27|([^\s>]+))~i', $match[1], $m)) {
                        yield array(html_entity_decode(end($m), ENT_QUOTES | ENT_HTML5, 'UTF-8'), $attrs['rel']['value'] ?? '');
                    }
                }
            }
        }
        if (stripos($html, '[et_pb_') !== false && preg_match_all('/(?<!\[)\[et_pb_[a-z0-9_]+\s+([^\]]+)\]/i', $html, $modules)) {
            foreach ($modules[1] as $attributes) {
                $args = shortcode_parse_atts($attributes);
                foreach (array('button_url', 'link_url') as $key) {
                    if (isset($args[$key]) && is_string($args[$key])) {
                        yield array($args[$key], $args['button_rel'] ?? '');
                    }
                }
            }
        }
    }

    /** Share one parse across the editor's internal, external and relationship checks. */
    public static function analysis_counts($content) {
        static $previous = null;
        static $counts = array();
        $home = home_url('/');
        $fingerprint = hash('sha256', $home . "\n" . (string) $content);
        if ($previous === $fingerprint) {
            return $counts;
        }
        $internal = $external = $followed = array();
        foreach (self::anchors($content) as list($href, $rel)) {
            $href = trim(explode('#', $href, 2)[0]);
            if ($href === '' || preg_match('~[\x00-\x1f\\\\]~', $href)
                || (preg_match('~^[a-z][a-z0-9+.-]*:~i', $href) && !preg_match('~^https?://~i', $href))) {
                continue;
            }
            $url = WP_Http::make_absolute_url($href, $home);
            $parts = wp_parse_url($url);
            if (empty($parts['host']) || isset($parts['user']) || isset($parts['pass'])) {
                continue;
            }
            if (AISEO_Meta::is_site_url($url)) {
                $internal[$url] = true;
            } else {
                $external[$url] = true;
                if (!preg_match('/(?:^|\s)(?:nofollow|sponsored|ugc)(?:\s|$)/i', $rel)) {
                    $followed[$url] = true;
                }
            }
        }
        $previous = $fingerprint;
        $counts = array('internal' => count($internal), 'external' => count($external), 'followed' => count($followed));
        return $counts;
    }

    public static function links($content, $base) {
        $links = array();
        foreach (self::anchors($content) as list($href)) {
            $url = self::resolve($href, $base);
            if ($url !== '') {
                $links[self::key($url)] = $url;
            }
        }
        return $links;
    }

    private static function invalidate() {
        delete_transient('aiseo_orphan_posts');
        update_option('aiseo_link_revision', wp_generate_uuid4(), false);
    }

    public static function reset() {
        delete_option(self::STATE);
        self::invalidate();
    }

    public static function changed($id, $post = null) {
        if (!get_option(self::STATE) || wp_is_post_revision($id)) {
            return;
        }
        if (!self::store($id, $post)) {
            self::reset();
            return;
        }
        self::invalidate();
    }

    private static function store($id, $post) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        if (false === $wpdb->delete($wpdb->prefix . 'aiseo_link_edges', array('source_id' => $id), array('%d'))) {
            return false;
        }
        if (!self::eligible($post) || (stripos($post->post_content, 'href') === false && stripos($post->post_content, '[et_pb_') === false)) {
            return true;
        }
        foreach (self::links($post->post_content, get_permalink($post)) as $hash => $url) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
            if (!$wpdb->replace($wpdb->prefix . 'aiseo_link_edges', array('source_id' => $id, 'target_hash' => $hash, 'target_url' => $url))) {
                return false;
            }
        }
        return true;
    }

    /** Incremental keyset scan. Never call missing evidence an orphan while a batch is pending. */
    public static function advance() {
        global $wpdb;
        $state = get_option(self::STATE, array());
        if (!empty($state['complete']) && $state['types'] === self::types()) {
            return true;
        }
        if (!(wp_doing_cron() || ((is_admin() || (defined('REST_REQUEST') && REST_REQUEST)) && current_user_can('edit_posts')) || (defined('WP_CLI') && WP_CLI))) {
            return false;
        }
        if (!self::install()) {
            return false;
        }
        if (!$state || $state['types'] !== self::types()) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
            if (false === $wpdb->query("DELETE FROM {$wpdb->prefix}aiseo_link_edges")) {
                return false;
            }
            $state = array('cursor' => 0, 'complete' => false, 'types' => self::types());
            update_option(self::STATE, $state, false);
        }
        $batch = max(10, min(1000, (int) apply_filters('aiseo_orphan_scan_limit', 250)));
        $types = implode(',', array_fill(0, count($state['types']), '%s'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom index and queue state must reflect the latest committed data.
        $ids = $wpdb->get_col($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only fixed placeholders are joined. All values are bound separately.
            "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_type IN ($types) AND post_status = 'publish' AND post_password = '' ORDER BY ID LIMIT %d",
            array_merge(array($state['cursor']), $state['types'], array($batch + 1))
        ));
        if ($wpdb->last_error) {
            return false;
        }
        foreach (array_slice($ids, 0, $batch) as $id) {
            if (!self::store($id, get_post($id))) {
                return false;
            }
            $state['cursor'] = (int) $id;
        }
        $state['complete'] = count($ids) <= $batch;
        update_option(self::STATE, $state, false);
        if (!$state['complete'] && !wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time() + 10, self::HOOK);
        }
        self::invalidate();
        return $state['complete'];
    }

    /** Also recognize exact, unconditional local redirects without firing redirects or counting hits. */
    private static function aliases($url) {
        global $wpdb;
        $keys = array(self::key($url));
        $paths = array($url);
        for ($i = 0; $i < 5 && $paths; ++$i) {
            $next = array();
            $values = array();
            foreach ($paths as $path) {
                foreach (array($path, wp_make_link_relative($path)) as $variant) {
                    $values[] = untrailingslashit($variant);
                    $values[] = trailingslashit($variant);
                }
            }
            $marks = implode(',', array_fill(0, count($values), '%s'));
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom index and queue state must reflect the latest committed data.
            $rows = $wpdb->get_col($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only fixed placeholders are joined. All values are bound separately.
                "SELECT source_url FROM {$wpdb->prefix}aiseo_redirects WHERE is_regex = 0 AND redirect_type <> 410 AND (source_match IS NULL OR source_match = '') AND target_url IN ($marks)", $values
            ));
            foreach ($rows as $source) {
                $alias = self::resolve($source, home_url('/'));
                if ($alias && !in_array(self::key($alias), $keys, true)) {
                    $keys[] = self::key($alias);
                    $next[] = $alias;
                }
            }
            $paths = $next;
        }
        return $keys;
    }

    public static function incoming($id, $complete) {
        global $wpdb;
        $empty = array('complete' => false, 'is_orphan' => null, 'incoming_count' => 0, 'sources' => array());
        $post = get_post($id);
        if (!self::eligible($post) || !get_option(self::STATE)) {
            return $empty;
        }
        $url = self::resolve(get_permalink($post), home_url('/'));
        if (!$url) {
            return $empty;
        }
        $keys = self::aliases($url);
        $keys[] = self::key(home_url('/?p=' . $id));
        if ($post->post_type === 'page') {
            $keys[] = self::key(home_url('/?page_id=' . $id));
        }
        $marks = implode(',', array_fill(0, count($keys), '%s'));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Custom index and queue state must reflect the latest committed data.
        $sources = $wpdb->get_col($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only fixed placeholders are joined. All values are bound separately.
            "SELECT DISTINCT source_id FROM {$wpdb->prefix}aiseo_link_edges WHERE source_id <> %d AND target_hash IN ($marks) ORDER BY source_id",
            array_merge(array($id), $keys)
        ));
        if ($wpdb->last_error) {
            return $empty;
        }
        return array('complete' => $complete, 'is_orphan' => $sources ? false : ($complete ? true : null),
            'incoming_count' => count($sources), 'sources' => array_map('intval', $sources));
    }
}

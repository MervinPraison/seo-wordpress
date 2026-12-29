<?php
/** Resumable, same-site inspection. Each completed request checkpoints its own row. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class AISEO_Link_Crawl {
    const STATE = 'aiseo_link_crawl';
    const HOOK = 'aiseo_run_link_crawl';
    const LOCK = 'aiseo_link_crawl_lock';
    const MAX_BODY = 2097152;

    public static function meta_changed($meta_id, $post_id, $key) {
        if (strpos($key, '_aiseo_') === 0 && !in_array($key, array('_aiseo_unified_report','_aiseo_unified_score','_aiseo_last_analyzed','_aiseo_report_history','_aiseo_last_link_edit','_aiseo_next_action','_aiseo_edit_history'), true)) {
            self::invalidate($post_id);
        }
    }

    public static function invalidate($post_id) {
        global $wpdb;
        if (!get_option(self::STATE) || wp_is_post_revision($post_id)) {
            return;
        }
        $post = get_post($post_id);
        if (!AISEO_Link_Index::eligible($post)) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
            $wpdb->delete($wpdb->prefix . 'aiseo_crawl_urls', array('post_id' => $post_id));
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        $wpdb->update($wpdb->prefix . 'aiseo_crawl_urls', array(
            'state' => 'unknown', 'status' => 0, 'title_hash' => '',
            'detail' => wp_json_encode(array('issues' => array(__('Page changed. Recheck its public output.', 'seo-wordpress')), 'status' => 0)),
        ), array('post_id' => $post_id));
    }

    private static function settings_version() {
        $options = array('blogname','blogdescription','blog_public','home','page_on_front','show_on_front','permalink_structure',
            'stylesheet','template','aiseo_robots_settings','aiseo_title_templates','aiseo_enable_schema','aiseo_enable_schema_aggregation',
            'aiseo_organization_details','aiseo_organization_sameas','aiseo_site_represents','aiseo_schema_person_id','aiseo_enable_sitemap','aiseo_sitemap_post_types');
        return md5(wp_json_encode(array_map('get_option', $options)));
    }

    private static function schedule() {
        if (!wp_next_scheduled(self::HOOK)) {
            wp_schedule_single_event(time() + 10, self::HOOK);
        }
    }

    public static function control($task) {
        global $wpdb;
        $state = get_option(self::STATE, array());
        if (get_option(self::LOCK, 0) > time()) {
            return new WP_Error('busy', __('A batch is finishing. Try again shortly.', 'seo-wordpress'));
        }
        if ($task === 'start') {
            if (!AISEO_Link_Index::install() || !class_exists('DOMDocument') || !AISEO_Helpers::is_public_http_url(home_url('/'))) {
                return new WP_Error('disabled', __('The crawler requires a public site URL, PHP DOM and writable database tables.', 'seo-wordpress'));
            }
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
            if (false === $wpdb->query("DELETE FROM {$wpdb->prefix}aiseo_crawl_urls")) {
                return new WP_Error('storage', __('Could not reset the scan.', 'seo-wordpress'));
            }
            $state = array('cursor' => 0, 'phase' => 'seed', 'started' => time(), 'sitemap' => (new AISEO_Sitemap())->is_enabled(),
                'sitemap_ok' => true, 'config' => self::settings_version(), 'paused' => false);
            if ($state['sitemap']) {
                self::enqueue(home_url('/sitemap_index.xml'), 'map');
            }
            self::enqueue(home_url('/'), 'home');
            foreach ((new AISEO_Backlink())->get_backlinks() as $link) {
                self::enqueue($link['target_url'], 'backlink');
            }
        } elseif (!$state) {
            return new WP_Error('empty', __('Start a scan first.', 'seo-wordpress'));
        } elseif ($task === 'retry') {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
            $wpdb->query("UPDATE {$wpdb->prefix}aiseo_crawl_urls SET state='pending' WHERE state IN ('issue','unknown','duplicate')");
            if ($state['phase'] === 'done') {
                $state['phase'] = 'fetch';
            }
            $state['paused'] = false;
        } else {
            $state['paused'] = $task === 'pause';
        }
        update_option(self::STATE, $state, false);
        if ($state['paused']) {
            wp_clear_scheduled_hook(self::HOOK);
        } elseif ($state['phase'] !== 'done') {
            self::schedule();
        }
        return true;
    }

    private static function safe($url) {
        $path = rawurldecode((string) wp_parse_url($url, PHP_URL_PATH));
        return AISEO_Meta::is_site_url($url) && !preg_match('~(?:^|/)(?:wp-(?:admin|login\.php|json|cron\.php|content|includes)|xmlrpc\.php|\.\.?)(/|$)|\.(?:png|jpe?g|css|js|webp|zip|pdf|svg|gif|mp[34]|mov|gz|woff2?)$~i', $path)
            && !preg_match('~[\\\\\x00-\x1f]~', $path);
    }

    private static function enqueue($url, $kind, $post_id = 0, $listed = false) {
        global $wpdb;
        $url = AISEO_Link_Index::resolve($url, home_url('/'));
        if (!$url || !self::safe($url)) {
            return;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        $wpdb->query($wpdb->prepare(
            "INSERT INTO {$wpdb->prefix}aiseo_crawl_urls (url_hash,url,post_id,kind,listed,detail) VALUES (%s,%s,%d,%s,%d,'')
             ON DUPLICATE KEY UPDATE listed=GREATEST(listed,VALUES(listed)), kind=IF(VALUES(post_id)>0,VALUES(kind),kind),
             post_id=GREATEST(post_id,VALUES(post_id))",
            AISEO_Link_Index::key($url), $url, $post_id, $kind, (int) $listed
        ));
    }

    public static function tick() {
        global $wpdb;
        $state = get_option(self::STATE);
        if (!$state || $state['paused'] || $state['phase'] === 'done') {
            return;
        }
        if (!wp_doing_cron() && !(defined('WP_CLI') && WP_CLI)) {
            return;
        }
        if (get_option(self::LOCK, 0) < time()) {
            delete_option(self::LOCK);
        }
        if (!add_option(self::LOCK, time() + 120, '', 'no')) {
            self::schedule();
            return;
        }
        try {
            self::schedule();
            if ($state['phase'] === 'seed') {
                $types = AISEO_Link_Index::types();
                $marks = implode(',', array_fill(0, count($types), '%s'));
                // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
                $ids = $wpdb->get_col($wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only fixed placeholders are joined. All values are bound separately.
                    "SELECT ID FROM {$wpdb->posts} WHERE ID > %d AND post_status='publish' AND post_password='' AND post_type IN ($marks) ORDER BY ID LIMIT 100",
                    array_merge(array($state['cursor']), $types)));
                if ($wpdb->last_error) {
                    return;
                }
                foreach ($ids as $id) {
                    $post = get_post($id);
                    if (AISEO_Link_Index::eligible($post) && is_post_type_viewable($post->post_type)) {
                        $base = get_permalink($post);
                        self::enqueue($base, 'post', $id);
                        foreach (AISEO_Link_Index::links($post->post_content, $base) as $url) {
                            self::enqueue($url, 'link');
                        }
                    }
                    $state['cursor'] = (int) $id;
                }
                if (count($ids) < 100) {
                    $state['phase'] = 'fetch';
                }
                AISEO_Link_Index::advance();
            } else {
                $start = microtime(true);
                for ($i = 0; $i < 4 && microtime(true) - $start < 10; ++$i) {
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
                    $row = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}aiseo_crawl_urls WHERE state='pending' AND kind='map' ORDER BY id LIMIT 1", ARRAY_A);
                    if (!$row && !$wpdb->last_error) {
                        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
                        $row = $wpdb->get_row("SELECT * FROM {$wpdb->prefix}aiseo_crawl_urls WHERE state='pending' ORDER BY id LIMIT 1", ARRAY_A);
                    }
                    if (!$row) {
                        if (!$wpdb->last_error) {
                            // Keep duplicate groups separate from checks on the individual page.
                            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
                            $wpdb->query("UPDATE {$wpdb->prefix}aiseo_crawl_urls AS a
                                INNER JOIN {$wpdb->prefix}aiseo_crawl_urls AS b ON a.title_hash=b.title_hash AND a.id<>b.id
                                SET a.state='duplicate' WHERE a.title_hash<>'' AND a.state='ok' AND a.post_id>0 AND b.post_id>0");
                            $state['phase'] = 'done';
                            $state['finished'] = time();
                            wp_clear_scheduled_hook(self::HOOK);
                        }
                        break;
                    }
                    $result = self::inspect($row, $state);
                    if ($row['kind'] === 'map' && $result['issues']) {
                        $state['sitemap_ok'] = false;
                    }
                    $status = $result['status'];
                    $unknown = !$status || $status === 429 || $status >= 500 || in_array($status, array(401,403), true);
                    // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
                    $wpdb->update($wpdb->prefix . 'aiseo_crawl_urls', array(
                        'status' => $status, 'state' => $unknown ? 'unknown' : ($result['issues'] ? 'issue' : 'ok'),
                        'template' => $result['template'], 'detail' => wp_json_encode($result),
                        'title_hash' => $result['title'] ? md5(strtolower($result['title'])) : '',
                    ), array('id' => $row['id']));
                    if ($status === 429 || $status >= 500) {
                        $state['paused'] = true;
                        break;
                    }
                }
            }
            update_option(self::STATE, $state, false);
        } finally {
            delete_option(self::LOCK);
        }
    }

    public static function inspect($row, $state) {
        $url = $row['url'];
        $id = (int) $row['post_id'];
        $out = array('url' => $url, 'status' => 0, 'checked_at' => time(), 'issues' => array(), 'title' => '', 'description' => '',
            'schema' => false, 'schema_valid' => false, 'canonical' => '', 'noindex' => false, 'verified' => false,
            'template' => $id ? get_post_type($id) . '/' . (get_page_template_slug($id) ?: 'default') : $row['kind']);
        if ($id && !AISEO_Link_Index::eligible(get_post($id))) {
            $out['issues'][] = __('Publication status changed. Start a fresh scan.', 'seo-wordpress');
            return $out;
        }
        $seen = array();
        while (true) {
            if (!self::safe($url) || !AISEO_Helpers::is_public_http_url($url)) {
                $out['issues'][] = __('Destination unavailable or outside this site', 'seo-wordpress');
                return $out;
            }
            if (isset($seen[$url]) || count($seen) >= 5) {
                $out['issues'][] = __('Redirect loop or excessive redirects', 'seo-wordpress');
                return $out;
            }
            $seen[$url] = true;
            $response = wp_safe_remote_get($url, array('timeout' => 4, 'redirection' => 0, 'limit_response_size' => self::MAX_BODY,
                'user-agent' => 'Praison SEO site check'));
            if (is_wp_error($response)) {
                $out['status'] = 0;
                $out['issues'][] = __('Request failed. Check the destination again.', 'seo-wordpress');
                return $out;
            }
            $out['status'] = (int) wp_remote_retrieve_response_code($response);
            if (!in_array($out['status'], array(301,302,303,307,308), true)) {
                break;
            }
            $url = AISEO_Link_Index::resolve(wp_remote_retrieve_header($response, 'location'), $url);
        }
        if (count($seen) > 1) {
            $out['redirects'] = array_keys($seen);
            $out['issues'][] = count($seen) > 2 ? __('Redirect chain', 'seo-wordpress') : __('Links to a redirect', 'seo-wordpress');
        }
        if ($out['status'] !== 200) {
            $out['issues'][] = sprintf(/* translators: %d: response code. */ __('HTTP %d', 'seo-wordpress'), $out['status']);
            return $out;
        }
        $body = wp_remote_retrieve_body($response);
        if (!$body || strlen($body) >= self::MAX_BODY) {
            $out['issues'][] = __('Empty or incomplete response', 'seo-wordpress');
            return $out;
        }
        $doc = new DOMDocument();
        $flags = LIBXML_NONET | LIBXML_NOERROR | LIBXML_NOWARNING;
        if ($row['kind'] === 'map') {
            if (stripos($body, '<!DOCTYPE') !== false || !$doc->loadXML($body, $flags)
                || !in_array($doc->documentElement->localName, array('sitemapindex','urlset'), true)) {
                $out['issues'][] = __('Sitemap could not be read', 'seo-wordpress');
                return $out;
            }
            $index = $doc->documentElement->localName === 'sitemapindex';
            $xpath = new DOMXPath($doc);
            foreach ($xpath->query('/*/*[local-name()="sitemap" or local-name()="url"]/*[local-name()="loc"]') as $loc) {
                self::enqueue($loc->textContent, $index ? 'map' : 'sitemap', 0, !$index);
            }
            return $out;
        }
        $type = wp_remote_retrieve_header($response, 'content-type');
        if (($type && stripos($type, 'html') === false) || !$doc->loadHTML('<?xml encoding="utf-8" ?>' . $body, $flags)) {
            $out['issues'][] = __('No readable HTML', 'seo-wordpress');
            return $out;
        }
        $out['verified'] = count($seen) === 1;
        $heads = $doc->getElementsByTagName('head');
        if (!$heads->length) {
            $out['verified'] = false;
            $out['issues'][] = __('Missing HTML head', 'seo-wordpress');
            return $out;
        }
        $head = $heads->item(0);
        $titles = $head->getElementsByTagName('title');
        $out['title'] = $titles->length ? trim($titles->item(0)->textContent) : '';
        $robots = self::header_indexing_directives($response);
        $descriptions = $canonicals = 0;
        foreach ($head->getElementsByTagName('meta') as $tag) {
            $name = strtolower($tag->getAttribute('name'));
            if ($name === 'description') {
                ++$descriptions;
                $out['description'] = trim($tag->getAttribute('content'));
            } elseif (in_array($name, array('robots','googlebot'), true)) {
                foreach (explode(',', strtolower($tag->getAttribute('content'))) as $directive) {
                    $robots[trim($directive)] = true;
                }
            }
        }
        $out['noindex'] = isset($robots['noindex']) || isset($robots['none']);
        foreach ($head->getElementsByTagName('link') as $tag) {
            if (strtolower($tag->getAttribute('rel')) === 'canonical') {
                ++$canonicals;
                $out['canonical'] = WP_Http::make_absolute_url($tag->getAttribute('href'), $url);
            }
        }
        foreach ($doc->getElementsByTagName('script') as $tag) {
            if (strtolower($tag->getAttribute('type')) === 'application/ld+json') {
                $data = json_decode($tag->textContent, true);
                $out['schema_valid'] = (!$out['schema'] || $out['schema_valid']) && is_array($data) && $data;
                $out['schema'] = true;
            }
        }
        if ($titles->length > 1 || $canonicals > 1 || $descriptions > 1) {
            $out['issues'][] = __('Duplicate title, canonical or description tags', 'seo-wordpress');
        }
        if ($out['schema'] && !$out['schema_valid']) {
            $out['issues'][] = __('Invalid JSON-LD', 'seo-wordpress');
        }
        if ($id && $out['verified']) {
            $post = get_post($id);
            $expected = AISEO_Meta::filter_public_canonical(AISEO_Meta::canonical_url_raw($post), $post);
            $excluded = AISEO_Meta::post_is_noindex($id) || !get_option('blog_public');
            if ($excluded !== $out['noindex'] || ($out['noindex'] && $row['listed'])
                || ($out['noindex'] && isset($robots['index']))) {
                $out['issues'][] = __('Review conflicting indexing directives', 'seo-wordpress');
            }
            if (!$excluded && !$out['title']) {
                $out['issues'][] = __('Missing title', 'seo-wordpress');
            }
            if (!$excluded && untrailingslashit($expected) !== untrailingslashit($out['canonical'])) {
                $out['issues'][] = __('Unexpected canonical', 'seo-wordpress');
            }
            if (!$row['listed'] && $state['sitemap'] && $state['sitemap_ok'] && !$excluded
                && !get_post_meta($id, '_aiseo_exclude_sitemap', true)) {
                $sitemap = new AISEO_Sitemap();
                if (in_array($post->post_type, $sitemap->get_enabled_post_types(), true)
                    && untrailingslashit($url) === untrailingslashit($sitemap->post_sitemap_url($post))) {
                    $out['issues'][] = __('Missing from the XML sitemap', 'seo-wordpress');
                }
            }
        }
        return $out;
    }

    /** Read generic and Googlebot directives, preserving scope across repeated HTTP fields. */
    private static function header_indexing_directives($response) {
        $lines = (array) wp_remote_retrieve_header($response, 'x-robots-tag');
        $parameterized = array('max-snippet', 'max-image-preview', 'max-video-preview', 'unavailable_after');
        $directives = array();
        foreach ($lines as $line) {
            $applies = true;
            foreach (explode(',', strtolower($line)) as $part) {
                $part = trim($part);
                if (preg_match('/^([a-z0-9_.-]+|\*)\s*:\s*(.*)$/D', $part, $scope)
                    && !in_array($scope[1], $parameterized, true)) {
                    $applies = $scope[1] === 'googlebot';
                    $part = trim($scope[2]);
                }
                if ($applies) {
                    $directives[$part] = true;
                }
            }
        }
        return $directives;
    }

    public static function result($post_id) {
        global $wpdb;
        $state = get_option(self::STATE);
        if (!$post_id || !$state || ($state['config'] ?? '') !== self::settings_version() || !AISEO_Link_Index::eligible(get_post($post_id))) {
            return null;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        $detail = $wpdb->get_var($wpdb->prepare("SELECT detail FROM {$wpdb->prefix}aiseo_crawl_urls WHERE post_id=%d AND state IN ('ok','issue','duplicate') LIMIT 1", $post_id));
        $out = json_decode((string) $detail, true);
        if (empty($out['verified']) || $out['checked_at'] < time() - DAY_IN_SECONDS || $out['checked_at'] < get_post_modified_time('U', true, $post_id)
            || $out['url'] !== get_permalink($post_id)) {
            return null;
        }
        return $out;
    }

    public static function counts() {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        return get_option(self::STATE) ? $wpdb->get_results("SELECT state, COUNT(*) AS total FROM {$wpdb->prefix}aiseo_crawl_urls GROUP BY state", OBJECT_K) : array();
    }

    public static function issues($limit = 20, $offset = 0, $id = 0) {
        global $wpdb;
        if (!get_option(self::STATE)) {
            return array();
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        $rows = $wpdb->get_results($wpdb->prepare("SELECT id,post_id,url,detail,template,state FROM {$wpdb->prefix}aiseo_crawl_urls
            WHERE state IN ('issue','unknown','duplicate') AND (%d=0 OR id=%d) ORDER BY (status IN (404,410)) DESC,template,id LIMIT %d OFFSET %d",
            $id, $id, $limit, $offset), ARRAY_A);
        return array_map(static function ($row) {
            $item = $row + (array) json_decode($row['detail'], true);
            if ($row['state'] === 'duplicate') {
                $item['issues'][] = __('Duplicate title on another published page', 'seo-wordpress');
            }
            return $item;
        }, $rows);
    }

    public static function sources($url) {
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        return $wpdb->get_col($wpdb->prepare("SELECT source_id FROM {$wpdb->prefix}aiseo_link_edges WHERE target_hash=%s ORDER BY source_id", AISEO_Link_Index::key($url)));
    }

    /** Approve only a previously observed missing local URL and a currently public replacement. */
    public static function redirect($from, $to) {
        global $wpdb;
        $invalid = new WP_Error('redirect', __('Recheck the missing URL and choose a published replacement.', 'seo-wordpress'));
        if (!current_user_can('aiseo_manage_redirects') || !get_option(self::STATE) || !self::safe($from)
            || !self::safe($to) || wp_parse_url($from, PHP_URL_QUERY) || url_to_postid($from) || !url_to_postid($to) || !AISEO_Agent_Discovery::is_post_publicly_exposable(get_post(url_to_postid($to)))) {
            return $invalid;
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Custom index and queue state must reflect the latest committed data.
        $known = $wpdb->get_var($wpdb->prepare("SELECT url FROM {$wpdb->prefix}aiseo_crawl_urls WHERE url_hash=%s AND status IN (404,410)", AISEO_Link_Index::key($from)));
        if (!$known || $known !== $from) {
            return $invalid;
        }
        $response = wp_safe_remote_get($from, array('timeout' => 4, 'redirection' => 0, 'limit_response_size' => 4096));
        if (!in_array(wp_remote_retrieve_response_code($response), array(404,410), true)) {
            return $invalid;
        }
        return (new AISEO_Redirects())->create_redirect($from, $to, '301');
    }
}

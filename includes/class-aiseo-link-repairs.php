<?php
/** Editorial link suggestions, safe undo and recovery of removed destinations. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class AISEO_Link_Repairs {
    const SLUG = 'aiseo-link-repairs';
    const UNDO = '_aiseo_last_link_edit';

    public static function init() {
        AISEO_Link_Index::init();
        foreach (array('added', 'updated', 'deleted') as $event) {
            add_action($event . '_post_meta', array('AISEO_Link_Crawl', 'meta_changed'), 10, 3);
        }
        add_action('save_post', array('AISEO_Link_Crawl', 'invalidate'), 110, 1);
        add_action('deleted_post', array('AISEO_Link_Crawl', 'invalidate'), 10, 1);
        add_action('admin_menu', array(__CLASS__, 'menu'), 30);
        add_action('admin_post_aiseo_link_repair', array(__CLASS__, 'handle'));
        add_action('aiseo_run_link_crawl', array('AISEO_Link_Crawl', 'tick'));
    }

    public static function menu() {
        add_submenu_page('aiseo', __('Link repairs', 'seo-wordpress'), __('Link repairs', 'seo-wordpress'),
            'edit_posts', self::SLUG, array(__CLASS__, 'page'));
    }

    public static function url($args = array()) {
        return add_query_arg(array_merge(array('page' => self::SLUG), $args), admin_url('admin.php'));
    }

    public static function dashboard_issues() {
        $issues = array();
        if (!current_user_can('aiseo_manage_settings')) {
            return $issues;
        }
        foreach (AISEO_Link_Crawl::issues(3) as $item) {
            $issues[] = array('url' => $item['url'], 'post_id' => (int) $item['post_id'],
                'reason' => implode(', ', $item['issues']), 'action_url' => self::url(array('issue' => $item['id'])));
        }
        return $issues;
    }

    private static function usable($post) {
        return AISEO_Link_Index::eligible($post) && is_post_type_viewable($post->post_type) && !AISEO_Meta::post_is_noindex($post->ID);
    }

    private static function phrases($target) {
        return array_values(array_unique(array_filter(array_map('trim', array(
            wp_strip_all_tags($target->post_title), (string) get_post_meta($target->ID, '_aiseo_focus_keyword', true),
        )), static function ($text) {
            return strlen($text) >= 3 && strlen($text) <= 180;
        })));
    }

    /** Match only plain text inside a paragraph or plain Classic Editor body.
     * Do not reserialize block attributes or write into page builder data. */
    public static function preview($source_id, $target_id) {
        $source = get_post($source_id);
        $target = get_post($target_id);
        if (!$source_id || !$target_id || (int) $source_id === (int) $target_id
            || !self::usable($source) || !self::usable($target) || !current_user_can('edit_post', $source_id)
            || !current_user_can('read_post', $target_id) || get_post_meta($source_id, '_elementor_edit_mode', true)
            || get_post_meta($source_id, '_bricks_page_content_2', true) || get_post_meta($source_id, '_et_pb_use_builder', true) === 'on') {
            return null;
        }
        $url = get_permalink($target);
        if (!AISEO_Meta::is_site_url($url)) {
            return null;
        }
        $text = $source->post_content;
        $links = AISEO_Link_Index::links($text, get_permalink($source));
        if (isset($links[AISEO_Link_Index::key($url)]) || isset($links[AISEO_Link_Index::key(home_url('/?p=' . $target_id))])
            || isset($links[AISEO_Link_Index::key(home_url('/?page_id=' . $target_id))])) {
            return null;
        }
        $phrases = self::phrases($target);
        if (!$phrases) {
            return null;
        }
        $pattern = '~(?<![\pL\pN])(?:' . implode('|', array_map(static function ($phrase) {
            return preg_quote($phrase, '~');
        }, $phrases)) . ')(?![\pL\pN])~iu';
        $paragraph = $blocked = 0;
        $offset = 0;
        $blocks = has_blocks($text);
        $standard = !$blocks;
        foreach (wp_html_split($text) as $token) {
            $start = $offset;
            $offset += strlen($token);
            if (substr($token, 0, 1) === '<') {
                if (preg_match('~^<!--\s*(/?)wp:([^\s>]+)~', $token, $block)) {
                    $standard = !$block[1] && $block[2] === 'paragraph';
                } elseif (preg_match('~^<(/?)(a|script|style|textarea|button|code|pre|kbd|svg|template|h[1-6]|p)\b~i', $token, $tag)) {
                    $delta = $tag[1] === '/' ? -1 : 1;
                    if (strtolower($tag[2]) === 'p') {
                        $paragraph = max(0, $paragraph + $delta);
                    } else {
                        $blocked = max(0, $blocked + $delta);
                    }
                }
                continue;
            }
            if (!$standard || $blocked || (!$paragraph && strpos($text, '<') !== false) || strpbrk($token, '[]') !== false
                || !preg_match($pattern, $token, $match, PREG_OFFSET_CAPTURE)) {
                continue;
            }
            list($word, $pos) = $match[0];
            $replace = '<a href="' . esc_url($url) . '">' . $word . '</a>';
            $new = substr_replace($text, $replace, $start + $pos, strlen($word));
            return array('source' => $source_id, 'target' => $target_id, 'before' => substr($token, 0, $pos), 'anchor' => $word,
                'after' => substr($token, $pos + strlen($word)), 'content' => $new, 'hash' => hash('sha256', $text . "\0" . $new));
        }
        return null;
    }

    public static function suggestions($target_id) {
        global $wpdb;
        $target = get_post($target_id);
        if (!self::usable($target)) {
            return array();
        }
        $phrases = self::phrases($target);
        if (!$phrases) {
            return array();
        }
        $types = AISEO_Link_Index::types();
        $marks = implode(',', array_fill(0, count($types), '%s'));
        $matches = implode(' OR ', array_fill(0, count($phrases), 'post_content LIKE %s'));
        $args = array_merge(array($target_id), $types);
        foreach ($phrases as $phrase) {
            $args[] = '%' . $wpdb->esc_like($phrase) . '%';
        }
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Match exact editorial phrases in source bodies using escaped LIKE parameters.
        $ids = $wpdb->get_col($wpdb->prepare(
            // phpcs:ignore WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Only fixed placeholders are joined. All values are bound separately.
            "SELECT ID FROM {$wpdb->posts} WHERE ID <> %d AND post_status = 'publish' AND post_password = '' AND post_type IN ($marks) AND ($matches) ORDER BY post_modified DESC, ID DESC LIMIT 40", $args));
        $suggestions = array();
        foreach ($ids as $source_id) {
            $preview = self::preview((int) $source_id, $target_id);
            if ($preview) {
                unset($preview['content']);
                $suggestions[] = $preview;
            }
            if (count($suggestions) === 5) {
                break;
            }
        }
        return $suggestions;
    }

    public static function change($source_id, $target_id, $hash, $undo = false) {
        $source = get_post($source_id);
        $invalid = new WP_Error('changed', __('The page or suggestion changed. Refresh the preview before editing.', 'seo-wordpress'));
        if (!$source || !current_user_can('edit_post', $source_id) || !self::usable($source)) {
            return $invalid;
        }
        require_once ABSPATH . 'wp-admin/includes/post.php';
        if (wp_check_post_lock($source_id)) {
            return new WP_Error('locked', __('Another editor is working on this page.', 'seo-wordpress'));
        }
        if ($undo) {
            $record = get_post_meta($source_id, self::UNDO, true);
            if (!$record || !hash_equals($record['hash'], $hash) || (int) $record['target'] !== (int) $target_id
                || !hash_equals($hash, hash('sha256', $source->post_content))) {
                return $invalid;
            }
            $content = $record['original'];
        } else {
            $preview = self::preview($source_id, $target_id);
            if (!$preview || !hash_equals($preview['hash'], $hash)) {
                return $invalid;
            }
            $content = $preview['content'];
        }
        if (!current_user_can('unfiltered_html') && wp_kses_post($content) !== $content) {
            return new WP_Error('filtered', __('Edit this page in WordPress to preserve its formatting.', 'seo-wordpress'));
        }
        $saved = wp_update_post(wp_slash(array('ID' => $source_id, 'post_content' => $content)), true);
        if (is_wp_error($saved)) {
            return $saved;
        }
        $actual = get_post_field('post_content', $source_id, 'raw');
        if ($undo) {
            delete_post_meta($source_id, self::UNDO);
        } else {
            update_post_meta($source_id, self::UNDO, wp_slash(array('original' => $source->post_content,
                'target' => $target_id, 'hash' => hash('sha256', $actual))));
        }
        if ($actual !== $content) {
            return new WP_Error('modified', __('A save filter changed the page. Review its revision in the editor.', 'seo-wordpress'));
        }
        return true;
    }

    public static function import($csv) {
        $manager = new AISEO_Backlink();
        $count = 0;
        $rows = preg_split('/\r\n?|\n/', trim($csv));
        if (count($rows) > 100 || strlen($csv) > 100000) {
            return new WP_Error('too_large', __('Import up to 100 rows at a time.', 'seo-wordpress'));
        }
        foreach ($rows as $row) {
            $pair = str_getcsv($row, ',', '"', '');
            if (count($pair) !== 2) {
                continue;
            }
            $source = esc_url_raw(trim($pair[0]), array('https', 'http'));
            $target = AISEO_Link_Index::resolve(trim($pair[1]), home_url('/'));
            if ($source && $target && !AISEO_Meta::is_site_url($source) && !is_wp_error($manager->add_backlink($source, $target))) {
                ++$count;
            }
        }
        return $count;
    }

    public static function handle() {
        check_admin_referer('aiseo_link_repair');
        $task = isset($_POST['task']) ? sanitize_key(wp_unslash($_POST['task'])) : '';
        $editor = in_array($task, array('insert', 'undo'), true);
        if (!current_user_can($editor ? 'edit_posts' : 'aiseo_manage_settings')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'), '', array('response' => 403));
        }
        $source = isset($_POST['source']) ? absint(wp_unslash($_POST['source'])) : 0;
        $target = isset($_POST['target']) ? absint(wp_unslash($_POST['target'])) : 0;
        $hash = isset($_POST['hash']) ? sanitize_key(wp_unslash($_POST['hash'])) : '';
        $args = array('target' => $target, 'source' => $source);
        $args['section'] = $editor ? 'links' : (in_array($task, array('import', 'verify'), true) ? 'sources' : 'scan');
        if ($editor) {
            $result = self::change($source, $target, $hash, $task === 'undo');
        } elseif ($task === 'import') {
            $result = self::import(isset($_POST['rows']) ? sanitize_textarea_field(wp_unslash($_POST['rows'])) : '');
            if (is_int($result)) {
                $args['added'] = $result;
            }
        } elseif ($task === 'verify') {
            $result = (new AISEO_Backlink())->check_backlink_status($hash);
        } elseif ($task === 'redirect' && current_user_can('aiseo_manage_redirects')) {
            $from = isset($_POST['from']) ? esc_url_raw(wp_unslash($_POST['from'])) : '';
            $to = isset($_POST['to']) ? esc_url_raw(wp_unslash($_POST['to'])) : '';
            $result = AISEO_Link_Crawl::redirect($from, $to);
        } elseif (in_array($task, array('start','resume','pause','retry'), true)) {
            $result = AISEO_Link_Crawl::control($task);
        } else {
            $result = new WP_Error('task', __('Action unavailable.', 'seo-wordpress'));
        }
        if (is_wp_error($result)) {
            wp_die(esc_html($result->get_error_message()), '', array('back_link' => true));
        }
        wp_safe_redirect(self::url(array_merge($args, array('done' => $task))));
        exit;
    }

    public static function page() {
        if (!current_user_can('edit_posts')) {
            return;
        }
        require AISEO_PLUGIN_DIR . 'admin/views/link-repairs.php';
    }
}

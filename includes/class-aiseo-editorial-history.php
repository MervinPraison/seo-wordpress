<?php
/** Reversible changes to individual SEO fields, shared by the editor, CLI and imports. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class AISEO_Editorial_History {
    const KEY = '_aiseo_edit_history';
    const FIELDS = array('meta_title', 'meta_description', 'focus_keyword', 'canonical_url', 'primary_category', 'primary_topic',
        'noindex', 'nofollow', 'noarchive', 'nosnippet', 'noimageindex', 'robots_index', 'robots_follow',
        'exclude_sitemap', 'og_title', 'og_description', 'twitter_title', 'twitter_description', 'schema_type', 'cornerstone');
    private static $previous = array();
    private static $import_changes = array();
    private static $reason = '';

    public static function init() {
        add_action('update_post_meta', array(__CLASS__, 'capture'), 10, 3);
        add_action('delete_post_meta', array(__CLASS__, 'capture'), 10, 3);
        foreach (array('added', 'updated', 'deleted') as $event) {
            add_action($event . '_post_meta', array(__CLASS__, 'record'), 10, 3);
        }
        add_action('save_post', array('AISEO_Unified_Report', 'clear_cache'));
        add_action('add_meta_boxes', array(__CLASS__, 'boxes'));
        add_action('admin_post_aiseo_restore_field', array(__CLASS__, 'handle'));
        add_action('admin_post_aiseo_action_state', array(__CLASS__, 'action_state'));
    }

    private static function tracked($key) {
        return strpos($key, '_aiseo_') === 0 && in_array(substr($key, 7), self::FIELDS, true);
    }

    public static function capture($mid, $id, $key) {
        $site_id = get_current_blog_id();
        if ($id && self::tracked($key)) {
            self::$previous[$site_id][$id][$key] = get_post_meta($id, $key, true);
        }
    }

    public static function record($mid, $id, $key) {
        if (!$id || !self::tracked($key)) {
            return;
        }
        $deferred = class_exists('AISEO_Core') && AISEO_Core::defer_migration_report_flush();
        $site_id = get_current_blog_id();
        if (wp_is_post_revision($id) || !get_post($id)) {
            return;
        }
        $before = current_action() === 'added_post_meta' ? null : (self::$previous[$site_id][$id][$key] ?? null);
        unset(self::$previous[$site_id][$id][$key]);
        if (empty(self::$previous[$site_id][$id])) {
            unset(self::$previous[$site_id][$id]);
        }
        $after = metadata_exists('post', $id, $key) ? get_post_meta($id, $key, true) : null;
        if (!$deferred) {
            AISEO_Unified_Report::clear_cache($id);
            delete_transient('aiseo_dashboard_audit');
            delete_transient('aiseo_dashboard_counts');
        }
        if ($before === $after || is_array($before) || is_array($after) || is_object($before) || is_object($after)) {
            return;
        }
        $reason = self::$reason ?: (defined('WP_CLI') && WP_CLI ? 'WP-CLI' : (defined('REST_REQUEST') && REST_REQUEST ? 'REST' : 'WordPress'));
        $entry = array('id' => wp_generate_uuid4(), 'author' => get_current_user_id(), 'time' => time(),
            'field' => $key, 'before' => $before, 'after' => $after, 'source' => $reason);
        if (isset(self::$import_changes[$site_id][$id])) {
            self::$import_changes[$site_id][$id][] = $entry;
        } else {
            self::prepend_entries($id, array($entry));
        }
    }

    /** Save the individual undo entries together, while the importer still owns the post lock. */
    public static function with_import_history($id, callable $write) {
        $site_id = get_current_blog_id();
        if (isset(self::$import_changes[$site_id][$id])) {
            return $write();
        }
        self::$import_changes[$site_id][$id] = array();
        try {
            return $write();
        } finally {
            $entries = self::$import_changes[$site_id][$id];
            unset(self::$import_changes[$site_id][$id], self::$previous[$site_id][$id]);
            if ($entries) {
                self::prepend_entries($id, array_reverse($entries));
            }
        }
    }

    private static function prepend_entries($id, array $entries) {
        $history = array_merge($entries, self::entries($id));
        update_post_meta($id, self::KEY, self::slash_values(array_slice($history, 0, 30)));
    }

    /** Older WordPress versions convert nulls, booleans and numbers to strings in wp_slash(). */
    public static function slash_values($value) {
        return map_deep($value, static function ($item) {
            return is_string($item) ? wp_slash($item) : $item;
        });
    }

    public static function entries($id) {
        $rows = get_post_meta($id, self::KEY, true);
        return is_array($rows) ? $rows : array();
    }

    public static function restore($id, $uuid) {
        if (!current_user_can('edit_post', $id)) {
            return false;
        }
        $seen = array();
        foreach (self::entries($id) as $entry) {
            $key = $entry['field'];
            if ($entry['id'] !== $uuid) {
                $seen[$key] = true;
                continue;
            }
            // For legacy keys without a registered auth callback use the same allowlist and edit_post gate as the importer.
            $post_type = get_post_type($id);
            $registered = get_registered_meta_keys('post', $post_type) + get_registered_meta_keys('post');
            if (isset($seen[$key]) || !self::tracked($key) || (isset($registered[$key]) && !current_user_can('edit_post_meta', $id, $key))) {
                return false;
            }
            $current = metadata_exists('post', $id, $key) ? get_post_meta($id, $key, true) : null;
            if ($current !== $entry['after']
                || ($key === '_aiseo_primary_topic' && $entry['before'] && !AISEO_Breadcrumbs::assigned_topic($id, $entry['before']))
                || ($key === '_aiseo_primary_category' && $entry['before']
                    && !($post_type === 'product' && is_object_in_taxonomy('product', 'product_cat')
                        ? AISEO_Breadcrumbs::assigned_product_category($id, $entry['before'])
                        : has_category((int) $entry['before'], $id)))) {
                return false;
            }
            self::$reason = 'Restore';
            try {
                if ($entry['before'] === null) {
                    return delete_post_meta($id, $key, wp_slash($current));
                }
                if ($current === null) {
                    return (bool) add_post_meta($id, $key, wp_slash($entry['before']), true);
                }
                return (bool) update_post_meta($id, $key, wp_slash($entry['before']), $current);
            } finally {
                self::$reason = '';
            }
        }
        return false;
    }

    public static function boxes($type) {
        if ($type !== 'attachment' && is_post_type_viewable($type)) {
            add_meta_box('aiseo-history', __('SEO change history', 'seo-wordpress'), array(__CLASS__, 'box'), $type, 'normal', 'low');
        }
    }

    public static function box($post) {
        if (!current_user_can('edit_post', $post->ID)) {
            return;
        }
        $history = self::entries($post->ID);
        if (!$history) {
            esc_html_e('Changes to SEO fields will appear here after saving.', 'seo-wordpress');
            return;
        }
        $seen = array();
        foreach ($history as $entry) {
            $key = $entry['field'];
            $author = get_userdata($entry['author']);
            echo '<details><summary>' . esc_html(wp_date('Y-m-d H:i', $entry['time']) . ' · ' . str_replace('_', ' ', substr($key, 7)) . ' · ' . ($author ? $author->display_name : $entry['source'])) . '</summary>';
            echo '<p><del>' . esc_html($entry['before'] ?? __('Default', 'seo-wordpress')) . '</del> → <ins>' . esc_html($entry['after'] ?? __('Default', 'seo-wordpress')) . '</ins></p>';
            if (empty($seen[$key])) {
                $url = add_query_arg(array('action' => 'aiseo_restore_field', 'post_id' => $post->ID, 'entry' => $entry['id']), admin_url('admin-post.php'));
                echo '<a target="_blank" rel="noopener" href="' . esc_url($url) . '">' . esc_html__('Review and restore this field', 'seo-wordpress') . '</a>';
            }
            echo '</details>';
            $seen[$key] = true;
        }
    }

    public static function handle() {
        $id = absint(wp_unslash($_GET['post_id'] ?? 0));
        $uuid = sanitize_key(wp_unslash($_GET['entry'] ?? ''));
        if (!$id || !current_user_can('edit_post', $id)) {
            wp_die(esc_html__('Access denied.', 'seo-wordpress'));
        }
        $nonce = 'aiseo_restore_' . $id . '_' . $uuid;
        if (isset($_POST['restore'])) {
            check_admin_referer($nonce);
            if (!self::restore($id, $uuid)) {
                wp_die(esc_html__('The field changed or is unavailable. Reload the editor to review its history.', 'seo-wordpress'));
            }
            wp_safe_redirect(get_edit_post_link($id, 'raw'));
            exit;
        }
        foreach (self::entries($id) as $entry) {
            if ($entry['id'] === $uuid) {
                echo '<h1>' . esc_html(get_the_title($id)) . '</h1><p>' . esc_html(str_replace('_', ' ', substr($entry['field'], 7))) . '</p><del>' .
                    esc_html($entry['after'] ?? __('Default', 'seo-wordpress')) . '</del> → <ins>' . esc_html($entry['before'] ?? __('Default', 'seo-wordpress')) . '</ins>';
                echo '<form method="post">';
                wp_nonce_field($nonce);
                echo '<button name="restore" value="1">' . esc_html__('Restore this value, then reload any open editor', 'seo-wordpress') . '</button></form>';
                exit;
            }
        }
        wp_die(esc_html__('This change is no longer available.', 'seo-wordpress'));
    }

    public static function trend_markers($url) {
        $id = $url ? url_to_postid($url) : 0;
        if (!$id || !current_user_can('edit_post', $id) || !self::entries($id)) {
            return;
        }
        echo '<details><summary>' . esc_html__('Recent SEO changes on this page', 'seo-wordpress') . '</summary><ul>';
        foreach (self::entries($id) as $entry) {
            echo '<li>' . esc_html(wp_date('Y-m-d H:i', $entry['time']) . ' · ' . str_replace('_', ' ', substr($entry['field'], 7))) . '</li>';
        }
        echo '</ul></details>';
    }

    public static function action_state() {
        $id = absint(wp_unslash($_POST['post_id'] ?? 0));
        $token = sanitize_key(wp_unslash($_POST['issue'] ?? ''));
        $owner = absint(wp_unslash($_POST['owner'] ?? 0));
        check_admin_referer('aiseo_task_' . $id . '_' . $token);
        if (!$id || !current_user_can('edit_post', $id) || !current_user_can('aiseo_manage_settings') ||
            ($owner && !user_can($owner, 'edit_post', $id))) {
            wp_die(esc_html__('Choose an editor for this post.', 'seo-wordpress'));
        }
        $snooze = isset($_POST['later']) ? time() + WEEK_IN_SECONDS : 0;
        $states = (array) get_post_meta($id, '_aiseo_next_action', true);
        unset($states[$token]);
        $states[$token] = array('owner' => $owner, 'until' => $snooze);
        update_post_meta($id, '_aiseo_next_action', array_slice($states, -12, null, true));
        wp_safe_redirect(admin_url('admin.php?page=aiseo'));
        exit;
    }
}

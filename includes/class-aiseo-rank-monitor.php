<?php
/**
 * Administrator-authorized rank checks and bounded schedules.
 *
 * @package AISEO
 */
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Rank_Monitor {
    const SCHEDULES = 'aiseo_rank_schedules';
    const HOOK = 'aiseo_rank_scheduled_check';
    const LOCK = 'aiseo_rank_schedule';

    public function init() {
        add_action('admin_post_aiseo_rank_monitor', array($this, 'handle'));
        add_action(self::HOOK, array($this, 'run'));
        add_action('update_option_' . AISEO_Rank_Tracker::PROVIDER_OPTION, array($this, 'revoke'), 10, 0);
        add_action('delete_option_' . AISEO_Rank_Tracker::PROVIDER_OPTION, array($this, 'revoke'), 10, 0);
    }

    private function connection() {
        return wp_hash(wp_json_encode(array(get_current_blog_id(), home_url('/'), get_option(AISEO_Rank_Tracker::PROVIDER_OPTION))));
    }

    public function revoke() {
        wp_clear_scheduled_hook(self::HOOK);
        delete_option(self::SCHEDULES);
    }

    /** Re-arm existing schedules; the runner rechecks consent before dispatch. */
    public static function resume_schedules() {
        if (get_option(self::SCHEDULES) && AISEO_Rank_Tracker::has_provider() && !wp_next_scheduled(self::HOOK)) {
            wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK);
        }
    }

    public function handle() {
        if (!current_user_can('manage_options')) {
            wp_die(esc_html__('Permission denied.', 'seo-wordpress'), '', array('response' => 403));
        }
        check_admin_referer('aiseo_rank_monitor');
        $input = array();
        foreach (array('keyword', 'group', 'location', 'device', 'language', 'checks', 'consent', 'cancel', 'ticket') as $key) {
            $input[$key] = isset($_POST[$key]) && is_string($_POST[$key]) ? sanitize_text_field(wp_unslash($_POST[$key])) : '';
        }
        $input['page'] = isset($_POST['page']) && is_string($_POST['page']) ? esc_url_raw(wp_unslash($_POST['page']), array('http', 'https')) : '';
        if (!empty($_POST['page']) && !$input['page']) {
            wp_die(esc_html__('Enter a valid target URL.', 'seo-wordpress'));
        }
        $result = $this->request($input);
        set_transient('aiseo_rank_notice_' . get_current_user_id(), is_wp_error($result) ? $result->get_error_message() : $result, MINUTE_IN_SECONDS);
        wp_safe_redirect(admin_url('admin.php?page=aiseo&tab=monitoring#aiseo-ranks'));
        exit;
    }

    public function request($input) {
        if (!current_user_can('manage_options')) {
            return new WP_Error('denied', __('Administrator access required.', 'seo-wordpress'));
        }
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if (!WP_Upgrader::create_lock(self::LOCK, MINUTE_IN_SECONDS)) {
            return new WP_Error('busy', __('A rank request is in progress. Try again later.', 'seo-wordpress'));
        }
        try {
            $jobs = (array) get_option(self::SCHEDULES, array());
            if (!empty($input['cancel'])) {
                unset($jobs[$input['cancel']]);
                if ($jobs) {
                    update_option(self::SCHEDULES, $jobs, false);
                } else {
                    $this->revoke();
                }
                return __('Schedule removed.', 'seo-wordpress');
            }
            $ticket = $input['ticket'] ?? '';
            $key = 'aiseo_rank_ticket_' . get_current_user_id() . '_' . md5($ticket);
            if (($input['consent'] ?? '') !== '1' || !$ticket || !get_transient($key)
                || !delete_transient($key) || !AISEO_Rank_Tracker::has_provider()) {
                return new WP_Error('approval', __('Check the connection, refresh this screen and approve the cost before continuing.', 'seo-wordpress'));
            }
            $post_id = $input['page'] ? url_to_postid($input['page']) : 0;
            if ($input['page'] && (!$post_id || !AISEO_Meta::is_site_url($input['page']) || !$this->valid_target($post_id, $input['page']))) {
                return new WP_Error('target', __('Use the canonical permalink of a public post or page you can edit.', 'seo-wordpress'));
            }
            if (!$input['keyword'] || strlen($input['keyword']) > 255 || strpos($input['keyword'], ':') !== false
                || !isset(AISEO_Rank_Tracker::LOCATIONS[$input['location']]) || strlen($input['group']) > 100
                || !in_array($input['language'], AISEO_Rank_Tracker::LANGUAGES, true)
                || !in_array($input['device'], array('desktop', 'mobile'), true)
                || !in_array($input['checks'], array('1', '4', '8'), true)) {
                return new WP_Error('settings', __('Check the keyword, group, device, language, market and number of checks.', 'seo-wordpress'));
            }
            $job = array_intersect_key($input, array_flip(array('keyword', 'group', 'location', 'device', 'language', 'page')));
            $job['post_id'] = $post_id;
            $job['owner'] = get_current_user_id();
            if ($input['checks'] === '1') {
                return $this->dispatch($job);
            }
            $id = md5(wp_json_encode(array($job['keyword'], $post_id, $job['location'], $job['language'], $job['device'])));
            if (isset($jobs[$id]) || count($jobs) >= 10) {
                return new WP_Error('limit', __('This target is already scheduled or the ten-schedule limit was reached.', 'seo-wordpress'));
            }
            $jobs[$id] = $job + array('remaining' => (int) $input['checks'], 'due' => time(),
                'connection' => $this->connection());
            if (!wp_next_scheduled(self::HOOK) && !wp_schedule_event(time() + MINUTE_IN_SECONDS, 'hourly', self::HOOK)) {
                return new WP_Error('cron', __('Could not schedule a recurring check.', 'seo-wordpress'));
            }
            if (!update_option(self::SCHEDULES, $jobs, false)) {
                return new WP_Error('save', __('Could not save this schedule.', 'seo-wordpress'));
            }
            return __('Weekly checks scheduled. The first runs when WordPress processes scheduled tasks.', 'seo-wordpress');
        } finally {
            WP_Upgrader::release_lock(self::LOCK);
        }
    }

    private function valid_target($id, $url) {
        $post = get_post($id);
        return $post && current_user_can('edit_post', $id) && AISEO_Agent_Discovery::is_post_publicly_exposable($post)
            && untrailingslashit(AISEO_Meta::canonical_url_raw($post)) === untrailingslashit($url);
    }

    private function dispatch($job) {
        $result = (new AISEO_Rank_Tracker())->track_keyword($job['keyword'], $job['post_id'], $job['location'], true, $job);
        return is_wp_error($result) ? $result : sprintf(/* translators: %d: organic position. */ __('Organic position %d in the returned results.', 'seo-wordpress'), $result['position']);
    }

    /** Reserve one attempt before the paid call. Failures never automatically retry. */
    public function run() {
        require_once ABSPATH . 'wp-admin/includes/class-wp-upgrader.php';
        if (!WP_Upgrader::create_lock(self::LOCK, MINUTE_IN_SECONDS)) {
            return;
        }
        $previous = get_current_user_id();
        try {
            $jobs = (array) get_option(self::SCHEDULES, array());
            if (!$jobs || !AISEO_Rank_Tracker::has_provider()) {
                $this->revoke();
                return;
            }
            foreach ($jobs as $id => $job) {
                if ($job['due'] > time() || $job['remaining'] < 1) {
                    continue;
                }
                wp_set_current_user($job['owner']);
                if (!current_user_can('manage_options') || !hash_equals($job['connection'], $this->connection())
                    || ($job['post_id'] && !$this->valid_target($job['post_id'], $job['page']))) {
                    unset($jobs[$id]);
                    update_option(self::SCHEDULES, $jobs, false);
                    continue;
                }
                --$jobs[$id]['remaining'];
                $jobs[$id]['due'] = time() + WEEK_IN_SECONDS;
                if (!$jobs[$id]['remaining']) {
                    unset($jobs[$id]);
                }
                if (update_option(self::SCHEDULES, $jobs, false)) {
                    $result = $this->dispatch($job);
                    if (is_wp_error($result) && $result->get_error_code() !== 'aiseo_rank_not_found') {
                        set_transient('aiseo_rank_notice_' . $job['owner'], $result->get_error_message(), WEEK_IN_SECONDS);
                    }
                }
                break;
            }
            if (!$jobs) {
                wp_clear_scheduled_hook(self::HOOK);
            }
        } finally {
            wp_set_current_user($previous);
            WP_Upgrader::release_lock(self::LOCK);
        }
    }
}

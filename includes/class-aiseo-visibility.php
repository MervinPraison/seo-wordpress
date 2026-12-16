<?php
/** Admin gateway for opt-in visibility measurement. */
if (!defined('ABSPATH')) {
    exit;
}

final class AISEO_Visibility {
    const SLUG = 'aiseo-visibility';

    public function init() {
        add_action('admin_menu', array($this, 'menu'), 25);
        add_action('admin_post_aiseo_visibility', array($this, 'handle'));
        if (get_option('aiseo_visibility_counting')) {
            add_action('template_redirect', array('AISEO_Visibility_Traffic', 'record'), 90);
        }
    }

    public function menu() {
        $title = __('AI visibility & results', 'seo-wordpress');
        add_submenu_page('aiseo', $title, $title, 'aiseo_manage_settings', self::SLUG, array($this, 'render'));
    }

    public function render() {
        if (!current_user_can('aiseo_manage_settings')) {
            return;
        }
        $notice = get_transient('aiseo_visibility_notice_' . get_current_user_id());
        delete_transient('aiseo_visibility_notice_' . get_current_user_id());
        $visibility = $this;
        include AISEO_PLUGIN_DIR . 'admin/views/visibility.php';
    }

    private function field($name) {
        // phpcs:ignore WordPress.Security.NonceVerification.Missing -- The single admin-post handler verifies the nonce before reading fields.
        return isset($_POST[$name]) && is_string($_POST[$name]) ? sanitize_text_field(wp_unslash($_POST[$name])) : '';
    }

    public function handle() {
        if (!current_user_can('aiseo_manage_settings')) {
            wp_die(esc_html__('You cannot manage visibility reports.', 'seo-wordpress'), '', array('response' => 403));
        }
        $action = sanitize_key($this->field('task'));
        check_admin_referer('aiseo_visibility_' . $action, '_wpnonce_' . $action);
        $section = 'access';
        $result = new WP_Error('invalid', __('Check the submitted values.', 'seo-wordpress'));
        if (in_array($action, array('analytics', 'crux'), true) && !is_ssl()) {
            $section = 'results';
            $result = new WP_Error('https', __('Use HTTPS in WordPress admin before submitting Google credentials.', 'seo-wordpress'));
        } elseif ($action === 'access' || $action === 'crux') {
            $target = AISEO_Visibility_Access::target($this->field('url'));
            $section = $action === 'crux' ? 'results' : 'access';
            if (!$target) {
                $result = new WP_Error('url', __('Enter the full URL of a published, unprotected page on this site.', 'seo-wordpress'));
            } elseif ($action === 'access') {
                $result = AISEO_Visibility_Access::inspect($target);
                set_transient('aiseo_visibility_access_' . get_current_user_id(), $result, HOUR_IN_SECONDS);
            } elseif ($this->field('consent')) {
                $result = AISEO_Visibility_Outcomes::crux($target, $this->field('key'));
                if (!is_wp_error($result)) {
                    $rows = get_option('aiseo_visibility_crux', array());
                    $key = md5($target['url']);
                    unset($rows[$key]);
                    update_option('aiseo_visibility_crux', array_slice(array($key => $result) + $rows, 0, 30, true), false);
                }
            }
        } elseif ($action === 'analytics' && $this->field('consent')) {
            $section = 'results';
            $result = AISEO_Visibility_Outcomes::analytics($this->field('property'), $this->field('token'));
            if (!is_wp_error($result)) {
                set_transient('aiseo_visibility_analytics_' . get_current_user_id(), $result, DAY_IN_SECONDS);
            }
        } elseif ($action === 'bing' || $action === 'sample') {
            $section = $action;
            $fields = array();
            foreach (array('start', 'end', 'kind', 'value', 'count', 'question', 'model', 'aliases', 'locale', 'consent') as $name) {
                $fields[$name] = $this->field($name);
            }
            $fields['answer'] = isset($_POST['answer']) && is_string($_POST['answer']) ? sanitize_textarea_field(wp_unslash($_POST['answer'])) : '';
            $result = $action === 'bing' ? AISEO_Visibility_Samples::bing($fields) : AISEO_Visibility_Samples::sample($fields);
        } elseif ($action === 'budget') {
            $section = 'sample';
            if (preg_match('/^(?:[0-9]|1[0-9]|20)$/D', $this->field('limit'))) {
                update_option('aiseo_visibility_budget', (int) $this->field('limit'), false);
                $result = true;
            }
        } elseif ($action === 'traffic') {
            $section = 'traffic';
            $enabled = (bool) $this->field('enable');
            update_option('aiseo_visibility_counting', $enabled);
            if (!$enabled) {
                AISEO_Visibility_Traffic::days(true);
            }
            $result = true;
        } elseif ($action === 'ranges' && get_option('aiseo_visibility_counting')) {
            $section = 'traffic';
            $result = AISEO_Visibility_Traffic::refresh();
        } elseif ($action === 'clear' && $this->field('confirm')) {
            foreach (array('bing', 'samples', 'crux', 'counting', 'budget') as $key) {
                delete_option('aiseo_visibility_' . $key);
            }
            AISEO_Visibility_Traffic::days(true);
            delete_transient('aiseo_visibility_access_' . get_current_user_id());
            delete_transient('aiseo_visibility_analytics_' . get_current_user_id());
            $result = true;
        }
        $notice = is_wp_error($result) ? array('error', $result->get_error_message()) : array('success', __('Visibility report updated.', 'seo-wordpress'));
        set_transient('aiseo_visibility_notice_' . get_current_user_id(), $notice, 60);
        wp_safe_redirect(add_query_arg(array('page' => self::SLUG, 'view' => $section), admin_url('admin.php')));
        exit;
    }

    private function form($task) {
        echo '<form method="post" action="' . esc_url(admin_url('admin-post.php')) . '">';
        wp_nonce_field('aiseo_visibility_' . $task, '_wpnonce_' . $task, false);
        echo '<input type="hidden" name="action" value="aiseo_visibility"><input type="hidden" name="task" value="' . esc_attr($task) . '">';
    }

    private function end_form($label, $type = 'primary') {
        static $form_index = 0;
        submit_button($label, $type, 'visibility_submit_' . ++$form_index);
        echo '</form>';
    }
}

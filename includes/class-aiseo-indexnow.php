<?php
/**
 * IndexNow submission when public content is published.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_IndexNow {

    const ENDPOINT = 'https://api.indexnow.org/indexnow';

    /**
     * Serve the key file and queue submissions.
     */
    public function init() {
        add_action('template_redirect', array($this, 'maybe_serve_key'), 0);
        add_action('transition_post_status', array($this, 'queue_submission'), 10, 3);
        add_action('pre_post_update', array($this, 'queue_previous_post'));
        add_action('before_delete_post', array($this, 'queue_previous_post'));
        add_action('edit_terms', array($this, 'queue_term_before_change'), 10, 2);
        add_action('pre_delete_term', array($this, 'queue_term_before_change'), 10, 2);
        add_action('created_term', array($this, 'queue_term'), 99, 3);
        add_action('edited_term', array($this, 'queue_term'), 99, 3);
        add_action('aiseo_redirect_created', array($this, 'queue_redirect'));
        add_action('aiseo_indexnow_submit', array($this, 'submit_url'), 10, 4);
    }

    /**
     * @return bool
     */
    public function is_enabled() {
        $enabled = get_option('aiseo_enable_indexnow', '1');
        return AISEO_Agent_Discovery::is_site_public() && !in_array($enabled, array(false, 0, '0', ''), true);
    }

    /**
     * Stable site key. Generated once.
     *
     * @return string
     */
    public function key() {
        $key = get_option('aiseo_indexnow_key', '');
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/', $key)) {
            $key = bin2hex(random_bytes(16));
            update_option('aiseo_indexnow_key', $key, false);
        }
        return $key;
    }

    /**
     * The key file IndexNow fetches to prove ownership.
     */
    public function maybe_serve_key() {
        $requested = isset($_SERVER['REQUEST_URI']) ? esc_url_raw(wp_unslash($_SERVER['REQUEST_URI'])) : '';
        $path = untrailingslashit((string) wp_parse_url($requested, PHP_URL_PATH));
        if (!preg_match('#/[a-f0-9]{32}\.txt$#D', $path)) {
            return;
        }
        if (!$this->is_enabled()) {
            return;
        }
        $key = get_option('aiseo_indexnow_key', '');
        if (!is_string($key) || !preg_match('/^[a-f0-9]{32}$/', $key) || $path !== wp_parse_url(home_url('/' . $key . '.txt'), PHP_URL_PATH)) {
            return;
        }
        status_header(200);
        header('Content-Type: text/plain; charset=utf-8');
        header('X-Robots-Tag: noindex');
        echo $key; // phpcs:ignore WordPress.Security.EscapeOutput.OutputNotEscaped -- the key is hex.
        exit;
    }

    /**
     * Queue one URL after a post or page becomes public.
     *
     * @param string  $new_status New status.
     * @param string  $old_status Old status.
     * @param WP_Post $post       Post.
     */
    public function queue_submission($new_status, $old_status, $post) {
        if (!$this->is_enabled() || $new_status !== 'publish' || !($post instanceof WP_Post)) {
            return;
        }
        // IndexNow also accepts URL change notices for retired posts.
        if (!AISEO_Agent_Discovery::is_post_publicly_exposable($post, true) || AISEO_Meta::post_is_noindex($post->ID)) {
            return;
        }
        $this->queue_url(AISEO_Meta::local_canonical_url($post));
    }

    /** Capture the public address before WordPress changes a slug or trashes a post. */
    public function queue_previous_post($post_id) {
        if (!$this->is_enabled()) {
            return;
        }
        $post = get_post($post_id);
        if ($post && $post->post_status === 'publish') {
            $this->queue_submission('publish', 'publish', $post);
        }
    }

    public function queue_term_before_change($term_id, $taxonomy) {
        $this->queue_term($term_id, 0, $taxonomy);
    }

    public function queue_term($term_id, $tt_id, $taxonomy) {
        if (!$this->is_enabled() || !taxonomy_exists($taxonomy)) {
            return;
        }
        $term = get_term($term_id, $taxonomy);
        if (!$term instanceof WP_Term || !$this->term_is_indexable($term)) {
            return;
        }
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
        $url = $meta['canonical'] !== '' ? $meta['canonical'] : get_term_link($term);
        $this->queue_url($url, (int) $term->term_id, $term->taxonomy);
    }

    private function term_is_indexable(WP_Term $term) {
        $taxonomy = $term->taxonomy;
        $settings = (new AISEO_Robots())->get_settings();
        if (!is_taxonomy_viewable($taxonomy) || AISEO_Robots::scope_is_noindex('noindex_taxonomies', $taxonomy)
            || ($taxonomy === 'category' && $settings['noindex_categories'])
            || ($taxonomy === 'post_tag' && $settings['noindex_tags'])
            || ($settings['noindex_empty_taxonomies'] && (int) $term->count < 1)) {
            return false;
        }
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $taxonomy);
        return empty($meta['noindex']);
    }

    public function queue_redirect($path) {
        if ($this->is_enabled() && is_string($path) && substr($path, 0, 1) === '/' && substr($path, 0, 2) !== '//') {
            $base = wp_parse_url(home_url('/'));
            $root = $base['scheme'] . '://' . $base['host'] . (isset($base['port']) ? ':' . $base['port'] : '');
            $this->queue_url($root . $path);
        }
    }

    private function queue_url($url, $term_id = 0, $taxonomy = '') {
        if (!AISEO_Meta::is_site_url($url)) {
            return;
        }
        $args = $term_id ? array($url, 0, $term_id, $taxonomy) : array($url);
        if (!wp_next_scheduled('aiseo_indexnow_submit', $args)) {
            wp_schedule_single_event(time() + 15, 'aiseo_indexnow_submit', $args);
        }
    }

    /**
     * Tell IndexNow about one URL.
     *
     * @param string $url Public URL.
     * @return array|WP_Error
     */
    public function submit_url($url, $attempt = 0, $term_id = 0, $taxonomy = '') {
        if (!$this->is_enabled()) {
            return new WP_Error('aiseo_indexnow_disabled', 'IndexNow is disabled.');
        }
        if (!AISEO_Meta::is_site_url($url)) {
            return new WP_Error('aiseo_indexnow_invalid', __('The URL must belong to this site.', 'seo-wordpress'));
        }
        $url = esc_url_raw($url);
        if ($term_id && taxonomy_exists($taxonomy)) {
            $term = get_term($term_id, $taxonomy);
            // A deleted term's existing event may still notify IndexNow about the old address.
            if ($term instanceof WP_Term && !$this->term_is_indexable($term)) {
                return new WP_Error('aiseo_indexnow_hidden', __('This URL is not indexable.', 'seo-wordpress'));
            }
        }
        $post_id = url_to_postid($url);
        if ($post_id) {
            $post = get_post($post_id);
            $noindex = class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post_id);
            if (!AISEO_Agent_Discovery::is_post_publicly_exposable($post, true) || $noindex) {
                return new WP_Error('aiseo_indexnow_hidden', 'This URL is not indexable.');
            }
        }
        $host = wp_parse_url(home_url(), PHP_URL_HOST);
        if ($url === '' || !$host) {
            return new WP_Error('aiseo_indexnow_invalid', 'IndexNow URL is invalid.');
        }
        $key = $this->key();
        $response = wp_remote_post(self::ENDPOINT, array(
            'redirection' => 0,
            'timeout' => 5,
            'headers' => array('Content-Type' => 'application/json; charset=utf-8'),
            'body' => wp_json_encode(array(
                'host' => $host,
                'key' => $key,
                'keyLocation' => home_url('/' . $key . '.txt'),
                'urlList' => array($url),
            )),
        ));
        $code = (int) wp_remote_retrieve_response_code($response);
        $attempt = absint($attempt);
        $retry = 0;
        if (($code === 429 || $code >= 500 || !$code) && $attempt < 2) {
            $args = array($url, $attempt + 1);
            if ($term_id) {
                $args[] = $term_id;
                $args[] = $taxonomy;
            }
            $delay = wp_remote_retrieve_header($response, 'retry-after');
            $seconds = is_numeric($delay) ? (int) $delay : (is_string($delay) && $delay ? (int) strtotime($delay) - time() : 0);
            $retry = wp_next_scheduled('aiseo_indexnow_submit', $args);
            if (!$retry) {
                $retry = time() + max($attempt ? HOUR_IN_SECONDS : 15 * MINUTE_IN_SECONDS, min(DAY_IN_SECONDS, $seconds));
                if (!wp_schedule_single_event($retry, 'aiseo_indexnow_submit', $args)) {
                    $retry = 0;
                }
            }
        }
        $history = (array) get_option('aiseo_indexnow_history', array());
        array_unshift($history, array('url' => $url, 'code' => $code, 'attempt' => $attempt + 1, 'time' => time(), 'retry' => $retry));
        update_option('aiseo_indexnow_history', array_slice($history, 0, 50), false);
        return $response;
    }
}

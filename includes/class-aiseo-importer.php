<?php
/**
 * AISEO Plugin Importer
 *
 * Imports settings and data from the old seo-wordpress plugin
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Importer {
    
    /**
     * Old plugin option keys mapping to new plugin
     */
    private $option_mapping = array(
        // Homepage SEO
        'praison_seo_home_title' => 'aiseo_home_title',
        'praison_seo_home_description' => 'aiseo_home_description',
        'praison_seo_home_keywords' => 'aiseo_home_keywords',
        
        // Webmaster Verification
        'praison_seo_google_verify' => 'aiseo_verification_google',
        'praison_seo_bing_verify' => 'aiseo_verification_bing',
        
        // Google Analytics
        'praison_seo_ga_id' => 'aiseo_ga_tracking_id',
        
        // RSS Settings
        'praison_seo_rss_before' => 'aiseo_rss_before_content',
        'praison_seo_rss_after' => 'aiseo_rss_after_content',
    );
    
    /**
     * Old plugin post meta keys mapping
     */
    private $meta_mapping = array(
        '_praison_seo_title' => '_aiseo_meta_title',
        '_praison_seo_description' => '_aiseo_meta_description',
        '_praison_seo_keywords' => '_aiseo_keywords',
        '_praison_seo_canonical' => '_aiseo_canonical_url',
        '_praison_seo_noindex' => '_aiseo_noindex',
        '_praison_seo_nofollow' => '_aiseo_nofollow',
    );
    
    /**
     * Check if old plugin data exists
     *
     * @return bool
     */
    public function has_old_plugin_data() {
        // Check for old plugin options
        foreach (array_keys($this->option_mapping) as $old_key) {
            if (get_option($old_key) !== false) {
                return true;
            }
        }
        
        // Check for old plugin post meta
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy _praison_seo_* migration detection query.
        $count = $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(*) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
                $wpdb->esc_like('_praison_seo_') . '%'
            )
        );
        
        return $count > 0;
    }
    
    /**
     * Get import preview (what will be imported)
     *
     * @return array Preview data
     */
    public function get_import_preview() {
        $preview = array(
            'options' => array(),
            'post_meta_count' => 0,
            'taxonomy_meta_count' => 0,
        );
        
        // Check options
        foreach ($this->option_mapping as $old_key => $new_key) {
            $value = get_option($old_key);
            if ($value !== false && !empty($value)) {
                $preview['options'][$old_key] = array(
                    'old_key' => $old_key,
                    'new_key' => $new_key,
                    'value' => is_string($value) ? substr($value, 0, 100) : $value,
                );
            }
        }
        
        // Count post meta
        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy _praison_seo_* migration preview query.
        $preview['post_meta_count'] = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT post_id) FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
                $wpdb->esc_like('_praison_seo_') . '%'
            )
        );
        
        // Count taxonomy meta (if stored in options)
        $taxonomy_meta = get_option('praison_seo_taxonomy_meta', array());
        if (!empty($taxonomy_meta)) {
            $preview['taxonomy_meta_count'] = count($taxonomy_meta, COUNT_RECURSIVE);
        }
        
        return $preview;
    }
    
    /**
     * Import all data from old plugin
     *
     * @param bool $overwrite Whether to overwrite existing data
     * @return array Import results
     */
    public function import_all($overwrite = false) {
        $options = $this->import_options($overwrite);
        $posts = $this->import_post_meta($overwrite);
        $terms = $this->import_taxonomy_meta($overwrite);
        return array(
            'options_imported' => $options['imported'],
            'posts_imported' => $posts['imported'],
            'taxonomies_imported' => $terms['imported'],
            'skipped' => $options['skipped'] + $posts['skipped'] + $terms['skipped'],
            'errors' => array_merge($options['errors'], $posts['errors'], $terms['errors']),
        );
    }

    /** Import each setting once. IDs and feed content never opt a site into tracking or RSS changes. */
    public function import_options($overwrite = false) {
        $results = array('imported' => 0, 'skipped' => 0, 'errors' => array());
        $feed_fields = array('praison_seo_rss_before' => 'before_content', 'praison_seo_rss_after' => 'after_content');
        foreach ($this->option_mapping as $old_key => $new_key) {
            $value = get_option($old_key);
            if (!is_string($value) || trim($value) === '') {
                continue;
            }
            $field = $feed_fields[$old_key] ?? '';
            $current = $field ? (new AISEO_RSS())->get_settings()[$field] : get_option($new_key, '');
            if (!$overwrite && $current !== '') {
                ++$results['skipped'];
                continue;
            }

            if ($field) {
                $value = wp_kses_post($value);
                $saved = $value !== '' && (new AISEO_RSS())->update_settings(array($field => $value));
            } else {
                if ($new_key === AISEO_Analytics::OPTION_TRACKING_ID) {
                    $value = strtoupper(preg_replace('/\s+/', '', $value));
                }
                $value = $new_key === AISEO_Homepage_SEO::OPTION_HOME_DESCRIPTION
                    ? sanitize_textarea_field($value) : sanitize_text_field($value);
                $saved = $value !== '' && update_option($new_key, $value);
            }
            $saved ? ++$results['imported'] : ++$results['skipped'];
        }
        return $results;
    }

    /** Post IDs in scope for legacy migration or cleanup. */
    private function legacy_post_ids() {
        global $wpdb;
        // Get all posts with old meta
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- One-time legacy _praison_seo_* postmeta migration query.
        return $wpdb->get_col(
            $wpdb->prepare(
                "SELECT DISTINCT post_id FROM {$wpdb->postmeta} WHERE meta_key LIKE %s",
                $wpdb->esc_like('_praison_seo_') . '%'
            )
        );
    }

    /**
     * Import post meta from old plugin
     *
     * @param bool $overwrite Whether to overwrite existing
     * @return array Results
     */
    public function import_post_meta($overwrite = false) {
        $results = array(
            'imported' => 0,
            'skipped' => 0,
            'errors' => array(),
        );
        
        foreach ($this->legacy_post_ids() as $post_id) {
            $post_id = (int) $post_id;
            if (!current_user_can('edit_post', $post_id)) {
                ++$results['skipped'];
                $results['errors'][] = __('Skipped a post you cannot edit.', 'seo-wordpress');
                continue;
            }
            $outcome = AISEO_Migration_Write_Lock::run('post-' . $post_id, function () use ($post_id, $overwrite) {
                return $this->import_legacy_post_fields($post_id, $overwrite);
            });
            if ($outcome === null) {
                $results['errors'][] = __('A destination post was busy. Retry the legacy metadata import.', 'seo-wordpress');
            } elseif ($outcome['failed']) {
                $results['errors'][] = __('Some legacy post metadata could not be saved.', 'seo-wordpress');
            }
            $results[!empty($outcome['imported']) ? 'imported' : 'skipped']++;
        }

        return $results;
    }

    private function import_legacy_post_fields($post_id, $overwrite) {
        wp_cache_delete($post_id, 'post_meta');
        $results = array('imported' => false, 'failed' => false);
        foreach ($this->meta_mapping as $old_key => $new_key) {
            $value = get_post_meta($post_id, $old_key, true);
            if (!is_scalar($value) || $value === '') {
                continue;
            }

            $current = get_post_meta($post_id, $new_key, true);
            if ($current === $value || (!$overwrite && $current !== '')) {
                continue;
            }

            $outcome = AISEO_Migration_Write_Lock::write_post_field($post_id, $new_key, $value, $overwrite, true);
            $results['imported'] = $results['imported'] || $outcome === 'changed';
            $results['failed'] = $results['failed'] || $outcome === 'failed';
        }

        return $results;
    }

    /**
     * Import taxonomy meta from old plugin
     *
     * @param bool $overwrite Whether to overwrite existing
     * @return array Results
     */
    public function import_taxonomy_meta($overwrite = false) {
        $results = array(
            'imported' => 0,
            'skipped' => 0,
            'errors' => array(),
        );
        
        // Old plugin stored taxonomy meta in a single option
        $old_taxonomy_meta = get_option('praison_seo_taxonomy_meta', array());
        
        if (!is_array($old_taxonomy_meta) || !$old_taxonomy_meta) {
            return $results;
        }
        
        $taxonomy_seo = new AISEO_Taxonomy_SEO();
        // Read raw fields so default false flags do not mask absent preferences.
        $stored = get_option(AISEO_Taxonomy_SEO::OPTION_KEY, array());
        
        foreach ($old_taxonomy_meta as $taxonomy => $terms) {
            if (!is_array($terms)) {
                continue;
            }
            
            foreach ($terms as $term_id => $meta) {
                if (!is_array($meta)) {
                    continue;
                }
                
                if (!$this->can_edit_legacy_term($term_id, $taxonomy)) {
                    ++$results['skipped'];
                    $results['errors'][] = __('Skipped a term you cannot edit.', 'seo-wordpress');
                    continue;
                }

                $new_meta = array();
                foreach (array('title', 'description', 'keywords', 'canonical', 'noindex', 'nofollow') as $field) {
                    $value = $meta[$field] ?? '';
                    if (!is_scalar($value) || $value === ''
                        || (!$overwrite && ($stored[$taxonomy][$term_id][$field] ?? '') !== '')) {
                        continue;
                    }
                    $new_meta[$field] = in_array($field, array('noindex', 'nofollow'), true)
                        ? rest_sanitize_boolean($value) : $value;
                }
                if ($new_meta && $taxonomy_seo->update_term_meta($term_id, $taxonomy, $new_meta)) {
                    ++$results['imported'];
                } else {
                    ++$results['skipped'];
                }
            }
        }
        
        return $results;
    }
    
    /** Legacy term IDs must exist in the recorded taxonomy. */
    private function can_edit_legacy_term($term_id, $taxonomy) {
        if (!is_string($taxonomy) || !taxonomy_exists($taxonomy) || (string) absint($term_id) !== (string) $term_id) {
            return false;
        }
        $term = get_term(absint($term_id), $taxonomy);
        return $term instanceof WP_Term && current_user_can('edit_term', $term->term_id);
    }

    /**
     * Clean up old plugin data after import.
     *
     * @return array|WP_Error Cleanup results or a permission error.
     */
    public function cleanup_old_data() {
        // Never partially delete the source after skipping inaccessible objects.
        $denied = new WP_Error('rest_forbidden', __('You cannot remove all legacy SEO data.', 'seo-wordpress'), array('status' => 403));
        if (!current_user_can('manage_options')) {
            return $denied;
        }
        $post_ids = $this->legacy_post_ids();
        foreach ($post_ids as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                return $denied;
            }
        }
        foreach ((array) get_option('praison_seo_taxonomy_meta', array()) as $taxonomy => $terms) {
            foreach (array_keys((array) $terms) as $term_id) {
                if (!$this->can_edit_legacy_term($term_id, $taxonomy)) {
                    return $denied;
                }
            }
        }

        $results = array(
            'options_deleted' => 0,
            'meta_deleted' => 0,
        );
        
        // Delete old options
        foreach (array_keys($this->option_mapping) as $old_key) {
            if (delete_option($old_key)) {
                $results['options_deleted']++;
            }
        }
        
        // Limit deletion to the checked objects and keys the importer recognizes.
        foreach ($post_ids as $post_id) {
            foreach (array_keys($this->meta_mapping) as $key) {
                if (delete_post_meta($post_id, $key)) {
                    $results['meta_deleted']++;
                }
            }
        }

        // Delete old taxonomy meta option
        delete_option('praison_seo_taxonomy_meta');
        
        return $results;
    }
}

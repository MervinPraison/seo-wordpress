<?php
/**
 * AISEO Import/Export Class
 * 
 * Import from Yoast, Rank Math, AIOSEO, SEOPress and export AISEO metadata
 *
 * @package AISEO
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Import_Export {

    const SOURCE_COUNTS_CACHE = 'aiseo_migration_source_counts';
    const MAX_MIGRATION_BATCH = 250;

    private const BACKUP_VERSION = '1.3.0';
    private const BACKUP_ROBOTS = array(
        'robots_index' => array('_aiseo_noindex', array(null, '', '0', '1')),
        'robots_follow' => array('_aiseo_nofollow', array(null, '', '0', '1')),
        'legacy_robots_index' => array('_aiseo_robots_index', array(null, '', 'index', 'noindex')),
        'legacy_robots_follow' => array('_aiseo_robots_follow', array(null, '', 'follow', 'nofollow')),
    );
    
    /**
     * Get all public non-attachment post types as default scope for import/export.
     *
     * @return string[]
     */
    private function get_default_post_types() {
        $post_types = get_post_types(array('public' => true), 'names');
        $post_types = array_values(array_diff($post_types, array('attachment')));
        return !empty($post_types) ? $post_types : array('post', 'page');
    }

    /**
     * Export AISEO metadata in the requested format ('json' or 'csv').
     *
     * JSON return shape:
     *   array(
     *       'version'     => string,
     *       'exported_at' => string,
     *       'post_count'  => int,
     *       'posts'       => array,
     *   )
     *
     * CSV return shape:
     *   array(
     *       'format'      => 'csv',
     *       'csv'         => string,
     *       'post_count'  => int,
     *       'exported_at' => string,
     *   )
     *
     * @param string $format Export format ('json' or 'csv').
     * @param array  $args   Export query arguments, including batch_size and after_id for JSON pagination.
     * @return array|WP_Error Structured export payload or WP_Error.
     */
    public function export_to($format = 'json', $args = array()) {
        $format = strtolower(sanitize_key((string) $format));
        if ($format === '') {
            $format = 'json';
        }

        if ($format === 'json') {
            return $this->export_to_json($args);
        }

        if ($format === 'csv') {
            if (isset($args['batch_size']) || isset($args['after_id'])) {
                return new WP_Error('aiseo_export_batch', __('Paginated backups are available in JSON format.', 'seo-wordpress'));
            }
            $json_data = $this->export_to_json($args);
            if (is_wp_error($json_data)) {
                return $json_data;
            }
            return array(
                'format' => 'csv',
                'csv' => $this->format_posts_as_csv($json_data['posts']),
                'post_count' => (int) $json_data['post_count'],
                'exported_at' => $json_data['exported_at'],
            );
        }

        return new WP_Error('invalid_format', __('Unsupported export format. Supported formats: json, csv.', 'seo-wordpress'));
    }

    /**
     * Export one browser download batch within a fixed ID range.
     *
     * The high-water mark keeps newly created posts out of a download already in progress.
     * Changes to existing posts can still be reflected in later batches.
     *
     * @param string   $format     Export format.
     * @param int      $after_id   Last processed post ID.
     * @param int|null $through_id Highest ID from the initial request.
     * @return array|WP_Error
     */
    public function export_browser_batch($format, $after_id, $through_id = null) {
        global $wpdb;

        if (!current_user_can('manage_options')) {
            return new WP_Error('aiseo_export_permission', __('Paginated SEO backups require a site administrator.', 'seo-wordpress'));
        }

        if ($through_id === null) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Freeze the ID range at the start of this download.
            $through_id = (int) $wpdb->get_var("SELECT MAX(ID) FROM {$wpdb->posts}");
            if ($wpdb->last_error) {
                return new WP_Error('aiseo_export_read', __('Could not read posts for the SEO backup.', 'seo-wordpress'));
            }
        }

        $data = $this->export_to_json(array(
            'batch_size' => 100,
            'after_id' => $after_id,
            'through_id' => $through_id,
        ));
        if (is_wp_error($data)) {
            return $data;
        }

        if ($format === 'csv') {
            $data['csv'] = $this->format_posts_as_csv($data['posts']);
            unset($data['posts']);
        }

        return $data + array('through_id' => $through_id);
    }

    /**
     * Count distinct posts containing SEO metadata from each supported source plugin.
     *
     * Post metadata sources use a grouped query. AIOSEO can also use its own table.
     *
     * @param bool $cached Reuse recent counts for passive admin page loads.
     * @return array<string,int>
     */
    public function get_source_counts($cached = false) {
        global $wpdb;

        if ($cached) {
            $stored = get_transient(self::SOURCE_COUNTS_CACHE);
            if (is_array($stored)) {
                return $stored;
            }
        }

        $counts = array('yoast' => 0, 'rankmath' => 0, 'aioseo' => 0, 'seopress' => 0, 'praison' => 0);
        $sets = self::established_source_fields();
        $sets['praison'] = array('_praison_seo_title', '_praison_seo_description', '_praison_seo_keywords', '_praison_seo_canonical');
        $cases = array();
        $values = array();
        $all_keys = array();
        foreach ($sets as $source => $mapping) {
            $keys = self::mapped_source_keys($mapping);
            $cases[] = 'WHEN pm.meta_key IN (' . implode(', ', array_fill(0, count($keys), '%s')) . ') THEN %s';
            $values = array_merge($values, $keys, array($source));
            $all_keys = array_merge($all_keys, $keys);
        }
        $post_types = $this->get_default_post_types();
        $statuses = $this->migration_post_statuses();
        $case_sql = implode(' ', $cases);
        $keys_sql = implode(', ', array_fill(0, count($all_keys), '%s'));
        $types_sql = implode(', ', array_fill(0, count($post_types), '%s'));
        $statuses_sql = implode(', ', array_fill(0, count($statuses), '%s'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter -- SQL fragments contain fixed expressions and placeholders. Every key, status, and type is bound.
        $rows = $wpdb->get_results($wpdb->prepare(
            "SELECT CASE {$case_sql} END AS source, COUNT(DISTINCT pm.post_id) AS post_count
            FROM {$wpdb->postmeta} AS pm INNER JOIN {$wpdb->posts} AS p ON p.ID = pm.post_id
            WHERE pm.meta_value <> '' AND pm.meta_key IN ({$keys_sql})
                AND p.post_type IN ({$types_sql}) AND p.post_status IN ({$statuses_sql})
            GROUP BY source",
            array_merge($values, $all_keys, $post_types, $statuses)
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, PluginCheck.Security.DirectDB.UnescapedDBParameter

        if (is_array($rows)) {
            foreach ($rows as $row) {
                if (isset($row->source, $counts[$row->source])) {
                    $counts[$row->source] = (int) $row->post_count;
                }
            }
        }

        $counts['aioseo'] = iterator_count($this->get_aioseo_source_posts($this->get_default_post_types()));
        foreach (self::additional_sources() as $source => $settings) {
            $counts[$source] = iterator_count($this->get_mapped_source_posts($settings['fields'], 'any', $source));
        }

        if ($cached) {
            set_transient(self::SOURCE_COUNTS_CACHE, $counts, MINUTE_IN_SECONDS);
        }

        return $counts;
    }

    /** Source labels and storage mappings for the post metadata importers. */
    public static function additional_sources() {
        return array(
            'seo-framework' => array(
                'label' => __('The SEO Framework', 'seo-wordpress'),
                'desc' => __('Titles, descriptions, canonicals, social text, and indexing restrictions.', 'seo-wordpress'),
                'fields' => array(
                    'meta_title' => '_genesis_title',
                    'meta_description' => '_genesis_description',
                    'canonical_url' => '_genesis_canonical_uri',
                    'robots_index' => '_genesis_noindex',
                    'robots_follow' => '_genesis_nofollow',
                    'og_title' => '_open_graph_title',
                    'og_description' => '_open_graph_description',
                    'twitter_title' => '_twitter_title',
                    'twitter_description' => '_twitter_description',
                ),
            ),
            'slim-seo' => array(
                'label' => __('Slim SEO', 'seo-wordpress'),
                'desc' => __('Titles, descriptions, canonicals, and noindex settings.', 'seo-wordpress'),
                'fields' => array(
                    'meta_title' => array('slim_seo', 'title'),
                    'meta_description' => array('slim_seo', 'description'),
                    'canonical_url' => array('slim_seo', 'canonical'),
                    'robots_index' => array('slim_seo', 'noindex'),
                ),
            ),
            'smartcrawl' => array(
                'label' => __('SmartCrawl', 'seo-wordpress'),
                'desc' => __('Titles, descriptions, canonicals, focus keywords, social text, and indexing restrictions.', 'seo-wordpress'),
                'fields' => array(
                    'meta_title' => '_wds_title',
                    'meta_description' => '_wds_metadesc',
                    'canonical_url' => '_wds_canonical',
                    'focus_keyword' => '_wds_focus-keywords',
                    'robots_index' => '_wds_meta-robots-noindex',
                    'robots_follow' => '_wds_meta-robots-nofollow',
                    'og_title' => array('_wds_opengraph', 'title'),
                    'og_description' => array('_wds_opengraph', 'description'),
                    'twitter_title' => array('_wds_twitter', 'title'),
                    'twitter_description' => array('_wds_twitter', 'description'),
                ),
            ),
            'surerank' => array(
                'label' => __('SureRank', 'seo-wordpress'),
                'desc' => __('Saved search and social text, canonicals, and robots directives.', 'seo-wordpress'),
                'fields' => array(
                    'meta_title' => array('surerank_settings_general', 'page_title'),
                    'meta_description' => array('surerank_settings_general', 'page_description'),
                    'canonical_url' => array('surerank_settings_general', 'canonical_url'),
                    'robots_index' => 'surerank_settings_post_no_index',
                    'robots_follow' => 'surerank_settings_post_no_follow',
                    'robots_archive' => 'surerank_settings_post_no_archive',
                    'og_title' => array('surerank_settings_social', 'facebook_title'),
                    'og_description' => array('surerank_settings_social', 'facebook_description'),
                    'twitter_title' => array('surerank_settings_social', 'twitter_title'),
                    'twitter_description' => array('surerank_settings_social', 'twitter_description'),
                ),
            ),
        );
    }

    /** Slugs available for a metadata preview and reported import. */
    public static function metadata_sources() {
        return array_merge(array('yoast', 'rankmath', 'aioseo', 'seopress'), array_keys(self::additional_sources()));
    }

    /** Include editorial statuses independently of their search visibility. */
    private function migration_post_statuses($published_only = false) {
        return $published_only ? array('publish') : array_values(get_post_stati(array('internal' => false)));
    }

    /**
     * Front-end category and language filters can alter WP_Query even with suppress_filters.
     * Walk eligible IDs directly. apply_source_posts checks edit_post for each candidate.
     *
     * @return Generator<int,int[],void,array|WP_Error|null>
     */
    private function source_id_batches($post_types, $keys, $published_only, $has_aioseo_table = false, $page = null) {
        global $wpdb;

        $statuses = $this->migration_post_statuses($published_only);
        if (!$post_types || !$keys || !$statuses) {
            return;
        }
        $table = esc_sql($wpdb->prefix . 'aioseo_posts');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Bounded read of fixed tables with bound source keys, types and statuses. WP 5.4 lacks identifier placeholders.
        $types_sql = implode(', ', array_fill(0, count($post_types), '%s'));
        $statuses_sql = implode(', ', array_fill(0, count($statuses), '%s'));
        $keys = array_values($keys);
        $keys_sql = implode(', ', array_fill(0, count($keys), '%s'));
        if (!$has_aioseo_table) {
            $has_meta = $wpdb->get_var($wpdb->prepare(
                // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The generated list contains one placeholder per source key.
                "SELECT 1 FROM {$wpdb->postmeta} WHERE meta_key IN ({$keys_sql}) AND meta_value <> '' LIMIT 1",
                $keys
            ));
            if ($wpdb->last_error) {
                return new WP_Error('aiseo_import_read', __('Could not read source metadata.', 'seo-wordpress'));
            }
            if (!$has_meta) {
                return;
            }
        }
        $modern_sql = $has_aioseo_table ? " OR EXISTS (SELECT 1 FROM `{$table}` AS a WHERE a.post_id = p.ID)" : '';
        $cursor = $page['after_id'] ?? 0;
        $batch_size = $page['batch_size'] ?? 100;
        $query_limit = $page ? $batch_size + 1 : $batch_size;
        do {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The optional EXISTS uses a fixed expression and table name. Each generated placeholder is bound.
            $post_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} AS p
                WHERE p.ID > %d AND p.post_type IN ({$types_sql}) AND p.post_status IN ({$statuses_sql})
                    AND (EXISTS (SELECT 1 FROM {$wpdb->postmeta} AS pm WHERE pm.post_id = p.ID
                        AND pm.meta_key IN ({$keys_sql}) AND pm.meta_value <> ''){$modern_sql})
                ORDER BY p.ID LIMIT %d",
                array_merge(array($cursor), $post_types, $statuses, $keys, array($query_limit))
            ));
            if ($wpdb->last_error) {
                return new WP_Error('aiseo_import_read', __('Could not read source metadata.', 'seo-wordpress'));
            }
            if ($page) {
                $ids = array_slice($post_ids, 0, $batch_size);
                if ($ids) {
                    yield array_map('intval', $ids);
                }
                return array(
                    'next_after_id' => $ids ? (int) end($ids) : $cursor,
                    'has_more' => count($post_ids) > $batch_size,
                );
            }
            if (!$post_ids) {
                return;
            }
            $cursor = (int) end($post_ids);
            yield array_map('intval', $post_ids);
        } while (count($post_ids) === $batch_size);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * Yield only posts with transferable fields so detection and import agree.
     *
     * @param array           $mapping  Saved metadata keys by AISEO field.
     * @param string|string[] $scope    Public post types to scan.
     * @return Generator<int,array<string,string>>
     */
    private function get_mapped_source_posts($mapping, $scope, $source = '', $report = false, $published_only = false, $page = null) {
        $types = $this->get_default_post_types();
        $types = in_array('any', (array) $scope, true) ? $types : array_values(array_intersect($types, (array) $scope));
        if (!$types) {
            return;
        }
        $keys = self::mapped_source_keys($mapping);
        $sure_rank_settings = $source === 'surerank' ? get_option('surerank_settings', array()) : array();
        $batches = $this->source_id_batches($types, $keys, $published_only, false, $page);
        foreach ($batches as $ids) {
            update_meta_cache('post', $ids);
            foreach ($ids as $id) {
                $fields = array();
                foreach ($mapping as $field => $location) {
                    $location = (array) $location;
                    $value = get_post_meta($id, $location[0], true);
                    if (isset($location['fallback'])) {
                        $fallback = get_post_meta($id, $location['fallback'], true);
                        if ($field === 'og_image' || $field === 'twitter_image') {
                            $value = $this->source_image($value, $fallback);
                        } elseif ($value === '' && ($source !== 'seopress'
                            || ($field === 'primary_product_category') === (get_post_type($id) === 'product'))) {
                            $value = $fallback;
                        }
                    }
                    if (in_array($location[0], array('rank_math_robots', '_yoast_wpseo_meta-robots-adv'), true)) {
                        if ($source === 'yoast') {
                            $value = explode(',', (string) $value);
                        }
                        $affirmative = array('robots_index' => 'index', 'robots_follow' => 'follow');
                        if (is_array($value) && in_array($location[1], $value, true)) {
                            $value = '1';
                        } elseif (isset($affirmative[$field]) && is_array($value) && in_array($affirmative[$field], $value, true)) {
                            $value = '0';
                        } else {
                            $value = '';
                        }
                    } elseif (isset($location[1])) {
                        if ($source === 'surerank' && $location[0] === 'surerank_settings_social' && is_array($value)
                            && strpos($field, 'twitter_') === 0
                            && !empty($value['twitter_same_as_facebook'] ?? $sure_rank_settings['social']['twitter_same_as_facebook'] ?? true)) {
                            $location[1] = str_replace('twitter_', 'facebook_', $location[1]);
                        }
                        $value = is_array($value) && empty($value['disabled']) ? ($value[$location[1]] ?? '') : '';
                    }
                    if ($value === null) {
                        if ($report) {
                            $fields[$field] = null;
                        }
                        continue;
                    }
                    if (!is_scalar($value) || (string) $value === '') {
                        continue;
                    }
                    if (in_array($field, self::robot_import_fields(), true)) {
                        if ($source === 'yoast' && $field === 'robots_index' && (string) $value === '2') {
                            $value = '0';
                        } elseif (($source === 'seopress' && $value === 'yes') || ($field === 'cornerstone' && $source === 'rankmath' && $value === 'on')) {
                            $value = '1';
                        } elseif ($source === 'surerank') {
                            if (!in_array($value, array('yes', 'no'), true)) {
                                continue;
                            }
                            $value = $value === 'yes' ? '1' : '0';
                        } elseif ((string) $value !== '1' && !($source === 'rankmath' && $value === '0')) {
                            continue;
                        }
                    }
                    $value = (string) $value;
                    if (in_array($field, array('meta_title', 'meta_description', 'og_title', 'og_description', 'twitter_title', 'twitter_description'), true)) {
                        $value = $this->expand_import_text($source, $value, $id);
                    }
                    if ($value === null) {
                        if ($report) {
                            $fields[$field] = null;
                        }
                        continue;
                    }
                    if ($source === 'seopress' && in_array($field, array('primary_category', 'primary_product_category'), true)
                        && in_array($value, array('0', 'none'), true)) {
                        continue;
                    }
                    if (($field === 'primary_category' && (!ctype_digit($value) || (int) $value < 1 || !has_category((int) $value, $id)
                            || (get_post_type($id) === 'product' && is_object_in_taxonomy('product', 'product_cat'))))
                        || ($field === 'primary_topic' && !AISEO_Breadcrumbs::assigned_topic($id, $value))
                        || ($field === 'primary_product_category' && !AISEO_Breadcrumbs::assigned_product_category($id, $value))) {
                        if ($report) {
                            $fields[$field] = null;
                        }
                        continue;
                    }
                    if ($field === 'focus_keyword') {
                        $value = explode(',', $value, 2)[0];
                    } elseif ($field === 'additional_keywords') {
                        $terms = explode(',', $value, 2);
                        $value = implode(', ', AISEO_Helpers::parse_additional_keywords($terms[1] ?? '', $terms[0]));
                        if ($value === '') {
                            continue;
                        }
                    }
                    $value = $field === 'canonical_url' ? $this->source_canonical($value) : $this->sanitize_import_meta_value($field, $value);
                    if ($value !== '') {
                        $fields[$field] = $value;
                    } elseif ($report) {
                        $fields[$field] = null;
                    }
                }
                if ($fields) {
                    yield (int) $id => $fields;
                }
            }
            $this->release_post_batch_cache($ids);
        }
        return $batches->getReturn();
    }

    /** Flatten source locations into the bounded scan query's allowlist. */
    private static function mapped_source_keys($mapping) {
        $keys = array();
        foreach ($mapping as $location) {
            $location = (array) $location;
            $keys[] = $location[0];
            if (isset($location['fallback'])) {
                $keys[] = $location['fallback'];
            }
        }
        return array_values(array_unique($keys));
    }

    /** Release this batch's local objects without flushing caches shared by other requests. */
    private function release_post_batch_cache($ids) {
        if (wp_using_ext_object_cache()) {
            if (function_exists('wp_cache_flush_runtime') && function_exists('wp_cache_supports') && wp_cache_supports('flush_runtime')) {
                wp_cache_flush_runtime();
            }
            return;
        }
        foreach ($ids as $id) {
            wp_cache_delete($id, 'posts');
            wp_cache_delete($id, 'post_meta');
        }
    }

    /** Saved field keys shared by preview and the explicit bulk migration workflow. */
    private static function established_source_fields() {
        return array(
            'yoast' => array(
                'primary_category' => '_yoast_wpseo_primary_category',
                'primary_topic' => '_yoast_wpseo_primary_topic',
                'primary_product_category' => '_yoast_wpseo_primary_product_cat',
                'meta_title' => '_yoast_wpseo_title', 'meta_description' => '_yoast_wpseo_metadesc',
                'focus_keyword' => '_yoast_wpseo_focuskw', 'canonical_url' => '_yoast_wpseo_canonical',
                'robots_index' => '_yoast_wpseo_meta-robots-noindex', 'robots_follow' => '_yoast_wpseo_meta-robots-nofollow',
                'og_title' => '_yoast_wpseo_opengraph-title', 'og_description' => '_yoast_wpseo_opengraph-description',
                'twitter_title' => '_yoast_wpseo_twitter-title', 'twitter_description' => '_yoast_wpseo_twitter-description',
                'og_image' => array('_yoast_wpseo_opengraph-image-id', 'fallback' => '_yoast_wpseo_opengraph-image'),
                'twitter_image' => array('_yoast_wpseo_twitter-image-id', 'fallback' => '_yoast_wpseo_twitter-image'),
                'robots_archive' => array('_yoast_wpseo_meta-robots-adv', 'noarchive'),
                'robots_snippet' => array('_yoast_wpseo_meta-robots-adv', 'nosnippet'),
                'robots_imageindex' => array('_yoast_wpseo_meta-robots-adv', 'noimageindex'),
                'breadcrumb_title' => '_yoast_wpseo_bctitle', 'cornerstone' => '_yoast_wpseo_is_cornerstone',
            ),
            'rankmath' => array(
                'meta_title' => 'rank_math_title', 'meta_description' => 'rank_math_description',
                'focus_keyword' => 'rank_math_focus_keyword', 'canonical_url' => 'rank_math_canonical_url',
                'robots_index' => array('rank_math_robots', 'noindex'), 'robots_follow' => array('rank_math_robots', 'nofollow'),
                'og_title' => 'rank_math_facebook_title', 'og_description' => 'rank_math_facebook_description',
                'twitter_title' => 'rank_math_twitter_title', 'twitter_description' => 'rank_math_twitter_description',
                'og_image' => array('rank_math_facebook_image_id', 'fallback' => 'rank_math_facebook_image'),
                'twitter_image' => array('rank_math_twitter_image_id', 'fallback' => 'rank_math_twitter_image'),
                'robots_archive' => array('rank_math_robots', 'noarchive'),
                'robots_snippet' => array('rank_math_robots', 'nosnippet'),
                'robots_imageindex' => array('rank_math_robots', 'noimageindex'),
                'max_snippet' => array('rank_math_advanced_robots', 'max-snippet'),
                'max_image_preview' => array('rank_math_advanced_robots', 'max-image-preview'),
                'max_video_preview' => array('rank_math_advanced_robots', 'max-video-preview'),
                'primary_category' => 'rank_math_primary_category', 'primary_topic' => 'rank_math_primary_topic',
                'primary_product_category' => 'rank_math_primary_product_cat',
                'breadcrumb_title' => 'rank_math_breadcrumb_title', 'cornerstone' => 'rank_math_pillar_content',
                'additional_keywords' => 'rank_math_focus_keyword',
            ),
            'seopress' => array(
                'meta_title' => '_seopress_titles_title', 'meta_description' => '_seopress_titles_desc',
                'focus_keyword' => '_seopress_analysis_target_kw', 'canonical_url' => '_seopress_robots_canonical',
                'robots_index' => '_seopress_robots_index', 'robots_follow' => '_seopress_robots_follow',
                'og_title' => '_seopress_social_fb_title', 'og_description' => '_seopress_social_fb_desc',
                'twitter_title' => '_seopress_social_twitter_title', 'twitter_description' => '_seopress_social_twitter_desc',
                'og_image' => array('_seopress_social_fb_img_attachment_id', 'fallback' => '_seopress_social_fb_img'),
                'twitter_image' => array('_seopress_social_twitter_img_attachment_id', 'fallback' => '_seopress_social_twitter_img'),
                'robots_snippet' => '_seopress_robots_snippet', 'robots_imageindex' => '_seopress_robots_imageindex',
                'primary_category' => array('_seopress_robots_primary_term_category', 'fallback' => '_seopress_robots_primary_cat'),
                'primary_topic' => '_seopress_robots_primary_term_topic',
                'breadcrumb_title' => '_seopress_robots_breadcrumbs',
                'primary_product_category' => array('_seopress_robots_primary_term_product_cat', 'fallback' => '_seopress_robots_primary_cat'),
                'additional_keywords' => '_seopress_analysis_target_kw',
            ),
        );
    }

    private function expand_import_text($source, $value, $post_id) {
        $converted = $this->convert_migration_template($source, $value, false, $has_variables, true);
        if ($converted === null || !$has_variables) {
            return $converted;
        }
        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            return null;
        }
        $content_tokens = array('%excerpt%', '%excerpt_only%', '%content%');
        foreach ($content_tokens as $token) {
            if ($post->post_password !== '' && strpos($converted, $token) !== false) {
                return null;
            }
        }

        $replacements = array(
            '%title%' => $post->post_title,
            '%sitename%' => get_bloginfo('name'),
            '%tagline%' => get_bloginfo('description'),
            '%sep%' => $this->migration_separator($source),
            '%page_number%' => '1',
            '%currentyear%' => wp_date('Y'),
        );
        if (strpos($converted, '%excerpt%') !== false || strpos($converted, '%content%') !== false) {
            $text = wp_strip_all_tags(strip_shortcodes($post->post_content));
            $replacements['%content%'] = AISEO_Helpers::truncate_text($text, 160);
            $replacements['%excerpt%'] = $post->post_excerpt !== '' ? $post->post_excerpt
                : ($source === 'aioseo' ? $replacements['%content%'] : wp_trim_words($text, 30, ''));
        }
        if (strpos($converted, '%excerpt_only%') !== false) {
            $replacements['%excerpt_only%'] = $post->post_excerpt;
        }
        if (strpos($converted, '%date%') !== false) {
            $replacements['%date%'] = get_the_date('', $post);
        }
        if (strpos($converted, '%author%') !== false) {
            $replacements['%author%'] = get_the_author_meta('display_name', (int) $post->post_author);
        }
        if (strpos($converted, '%categories%') !== false || strpos($converted, '%category%') !== false) {
            $categories = wp_get_post_categories($post_id, array('fields' => 'names'));
            $categories = is_wp_error($categories) ? array() : $categories;
            $replacements['%categories%'] = implode(', ', $categories);
            $replacements['%category%'] = reset($categories) ?: '';
        }
        if (strpos($converted, '%primary_category%') !== false) {
            $mappings = self::established_source_fields();
            $location = (array) ($mappings[$source]['primary_category'] ?? array());
            $primary_id = $location ? (int) get_post_meta($post_id, $location[0], true) : 0;
            $term = $primary_id && has_category($primary_id, $post_id) ? get_term($primary_id, 'category') : null;
            $replacements['%primary_category%'] = $term instanceof WP_Term ? $term->name : '';
        }

        // A saved post field represents the first page. Global titles retain runtime pagination.
        $converted = preg_replace('/[ \t]*%page%[ \t]*/', ' ', $converted);
        return trim(strtr($converted, $replacements));
    }

    /** Only translate variables with a known equivalent in the destination context. */
    private function convert_migration_template($source, $value, $term, &$has_variables = false, $post_context = false, $template_context = '') {
        $has_variables = false;
        $known = array(
            'sep' => '%sep%', 'sitename' => '%sitename%', 'sitetitle' => '%sitename%',
            'site_title' => '%sitename%', 'blog_title' => '%sitename%', 'separator_sa' => '%sep%', 'tagline' => '%tagline%',
            'sitedesc' => '%tagline%', 'site_tagline' => '%tagline%', 'site_description' => '%tagline%', 'blog_description' => '%tagline%',
            'page' => '%page%', 'paged' => '%page%',
        );
        $known += $term
            ? array('term_title' => '%term%', 'term' => '%term%', 'term_description' => '%term_description%',
                'taxonomy_title' => '%term%', 'taxonomy_description' => '%term_description%')
            : array('title' => '%title%', 'post_title' => '%title%', 'excerpt' => '%excerpt%', 'post_excerpt' => '%excerpt%');
        if ($post_context) {
            $known += array(
                'excerpt_only' => '%excerpt_only%', 'post_excerpt_only' => '%excerpt_only%', 'post_content' => '%content%',
                'currentyear' => '%currentyear%', 'current_year' => '%currentyear%', 'category' => $source === 'yoast' ? '%categories%' : '%category%',
                'categories' => '%categories%', 'primary_category' => '%primary_category%', 'author' => '%author%', 'name' => '%author%',
                'author_name' => '%author%', 'date' => '%date%', 'post_date' => '%date%',
                'page_number' => '%page_number%', 'pagenumber' => '%page_number%',
            );
        }
        $template_variables = array(
            'author' => array('name' => '%author%', 'author' => '%author%', 'author_name' => '%author%', 'author_bio' => '%author_bio%', 'user_description' => '%author_bio%'),
            'date' => array('date' => '%date%', 'archive_date' => '%date%'),
            'search' => array('searchphrase' => '%search%', 'search_query' => '%search%', 'search_term' => '%search%', 'search_keywords' => '%search%'),
            'archive' => array('archive_title' => '%archive_type%', 'cpt_plural' => '%archive_type%'),
        );
        $known += $template_variables[$template_context] ?? array();
        if ($source === 'yoast' && $template_context !== '') {
            $known['currentyear'] = '%currentyear%';
            if ($template_context === 'post') {
                $known += array('category' => '%categories%', 'author' => '%author%', 'name' => '%author%', 'date' => '%date%');
                if (strpos($value, '%%cf_') !== false) {
                    foreach ((new AISEO_Title_Templates())->get_public_fields() as $key) {
                        $known['cf_' . $key] = '%field_' . $key . '%';
                    }
                }
            }
        }
        $patterns = array(
            'yoast' => '/%%([^%]+)%%/',
            'rankmath' => '/%([a-z][a-z0-9_]*(?:[(][^%]*[)])?)%/i',
            'seopress' => '/%%([^%]+)%%/',
            'aioseo' => '/(?<![\w#])#([a-z][a-z0-9_]*)\b/',
            'smartcrawl' => '/%%([^%]+)%%/',
            'surerank' => '/%([^%\s]+)%/',
        );
        if ($source === 'surerank') {
            $known = array('site_name' => '%sitename%', 'separator' => '%sep%', 'tagline' => '%tagline%');
            // Post content and excerpts can depend on rendered builder output.
            $known += $term
                ? array('title' => '%term%', 'term_title' => '%term%', 'excerpt' => '%term_description%', 'term_description' => '%term_description%')
                : array('title' => '%title%');
        }
        if (!isset($patterns[$source])) {
            return preg_match('/%%[^%]+%%|\{\{[^}]+\}\}/', $value) ? null : $value;
        }
        if ($source === 'aioseo') {
            // Only documented smart tags are special. Ordinary prose hashtags remain literal.
            $tags = array(
                'alt_tag', 'archive_date', 'archive_title', 'attachment_caption', 'attachment_description',
                'author_link', 'author_link_alt', 'author_bio', 'author_name', 'author_first_name',
                'author_last_name', 'author_url', 'blog_description', 'blog_link', 'blog_title',
                'category', 'categories', 'category_link', 'category_link_alt', 'current_date', 'current_day',
                'current_month', 'current_year', 'custom_field', 'description', 'event_start_date', 'event_end_date',
                'featured_image', 'featured_image_url', 'page_number', 'parent_title', 'permalink',
                'post_content', 'post_date', 'post_date_w3c', 'post_modified_date', 'post_modified_date_w3c',
                'post_day', 'post_excerpt', 'post_excerpt_only', 'post_month', 'post_year', 'post_link', 'post_link_alt', 'post_title',
                'search_term', 'separator_sa', 'site_description', 'site_link', 'site_link_alt', 'site_title',
                'tagline', 'tax_name', 'tax_parent_name', 'taxonomy_description', 'taxonomy_title',
            );
        } else {
            $tags = null;
        }
        $unsupported = false;
        $converted = preg_replace_callback($patterns[$source], static function ($match) use ($known, $tags, &$unsupported, &$has_variables) {
            if ($tags !== null && !in_array($match[1], $tags, true)) {
                return $match[0];
            }
            $has_variables = true;
            if (!isset($known[$match[1]])) {
                $unsupported = true;
                return $match[0];
            }
            return $known[$match[1]];
        }, $value);
        return $unsupported ? null : $converted;
    }

    private function migration_separator($source) {
        if ($source === 'yoast') {
            $options = (array) get_option('wpseo_titles', array());
            $separators = array(
                'sc-dash' => '-', 'sc-ndash' => '–', 'sc-mdash' => '—', 'sc-middot' => '·',
                'sc-bull' => '•', 'sc-star' => '*', 'sc-smstar' => '⋆', 'sc-pipe' => '|',
                'sc-tilde' => '~', 'sc-laquo' => '«', 'sc-raquo' => '»', 'sc-lt' => '<', 'sc-gt' => '>',
            );
            return $separators[$options['separator'] ?? ''] ?? '-';
        }
        if ($source === 'rankmath') {
            $options = (array) get_option('rank-math-options-titles', array());
            return sanitize_text_field($options['title_separator'] ?? '-');
        }
        if ($source === 'seopress') {
            $options = (array) get_option('seopress_titles_option_name', array());
            return sanitize_text_field($options['seopress_titles_sep'] ?? '-');
        }
        if ($source === 'aioseo') {
            $options = get_option('aioseo_options', '');
            $options = is_string($options) ? json_decode($options, true) : $options;
            $separator = $options['searchAppearance']['global']['separator'] ?? '»';
            return is_string($separator) ? html_entity_decode($separator, ENT_QUOTES, 'UTF-8') : '»';
        }
        if ($source === 'surerank') {
            $options = get_option('surerank_settings', array());
            $separator = $options['general']['separator'] ?? '';
            return is_string($separator) && $separator !== '' ? sanitize_text_field($separator) : '-';
        }
        return '-';
    }

    /**
     * Export AISEO metadata to JSON
     *
     * @param array $args Export arguments
     * @return array|WP_Error Export data or error
     */
    public function export_to_json($args = []) {
        $defaults = [
            'post_type' => $this->get_default_post_types(),
            'post_status' => 'any',
            'posts_per_page' => -1,
            'include_posts' => []
        ];
        
        $args = wp_parse_args($args, $defaults);
        
        $query_args = [
            'post_type' => $args['post_type'],
            'post_status' => $args['post_status'],
            'posts_per_page' => $args['posts_per_page'],
            'fields' => 'ids',
            'no_found_rows' => true,
        ];
        
        if (!empty($args['include_posts'])) {
            $query_args['post__in'] = $args['include_posts'];
        }
        
        $batch = null;
        if (isset($args['batch_size']) || isset($args['after_id'])) {
            $batch = $this->export_id_batch($args);
            if (is_wp_error($batch)) {
                return $batch;
            }
            $post_ids = $batch['ids'];
            unset($batch['ids']);
        } else {
            $post_ids = get_posts($query_args);
        }

        if (!$batch && empty($post_ids)) {
            return new WP_Error('no_posts', __('No posts found to export', 'seo-wordpress'));
        }
        
        $export_data = [
            'version' => self::BACKUP_VERSION,
            'exported_at' => current_time('mysql'),
            'post_count' => count($post_ids),
            'posts' => []
        ];
        
        foreach ($post_ids as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                continue;
            }

            $post = get_post($post_id);
            if (!$post) {
                continue;
            }
            
            $export_data['posts'][] = [
                'post_id' => $post_id,
                'post_title' => $post->post_title,
                'post_type' => $post->post_type,
                'saved_robots' => $this->export_saved_robots($post_id),
                'metadata' => [
                    'meta_title' => get_post_meta($post_id, '_aiseo_meta_title', true),
                    'meta_description' => get_post_meta($post_id, '_aiseo_meta_description', true),
                    'focus_keyword' => get_post_meta($post_id, '_aiseo_focus_keyword', true),
                    'canonical_url' => get_post_meta($post_id, '_aiseo_canonical_url', true),
                    'og_title' => get_post_meta($post_id, '_aiseo_og_title', true),
                    'og_description' => get_post_meta($post_id, '_aiseo_og_description', true),
                    'twitter_title' => get_post_meta($post_id, '_aiseo_twitter_title', true),
                    'twitter_description' => get_post_meta($post_id, '_aiseo_twitter_description', true),
                ] + $this->export_migrated_post_fields($post)
            ];
        }

        if (!$batch && empty($export_data['posts'])) {
            return new WP_Error('no_posts', __('No posts found to export', 'seo-wordpress'));
        }

        $export_data['post_count'] = count($export_data['posts']);
        return $export_data + ($batch ?? array());
    }

    /** Save per-post rules independently of post type and WooCommerce policies. */
    private function export_saved_robots($post_id) {
        $saved = array();
        foreach (self::BACKUP_ROBOTS as $field => list($key, $allowed)) {
            $value = metadata_exists('post', $post_id, $key) ? get_post_meta($post_id, $key, true) : null;
            if (($field === 'robots_index' || $field === 'robots_follow') && (is_bool($value) || is_int($value))) {
                $value = (string) (int) $value;
            }
            $saved[$field] = in_array($value, $allowed, true) ? $value : null;
        }
        return $saved;
    }

    /** Require a complete, allowlisted state before applying a new-format row. */
    private function valid_saved_robots($state) {
        if (!is_array($state)) {
            return false;
        }
        foreach (self::BACKUP_ROBOTS as $field => list($key, $allowed)) {
            if (!array_key_exists($field, $state) || !in_array($state[$field], $allowed, true)) {
                return false;
            }
        }
        return true;
    }

    /** Include optional migrated fields only when they were stored on the post. */
    private function export_migrated_post_fields($post) {
        $fields = array(
            'additional_keywords', 'primary_topic', 'breadcrumb_title', 'cornerstone', 'og_image', 'twitter_image',
            'robots_archive', 'robots_snippet', 'robots_imageindex', 'max_snippet', 'max_image_preview', 'max_video_preview',
        );
        $fields[] = $post->post_type === 'product' && is_object_in_taxonomy('product', 'product_cat')
            ? 'primary_product_category' : 'primary_category';
        $saved = array();
        foreach ($fields as $field) {
            $key = $this->allowed_import_meta_key($field);
            if (metadata_exists('post', $post->ID, $key)) {
                $saved[$field] = get_post_meta($post->ID, $key, true);
            }
        }
        return $saved;
    }

    /** Read one ordered page of IDs without front-end query filters or offset drift. */
    private function export_id_batch($args) {
        global $wpdb;

        // The cursor can cross posts the actor cannot edit. Limit this paginated view to site administrators.
        if (!current_user_can('manage_options')) {
            return new WP_Error('aiseo_export_permission', __('Paginated SEO backups require a site administrator.', 'seo-wordpress'));
        }
        $batch_size = filter_var($args['batch_size'] ?? null, FILTER_VALIDATE_INT, array('options' => array(
            'min_range' => 1, 'max_range' => self::MAX_MIGRATION_BATCH,
        )));
        $after_id = filter_var($args['after_id'] ?? 0, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
        $through_id = filter_var($args['through_id'] ?? PHP_INT_MAX, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
        if ($batch_size === false || $after_id === false || $through_id === false || $through_id < $after_id
            || !empty($args['include_posts']) || (int) $args['posts_per_page'] !== -1) {
            return new WP_Error('aiseo_export_batch', __('Supply a batch size from 1 to 250 and a nonnegative cursor without another post limit.', 'seo-wordpress'));
        }

        $types = $args['post_type'] === 'any' ? $this->get_default_post_types() : (array) $args['post_type'];
        $statuses = $args['post_status'] === 'any' ? $this->migration_post_statuses() : (array) $args['post_status'];
        if (!$types || !$statuses) {
            return new WP_Error('aiseo_export_scope', __('Select a post type and status to export.', 'seo-wordpress'));
        }

        $types_sql = implode(', ', array_fill(0, count($types), '%s'));
        $statuses_sql = implode(', ', array_fill(0, count($statuses), '%s'));
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Bounded export scan with one bound value per generated placeholder.
        $ids = $wpdb->get_col($wpdb->prepare(
            "SELECT ID FROM {$wpdb->posts}
            WHERE ID > %d AND ID <= %d AND post_type IN ({$types_sql}) AND post_status IN ({$statuses_sql})
            ORDER BY ID LIMIT %d",
            array_merge(array($after_id, $through_id), $types, $statuses, array($batch_size + 1))
        ));
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        if ($wpdb->last_error) {
            return new WP_Error('aiseo_export_read', __('Could not read posts for the SEO backup.', 'seo-wordpress'));
        }
        $has_more = count($ids) > $batch_size;
        $ids = array_map('intval', array_slice($ids, 0, $batch_size));

        return array(
            'ids' => $ids,
            'next_after_id' => $ids ? (int) end($ids) : $after_id,
            'has_more' => $has_more,
        );
    }
    
    /**
     * Format exported post rows as a CSV string.
     *
     * @param array $posts Exported post entries from export_to_json()['posts'].
     * @return string
     */
    private function format_posts_as_csv($posts) {
        $csv_data = "Post ID,Post Title,Post Type,Meta Title,Meta Description,Focus Keyword,Canonical URL,Robots Index,Robots Follow\n";

        foreach ($posts as $post) {
            $meta = isset($post['metadata']) && is_array($post['metadata']) ? $post['metadata'] : array();
            $post_id = $post['post_id'];
            $csv_data .= implode(',', array(
                AISEO_Helpers::escape_csv_cell(isset($post['post_id']) ? $post['post_id'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($post['post_title']) ? $post['post_title'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($post['post_type']) ? $post['post_type'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['meta_title']) ? $meta['meta_title'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['meta_description']) ? $meta['meta_description'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['focus_keyword']) ? $meta['focus_keyword'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['canonical_url']) ? $meta['canonical_url'] : ''),
                AISEO_Meta::post_is_noindex($post_id) ? 'noindex' : 'index',
                AISEO_Meta::post_is_nofollow($post_id) ? 'nofollow' : 'follow',
            )) . "\n";
        }

        return $csv_data;
    }

    /**
     * Export AISEO metadata to CSV
     *
     * @param array $args Export arguments
     * @return string|WP_Error CSV data or error
     */
    public function export_to_csv($args = []) {
        $json_data = $this->export_to_json($args);
        
        if (is_wp_error($json_data)) {
            return $json_data;
        }
        
        return $this->format_posts_as_csv($json_data['posts']);
    }
    
    /**
     * Import AISEO metadata from JSON
     *
     * @param array $import_data Import data
     * @param array $options Import options
     * @return array Import results
     */
    public function import_from_json($import_data, $options = []) {
        $defaults = [
            'overwrite' => false,
            'skip_existing' => false
        ];
        
        $options = wp_parse_args($options, $defaults);
        
        if (empty($import_data['posts']) || !is_array($import_data['posts'])) {
            return new WP_Error('invalid_data', __('Invalid import data format', 'seo-wordpress'));
        }

        if (($import_data['version'] ?? null) === self::BACKUP_VERSION) {
            foreach ($import_data['posts'] as $post_data) {
                if (!is_array($post_data) || !$this->valid_saved_robots($post_data['saved_robots'] ?? null)) {
                    return new WP_Error('aiseo_backup_robots', __('This backup is missing valid saved indexing rules. No posts were restored.', 'seo-wordpress'));
                }
            }
        }
        
        $apply = function () use ($import_data, $options) {
            return $this->restore_import_rows($import_data['posts'], $options);
        };
        return class_exists('AISEO_Core') ? AISEO_Core::with_migration_cache_flush($apply) : $apply();
    }

    private function restore_import_rows($posts, $options) {
        $results = array(
            'success' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => array(),
        );
        $any_update = false;
        foreach ($posts as $post_data) {
            if (!is_array($post_data)) {
                $results['failed']++;
                $results['errors'][] = __('Invalid post entry in import data', 'seo-wordpress');
                continue;
            }
            if (!isset($post_data['post_id']) || !isset($post_data['metadata']) || !is_array($post_data['metadata'])) {
                $results['failed']++;
                $results['errors'][] = __('Missing post_id or metadata in import data', 'seo-wordpress');
                continue;
            }
            
            $post_id = filter_var($post_data['post_id'], FILTER_VALIDATE_INT, array('options' => array('min_range' => 1)));
            if ($post_id === false) {
                $results['failed']++;
                $results['errors'][] = __('A backup entry must have a positive post ID.', 'seo-wordpress');
                continue;
            }
            $post = get_post($post_id);

            if (!$post || !current_user_can('edit_post', $post_id)) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('You are not allowed to edit post %d.', 'seo-wordpress'),
                    $post_id
                );
                continue;
            }
            if (isset($post_data['post_type']) && $post_data['post_type'] !== $post->post_type) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('The backup post type does not match post %d.', 'seo-wordpress'),
                    $post_id
                );
                continue;
            }

            $has_saved_robots = array_key_exists('saved_robots', $post_data);
            if ($has_saved_robots && !$this->valid_saved_robots($post_data['saved_robots'])) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('The saved indexing rules for post %d are invalid. No fields on this post were restored.', 'seo-wordpress'),
                    $post_id
                );
                continue;
            }

            $outcomes = $this->write_migration_post($post_id, function () use ($post, $post_data, $options, $has_saved_robots) {
                $metadata = $post_data['metadata'];
                $state = $has_saved_robots ? $post_data['saved_robots'] : null;
                return $this->restore_post_fields($post, $metadata, $options, $state);
            });
            $updated = $outcomes['updated'] ?? false;
            $failed = $outcomes['failed'] ?? true;
            if ($failed) {
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('Could not restore all of the requested fields on post %d.', 'seo-wordpress'),
                    $post_id
                );
            }
            $any_update = $any_update || $updated;
            $results[$failed ? 'failed' : ($updated ? 'success' : 'skipped')]++;
        }

        if ($any_update) {
            $this->invalidate_dashboard();
        }
        $results['imported'] = $results['success'];
        $results['count'] = $results['success'];
        
        return $results;
    }
    
    private function restore_post_fields($post, $metadata, $options, $saved_robots) {
        $post_id = $post->ID;
        $overwrite = $options['overwrite'] && !$options['skip_existing'];
        $updated = false;
        $failed = false;
        wp_cache_delete($post_id, 'post_meta');

        if ($saved_robots !== null) {
            $robots = $this->restore_saved_robots($post_id, $saved_robots, $overwrite);
            $updated = $robots['updated'];
            $failed = $robots['failed'];
        }

        $product = $post->post_type === 'product' && is_object_in_taxonomy('product', 'product_cat');
        foreach ($metadata as $key => $value) {
            $key = sanitize_key($key);
            if ($saved_robots !== null && isset(self::BACKUP_ROBOTS[$key])) {
                continue;
            }
            $legacy = self::BACKUP_ROBOTS['legacy_' . $key][0] ?? null;
            if (!$overwrite && $legacy !== null && metadata_exists('post', $post_id, $legacy)) {
                continue;
            }
            $meta_key = $this->allowed_import_meta_key($key);
            if (!$meta_key) {
                continue;
            }

            if (!is_scalar($value)) {
                continue;
            }
            $raw_value = is_bool($value) ? (string) (int) $value : (string) $value;
            $value = $this->sanitize_import_meta_value($key, $raw_value);
            if ($value === '' && ($raw_value !== '' || !$options['overwrite'])) {
                continue;
            }
            if (($key === 'primary_product_category' && !$product) || ($key === 'primary_category' && $product
                && array_key_exists('primary_product_category', $metadata))) {
                continue;
            }
            if ($value !== '' && $value !== '0') {
                if (in_array($key, array('primary_category', 'primary_product_category'), true)
                    && ($product ? !AISEO_Breadcrumbs::assigned_product_category($post_id, $value)
                        : (!ctype_digit($value) || !has_category((int) $value, $post_id)))) {
                    continue;
                }
                if ($key === 'primary_topic' && !AISEO_Breadcrumbs::assigned_topic($post_id, $value)) {
                    continue;
                }
            }
            $existing = get_post_meta($post_id, $meta_key, true);
            if ($existing === $value) {
                continue;
            }
            $outcome = self::import_field_outcome($value, $existing, metadata_exists('post', $post_id, $meta_key), $overwrite);
            if ($outcome === 'changed') {
                $outcome = AISEO_Migration_Write_Lock::write_post_field($post_id, $meta_key, $value, $overwrite, false);
            }
            $updated = $updated || $outcome === 'changed';
            $failed = $failed || $outcome === 'failed';
        }

        return array('updated' => $updated, 'failed' => $failed);
    }

    /** Restore modern and legacy keys together, preserving saved destination choices by default. */
    private function restore_saved_robots($post_id, $state, $overwrite) {
        $updated = false;
        $failed = false;
        foreach (array('robots_index', 'robots_follow') as $field) {
            $legacy = 'legacy_' . $field;
            $pair = array($field, $legacy);
            $existing = array();
            foreach ($pair as $name) {
                $key = self::BACKUP_ROBOTS[$name][0];
                $existing[$name] = metadata_exists('post', $post_id, $key) ? get_post_meta($post_id, $key, true) : null;
            }
            if (!$overwrite && ($existing[$pair[0]] !== null || $existing[$pair[1]] !== null)) {
                continue;
            }
            // Install a saved restriction before changing the alternate key.
            if (in_array($state[$legacy], array('noindex', 'nofollow'), true)) {
                $pair = array($legacy, $field);
            }
            foreach ($pair as $name) {
                $value = $state[$name];
                if ($existing[$name] === $value) {
                    continue;
                }
                $key = self::BACKUP_ROBOTS[$name][0];
                if ($value === null) {
                    $outcome = delete_post_meta($post_id, $key) ? 'changed' : 'failed';
                } else {
                    $outcome = AISEO_Migration_Write_Lock::write_post_field($post_id, $key, $value, $overwrite, false);
                }
                if ($outcome === 'failed') {
                    $failed = true;
                    break;
                }
                if ($outcome === 'preserved') {
                    break;
                }
                $updated = $updated || $outcome === 'changed';
            }
        }
        return array('updated' => $updated, 'failed' => $failed);
    }

    /** Import saved Yoast search and social metadata. */
    public function import_from_yoast($options = array()) {
        return $this->migrate_metadata('yoast', $options);
    }

    /** Import saved Rank Math search and social metadata. */
    public function import_from_rankmath($options = array()) {
        return $this->migrate_metadata('rankmath', $options);
    }

    /** Import saved All in One SEO search and social metadata. */
    public function import_from_aioseo($options = array()) {
        return $this->migrate_metadata('aioseo', $options);
    }

    /** Apply normalized fields from a source generator using the same overwrite and capability checks. */
    private function apply_source_posts($posts, $options) {
        if (!empty($options['dry_run']) || !class_exists('AISEO_Core')) {
            return $this->process_source_posts($posts, $options);
        }
        return AISEO_Core::with_migration_cache_flush(function () use ($posts, $options) {
            return $this->process_source_posts($posts, $options);
        });
    }

    private function process_source_posts($posts, $options) {
        $limit = (int) $options['limit'];
        $results = array('success' => 0, 'skipped' => 0, 'failed' => 0, 'imported_fields' => array());
        $preview = !empty($options['dry_run']);
        if (isset($options['batch_size'])) {
            $results['review_items'] = array();
        }
        $processed = 0;
        foreach ($posts as $post_id => $fields) {
            $processed++;
            if ($processed % 1000 === 0 && is_callable($options['progress'] ?? null)) {
                $options['progress']($processed);
            }
            if (current_user_can('edit_post', $post_id)) {
                $process = function () use ($post_id, $fields, $options, $preview, &$results) {
                    return $this->migrate_post_fields($post_id, $fields, $options, $preview, $results);
                };
                $outcome = $preview ? $process() : $this->write_migration_post($post_id, $process);
                $results[$outcome ?? 'failed']++;
                if ($outcome === null && !empty($options['report'])) {
                    $this->record_import_outcome($results, 'post', $post_id, 'destination_busy', 'failed');
                }
            } else {
                $results['failed']++;
                if (!empty($options['report'])) {
                    $this->record_import_outcome($results, 'post', $post_id, 'permissions', 'failed');
                }
            }
            if ($limit > 0 && $processed >= $limit) {
                break;
            }
        }
        if (!$preview && $results['imported_fields']) {
            $this->invalidate_dashboard();
        }
        $scan = $posts->valid() ? null : $posts->getReturn();
        if (is_wp_error($scan)) {
            return $scan;
        }
        return $results + ($scan ?? array());
    }

    private function migrate_post_fields($post_id, $fields, $options, $preview, &$results) {
        if (!$preview) {
            wp_cache_delete($post_id, 'post_meta');
        }
        $changed = false;
        $failed = false;
        foreach ($fields as $key => $value) {
            if (isset($options['only_fields']) && !isset($options['only_fields'][$key])) {
                continue;
            }
            $meta_key = $this->allowed_import_meta_key($key);
            if (!$meta_key) {
                if ($value === null && !empty($options['report'])) {
                    $this->record_import_outcome($results, 'post', $post_id, $key, 'review');
                }
                continue;
            }
            $existing = get_post_meta($post_id, $meta_key, true);
            $fill_blank = !in_array($key, array_merge(array('primary_category', 'primary_product_category', 'primary_topic'), self::robot_import_fields()), true);
            $protected = $fill_blank ? $existing !== '' : metadata_exists('post', $post_id, $meta_key);
            $outcome = self::import_field_outcome($value, $existing, $protected, $options['overwrite']);
            if ($outcome === 'changed' && !$preview) {
                $outcome = AISEO_Migration_Write_Lock::write_post_field($post_id, $meta_key, $value, $options['overwrite'], $fill_blank);
            }
            if ($outcome === 'changed') {
                $changed = true;
                $results['imported_fields'][$key] = ($results['imported_fields'][$key] ?? 0) + 1;
            }
            $failed = $failed || $outcome === 'failed';
            if (!empty($options['report'])) {
                $this->record_import_outcome($results, 'post', $post_id, $key, $outcome);
            }
        }

        return $failed ? 'failed' : ($changed ? 'success' : 'skipped');
    }

    /** Refresh content health and counts after imports from any entry point. */
    private function invalidate_dashboard() {
        if (class_exists('AISEO_Core') && AISEO_Core::defer_migration_report_flush()) {
            return;
        }
        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');
    }

    private function write_migration_post($post_id, callable $apply) {
        return AISEO_Migration_Write_Lock::run('post-' . $post_id, static function () use ($post_id, $apply) {
            return class_exists('AISEO_Editorial_History')
                ? AISEO_Editorial_History::with_import_history($post_id, $apply)
                : $apply();
        });
    }

    private static function import_field_outcome($value, $existing, $protected, $overwrite) {
        if ($value === null) {
            return 'review';
        }
        if ($protected && $value === $existing) {
            return 'unchanged';
        }
        return $protected && !$overwrite ? 'preserved' : 'changed';
    }

    private function record_import_outcome(&$results, $kind, $id, $field, $outcome) {
        $key = $kind . '.' . $field;
        $results['fields'][$key][$outcome] = ($results['fields'][$key][$outcome] ?? 0) + 1;
        if (isset($results['review_items']) && $field !== 'permissions' && in_array($outcome, array('review', 'failed'), true)) {
            $results['review_items'][] = array('kind' => $kind, 'id' => $id, 'field' => $field, 'outcome' => $outcome);
        }
        if (count($results['examples'][$outcome] ?? array()) < 3) {
            $results['examples'][$outcome][] = array('kind' => $kind, 'id' => $id, 'field' => $field);
        }
    }

    /** Data read independently of whether the source plugin is active. */
    private static function term_source_fields() {
        return array(
            'yoast' => array(
                'title' => 'wpseo_title', 'description' => 'wpseo_desc', 'canonical' => 'wpseo_canonical',
                'og_title' => 'wpseo_opengraph-title', 'og_description' => 'wpseo_opengraph-description',
                'og_image' => array('wpseo_opengraph-image-id', 'fallback' => 'wpseo_opengraph-image'), 'noindex' => 'wpseo_noindex',
            ),
            'rankmath' => array(
                'title' => 'rank_math_title', 'description' => 'rank_math_description', 'canonical' => 'rank_math_canonical_url',
                'og_title' => 'rank_math_facebook_title', 'og_description' => 'rank_math_facebook_description',
                'og_image' => array('rank_math_facebook_image_id', 'fallback' => 'rank_math_facebook_image'), 'noindex' => 'rank_math_robots',
                'nofollow' => 'rank_math_robots', 'noarchive' => 'rank_math_robots',
                'nosnippet' => 'rank_math_robots', 'noimageindex' => 'rank_math_robots',
            ),
            'seopress' => array(
                'title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc', 'canonical' => '_seopress_robots_canonical',
                'og_title' => '_seopress_social_fb_title', 'og_description' => '_seopress_social_fb_desc',
                'og_image' => array('_seopress_social_fb_img_attachment_id', 'fallback' => '_seopress_social_fb_img'), 'noindex' => '_seopress_robots_index',
                'nofollow' => '_seopress_robots_follow', 'noarchive' => '_seopress_robots_archive',
                'nosnippet' => '_seopress_robots_snippet', 'noimageindex' => '_seopress_robots_imageindex',
            ),
            'aioseo' => array(
                'title' => 'title', 'description' => 'description', 'canonical' => 'canonical_url',
                'og_title' => 'og_title', 'og_description' => 'og_description',
                'noindex' => 'robots_noindex', 'nofollow' => 'robots_nofollow', 'noarchive' => 'robots_noarchive',
                'nosnippet' => 'robots_nosnippet', 'noimageindex' => 'robots_noimageindex',
            ),
            'surerank' => array(
                'title' => array('surerank_settings_general', 'page_title'),
                'description' => array('surerank_settings_general', 'page_description'),
                'canonical' => array('surerank_settings_general', 'canonical_url'),
                'og_title' => array('surerank_settings_social', 'facebook_title'),
                'og_description' => array('surerank_settings_social', 'facebook_description'),
                'og_image' => array('surerank_settings_social', 'facebook_image_id'),
                'noindex' => 'surerank_settings_post_no_index',
                'nofollow' => 'surerank_settings_post_no_follow',
                'noarchive' => 'surerank_settings_post_no_archive',
            ),
        );
    }

    private function collect_source_terms($source, $mapping) {
        $taxonomies = get_taxonomies(array('public' => true), 'names');
        if (!$taxonomies) {
            return;
        }
        if ($source === 'aioseo') {
            return yield from $this->collect_aioseo_terms($taxonomies, $mapping);
        }
        if ($source === 'yoast') {
            $source_terms = (array) get_option('wpseo_taxonomy_meta', array());
            foreach (array_intersect_key($source_terms, $taxonomies) as $taxonomy => $terms) {
                foreach ((array) $terms as $term_id => $source_fields) {
                    $term = get_term((int) $term_id, $taxonomy);
                    if ($term instanceof WP_Term && is_array($source_fields)) {
                        yield array($term, $source_fields);
                    }
                }
            }
            return;
        }
        $keys = self::mapped_source_keys($mapping);
        $offset = 0;
        do {
            $terms = get_terms(array(
                'taxonomy' => array_values($taxonomies),
                'hide_empty' => false,
                'orderby' => 'term_id',
                'number' => 100,
                'offset' => $offset,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Read only selected source fields during an explicit migration.
                'meta_query' => array(array('key' => $keys, 'compare_key' => 'IN')),
            ));
            if (is_wp_error($terms)) {
                return $terms;
            }
            foreach ($terms as $term) {
                $fields = array();
                foreach ($keys as $key) {
                    $fields[$key] = get_term_meta($term->term_id, $key, true);
                }
                yield array($term, $fields);
            }
            $offset += count($terms);
        } while (count($terms) === 100);
    }

    /** Read Pro term metadata without requiring All in One SEO to be active. */
    private function collect_aioseo_terms($taxonomies, $mapping) {
        global $wpdb;
        $table = esc_sql($wpdb->prefix . 'aioseo_terms');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Read-only access to a fixed migration table and allowlisted columns on WordPress 5.4+.
        if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
            return;
        }
        $available = $wpdb->get_col("SHOW COLUMNS FROM `{$table}`");
        $fields = array_intersect(array_merge(array('robots_default'), array_values($mapping)), $available);
        if (!in_array('term_id', $available, true) || !$fields) {
            return new WP_Error('aiseo_aioseo_terms_read', __('Could not read the All in One SEO term table.', 'seo-wordpress'));
        }
        $columns = esc_sql('term_id, ' . implode(', ', $fields));
        $last_id = 0;
        do {
            $rows = $wpdb->get_results($wpdb->prepare(
                "SELECT {$columns} FROM `{$table}` WHERE term_id > %d ORDER BY term_id LIMIT 100",
                $last_id
            ), ARRAY_A);
            if ($wpdb->last_error) {
                return new WP_Error('aiseo_aioseo_terms_read', __('Could not read the All in One SEO term table.', 'seo-wordpress'));
            }
            foreach ($rows as $row) {
                $last_id = (int) $row['term_id'];
                $term = get_term($last_id);
                if (!$term instanceof WP_Term || !isset($taxonomies[$term->taxonomy])) {
                    continue;
                }
                if ((string) ($row['robots_default'] ?? '1') !== '0') {
                    $row = array_diff_key($row, array_flip(array('robots_noindex', 'robots_nofollow', 'robots_noarchive', 'robots_nosnippet', 'robots_noimageindex')));
                }
                yield array($term, $row);
            }
        } while (count($rows) === 100);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
    }

    private function normalize_term_source_field($source, $field, $value, $term, $separator) {
        if (strpos($field, 'no') === 0) {
            if ($source === 'rankmath') {
                if ($field === 'noindex' && is_array($value) && in_array('index', $value, true)) {
                    return false;
                }
                return is_array($value) && in_array($field, $value, true) ? true : '';
            }
            if ($source === 'yoast') {
                return $value === 'noindex' ? true : ($value === 'index' ? false : '');
            }
            if ($source === 'aioseo') {
                return (string) $value === '1' ? true : ((string) $value === '0' ? false : '');
            }
            if ($source === 'surerank') {
                return $value === 'yes' ? true : ($value === 'no' ? false : '');
            }
            return $value === 'yes' ? true : '';
        }
        if (!is_scalar($value) || (string) $value === '') {
            return '';
        }
        if ($field === 'canonical') {
            return $this->source_canonical($value) ?: null;
        }
        if ($field === 'og_image') {
            if ($source === 'surerank' && (string) $value === '0') {
                return '';
            }
            return wp_attachment_is_image(absint($value)) ? absint($value) : null;
        }
        $value = $this->convert_migration_template($source, (string) $value, true);
        if ($value === null) {
            return null;
        }
        $value = preg_replace('/[ \t]*%page%[ \t]*/', ' ', $value);
        $value = strtr($value, array(
            '%term%' => $term->name,
            '%term_description%' => wp_strip_all_tags($term->description),
            '%sitename%' => get_bloginfo('name'),
            '%tagline%' => get_bloginfo('description'),
            '%sep%' => $separator,
        ));
        return strpos($field, 'description') !== false ? sanitize_textarea_field($value) : sanitize_text_field($value);
    }

    private function migrate_terms($source, $mapping, $options, &$results) {
        $taxonomy_seo = new AISEO_Taxonomy_SEO();
        $terms = $this->collect_source_terms($source, $mapping);
        $stored = (array) get_option(AISEO_Taxonomy_SEO::OPTION_KEY, array());
        $separator = $this->migration_separator($source);
        $pending = array();
        foreach ($terms as list($term, $source_fields)) {
            $id = $term->term_id;
            if (!current_user_can('edit_term', $id)) {
                $this->record_import_outcome($results, 'term', $id, 'permissions', 'failed');
                continue;
            }
            $existing = (array) ($stored[$term->taxonomy][$id] ?? array());
            $changed = array();
            foreach ($mapping as $field => $location) {
                $location = (array) $location;
                $value = $source_fields[$location[0]] ?? '';
                if (isset($location[1])) {
                    $value = is_array($value) ? ($value[$location[1]] ?? '') : '';
                }
                if (isset($location['fallback'])) {
                    $image = $this->source_image($value, $source_fields[$location['fallback']] ?? '');
                    $value = $image !== null && $image !== '' ? (int) $image : $image;
                } else {
                    $value = $this->normalize_term_source_field($source, $field, $value, $term, $separator);
                }
                if ($value === '') {
                    continue;
                }
                $outcome = self::import_field_outcome($value, $existing[$field] ?? null, array_key_exists($field, $existing), $options['overwrite']);
                if ($outcome === 'changed') {
                    $changed[$field] = $value;
                } else {
                    $this->record_import_outcome($results, 'term', $id, $field, $outcome);
                }
            }
            if ($changed) {
                $pending[] = array($id, $term->taxonomy, $changed);
                if (count($pending) === 100) {
                    $this->save_term_batch($taxonomy_seo, $pending, $options, $results);
                    $pending = array();
                }
            }
        }
        if ($pending) {
            $this->save_term_batch($taxonomy_seo, $pending, $options, $results);
        }
        if (is_wp_error($terms->getReturn())) {
            $this->record_import_outcome($results, 'term', 0, 'source', 'failed');
        }
    }

    private function save_term_batch($taxonomy_seo, $pending, $options, &$results) {
        $outcomes = $options['dry_run'] ? array() : $taxonomy_seo->write_term_meta_batch($pending, $options['overwrite']);
        foreach ($pending as list($id, $taxonomy, $fields)) {
            $changed = false;
            foreach (array_keys($fields) as $field) {
                $outcome = $options['dry_run'] ? 'changed' : ($outcomes[$taxonomy][$id][$field] ?? 'failed');
                $this->record_import_outcome($results, 'term', $id, $field, $outcome);
                $changed = $changed || $outcome === 'changed';
            }
            $results['terms'] += (int) $changed;
        }
    }

    /** Read source title options consistently across template and indexing previews. */
    private function migration_title_options($source) {
        $source_options = array(
            'yoast' => 'wpseo_titles', 'rankmath' => 'rank-math-options-titles',
            'seopress' => 'seopress_titles_option_name', 'aioseo' => 'aioseo_options_dynamic',
        );
        $saved = get_option($source_options[$source], array());
        if ($source === 'aioseo') {
            $saved = is_string($saved) ? json_decode($saved, true) : $saved;
        }
        return is_array($saved) ? $saved : array();
    }

    /** Registered public scopes, keyed by destination template prefix. */
    private function migration_template_scopes() {
        $scopes = array();
        foreach (AISEO_Robots::indexing_choices('noindex_post_types') as $type => $label) {
            $prefix = in_array($type, array('post', 'page'), true) ? $type : 'post_type_' . $type;
            $scopes[$prefix] = array('post', $type);
            $object = get_post_type_object($type);
            if ($object && $object->has_archive) {
                $scopes['archive_' . $type] = array('archive', $type);
            }
        }
        foreach (array_merge(array('category', 'post_tag'), array_keys(AISEO_Robots::indexing_choices('noindex_taxonomies'))) as $tax) {
            $aliases = array('category' => 'category', 'post_tag' => 'tag');
            $scopes[$aliases[$tax] ?? 'taxonomy_' . $tax] = array('term', $tax);
        }
        return $scopes;
    }

    private function aioseo_title_scope($saved, $kind, $slug) {
        $groups = array('term' => 'taxonomies', 'post' => 'postTypes', 'archive' => 'archives');
        $scope = $saved['searchAppearance'][$groups[$kind]][$slug] ?? array();
        return is_array($scope) ? $scope : array();
    }

    /** Read a verified title or description slot from a source's saved settings. */
    private function source_template_value($source, $saved, $kind, $slug, $field) {
        if ($source === 'yoast') {
            $meta_key = $field === 'description' ? 'metadesc' : 'title';
            $prefixes = array('term' => 'tax-', 'post' => '', 'archive' => 'ptarchive-');
            return $saved[$meta_key . '-' . $prefixes[$kind] . $slug] ?? '';
        }
        if ($source === 'rankmath') {
            $prefix = $kind === 'term' ? 'tax_' : 'pt_';
            return $saved[$prefix . $slug . ($kind === 'archive' ? '_archive_' : '_') . $field] ?? '';
        }
        if ($source === 'aioseo') {
            $scope = $this->aioseo_title_scope($saved, $kind, $slug);
            return $scope[$field === 'description' ? 'metaDescription' : 'title'] ?? '';
        }
        $groups = array('term' => 'seopress_titles_tax_titles', 'post' => 'seopress_titles_single_titles', 'archive' => 'seopress_titles_archive_titles');
        return $saved[$groups[$kind]][$slug][$field] ?? '';
    }

    private function migrate_templates($source, $options, &$results) {
        $saved_source = $this->migration_title_options($source);
        $destination = AISEO_Title_Templates::OPTION_KEY;
        $existing = (array) get_option($destination, array());
        $separator = $this->migration_separator($source);
        $changed = array();
        $candidates = array();
        foreach ($this->migration_template_scopes() as $target => list($kind, $slug)) {
            if (!$options['include_settings'] && $this->source_scope_is_noindex($source, $saved_source, $kind, $slug)) {
                $this->record_import_outcome($results, 'template', 0, $target . '_indexing', 'review');
            }
            foreach (array('title', 'description') as $field) {
                $candidates[$target . '_' . $field] = array(
                    $this->source_template_value($source, $saved_source, $kind, $slug, $field), $kind, $field,
                );
            }
        }
        foreach ($this->source_core_archive_templates($source, $saved_source) as $key => $saved) {
            $candidates[$key] = $saved;
        }
        foreach ($candidates as $key => list($value, $kind, $field)) {
            if (!is_string($value) || trim($value) === '') {
                continue;
            }

            $value = $this->convert_migration_template($source, $value, $kind === 'term', $variables, false, $kind);
            if ($value !== null) {
                if ($field === 'description') {
                    // Pagination labels are only available in the document title renderer.
                    $value = preg_replace('/[ \t]*%page%[ \t]*/', ' ', $value);
                }
                $local_separator = $existing['separator'] ?? '|';
                if ($local_separator !== $separator || $source !== 'yoast') {
                    $value = str_replace('%sep%', $separator, $value);
                }
                $value = AISEO_Title_Templates::sanitize_template($value);
                $value = $value === '' ? null : $value;
            }
            $outcome = self::import_field_outcome($value, $existing[$key] ?? null, array_key_exists($key, $existing), $options['overwrite']);
            if ($outcome === 'changed') {
                $changed[$key] = $value;
            } else {
                $this->record_import_outcome($results, 'template', 0, $key, $outcome);
            }
        }
        if ($changed) {
            // Unsaved defaults remain available for a later migration.
            $saved = $options['dry_run'] || (new AISEO_Title_Templates())->update_templates($changed, false);
            foreach (array_keys($changed) as $key) {
                $this->record_import_outcome($results, 'template', 0, $key, $saved ? 'changed' : 'failed');
            }
            $results['templates'] = $saved ? count($changed) : 0;
        }
    }

    /** Core archive title or author-description slots already rendered by Praison. */
    private function source_core_archive_templates($source, $saved) {
        $slots = array(
            'yoast' => array('title-author-wpseo', 'metadesc-author-wpseo', 'title-archive-wpseo', 'title-search-wpseo', 'title-404-wpseo'),
            'rankmath' => array('author_archive_title', 'author_archive_description', 'date_archive_title', 'search_title', '404_title'),
            'seopress' => array('seopress_titles_archives_author_title', 'seopress_titles_archives_author_desc', 'seopress_titles_archives_date_title',
                'seopress_titles_archives_search_title', 'seopress_titles_archives_404_title'),
        );
        if (!isset($slots[$source])) {
            return array();
        }
        $fields = array(
            'author_title' => array('author', 'title'), 'author_description' => array('author', 'description'),
            'date_title' => array('date', 'title'), 'search_title' => array('search', 'title'), '404_title' => array('error', 'title'),
        );
        $result = array();
        foreach (array_combine(array_keys($fields), $slots[$source]) as $key => $source_key) {
            $result[$key] = array_merge(array($saved[$source_key] ?? ''), $fields[$key]);
        }
        return $result;
    }

    /** Recognize explicit source exclusions. The absence of a flag never broadens indexing. */
    private function source_scope_is_noindex($source, $saved, $kind, $slug) {
        if ($source === 'yoast') {
            $prefixes = array('term' => 'tax-', 'post' => '', 'archive' => 'ptarchive-');
            return in_array($saved['noindex-' . $prefixes[$kind] . $slug] ?? false, array(true, 1, '1'), true);
        }
        if ($source === 'rankmath') {
            // Rank Math applies the post type's robots settings to its archive as well.
            $key = ($kind === 'term' ? 'tax_' : 'pt_') . $slug;
            return in_array($saved[$key . '_custom_robots'] ?? '', array('on', true, 1, '1'), true)
                && in_array('noindex', (array) ($saved[$key . '_robots'] ?? array()), true);
        }
        if ($source === 'aioseo') {
            $scope = $this->aioseo_title_scope($saved, $kind, $slug);
            return in_array($scope['show'] ?? true, array(false, 0, '0'), true)
                || (empty($scope['advanced']['robotsMeta']['default'])
                    && in_array($scope['advanced']['robotsMeta']['noindex'] ?? false, array(true, 1, '1'), true));
        }
        if ($source === 'seopress') {
            $groups = array('term' => 'seopress_titles_tax_titles', 'post' => 'seopress_titles_single_titles', 'archive' => 'seopress_titles_archive_titles');
            return in_array($saved[$groups[$kind]][$slug]['noindex'] ?? false, array(true, 1, '1'), true);
        }
        return false;
    }

    /** Return true if a source explicitly indexes an item in an otherwise noindex scope. */
    private function source_scope_has_index_exception($source, $kind, $slug) {
        if ($kind === 'term') {
            if ($source === 'yoast') {
                $terms = (array) get_option('wpseo_taxonomy_meta', array());
                foreach ((array) ($terms[$slug] ?? array()) as $id => $fields) {
                    if (($fields['wpseo_noindex'] ?? '') === 'index' && get_term((int) $id, $slug) instanceof WP_Term) {
                        return true;
                    }
                }
            } elseif ($source === 'rankmath') {
                $terms = get_terms(array(
                    'taxonomy' => $slug, 'hide_empty' => false, 'fields' => 'ids', 'number' => 1,
                    // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- One explicit source value during opt-in indexing migration.
                    'meta_query' => array(array('key' => 'rank_math_robots', 'value' => 's:5:"index";', 'compare' => 'LIKE')),
                ));
                return is_wp_error($terms) ? null : (bool) $terms;
            }
            return false;
        }

        global $wpdb;
        $statuses = $this->migration_post_statuses();
        $status_sql = implode(', ', array_fill(0, count($statuses), '%s'));
        $args = array_merge(array($slug), $statuses);
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- One source exception with a fixed table identifier and bound values during an explicit migration.
        if ($source === 'aioseo') {
            $table = esc_sql($wpdb->prefix . 'aioseo_posts');
            if ($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) !== $table) {
                return $wpdb->last_error ? null : false;
            }
            $columns = $wpdb->get_col("SHOW COLUMNS FROM `{$table}`");
            if (array_diff(array('post_id', 'robots_default', 'robots_noindex'), $columns)) {
                return null;
            }
            $found = $wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM `{$table}` AS a INNER JOIN {$wpdb->posts} AS p ON p.ID = a.post_id
                WHERE p.post_type = %s AND p.post_status IN ({$status_sql}) AND a.robots_default = 0 AND a.robots_noindex = 0 LIMIT 1",
                $args
            ));
        } else {
            $sources = array(
                'yoast' => array('_yoast_wpseo_meta-robots-noindex', '2'),
                'rankmath' => array('rank_math_robots', '%' . $wpdb->esc_like('s:5:"index";') . '%'),
                'seopress' => array('_seopress_robots_index', 'index'),
            );
            $compare = $source === 'rankmath' ? 'LIKE' : '=';
            // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- The operator is selected from two SQL literals, and each generated status placeholder is bound.
            $found = $wpdb->get_var($wpdb->prepare(
                "SELECT 1 FROM {$wpdb->postmeta} AS m INNER JOIN {$wpdb->posts} AS p ON p.ID = m.post_id
                WHERE p.post_type = %s AND p.post_status IN ({$status_sql}) AND m.meta_key = %s AND m.meta_value {$compare} %s LIMIT 1",
                array_merge($args, $sources[$source])
            ));
            // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
        }
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
        return $wpdb->last_error ? null : (bool) $found;
    }

    /** Transfer verified Yoast site settings without replacing unrelated destination values. */
    private function migrate_yoast_site_settings($options, &$result) {
        $titles = (array) get_option('wpseo_titles', array());
        $social = (array) get_option('wpseo_social', array());
        $scalar = array();
        $organization = array();
        $type = $titles['company_or_person'] ?? '';
        if ($type === 'company') {
            $scalar['aiseo_site_represents'] = 'organization';
            if (!empty($titles['company_name']) && is_string($titles['company_name'])) {
                $organization['name'] = sanitize_text_field($titles['company_name']);
            }
            $logo = $this->source_image($titles['company_logo_id'] ?? 0, $titles['company_logo'] ?? '');
            if ($logo !== '') {
                $organization['logo_id'] = $logo !== null ? (int) $logo : null;
            }
        } elseif ($type === 'person') {
            $person = isset($titles['company_or_person_user_id']) && is_numeric($titles['company_or_person_user_id'])
                ? absint($titles['company_or_person_user_id']) : 0;
            $valid_person = $person && get_userdata($person) && is_user_member_of_blog($person);
            $scalar['aiseo_site_represents'] = $valid_person ? 'person' : null;
            if ($valid_person) {
                $scalar['aiseo_schema_person_id'] = $person;
            }
        }

        $image = $this->source_image($social['og_default_image_id'] ?? 0, $social['og_default_image'] ?? '');
        if ($image !== '') {
            $scalar['aiseo_default_og_image'] = $image !== null ? (int) $image : null;
        }
        if (!empty($social['twitter_site']) && is_string($social['twitter_site'])) {
            $handle = ltrim($social['twitter_site'], '@');
            $scalar['aiseo_twitter_site'] = preg_match('/^[A-Za-z0-9_]{1,15}$/D', $handle) ? '@' . $handle : null;
        }

        if (get_option('show_on_front') === 'posts') {
            foreach (array(
                'title-home-wpseo' => AISEO_Homepage_SEO::OPTION_HOME_TITLE,
                'metadesc-home-wpseo' => AISEO_Homepage_SEO::OPTION_HOME_DESCRIPTION,
            ) as $source => $destination) {
                if (!is_string($titles[$source] ?? null) || trim($titles[$source]) === '') {
                    continue;
                }
                $format = $this->convert_migration_template('yoast', $titles[$source], false, $variables, false, 'home');
                // The latest-posts homepage has no singular title or excerpt.
                if ($format !== null && preg_match('/%(?:title|excerpt)%/', $format)) {
                    $format = null;
                }
                if ($format !== null && $destination === AISEO_Homepage_SEO::OPTION_HOME_DESCRIPTION) {
                    $format = str_replace('%page%', '', $format);
                }
                $scalar[$destination] = $format === null ? null : AISEO_Title_Templates::sanitize_template(
                    str_replace('%sep%', $this->migration_separator('yoast'), $format)
                );
            }
        }

        foreach ($scalar as $option => $value) {
            $existing = get_option($option, null);
            $outcome = self::import_field_outcome($value, $existing, $existing !== null, $options['overwrite']);
            if ($outcome === 'changed') {
                // WordPress serializes scalar option values as strings.
                if (is_scalar($existing) && (string) $existing === (string) $value) {
                    $outcome = 'unchanged';
                } elseif ($options['dry_run'] || update_option($option, $value)) {
                    $result['settings']++;
                } else {
                    $outcome = 'failed';
                }
            }
            $this->record_import_outcome($result, 'setting', 0, substr($option, 6), $outcome);
        }

        $profiles = array();
        foreach (array('facebook' => 'facebook_site', 'youtube' => 'youtube_url', 'wikipedia' => 'wikipedia_url') as $key => $source) {
            if (!empty($social[$source]) && is_string($social[$source])) {
                $profiles[$key] = wp_http_validate_url(esc_url_raw($social[$source])) ?: null;
            }
        }
        foreach (array_merge((array) ($social['other_social_urls'] ?? array()), array($social['mastodon_url'] ?? '')) as $url) {
            if (!is_string($url) || trim($url) === '') {
                continue;
            }
            $valid = wp_http_validate_url(esc_url_raw($url)) ?: null;
            $profiles['imported_' . md5($url)] = $valid;
        }
        $this->merge_yoast_setting_fields('aiseo_organization_details', 'organization', $organization, $options, $result);
        $this->merge_yoast_setting_fields('aiseo_organization_sameas', 'profile', $profiles, $options, $result);

        if (in_array($titles['disable-attachment'] ?? null, array(true, false, 1, 0, '1', '0'), true)) {
            $enabled = (bool) $titles['disable-attachment'];
            $robots = (array) get_option(AISEO_Robots::OPTION_KEY, array());
            $fields = array('noindex_attachment_pages' => $enabled);
            if ($enabled && (!array_key_exists('noindex_attachment_pages', $robots) || !empty($robots['noindex_attachment_pages'])
                || $options['overwrite'])) {
                $fields['attachment_redirect_target'] = 'file';
            }
            $this->merge_yoast_setting_fields(AISEO_Robots::OPTION_KEY, 'attachment_pages', $fields, $options, $result);
        }
    }

    /** Merge independently reviewable fields using one option write. */
    private function merge_yoast_setting_fields($option, $label, $values, $options, &$result) {
        if (!$values) {
            return;
        }
        $existing = (array) get_option($option, array());
        $changed = array();
        foreach ($values as $key => $value) {
            $outcome = self::import_field_outcome($value, $existing[$key] ?? null, array_key_exists($key, $existing), $options['overwrite']);
            if ($outcome !== 'changed') {
                $this->record_import_outcome($result, 'setting', 0, $label . '_' . $key, $outcome);
                continue;
            }
            $changed[$key] = $value;
        }
        if ($changed) {
            $saved = $options['dry_run'] || update_option($option, array_replace($existing, $changed));
            foreach (array_keys($changed) as $key) {
                $this->record_import_outcome($result, 'setting', 0, $label . '_' . $key, $saved ? 'changed' : 'failed');
            }
            $result['settings'] += $saved ? count($changed) : 0;
        }
    }

    /** Merge explicit noindex settings into compatible public WordPress scopes. */
    private function migrate_indexing_settings($source, $options, &$results) {
        $saved = $this->migration_title_options($source);
        $stored = (array) get_option(AISEO_Robots::OPTION_KEY, array());
        $update = array();
        $pending = array();
        foreach ($this->migration_template_scopes() as $target => list($kind, $slug)) {
            if (!$this->source_scope_is_noindex($source, $saved, $kind, $slug)) {
                continue;
            }
            if ($kind === 'archive') {
                $archive_key = 'aiseo_archive_' . $slug;
                $archive = (array) get_option($archive_key, array());
                $outcome = self::import_field_outcome('noindex', $archive['robots_index'] ?? null, array_key_exists('robots_index', $archive), $options['overwrite']);
                if ($outcome === 'changed') {
                    $archive['robots_index'] = 'noindex';
                    $stored_archive = $options['dry_run'] || (new AISEO_CPT())->update_archive_seo($slug, $archive);
                    $outcome = $stored_archive ? 'changed' : 'failed';
                    $results['settings'] += (int) $stored_archive;
                }
                $this->record_import_outcome($results, 'setting', 0, $target . '_indexing', $outcome);
                continue;
            }
            $aliases = $kind === 'term' ? array('category' => 'noindex_categories', 'post_tag' => 'noindex_tags') : array();
            // Source singular defaults do not control the corresponding archive.
            $key = $aliases[$slug] ?? ($kind === 'post' ? 'noindex_singular_post_types' : 'noindex_taxonomies');
            $is_list = !isset($aliases[$slug]);
            $existing = $is_list ? in_array($slug, (array) ($stored[$key] ?? array()), true) : (bool) ($stored[$key] ?? false);
            if ($kind === 'post' && in_array($slug, (array) ($stored['noindex_post_types'] ?? array()), true)) {
                $outcome = 'unchanged';
            } else {
                $outcome = self::import_field_outcome(true, $existing, array_key_exists($key, $stored), $options['overwrite']);
            }
            if ($outcome === 'changed') {
                $exception = $this->source_scope_has_index_exception($source, $kind, $slug);
                if ($exception !== false) {
                    $this->record_import_outcome($results, 'setting', 0, $target . '_indexing_exceptions', $exception ? 'review' : 'failed');
                    continue;
                }
                $pending[] = $target . '_indexing';
                if ($is_list) {
                    $update[$key] = array_merge((array) ($update[$key] ?? $stored[$key] ?? array()), array($slug));
                } else {
                    $update[$key] = true;
                }
            } else {
                $this->record_import_outcome($results, 'setting', 0, $target . '_indexing', $outcome);
            }
        }
        if ($pending) {
            $updated = $options['dry_run'] || (new AISEO_Robots())->update_settings($update);
            foreach ($pending as $field) {
                $this->record_import_outcome($results, 'setting', 0, $field, $updated ? 'changed' : 'failed');
            }
            $results['settings'] += $updated ? count($pending) : 0;
        }
    }

    /**
     * Read importable source posts in bounded batches, including inactive installations.
     * Used by setup and Bulk Operations to count the same records the importer uses.
     *
     * @param string|string[] $post_types WordPress post types to include.
     * @return Generator<int,array<string,string>,void,array|WP_Error|null>
     */
    private function get_aioseo_source_posts($post_types, $report = false, $published_only = false, $page = null, $selection = null) {
        global $wpdb;

        $public_types = $this->get_default_post_types();
        $post_types = in_array('any', (array) $post_types, true) ? $public_types : array_values(array_intersect((array) $post_types, $public_types));
        if (!$post_types) {
            return;
        }
        $table = esc_sql($wpdb->prefix . 'aioseo_posts');
        // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared -- Read-only migration of fixed tables and bound values. Identifier placeholders require WP 6.2; this plugin supports WP 5.4.
        $has_table = $wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($table))) === $table;
        if ($has_table) {
            $available = $wpdb->get_col("SHOW COLUMNS FROM `{$table}`");
            if (!in_array('post_id', $available, true) || !in_array('id', $available, true)) {
                return new WP_Error('aiseo_aioseo_read', __('Could not read the All in One SEO posts table.', 'seo-wordpress'));
            }
            $import_columns = array(
                'post_id', 'title', 'description', 'canonical_url', 'focus_keyword', 'additional_keywords', 'keyphrases',
                'robots_default', 'robots_noindex', 'robots_nofollow', 'robots_noarchive', 'robots_nosnippet', 'robots_noimageindex',
                'robots_max_snippet', 'robots_max_imagepreview', 'robots_max_videopreview', 'primary_term', 'pillar_content',
                'og_title', 'og_description', 'og_image_type', 'og_image_custom_url',
                'twitter_title', 'twitter_description', 'twitter_image_type', 'twitter_image_custom_url', 'twitter_use_og',
            );
            $columns_sql = '`' . implode('`, `', array_intersect($import_columns, $available)) . '`';
        }
        $legacy_keys = array(
            '_aioseo_title', '_aioseo_description', '_aioseo_keywords',
            '_aioseop_title', '_aioseop_description', '_aioseop_keywords',
            '_aioseop_custom_link', '_aioseop_noindex', '_aioseop_nofollow',
        );
        $batches = $this->source_id_batches($post_types, $legacy_keys, $published_only, $has_table, $page);
        foreach ($batches as $post_ids) {
            $rows = array();
            if ($has_table) {
                $id_sql = implode(', ', array_fill(0, count($post_ids), '%d'));
                // phpcs:disable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- Column names come from the fixed import list, and each post ID is bound.
                $source_rows = $wpdb->get_results($wpdb->prepare(
                    "SELECT {$columns_sql} FROM `{$table}` WHERE post_id IN ({$id_sql}) ORDER BY id",
                    $post_ids
                ), ARRAY_A);
                // phpcs:enable PluginCheck.Security.DirectDB.UnescapedDBParameter, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare
                if ($wpdb->last_error) {
                    return new WP_Error('aiseo_aioseo_read', __('Could not read the All in One SEO posts table.', 'seo-wordpress'));
                }
                foreach ($source_rows as $row) {
                    $rows[(int) $row['post_id']] = $row;
                }
            }
            $legacy_ids = array_diff($post_ids, array_keys($rows));
            if ($legacy_ids) {
                update_meta_cache('post', $legacy_ids);
            }
            foreach ($post_ids as $post_id) {
                $fields = $this->get_aioseo_source_fields((int) $post_id, $rows[$post_id] ?? null, $report);
                if ($selection) {
                    $fields = array_intersect_key($fields, $selection);
                }
                if ($fields) {
                    yield (int) $post_id => $fields;
                }
            }
            $this->release_post_batch_cache($post_ids);
        }
        return $batches->getReturn();
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
    }

    /** Fields supported by the modern or legacy All in One SEO readers. */
    private static function aioseo_post_fields() {
        return array(
            'meta_title', 'meta_description', 'canonical_url', 'focus_keyword', 'additional_keywords',
            'og_title', 'og_description', 'og_image', 'twitter_title', 'twitter_description', 'twitter_image',
            'robots_index', 'robots_follow', 'robots_archive', 'robots_snippet', 'robots_imageindex',
            'max_snippet', 'max_image_preview', 'max_video_preview', 'cornerstone', 'primary_terms',
        );
    }

    /** @return array<string,string> */
    private function get_aioseo_source_fields($post_id, $row, $report) {
        $fields = array();
        if ($row !== null) {
            $keyphrases = json_decode((string) ($row['keyphrases'] ?? ''), true);
            // In newer versions a saved empty focus_keyword overrides the older JSON value.
            $focus = $row['focus_keyword'] ?? ($keyphrases['focus']['keyphrase'] ?? '');
            $has_new_keywords = isset($row['additional_keywords']);
            $extra = $has_new_keywords ? json_decode((string) $row['additional_keywords'], true) : ($keyphrases['additional'] ?? array());
            $extra = is_array($extra) ? array_column($extra, $has_new_keywords ? 'word' : 'keyphrase') : array();
            $fields = array(
                'meta_title' => $row['title'] ?? '',
                'meta_description' => $row['description'] ?? '',
                'canonical_url' => $row['canonical_url'] ?? '',
                'focus_keyword' => $focus,
                'additional_keywords' => implode(', ', AISEO_Helpers::parse_additional_keywords(array_filter($extra, 'is_string'), $focus)),
                'og_title' => $row['og_title'] ?? '',
                'og_description' => $row['og_description'] ?? '',
                'twitter_title' => !empty($row['twitter_use_og']) ? ($row['og_title'] ?? '') : ($row['twitter_title'] ?? ''),
                'twitter_description' => !empty($row['twitter_use_og']) ? ($row['og_description'] ?? '') : ($row['twitter_description'] ?? ''),
                'cornerstone' => (string) ($row['pillar_content'] ?? '') === '1' ? '1' : '',
            );
            if (($row['og_image_type'] ?? '') === 'custom_image') {
                $fields['og_image'] = $this->source_image(0, $row['og_image_custom_url'] ?? '');
            }
            if (!empty($row['twitter_use_og'])) {
                $fields['twitter_image'] = array_key_exists('og_image', $fields) ? $fields['og_image'] : '';
            } elseif (($row['twitter_image_type'] ?? '') === 'custom_image') {
                $fields['twitter_image'] = $this->source_image(0, $row['twitter_image_custom_url'] ?? '');
            }
            if (!empty(json_decode((string) ($row['primary_term'] ?? ''), true))) {
                $fields['primary_terms'] = null;
            }
            if (isset($row['robots_default']) && (string) $row['robots_default'] === '0') {
                foreach (array(
                    'robots_noindex' => 'robots_index', 'robots_nofollow' => 'robots_follow',
                    'robots_noarchive' => 'robots_archive', 'robots_nosnippet' => 'robots_snippet', 'robots_noimageindex' => 'robots_imageindex',
                    'robots_max_snippet' => 'max_snippet', 'robots_max_imagepreview' => 'max_image_preview', 'robots_max_videopreview' => 'max_video_preview',
                ) as $column => $field) {
                    $fields[$field] = $row[$column] ?? '';
                }
            }
        } else {
            foreach (array('title' => 'meta_title', 'description' => 'meta_description', 'keywords' => 'focus_keyword') as $source => $target) {
                $value = get_post_meta($post_id, '_aioseo_' . $source, true);
                if ($value === '') {
                    $value = get_post_meta($post_id, '_aioseop_' . $source, true);
                }
                if ($source === 'keywords' && is_string($value)) {
                    $terms = explode(',', $value, 2);
                    $fields[$target] = $terms[0];
                    $fields['additional_keywords'] = implode(', ', AISEO_Helpers::parse_additional_keywords($terms[1] ?? '', $terms[0]));
                } else {
                    $fields[$target] = $value;
                }
            }
            $fields['canonical_url'] = get_post_meta($post_id, '_aioseop_custom_link', true);
            $fields['robots_index'] = in_array(get_post_meta($post_id, '_aioseop_noindex', true), array('on', '1'), true) ? '1' : '';
            $fields['robots_follow'] = in_array(get_post_meta($post_id, '_aioseop_nofollow', true), array('on', '1'), true) ? '1' : '';
        }
        foreach ($fields as $key => $value) {
            if ($value === null && $report) {
                continue;
            }
            if (!is_scalar($value) || (string) $value === '') {
                unset($fields[$key]);
                continue;
            }
            if (strpos($key, 'title') !== false || strpos($key, 'description') !== false) {
                $value = $this->expand_import_text('aioseo', (string) $value, $post_id) ?? '';
            }
            if ($key === 'canonical_url') {
                $value = $this->source_canonical($value);
            } else {
                $value = $this->sanitize_import_meta_value($key, $value);
            }
            if ($value === '') {
                if ($report) {
                    $fields[$key] = null;
                } else {
                    unset($fields[$key]);
                }
            } else {
                $fields[$key] = $value;
            }
        }
        return $fields;
    }

    /** Accept only absolute web canonicals without user information. */
    private function source_canonical($value) {
        $value = trim((string) $value);
        $parts = wp_parse_url($value);
        return !empty($parts['host']) && !isset($parts['user']) && !isset($parts['pass'])
            && in_array(strtolower($parts['scheme'] ?? ''), array('http', 'https'), true)
            ? esc_url_raw($value, array('http', 'https')) : '';
    }

    /**
     * Dispatch by plugin slug used in Bulk Operations.
     *
     * @param string $source Supported source slug.
     * @param array  $options Import options.
     * @return array|WP_Error
     */
    public function import_from($source, $options = array()) {
        $source = sanitize_key($source);
        if ($source !== 'praison' || isset($options['only_fields']) || isset($options['batch_size']) || isset($options['after_id'])
            || !empty($options['skip_posts']) || !empty($options['published_only']) || !empty($options['report']) || !empty($options['dry_run'])
            || !empty($options['include_terms']) || !empty($options['include_templates']) || !empty($options['include_authors']) || !empty($options['include_settings'])) {
            return $this->migrate_metadata($source, $options);
        }

        if (!class_exists('AISEO_Importer')) {
            return new WP_Error('aiseo_importer_missing', __('Legacy Praison SEO importer is not available.', 'seo-wordpress'));
        }
        $importer = new AISEO_Importer();
        $overwrite = !empty($options['overwrite']);
        $raw = $importer->import_all($overwrite);
        $imported_total = (int) (isset($raw['posts_imported']) ? $raw['posts_imported'] : 0)
            + (int) (isset($raw['options_imported']) ? $raw['options_imported'] : 0)
            + (int) (isset($raw['taxonomies_imported']) ? $raw['taxonomies_imported'] : 0);
        $result = array(
            'imported' => $imported_total,
            'success' => $imported_total,
            'count' => $imported_total,
            'skipped' => $raw['skipped'],
            'errors' => isset($raw['errors']) && is_array($raw['errors']) ? $raw['errors'] : array(),
            'details' => $raw,
        );
        if ($result['count'] > 0) {
            $this->invalidate_dashboard();
        }
        return $result;
    }

    /** Reported post, term, and template transfer for the explicit migration workflow. */
    private function migrate_metadata($source, $options) {
        $mappings = self::established_source_fields();
        $additional_sources = self::additional_sources();
        foreach ($additional_sources as $slug => $settings) {
            $mappings[$slug] = $settings['fields'];
        }
        $show_review = !isset($additional_sources[$source]) || array_intersect_key($options, array_flip(array(
            'batch_size', 'only_fields',
        ))) || !empty($options['dry_run']) || !empty($options['report']) || !empty($options['include_terms'])
            || !empty($options['include_templates']) || !empty($options['published_only']);
        if (!isset($mappings[$source]) && $source !== 'aioseo') {
            return new WP_Error('aiseo_import_source', __('This source does not support a metadata preview.', 'seo-wordpress'));
        }
        $options = wp_parse_args($options, array(
            'post_type' => 'any', 'limit' => -1, 'overwrite' => false, 'dry_run' => false,
            'include_terms' => false, 'include_templates' => false, 'include_authors' => false, 'include_settings' => false,
            'published_only' => false,
        ));
        $global_scope = $options['include_terms'] || $options['include_templates'] || $options['include_authors'] || $options['include_settings'];
        $page = null;
        if (isset($options['batch_size']) || isset($options['after_id'])) {
            $batch_size = filter_var($options['batch_size'] ?? null, FILTER_VALIDATE_INT, array(
                'options' => array('min_range' => 1, 'max_range' => self::MAX_MIGRATION_BATCH),
            ));
            $after_id = filter_var($options['after_id'] ?? 0, FILTER_VALIDATE_INT, array('options' => array('min_range' => 0)));
            if ($batch_size === false || $after_id === false || $global_scope || !empty($options['skip_posts']) || (int) $options['limit'] > 0) {
                return new WP_Error('aiseo_import_batch', __('Use a batch size from 1 to 250 and a nonnegative cursor. Batch only posts without an overall limit.', 'seo-wordpress'));
            }
            $page = array('batch_size' => $batch_size, 'after_id' => $after_id);
        }
        if (!empty($options['skip_posts']) && !$global_scope) {
            return new WP_Error('aiseo_import_scope', __('Select authors, taxonomy metadata, global templates, or settings when skipping posts.', 'seo-wordpress'));
        }
        if (isset($options['only_fields'])) {
            $selected = (array) $options['only_fields'];
            $selection = array_fill_keys(array_filter($selected, 'is_string'), true);
            $allowed = $source === 'aioseo' ? self::aioseo_post_fields() : array_keys($mappings[$source]);
            if (!$selection || count(array_filter($selected, 'is_string')) !== count($selected)
                || array_diff_key($selection, array_fill_keys($allowed, true)) || $global_scope) {
                return new WP_Error('aiseo_import_selection', __('Select supported post fields only. Omit author, term, template, and settings switches for selective imports.', 'seo-wordpress'));
            }
            $options['only_fields'] = $selection;
            if ($source !== 'aioseo') {
                $mappings[$source] = array_intersect_key($mappings[$source], $selection);
            }
        }
        $options['report'] = true;
        $term_fields = self::term_source_fields();
        if ($global_scope && !current_user_can('manage_options')) {
            return new WP_Error('aiseo_import_permission', __('Only site administrators may include author, taxonomy, template, or site settings.', 'seo-wordpress'), array('status' => 403));
        }
        if (!empty($options['skip_posts'])) {
            $result = array('success' => 0, 'skipped' => 0, 'failed' => 0, 'imported_fields' => array());
        } else {
            $posts = $source === 'aioseo'
                ? $this->get_aioseo_source_posts($options['post_type'], true, $options['published_only'], $page, $options['only_fields'] ?? null)
                : $this->get_mapped_source_posts($mappings[$source], $options['post_type'], $source, $show_review, $options['published_only'], $page);
            $result = $this->apply_source_posts($posts, $options);
            if (is_wp_error($result)) {
                return $result;
            }
        }
        if ($page) {
            $result += array('next_after_id' => $page['after_id'], 'has_more' => false);
        }
        $result += array('fields' => array(), 'examples' => array(), 'terms' => 0, 'templates' => 0, 'authors' => 0, 'settings' => 0, 'unsupported' => array());
        $result['count'] = $result['success'];
        $result['dry_run'] = (bool) $options['dry_run'];
        if ($options['include_terms']) {
            if (isset($term_fields[$source])) {
                $this->migrate_terms($source, $term_fields[$source], $options, $result);
            } else {
                $result['unsupported'][] = 'terms';
            }
        }
        if ($options['include_templates']) {
            if (in_array($source, array('yoast', 'rankmath', 'seopress', 'aioseo'), true)) {
                $this->migrate_templates($source, $options, $result);
            } else {
                $result['unsupported'][] = 'templates';
            }
        }
        if ($options['include_authors']) {
            if (!is_multisite() && in_array($source, array('yoast', 'rankmath'), true)) {
                $this->migrate_authors($source, $options, $result);
            } else {
                $result['unsupported'][] = 'authors';
            }
        }
        if ($options['include_settings']) {
            if (in_array($source, array('yoast', 'rankmath', 'aioseo', 'seopress'), true)) {
                if ($source === 'yoast') {
                    $this->migrate_yoast_site_settings($options, $result);
                }
                $this->migrate_verification_settings($source, $options, $result);
                $this->migrate_indexing_settings($source, $options, $result);
            } else {
                $result['unsupported'][] = 'settings';
            }
        }
        if (!$options['dry_run'] && ($result['terms'] || $result['templates'] || $result['authors'] || $result['settings'])) {
            $this->invalidate_dashboard();
        }
        return $result;
    }

    /** Migrate verified per-user archive values without changing users or their site roles. */
    private function migrate_authors($source, $options, &$results) {
        $source_keys = $source === 'yoast'
            ? array('title' => 'wpseo_title', 'description' => 'wpseo_metadesc', 'noindex' => 'wpseo_noindex_author')
            : array('title' => 'rank_math_title', 'description' => 'rank_math_description', 'noindex' => 'rank_math_robots',
                'canonical' => 'rank_math_canonical_url');
        $destinations = array(
            'title' => '_aiseo_title', 'description' => '_aiseo_description',
            'noindex' => '_aiseo_noindex', 'canonical' => 'aiseo_author_canonical',
        );
        $offset = 0;
        do {
            $authors = get_users(array(
                'number' => 100, 'offset' => $offset, 'orderby' => 'ID', 'order' => 'ASC', 'count_total' => false,
                // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Only users with source archive settings, in bounded batches.
                'meta_query' => array('relation' => 'OR', array('key' => array_values($source_keys), 'compare_key' => 'IN')),
            ));
            foreach ($authors as $author) {
                $id = (int) $author->ID;
                if (!current_user_can('edit_user', $id)) {
                    $this->record_import_outcome($results, 'author', $id, 'permissions', 'failed');
                    continue;
                }
                $changed = false;
                foreach ($source_keys as $field => $key) {
                    $raw = get_user_meta($id, $key, true);
                    if ($raw === '') {
                        continue;
                    }
                    $value = $this->author_source_value($source, $field, $raw, $author);
                    if ($value === '') {
                        continue;
                    }
                    $destination = $destinations[$field];
                    $existing = get_user_meta($id, $destination, true);
                    $outcome = self::import_field_outcome($value, $existing, metadata_exists('user', $id, $destination), $options['overwrite']);
                    if ($outcome === 'changed') {
                        if ($options['dry_run'] || update_user_meta($id, $destination, wp_slash($value))) {
                            $changed = true;
                        } else {
                            $outcome = 'failed';
                        }
                    }
                    $this->record_import_outcome($results, 'author', $id, $field, $outcome);
                }
                $results['authors'] += (int) $changed;
            }
            $offset += count($authors);
        } while (count($authors) === 100);
    }

    private function author_source_value($source, $field, $raw, $author) {
        if ($field === 'noindex') {
            if ($source === 'yoast') {
                return in_array($raw, array('on', '1', true), true) ? '1' : '';
            }
            if (!is_array($raw)) {
                return null;
            }
            return in_array('noindex', $raw, true) ? '1' : (in_array('index', $raw, true) ? '0' : '');
        }
        if (!is_string($raw)) {
            return null;
        }
        if ($field === 'canonical') {
            return $this->source_canonical($raw) ?: null;
        }
        $variables = array(
            'name' => $author->display_name,
            'author' => $author->display_name,
            'sep' => $this->migration_separator($source),
            'sitename' => get_bloginfo('name'),
            'sitedesc' => get_bloginfo('description'),
        );
        $unknown = false;
        $pattern = $source === 'yoast' ? '/%%([^%]+)%%/' : '/%([a-z][a-z0-9_]*(?:[(][^%]*[)])?)%/i';
        $value = preg_replace_callback($pattern, static function ($match) use ($variables, &$unknown) {
            if (!array_key_exists($match[1], $variables)) {
                $unknown = true;
                return $match[0];
            }
            return $variables[$match[1]];
        }, $raw);
        if ($unknown) {
            return null;
        }
        $value = $field === 'title' ? sanitize_text_field($value) : sanitize_textarea_field($value);
        return $value === '' ? null : $value;
    }

    /** Transfer published verification tokens only as an explicit administrator opt-in. */
    private function migrate_verification_settings($source, $options, &$results) {
        $providers = array(
            'google' => AISEO_Webmaster::OPTION_GOOGLE, 'bing' => AISEO_Webmaster::OPTION_BING,
            'yandex' => AISEO_Webmaster::OPTION_YANDEX, 'pinterest' => AISEO_Webmaster::OPTION_PINTEREST,
            'baidu' => AISEO_Webmaster::OPTION_BAIDU,
        );
        $source_options = array(
            'yoast' => 'wpseo', 'rankmath' => 'rank-math-options-general',
            'seopress' => 'seopress_advanced_option_name', 'aioseo' => 'aioseo_options',
        );
        $yoast_keys = array('google' => 'googleverify', 'bing' => 'msverify', 'yandex' => 'yandexverify', 'baidu' => 'baiduverify');
        $stored = get_option($source_options[$source], array());
        if ($source === 'aioseo') {
            $stored = is_string($stored) ? json_decode($stored, true) : $stored;
            $stored = $stored['webmasterTools'] ?? array();
        }
        foreach ($providers as $name => $destination) {
            if ($source === 'yoast' && !isset($yoast_keys[$name])) {
                continue;
            }
            $source_key = array(
                'yoast' => $yoast_keys[$name] ?? '',
                'rankmath' => $name . '_verify',
                'seopress' => 'seopress_advanced_advanced_' . $name,
                'aioseo' => $name,
            )[$source];
            $raw = $stored[$source_key] ?? '';
            if ($raw === '') {
                continue;
            }
            $value = is_string($raw) ? trim($raw) : '';
            $value = preg_match('/^[A-Za-z0-9_-]{1,256}$/D', $value) ? $value : null;
            $existing = get_option($destination, false);
            $outcome = self::import_field_outcome($value, $existing, is_string($existing) && $existing !== '', $options['overwrite']);
            if ($outcome === 'changed') {
                if ($options['dry_run'] || update_option($destination, $value, false)) {
                    $results['settings']++;
                } else {
                    $outcome = 'failed';
                }
            }
            $this->record_import_outcome($results, 'setting', 0, 'verification_' . $name, $outcome);
        }
    }

    /** Import saved SEOPress search and social metadata. */
    public function import_from_seopress($options = array()) {
        return $this->migrate_metadata('seopress', $options);
    }

    /**
     * Create backup of all AISEO metadata
     *
     * @return array|WP_Error Backup data or error
     */
    public function create_backup() {
        return $this->export_to_json([
            'post_type' => 'any',
            'post_status' => 'any',
            'posts_per_page' => -1
        ]);
    }
    
    /**
     * Restore from backup
     *
     * @param array $backup_data Backup data
     * @return array Restore results
     */
    public function restore_backup($backup_data) {
        return $this->import_from_json($backup_data, [
            'overwrite' => true,
            'skip_existing' => false
        ]);
    }

    /**
     * Map an import field name to an allowlisted AISEO meta key.
     *
     * @param string $key Field name from the import payload.
     * @return string Meta key, or an empty string when the field is not allowlisted.
     */
    private function allowed_import_meta_key($key) {
        $allowed = array(
            'meta_title' => '_aiseo_meta_title',
            'meta_description' => '_aiseo_meta_description',
            'focus_keyword' => '_aiseo_focus_keyword',
            'additional_keywords' => '_aiseo_additional_keywords',
            'primary_category' => '_aiseo_primary_category',
            'primary_product_category' => '_aiseo_primary_category',
            'primary_topic' => '_aiseo_primary_topic',
            'breadcrumb_title' => '_aiseo_breadcrumb_title',
            'cornerstone' => '_aiseo_cornerstone',
            'og_image' => '_aiseo_og_image',
            'twitter_image' => '_aiseo_twitter_image',
            'max_snippet' => '_aiseo_max_snippet',
            'max_image_preview' => '_aiseo_max_image_preview',
            'max_video_preview' => '_aiseo_max_video_preview',
            'canonical_url' => '_aiseo_canonical_url',
            'robots_index' => '_aiseo_noindex',
            'robots_follow' => '_aiseo_nofollow',
            'robots_archive' => '_aiseo_noarchive',
            'robots_snippet' => '_aiseo_nosnippet',
            'robots_imageindex' => '_aiseo_noimageindex',
            'og_title' => '_aiseo_og_title',
            'og_description' => '_aiseo_og_description',
            'twitter_title' => '_aiseo_twitter_title',
            'twitter_description' => '_aiseo_twitter_description',
        );

        $key = sanitize_key($key);

        return isset($allowed[$key]) ? $allowed[$key] : '';
    }

    /** Boolean flags use explicit zeroes to preserve deliberate destination settings. */
    private static function robot_import_fields() {
        return array('robots_index', 'robots_follow', 'robots_archive', 'robots_snippet', 'robots_imageindex', 'cornerstone');
    }

    /**
     * Link an existing local attachment without downloading media or saving an external URL.
     *
     * @return string|null The image ID, blank if unset, or null when manual review is needed.
     */
    private function source_image($id, $url = '') {
        $id = is_scalar($id) && ctype_digit((string) $id) ? (int) $id : 0;
        if ($id && wp_attachment_is_image($id)) {
            return (string) $id;
        }
        $url = is_string($url) ? trim($url) : '';
        if ($url !== '') {
            $url = $this->source_canonical($url);
            $attachment = $url === '' ? 0 : attachment_url_to_postid($url);
            return $attachment && wp_attachment_is_image($attachment) ? (string) $attachment : null;
        }
        return $id ? null : '';
    }

    /**
     * Sanitise one allowlisted import value.
     *
     * @param string $key Field name from the import payload.
     * @param mixed  $value Raw value.
     * @return string
     */
    private function sanitize_import_meta_value($key, $value) {
        $key = sanitize_key($key);
        $value = is_scalar($value) ? (string) $value : '';

        if ($key === 'canonical_url') {
            return $this->source_canonical($value);
        }

        $flag_names = array(
            'robots_index' => 'noindex', 'robots_follow' => 'nofollow', 'robots_archive' => 'noarchive',
            'robots_snippet' => 'nosnippet', 'robots_imageindex' => 'noimageindex', 'cornerstone' => 'on',
        );
        if (isset($flag_names[$key])) {
            if (in_array($value, array($flag_names[$key], '1', 'true'), true)) {
                return '1';
            }
            $permissive = array('robots_index' => 'index', 'robots_follow' => 'follow', 'robots_archive' => 'archive',
                'robots_snippet' => 'snippet', 'robots_imageindex' => 'imageindex');
            return in_array($value, array('0', 'false', 'off', $permissive[$key] ?? 'off'), true) ? '0' : '';
        }
        if (in_array($key, array('og_image', 'twitter_image'), true)) {
            return $this->source_image($value) ?? '';
        }
        if (in_array($key, array('max_snippet', 'max_image_preview', 'max_video_preview'), true)) {
            $meta = new AISEO_Meta();
            return $key === 'max_image_preview' ? $meta->sanitize_max_image_preview_meta($value) : $meta->sanitize_max_number_meta($value);
        }
        if ($key === 'additional_keywords') {
            return implode(', ', AISEO_Helpers::parse_additional_keywords($value));
        }

        if ($key === 'meta_description' || $key === 'og_description' || $key === 'twitter_description') {
            return sanitize_textarea_field($value);
        }

        return sanitize_text_field($value);
    }

}

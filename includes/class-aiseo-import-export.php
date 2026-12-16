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
     * @param array  $args   Optional query arguments (post_type, post_status, posts_per_page, include_posts).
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
     * Count distinct posts containing SEO metadata from each supported source plugin.
     *
     * Post metadata sources use a grouped query. AIOSEO can also use its own table.
     *
     * @return array<string,int>
     */
    public function get_source_counts() {
        global $wpdb;

        $counts = array(
            'yoast' => 0,
            'rankmath' => 0,
            'aioseo' => 0,
            'seopress' => 0,
            'praison' => 0,
        );

        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Lightweight single grouped count of competitor SEO meta keys for admin import screen.
        $rows = $wpdb->get_results(
            $wpdb->prepare(
                "SELECT
                    CASE
                        WHEN meta_key IN (%s, %s, %s, %s, %s) THEN 'yoast'
                        WHEN meta_key IN (%s, %s, %s, %s) THEN 'rankmath'
                        WHEN meta_key IN (%s, %s, %s, %s) THEN 'seopress'
                        WHEN meta_key IN (%s, %s, %s, %s) THEN 'praison'
                    END AS source,
                    COUNT(DISTINCT post_id) AS post_count
                FROM {$wpdb->postmeta}
                WHERE meta_value <> ''
                    AND meta_key IN (%s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s, %s)
                GROUP BY source",
                '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_canonical', '_yoast_wpseo_primary_category',
                'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url',
                '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical',
                '_praison_seo_title', '_praison_seo_description', '_praison_seo_keywords', '_praison_seo_canonical',
                '_yoast_wpseo_title', '_yoast_wpseo_metadesc', '_yoast_wpseo_focuskw', '_yoast_wpseo_canonical', '_yoast_wpseo_primary_category',
                'rank_math_title', 'rank_math_description', 'rank_math_focus_keyword', 'rank_math_canonical_url',
                '_seopress_titles_title', '_seopress_titles_desc', '_seopress_analysis_target_kw', '_seopress_robots_canonical',
                '_praison_seo_title', '_praison_seo_description', '_praison_seo_keywords', '_praison_seo_canonical'
            )
        );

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

    /**
     * Front-end category and language filters can alter WP_Query even with suppress_filters.
     * Walk eligible IDs directly. apply_source_posts checks edit_post for each candidate.
     *
     * @return Generator<int,int[],void,WP_Error|null>
     */
    private function source_id_batches($post_types, $keys, $published_only, $has_aioseo_table = false) {
        global $wpdb;

        $statuses = $published_only ? array('publish') : array_values(get_post_stati(array('exclude_from_search' => false)));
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
        $cursor = 0;
        do {
            // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The optional EXISTS clause contains only the fixed expression and the WordPress table identifier.
            $post_ids = $wpdb->get_col($wpdb->prepare(
                "SELECT p.ID FROM {$wpdb->posts} AS p
                WHERE p.ID > %d AND p.post_type IN ({$types_sql}) AND p.post_status IN ({$statuses_sql})
                    AND (EXISTS (SELECT 1 FROM {$wpdb->postmeta} AS pm WHERE pm.post_id = p.ID
                        AND pm.meta_key IN ({$keys_sql}) AND pm.meta_value <> ''){$modern_sql})
                ORDER BY p.ID LIMIT 100",
                array_merge(array($cursor), $post_types, $statuses, $keys)
            ));
            if ($wpdb->last_error) {
                return new WP_Error('aiseo_import_read', __('Could not read source metadata.', 'seo-wordpress'));
            }
            if (!$post_ids) {
                return;
            }
            $cursor = (int) end($post_ids);
            yield array_map('intval', $post_ids);
        } while (count($post_ids) === 100);
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
    }

    /**
     * Yield only posts with transferable fields so detection and import agree.
     *
     * @param array           $mapping  Saved metadata keys by AISEO field.
     * @param string|string[] $scope    Public post types to scan.
     * @return Generator<int,array<string,string>>
     */
    private function get_mapped_source_posts($mapping, $scope, $source = '', $report = false, $published_only = false) {
        $types = $this->get_default_post_types();
        $types = in_array('any', (array) $scope, true) ? $types : array_values(array_intersect($types, (array) $scope));
        if (!$types) {
            return;
        }
        $keys = array_unique(array_map(static function ($key) { return is_array($key) ? $key[0] : $key; }, $mapping));
        $sure_rank_settings = $source === 'surerank' ? get_option('surerank_settings', array()) : array();
        $batches = $this->source_id_batches($types, $keys, $published_only);
        foreach ($batches as $ids) {
            update_meta_cache('post', $ids);
            foreach ($ids as $id) {
                $fields = array();
                foreach ($mapping as $field => $location) {
                    $location = (array) $location;
                    $value = get_post_meta($id, $location[0], true);
                    if ($location[0] === 'rank_math_robots') {
                        if (is_array($value) && in_array($location[1], $value, true)) {
                            $value = '1';
                        } elseif (is_array($value) && in_array($field === 'robots_index' ? 'index' : 'follow', $value, true)) {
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
                    if (!is_scalar($value) || (string) $value === '') {
                        continue;
                    }
                    if (in_array($field, array('robots_index', 'robots_follow', 'robots_archive'), true)) {
                        if ($source === 'yoast' && $field === 'robots_index' && (string) $value === '2') {
                            $value = '0';
                        } elseif ($source === 'seopress' && $value === 'yes') {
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
                    if ($field === 'primary_category' && (!ctype_digit($value) || !has_category((int) $value, $id))) {
                        if ($report) {
                            $fields[$field] = null;
                        }
                        continue;
                    }
                    if ($field === 'focus_keyword') {
                        $value = explode(',', (string) $value, 2)[0];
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
        }
        return $batches->getReturn();
    }

    /** Saved field keys shared by preview and the explicit bulk migration workflow. */
    private static function established_source_fields() {
        return array(
            'yoast' => array(
                'primary_category' => '_yoast_wpseo_primary_category',
                'meta_title' => '_yoast_wpseo_title', 'meta_description' => '_yoast_wpseo_metadesc',
                'focus_keyword' => '_yoast_wpseo_focuskw', 'canonical_url' => '_yoast_wpseo_canonical',
                'robots_index' => '_yoast_wpseo_meta-robots-noindex', 'robots_follow' => '_yoast_wpseo_meta-robots-nofollow',
                'og_title' => '_yoast_wpseo_opengraph-title', 'og_description' => '_yoast_wpseo_opengraph-description',
                'twitter_title' => '_yoast_wpseo_twitter-title', 'twitter_description' => '_yoast_wpseo_twitter-description',
            ),
            'rankmath' => array(
                'meta_title' => 'rank_math_title', 'meta_description' => 'rank_math_description',
                'focus_keyword' => 'rank_math_focus_keyword', 'canonical_url' => 'rank_math_canonical_url',
                'robots_index' => array('rank_math_robots', 'noindex'), 'robots_follow' => array('rank_math_robots', 'nofollow'),
                'og_title' => 'rank_math_facebook_title', 'og_description' => 'rank_math_facebook_description',
                'twitter_title' => 'rank_math_twitter_title', 'twitter_description' => 'rank_math_twitter_description',
            ),
            'seopress' => array(
                'meta_title' => '_seopress_titles_title', 'meta_description' => '_seopress_titles_desc',
                'focus_keyword' => '_seopress_analysis_target_kw', 'canonical_url' => '_seopress_robots_canonical',
                'robots_index' => '_seopress_robots_index', 'robots_follow' => '_seopress_robots_follow',
                'og_title' => '_seopress_social_fb_title', 'og_description' => '_seopress_social_fb_desc',
                'twitter_title' => '_seopress_social_twitter_title', 'twitter_description' => '_seopress_social_twitter_desc',
            ),
        );
    }

    private function expand_import_text($source, $value, $post_id) {
        $converted = $this->convert_migration_template($source, $value, false, $has_variables);
        if ($converted === null || !$has_variables) {
            return $converted;
        }
        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            return null;
        }
        if ($post->post_password !== '' && strpos($converted, '%excerpt%') !== false) {
            return null;
        }
        return strtr($converted, array(
            '%title%' => $post->post_title,
            '%sitename%' => get_bloginfo('name'),
            '%tagline%' => get_bloginfo('description'),
            '%excerpt%' => $post->post_excerpt !== '' ? $post->post_excerpt : wp_trim_words(wp_strip_all_tags(strip_shortcodes($post->post_content)), 30, ''),
            '%sep%' => $this->migration_separator($source),
        ));
    }

    /** Only translate variables with a known equivalent in the destination context. */
    private function convert_migration_template($source, $value, $term, &$has_variables = false) {
        $has_variables = false;
        $known = array(
            'sep' => '%sep%', 'sitename' => '%sitename%', 'sitetitle' => '%sitename%',
            'site_title' => '%sitename%', 'separator_sa' => '%sep%', 'tagline' => '%tagline%',
            'sitedesc' => '%tagline%', 'site_tagline' => '%tagline%',
        );
        $known += $term
            ? array('term_title' => '%term%', 'term' => '%term%', 'term_description' => '%term_description%',
                'taxonomy_title' => '%term%', 'taxonomy_description' => '%term_description%')
            : array('title' => '%title%', 'post_title' => '%title%', 'excerpt' => '%excerpt%', 'post_excerpt' => '%excerpt%');
        $patterns = array(
            'yoast' => '/%%([^%]+)%%/',
            'rankmath' => '/%([a-z][a-z0-9_]*(?:[(][^%]*[)])?)%/i',
            'seopress' => '/%%([^%]+)%%/',
            'aioseo' => '/(?<![\w#])#([a-z][a-z0-9_]*)\b/i',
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
        $unsupported = false;
        $converted = preg_replace_callback($patterns[$source], static function ($match) use ($known, &$unsupported, &$has_variables) {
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
        
        $post_ids = get_posts($query_args);
        
        if (empty($post_ids)) {
            return new WP_Error('no_posts', __('No posts found to export', 'seo-wordpress'));
        }
        
        $export_data = [
            'version' => '1.2.0',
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
                'metadata' => [
                    'meta_title' => get_post_meta($post_id, '_aiseo_meta_title', true),
                    'meta_description' => get_post_meta($post_id, '_aiseo_meta_description', true),
                    'focus_keyword' => get_post_meta($post_id, '_aiseo_focus_keyword', true),
                    'canonical_url' => get_post_meta($post_id, '_aiseo_canonical_url', true),
                    'robots_index' => AISEO_Meta::post_is_noindex($post_id) ? 'noindex' : 'index',
                    'robots_follow' => AISEO_Meta::post_is_nofollow($post_id) ? 'nofollow' : 'follow',
                    'og_title' => get_post_meta($post_id, '_aiseo_og_title', true),
                    'og_description' => get_post_meta($post_id, '_aiseo_og_description', true),
                    'twitter_title' => get_post_meta($post_id, '_aiseo_twitter_title', true),
                    'twitter_description' => get_post_meta($post_id, '_aiseo_twitter_description', true),
                ]
            ];
        }

        if (empty($export_data['posts'])) {
            return new WP_Error('no_posts', __('No posts found to export', 'seo-wordpress'));
        }

        $export_data['post_count'] = count($export_data['posts']);
        
        return $export_data;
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
            $csv_data .= implode(',', array(
                AISEO_Helpers::escape_csv_cell(isset($post['post_id']) ? $post['post_id'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($post['post_title']) ? $post['post_title'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($post['post_type']) ? $post['post_type'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['meta_title']) ? $meta['meta_title'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['meta_description']) ? $meta['meta_description'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['focus_keyword']) ? $meta['focus_keyword'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['canonical_url']) ? $meta['canonical_url'] : ''),
                AISEO_Helpers::escape_csv_cell(isset($meta['robots_index']) ? $meta['robots_index'] : 'index'),
                AISEO_Helpers::escape_csv_cell(isset($meta['robots_follow']) ? $meta['robots_follow'] : 'follow'),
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
        
        $results = [
            'success' => 0,
            'skipped' => 0,
            'failed' => 0,
            'errors' => []
        ];
        
        foreach ($import_data['posts'] as $post_data) {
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
            
            $post_id = absint($post_data['post_id']);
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
            
            $metadata = $post_data['metadata'];
            $updated = false;
            
            foreach ($metadata as $key => $value) {
                $meta_key = $this->allowed_import_meta_key($key);
                if (!$meta_key) {
                    continue;
                }

                $value = $this->sanitize_import_meta_value($key, $value);
                if ($value === '' && !$options['overwrite']) {
                    continue;
                }
                
                $existing = get_post_meta($post_id, $meta_key, true);
                
                if (!empty($existing) && $options['skip_existing']) {
                    continue;
                }
                
                update_post_meta($post_id, $meta_key, $value);
                $updated = true;
            }
            
            if ($updated) {
                $results['success']++;
            } else {
                $results['skipped']++;
            }
        }

        $results['imported'] = $results['success'];
        $results['count'] = $results['success'];
        
        return $results;
    }
    
    /**
     * Import from Yoast SEO
     *
     * @param array $options Import options
     * @return array Import results
     */
    public function import_from_yoast($options = []) {
        $defaults = [
            'post_type' => $this->get_default_post_types(),
            'limit' => -1,
            'overwrite' => false
        ];
        
        $options = wp_parse_args($options, $defaults);
        
        $posts = get_posts([
            'post_type' => $options['post_type'],
            'posts_per_page' => $options['limit'],
            'post_status' => 'any',
            'fields' => 'ids'
        ]);
        
        if (empty($posts)) {
            return new WP_Error('no_posts', __('No posts found', 'seo-wordpress'));
        }
        
        $results = [
            'success' => 0,
            'skipped' => 0,
            'failed' => 0,
            'imported_fields' => []
        ];
        
        foreach ($posts as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                $results['failed']++;
                continue;
            }

            $imported = false;
            
            // Import meta title
            $yoast_title = get_post_meta($post_id, '_yoast_wpseo_title', true);
            if (!empty($yoast_title)) {
                $existing = get_post_meta($post_id, '_aiseo_meta_title', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_meta_title', $yoast_title);
                    $imported = true;
                }
            }
            
            // Import meta description
            $yoast_desc = get_post_meta($post_id, '_yoast_wpseo_metadesc', true);
            if (!empty($yoast_desc)) {
                $existing = get_post_meta($post_id, '_aiseo_meta_description', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_meta_description', $yoast_desc);
                    $imported = true;
                }
            }
            
            // Import focus keyword
            $yoast_keyword = get_post_meta($post_id, '_yoast_wpseo_focuskw', true);
            if (!empty($yoast_keyword)) {
                $existing = get_post_meta($post_id, '_aiseo_focus_keyword', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_focus_keyword', $yoast_keyword);
                    $imported = true;
                }
            }
            
            // Import canonical URL
            $yoast_canonical = get_post_meta($post_id, '_yoast_wpseo_canonical', true);
            if (!empty($yoast_canonical)) {
                $existing = get_post_meta($post_id, '_aiseo_canonical_url', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_canonical_url', $yoast_canonical);
                    $imported = true;
                }
            }
            
            $yoast_noindex = get_post_meta($post_id, '_yoast_wpseo_meta-robots-noindex', true);
            $yoast_nofollow = get_post_meta($post_id, '_yoast_wpseo_meta-robots-nofollow', true);
            if ($this->import_robot_flags($post_id, $yoast_noindex === '1', $yoast_nofollow === '1', $options['overwrite'])) {
                $imported = true;
            }
            
            if ($imported) {
                $results['success']++;
            } else {
                $results['skipped']++;
            }
        }
        
        return $results;
    }
    
    /**
     * Import from Rank Math
     *
     * @param array $options Import options
     * @return array Import results
     */
    public function import_from_rankmath($options = []) {
        $defaults = [
            'post_type' => $this->get_default_post_types(),
            'limit' => -1,
            'overwrite' => false
        ];
        
        $options = wp_parse_args($options, $defaults);
        
        $posts = get_posts([
            'post_type' => $options['post_type'],
            'posts_per_page' => $options['limit'],
            'post_status' => 'any',
            'fields' => 'ids'
        ]);
        
        if (empty($posts)) {
            return new WP_Error('no_posts', __('No posts found', 'seo-wordpress'));
        }
        
        $results = [
            'success' => 0,
            'skipped' => 0,
            'failed' => 0
        ];
        
        foreach ($posts as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                $results['failed']++;
                continue;
            }

            $imported = false;
            
            // Import meta title
            $rm_title = get_post_meta($post_id, 'rank_math_title', true);
            if (!empty($rm_title)) {
                $existing = get_post_meta($post_id, '_aiseo_meta_title', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_meta_title', $rm_title);
                    $imported = true;
                }
            }
            
            // Import meta description
            $rm_desc = get_post_meta($post_id, 'rank_math_description', true);
            if (!empty($rm_desc)) {
                $existing = get_post_meta($post_id, '_aiseo_meta_description', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_meta_description', $rm_desc);
                    $imported = true;
                }
            }
            
            // Import focus keyword
            $rm_keyword = get_post_meta($post_id, 'rank_math_focus_keyword', true);
            if (!empty($rm_keyword)) {
                $existing = get_post_meta($post_id, '_aiseo_focus_keyword', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_focus_keyword', $rm_keyword);
                    $imported = true;
                }
            }
            
            // Import canonical URL
            $rm_canonical = get_post_meta($post_id, 'rank_math_canonical_url', true);
            if (!empty($rm_canonical)) {
                $existing = get_post_meta($post_id, '_aiseo_canonical_url', true);
                if (empty($existing) || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_canonical_url', $rm_canonical);
                    $imported = true;
                }
            }
            
            $rm_robots = get_post_meta($post_id, 'rank_math_robots', true);
            if (is_array($rm_robots) && $this->import_robot_flags(
                $post_id,
                in_array('noindex', $rm_robots, true),
                in_array('nofollow', $rm_robots, true),
                $options['overwrite']
            )) {
                $imported = true;
            }
            
            if ($imported) {
                $results['success']++;
            } else {
                $results['skipped']++;
            }
        }
        
        return $results;
    }
    
    /**
     * Import supported post fields from All in One SEO 4+ or its older post metadata.
     * A modern row takes precedence over stale metadata left behind by an upgrade.
     *
     * @param array $options Import options.
     * @return array|WP_Error Import results.
     */
    public function import_from_aioseo($options = []) {
        $options = wp_parse_args($options, array(
            'post_type' => $this->get_default_post_types(),
            'limit' => -1,
            'overwrite' => false,
        ));
        return $this->apply_source_posts($this->get_aioseo_source_posts($options['post_type']), $options);
    }

    /** Apply normalized fields from a source generator using the same overwrite and capability checks. */
    private function apply_source_posts($posts, $options) {
        $limit = (int) $options['limit'];
        $results = array('success' => 0, 'skipped' => 0, 'failed' => 0, 'imported_fields' => array());
        $preview = !empty($options['dry_run']);
        $processed = 0;
        foreach ($posts as $post_id => $fields) {
            $processed++;
            if (current_user_can('edit_post', $post_id)) {
                $changed = false;
                $failed = false;
                foreach ($fields as $key => $value) {
                    $meta_key = $key === 'primary_category' ? '_aiseo_primary_category' : $this->allowed_import_meta_key($key);
                    if (!$meta_key) {
                        continue;
                    }
                    $existing = get_post_meta($post_id, $meta_key, true);
                    $protected = in_array($key, array('primary_category', 'robots_index', 'robots_follow', 'robots_archive'), true)
                        ? metadata_exists('post', $post_id, $meta_key)
                        : $existing !== '';
                    $outcome = self::import_field_outcome($value, $existing, $protected, $options['overwrite']);
                    if ($outcome === 'changed') {
                        if ($preview || update_post_meta($post_id, $meta_key, wp_slash($value))) {
                            $changed = true;
                        } else {
                            $failed = true;
                            $outcome = 'failed';
                        }
                    }
                    if (!empty($options['report'])) {
                        $this->record_import_outcome($results, 'post', $post_id, $key, $outcome);
                    }
                }
                $results[$failed ? 'failed' : ($changed ? 'success' : 'skipped')]++;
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
        if (!$posts->valid() && is_wp_error($posts->getReturn())) {
            return $posts->getReturn();
        }
        return $results;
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
                'og_image' => 'wpseo_opengraph-image-id', 'noindex' => 'wpseo_noindex',
            ),
            'rankmath' => array(
                'title' => 'rank_math_title', 'description' => 'rank_math_description', 'canonical' => 'rank_math_canonical_url',
                'og_title' => 'rank_math_facebook_title', 'og_description' => 'rank_math_facebook_description',
                'og_image' => 'rank_math_facebook_image_id', 'noindex' => 'rank_math_robots',
                'nofollow' => 'rank_math_robots', 'noarchive' => 'rank_math_robots',
                'nosnippet' => 'rank_math_robots', 'noimageindex' => 'rank_math_robots',
            ),
            'seopress' => array(
                'title' => '_seopress_titles_title', 'description' => '_seopress_titles_desc', 'canonical' => '_seopress_robots_canonical',
                'og_title' => '_seopress_social_fb_title', 'og_description' => '_seopress_social_fb_desc',
                'og_image' => '_seopress_social_fb_img_attachment_id', 'noindex' => '_seopress_robots_index',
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
        $keys = array_unique(array_map(static function ($key) { return is_array($key) ? $key[0] : $key; }, $mapping));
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
                $value = $this->normalize_term_source_field($source, $field, $value, $term, $separator);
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
                $saved = $options['dry_run'] || $taxonomy_seo->update_term_meta($id, $term->taxonomy, $changed);
                foreach (array_keys($changed) as $field) {
                    $this->record_import_outcome($results, 'term', $id, $field, $saved ? 'changed' : 'failed');
                }
                $results['terms'] += (int) $saved;
            }
        }
        if (is_wp_error($terms->getReturn())) {
            $this->record_import_outcome($results, 'term', 0, 'source', 'failed');
        }
    }

    private function migrate_templates($source, $options, &$results) {
        $source_options = array('yoast' => 'wpseo_titles', 'rankmath' => 'rank-math-options-titles', 'seopress' => 'seopress_titles_option_name', 'aioseo' => 'aioseo_options_dynamic');
        $saved_source = get_option($source_options[$source], array());
        $saved_source = is_string($saved_source) && $source === 'aioseo' ? json_decode($saved_source, true) : $saved_source;
        $saved_source = is_array($saved_source) ? $saved_source : array();
        $destination = AISEO_Title_Templates::OPTION_KEY;
        $existing = (array) get_option($destination, array());
        $separator = $this->migration_separator($source);
        $changed = array();
        foreach (array('post' => 'post', 'page' => 'page', 'category' => 'category', 'post_tag' => 'tag') as $slug => $target) {
            $term = $slug === 'category' || $slug === 'post_tag';
            $aioseo_scope = $saved_source['searchAppearance'][$term ? 'taxonomies' : 'postTypes'][$slug] ?? array();
            if ($source === 'aioseo' && (in_array($aioseo_scope['show'] ?? true, array(false, 0, '0'), true)
                || !empty($aioseo_scope['advanced']['robotsMeta']['noindex']))) {
                $this->record_import_outcome($results, 'template', 0, $target . '_indexing', 'review');
            }
            foreach (array('title' => 'title', 'description' => 'metadesc') as $field => $yoast_key) {
                $key = $target . '_' . $field;
                if ($source === 'yoast') {
                    $value = $saved_source[$yoast_key . '-' . ($term ? 'tax-' : '') . $slug] ?? '';
                    if ($field === 'title' && is_string($value)) {
                        $value = str_replace('%%page%%', '%page%', $value);
                    }
                } elseif ($source === 'rankmath') {
                    $value = $saved_source[($term ? 'tax_' : 'pt_') . $slug . '_' . $field] ?? '';
                } elseif ($source === 'aioseo') {
                    $value = $aioseo_scope[$field === 'description' ? 'metaDescription' : 'title'] ?? '';
                } else {
                    $group = $term ? 'seopress_titles_tax_titles' : 'seopress_titles_single_titles';
                    $value = $saved_source[$group][$slug][$field] ?? '';
                }
                if (!is_string($value) || trim($value) === '') {
                    continue;
                }
                $value = $this->convert_migration_template($source, $value, $term);
                if ($value !== null) {
                    $value = sanitize_text_field(str_replace('%sep%', $separator, $value));
                    $value = $value === '' ? null : $value;
                }
                $outcome = self::import_field_outcome($value, $existing[$key] ?? null, array_key_exists($key, $existing), $options['overwrite']);
                if ($outcome === 'changed') {
                    $changed[$key] = $value;
                } else {
                    $this->record_import_outcome($results, 'template', 0, $key, $outcome);
                }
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

    /**
     * Read importable source posts in bounded batches, including inactive installations.
     * Used by setup and Bulk Operations to count the same records the importer uses.
     *
     * @param string|string[] $post_types WordPress post types to include.
     * @return Generator<int,array<string,string>,void,WP_Error|null>
     */
    private function get_aioseo_source_posts($post_types, $report = false, $published_only = false) {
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
                'post_id', 'title', 'description', 'canonical_url', 'focus_keyword', 'keyphrases',
                'robots_default', 'robots_noindex', 'robots_nofollow',
                'og_title', 'og_description', 'twitter_title', 'twitter_description', 'twitter_use_og',
            );
            $columns_sql = '`' . implode('`, `', array_intersect($import_columns, $available)) . '`';
        }
        $legacy_keys = array(
            '_aioseo_title', '_aioseo_description', '_aioseo_keywords',
            '_aioseop_title', '_aioseop_description', '_aioseop_keywords',
            '_aioseop_custom_link', '_aioseop_noindex', '_aioseop_nofollow',
        );
        $batches = $this->source_id_batches($post_types, $legacy_keys, $published_only, $has_table);
        foreach ($batches as $post_ids) {
            $rows = array();
            if ($has_table) {
                $id_sql = implode(', ', array_fill(0, count($post_ids), '%d'));
                // phpcs:ignore PluginCheck.Security.DirectDB.UnescapedDBParameter -- The selected identifiers are drawn from the fixed import column allowlist.
                $source_rows = $wpdb->get_results($wpdb->prepare(
                    // phpcs:ignore WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare -- The generated list contains one placeholder per post ID.
                    "SELECT {$columns_sql} FROM `{$table}` WHERE post_id IN ({$id_sql}) ORDER BY id",
                    $post_ids
                ), ARRAY_A);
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
                if ($fields) {
                    yield (int) $post_id => $fields;
                }
            }
        }
        return $batches->getReturn();
        // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQL.NotPrepared
    }

    /** @return array<string,string> */
    private function get_aioseo_source_fields($post_id, $row, $report) {
        $fields = array();
        if ($row !== null) {
            $keyphrases = json_decode((string) ($row['keyphrases'] ?? ''), true);
            // In newer versions a saved empty focus_keyword overrides the older JSON value.
            $focus = $row['focus_keyword'] ?? ($keyphrases['focus']['keyphrase'] ?? '');
            $fields = array(
                'meta_title' => $row['title'] ?? '',
                'meta_description' => $row['description'] ?? '',
                'canonical_url' => $row['canonical_url'] ?? '',
                'focus_keyword' => $focus,
                'og_title' => $row['og_title'] ?? '',
                'og_description' => $row['og_description'] ?? '',
                'twitter_title' => !empty($row['twitter_use_og']) ? ($row['og_title'] ?? '') : ($row['twitter_title'] ?? ''),
                'twitter_description' => !empty($row['twitter_use_og']) ? ($row['og_description'] ?? '') : ($row['twitter_description'] ?? ''),
            );
            if (isset($row['robots_default']) && (string) $row['robots_default'] === '0') {
                $fields['robots_index'] = (string) ($row['robots_noindex'] ?? '') === '1' ? '1' : '';
                $fields['robots_follow'] = (string) ($row['robots_nofollow'] ?? '') === '1' ? '1' : '';
            }
        } else {
            foreach (array('title' => 'meta_title', 'description' => 'meta_description', 'keywords' => 'focus_keyword') as $source => $target) {
                $value = get_post_meta($post_id, '_aioseo_' . $source, true);
                if ($value === '') {
                    $value = get_post_meta($post_id, '_aioseop_' . $source, true);
                }
                $fields[$target] = $source === 'keywords' && is_string($value) ? explode(',', $value, 2)[0] : $value;
            }
            $fields['canonical_url'] = get_post_meta($post_id, '_aioseop_custom_link', true);
            $fields['robots_index'] = in_array(get_post_meta($post_id, '_aioseop_noindex', true), array('on', '1'), true) ? '1' : '';
            $fields['robots_follow'] = in_array(get_post_meta($post_id, '_aioseop_nofollow', true), array('on', '1'), true) ? '1' : '';
        }
        foreach ($fields as $key => $value) {
            if (!is_scalar($value) || (string) $value === '') {
                unset($fields[$key]);
                continue;
            }
            if (strpos($key, 'title') !== false || strpos($key, 'description') !== false) {
                $value = $this->expand_aioseo_tags((string) $value, $post_id);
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

    /** Resolve common AIOSEO tags without rendering shortcodes or private post content. */
    private function expand_aioseo_tags($text, $post_id) {
        if (strpos($text, '#') === false) {
            return $text;
        }
        $post = get_post($post_id);
        $excerpt = $post && $post->post_password === '' ? $post->post_excerpt : '';
        $content = '';
        if ($post && $post->post_password === '' && preg_match('/#post_(?:content|excerpt)\b/', $text)) {
            $content = AISEO_Helpers::truncate_text(wp_strip_all_tags(strip_shortcodes($post->post_content)), 160);
        }
        $tags = array(
            'post_title' => $post ? $post->post_title : '',
            'site_title' => get_bloginfo('name'),
            'blog_title' => get_bloginfo('name'),
            'tagline' => get_bloginfo('description'),
            'site_description' => get_bloginfo('description'),
            'blog_description' => get_bloginfo('description'),
            'separator_sa' => $this->migration_separator('aioseo'),
            'post_content' => $content,
            'post_excerpt' => $excerpt !== '' ? $excerpt : $content,
            'post_excerpt_only' => $excerpt,
        );
        $unsupported = false;
        $pattern = '/(?<![\w#])#((?:post|site|blog|parent|author|current|archive|attachment|category|featured|tax|taxonomy|event)_[a-z0-9_]+|separator_sa|tagline|description|custom_field|page_number|permalink|alt_tag|search_term|categor(?:y|ies)|tag)\b/u';
        $text = preg_replace_callback($pattern, static function ($match) use ($tags, &$unsupported) {
            if (!array_key_exists($match[1], $tags)) {
                $unsupported = true;
                return $match[0];
            }
            return $tags[$match[1]];
        }, $text);
        return $unsupported ? '' : (string) $text;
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
        if (!empty($options['published_only']) || isset($options['only_fields']) || !empty($options['report']) || !empty($options['dry_run']) || !empty($options['include_terms']) || !empty($options['include_templates'])) {
            return $this->migrate_metadata($source, $options);
        }
        switch ($source) {
            case 'yoast':
                $result = $this->import_from_yoast($options);
                break;
            case 'rankmath':
                $result = $this->import_from_rankmath($options);
                break;
            case 'aioseo':
                $result = $this->import_from_aioseo($options);
                break;
            case 'seopress':
                $result = $this->import_from_seopress($options);
                break;
            case 'praison':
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
                    'skipped' => 0,
                    'errors' => isset($raw['errors']) && is_array($raw['errors']) ? $raw['errors'] : array(),
                    'details' => $raw,
                );
                break;
            default:
                $sources = self::additional_sources();
                if (!isset($sources[$source])) {
                    return new WP_Error('aiseo_import_source', __('Unknown import source.', 'seo-wordpress'));
                }
                $options = wp_parse_args($options, array('post_type' => 'any', 'limit' => -1, 'overwrite' => false));
                $result = $this->apply_source_posts($this->get_mapped_source_posts($sources[$source]['fields'], $options['post_type'], $source), $options);
        }
        if (is_array($result) && !isset($result['count']) && isset($result['success'])) {
            $result['count'] = $result['success'];
        }
        return $result;
    }

    /** Reported post, term, and template transfer for the explicit migration workflow. */
    private function migrate_metadata($source, $options) {
        $mappings = self::established_source_fields();
        foreach (self::additional_sources() as $slug => $settings) {
            $mappings[$slug] = $settings['fields'];
        }
        if (!isset($mappings[$source]) && $source !== 'aioseo') {
            return new WP_Error('aiseo_import_source', __('This source does not support a metadata preview.', 'seo-wordpress'));
        }
        $options = wp_parse_args($options, array(
            'post_type' => 'any', 'limit' => -1, 'overwrite' => false, 'dry_run' => false,
            'include_terms' => false, 'include_templates' => false, 'published_only' => false,
        ));
        if ($options['published_only'] && ($options['include_terms'] || $options['include_templates'])) {
            return new WP_Error('aiseo_import_scope', __('Import terms and templates separately from published posts.', 'seo-wordpress'));
        }
        if (isset($options['only_fields'])) {
            $selection = array_fill_keys((array) $options['only_fields'], true);
            if (!$selection || empty($mappings[$source]) || array_diff_key($selection, $mappings[$source]) || $options['include_terms'] || $options['include_templates']) {
                return new WP_Error('aiseo_import_selection', __('Select supported post fields only. Omit term and template switches for selective imports.', 'seo-wordpress'));
            }
            $mappings[$source] = array_intersect_key($mappings[$source], $selection);
        }
        $options['report'] = true;
        $term_fields = self::term_source_fields();
        if ((!empty($options['include_terms']) || !empty($options['include_templates'])) && !current_user_can('manage_options')) {
            return new WP_Error('aiseo_import_permission', __('Only site administrators may include taxonomy and global settings.', 'seo-wordpress'), array('status' => 403));
        }
        $posts = $source === 'aioseo'
            ? $this->get_aioseo_source_posts($options['post_type'], true, $options['published_only'])
            : $this->get_mapped_source_posts($mappings[$source], $options['post_type'], $source, true, $options['published_only']);
        $result = $this->apply_source_posts($posts, $options);
        if (is_wp_error($result)) {
            return $result;
        }
        $result += array('fields' => array(), 'examples' => array(), 'terms' => 0, 'templates' => 0, 'unsupported' => array());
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
        return $result;
    }

    /**
     * Import from SEOPress post meta.
     *
     * @param array $options Import options.
     * @return array|WP_Error
     */
    public function import_from_seopress($options = array()) {
        $defaults = array(
            'post_type' => $this->get_default_post_types(),
            'limit' => -1,
            'overwrite' => false,
        );
        $options = wp_parse_args($options, $defaults);
        $posts = get_posts(array(
            'post_type' => $options['post_type'],
            'posts_per_page' => $options['limit'],
            'post_status' => 'any',
            'fields' => 'ids',
        ));
        if (empty($posts)) {
            return new WP_Error('no_posts', __('No posts found', 'seo-wordpress'));
        }
        $results = array(
            'success' => 0,
            'skipped' => 0,
            'failed' => 0,
            'count' => 0,
        );
        foreach ($posts as $post_id) {
            if (!current_user_can('edit_post', $post_id)) {
                $results['failed']++;
                continue;
            }
            $imported = false;
            $title = get_post_meta($post_id, '_seopress_titles_title', true);
            if (is_string($title) && $title !== '') {
                $existing = get_post_meta($post_id, '_aiseo_meta_title', true);
                if ($existing === '' || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_meta_title', sanitize_text_field($title));
                    $imported = true;
                }
            }
            $desc = get_post_meta($post_id, '_seopress_titles_desc', true);
            if (is_string($desc) && $desc !== '') {
                $existing = get_post_meta($post_id, '_aiseo_meta_description', true);
                if ($existing === '' || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_meta_description', sanitize_textarea_field($desc));
                    $imported = true;
                }
            }
            $keyword = get_post_meta($post_id, '_seopress_analysis_target_kw', true);
            if (is_string($keyword) && $keyword !== '') {
                $existing = get_post_meta($post_id, '_aiseo_focus_keyword', true);
                if ($existing === '' || $options['overwrite']) {
                    $first = trim(explode(',', $keyword)[0]);
                    update_post_meta($post_id, '_aiseo_focus_keyword', sanitize_text_field($first));
                    $imported = true;
                }
            }
            $canonical = get_post_meta($post_id, '_seopress_robots_canonical', true);
            if (is_string($canonical) && $canonical !== '') {
                $existing = get_post_meta($post_id, '_aiseo_canonical_url', true);
                if ($existing === '' || $options['overwrite']) {
                    update_post_meta($post_id, '_aiseo_canonical_url', esc_url_raw($canonical));
                    $imported = true;
                }
            }
            $noindex = get_post_meta($post_id, '_seopress_robots_index', true) === 'yes';
            $nofollow = get_post_meta($post_id, '_seopress_robots_follow', true) === 'yes';
            if ($this->import_robot_flags($post_id, $noindex, $nofollow, $options['overwrite'])) {
                $imported = true;
            }
            if ($imported) {
                $results['success']++;
            } else {
                $results['skipped']++;
            }
        }
        $results['count'] = $results['success'];
        return $results;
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
            'canonical_url' => '_aiseo_canonical_url',
            'robots_index' => '_aiseo_noindex',
            'robots_follow' => '_aiseo_nofollow',
            'robots_archive' => '_aiseo_noarchive',
            'og_title' => '_aiseo_og_title',
            'og_description' => '_aiseo_og_description',
            'twitter_title' => '_aiseo_twitter_title',
            'twitter_description' => '_aiseo_twitter_description',
        );

        $key = sanitize_key($key);

        return isset($allowed[$key]) ? $allowed[$key] : '';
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
            return esc_url_raw($value);
        }

        if ($key === 'robots_index') {
            return in_array($value, array('noindex', '1', 'true'), true) ? '1' : '0';
        }

        if ($key === 'robots_follow') {
            return in_array($value, array('nofollow', '1', 'true'), true) ? '1' : '0';
        }
        if ($key === 'robots_archive') {
            return in_array($value, array('noarchive', '1', 'true'), true) ? '1' : '0';
        }

        if ($key === 'meta_description' || $key === 'og_description' || $key === 'twitter_description') {
            return sanitize_textarea_field($value);
        }

        return sanitize_text_field($value);
    }

    /**
     * Write runtime noindex/nofollow keys used by meta tags and sitemaps.
     *
     * @param int  $post_id   Post ID.
     * @param bool $noindex   Whether the source plugin marked the post noindex.
     * @param bool $nofollow  Whether the source plugin marked the post nofollow.
     * @param bool $overwrite Replace existing AISEO robots flags.
     * @return bool True when at least one flag was written.
     */
    private function import_robot_flags($post_id, $noindex, $nofollow, $overwrite) {
        $imported = false;
        if ($noindex) {
            $existing = get_post_meta($post_id, '_aiseo_noindex', true);
            if ($overwrite || !in_array($existing, array(true, 1, '1'), true)) {
                update_post_meta($post_id, '_aiseo_noindex', '1');
                $imported = true;
            }
        }
        if ($nofollow) {
            $existing = get_post_meta($post_id, '_aiseo_nofollow', true);
            if ($overwrite || !in_array($existing, array(true, 1, '1'), true)) {
                update_post_meta($post_id, '_aiseo_nofollow', '1');
                $imported = true;
            }
        }
        return $imported;
    }
}

<?php
/**
 * AISEO Bulk Editing Class
 * 
 * Bulk edit SEO metadata for multiple posts at once
 *
 * @package AISEO
 * @since 1.2.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Bulk_Edit {
    
    /**
     * Get paginated posts for inline bulk SEO editing.
     *
     * Supported $args:
     *  - paged       (int)          Page number (default 1)
     *  - per_page    (int)          Items per page (default 25, max 100; also accepts legacy posts_per_page)
     *  - s           (string)       Search query
     *  - post_type   (string|array) Specific post type(s) or 'all'/'any' (default: all public non-attachment CPTs)
     *  - post_status (string|array) Post status(es) or 'any' (default: publish, draft, pending, future, private)
     *  - filter      (string)       all | missing_title | missing_desc | missing_keyword
     *  - orderby     (string)       date | title | modified | ID
     *  - order       (string)       ASC | DESC
     *
     * @param array $args Query arguments
     * @return array{items:array,total:int,total_pages:int,paged:int,per_page:int,post_types:array}
     */
    public function get_posts_for_editing($args = []) {
        $public_objects = get_post_types(array('public' => true), 'objects');
        unset($public_objects['attachment']);

        $available_post_types = array();
        foreach ($public_objects as $slug => $obj) {
            $available_post_types[$slug] = (isset($obj->labels->singular_name) && $obj->labels->singular_name !== '')
                ? (string) $obj->labels->singular_name
                : (string) $slug;
        }
        $all_type_slugs = array_keys($available_post_types);
        if (empty($all_type_slugs)) {
            $all_type_slugs = array('post', 'page');
        }

        $default_statuses = array('publish', 'draft', 'pending', 'future', 'private');

        $defaults = array(
            'paged' => 1,
            'per_page' => null,
            'posts_per_page' => null,
            's' => '',
            'post_type' => $all_type_slugs,
            'post_status' => 'any',
            'filter' => 'all',
            'orderby' => 'date',
            'order' => 'DESC',
        );

        $args = wp_parse_args($args, $defaults);

        $paged = max(1, absint($args['paged']));
        if ($args['per_page'] !== null && $args['per_page'] !== '') {
            $per_page = absint($args['per_page']);
        } elseif ($args['posts_per_page'] !== null && $args['posts_per_page'] !== '') {
            $per_page = absint($args['posts_per_page']);
        } else {
            $per_page = 25;
        }
        $per_page = min(100, max(1, $per_page));

        // Resolve post_type(s) against public non-attachment CPTs.
        $requested_types = $args['post_type'];
        if (empty($requested_types) || $requested_types === 'any' || $requested_types === 'all') {
            $post_types = $all_type_slugs;
        } elseif (is_string($requested_types)) {
            $sanitized_type = sanitize_key($requested_types);
            $post_types = in_array($sanitized_type, $all_type_slugs, true) ? array($sanitized_type) : $all_type_slugs;
        } elseif (is_array($requested_types)) {
            $filtered_types = array_values(array_intersect(array_map('sanitize_key', $requested_types), $all_type_slugs));
            $post_types = !empty($filtered_types) ? $filtered_types : $all_type_slugs;
        } else {
            $post_types = $all_type_slugs;
        }

        // Resolve post_status excluding auto-draft and trash by default.
        $requested_status = $args['post_status'];
        if (empty($requested_status) || $requested_status === 'any' || $requested_status === 'all') {
            $post_status = $default_statuses;
        } elseif (is_string($requested_status)) {
            $sanitized_status = sanitize_key($requested_status);
            $post_status = in_array($sanitized_status, $default_statuses, true) ? $sanitized_status : $default_statuses;
        } elseif (is_array($requested_status)) {
            $filtered_statuses = array_values(array_intersect(array_map('sanitize_key', $requested_status), $default_statuses));
            $post_status = !empty($filtered_statuses) ? $filtered_statuses : $default_statuses;
        } else {
            $post_status = $default_statuses;
        }

        $allowed_orderby = array('date', 'title', 'modified', 'ID');
        $orderby = in_array($args['orderby'], $allowed_orderby, true) ? $args['orderby'] : 'date';
        $order = strtoupper((string) $args['order']) === 'ASC' ? 'ASC' : 'DESC';
        $search = sanitize_text_field((string) $args['s']);
        $filter = sanitize_key((string) $args['filter']);

        $query_args = array(
            'post_type' => $post_types,
            'post_status' => $post_status,
            'posts_per_page' => $per_page,
            'paged' => $paged,
            'orderby' => $orderby,
            'order' => $order,
            'ignore_sticky_posts' => true,
            'update_post_meta_cache' => true,
            'update_post_term_cache' => false,
        );

        if (!current_user_can('edit_others_posts')) {
            $query_args['author'] = get_current_user_id();
        }

        if ($search !== '') {
            $query_args['s'] = $search;
        }

        $filter_meta_map = array(
            'missing_title' => '_aiseo_meta_title',
            'missing_desc' => '_aiseo_meta_description',
            'missing_keyword' => '_aiseo_focus_keyword',
        );

        if (isset($filter_meta_map[$filter])) {
            $meta_key = $filter_meta_map[$filter];
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin paginated bulk editor filter (capped at 100 rows per page).
            $query_args['meta_query'] = array(
                'relation' => 'OR',
                array(
                    'key' => $meta_key,
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key' => $meta_key,
                    'value' => '',
                    'compare' => '=',
                ),
            );
        }

        $query = new WP_Query($query_args);
        $items = array();

        foreach ($query->posts as $post) {
            if (!current_user_can('edit_post', $post->ID)) {
                continue;
            }

            $has_score = metadata_exists('post', $post->ID, '_aiseo_seo_score');
            $raw_score = $has_score ? get_post_meta($post->ID, '_aiseo_seo_score', true) : '';
            $edit_link = get_edit_post_link($post->ID, 'raw');

            $items[] = array(
                'ID' => (int) $post->ID,
                'post_title' => (string) $post->post_title,
                'title' => (string) $post->post_title,
                'post_type' => (string) $post->post_type,
                'post_status' => (string) $post->post_status,
                'status' => (string) $post->post_status,
                'date' => (string) $post->post_date,
                'edit_link' => is_string($edit_link) ? $edit_link : '',
                'meta_title' => (string) get_post_meta($post->ID, '_aiseo_meta_title', true),
                'meta_description' => (string) get_post_meta($post->ID, '_aiseo_meta_description', true),
                'focus_keyword' => (string) get_post_meta($post->ID, '_aiseo_focus_keyword', true),
                'seo_score' => ($has_score && is_numeric($raw_score)) ? (int) $raw_score : null,
                'canonical_url' => (string) get_post_meta($post->ID, '_aiseo_canonical_url', true),
                'robots_index' => (string) (get_post_meta($post->ID, '_aiseo_robots_index', true) ?: 'index'),
                'robots_follow' => (string) (get_post_meta($post->ID, '_aiseo_robots_follow', true) ?: 'follow'),
            );
        }

        return array(
            'items' => $items,
            'total' => (int) $query->found_posts,
            'total_pages' => (int) $query->max_num_pages,
            'paged' => $paged,
            'per_page' => $per_page,
            'post_types' => $available_post_types,
        );
    }
    
    /**
     * Bulk update metadata for multiple posts
     *
     * @param array $updates Array of post IDs and their metadata updates
     * @return array Results with success/error for each post
     */
    public function bulk_update($updates) {
        if (empty($updates) || !is_array($updates)) {
            return new WP_Error('invalid_data', __('Invalid update data provided', 'seo-wordpress'));
        }
        
        $results = [
            'success' => 0,
            'failed' => 0,
            'errors' => [],
            'updated' => []
        ];
        
        foreach ($updates as $update) {
            if (!is_array($update)) {
                $results['failed']++;
                $results['errors'][] = __('Invalid update entry in update data', 'seo-wordpress');
                continue;
            }
            if (!isset($update['post_id'])) {
                $results['failed']++;
                $results['errors'][] = __('Missing post_id in update data', 'seo-wordpress');
                continue;
            }
            
            $post_id = absint($update['post_id']);
            $post = get_post($post_id);
            
            if (!$post) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('Post %d not found', 'seo-wordpress'),
                    $post_id
                );
                continue;
            }

            if (!current_user_can('edit_post', $post_id)) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('You are not allowed to edit post %d.', 'seo-wordpress'),
                    $post_id
                );
                continue;
            }
            
            // Update each metadata field if provided
            $updated_fields = [];
            
            if (isset($update['meta_title'])) {
                update_post_meta($post_id, '_aiseo_meta_title', sanitize_text_field($update['meta_title']));
                $updated_fields[] = 'meta_title';
            }
            
            if (isset($update['meta_description'])) {
                update_post_meta($post_id, '_aiseo_meta_description', sanitize_textarea_field($update['meta_description']));
                $updated_fields[] = 'meta_description';
            }
            
            if (isset($update['focus_keyword'])) {
                update_post_meta($post_id, '_aiseo_focus_keyword', sanitize_text_field($update['focus_keyword']));
                $updated_fields[] = 'focus_keyword';
            }
            
            if (isset($update['canonical_url'])) {
                update_post_meta($post_id, '_aiseo_canonical_url', esc_url_raw($update['canonical_url']));
                $updated_fields[] = 'canonical_url';
            }
            
            if (isset($update['robots_index'])) {
                $robots_index = in_array($update['robots_index'], array('index', 'noindex'), true) ? $update['robots_index'] : 'index';
                update_post_meta($post_id, '_aiseo_robots_index', $robots_index);
                update_post_meta($post_id, '_aiseo_noindex', $robots_index === 'noindex' ? '1' : '0');
                $updated_fields[] = 'robots_index';
            }
            
            if (isset($update['robots_follow'])) {
                $robots_follow = in_array($update['robots_follow'], array('follow', 'nofollow'), true) ? $update['robots_follow'] : 'follow';
                update_post_meta($post_id, '_aiseo_robots_follow', $robots_follow);
                update_post_meta($post_id, '_aiseo_nofollow', $robots_follow === 'nofollow' ? '1' : '0');
                $updated_fields[] = 'robots_follow';
            }
            
            if (!empty($updated_fields)) {
                $results['success']++;
                $results['updated'][] = [
                    'post_id' => $post_id,
                    'fields' => $updated_fields
                ];
            } else {
                $results['failed']++;
                $results['errors'][] = sprintf('No valid fields to update for post %d', $post_id);
            }
        }
        
        return $results;
    }
    
    /**
     * Bulk generate metadata using AI
     *
     * @param array $post_ids Array of post IDs
     * @param array $options Generation options (meta_types, overwrite)
     * @return array Results
     */
    public function bulk_generate($post_ids, $options = []) {
        if (empty($post_ids) || !is_array($post_ids)) {
            return new WP_Error('invalid_data', __('Invalid post IDs provided', 'seo-wordpress'));
        }
        
        $defaults = [
            'meta_types' => ['title', 'description'],
            'overwrite' => false
        ];
        
        $options = wp_parse_args($options, $defaults);
        
        $options['meta_types'] = array_intersect((array) $options['meta_types'], array('title', 'description'));
        if (!$options['meta_types']) {
            return new WP_Error('invalid_meta_types', __('Select a title or description to generate.', 'seo-wordpress'));
        }

        $results = [
            'success' => 0,
            'failed' => 0,
            'skipped' => 0,
            'errors' => [],
            'failed_posts' => [],
            'generated' => []
        ];
        
        $api = new AISEO_API();
        $total_posts = count($post_ids);
        $index = 0;
        
        foreach ($post_ids as $post_id) {
            $index++;
            $post_id = absint($post_id);
            $post = $post_id ? get_post($post_id) : null;
            
            if (!$post) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('Post %d not found', 'seo-wordpress'),
                    $post_id
                );
                continue;
            }

            if (!current_user_can('edit_post', $post_id)) {
                $results['failed']++;
                $results['errors'][] = sprintf(
                    /* translators: %d: post ID */
                    __('You are not allowed to edit post %d.', 'seo-wordpress'),
                    $post_id
                );
                continue;
            }
            
            if ($post->post_password !== '') {
                $results['failed_posts'][] = $post_id;
                $results['failed']++;
                $results['errors'][] = __('Protected content is excluded from bulk generation.', 'seo-wordpress');
                continue;
            }
            $generated_fields = [];
            $had_error = false;
            
            $requested = false;
            $focus_keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
            foreach (array_unique($options['meta_types']) as $field) {
                $key = '_aiseo_meta_' . $field;
                $existing = get_post_meta($post_id, $key, true);
                if ($existing !== '' && !$options['overwrite']) {
                    $results['skipped']++;
                    continue;
                }
                $requested = true;
                $value = $field === 'title'
                    ? $api->generate_title($post->post_content, $focus_keyword)
                    : $api->generate_meta_description($post->post_content, $focus_keyword);
                if (!is_wp_error($value)) {
                    $value = $field === 'title' ? sanitize_text_field($value) : sanitize_textarea_field($value);
                    if ($value === '') {
                        $value = new WP_Error('empty_metadata', __('Generated metadata was empty.', 'seo-wordpress'));
                    } elseif (get_post_meta($post_id, $key, true) !== $existing) {
                        $value = new WP_Error('metadata_changed', __('Metadata changed during generation.', 'seo-wordpress'));
                    } elseif (!update_post_meta($post_id, $key, wp_slash($value), $existing) && get_post_meta($post_id, $key, true) !== $value) {
                        $value = new WP_Error('save_metadata', __('Could not save the generated metadata.', 'seo-wordpress'));
                    }
                }
                if (is_wp_error($value)) {
                    $had_error = true;
                    $results['errors'][] = $value->get_error_message();
                } else {
                    $generated_fields[] = $field;
                }
            }
            if ($generated_fields) {
                $results['generated'][] = array('post_id' => $post_id, 'fields' => $generated_fields);
            }
            if ($had_error) {
                $results['failed_posts'][] = $post_id;
                $results['failed']++;
            } elseif ($generated_fields) {
                $results['success']++;
            }

            // Rate limiting between posts
            if ($requested && $index < $total_posts) {
                sleep(2);
            }
        }
        
        return $results;
    }
    
    /**
     * Bulk delete metadata
     *
     * @param array $post_ids Array of post IDs
     * @param array $meta_keys Metadata keys to delete
     * @return array Results
     */
    public function bulk_delete($post_ids, $meta_keys = []) {
        if (empty($post_ids) || !is_array($post_ids)) {
            return new WP_Error('invalid_data', __('Invalid post IDs provided', 'seo-wordpress'));
        }
        
        $allowed_meta_keys = [
            '_aiseo_meta_title',
            '_aiseo_meta_description',
            '_aiseo_focus_keyword',
            '_aiseo_canonical_url',
            '_aiseo_robots_index',
            '_aiseo_robots_follow'
        ];

        if (empty($meta_keys)) {
            $meta_keys = $allowed_meta_keys;
        } else {
            $meta_keys = array_values(array_intersect($meta_keys, $allowed_meta_keys));
        }

        if (empty($meta_keys)) {
            return new WP_Error('invalid_data', __('No valid metadata keys to delete', 'seo-wordpress'));
        }
        
        $results = [
            'success' => 0,
            'failed' => 0,
            'deleted' => []
        ];
        
        foreach ($post_ids as $post_id) {
            $post_id = absint($post_id);
            $post = get_post($post_id);
            
            if (!$post || !current_user_can('edit_post', $post_id)) {
                $results['failed']++;
                continue;
            }
            
            $deleted_fields = [];
            foreach ($meta_keys as $key) {
                delete_post_meta($post_id, $key);
                $deleted_fields[] = $key;
            }
            
            $results['success']++;
            $results['deleted'][] = [
                'post_id' => $post_id,
                'fields' => $deleted_fields
            ];
        }
        
        return $results;
    }
    
    /**
     * Preview bulk changes without applying them
     *
     * @param array $updates Array of post IDs and their metadata updates
     * @return array Preview of changes
     */
    public function preview_changes($updates) {
        if (empty($updates) || !is_array($updates)) {
            return new WP_Error('invalid_data', __('Invalid update data provided', 'seo-wordpress'));
        }
        
        $preview = [];
        
        foreach ($updates as $update) {
            if (!is_array($update) || !isset($update['post_id'])) {
                continue;
            }
            
            $post_id = absint($update['post_id']);
            $post = get_post($post_id);
            
            if (!$post || !current_user_can('edit_post', $post_id)) {
                continue;
            }
            
            $changes = [
                'post_id' => $post_id,
                'post_title' => $post->post_title,
                'before' => [],
                'after' => []
            ];
            
            // Compare each field
            if (isset($update['meta_title'])) {
                $changes['before']['meta_title'] = get_post_meta($post_id, '_aiseo_meta_title', true);
                $changes['after']['meta_title'] = sanitize_text_field($update['meta_title']);
            }
            
            if (isset($update['meta_description'])) {
                $changes['before']['meta_description'] = get_post_meta($post_id, '_aiseo_meta_description', true);
                $changes['after']['meta_description'] = sanitize_textarea_field($update['meta_description']);
            }
            
            if (isset($update['focus_keyword'])) {
                $changes['before']['focus_keyword'] = get_post_meta($post_id, '_aiseo_focus_keyword', true);
                $changes['after']['focus_keyword'] = sanitize_text_field($update['focus_keyword']);
            }
            
            $preview[] = $changes;
        }
        
        return $preview;
    }
}

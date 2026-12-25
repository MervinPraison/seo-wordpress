<?php
/**
 * AISEO Internal Linking Suggestions
 *
 * AI-powered internal linking recommendations and analysis
 *
 * @package AISEO
 * @since 1.7.0
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/class-aiseo-link-index.php';

/**
 * Internal Linking Suggestions Class
 */
class AISEO_Internal_Linking {
    
    /**
     * Cache duration in seconds (24 hours)
     */
    const CACHE_DURATION = 86400;
    
    /**
     * Maximum posts to analyze at once
     */
    const MAX_POSTS_TO_ANALYZE = 20;

    private const SUGGESTIONS_CACHE = 'suggestions_v2';
    
    /**
     * Get cache key for suggestions
     */
    private function get_cache_key($post_id, $type) {
        return 'aiseo_linking_' . $type . '_' . $post_id;
    }
    
    /**
     * Clear cache for a post
     */
    public function clear_cache($post_id) {
        delete_transient($this->get_cache_key($post_id, self::SUGGESTIONS_CACHE));
        delete_transient($this->get_cache_key($post_id, 'distribution'));
        delete_transient($this->get_cache_key($post_id, 'opportunities'));
    }
    
    /**
     * Check whether an AI provider (WP 7.0+ AI Connectors or OpenAI API key) is ready.
     *
     * @return bool
     */
    private function is_ai_ready() {
        if (class_exists('AISEO_Helpers') && method_exists('AISEO_Helpers', 'is_ai_ready')) {
            return AISEO_Helpers::is_ai_ready();
        }
        if (class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready()) {
            return true;
        }
        return (bool) AISEO_Helpers::get_api_key();
    }

    /** Check whether visitors can open a suggested destination. */
    private function is_public_destination($post) {
        return AISEO_Link_Index::eligible($post) && $this->is_unrestricted($post);
    }

    /** Use the same access checks for suggested destinations and provider input. */
    private function is_unrestricted($post) {
        return is_post_type_viewable($post->post_type) && AISEO_Agent_Discovery::anonymous_post_access_allowed($post);
    }

    /** Check current visibility and permalinks before reusing a cached result. */
    private function cached_destinations_are_current($suggestions) {
        foreach ($suggestions as $suggestion) {
            $target = get_post($suggestion['post_id']);
            if (!$this->is_public_destination($target)
                || get_permalink($target) !== $suggestion['post_url']
                || $target->post_title !== $suggestion['post_title']) {
                return false;
            }
        }
        return true;
    }

    /**
     * Clear all internal linking caches
     */
    public function clear_all_caches() {
        global $wpdb;
        delete_transient('aiseo_orphan_posts');
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared -- Clearing transients
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_aiseo_linking_') . '%'
        ));
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Clearing transients
        $wpdb->query($wpdb->prepare(
            "DELETE FROM {$wpdb->options} WHERE option_name LIKE %s",
            $wpdb->esc_like('_transient_timeout_aiseo_linking_') . '%'
        ));
    }
    
    /**
     * Get AI-powered internal link suggestions for a post
     *
     * @param int $post_id Post ID
     * @param array $options Options (limit, exclude_ids, context)
     * @return array|WP_Error Link suggestions or error
     */
    public function get_suggestions($post_id, $options = []) {
        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('invalid_post', 'Invalid post ID');
        }
        
        $defaults = [
            'limit' => 5,
            'exclude_ids' => [],
            'context' => 'auto', // auto, related, orphan
            'min_relevance' => 0.5,
            'use_cache' => true,
            'force_refresh' => false
        ];
        $options = wp_parse_args($options, $defaults);
        $post_id = (int) $post->ID;
        $options['limit'] = is_numeric($options['limit']) ? max(1, min(self::MAX_POSTS_TO_ANALYZE + 10, (int) $options['limit'])) : 5;
        $options['exclude_ids'] = array_map('absint', array_filter((array) $options['exclude_ids'], 'is_numeric'));
        $public_types = array_values(array_filter(AISEO_Link_Index::types(), 'is_post_type_viewable'));
        $configured_types = get_option('aiseo_sitemap_post_types', null);
        $post_types = is_array($configured_types) && $configured_types
            ? array_values(array_intersect($public_types, $configured_types)) : $public_types;
        $status = get_post_status_object(get_post_status($post));
        $use_ai = $post->post_type !== 'attachment' && $status && !$status->private && !$status->internal
            && $this->is_unrestricted($post) && $this->is_ai_ready();
        $cache_key = $this->get_cache_key($post_id, self::SUGGESTIONS_CACHE);
        $source_version = md5($post->post_title . "\0" . $post->post_content);
        $cache_options = array($source_version, $options['limit'], $options['exclude_ids'], $options['min_relevance'], $post_types, $use_ai);
        
        // Check cache first (unless force refresh)
        if ($options['use_cache'] && !$options['force_refresh']) {
            $cached = get_transient($cache_key);
            if (isset($cached['options'], $cached['result']['suggestions']) && $cached['options'] === $cache_options
                && $this->cached_destinations_are_current($cached['result']['suggestions'])) {
                $cached['result']['cached'] = true;
                return $cached['result'];
            }
        }
        
        // Get post content and metadata
        $content = $post->post_content;
        $title = $post->post_title;
        $provider_content = $use_ai ? (new AISEO_Markdown())->post_body_to_markdown($post) : '';
        
        // Find related posts using AI
        $related_posts = $post_types ? $this->find_related_posts($post, $provider_content, $options, $post_types, $use_ai) : [];
        
        // Generate anchor text suggestions for each related post
        $suggestions = [];
        foreach ($related_posts as $related) {
            $related_post = get_post($related['post']->ID);
            if (!$this->is_public_destination($related_post)) {
                continue;
            }
            $anchor_suggestions = $this->suggest_anchor_text($provider_content, $related_post, $use_ai);
            
            $suggestions[] = [
                'post_id' => $related_post->ID,
                'post_title' => $related_post->post_title,
                'post_url' => get_permalink($related_post->ID),
                'post_type' => $related_post->post_type,
                'relevance_score' => $related['relevance_score'],
                'anchor_suggestions' => $anchor_suggestions,
                'context' => $this->extract_context($content, $related_post->post_title),
                'reason' => $related['reason'],
                'cornerstone' => get_post_meta($related_post->ID, '_aiseo_cornerstone', true) === '1',
            ];
        }
        
        $result = [
            'post_id' => $post_id,
            'post_title' => $title,
            'suggestions' => $suggestions,
            'total' => count($suggestions),
            'generated_at' => current_time('mysql'),
            'cached' => false
        ];
        
        // Cache the results
        if ($options['use_cache']) {
            set_transient($cache_key, array('options' => $cache_options, 'result' => $result), self::CACHE_DURATION);
        }
        
        return $result;
    }
    
    /**
     * Find related posts using AI
     *
     * @param WP_Post $source Source post.
     * @param string $provider_content Source text stripped of restricted markup.
     * @param array $options Options
     * @param array $post_types Public post types eligible as destinations.
     * @param bool $use_ai Whether the source can be sent to the AI provider.
     * @return array Ranked candidate posts.
     */
    private function find_related_posts($source, $provider_content, $options, $post_types, $use_ai) {
        // Get all published posts (excluding current post)
        // Limit to recent posts for performance on large sites
        $posts_per_page = min(self::MAX_POSTS_TO_ANALYZE, 50);
        
        $exclude_ids = array_merge(array($source->ID), $options['exclude_ids']);

        $args = [
            'post_type' => $post_types,
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => $posts_per_page,
            // phpcs:ignore WordPressVIPMinimum.Performance.WPQueryParams.PostNotIn_post__not_in -- Necessary to exclude current post
            'post__not_in' => $exclude_ids,
            'orderby' => 'date',
            'order' => 'DESC',
            'no_found_rows' => true, // Performance optimization
            'update_post_meta_cache' => false, // Don't load meta
            'update_post_term_cache' => false // Don't load terms
        ];
        
        $posts = get_posts($args);
        $exclude_lookup = array_fill_keys($exclude_ids, true);
        $cornerstones_raw = get_posts(array(
            'post_type' => $post_types,
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => 10 + count($exclude_lookup),
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Small bounded cornerstone lookup with no_found_rows.
            'meta_query' => array(
                array(
                    'key' => '_aiseo_cornerstone',
                    'value' => '1',
                ),
            ),
            'no_found_rows' => true,
        ));
        $cornerstones = array();
        foreach ($cornerstones_raw as $candidate) {
            if (!isset($exclude_lookup[$candidate->ID]) && $this->is_public_destination($candidate)) {
                $cornerstones[] = $candidate;
                if (count($cornerstones) >= 10) {
                    break;
                }
            }
        }
        $by_id = array();
        foreach (array_merge($cornerstones, $posts) as $candidate) {
            if (!isset($exclude_lookup[$candidate->ID]) && $this->is_public_destination($candidate)) {
                $by_id[$candidate->ID] = $candidate;
            }
        }
        
        if (!$by_id) {
            return [];
        }

        if (!$use_ai) {
            return $this->fallback_related_posts($source->post_content, $by_id, $options['limit']);
        }
        
        // Use AI to analyze relevance
        $api = new AISEO_API();
        
        // Create a concise summary of the current post
        $current_summary = wp_trim_words($provider_content, 100);
        
        // Build prompt for AI to find related posts
        $posts_data = [];
        $markdown = new AISEO_Markdown();
        foreach ($by_id as $post) {
            $posts_data[] = [
                'id' => $post->ID,
                'title' => $post->post_title,
                'excerpt' => wp_trim_words($markdown->post_body_to_markdown($post), 50)
            ];
        }
        
        $prompt = "Analyze the following post and identify the most related posts for internal linking.\n\n";
        $prompt .= "Current Post:\n";
        $prompt .= "Title: {$source->post_title}\n";
        $prompt .= "Content: {$current_summary}\n\n";
        $prompt .= "Available Posts:\n";
        $prompt .= wp_json_encode($posts_data, JSON_PRETTY_PRINT) . "\n\n";
        $prompt .= "Return a JSON array of the top {$options['limit']} most related posts with relevance scores (0-1) and reasons.\n";
        $prompt .= "Format: [{\"id\": 123, \"relevance_score\": 0.9, \"reason\": \"Both discuss SEO optimization\"}]\n";
        $prompt .= "Only return the JSON array, no other text.";
        
        $response = $api->make_request($prompt, [
            'temperature' => 0.3,
            'max_tokens' => 500
        ]);
        
        $related_data = is_wp_error($response) ? null : json_decode($response, true);
        
        if (!is_array($related_data)) {
            // Fallback to simple keyword matching
            return $this->fallback_related_posts($source->post_content, $by_id, $options['limit']);
        }
        
        $related_posts = [];
        foreach ($related_data as $item) {
            $id = $item['id'] ?? null;
            if ((!is_int($id) && !is_string($id)) || !isset($by_id[$id]) || isset($related_posts[$id])) {
                continue;
            }
            $score = isset($item['relevance_score']) && is_numeric($item['relevance_score'])
                ? max(0, min(1, (float) $item['relevance_score'])) : 0.7;
            $reason = isset($item['reason']) && is_string($item['reason']) ? $item['reason'] : 'Related content';
            if (get_post_meta($id, '_aiseo_cornerstone', true) === '1') {
                $score = min(1, $score + 0.15);
                $reason .= ' (cornerstone)';
            }
            if ($score >= $options['min_relevance']) {
                $related_posts[$id] = array('post' => $by_id[$id], 'relevance_score' => $score, 'reason' => $reason);
            }
        }
        
        return array_slice($related_posts, 0, $options['limit']);
    }
    
    /**
     * Fallback method to find related posts using keyword matching
     *
     * @param string $content Post content
     * @param array $posts Available posts
     * @param int $limit Limit
     * @return array Related posts
     */
    private function fallback_related_posts($content, $posts, $limit) {
        // Extract keywords from content
        $keywords = $this->extract_keywords($content);
        
        $scored_posts = [];
        foreach ($posts as $post) {
            $score = 0;
            $post_content = strtolower($post->post_title . ' ' . $post->post_content);
            
            foreach ($keywords as $keyword) {
                if (stripos($post_content, $keyword) !== false) {
                    $score += 0.2;
                }
            }
            
            $cornerstone = get_post_meta($post->ID, '_aiseo_cornerstone', true) === '1';
            if ($cornerstone) {
                $score += 0.3;
            }
            if ($score > 0) {
                $scored_posts[] = array(
                    'post' => $post,
                    'relevance_score' => min($score, 1.0),
                    'reason' => $cornerstone ? 'Cornerstone content' : 'Keyword match',
                );
            }
        }
        
        // Sort by score
        usort($scored_posts, function($a, $b) {
            return $b['relevance_score'] <=> $a['relevance_score'];
        });
        
        return array_slice($scored_posts, 0, $limit);
    }
    
    /**
     * Extract keywords from content
     *
     * @param string $content Content
     * @return array Keywords
     */
    private function extract_keywords($content) {
        // Remove HTML tags
        $text = wp_strip_all_tags($content);
        
        // Convert to lowercase
        $text = strtolower($text);
        
        // Remove common stop words
        $stop_words = ['the', 'a', 'an', 'and', 'or', 'but', 'in', 'on', 'at', 'to', 'for', 'of', 'with', 'by', 'from', 'is', 'are', 'was', 'were', 'be', 'been', 'being', 'have', 'has', 'had', 'do', 'does', 'did', 'will', 'would', 'should', 'could', 'may', 'might', 'can', 'this', 'that', 'these', 'those'];
        
        // Split into words
        $words = preg_split('/\s+/', $text);
        
        // Filter and count
        $word_counts = [];
        foreach ($words as $word) {
            $word = trim($word, '.,!?;:');
            if (strlen($word) > 3 && !in_array($word, $stop_words)) {
                $word_counts[$word] = ($word_counts[$word] ?? 0) + 1;
            }
        }
        
        // Sort by frequency
        arsort($word_counts);
        
        // Return top 10 keywords
        return array_slice(array_keys($word_counts), 0, 10);
    }
    
    /**
     * Suggest anchor text for a related post
     *
     * @param string $content Source text stripped of restricted markup.
     * @param WP_Post $related_post Related post
     * @param bool $use_ai Whether the source can be sent to the AI provider.
     * @return array Anchor text suggestions
     */
    private function suggest_anchor_text($content, $related_post, $use_ai) {
        if (!$use_ai) {
            return array(
                $related_post->post_title,
                __('Read more', 'seo-wordpress'),
            );
        }
        $api = new AISEO_API();
        
        $prompt = "Suggest 3 natural anchor text variations for linking to this article:\n\n";
        $prompt .= "Target Article Title: {$related_post->post_title}\n";
        $excerpt = (new AISEO_Markdown())->post_body_to_markdown($related_post);
        $prompt .= "Target Article Excerpt: " . wp_trim_words($excerpt, 30) . "\n\n";
        $prompt .= "Context (current article): " . wp_trim_words($content, 50) . "\n\n";
        $prompt .= "Provide 3 anchor text suggestions that are:\n";
        $prompt .= "1. Natural and contextual\n";
        $prompt .= "2. Descriptive but concise (2-5 words)\n";
        $prompt .= "3. SEO-friendly\n\n";
        $prompt .= "Return only a JSON array of strings: [\"anchor 1\", \"anchor 2\", \"anchor 3\"]";
        
        $response = $api->make_request($prompt, [
            'temperature' => 0.5,
            'max_tokens' => 100
        ]);
        
        if (is_wp_error($response)) {
            // Fallback suggestions
            return [
                $related_post->post_title,
                'Read more about ' . strtolower($related_post->post_title),
                'Learn more'
            ];
        }
        
        $suggestions = json_decode($response, true);
        
        if (!is_array($suggestions) || empty($suggestions)) {
            return [
                $related_post->post_title,
                'Read more',
                'Learn more'
            ];
        }
        
        return array_slice($suggestions, 0, 3);
    }
    
    /**
     * Extract context around a keyword in content
     *
     * @param string $content Content
     * @param string $keyword Keyword
     * @return string Context snippet
     */
    private function extract_context($content, $keyword) {
        $text = wp_strip_all_tags($content);
        $pos = stripos($text, $keyword);
        
        if ($pos === false) {
            return wp_trim_words($text, 20);
        }
        
        // Extract 50 characters before and after
        $start = max(0, $pos - 50);
        $length = min(strlen($text) - $start, 150);
        $context = substr($text, $start, $length);
        
        return '...' . trim($context) . '...';
    }
    
    /**
     * Batch process internal linking suggestions
     * For large sites - process in chunks to avoid memory issues
     *
     * @param array $options Batch options
     * @return array Results
     */
    public function batch_process_suggestions($options = []) {
        $defaults = [
            'post_type' => 'post',
            'batch_size' => 10,
            'offset' => 0,
            'total_limit' => 100,
            'force_refresh' => false
        ];
        $options = wp_parse_args($options, $defaults);
        
        $args = [
            'post_type' => $options['post_type'],
            'post_status' => 'publish',
            'has_password' => false,
            'posts_per_page' => $options['batch_size'],
            'offset' => $options['offset'],
            'orderby' => 'date',
            'order' => 'DESC',
            'fields' => 'ids', // Only get IDs for performance
            'no_found_rows' => false // We need total count
        ];
        
        $query = new WP_Query($args);
        $results = [
            'processed' => 0,
            'total_posts' => $query->found_posts,
            'batch_size' => $options['batch_size'],
            'offset' => $options['offset'],
            'has_more' => false,
            'posts' => []
        ];
        
        if (!empty($query->posts)) {
            foreach ($query->posts as $post_id) {
                $post = get_post($post_id);
                if (!$this->is_public_destination($post)) {
                    continue;
                }
                // Get suggestions for this post
                $suggestions = $this->get_suggestions($post_id, [
                    'limit' => 5,
                    'use_cache' => true,
                    'force_refresh' => $options['force_refresh']
                ]);
                
                if (!is_wp_error($suggestions)) {
                    $results['posts'][] = [
                        'post_id' => $post_id,
                        'post_title' => $post->post_title,
                        'suggestions_count' => $suggestions['total'],
                        'cached' => isset($suggestions['cached']) ? $suggestions['cached'] : false
                    ];
                    $results['processed']++;
                }
            }
        }
        
        // Check if there are more posts to process
        $next_offset = $options['offset'] + $options['batch_size'];
        $results['has_more'] = ($next_offset < $query->found_posts && $next_offset < $options['total_limit']);
        $results['next_offset'] = $results['has_more'] ? $next_offset : null;
        
        return $results;
    }
    
    /** Direct lookup also covers pages and custom types outside the current result page. */
    public function incoming_status($post_id) {
        return AISEO_Link_Index::incoming(absint($post_id), AISEO_Link_Index::advance());
    }

    /** Paginate targets independently of the incremental, all-public-types source index. */
    public function detect_orphans($options = []) {
        $options = wp_parse_args($options, array('post_type' => 'post', 'limit' => 50, 'offset' => 0, 'use_cache' => true));
        $types = $options['post_type'] === 'any' ? AISEO_Link_Index::types() : array_intersect((array) $options['post_type'], AISEO_Link_Index::types());
        $limit = max(1, min(1000, absint($options['limit'])));
        $offset = absint($options['offset']);
        $complete = AISEO_Link_Index::advance();
        $posts = $types ? get_posts(array(
            'post_type' => array_values($types), 'post_status' => 'publish', 'has_password' => false,
            'posts_per_page' => $limit, 'offset' => $offset, 'orderby' => array('date' => 'DESC', 'ID' => 'DESC'),
            'no_found_rows' => true, 'update_post_term_cache' => false,
        )) : array();
        $orphans = array();
        foreach ($posts as $post) {
            $status = AISEO_Link_Index::incoming($post->ID, $complete);
            if (!$status['complete']) {
                $complete = false;
            }
            if ($status['is_orphan'] === true) {
                $orphans[] = array(
                    'post_id' => $post->ID, 'post_title' => $post->post_title, 'post_url' => get_permalink($post),
                    'post_type' => $post->post_type, 'post_date' => $post->post_date, 'internal_links' => 0,
                );
            }
        }
        $result = array(
            'orphans' => $orphans, 'total' => count($orphans), 'checked' => count($posts), 'complete' => $complete,
            'limit' => $limit, 'offset' => $offset, 'post_type' => $options['post_type'],
        );
        if ($options['use_cache'] && $complete && $options['post_type'] === 'post' && !$offset) {
            set_transient('aiseo_orphan_posts', $result, HOUR_IN_SECONDS);
        }
        return $result;
    }

    /**
     * Analyze internal link distribution
     *
     * @param int $post_id Post ID
     * @return array Link distribution analysis
     */
    public function analyze_distribution($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('invalid_post', 'Invalid post ID');
        }
        
        $content = $post->post_content;
        
        // Extract all internal links
        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>(.*?)<\/a>/i', $content, $matches);
        
        $base = get_permalink($post);
        $internal_links = [];
        
        for ($i = 0; $i < count($matches[0]); $i++) {
            $url = $matches[1][$i];
            $anchor = wp_strip_all_tags($matches[2][$i]);
            
            // Check if it's an internal link
            if (AISEO_Link_Index::resolve($url, $base) !== '') {
                $internal_links[] = [
                    'url' => $url,
                    'anchor_text' => $anchor,
                    'anchor_length' => strlen($anchor)
                ];
            }
        }
        
        // Analyze distribution
        $total_links = count($internal_links);
        $unique_urls = count(array_unique(array_column($internal_links, 'url')));
        $avg_anchor_length = $total_links > 0 ? array_sum(array_column($internal_links, 'anchor_length')) / $total_links : 0;
        
        return [
            'post_id' => $post_id,
            'post_title' => $post->post_title,
            'total_internal_links' => $total_links,
            'unique_destinations' => $unique_urls,
            'average_anchor_length' => round($avg_anchor_length, 1),
            'links' => $internal_links,
            'recommendations' => $this->get_distribution_recommendations($total_links, $unique_urls)
        ];
    }
    
    /**
     * Get recommendations based on link distribution
     *
     * @param int $total_links Total internal links
     * @param int $unique_urls Unique URLs
     * @return array Recommendations
     */
    private function get_distribution_recommendations($total_links, $unique_urls) {
        $recommendations = [];
        
        if ($total_links < 3) {
            $recommendations[] = 'Add more internal links (aim for 3-5 per post)';
        } elseif ($total_links > 10) {
            $recommendations[] = 'Consider reducing internal links (too many may dilute value)';
        }
        
        if ($unique_urls < $total_links * 0.7) {
            $recommendations[] = 'Link to more diverse pages (avoid linking to same pages repeatedly)';
        }
        
        if (empty($recommendations)) {
            $recommendations[] = 'Internal linking distribution looks good!';
        }
        
        return $recommendations;
    }
    
    /**
     * Get link opportunities (places where links could be added)
     *
     * @param int $post_id Post ID
     * @return array Link opportunities
     */
    public function get_opportunities($post_id) {
        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('invalid_post', 'Invalid post ID');
        }
        
        // Get suggestions
        $suggestions = $this->get_suggestions($post_id, ['limit' => 10]);
        
        if (is_wp_error($suggestions)) {
            return $suggestions;
        }
        
        // Analyze current content for link placement opportunities
        $content = $post->post_content;
        $opportunities = [];
        
        foreach ($suggestions['suggestions'] as $suggestion) {
            // Find potential placement locations in content
            $target_title = strtolower($suggestion['post_title']);
            $content_lower = strtolower($content);
            
            // Check if target title appears in content (good opportunity)
            if (stripos($content_lower, $target_title) !== false) {
                $opportunities[] = [
                    'type' => 'exact_match',
                    'target_post' => $suggestion['post_id'],
                    'target_title' => $suggestion['post_title'],
                    'target_url' => $suggestion['post_url'],
                    'opportunity' => "The phrase '{$suggestion['post_title']}' appears in your content - perfect for a link",
                    'priority' => 'high'
                ];
            } else {
                $opportunities[] = [
                    'type' => 'contextual',
                    'target_post' => $suggestion['post_id'],
                    'target_title' => $suggestion['post_title'],
                    'target_url' => $suggestion['post_url'],
                    'opportunity' => "Related content - consider adding a link in relevant section",
                    'priority' => 'medium',
                    'suggested_anchors' => $suggestion['anchor_suggestions']
                ];
            }
        }
        
        return [
            'post_id' => $post_id,
            'opportunities' => $opportunities,
            'total' => count($opportunities)
        ];
    }
}

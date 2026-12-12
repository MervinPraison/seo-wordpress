<?php
/**
 * AISEO Content Analysis Engine
 *
 * Real-time SEO analysis of content
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Analysis {

    /**
     * Guard so save_post score persistence hooks register once.
     *
     * @var bool
     */
    private static $hooks_registered = false;

    /**
     * Guard against save_post recursion per post ID.
     *
     * @var array
     */
    private static $saving_posts = array();

    /**
     * Constructor.
     */
    public function __construct() {
        self::register_score_hooks();
    }

    /**
     * Register score persistence hooks once.
     */
    public static function register_score_hooks() {
        if (self::$hooks_registered || !function_exists('add_action')) {
            return;
        }
        self::$hooks_registered = true;
        add_action('save_post', array(__CLASS__, 'handle_save_post'), 25, 2);
        add_action('rest_api_init', array(__CLASS__, 'register_rest_score_hooks'));
    }

    /**
     * Register rest_after_insert_{$post_type} hooks so Gutenberg REST saves update _aiseo_seo_score.
     */
    public static function register_rest_score_hooks() {
        $post_types = get_post_types(array('show_in_rest' => true, 'public' => true), 'names');
        unset($post_types['attachment']);
        foreach ($post_types as $post_type) {
            add_action('rest_after_insert_' . $post_type, array(__CLASS__, 'handle_rest_after_insert'), 20, 1);
        }
    }

    /**
     * Persist _aiseo_seo_score on save_post with autosave/revision/recursion guards.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public static function handle_save_post($post_id, $post) {
        $post_id = absint($post_id);
        if (!$post_id || !$post instanceof WP_Post) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return;
        }
        if ($post->post_status === 'auto-draft' || $post->post_status === 'trash') {
            return;
        }
        $post_type_obj = get_post_type_object($post->post_type);
        if (!$post_type_obj || empty($post_type_obj->public) || $post->post_type === 'attachment') {
            return;
        }
        $analyzer = new self();
        $analyzer->compute_and_save_score($post_id);
    }

    /**
     * Persist _aiseo_seo_score after REST insert/update (after REST meta has been written).
     *
     * @param WP_Post $post Post object.
     */
    public static function handle_rest_after_insert($post) {
        if ($post instanceof WP_Post && $post->ID) {
            $analyzer = new self();
            $analyzer->compute_and_save_score((int) $post->ID);
        }
    }

    /**
     * Compute SEO analysis score and persist it into _aiseo_seo_score postmeta.
     *
     * @param int $post_id Post ID.
     * @return int Saved score (0-100).
     */
    public function compute_and_save_score($post_id) {
        $post_id = absint($post_id);
        if (!$post_id || isset(self::$saving_posts[$post_id])) {
            return 0;
        }
        if (wp_is_post_revision($post_id) || wp_is_post_autosave($post_id)) {
            return 0;
        }
        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            return 0;
        }
        self::$saving_posts[$post_id] = true;
        try {
            $result = $this->analyze_post($post_id);
            $score = isset($result['overall_score']) ? max(0, min(100, (int) $result['overall_score'])) : 0;
            update_post_meta($post_id, '_aiseo_seo_score', $score);
            return $score;
        } finally {
            unset(self::$saving_posts[$post_id]);
        }
    }

    /**
     * Multibyte-safe string length helper.
     *
     * @param string $value Input string.
     * @return int
     */
    private function str_len($value) {
        $value = (string) $value;
        return function_exists('mb_strlen') ? mb_strlen($value, 'UTF-8') : strlen($value);
    }

    /**
     * Multibyte-safe lowercase helper.
     *
     * @param string $value Input string.
     * @return string
     */
    private function str_lower($value) {
        $value = (string) $value;
        return function_exists('mb_strtolower') ? mb_strtolower($value, 'UTF-8') : strtolower($value);
    }

    /**
     * Analyze content and generate SEO score.
     *
     * @param int    $post_id   Post ID.
     * @param string $keyword   Focus keyword (optional).
     * @param array  $overrides Optional unsaved live values: content, title, meta_title, meta_description, slug, additional_keywords.
     * @return array Analysis results.
     */
    public function analyze_post($post_id, $keyword = '', $overrides = array()) {
        $post = get_post($post_id);

        if (!$post) {
            return array(
                'error' => __('Post not found', 'seo-wordpress'),
                'overall_score' => 0,
            );
        }

        if (!is_array($overrides)) {
            $overrides = array();
        }

        $content = array_key_exists('content', $overrides) ? (string) $overrides['content'] : (string) $post->post_content;
        $post_title = array_key_exists('title', $overrides) ? (string) $overrides['title'] : (string) $post->post_title;
        $saved_meta_title = (string) get_post_meta($post_id, '_aiseo_meta_title', true);
        $meta_title = array_key_exists('meta_title', $overrides) ? (string) $overrides['meta_title'] : $saved_meta_title;
        $effective_title = trim($meta_title) !== '' ? trim($meta_title) : trim($post_title);

        $saved_meta_description = (string) get_post_meta($post_id, '_aiseo_meta_description', true);
        $meta_description = array_key_exists('meta_description', $overrides) ? (string) $overrides['meta_description'] : $saved_meta_description;
        $slug = array_key_exists('slug', $overrides) ? (string) $overrides['slug'] : (string) $post->post_name;

        // Get focus keyword if not provided
        if (!is_string($keyword) || trim($keyword) === '') {
            $keyword = (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);
        }
        $keyword = trim((string) $keyword);

        $override_additional = array_key_exists('additional_keywords', $overrides) ? $overrides['additional_keywords'] : null;

        // Perform individual analyses
        $analyses = array(
            'title_length' => $this->analyze_title_length($effective_title),
            'meta_description_length' => $this->analyze_meta_description_length($meta_description),
            'keyword_in_title' => $this->check_keyword_in_title($effective_title, $keyword),
            'keyword_in_description' => $this->check_keyword_in_description($meta_description, $keyword),
            'keyword_in_slug' => $this->check_keyword_in_slug($slug, $keyword),
            'keyword_in_intro' => $this->check_keyword_in_intro($content, $keyword),
            'keyword_in_headings' => $this->check_keyword_in_headings($content, $keyword),
            'keyword_density' => $this->analyze_keyword_density($content, $keyword),
            'keyword_in_image_alt' => $this->check_keyword_in_image_alt($content, $keyword),
            'keyword_uniqueness' => $this->analyze_keyword_uniqueness($post_id, $keyword),
            'additional_keywords' => $this->analyze_additional_keywords($content, $post_id, $keyword, $override_additional, $effective_title),
            'url_length' => $this->analyze_url_length($slug),
            'content_length' => $this->analyze_content_length($content),
            'internal_links' => $this->check_internal_links($content),
            'external_links' => $this->check_external_links($content),
            'images' => $this->analyze_images($content),
            'readability' => $this->analyze_readability($content),
            'paragraph_structure' => $this->analyze_paragraph_structure($content),
            'sentence_length' => $this->analyze_sentence_length($content),
            'passive_voice' => $this->analyze_passive_voice($content),
            'transition_words' => $this->analyze_transition_words($content),
            'subheading_distribution' => $this->analyze_subheading_distribution($content),
            'inclusive_language' => $this->analyze_inclusive_language($content),
        );

        // Calculate overall score
        $overall_score = $this->generate_seo_score($analyses);

        return array(
            'overall_score' => $overall_score,
            'status' => $this->get_score_status($overall_score),
            'analyses' => $analyses,
            'timestamp' => current_time('mysql'),
        );
    }

    /**
     * Analyze SEO title length.
     *
     * @param string $title Effective SEO title.
     * @return array
     */
    public function analyze_title_length($title) {
        $len = $this->str_len(trim((string) $title));
        if ($len === 0) {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => __('SEO title is empty. Aim for 30 to 60 characters.', 'seo-wordpress'),
                'length' => 0,
            );
        }
        if ($len >= 30 && $len <= 60) {
            return array(
                'score' => 100,
                'status' => 'good',
                /* translators: %d: character count */
                'message' => sprintf(__('SEO title length is optimal (%d characters).', 'seo-wordpress'), $len),
                'length' => $len,
            );
        }
        if ($len > 60) {
            return array(
                'score' => 60,
                'status' => 'warning',
                /* translators: %d: character count */
                'message' => sprintf(__('SEO title is %d characters and may truncate in search results (aim for 30 to 60).', 'seo-wordpress'), $len),
                'length' => $len,
            );
        }
        return array(
            'score' => 65,
            'status' => 'warning',
            /* translators: %d: character count */
            'message' => sprintf(__('SEO title is short (%d characters). Aim for 30 to 60 characters.', 'seo-wordpress'), $len),
            'length' => $len,
        );
    }

    /**
     * Analyze meta description length.
     *
     * @param string $description Meta description.
     * @return array
     */
    public function analyze_meta_description_length($description) {
        $len = $this->str_len(trim((string) $description));
        if ($len === 0) {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => __('No meta description set. Aim for 120 to 160 characters.', 'seo-wordpress'),
                'length' => 0,
            );
        }
        if ($len >= 120 && $len <= 160) {
            return array(
                'score' => 100,
                'status' => 'good',
                /* translators: %d: character count */
                'message' => sprintf(__('Meta description length is optimal (%d characters).', 'seo-wordpress'), $len),
                'length' => $len,
            );
        }
        if ($len > 160) {
            return array(
                'score' => 60,
                'status' => 'warning',
                /* translators: %d: character count */
                'message' => sprintf(__('Meta description is %d characters and may truncate (aim for 120 to 160).', 'seo-wordpress'), $len),
                'length' => $len,
            );
        }
        return array(
            'score' => 65,
            'status' => 'warning',
            /* translators: %d: character count */
            'message' => sprintf(__('Meta description is short (%d characters). Aim for 120 to 160 characters.', 'seo-wordpress'), $len),
            'length' => $len,
        );
    }

    /**
     * Check if focus keyword appears in meta description.
     *
     * @param string $description Meta description.
     * @param string $keyword     Focus keyword.
     * @return array
     */
    public function check_keyword_in_description($description, $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return array(
                'score' => 40,
                'status' => 'warning',
                'message' => __('No focus keyword set.', 'seo-wordpress'),
                'found' => false,
            );
        }
        $desc = trim((string) $description);
        if ($desc === '') {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => __('Add a meta description that includes your focus keyword.', 'seo-wordpress'),
                'found' => false,
            );
        }
        if (strpos($this->str_lower($desc), $this->str_lower($keyword)) !== false) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('Focus keyword found in meta description.', 'seo-wordpress'),
                'found' => true,
            );
        }
        return array(
            'score' => 0,
            'status' => 'poor',
            'message' => __('Focus keyword not found in meta description.', 'seo-wordpress'),
            'found' => false,
        );
    }

    /**
     * Check if focus keyword appears in URL slug.
     *
     * @param string $slug    Post slug.
     * @param string $keyword Focus keyword.
     * @return array
     */
    public function check_keyword_in_slug($slug, $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('No focus keyword set.', 'seo-wordpress'),
                'found' => false,
            );
        }
        $slug_lower = $this->str_lower(trim((string) $slug));
        if ($slug_lower === '') {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('Save a draft to generate a URL slug and check keyword placement.', 'seo-wordpress'),
                'found' => false,
            );
        }
        $kw_lower = $this->str_lower($keyword);
        $kw_slug = sanitize_title($keyword);
        if (strpos($slug_lower, $kw_slug) !== false || strpos($slug_lower, $kw_lower) !== false) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('Focus keyword found in URL slug.', 'seo-wordpress'),
                'found' => true,
            );
        }
        return array(
            'score' => 40,
            'status' => 'warning',
            'message' => __('Focus keyword not found in URL slug.', 'seo-wordpress'),
            'found' => false,
        );
    }

    /**
     * Analyze URL slug length.
     *
     * @param string $slug Post slug.
     * @return array
     */
    public function analyze_url_length($slug) {
        $len = $this->str_len(trim((string) $slug));
        if ($len === 0) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('URL slug will be generated on save (aim for 75 characters or fewer).', 'seo-wordpress'),
                'length' => 0,
            );
        }
        if ($len <= 75) {
            return array(
                'score' => 100,
                'status' => 'good',
                /* translators: %d: slug character length */
                'message' => sprintf(__('URL slug length is clean (%d characters).', 'seo-wordpress'), $len),
                'length' => $len,
            );
        }
        return array(
            'score' => 55,
            'status' => 'warning',
            /* translators: %d: slug character length */
            'message' => sprintf(__('URL slug is %d characters. Keep slugs concise (75 characters or fewer).', 'seo-wordpress'), $len),
            'length' => $len,
        );
    }

    /**
     * Check if focus keyword appears in any image alt attribute.
     *
     * @param string $content Post content HTML.
     * @param string $keyword Focus keyword.
     * @return array
     */
    public function check_keyword_in_image_alt($content, $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return array(
                'score' => 60,
                'status' => 'warning',
                'message' => __('No focus keyword set.', 'seo-wordpress'),
                'found' => false,
            );
        }
        preg_match_all('/<img[^>]+alt=["\']([^"\']+)["\'][^>]*>/i', (string) $content, $alt_matches);
        $alts = !empty($alt_matches[1]) ? $alt_matches[1] : array();
        if (empty($alts)) {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('Add an image with descriptive alt text containing your focus keyword.', 'seo-wordpress'),
                'found' => false,
            );
        }
        $kw_lower = $this->str_lower($keyword);
        foreach ($alts as $alt) {
            $alt = trim((string) $alt);
            if ($alt !== '' && strpos($this->str_lower($alt), $kw_lower) !== false) {
                return array(
                    'score' => 100,
                    'status' => 'good',
                    'message' => __('Focus keyword found in image alt text.', 'seo-wordpress'),
                    'found' => true,
                );
            }
        }
        return array(
            'score' => 50,
            'status' => 'warning',
            'message' => __('Focus keyword not found in image alt text.', 'seo-wordpress'),
            'found' => false,
        );
    }

    /**
     * Count other published posts using the same focus keyword (case-insensitive).
     *
     * @param int    $post_id       Current post ID to exclude.
     * @param string $focus_keyword Focus keyword to check.
     * @return array{count:int,first_post_id:int,first_post_title:string}
     */
    public static function count_duplicate_focus_keyword($post_id, $focus_keyword) {
        $post_id = absint($post_id);
        $focus_keyword = trim((string) $focus_keyword);
        if ($focus_keyword === '') {
            return array(
                'count' => 0,
                'first_post_id' => 0,
                'first_post_title' => '',
            );
        }

        $kw_lower = function_exists('mb_strtolower') ? mb_strtolower($focus_keyword, 'UTF-8') : strtolower($focus_keyword);

        global $wpdb;
        // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Live focus keyword uniqueness check across published posts.
        $count = (int) $wpdb->get_var(
            $wpdb->prepare(
                "SELECT COUNT(DISTINCT p.ID)
                FROM {$wpdb->posts} p
                INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                WHERE p.post_status = 'publish'
                  AND p.ID != %d
                  AND pm.meta_key = '_aiseo_focus_keyword'
                  AND LOWER(pm.meta_value) = %s",
                $post_id,
                $kw_lower
            )
        );

        $first_post_id = 0;
        $first_post_title = '';
        if ($count > 0) {
            // phpcs:ignore WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching -- Fetch first conflicting published post for editor hint.
            $first = $wpdb->get_row(
                $wpdb->prepare(
                    "SELECT p.ID, p.post_title
                    FROM {$wpdb->posts} p
                    INNER JOIN {$wpdb->postmeta} pm ON p.ID = pm.post_id
                    WHERE p.post_status = 'publish'
                      AND p.ID != %d
                      AND pm.meta_key = '_aiseo_focus_keyword'
                      AND LOWER(pm.meta_value) = %s
                    ORDER BY p.post_date DESC
                    LIMIT 1",
                    $post_id,
                    $kw_lower
                )
            );
            if ($first) {
                $first_post_id = absint($first->ID);
                $first_post_title = (string) $first->post_title;
            }
        }

        return array(
            'count' => $count,
            'first_post_id' => $first_post_id,
            'first_post_title' => $first_post_title,
        );
    }

    /**
     * Check whether the focus keyword is unique across published posts.
     *
     * @param int    $post_id       Post ID.
     * @param string $focus_keyword Focus keyword.
     * @return array Analysis result.
     */
    public function analyze_keyword_uniqueness($post_id, $focus_keyword) {
        $focus_keyword = trim((string) $focus_keyword);
        if ($focus_keyword === '') {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('Set a focus keyword to check uniqueness across your site.', 'seo-wordpress'),
                'duplicate_count' => 0,
                'first_post_id' => 0,
                'first_post_title' => '',
            );
        }

        $dup = self::count_duplicate_focus_keyword($post_id, $focus_keyword);
        if ($dup['count'] === 0) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('Focus keyword is unique across your published posts.', 'seo-wordpress'),
                'duplicate_count' => 0,
                'first_post_id' => 0,
                'first_post_title' => '',
            );
        }

        $title_hint = $dup['first_post_title'] !== ''
            ? $dup['first_post_title']
            : sprintf(
                /* translators: %d: conflicting post ID */
                __('Post #%d', 'seo-wordpress'),
                $dup['first_post_id']
            );

        return array(
            'score' => 45,
            'status' => 'warning',
            'message' => sprintf(
                /* translators: 1: number of conflicting published posts, 2: title of first conflicting post */
                __('Focus keyword is already used by %1$d other published post(s) (e.g. "%2$s"). Consider targeting a distinct phrase.', 'seo-wordpress'),
                $dup['count'],
                $title_hint
            ),
            'duplicate_count' => $dup['count'],
            'first_post_id' => $dup['first_post_id'],
            'first_post_title' => $dup['first_post_title'],
        );
    }

    /**
     * Analyze keyword density.
     *
     * @param string $content Content to analyze.
     * @param string $keyword Focus keyword.
     * @return array Analysis result.
     */
    public function analyze_keyword_density($content, $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return array(
                'score' => 40,
                'status' => 'warning',
                'message' => __('No focus keyword set.', 'seo-wordpress'),
                'density' => 0,
            );
        }

        $clean_content = AISEO_Helpers::strip_shortcodes_and_tags($content);
        $content_lower = $this->str_lower($clean_content);
        $keyword_lower = $this->str_lower($keyword);

        // Count keyword occurrences
        $keyword_count = substr_count($content_lower, $keyword_lower);

        // Count total words
        $word_count = str_word_count($clean_content);

        if ($word_count === 0) {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => __('No content to analyze.', 'seo-wordpress'),
                'density' => 0,
                'count' => 0,
            );
        }

        $kw_words = max(1, str_word_count($keyword_lower));
        // Calculate density percentage
        $density = (($keyword_count * $kw_words) / $word_count) * 100;

        // Optimal density: 0.5% - 2.5%
        if ($density >= 0.5 && $density <= 2.5) {
            $score = 100;
            $status = 'good';
            /* translators: 1: density percentage, 2: exact match count */
            $message = sprintf(__('Keyword density is optimal (%1$.2f%%, %2$d match(es)).', 'seo-wordpress'), $density, $keyword_count);
        } elseif ($density < 0.5) {
            $score = $keyword_count > 0 ? 55 : 10;
            $status = $keyword_count > 0 ? 'warning' : 'poor';
            /* translators: 1: density percentage, 2: exact match count */
            $message = sprintf(__('Keyword density is low (%1$.2f%%, %2$d match(es)). Try using the keyword more naturally.', 'seo-wordpress'), $density, $keyword_count);
        } else {
            $score = max(20, 100 - ($density - 2.5) * 20);
            $status = 'warning';
            /* translators: 1: density percentage, 2: exact match count */
            $message = sprintf(__('Keyword density is high (%1$.2f%%, %2$d match(es)). Avoid keyword stuffing.', 'seo-wordpress'), $density, $keyword_count);
        }

        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'density' => round($density, 2),
            'count' => $keyword_count,
            'word_count' => $word_count,
        );
    }

    /**
     * Analyze readability.
     *
     * @param string $content Content to analyze.
     * @return array Analysis result.
     */
    public function analyze_readability($content) {
        $clean_content = AISEO_Helpers::strip_shortcodes_and_tags($content);

        if (empty($clean_content)) {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('No content to analyze.', 'seo-wordpress'),
                'flesch_kincaid' => 0,
            );
        }

        $flesch_score = AISEO_Helpers::calculate_flesch_kincaid($clean_content);

        if ($flesch_score >= 60 && $flesch_score <= 80) {
            $score = 100;
            $status = 'good';
            /* translators: %s: Flesch Reading Ease score */
            $message = sprintf(__('Content is easy to read (Flesch score: %.1f).', 'seo-wordpress'), $flesch_score);
        } elseif ($flesch_score >= 50 && $flesch_score < 60) {
            $score = 75;
            $status = 'ok';
            /* translators: %s: Flesch Reading Ease score */
            $message = sprintf(__('Content readability is acceptable (Flesch score: %.1f).', 'seo-wordpress'), $flesch_score);
        } elseif ($flesch_score > 80) {
            $score = 100;
            $status = 'good';
            /* translators: %s: Flesch Reading Ease score */
            $message = sprintf(__('Content is very easy to read (Flesch score: %.1f).', 'seo-wordpress'), $flesch_score);
        } else {
            $score = max(20, $flesch_score);
            $status = 'poor';
            /* translators: %s: Flesch Reading Ease score */
            $message = sprintf(__('Content is difficult to read (Flesch score: %.1f). Try shorter sentences and simpler words.', 'seo-wordpress'), $flesch_score);
        }

        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'flesch_kincaid' => round($flesch_score, 1),
            'reading_level' => $this->get_reading_level($flesch_score),
        );
    }

    /**
     * Analyze passive voice percentage via AISEO_Readability.
     *
     * @param string $content Post content.
     * @return array
     */
    public function analyze_passive_voice($content) {
        $clean = AISEO_Helpers::strip_shortcodes_and_tags($content);
        if ($clean === '') {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('No passive voice issues detected yet.', 'seo-wordpress'),
                'percentage' => 0,
            );
        }
        $pct = 0.0;
        if (class_exists('AISEO_Readability')) {
            $readability = new AISEO_Readability();
            $data = $readability->analyze($content);
            $pct = isset($data['passive_voice_percentage']) ? (float) $data['passive_voice_percentage'] : 0.0;
        }
        if ($pct < 10) {
            return array(
                'score' => 100,
                'status' => 'good',
                /* translators: %s: passive voice percentage */
                'message' => sprintf(__('Passive voice is %.1f%% (under 10%% target).', 'seo-wordpress'), $pct),
                'percentage' => $pct,
            );
        }
        if ($pct <= 15) {
            return array(
                'score' => 70,
                'status' => 'warning',
                /* translators: %s: passive voice percentage */
                'message' => sprintf(__('Passive voice is %.1f%%. Aim for under 10%% using active verbs.', 'seo-wordpress'), $pct),
                'percentage' => $pct,
            );
        }
        return array(
            'score' => max(25, round(100 - $pct * 2)),
            'status' => 'poor',
            /* translators: %s: passive voice percentage */
            'message' => sprintf(__('Passive voice is %.1f%%. Rewrite passive sentences to stay under 10%%.', 'seo-wordpress'), $pct),
            'percentage' => $pct,
        );
    }

    /**
     * Analyze transition words percentage via AISEO_Readability.
     *
     * @param string $content Post content.
     * @return array
     */
    public function analyze_transition_words($content) {
        $clean = AISEO_Helpers::strip_shortcodes_and_tags($content);
        if ($clean === '') {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('Add content to check transition word usage.', 'seo-wordpress'),
                'percentage' => 0,
            );
        }
        $pct = 0.0;
        if (class_exists('AISEO_Readability')) {
            $readability = new AISEO_Readability();
            $data = $readability->analyze($content);
            $pct = isset($data['transition_words_percentage']) ? (float) $data['transition_words_percentage'] : 0.0;
        }
        if ($pct >= 30) {
            return array(
                'score' => 100,
                'status' => 'good',
                /* translators: %s: transition word percentage */
                'message' => sprintf(__('Transition words appear in %.1f%% of sentences (30%%+ target met).', 'seo-wordpress'), $pct),
                'percentage' => $pct,
            );
        }
        return array(
            'score' => max(35, round(($pct / 30) * 90)),
            'status' => 'warning',
            /* translators: %s: transition word percentage */
            'message' => sprintf(__('Transition words appear in %.1f%% of sentences. Aim for at least 30%%.', 'seo-wordpress'), $pct),
            'percentage' => $pct,
        );
    }

    /**
     * Analyze subheading distribution (flag sections > 300 words without H2/H3).
     *
     * @param string $content Post content HTML.
     * @return array
     */
    public function analyze_subheading_distribution($content) {
        $sections = preg_split('/<h[23][^>]*>.*?<\/h[23]>/is', (string) $content);
        $long_sections = 0;
        foreach ((array) $sections as $section) {
            $words = str_word_count(AISEO_Helpers::strip_shortcodes_and_tags($section));
            if ($words > 300) {
                $long_sections++;
            }
        }
        if ($long_sections === 0) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('Subheading distribution is well balanced.', 'seo-wordpress'),
                'long_sections' => 0,
            );
        }
        return array(
            'score' => max(30, 100 - $long_sections * 25),
            'status' => 'warning',
            /* translators: %d: number of long sections */
            'message' => sprintf(__('%d section(s) exceed 300 words without an H2 or H3 subheading.', 'seo-wordpress'), $long_sections),
            'long_sections' => $long_sections,
        );
    }

    /**
     * Whether extra focus keywords appear in the content (without leaking $primary into haystack).
     *
     * @param string     $content           Content.
     * @param int        $post_id           Post ID.
     * @param string     $primary           Primary keyword.
     * @param mixed|null $override_keywords Optional unsaved additional keywords string/array.
     * @param string     $seo_title         Effective SEO title.
     * @return array
     */
    public function analyze_additional_keywords($content, $post_id, $primary, $override_keywords = null, $seo_title = '') {
        if ($override_keywords !== null) {
            $keywords = AISEO_Helpers::parse_additional_keywords($override_keywords, $primary);
        } else {
            $keywords = AISEO_Helpers::get_additional_keywords($post_id);
        }
        if (!$keywords) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('No extra keywords set.', 'seo-wordpress'),
                'missing' => array(),
            );
        }
        // Strictly check title + content only; never append $primary to $haystack.
        $haystack = $this->str_lower(trim($seo_title . ' ' . AISEO_Helpers::strip_shortcodes_and_tags($content)));
        $missing = array();
        foreach ($keywords as $keyword) {
            if (strpos($haystack, $this->str_lower($keyword)) === false) {
                $missing[] = $keyword;
            }
        }
        if (!$missing) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('All extra keywords appear in the content.', 'seo-wordpress'),
                'missing' => array(),
            );
        }
        $found_ratio = (count($keywords) - count($missing)) / max(1, count($keywords));
        return array(
            'score' => round(40 + ($found_ratio * 60)),
            'status' => 'warning',
            'message' => sprintf(
                /* translators: %s: comma-separated keywords */
                __('Extra keywords missing from the content: %s.', 'seo-wordpress'),
                implode(', ', $missing)
            ),
            'missing' => $missing,
        );
    }

    /**
     * Analyze paragraph structure.
     *
     * @param string $content Content to analyze.
     * @return array Analysis result.
     */
    public function analyze_paragraph_structure($content) {
        // Extract HTML paragraphs first when present, else split plain text on blank lines.
        $paragraphs = array();
        if (preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', (string) $content, $p_matches) && !empty($p_matches[1])) {
            foreach ($p_matches[1] as $p_html) {
                $p_clean = AISEO_Helpers::strip_shortcodes_and_tags($p_html);
                if ($p_clean !== '') {
                    $paragraphs[] = $p_clean;
                }
            }
        }
        if (empty($paragraphs)) {
            $plain = trim(wp_strip_all_tags(strip_shortcodes((string) $content)));
            if ($plain !== '') {
                $paragraphs = preg_split('/\n\s*\n/', $plain, -1, PREG_SPLIT_NO_EMPTY);
            }
        }
        $paragraph_count = count($paragraphs);

        if ($paragraph_count === 0) {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('No paragraphs found.', 'seo-wordpress'),
                'count' => 0,
            );
        }

        // Check for long paragraphs (> 150 words)
        $long_paragraphs = 0;
        $max_words = 0;

        foreach ($paragraphs as $paragraph) {
            $word_count = str_word_count($paragraph);
            $max_words = max($max_words, $word_count);

            if ($word_count > 150) {
                $long_paragraphs++;
            }
        }

        $long_paragraph_ratio = $long_paragraphs / $paragraph_count;

        if ($long_paragraphs === 0) {
            $score = 100;
            $status = 'good';
            $message = __('All paragraphs are well-structured (under 150 words).', 'seo-wordpress');
        } elseif ($long_paragraph_ratio < 0.3) {
            $score = 80;
            $status = 'ok';
            /* translators: %d: number of long paragraphs */
            $message = sprintf(__('%d paragraph(s) exceed 150 words. Consider breaking them up.', 'seo-wordpress'), $long_paragraphs);
        } else {
            $score = max(30, 100 - ($long_paragraph_ratio * 100));
            $status = 'warning';
            /* translators: 1: number of long paragraphs, 2: longest paragraph word count */
            $message = sprintf(__('%1$d paragraph(s) are too long (max %2$d words). Break them into shorter paragraphs.', 'seo-wordpress'), $long_paragraphs, $max_words);
        }

        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'total_paragraphs' => $paragraph_count,
            'long_paragraphs' => $long_paragraphs,
            'max_words' => $max_words,
        );
    }

    /**
     * Analyze sentence length.
     *
     * @param string $content Content to analyze.
     * @return array Analysis result.
     */
    public function analyze_sentence_length($content) {
        $clean_content = AISEO_Helpers::strip_shortcodes_and_tags($content);

        // Split into sentences
        $sentences = preg_split('/[.!?]+/', $clean_content, -1, PREG_SPLIT_NO_EMPTY);
        $sentences = array_values(array_filter(array_map('trim', (array) $sentences), function ($s) {
            return str_word_count($s) > 0;
        }));
        $sentence_count = count($sentences);

        if ($sentence_count === 0) {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('No sentences found.', 'seo-wordpress'),
                'count' => 0,
            );
        }

        // Check for long sentences (> 20 words)
        $long_sentences = 0;
        $max_words = 0;

        foreach ($sentences as $sentence) {
            $word_count = str_word_count($sentence);
            $max_words = max($max_words, $word_count);

            if ($word_count > 20) {
                $long_sentences++;
            }
        }

        $long_sentence_ratio = $long_sentences / $sentence_count;

        if ($long_sentence_ratio <= 0.25) {
            $score = 100;
            $status = 'good';
            $message = __('Sentences are concise and easy to read.', 'seo-wordpress');
        } else {
            $score = max(25, 100 - ($long_sentence_ratio * 100));
            $status = 'warning';
            /* translators: 1: number of long sentences, 2: longest sentence word count */
            $message = sprintf(__('%1$d sentence(s) exceed 20 words (max %2$d words). Break them into shorter sentences.', 'seo-wordpress'), $long_sentences, $max_words);
        }

        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'total_sentences' => $sentence_count,
            'long_sentences' => $long_sentences,
            'max_words' => $max_words,
        );
    }

    /**
     * Analyze content length.
     *
     * @param string $content Content to analyze.
     * @return array Analysis result.
     */
    public function analyze_content_length($content) {
        $clean_content = AISEO_Helpers::strip_shortcodes_and_tags($content);
        $word_count = str_word_count($clean_content);
        $reading_time = AISEO_Helpers::calculate_reading_time($clean_content);

        // Optimal: 300+ words
        if ($word_count >= 300) {
            $score = 100;
            $status = 'good';
            /* translators: 1: word count, 2: reading time in minutes */
            $message = sprintf(__('Content length is good (%1$d words, ~%2$d min read).', 'seo-wordpress'), $word_count, $reading_time);
        } elseif ($word_count >= 150) {
            $score = 65;
            $status = 'ok';
            /* translators: 1: word count, 2: reading time in minutes */
            $message = sprintf(__('Content is a bit short (%1$d words, ~%2$d min read). Aim for at least 300 words.', 'seo-wordpress'), $word_count, $reading_time);
        } else {
            $score = max(0, ($word_count / 150) * 50);
            $status = 'poor';
            /* translators: %d: word count */
            $message = sprintf(__('Content is too short (%d words). Aim for at least 300 words.', 'seo-wordpress'), $word_count);
        }

        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'word_count' => $word_count,
            'reading_time' => $reading_time,
        );
    }

    /**
     * Check if keyword is in SEO title (falls back to post title).
     *
     * @param string $title   SEO title or post title.
     * @param string $keyword Focus keyword.
     * @return array Analysis result.
     */
    public function check_keyword_in_title($title, $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return array(
                'score' => 40,
                'status' => 'warning',
                'message' => __('No focus keyword set.', 'seo-wordpress'),
                'found' => false,
            );
        }

        $title_lower = $this->str_lower($title);
        $keyword_lower = $this->str_lower($keyword);
        $pos = strpos($title_lower, $keyword_lower);

        if ($pos !== false) {
            $near_start = $pos <= max(15, (int) floor($this->str_len($title) * 0.4));
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => $near_start
                    ? __('Focus keyword found near the beginning of the SEO title.', 'seo-wordpress')
                    : __('Focus keyword found in the SEO title.', 'seo-wordpress'),
                'found' => true,
            );
        }

        return array(
            'score' => 0,
            'status' => 'poor',
            'message' => __('Focus keyword not found in SEO title. Add it for better SEO.', 'seo-wordpress'),
            'found' => false,
        );
    }

    /**
     * Check if keyword is in headings.
     *
     * @param string $content Post content.
     * @param string $keyword Focus keyword.
     * @return array Analysis result.
     */
    public function check_keyword_in_headings($content, $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => __('No focus keyword set.', 'seo-wordpress'),
                'found' => false,
            );
        }

        // Extract headings (H2, H3)
        preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/is', (string) $content, $matches);
        $headings = $matches[1];

        if (empty($headings)) {
            return array(
                'score' => 40,
                'status' => 'warning',
                'message' => __('No H2/H3 headings found. Add subheadings to structure your content.', 'seo-wordpress'),
                'found' => false,
                'heading_count' => 0,
            );
        }

        $keyword_lower = $this->str_lower($keyword);
        $found = false;

        foreach ($headings as $heading) {
            $heading_text = wp_strip_all_tags($heading);
            if (strpos($this->str_lower($heading_text), $keyword_lower) !== false) {
                $found = true;
                break;
            }
        }

        if ($found) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('Focus keyword found in H2/H3 headings.', 'seo-wordpress'),
                'found' => true,
                'heading_count' => count($headings),
            );
        }

        return array(
            'score' => 45,
            'status' => 'warning',
            'message' => __('Focus keyword not found in any H2/H3 headings.', 'seo-wordpress'),
            'found' => false,
            'heading_count' => count($headings),
        );
    }

    /**
     * Check if keyword is in introduction.
     *
     * @param string $content Post content.
     * @param string $keyword Focus keyword.
     * @return array Analysis result.
     */
    public function check_keyword_in_intro($content, $keyword) {
        if (!is_string($keyword) || trim($keyword) === '') {
            return array(
                'score' => 40,
                'status' => 'warning',
                'message' => __('No focus keyword set.', 'seo-wordpress'),
                'found' => false,
            );
        }

        $clean_content = AISEO_Helpers::strip_shortcodes_and_tags($content);

        // Get first 150 words as introduction
        $words = str_word_count($clean_content, 1);
        $intro_words = array_slice($words, 0, min(150, count($words)));
        $intro = implode(' ', $intro_words);

        $keyword_lower = $this->str_lower($keyword);

        if (strpos($this->str_lower($intro), $keyword_lower) !== false) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('Focus keyword found in the opening 150 words.', 'seo-wordpress'),
                'found' => true,
            );
        }

        return array(
            'score' => 40,
            'status' => 'warning',
            'message' => __('Focus keyword not found in the first paragraph. Add it early in your content.', 'seo-wordpress'),
            'found' => false,
        );
    }

    /**
     * Check internal links.
     *
     * @param string $content Post content.
     * @return array Analysis result.
     */
    public function check_internal_links($content) {
        $site_url = get_site_url();
        $site_host = wp_parse_url($site_url, PHP_URL_HOST);

        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>/i', (string) $content, $matches);
        $all_links = $matches[1];

        $internal_count = 0;
        foreach ($all_links as $link) {
            $link = trim((string) $link);
            if ($link === '' || $link[0] === '#') {
                continue;
            }
            if ($link[0] === '/' && (strlen($link) === 1 || $link[1] !== '/')) {
                $internal_count++;
            } elseif ($site_host && wp_parse_url($link, PHP_URL_HOST) === $site_host) {
                $internal_count++;
            }
        }

        if ($internal_count >= 2) {
            $score = 100;
            $status = 'good';
            /* translators: %d: number of internal links */
            $message = sprintf(__('Good number of internal links (%d).', 'seo-wordpress'), $internal_count);
        } elseif ($internal_count === 1) {
            $score = 70;
            $status = 'ok';
            $message = __('1 internal link found. Add more links to related content.', 'seo-wordpress');
        } else {
            $score = 25;
            $status = 'poor';
            $message = __('No internal links found. Link to related content on your site.', 'seo-wordpress');
        }

        return array(
            'score' => $score,
            'status' => $status,
            'message' => $message,
            'count' => $internal_count,
        );
    }

    /**
     * Check external links.
     *
     * @param string $content Post content.
     * @return array Analysis result.
     */
    public function check_external_links($content) {
        $site_host = wp_parse_url(get_site_url(), PHP_URL_HOST);

        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>/i', (string) $content, $matches);
        $all_links = $matches[1];

        $external_count = 0;
        foreach ($all_links as $link) {
            $link = trim((string) $link);
            if (strpos($link, 'http://') === 0 || strpos($link, 'https://') === 0) {
                $link_host = wp_parse_url($link, PHP_URL_HOST);
                if ($link_host && $link_host !== $site_host) {
                    $external_count++;
                }
            }
        }

        if ($external_count >= 1) {
            $score = 100;
            $status = 'good';
            /* translators: %d: number of external links */
            $message = sprintf(__('Good number of external links (%d).', 'seo-wordpress'), $external_count);
        } else {
            $score = 65;
            $status = 'ok';
            $message = __('Consider adding 1 to 2 links to authoritative sources.', 'seo-wordpress');
        }

        return array(
            'score' => $score,
            'status' => $status,
            'message' => $message,
            'count' => $external_count,
        );
    }

    /**
     * Analyze images (requires non-empty alt text).
     *
     * @param string $content Post content.
     * @return array Analysis result.
     */
    public function analyze_images($content) {
        preg_match_all('/<img[^>]+>/i', (string) $content, $matches);
        $image_count = count($matches[0]);

        // Require non-empty alt attributes (empty alt="" or whitespace must NOT pass).
        preg_match_all('/<img[^>]+alt=["\']([^"\']+)["\'][^>]*>/i', (string) $content, $alt_matches);
        $images_with_alt = 0;
        if (!empty($alt_matches[1])) {
            foreach ($alt_matches[1] as $alt_val) {
                if (trim((string) $alt_val) !== '') {
                    $images_with_alt++;
                }
            }
        }

        if ($image_count === 0) {
            return array(
                'score' => 65,
                'status' => 'ok',
                'message' => __('No images found. Consider adding relevant images with alt text.', 'seo-wordpress'),
                'total' => 0,
                'with_alt' => 0,
            );
        }

        $alt_ratio = $images_with_alt / $image_count;

        if ($images_with_alt === $image_count) {
            $score = 100;
            $status = 'good';
            /* translators: %d: total image count */
            $message = sprintf(__('All %d image(s) have non-empty alt text.', 'seo-wordpress'), $image_count);
        } elseif ($alt_ratio >= 0.5) {
            $score = round($alt_ratio * 90);
            $status = 'ok';
            /* translators: 1: images with alt text, 2: total images */
            $message = sprintf(__('%1$d of %2$d images have alt text. Add alt text to all images.', 'seo-wordpress'), $images_with_alt, $image_count);
        } else {
            $score = max(0, round($alt_ratio * 70));
            $status = 'poor';
            /* translators: 1: images with alt text, 2: total images */
            $message = sprintf(__('Only %1$d of %2$d images have alt text. Add descriptive alt text to all images.', 'seo-wordpress'), $images_with_alt, $image_count);
        }

        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'total' => $image_count,
            'with_alt' => $images_with_alt,
        );
    }

    /** Informational phrasing suggestions, excluded from score weights. */
    public function analyze_inclusive_language($content) {
        $text = strtolower(wp_strip_all_tags($content));
        $phrases = array(
            'mankind' => 'people or humanity',
            'manpower' => 'workforce or staff',
            'man-made' => 'artificial or synthetic',
            'chairman' => 'chair',
            'policeman' => 'police officer',
            'policewoman' => 'police officer',
            'fireman' => 'firefighter',
            'salesman' => 'salesperson',
            'cameraman' => 'camera operator',
            'weatherman' => 'weather presenter',
            'congressman' => 'member of congress',
            'he or she' => 'they',
            'he/she' => 'they',
        );

        $issues = array();
        foreach ($phrases as $phrase => $suggestion) {
            if (preg_match('/\b' . preg_quote($phrase, '/') . '\b/', $text)) {
                $issues[] = sprintf(
                    /* translators: 1: phrase in the text, 2: suggested wording. */
                    __('“%1$s” can be replaced with %2$s.', 'seo-wordpress'), $phrase, $suggestion
                );
            }
        }

        if (empty($issues)) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => __('No flagged phrases found.', 'seo-wordpress'),
                'issues' => array(),
            );
        }

        return array(
            'score' => 60,
            'status' => 'warning',
            'message' => implode(' ', array_slice($issues, 0, 3)),
            'issues' => $issues,
        );
    }

    /**
     * Generate overall SEO score aligned with the 20-check client analyzer.
     *
     * @param array $analyses Individual analysis results.
     * @return int Overall score (0-100).
     */
    public function generate_seo_score($analyses) {
        $weights = array(
            'title_length' => 6,
            'meta_description_length' => 6,
            'keyword_in_title' => 7,
            'keyword_in_description' => 5,
            'keyword_in_slug' => 4,
            'keyword_in_intro' => 6,
            'keyword_in_headings' => 5,
            'keyword_density' => 7,
            'keyword_in_image_alt' => 3,
            'keyword_uniqueness' => 3,
            'additional_keywords' => 3,
            'url_length' => 3,
            'content_length' => 8,
            'internal_links' => 5,
            'external_links' => 3,
            'images' => 4,
            'readability' => 7,
            'paragraph_structure' => 4,
            'sentence_length' => 4,
            'passive_voice' => 3,
            'transition_words' => 2,
            'subheading_distribution' => 2,
        );

        $weighted_sum = 0;
        $weight_total = 0;

        foreach ($weights as $key => $weight) {
            if (isset($analyses[$key]['score'])) {
                $weighted_sum += (float) $analyses[$key]['score'] * $weight;
                $weight_total += $weight;
            }
        }

        if ($weight_total <= 0) {
            return 0;
        }

        return (int) round($weighted_sum / $weight_total);
    }

    /**
     * Get score status label (>= 80 good, 50-79 ok, < 50 poor).
     *
     * @param int $score SEO score.
     * @return string Status label.
     */
    private function get_score_status($score) {
        if ($score >= 80) {
            return 'good';
        } elseif ($score >= 50) {
            return 'ok';
        }
        return 'poor';
    }

    /**
     * Get reading level from Flesch score.
     *
     * @param float $flesch_score Flesch Reading Ease score.
     * @return string Reading level.
     */
    private function get_reading_level($flesch_score) {
        if ($flesch_score >= 90) {
            return __('5th grade', 'seo-wordpress');
        } elseif ($flesch_score >= 80) {
            return __('6th grade', 'seo-wordpress');
        } elseif ($flesch_score >= 70) {
            return __('7th grade', 'seo-wordpress');
        } elseif ($flesch_score >= 60) {
            return __('8th–9th grade', 'seo-wordpress');
        } elseif ($flesch_score >= 50) {
            return __('10th–12th grade', 'seo-wordpress');
        } elseif ($flesch_score >= 30) {
            return __('College', 'seo-wordpress');
        }
        return __('College graduate', 'seo-wordpress');
    }
}

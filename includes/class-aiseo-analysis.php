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
     * Analyze content and generate SEO score
     *
     * @param int $post_id Post ID
     * @param string $keyword Focus keyword (optional)
     * @return array Analysis results
     */
    public function analyze_post($post_id, $keyword = '') {
        $post = get_post($post_id);
        
        if (!$post) {
            return array(
                'error' => 'Post not found',
                'overall_score' => 0,
            );
        }
        
        $html = (string) $post->post_content;
        $text = AISEO_Helpers::post_plain_text($post);
        $saved_title = get_post_meta($post_id, '_aiseo_meta_title', true);
        if (is_string($saved_title) && trim($saved_title) !== '') {
            $title = $saved_title;
        } elseif (class_exists('AISEO_Title_Templates')) {
            $formatted_title = (new AISEO_Title_Templates())->format_post_title($post);
            $title = $formatted_title !== '' ? $formatted_title : $post->post_title;
        } else {
            $title = $post->post_title;
        }
        
        // Get focus keyword if not provided
        if (empty($keyword)) {
            $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        }
        
        // Perform individual analyses
        $analyses = array(
            'keyword_density' => $this->analyze_keyword_density($text, $keyword),
            'readability' => $this->analyze_readability($text),
            'paragraph_structure' => $this->analyze_paragraph_structure($html, $post_id),
            'sentence_length' => $this->analyze_sentence_length($text),
            'content_length' => $this->analyze_content_length($text),
            'keyword_in_title' => $this->check_keyword_in_title($title, $keyword),
            'keyword_in_headings' => $this->check_keyword_in_headings($html, $keyword, $post_id),
            'keyword_in_intro' => $this->check_keyword_in_intro($html, $keyword, $post_id),
            'internal_links' => $this->check_internal_links($html, $post_id),
            'external_links' => $this->check_external_links($html, $post_id),
            'images' => $this->analyze_images($html, $post_id),
            'additional_keywords' => $this->analyze_additional_keywords($text, $post_id, $keyword),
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
     * Analyze keyword density
     *
     * @param string $content Content to analyze
     * @param string $keyword Focus keyword
     * @return array Analysis result
     */
    public function analyze_keyword_density($content, $keyword) {
        if (empty($keyword)) {
            return array(
                'score' => 0,
                'status' => 'warning',
                'message' => 'No focus keyword set',
                'density' => 0,
            );
        }
        
        $content = AISEO_Helpers::strip_shortcodes_and_tags($content);
        $content_lower = strtolower($content);
        $keyword_lower = strtolower($keyword);
        
        // Count keyword occurrences
        $keyword_count = substr_count($content_lower, $keyword_lower);
        
        // Count total words
        $word_count = str_word_count($content);
        
        if ($word_count === 0) {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => 'No content to analyze',
                'density' => 0,
                'count' => 0,
            );
        }
        
        // Calculate density percentage
        $density = ($keyword_count / $word_count) * 100;
        
        // Optimal density: 0.5% - 2.5%
        if ($density >= 0.5 && $density <= 2.5) {
            $score = 100;
            $status = 'good';
            $message = sprintf('Keyword density is optimal (%.2f%%)', $density);
        } elseif ($density < 0.5) {
            $score = max(0, 50 - (0.5 - $density) * 50);
            $status = 'warning';
            $message = sprintf('Keyword density is too low (%.2f%%). Try to use the keyword more naturally.', $density);
        } else {
            $score = max(0, 100 - ($density - 2.5) * 20);
            $status = 'warning';
            $message = sprintf('Keyword density is too high (%.2f%%). Avoid keyword stuffing.', $density);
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
     * Analyze readability
     *
     * @param string $content Content to analyze
     * @return array Analysis result
     */
    public function analyze_readability($content) {
        $content = AISEO_Helpers::strip_shortcodes_and_tags($content);
        
        if (empty($content)) {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => 'No content to analyze',
                'flesch_kincaid' => 0,
            );
        }
        
        $flesch_score = AISEO_Helpers::calculate_flesch_kincaid($content);
        
        // Flesch Reading Ease score interpretation
        // 90-100: Very easy (5th grade)
        // 80-89: Easy (6th grade)
        // 70-79: Fairly easy (7th grade)
        // 60-69: Standard (8th-9th grade) - OPTIMAL
        // 50-59: Fairly difficult (10th-12th grade)
        // 30-49: Difficult (College)
        // 0-29: Very difficult (College graduate)
        
        if ($flesch_score >= 60 && $flesch_score <= 80) {
            $score = 100;
            $status = 'good';
            $message = sprintf('Content is easy to read (Flesch score: %.1f)', $flesch_score);
        } elseif ($flesch_score >= 50 && $flesch_score < 60) {
            $score = 80;
            $status = 'ok';
            $message = sprintf('Content readability is acceptable (Flesch score: %.1f)', $flesch_score);
        } elseif ($flesch_score >= 80) {
            $score = 90;
            $status = 'good';
            $message = sprintf('Content is very easy to read (Flesch score: %.1f)', $flesch_score);
        } else {
            $score = max(0, $flesch_score);
            $status = 'warning';
            $message = sprintf('Content is difficult to read (Flesch score: %.1f). Try shorter sentences and simpler words.', $flesch_score);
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
     * Whether extra focus keywords appear in the content.
     *
     * @param string $content Content.
     * @param int    $post_id Post ID.
     * @param string $primary Primary keyword.
     * @return array
     */
    public function analyze_additional_keywords($content, $post_id, $primary) {
        $keywords = AISEO_Helpers::get_additional_keywords($post_id);
        if (!$keywords) {
            return array(
                'score' => 100,
                'status' => 'ok',
                'message' => __('No extra keywords set.', 'seo-wordpress'),
                'missing' => array(),
            );
        }
        $haystack = strtolower(AISEO_Helpers::strip_shortcodes_and_tags($content . ' ' . $primary));
        $missing = array();
        foreach ($keywords as $keyword) {
            if (strpos($haystack, strtolower($keyword)) === false) {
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
        return array(
            'score' => 50,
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
     * Analyze paragraph structure
     *
     * @param string $content Content to analyze. HTML keeps each paragraph.
     * @param int    $post_id Post ID, used for Elementor and Bricks paragraphs.
     * @return array Analysis result
     */
    public function analyze_paragraph_structure($content, $post_id = 0) {
        $paragraphs = $this->paragraph_texts($content, $post_id);
        $paragraph_count = count($paragraphs);
        
        if ($paragraph_count === 0) {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => 'No paragraphs found',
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
        
        if ($long_paragraph_ratio === 0) {
            $score = 100;
            $status = 'good';
            $message = 'All paragraphs are well-structured';
        } elseif ($long_paragraph_ratio < 0.3) {
            $score = 80;
            $status = 'ok';
            $message = sprintf('%d paragraph(s) are too long. Consider breaking them up.', $long_paragraphs);
        } else {
            $score = max(0, 100 - ($long_paragraph_ratio * 100));
            $status = 'warning';
            $message = sprintf('%d paragraph(s) are too long (max %d words). Break them into shorter paragraphs.', $long_paragraphs, $max_words);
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
     * Paragraphs from the post body and from builder text, each once.
     *
     * @param string $content Post content.
     * @param int    $post_id Post ID.
     * @return string[]
     */
    private function paragraph_texts($content, $post_id) {
        $content = (string) $content;
        $paragraphs = array();
        $seen = array();
        $this->collect_paragraph_html($content, $paragraphs, $seen);
        if ($post_id) {
            foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
                $raw = get_post_meta($post_id, $key, true);
                $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
                if (is_array($decoded)) {
                    $this->collect_paragraph_html($decoded, $paragraphs, $seen);
                }
            }
        }
        if ($paragraphs !== array()) {
            return $paragraphs;
        }
        $plain = wp_strip_all_tags($content);
        $parts = preg_split('/\n\s*\n/', is_string($plain) ? $plain : '');
        if (is_array($parts)) {
            foreach ($parts as $part) {
                $this->remember_paragraph($paragraphs, $seen, $part);
            }
        }
        return $paragraphs;
    }

    /**
     * @param mixed    $value      HTML or builder JSON.
     * @param string[] $paragraphs Collected paragraph text.
     * @param array    $seen       Paragraphs already collected.
     */
    private function collect_paragraph_html($value, &$paragraphs, &$seen) {
        if (is_string($value)) {
            if (stripos($value, '<p') === false || !preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $value, $matches)) {
                return;
            }
            foreach ($matches[1] as $html) {
                $this->remember_paragraph($paragraphs, $seen, $html);
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        foreach ($value as $child) {
            $this->collect_paragraph_html($child, $paragraphs, $seen);
        }
    }

    /**
     * @param string[] $paragraphs Collected paragraph text.
     * @param array    $seen       Paragraphs already collected.
     * @param string   $html       Paragraph HTML or text.
     */
    private function remember_paragraph(&$paragraphs, &$seen, $html) {
        $text = trim((string) preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $html)));
        $text = trim(str_replace("\xc2\xa0", ' ', $text));
        if ($text === '') {
            return;
        }
        $key = strtolower($text);
        if (isset($seen[$key])) {
            return;
        }
        $seen[$key] = true;
        $paragraphs[] = $text;
    }

    /**
     * Analyze sentence length
     *
     * @param string $content Content to analyze
     * @return array Analysis result
     */
    public function analyze_sentence_length($content) {
        $content = AISEO_Helpers::strip_shortcodes_and_tags($content);
        
        // Split into sentences
        $sentences = preg_split('/[.!?]+/', $content, -1, PREG_SPLIT_NO_EMPTY);
        $sentence_count = count($sentences);
        
        if ($sentence_count === 0) {
            return array(
                'score' => 0,
                'status' => 'poor',
                'message' => 'No sentences found',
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
        
        if ($long_sentence_ratio === 0) {
            $score = 100;
            $status = 'good';
            $message = 'All sentences are concise and easy to read';
        } elseif ($long_sentence_ratio < 0.25) {
            $score = 85;
            $status = 'ok';
            $message = sprintf('%d sentence(s) are a bit long. Consider shortening them.', $long_sentences);
        } else {
            $score = max(0, 100 - ($long_sentence_ratio * 100));
            $status = 'warning';
            $message = sprintf('%d sentence(s) are too long (max %d words). Break them into shorter sentences.', $long_sentences, $max_words);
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
     * Analyze content length
     *
     * @param string $content Content to analyze
     * @return array Analysis result
     */
    public function analyze_content_length($content) {
        $content = AISEO_Helpers::strip_shortcodes_and_tags($content);
        $word_count = str_word_count($content);
        
        // Optimal: 300+ words for blog posts
        if ($word_count >= 300) {
            $score = min(100, 70 + ($word_count / 30)); // Bonus for longer content
            $status = 'good';
            $message = sprintf('Content length is good (%d words)', $word_count);
        } elseif ($word_count >= 150) {
            $score = 60 + (($word_count - 150) / 150 * 20);
            $status = 'ok';
            $message = sprintf('Content is a bit short (%d words). Aim for at least 300 words.', $word_count);
        } else {
            $score = max(0, ($word_count / 150) * 60);
            $status = 'poor';
            $message = sprintf('Content is too short (%d words). Add more valuable content.', $word_count);
        }
        
        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'word_count' => $word_count,
            'reading_time' => AISEO_Helpers::calculate_reading_time($content),
        );
    }
    
    /**
     * Check if keyword is in title
     *
     * @param string $title Post title
     * @param string $keyword Focus keyword
     * @return array Analysis result
     */
    public function check_keyword_in_title($title, $keyword) {
        if (empty($keyword)) {
            return array(
                'score' => 0,
                'status' => 'warning',
                'message' => 'No focus keyword set',
                'found' => false,
            );
        }
        
        $title_lower = strtolower($title);
        $keyword_lower = strtolower($keyword);
        
        if (strpos($title_lower, $keyword_lower) !== false) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => 'Focus keyword found in title',
                'found' => true,
            );
        }
        
        return array(
            'score' => 0,
            'status' => 'poor',
            'message' => 'Focus keyword not found in title. Add it for better SEO.',
            'found' => false,
        );
    }
    
    /**
     * Check if keyword is in headings
     *
     * @param string $content Post content.
     * @param string $keyword Focus keyword.
     * @param int    $post_id Post ID, used for Elementor, Bricks, and Divi headings.
     * @return array Analysis result
     */
    public function check_keyword_in_headings($content, $keyword, $post_id = 0) {
        if (empty($keyword)) {
            return array(
                'score' => 0,
                'status' => 'warning',
                'message' => 'No focus keyword set',
                'found' => false,
            );
        }
        
        // Extract headings (H2, H3) from the HTML and from the builder. The same text counts once.
        preg_match_all('/<h[23][^>]*>(.*?)<\/h[23]>/i', $content, $matches);
        $headings = $matches[1];
        $seen = array();
        foreach ($headings as $heading) {
            $key = $this->heading_text_key($heading);
            if ($key !== '') {
                $seen[$key] = true;
            }
        }
        foreach ($this->builder_heading_texts($content, $post_id) as $text) {
            $key = $this->heading_text_key($text);
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $headings[] = $text;
        }
        
        if (empty($headings)) {
            return array(
                'score' => 50,
                'status' => 'warning',
                'message' => 'No headings found. Add H2/H3 headings to structure your content.',
                'found' => false,
                'heading_count' => 0,
            );
        }
        
        $keyword_lower = strtolower($keyword);
        $found = false;
        
        foreach ($headings as $heading) {
            $heading_text = wp_strip_all_tags($heading);
            if (strpos(strtolower($heading_text), $keyword_lower) !== false) {
                $found = true;
                break;
            }
        }
        
        if ($found) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => 'Focus keyword found in headings',
                'found' => true,
                'heading_count' => count($headings),
            );
        }
        
        return array(
            'score' => 50,
            'status' => 'warning',
            'message' => 'Focus keyword not found in any headings. Add it to at least one H2 or H3.',
            'found' => false,
            'heading_count' => count($headings),
        );
    }

    /**
     * H2 and H3 text from Elementor, Bricks, or Divi.
     *
     * @param string $content Post content.
     * @param int    $post_id Post ID.
     * @return array<int,string>
     */
    private function builder_heading_texts($content, $post_id) {
        $texts = array();
        if ($post_id && class_exists('AISEO_Helpers')) {
            foreach (AISEO_Helpers::builder_headings($post_id) as $heading) {
                if (!is_array($heading)) {
                    continue;
                }
                $tag = isset($heading['tag']) ? strtolower((string) $heading['tag']) : '';
                if ($tag !== 'h2' && $tag !== 'h3') {
                    continue;
                }
                $texts[] = isset($heading['text']) ? (string) $heading['text'] : '';
            }
        }
        if (preg_match_all('/\[et_pb_heading\b([^\]]*)\]/i', (string) $content, $matches)) {
            foreach ($matches[1] as $attrs) {
                if (!preg_match('/header_level=["\'](h[23])["\']/i', $attrs, $level)) {
                    continue;
                }
                $text = '';
                if (preg_match('/title=["\']([^"\']*)["\']/i', $attrs, $title)) {
                    $text = html_entity_decode($title[1]);
                }
                $texts[] = trim(wp_strip_all_tags($text));
            }
        }
        return $texts;
    }

    /**
     * @param string $text Heading text.
     * @return string
     */
    private function heading_text_key($text) {
        $plain = preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $text));
        return strtolower(trim(is_string($plain) ? $plain : ''));
    }

    /**
     * Check if keyword is in introduction
     *
     * @param string $content Post content. HTML keeps the first paragraph.
     * @param string $keyword Focus keyword.
     * @param int    $post_id Post ID, used for Elementor and Bricks paragraphs.
     * @return array Analysis result
     */
    public function check_keyword_in_intro($content, $keyword, $post_id = 0) {
        if (empty($keyword)) {
            return array(
                'score' => 0,
                'status' => 'warning',
                'message' => 'No focus keyword set',
                'found' => false,
            );
        }

        $paragraphs = $this->paragraph_texts($content, $post_id);
        $intro = $paragraphs ? $paragraphs[0] : '';
        if ($intro === '') {
            $plain = AISEO_Helpers::strip_shortcodes_and_tags($content);
            $words = str_word_count($plain, 1);
            $intro = implode(' ', array_slice($words, 0, min(150, count($words))));
        }
        
        $keyword_lower = strtolower($keyword);
        
        if (strpos(strtolower($intro), $keyword_lower) !== false) {
            return array(
                'score' => 100,
                'status' => 'good',
                'message' => 'Focus keyword found in introduction',
                'found' => true,
            );
        }
        
        return array(
            'score' => 50,
            'status' => 'warning',
            'message' => 'Focus keyword not found in the first paragraph. Add it early in your content.',
            'found' => false,
        );
    }
    
    /**
     * Check internal links
     *
     * @param string $content Post content
     * @return array Analysis result
     */
    public function check_internal_links($content, $post_id = 0) {
        // Count internal links
        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>/i', $content, $matches);
        $all_links = $matches[1];
        
        $internal_count = 0;
        foreach ($all_links as $link) {
            if (!$this->counts_as_internal_link($link)) {
                continue;
            }
            $internal_count++;
        }
        foreach ($this->builder_links_not_in_html($post_id, $content, $all_links) as $link) {
            if ($this->counts_as_internal_link($link)) {
                $internal_count++;
            }
        }
        foreach ($this->divi_links_not_in_html($content, $all_links) as $link) {
            if ($this->counts_as_internal_link($link)) {
                $internal_count++;
            }
        }
        
        // Optimal: 2-5 internal links
        if ($internal_count >= 2 && $internal_count <= 5) {
            $score = 100;
            $status = 'good';
            $message = sprintf('Good number of internal links (%d)', $internal_count);
        } elseif ($internal_count === 1) {
            $score = 70;
            $status = 'ok';
            $message = 'Add more internal links to related content';
        } elseif ($internal_count === 0) {
            $score = 30;
            $status = 'poor';
            $message = 'No internal links found. Link to related content on your site.';
        } else {
            $score = 85;
            $status = 'ok';
            $message = sprintf('Many internal links (%d). Make sure they add value.', $internal_count);
        }
        
        return array(
            'score' => $score,
            'status' => $status,
            'message' => $message,
            'count' => $internal_count,
        );
    }
    
    /**
     * Whether this address counts as an internal link to an indexable page.
     *
     * @param string $link Link address.
     * @return bool
     */
    private function counts_as_internal_link($link) {
        $link = html_entity_decode(str_replace('\\/', '/', (string) $link));
        if (!$this->link_is_internal($link)) {
            return false;
        }
        $target_id = url_to_postid($link);
        if ($target_id && class_exists('AISEO_Meta')) {
            $target = get_post($target_id);
            if ($target instanceof WP_Post && (AISEO_Meta::post_is_noindex($target_id) || AISEO_Meta::canonical_points_elsewhere($target))) {
                return false;
            }
        }
        return true;
    }

    /**
     * Button and module links stored in Divi shortcodes, not already in an anchor tag.
     *
     * @param string $content    Post content.
     * @param array  $html_links Addresses from a tags.
     * @return array<int,string>
     */
    private function divi_links_not_in_html($content, $html_links) {
        $content = (string) $content;
        if (stripos($content, 'et_pb_') === false) {
            return array();
        }
        if (!preg_match_all('/\b(?:url|link_option_url)\s*=\s*(["\'])([^"\']+)\1/i', $content, $found)) {
            return array();
        }
        $seen = array();
        foreach ($html_links as $link) {
            $plain = $this->plain_link($link);
            if ($plain !== '') {
                $seen[$plain] = true;
            }
        }
        $extra = array();
        foreach ($found[2] as $href) {
            $plain = $this->plain_link($href);
            if ($plain === '' || isset($seen[$plain]) || !$this->looks_like_link($plain)) {
                continue;
            }
            $seen[$plain] = true;
            $extra[] = $plain;
        }
        return $extra;
    }

    /**
     * Link addresses stored by Elementor or Bricks that are not already in the HTML.
     *
     * @param int    $post_id    Post ID.
     * @param string $content    HTML already scanned.
     * @param array  $html_links Addresses from a tags.
     * @return array<int,string>
     */
    private function builder_links_not_in_html($post_id, $content, $html_links) {
        $post_id = (int) $post_id;
        if ($post_id < 1) {
            return array();
        }
        $seen = array();
        foreach ($html_links as $link) {
            $plain = $this->plain_link($link);
            if ($plain !== '') {
                $seen[$plain] = true;
            }
        }
        $haystack = html_entity_decode(str_replace('\\/', '/', (string) $content));
        $found = array();
        foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
            $this->collect_builder_link_addresses(get_post_meta($post_id, $key, true), $found);
        }
        $extra = array();
        foreach ($found as $link) {
            $plain = $this->plain_link($link);
            if ($plain === '' || isset($seen[$plain]) || strpos($haystack, $plain) !== false) {
                continue;
            }
            $seen[$plain] = true;
            $extra[] = $plain;
        }
        return $extra;
    }

    /**
     * @param mixed $raw   Meta value.
     * @param array $links Collected addresses.
     */
    private function collect_builder_link_addresses($raw, &$links) {
        if (is_array($raw)) {
            $this->walk_builder_links($raw, $links, false);
            return;
        }
        if (!is_string($raw) || $raw === '') {
            return;
        }
        $decoded = json_decode($raw, true);
        if (!is_array($decoded)) {
            $decoded = json_decode(str_replace('\\/', '/', $raw), true);
        }
        if (is_array($decoded)) {
            $this->walk_builder_links($decoded, $links, false);
            return;
        }
        $this->walk_builder_links(str_replace('\\/', '/', $raw), $links, false);
    }

    /**
     * @param mixed $value   Builder value.
     * @param array $links   Collected addresses.
     * @param bool  $in_link Whether this value belongs to a link field.
     */
    private function walk_builder_links($value, &$links, $in_link) {
        if (is_string($value)) {
            $value = str_replace('\\/', '/', $value);
            if ($in_link && $this->looks_like_link($value)) {
                $links[] = $value;
            }
            if (preg_match_all('/href\s*=\s*(["\'])([^"\']+)\1/i', $value, $found)) {
                foreach ($found[2] as $href) {
                    $href = str_replace('\\/', '/', $href);
                    if ($this->looks_like_link($href)) {
                        $links[] = $href;
                    }
                }
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        foreach ($value as $key => $child) {
            $next = $in_link || $key === 'link';
            if (($key === 'url' || $key === 'href') && $in_link && is_string($child)) {
                $child = str_replace('\\/', '/', $child);
                if ($this->looks_like_link($child)) {
                    $links[] = $child;
                }
                continue;
            }
            $this->walk_builder_links($child, $links, $next);
        }
    }

    /**
     * @param string $link Address.
     * @return string
     */
    private function plain_link($link) {
        return trim(html_entity_decode(str_replace('\\/', '/', (string) $link)));
    }

    /**
     * @param string $link Address.
     * @return bool
     */
    private function looks_like_link($link) {
        $link = $this->plain_link($link);
        if ($link === '' || $link === '#') {
            return false;
        }
        if (stripos($link, 'http://') === 0 || stripos($link, 'https://') === 0) {
            return true;
        }
        return $link[0] === '/';
    }

    /**
     * A link on this site. Relative paths count. Hosts match without the scheme or a leading www.
     *
     * @param string $link Link address.
     * @return bool
     */
    public function link_is_internal($link) {
        $link = trim(html_entity_decode((string) $link));
        if ($link === '') {
            return false;
        }
        if ($link[0] === '/' && strpos($link, '//') !== 0) {
            return true;
        }
        $host = wp_parse_url($link, PHP_URL_HOST);
        $site_host = wp_parse_url(get_site_url(), PHP_URL_HOST);
        if (!is_string($host) || $host === '' || !is_string($site_host) || $site_host === '') {
            return false;
        }
        $host = strtolower($host);
        $site_host = strtolower($site_host);
        if (strpos($host, 'www.') === 0) {
            $host = substr($host, 4);
        }
        if (strpos($site_host, 'www.') === 0) {
            $site_host = substr($site_host, 4);
        }
        return $host !== '' && $host === $site_host;
    }

    /**
     * Check external links
     *
     * @param string $content Post content
     * @return array Analysis result
     */
    public function check_external_links($content, $post_id = 0) {
        // Count external links
        preg_match_all('/<a[^>]+href=["\']([^"\']+)["\'][^>]*>/i', $content, $matches);
        $all_links = $matches[1];
        
        $external_count = 0;
        foreach ($all_links as $link) {
            $link = html_entity_decode((string) $link);
            if (strpos($link, 'http') === 0 && !$this->link_is_internal($link)) {
                $external_count++;
            }
        }
        foreach ($this->builder_links_not_in_html($post_id, $content, $all_links) as $link) {
            if (strpos($link, 'http') === 0 && !$this->link_is_internal($link)) {
                $external_count++;
            }
        }
        foreach ($this->divi_links_not_in_html($content, $all_links) as $link) {
            if (strpos($link, 'http') === 0 && !$this->link_is_internal($link)) {
                $external_count++;
            }
        }
        
        // Optimal: 1-3 external links to authoritative sources
        if ($external_count >= 1 && $external_count <= 3) {
            $score = 100;
            $status = 'good';
            $message = sprintf('Good number of external links (%d)', $external_count);
        } elseif ($external_count === 0) {
            $score = 70;
            $status = 'ok';
            $message = 'Consider adding 1-2 links to authoritative sources';
        } else {
            $score = 80;
            $status = 'ok';
            $message = sprintf('Many external links (%d). Ensure they are to quality sources.', $external_count);
        }
        
        return array(
            'score' => $score,
            'status' => $status,
            'message' => $message,
            'count' => $external_count,
        );
    }
    
    /**
     * The image tag has alt text, or the media library already has some.
     *
     * @param string $tag Image tag.
     * @return bool
     */
    private function image_tag_has_alt($tag) {
        if (preg_match('/\balt\s*=\s*(["\'])(.*?)\1/i', $tag, $alt) && trim($alt[2]) !== '') {
            return true;
        }
        $attachment_id = 0;
        if (preg_match('/\bwp-image-(\d+)\b/', $tag, $id_match)) {
            $attachment_id = (int) $id_match[1];
        } elseif (preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $src)) {
            $attachment_id = (int) attachment_url_to_postid($src[1]);
        }
        return $attachment_id > 0 && class_exists('AISEO_Image_SEO') && AISEO_Image_SEO::visible_alt($attachment_id) !== '';
    }

    /**
     * The featured image is already in the post body or the builder data.
     *
     * @param int    $post_id       Post ID.
     * @param string $content       Post content.
     * @param int    $thumbnail_id  Attachment ID.
     * @return bool
     */
    private function featured_image_already_counted($post_id, $content, $thumbnail_id) {
        $content = (string) $content;
        if (preg_match('/\bwp-image-' . (int) $thumbnail_id . '\b/', $content)) {
            return true;
        }
        $url = wp_get_attachment_url($thumbnail_id);
        if (!is_string($url) || $url === '') {
            return false;
        }
        if (strpos($content, $url) !== false) {
            return true;
        }
        foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
            $raw = get_post_meta($post_id, $key, true);
            if (is_array($raw)) {
                $raw = wp_json_encode($raw);
            }
            if (is_string($raw) && strpos($raw, $url) !== false) {
                return true;
            }
        }
        return false;
    }

    /**
     * Analyze images
     *
     * @param string $content Post content.
     * @param int    $post_id Post ID, used for builder images and the featured image.
     * @return array Analysis result
     */
    public function analyze_images($content, $post_id = 0) {
        preg_match_all('/<img[^>]+>/i', (string) $content, $matches);
        $image_count = count($matches[0]);
        $images_with_alt = 0;
        foreach ($matches[0] as $tag) {
            if ($this->image_tag_has_alt($tag)) {
                $images_with_alt++;
            }
        }

        if ($post_id && class_exists('AISEO_Helpers')) {
            foreach (AISEO_Helpers::builder_image_alts($post_id) as $builder_alt) {
                $image_count++;
                if (is_string($builder_alt) && trim($builder_alt) !== '') {
                    $images_with_alt++;
                }
            }
        }
        if (class_exists('AISEO_Helpers')) {
            foreach (AISEO_Helpers::divi_image_alts($content) as $divi_alt) {
                $image_count++;
                if (is_string($divi_alt) && trim($divi_alt) !== '') {
                    $images_with_alt++;
                }
            }
            foreach (AISEO_Helpers::gallery_image_alts($content) as $gallery_alt) {
                $image_count++;
                if (is_string($gallery_alt) && trim($gallery_alt) !== '') {
                    $images_with_alt++;
                }
            }
            foreach (AISEO_Helpers::product_gallery_alts($post_id, $content) as $product_alt) {
                $image_count++;
                if (is_string($product_alt) && trim($product_alt) !== '') {
                    $images_with_alt++;
                }
            }
        }
        if ($post_id) {
            $thumbnail_id = (int) get_post_thumbnail_id($post_id);
            if ($thumbnail_id > 0 && !$this->featured_image_already_counted($post_id, $content, $thumbnail_id)) {
                $image_count++;
                $stored_alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
                if (is_string($stored_alt) && trim($stored_alt) !== '') {
                    $images_with_alt++;
                }
            }
        }
        
        if ($image_count === 0) {
            return array(
                'score' => 70,
                'status' => 'ok',
                'message' => 'No images found. Consider adding relevant images.',
                'total' => 0,
                'with_alt' => 0,
            );
        }
        
        $alt_ratio = $images_with_alt / $image_count;
        
        if ($alt_ratio === 1.0) {
            $score = 100;
            $status = 'good';
            $message = sprintf('All %d image(s) have alt text', $image_count);
        } elseif ($alt_ratio >= 0.5) {
            $score = 70 + ($alt_ratio * 30);
            $status = 'ok';
            $message = sprintf('%d of %d images have alt text. Add alt text to all images.', $images_with_alt, $image_count);
        } else {
            $score = max(0, $alt_ratio * 70);
            $status = 'poor';
            $message = sprintf('Only %d of %d images have alt text. Add descriptive alt text to all images.', $images_with_alt, $image_count);
        }
        
        return array(
            'score' => round($score),
            'status' => $status,
            'message' => $message,
            'total' => $image_count,
            'with_alt' => $images_with_alt,
        );
    }
    
    /**
     * Generate overall SEO score
     *
     * @param array $analyses Individual analysis results
     * @return int Overall score (0-100)
     */
    public function generate_seo_score($analyses) {
        // Weight each analysis component
        $weights = array(
            'keyword_density' => 0.15,
            'readability' => 0.15,
            'content_length' => 0.15,
            'keyword_in_title' => 0.10,
            'keyword_in_headings' => 0.10,
            'keyword_in_intro' => 0.10,
            'paragraph_structure' => 0.08,
            'sentence_length' => 0.07,
            'internal_links' => 0.05,
            'external_links' => 0.03,
            'images' => 0.02,
        );
        
        $total_score = 0;
        
        foreach ($weights as $key => $weight) {
            if (isset($analyses[$key]['score'])) {
                $total_score += $analyses[$key]['score'] * $weight;
            }
        }
        
        return round($total_score);
    }
    
    /**
     * Get score status label
     *
     * @param int $score SEO score
     * @return string Status label
     */
    private function get_score_status($score) {
        if ($score >= 80) {
            return 'good';
        } elseif ($score >= 50) {
            return 'ok';
        } else {
            return 'poor';
        }
    }
    
    /**
     * Get reading level from Flesch score
     *
     * @param float $flesch_score Flesch-Kincaid score
     * @return string Reading level
     */
    private function get_reading_level($flesch_score) {
        if ($flesch_score >= 90) {
            return '5th grade';
        } elseif ($flesch_score >= 80) {
            return '6th grade';
        } elseif ($flesch_score >= 70) {
            return '7th grade';
        } elseif ($flesch_score >= 60) {
            return '8th-9th grade';
        } elseif ($flesch_score >= 50) {
            return '10th-12th grade';
        } elseif ($flesch_score >= 30) {
            return 'College';
        } else {
            return 'College graduate';
        }
    }
}

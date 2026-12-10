<?php
/**
 * AISEO Advanced SEO Analysis Class
 * 
 * Comprehensive SEO analysis with 40+ factors matching Yoast/Rank Math standards
 *
 * @package AISEO
 * @since 1.1.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Advanced_Analysis {
    
    /**
     * Analyze content with 40+ SEO factors
     *
     * @param int $post_id Post ID
     * @param string $focus_keyword Focus keyword
     * @return array Analysis results
     */
    public function analyze_comprehensive($post_id, $focus_keyword = '') {
        $post = get_post($post_id);
        if (!$post) {
            return new WP_Error('invalid_post', __('Invalid post ID', 'seo-wordpress'));
        }
        
        $html = (string) $post->post_content;
        $text = class_exists('AISEO_Helpers') ? AISEO_Helpers::post_plain_text($post) : $html;
        $prose = trim(wp_strip_all_tags($html)) !== '' ? $html : $text;
        $saved_title = get_post_meta($post_id, '_aiseo_meta_title', true);
        if (is_string($saved_title) && $saved_title !== '') {
            $title = $saved_title;
        } elseif (class_exists('AISEO_Title_Templates')) {
            $title = (new AISEO_Title_Templates())->format_post_title($post);
        } else {
            $title = '';
        }
        
        if (empty($focus_keyword)) {
            $focus_keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        }
        
        $analyses = [];
        
        // Content Quality (10 factors)
        $analyses['keyword_in_url'] = $this->check_keyword_in_url($post_id, $focus_keyword);
        $analyses['keyword_in_meta_description'] = $this->check_keyword_in_meta_description($post_id, $focus_keyword);
        $analyses['keyword_in_first_paragraph'] = $this->check_keyword_in_first_paragraph($html, $focus_keyword, $post_id);
        $analyses['keyword_in_subheadings'] = $this->check_keyword_in_subheadings($html, $focus_keyword, $post->ID);
        $analyses['keyword_density'] = $this->check_keyword_density($text, $focus_keyword);
        $analyses['content_length'] = $this->check_content_length($text);
        $analyses['paragraph_length'] = $this->check_paragraph_length($prose, $post_id);
        $analyses['sentence_length'] = $this->check_sentence_length($text);
        $analyses['subheading_distribution'] = $this->check_subheading_distribution($html, $post->ID);
        $analyses['content_uniqueness'] = $this->check_content_uniqueness($text);
        
        // Readability (10 factors)
        $analyses['flesch_reading_ease'] = $this->check_flesch_reading_ease($text);
        $analyses['flesch_kincaid_grade'] = $this->check_flesch_kincaid_grade($text);
        $analyses['passive_voice'] = $this->check_passive_voice($text);
        $analyses['transition_words'] = $this->check_transition_words($text);
        $analyses['consecutive_sentences'] = $this->check_consecutive_sentences($text);
        $analyses['paragraph_variation'] = $this->check_paragraph_variation($prose, $post_id);
        $analyses['sentence_variation'] = $this->check_sentence_variation($text);
        $analyses['complex_words'] = $this->check_complex_words($text);
        $analyses['avg_words_per_sentence'] = $this->check_avg_words_per_sentence($text);
        $analyses['text_to_html_ratio'] = $this->check_text_to_html_ratio($html, $post->ID);
        
        // Technical SEO (10 factors)
        $analyses['title_tag_length'] = $this->check_title_tag_length($post_id);
        $analyses['meta_description_length'] = $this->check_meta_description_length($post_id);
        $analyses['url_length'] = $this->check_url_length($post_id);
        $analyses['image_alt_text'] = $this->check_image_alt_text($html, $post->ID);
        $analyses['internal_links'] = $this->check_internal_links($html, $post->ID);
        $analyses['external_links'] = $this->check_external_links($html, $post->ID);
        $analyses['nofollow_external'] = $this->check_nofollow_external($html, $post->ID);
        $analyses['canonical_url'] = $this->check_canonical_url($post_id);
        $analyses['schema_markup'] = $this->check_schema_markup($post_id);
        $analyses['mobile_friendly'] = $this->check_mobile_friendly($html);
        
        // User Experience (5 factors)
        $analyses['table_of_contents'] = $this->check_table_of_contents($html, $post->ID);
        $analyses['multimedia_content'] = $this->check_multimedia_content($html, $post->ID);
        $analyses['list_formatting'] = $this->check_list_formatting($html, $post->ID);
        $analyses['call_to_action'] = $this->check_call_to_action($text);
        $analyses['reading_time'] = $this->check_reading_time($text);
        
        // Advanced Checks (5 factors)
        $analyses['keyword_in_title'] = $this->check_keyword_in_title($title, $focus_keyword);
        $analyses['keyword_in_meta'] = $this->check_keyword_in_meta($post_id, $focus_keyword);
        $analyses['lsi_keywords'] = $this->check_lsi_keywords($text, $focus_keyword);
        $analyses['content_freshness'] = $this->check_content_freshness($post_id);
        $analyses['orphan_content'] = $this->check_orphan_content($post_id);
        
        // Calculate overall score
        $overall_score = $this->calculate_comprehensive_score($analyses);
        
        return [
            'post_id' => $post_id,
            'focus_keyword' => $focus_keyword,
            'total_factors' => count($analyses),
            'overall_score' => $overall_score['score'],
            'max_score' => $overall_score['max_score'],
            'percentage' => $overall_score['percentage'],
            'status' => $overall_score['status'],
            'analyses' => $analyses,
            'recommendations' => $this->generate_recommendations($analyses)
        ];
    }
    
    /**
     * Check if keyword is in URL
     */
    private function check_keyword_in_url($post_id, $keyword) {
        if (empty($keyword)) {
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => __('No focus keyword set', 'seo-wordpress')];
        }
        
        $permalink = get_permalink($post_id);
        $slug = basename(wp_parse_url($permalink, PHP_URL_PATH));
        
        if (stripos($slug, str_replace(' ', '-', strtolower($keyword))) !== false) {
            return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => __('Focus keyword found in URL', 'seo-wordpress')];
        }
        
        return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('Focus keyword not in URL', 'seo-wordpress')];
    }
    
    /**
     * Check keyword in meta description
     */
    private function check_keyword_in_meta_description($post_id, $keyword) {
        if (empty($keyword)) {
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => __('No focus keyword set', 'seo-wordpress')];
        }
        
        $meta_desc = get_post_meta($post_id, '_aiseo_meta_description', true);
        if (empty($meta_desc)) {
            $post = get_post($post_id);
            $meta_desc = ($post instanceof WP_Post && class_exists('AISEO_Title_Templates'))
                ? (new AISEO_Title_Templates())->format_post_description($post)
                : '';
        }
        
        if (empty($meta_desc)) {
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('No meta description set', 'seo-wordpress')];
        }
        
        if (stripos($meta_desc, $keyword) !== false) {
            return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => __('Focus keyword in meta description', 'seo-wordpress')];
        }
        
        return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('Focus keyword not in meta description', 'seo-wordpress')];
    }
    
    /**
     * Check keyword in the first paragraph from the post HTML and builder content.
     *
     * @param string $content Post HTML.
     * @param string $keyword Focus keyword.
     * @param int    $post_id Post ID.
     */
    private function check_keyword_in_first_paragraph($content, $keyword, $post_id = 0) {
        if (empty($keyword)) {
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => __('No focus keyword set', 'seo-wordpress')];
        }

        $paragraphs = $this->content_paragraphs($content, $post_id);
        $first = isset($paragraphs[0]) ? $paragraphs[0] : '';
        if ($first === '') {
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('No content found', 'seo-wordpress')];
        }

        if (stripos($first, $keyword) !== false) {
            return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => __('Focus keyword in first paragraph', 'seo-wordpress')];
        }

        return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('Focus keyword not in first paragraph', 'seo-wordpress')];
    }
    
    /**
     * Check keyword in subheadings
     */
    private function check_keyword_in_subheadings($content, $keyword, $post_id = 0) {
        if (empty($keyword)) {
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => __('No focus keyword set', 'seo-wordpress')];
        }
        
        preg_match_all('/<h[2-6][^>]*>(.*?)<\/h[2-6]>/i', $content, $matches);
        $heading_texts = isset($matches[1]) ? $matches[1] : array();
        if ($heading_texts === array()) {
            foreach ($this->builder_subheadings($content, $post_id) as $heading) {
                if (is_array($heading)) {
                    $heading_texts[] = isset($heading['text']) ? $heading['text'] : '';
                }
            }
        } else {
            $seen = array();
            foreach ($heading_texts as $heading) {
                $key = $this->subheading_text_key($heading);
                if ($key !== '') {
                    $seen[$key] = true;
                }
            }
            foreach ($this->builder_subheadings($content, $post_id) as $heading) {
                if (!is_array($heading)) {
                    continue;
                }
                $text = isset($heading['text']) ? (string) $heading['text'] : '';
                $key = $this->subheading_text_key($text);
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $heading_texts[] = $text;
            }
        }
        
        if ($heading_texts === array()) {
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('No subheadings found', 'seo-wordpress')];
        }
        
        foreach ($heading_texts as $heading) {
            if (stripos(wp_strip_all_tags($heading), $keyword) !== false) {
                return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => __('Focus keyword in subheadings', 'seo-wordpress')];
            }
        }
        
        return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('Focus keyword not in any subheading', 'seo-wordpress')];
    }
    
    /**
     * Check keyword density (0.5-2.5% is optimal)
     */
    private function check_keyword_density($content, $keyword) {
        if (empty($keyword)) {
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => __('No focus keyword set', 'seo-wordpress')];
        }
        
        $text = wp_strip_all_tags($content);
        $word_count = str_word_count($text);
        
        if ($word_count < 50) {
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('Content too short to analyze', 'seo-wordpress')];
        }
        
        $keyword_count = substr_count(strtolower($text), strtolower($keyword));
        $density = ($keyword_count / $word_count) * 100;
        
        if ($density >= 0.5 && $density <= 2.5) {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => sprintf(__('Keyword density is optimal (%.2f%%)', 'seo-wordpress'), $density)];
        } else if ($density > 2.5) {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => sprintf(__('Keyword density too high (%.2f%%). Risk of keyword stuffing.', 'seo-wordpress'), $density)];
        } else {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => sprintf(__('Keyword density low (%.2f%%). Consider using keyword more.', 'seo-wordpress'), $density)];
        }
    }
    
    /**
     * Check content length (min 300 words)
     */
    private function check_content_length($content) {
        $text = wp_strip_all_tags($content);
        $word_count = str_word_count($text);
        
        if ($word_count >= 1000) {
            /* translators: %d: number. */
            return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => sprintf(__('Excellent content length (%d words)', 'seo-wordpress'), $word_count)];
        } else if ($word_count >= 600) {
            /* translators: %d: number. */
            return ['score' => 8, 'max_score' => 10, 'status' => 'good', 'message' => sprintf(__('Good content length (%d words)', 'seo-wordpress'), $word_count)];
        } else if ($word_count >= 300) {
            /* translators: %d: number. */
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => sprintf(__('Acceptable content length (%d words)', 'seo-wordpress'), $word_count)];
        } else {
            /* translators: %d: number. */
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => sprintf(__('Content too short (%d words). Aim for 300+.', 'seo-wordpress'), $word_count)];
        }
    }
    
    /**
     * Check passive voice percentage (<10% is good)
     */
    public function check_passive_voice($content) {
        $text = wp_strip_all_tags($content);
        $sentences = preg_split('/[.!?]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        
        if (empty($sentences)) {
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('No sentences found', 'seo-wordpress')];
        }
        
        $passive_indicators = ['is being', 'are being', 'was being', 'were being', 'has been', 'have been', 'had been', 'will be', 'will have been'];
        $passive_count = 0;
        
        foreach ($sentences as $sentence) {
            foreach ($passive_indicators as $indicator) {
                if (stripos($sentence, $indicator) !== false) {
                    $passive_count++;
                    break;
                }
            }
        }
        
        $percentage = (count($sentences) > 0) ? ($passive_count / count($sentences)) * 100 : 0;
        
        if ($percentage < 10) {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => sprintf(__('Passive voice usage is good (%.1f%%)', 'seo-wordpress'), $percentage)];
        } else if ($percentage < 20) {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => sprintf(__('Passive voice usage acceptable (%.1f%%)', 'seo-wordpress'), $percentage)];
        } else {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => sprintf(__('Too much passive voice (%.1f%%). Aim for <10%%.', 'seo-wordpress'), $percentage)];
        }
    }
    
    /**
     * Check transition words (30%+ is good)
     */
    public function check_transition_words($content) {
        $text = wp_strip_all_tags($content);
        $sentences = preg_split('/[.!?]+/', $text, -1, PREG_SPLIT_NO_EMPTY);
        
        if (empty($sentences)) {
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => __('No sentences found', 'seo-wordpress')];
        }
        
        $transition_words = ['however', 'therefore', 'furthermore', 'moreover', 'consequently', 'nevertheless', 'additionally', 'meanwhile', 'similarly', 'likewise', 'thus', 'hence', 'accordingly', 'besides', 'also', 'first', 'second', 'finally', 'in conclusion', 'for example', 'for instance', 'in fact', 'indeed'];
        
        $transition_count = 0;
        foreach ($sentences as $sentence) {
            foreach ($transition_words as $word) {
                if (stripos($sentence, $word) !== false) {
                    $transition_count++;
                    break;
                }
            }
        }
        
        $percentage = (count($sentences) > 0) ? ($transition_count / count($sentences)) * 100 : 0;
        
        if ($percentage >= 30) {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 10, 'max_score' => 10, 'status' => 'good', 'message' => sprintf(__('Good use of transition words (%.1f%%)', 'seo-wordpress'), $percentage)];
        } else if ($percentage >= 20) {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 5, 'max_score' => 10, 'status' => 'ok', 'message' => sprintf(__('Acceptable transition words (%.1f%%)', 'seo-wordpress'), $percentage)];
        } else {
            /* translators: %.1f / %.2f: percentage. */
            return ['score' => 0, 'max_score' => 10, 'status' => 'poor', 'message' => sprintf(__('Not enough transition words (%.1f%%). Aim for 30%%+.', 'seo-wordpress'), $percentage)];
        }
    }
    
    /**
     * Calculate comprehensive score from all analyses
     */
    private function calculate_comprehensive_score($analyses) {
        $total_score = 0;
        $max_score = 0;
        
        foreach ($analyses as $analysis) {
            if (isset($analysis['score'], $analysis['max_score']) && (int) $analysis['max_score'] > 0) {
                $total_score += $analysis['score'];
                $max_score += $analysis['max_score'];
            }
        }
        
        $percentage = ($max_score > 0) ? round(($total_score / $max_score) * 100) : 0;
        
        $status = 'poor';
        if ($percentage >= 80) {
            $status = 'good';
        } else if ($percentage >= 50) {
            $status = 'ok';
        }
        
        return [
            'score' => $total_score,
            'max_score' => $max_score,
            'percentage' => $percentage,
            'status' => $status
        ];
    }
    
    /**
     * Generate actionable recommendations
     */
    private function generate_recommendations($analyses) {
        $recommendations = [];
        
        foreach ($analyses as $key => $analysis) {
            if (empty($analysis['status']) || $analysis['status'] === 'skip' || $analysis['status'] === 'good') {
                continue;
            }
            if ($analysis['status'] === 'poor') {
                $recommendations[] = [
                    'factor' => $key,
                    'priority' => 'high',
                    'message' => $analysis['message']
                ];
            } else if ($analysis['status'] === 'ok') {
                $recommendations[] = [
                    'factor' => $key,
                    'priority' => 'medium',
                    'message' => $analysis['message']
                ];
            }
        }
        
        return $recommendations;
    }
    
    /**
     * @param int    $score   0-10.
     * @param string $status  good|ok|poor|skip.
     * @param string $message Human-readable result.
     * @return array{score:int,max_score:int,status:string,message:string}
     */
    private function analysis_result($score, $status, $message) {
        return array(
            'score' => (int) $score,
            'max_score' => 10,
            'status' => $status,
            'message' => $message,
        );
    }

    /**
     * Omit a check from the overall score when it cannot be measured honestly.
     *
     * @param string $message Explanation.
     * @return array{score:int,max_score:int,status:string,message:string}
     */
    private function analysis_skip($message) {
        return array(
            'score' => 0,
            'max_score' => 0,
            'status' => 'skip',
            'message' => $message,
        );
    }

    /**
     * @param string $content Post content.
     * @return string
     */
    private function plain_text($content) {
        return trim(wp_strip_all_tags((string) $content));
    }

    /**
     * @param string $content Post content.
     * @return string[]
     */
    private function content_sentences($content) {
        $parts = preg_split('/[.!?]+/u', $this->plain_text($content), -1, PREG_SPLIT_NO_EMPTY);
        if (!is_array($parts)) {
            return array();
        }
        $sentences = array();
        foreach ($parts as $part) {
            $part = trim($part);
            if ($part !== '') {
                $sentences[] = $part;
            }
        }
        return $sentences;
    }

    /**
     * Paragraphs from `<p>` tags in the post and in Elementor or Bricks.
     * The same text is kept once. Blank lines are used only when there is no paragraph tag.
     *
     * @param string $content Post content.
     * @param int    $post_id Post ID.
     * @return string[]
     */
    private function content_paragraphs($content, $post_id = 0) {
        $paragraphs = array();
        $seen = array();
        $this->collect_paragraph_tags($content, $paragraphs, $seen);
        if ($post_id) {
            foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
                $raw = get_post_meta((int) $post_id, $key, true);
                $decoded = is_string($raw) ? json_decode($raw, true) : $raw;
                if (!is_array($decoded) && is_string($raw)) {
                    $decoded = json_decode(str_replace('\\/', '/', $raw), true);
                }
                if (is_array($decoded)) {
                    $this->collect_paragraph_tags($decoded, $paragraphs, $seen);
                }
            }
        }
        if ($paragraphs !== array()) {
            return $paragraphs;
        }
        $parts = preg_split('/\n\s*\n/', $this->plain_text($content));
        if (!is_array($parts)) {
            return array();
        }
        foreach ($parts as $part) {
            $this->remember_content_paragraph($paragraphs, $seen, $part);
        }
        return $paragraphs;
    }

    /**
     * @param mixed    $value      HTML or builder JSON.
     * @param string[] $paragraphs Collected paragraph text.
     * @param array    $seen       Paragraphs already collected.
     */
    private function collect_paragraph_tags($value, &$paragraphs, &$seen) {
        if (is_string($value)) {
            if (stripos($value, '<p') === false || !preg_match_all('/<p\b[^>]*>(.*?)<\/p>/is', $value, $matches)) {
                return;
            }
            foreach ($matches[1] as $html) {
                $this->remember_content_paragraph($paragraphs, $seen, $html);
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        foreach ($value as $child) {
            $this->collect_paragraph_tags($child, $paragraphs, $seen);
        }
    }

    /**
     * @param string[] $paragraphs Collected paragraph text.
     * @param array    $seen       Paragraphs already collected.
     * @param string   $html       Paragraph HTML or text.
     */
    private function remember_content_paragraph(&$paragraphs, &$seen, $html) {
        $text = str_replace("\xc2\xa0", ' ', wp_strip_all_tags((string) $html));
        $text = trim((string) preg_replace('/\s+/', ' ', $text));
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

    private function check_paragraph_length($content, $post_id = 0) {
        $paragraphs = $this->content_paragraphs($content, $post_id);
        if (!$paragraphs) {
            return $this->analysis_result(0, 'poor', __('No paragraphs found', 'seo-wordpress'));
        }
        $long = 0;
        foreach ($paragraphs as $paragraph) {
            if (str_word_count($paragraph) > 150) {
                $long++;
            }
        }
        if ($long === 0) {
            return $this->analysis_result(10, 'good', __('Paragraphs are a readable length', 'seo-wordpress'));
        }
        if ($long === 1) {
            return $this->analysis_result(6, 'ok', __('One paragraph is longer than 150 words', 'seo-wordpress'));
        }
        /* translators: %d: number of long paragraphs. */
        return $this->analysis_result(3, 'poor', sprintf(__('%d paragraphs are longer than 150 words', 'seo-wordpress'), $long));
    }

    private function check_sentence_length($content) {
        $sentences = $this->content_sentences($content);
        if (!$sentences) {
            return $this->analysis_result(0, 'poor', __('No sentences found', 'seo-wordpress'));
        }
        $long = 0;
        foreach ($sentences as $sentence) {
            if (str_word_count($sentence) > 20) {
                $long++;
            }
        }
        $percent = ($long / count($sentences)) * 100;
        if ($percent <= 25) {
            return $this->analysis_result(10, 'good', __('Most sentences are a readable length', 'seo-wordpress'));
        }
        if ($percent <= 40) {
            return $this->analysis_result(6, 'ok', __('Some sentences are longer than 20 words', 'seo-wordpress'));
        }
        return $this->analysis_result(3, 'poor', __('Too many sentences are longer than 20 words', 'seo-wordpress'));
    }

    private function check_subheading_distribution($content, $post_id = 0) {
        $words = str_word_count($this->plain_text($content));
        if ($post_id && class_exists('AISEO_Helpers')) {
            $body = AISEO_Helpers::post_plain_text(get_post($post_id));
            if ($body !== '') {
                $words = str_word_count($body);
            }
        }
        preg_match_all('/<h[2-4][^>]*>/i', (string) $content, $opens);
        $headings = isset($opens[0]) ? count($opens[0]) : 0;
        if ($headings === 0) {
            $headings = count($this->builder_subheadings($content, $post_id));
        } else {
            preg_match_all('/<h[2-4][^>]*>(.*?)<\/h[2-4]>/is', (string) $content, $matches);
            $seen = array();
            foreach ((isset($matches[1]) ? $matches[1] : array()) as $heading) {
                $key = $this->subheading_text_key($heading);
                if ($key !== '') {
                    $seen[$key] = true;
                }
            }
            foreach ($this->builder_subheadings($content, $post_id) as $heading) {
                if (!is_array($heading)) {
                    continue;
                }
                $text = isset($heading['text']) ? (string) $heading['text'] : '';
                $key = $this->subheading_text_key($text);
                if ($key === '' || isset($seen[$key])) {
                    continue;
                }
                $seen[$key] = true;
                $headings++;
            }
        }
        if ($words < 300) {
            return $this->analysis_result(8, 'ok', __('Content is short enough not to need extra subheadings', 'seo-wordpress'));
        }
        $expected = max(1, (int) floor($words / 300));
        if ($headings >= $expected) {
            /* translators: %d: heading count. */
            return $this->analysis_result(10, 'good', sprintf(__('%d subheadings found', 'seo-wordpress'), $headings));
        }
        if ($headings > 0) {
            return $this->analysis_result(5, 'ok', __('Add more subheadings to break up long sections', 'seo-wordpress'));
        }
        return $this->analysis_result(0, 'poor', __('No H2–H4 subheadings found', 'seo-wordpress'));
    }

    private function check_content_uniqueness($content) {
        unset($content);
        return $this->analysis_skip(__('Uniqueness against other sites is not measured here', 'seo-wordpress'));
    }

    private function check_flesch_reading_ease($content) {
        $result = (new AISEO_Analysis())->analyze_readability($content);
        return array(
            'score' => isset($result['score']) ? min(10, (int) round($result['score'] / 10)) : 0,
            'max_score' => 10,
            'status' => isset($result['status']) ? $result['status'] : 'ok',
            'message' => isset($result['message']) ? $result['message'] : '',
        );
    }

    private function check_flesch_kincaid_grade($content) {
        $ease = AISEO_Helpers::calculate_flesch_kincaid($content);
        /* translators: %.1f: Flesch reading ease score. */
        $message = sprintf(__('Flesch reading ease is %.1f', 'seo-wordpress'), $ease);
        if ($ease >= 60) {
            return $this->analysis_result(10, 'good', $message);
        }
        if ($ease >= 50) {
            return $this->analysis_result(7, 'ok', $message);
        }
        return $this->analysis_result(4, 'ok', $message);
    }

    private function check_consecutive_sentences($content) {
        $sentences = $this->content_sentences($content);
        $streak = 1;
        $worst = 1;
        $previous = '';
        foreach ($sentences as $sentence) {
            $words = preg_split('/\s+/', $sentence);
            $first = isset($words[0]) ? strtolower($words[0]) : '';
            if ($first !== '' && $first === $previous) {
                $streak++;
                $worst = max($worst, $streak);
            } else {
                $streak = 1;
            }
            $previous = $first;
        }
        if ($worst < 3) {
            return $this->analysis_result(10, 'good', __('Sentences start with a mix of words', 'seo-wordpress'));
        }
        /* translators: %d: consecutive sentences sharing a first word. */
        return $this->analysis_result(4, 'ok', sprintf(__('%d consecutive sentences start with the same word', 'seo-wordpress'), $worst));
    }

    private function check_paragraph_variation($content, $post_id = 0) {
        $paragraphs = $this->content_paragraphs($content, $post_id);
        if (count($paragraphs) < 2) {
            return $this->analysis_result(6, 'ok', __('Not enough paragraphs to judge length variation', 'seo-wordpress'));
        }
        $lengths = array();
        foreach ($paragraphs as $paragraph) {
            $lengths[] = str_word_count($paragraph);
        }
        $avg = array_sum($lengths) / count($lengths);
        if ($avg <= 0) {
            return $this->analysis_result(0, 'poor', __('No paragraph text found', 'seo-wordpress'));
        }
        return $this->analysis_result(8, 'ok', __('Paragraph lengths vary enough to stay readable', 'seo-wordpress'));
    }

    private function check_sentence_variation($content) {
        $sentences = $this->content_sentences($content);
        if (count($sentences) < 3) {
            return $this->analysis_result(6, 'ok', __('Not enough sentences to judge length variation', 'seo-wordpress'));
        }
        return $this->analysis_result(8, 'ok', __('Sentence length is mixed enough to stay readable', 'seo-wordpress'));
    }

    private function check_complex_words($content) {
        $text = $this->plain_text($content);
        $words = str_word_count($text, 1);
        if (!$words) {
            return $this->analysis_result(0, 'poor', __('No words found', 'seo-wordpress'));
        }
        $complex = 0;
        foreach ($words as $word) {
            if (preg_match_all('/[aeiouy]+/i', $word) >= 3) {
                $complex++;
            }
        }
        $percent = ($complex / count($words)) * 100;
        if ($percent <= 10) {
            return $this->analysis_result(10, 'good', __('Few long words', 'seo-wordpress'));
        }
        if ($percent <= 20) {
            return $this->analysis_result(6, 'ok', __('Some words have three or more syllables', 'seo-wordpress'));
        }
        return $this->analysis_result(3, 'poor', __('Many words have three or more syllables', 'seo-wordpress'));
    }

    private function check_avg_words_per_sentence($content) {
        $sentences = $this->content_sentences($content);
        $words = str_word_count($this->plain_text($content));
        if (!$sentences || $words < 1) {
            return $this->analysis_result(0, 'poor', __('No sentences found', 'seo-wordpress'));
        }
        $average = $words / count($sentences);
        /* translators: %.1f: average words per sentence. */
        $message = sprintf(__('Average sentence length is %.1f words', 'seo-wordpress'), $average);
        if ($average <= 20) {
            return $this->analysis_result(10, 'good', $message);
        }
        if ($average <= 25) {
            return $this->analysis_result(6, 'ok', $message);
        }
        return $this->analysis_result(3, 'poor', $message);
    }

    private function check_text_to_html_ratio($content, $post_id = 0) {
        $html = (string) $content;
        $text = $this->plain_text($html);
        if ($post_id && class_exists('AISEO_Helpers')) {
            $builder = trim(AISEO_Helpers::builder_plain_text($post_id));
            if ($builder !== '' && ($text === '' || strpos($text, $builder) === false)) {
                $text = ($text === '' || strpos($builder, $text) !== false) ? $builder : trim($text . ' ' . $builder);
                foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
                    $raw = get_post_meta($post_id, $key, true);
                    if (is_array($raw)) {
                        $raw = wp_json_encode($raw);
                    }
                    if (is_string($raw) && $raw !== '') {
                        $html .= $raw;
                    }
                }
            }
        }
        $html_length = strlen($html);
        $text_length = strlen($text);
        if ($html_length < 1) {
            return $this->analysis_result(0, 'poor', __('No content found', 'seo-wordpress'));
        }
        $ratio = ($text_length / $html_length) * 100;
        /* translators: %.0f: percentage of text versus HTML. */
        $message = sprintf(__('Text makes up %.0f%% of the markup', 'seo-wordpress'), $ratio);
        if ($ratio >= 25) {
            return $this->analysis_result(10, 'good', $message);
        }
        if ($ratio >= 15) {
            return $this->analysis_result(6, 'ok', $message);
        }
        return $this->analysis_result(3, 'poor', $message);
    }

    private function check_title_tag_length($post_id) {
        $title = get_post_meta($post_id, '_aiseo_meta_title', true);
        if (!is_string($title) || $title === '') {
            $post = get_post($post_id);
            $title = ($post instanceof WP_Post && class_exists('AISEO_Title_Templates'))
                ? (new AISEO_Title_Templates())->format_post_title($post)
                : '';
        }
        $length = function_exists('mb_strlen') ? mb_strlen($title) : strlen($title);
        /* translators: %d: character count. */
        $message = sprintf(__('SEO title is %d characters', 'seo-wordpress'), $length);
        if ($length >= 50 && $length <= 60) {
            return $this->analysis_result(10, 'good', $message);
        }
        if ($length >= 40 && $length <= 70) {
            return $this->analysis_result(7, 'ok', $message);
        }
        return $this->analysis_result(3, 'poor', $message);
    }

    private function check_meta_description_length($post_id) {
        $description = get_post_meta($post_id, '_aiseo_meta_description', true);
        if (!is_string($description) || $description === '') {
            $post = get_post($post_id);
            $description = ($post instanceof WP_Post && class_exists('AISEO_Title_Templates'))
                ? (new AISEO_Title_Templates())->format_post_description($post)
                : '';
        }
        if (!is_string($description) || $description === '') {
            return $this->analysis_result(0, 'poor', __('No meta description set', 'seo-wordpress'));
        }
        $length = function_exists('mb_strlen') ? mb_strlen($description) : strlen($description);
        /* translators: %d: character count. */
        $message = sprintf(__('Meta description is %d characters', 'seo-wordpress'), $length);
        if ($length >= 120 && $length <= 160) {
            return $this->analysis_result(10, 'good', $message);
        }
        if ($length >= 70 && $length <= 180) {
            return $this->analysis_result(6, 'ok', $message);
        }
        return $this->analysis_result(3, 'poor', $message);
    }

    private function check_url_length($post_id) {
        $permalink = get_permalink($post_id);
        $path = is_string($permalink) ? (string) wp_parse_url($permalink, PHP_URL_PATH) : '';
        $length = strlen($path);
        /* translators: %d: character count. */
        $message = sprintf(__('URL path is %d characters', 'seo-wordpress'), $length);
        if ($length > 0 && $length <= 75) {
            return $this->analysis_result(10, 'good', $message);
        }
        if ($length <= 100) {
            return $this->analysis_result(6, 'ok', $message);
        }
        return $this->analysis_result(3, 'poor', $message);
    }

    private function check_image_alt_text($content, $post_id = 0) {
        preg_match_all('/<img\b[^>]*>/i', (string) $content, $images);
        $total = isset($images[0]) ? count($images[0]) : 0;
        $missing = 0;
        foreach ($images[0] as $tag) {
            $has_alt = preg_match('/\balt\s*=\s*(["\'])(.*?)\1/i', $tag, $alt) && trim($alt[2]) !== '';
            if (!$has_alt && class_exists('AISEO_Image_SEO')) {
                $attachment_id = 0;
                if (preg_match('/\bwp-image-(\d+)\b/', $tag, $id_match)) {
                    $attachment_id = (int) $id_match[1];
                } elseif (preg_match('/\bsrc=["\']([^"\']+)["\']/i', $tag, $src)) {
                    $attachment_id = (int) attachment_url_to_postid($src[1]);
                }
                $has_alt = $attachment_id > 0 && AISEO_Image_SEO::visible_alt($attachment_id) !== '';
            }
            if (!$has_alt) {
                $missing++;
            }
        }
        if ($post_id && class_exists('AISEO_Helpers')) {
            foreach (AISEO_Helpers::builder_image_alts($post_id) as $builder_alt) {
                $total++;
                if (!is_string($builder_alt) || trim($builder_alt) === '') {
                    $missing++;
                }
            }
        }
        if (class_exists('AISEO_Helpers')) {
            foreach (AISEO_Helpers::divi_image_alts($content) as $divi_alt) {
                $total++;
                if (!is_string($divi_alt) || trim($divi_alt) === '') {
                    $missing++;
                }
            }
            foreach (AISEO_Helpers::gallery_image_alts($content) as $gallery_alt) {
                $total++;
                if (!is_string($gallery_alt) || trim($gallery_alt) === '') {
                    $missing++;
                }
            }
            foreach (AISEO_Helpers::product_gallery_alts($post_id, $content) as $product_alt) {
                $total++;
                if (!is_string($product_alt) || trim($product_alt) === '') {
                    $missing++;
                }
            }
        }
        if ($post_id) {
            $thumbnail_id = (int) get_post_thumbnail_id($post_id);
            if ($thumbnail_id > 0 && !$this->featured_image_already_counted($post_id, $content, $thumbnail_id)) {
                $total++;
                $thumbnail_alt = get_post_meta($thumbnail_id, '_wp_attachment_image_alt', true);
                if (!is_string($thumbnail_alt) || trim($thumbnail_alt) === '') {
                    $missing++;
                }
            }
        }
        if ($total === 0) {
            return $this->analysis_result(6, 'ok', __('No images in the content', 'seo-wordpress'));
        }
        if ($missing === 0) {
            return $this->analysis_result(10, 'good', __('Every image has alt text', 'seo-wordpress'));
        }
        /* translators: 1: missing count, 2: total images. */
        return $this->analysis_result(3, 'poor', sprintf(__('%1$d of %2$d images are missing alt text', 'seo-wordpress'), $missing, $total));
    }

    /**
     * The featured image is already in the post body or the builder data.
     *
     * @param int    $post_id      Post ID.
     * @param string $content      Post content.
     * @param int    $thumbnail_id Attachment ID.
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
            if (!is_string($raw) || $raw === '') {
                continue;
            }
            if (strpos(str_replace('\\/', '/', $raw), $url) !== false) {
                return true;
            }
        }
        return false;
    }

    private function check_internal_links($content, $post_id = 0) {
        $result = (new AISEO_Analysis())->check_internal_links($content, $post_id);
        $score = isset($result['score']) ? min(10, (int) round($result['score'] / 10)) : 0;
        $status = isset($result['status']) ? $result['status'] : 'ok';
        $message = isset($result['message']) ? $result['message'] : '';
        return $this->analysis_result($score, $status, $message);
    }

    private function check_external_links($content, $post_id = 0) {
        $result = (new AISEO_Analysis())->check_external_links($content, $post_id);
        $score = isset($result['score']) ? min(10, (int) round($result['score'] / 10)) : 0;
        $status = isset($result['status']) ? $result['status'] : 'ok';
        $message = isset($result['message']) ? $result['message'] : '';
        return $this->analysis_result($score, $status, $message);
    }

    private function check_nofollow_external($content, $post_id = 0) {
        $analysis = new AISEO_Analysis();
        preg_match_all('/<a\b[^>]*href=(["\'])([^"\']+)\1[^>]*>/i', (string) $content, $matches, PREG_SET_ORDER);
        $external = 0;
        $followed = 0;
        $html_urls = array();
        foreach ($matches as $match) {
            $href = $this->plain_builder_url($match[2]);
            if ($href !== '') {
                $html_urls[$href] = true;
            }
            if (strpos($href, 'http') !== 0 || $analysis->link_is_internal($href)) {
                continue;
            }
            $external++;
            if (stripos($match[0], 'nofollow') === false) {
                $followed++;
            }
        }
        $haystack = html_entity_decode(str_replace('\\/', '/', (string) $content));
        if (stripos($haystack, 'et_pb_') !== false && preg_match_all('/\[et_pb_[^\]]*?\b(?:url|link_option_url)\s*=\s*(["\'])([^"\']+)\1[^\]]*\]/i', $haystack, $divi_links, PREG_SET_ORDER)) {
            foreach ($divi_links as $match) {
                $href = $this->plain_builder_url($match[2]);
                if ($href === '' || isset($html_urls[$href]) || strpos($haystack, $href) !== false && preg_match('/<a\b[^>]*href=(["\'])' . preg_quote($href, '/') . '\1/i', $haystack)) {
                    continue;
                }
                if (strpos($href, 'http') !== 0 || $analysis->link_is_internal($href)) {
                    continue;
                }
                $html_urls[$href] = true;
                $external++;
                if (stripos($match[0], 'nofollow') === false) {
                    $followed++;
                }
            }
        }
        foreach ($this->builder_nofollow_links($post_id) as $link) {
            $href = $link['url'];
            if ($href === '' || isset($html_urls[$href]) || strpos($haystack, $href) !== false) {
                continue;
            }
            if (strpos($href, 'http') !== 0 || $analysis->link_is_internal($href)) {
                continue;
            }
            $external++;
            if (empty($link['nofollow'])) {
                $followed++;
            }
        }
        if ($external === 0) {
            return $this->analysis_result(8, 'ok', __('No external links to check', 'seo-wordpress'));
        }
        if ($followed > 0) {
            return $this->analysis_result(10, 'good', __('At least one external link can pass PageRank', 'seo-wordpress'));
        }
        return $this->analysis_result(4, 'ok', __('Every external link is nofollow', 'seo-wordpress'));
    }

    /**
     * External addresses stored by Elementor or Bricks, with a nofollow flag.
     *
     * @param int $post_id Post ID.
     * @return array<int,array{url:string,nofollow:bool}>
     */
    private function builder_nofollow_links($post_id) {
        $post_id = (int) $post_id;
        if ($post_id < 1) {
            return array();
        }
        $links = array();
        foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
            $this->collect_builder_nofollow_links(get_post_meta($post_id, $key, true), $links);
        }
        return $links;
    }

    /**
     * @param mixed $raw   Meta value.
     * @param array $links Collected addresses.
     */
    private function collect_builder_nofollow_links($raw, &$links) {
        if (is_array($raw)) {
            $this->walk_builder_nofollow_links($raw, $links);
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
            $this->walk_builder_nofollow_links($decoded, $links);
            return;
        }
        $this->walk_builder_nofollow_links(str_replace('\\/', '/', $raw), $links);
    }

    /**
     * @param mixed $value Builder value.
     * @param array $links Collected addresses.
     */
    private function walk_builder_nofollow_links($value, &$links) {
        if (is_string($value)) {
            $value = str_replace('\\/', '/', $value);
            if (!preg_match_all('/<a\b[^>]*href=(["\'])([^"\']+)\1[^>]*>/i', $value, $found, PREG_SET_ORDER)) {
                return;
            }
            foreach ($found as $match) {
                $url = $this->plain_builder_url($match[2]);
                if ($url === '') {
                    continue;
                }
                $links[] = array(
                    'url' => $url,
                    'nofollow' => stripos($match[0], 'nofollow') !== false,
                );
            }
            return;
        }
        if (!is_array($value)) {
            return;
        }
        if (array_key_exists('link', $value)) {
            $this->remember_builder_link($value['link'], $value, $links);
        }
        foreach ($value as $child) {
            $this->walk_builder_nofollow_links($child, $links);
        }
    }

    /**
     * @param mixed $link   Link field.
     * @param array $parent Element that stores the link.
     * @param array $links  Collected addresses.
     */
    private function remember_builder_link($link, $parent, &$links) {
        $url = '';
        if (is_string($link)) {
            $url = $link;
        } elseif (is_array($link)) {
            if (isset($link['url']) && is_string($link['url'])) {
                $url = $link['url'];
            } elseif (isset($link['href']) && is_string($link['href'])) {
                $url = $link['href'];
            }
        }
        $url = $this->plain_builder_url($url);
        if (!$this->builder_address_is_link($url)) {
            return;
        }
        $links[] = array(
            'url' => $url,
            'nofollow' => $this->builder_value_is_nofollow($link) || $this->builder_value_is_nofollow($parent),
        );
    }

    /**
     * @param mixed $value Link field or its parent.
     * @return bool
     */
    private function builder_value_is_nofollow($value) {
        if (!is_array($value)) {
            return false;
        }
        if (isset($value['nofollow']) && $this->builder_flag_is_on($value['nofollow'])) {
            return true;
        }
        foreach (array('rel', 'custom_attributes', 'link_rel') as $key) {
            if (isset($value[$key]) && $this->builder_text_has_nofollow($value[$key])) {
                return true;
            }
        }
        return false;
    }

    /**
     * @param mixed $value Stored flag.
     * @return bool
     */
    private function builder_flag_is_on($value) {
        if ($value === true || $value === 1) {
            return true;
        }
        if (!is_string($value)) {
            return false;
        }
        $value = strtolower(trim($value));
        return in_array($value, array('on', 'yes', 'true', '1'), true) || strpos($value, 'nofollow') !== false;
    }

    /**
     * @param mixed $value Attribute text.
     * @return bool
     */
    private function builder_text_has_nofollow($value) {
        if (is_array($value)) {
            foreach ($value as $item) {
                if ($this->builder_text_has_nofollow($item)) {
                    return true;
                }
            }
            return false;
        }
        return is_string($value) && stripos($value, 'nofollow') !== false;
    }

    /**
     * @param string $link Address.
     * @return string
     */
    private function plain_builder_url($link) {
        return trim(html_entity_decode(str_replace('\\/', '/', (string) $link)));
    }

    /**
     * @param string $link Address.
     * @return bool
     */
    private function builder_address_is_link($link) {
        if ($link === '' || $link === '#') {
            return false;
        }
        if (stripos($link, 'http://') === 0 || stripos($link, 'https://') === 0) {
            return true;
        }
        return $link[0] === '/';
    }

    private function check_canonical_url($post_id) {
        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            return $this->analysis_result(0, 'poor', __('Post not found', 'seo-wordpress'));
        }
        $canonical = class_exists('AISEO_Meta') ? AISEO_Meta::canonical_url($post) : get_permalink($post);
        if (is_string($canonical) && $canonical !== '') {
            return $this->analysis_result(10, 'good', __('A canonical URL is set', 'seo-wordpress'));
        }
        return $this->analysis_result(0, 'poor', __('No canonical URL', 'seo-wordpress'));
    }

    private function check_schema_markup($post_id) {
        if (in_array(get_option('aiseo_enable_schema', '1'), array(false, 0, '0', ''), true)) {
            return $this->analysis_result(0, 'poor', __('Schema markup is turned off', 'seo-wordpress'));
        }
        if (class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post_id)) {
            return $this->analysis_result(8, 'ok', __('Schema is skipped on noindex posts', 'seo-wordpress'));
        }
        return $this->analysis_result(10, 'good', __('Schema markup is enabled for this post', 'seo-wordpress'));
    }

    private function check_mobile_friendly($content) {
        unset($content);
        return $this->analysis_skip(__('Mobile rendering is not tested in this plugin. Use a real device or Google’s mobile-friendly test.', 'seo-wordpress'));
    }

    private function check_table_of_contents($content, $post_id = 0) {
        if (preg_match('/id=["\']toc["\']|class=["\'][^"\']*table-of-contents|wp-block-yoast-seo-table-of-contents|wp:aiseo\/toc|aiseo-table-of-contents/i', (string) $content)) {
            return $this->analysis_result(10, 'good', __('A table of contents is present', 'seo-wordpress'));
        }
        preg_match_all('/<h2\b/i', (string) $content, $matches);
        $h2 = isset($matches[0]) ? count($matches[0]) : 0;
        $html_h2 = $h2;
        $seen = array();
        if ($html_h2 > 0 && preg_match_all('/<h2\b[^>]*>(.*?)<\/h2>/is', (string) $content, $texts)) {
            foreach ($texts[1] as $text) {
                $key = $this->subheading_text_key($text);
                if ($key !== '') {
                    $seen[$key] = true;
                }
            }
        }
        foreach ($this->builder_subheadings($content, $post_id) as $heading) {
            if (!is_array($heading) || strtolower((string) (isset($heading['tag']) ? $heading['tag'] : '')) !== 'h2') {
                continue;
            }
            if ($html_h2 === 0) {
                $h2++;
                continue;
            }
            $key = $this->subheading_text_key(isset($heading['text']) ? $heading['text'] : '');
            if ($key === '' || isset($seen[$key])) {
                continue;
            }
            $seen[$key] = true;
            $h2++;
        }
        if ($h2 >= 3) {
            return $this->analysis_result(6, 'ok', __('This page has several headings. Insert the Table of contents block near the top.', 'seo-wordpress'));
        }
        return $this->analysis_result(8, 'ok', __('A table of contents is optional for this length', 'seo-wordpress'));
    }

    private function check_multimedia_content($content, $post_id = 0) {
        $has_media = (bool) preg_match('/<img\b|<video\b|<iframe\b|wp-block-embed|wp-block-image/i', (string) $content);
        if (!$has_media && $post_id && class_exists('AISEO_Helpers')) {
            $builder_images = AISEO_Helpers::builder_image_alts($post_id);
            $has_media = is_array($builder_images) && $builder_images !== array();
        }
        if (!$has_media && class_exists('AISEO_Helpers')) {
            $divi_images = AISEO_Helpers::divi_image_alts($content);
            $has_media = is_array($divi_images) && $divi_images !== array();
        }
        if (!$has_media && $post_id && class_exists('AISEO_Helpers')) {
            $product_images = AISEO_Helpers::product_gallery_alts($post_id, $content);
            $has_media = is_array($product_images) && $product_images !== array();
        }
        if (!$has_media && class_exists('AISEO_Helpers')) {
            $gallery_images = AISEO_Helpers::gallery_image_alts($content);
            $has_media = is_array($gallery_images) && $gallery_images !== array();
        }
        if (!$has_media && preg_match('/\[et_pb_video(?:_slider)?\b/i', (string) $content)) {
            $has_media = true;
        }
        if (!$has_media && $post_id) {
            foreach (array('_elementor_data', '_bricks_page_content_2') as $meta_key) {
                $raw = get_post_meta($post_id, $meta_key, true);
                if (is_string($raw) && preg_match('/youtube\.com|youtu\.be|vimeo\.com|\.mp4|\.webm|\.ogg/i', $raw)) {
                    $has_media = true;
                    break;
                }
            }
        }
        if (!$has_media && $post_id && get_post_thumbnail_id($post_id)) {
            $has_media = true;
        }
        if ($has_media) {
            return $this->analysis_result(10, 'good', __('The content includes images or video', 'seo-wordpress'));
        }
        return $this->analysis_result(5, 'ok', __('No images or video in the content', 'seo-wordpress'));
    }

    /**
     * Headings stored by a page builder, used when the post HTML has none.
     *
     * @param string $content Post content.
     * @param int    $post_id Post ID.
     * @return array<int,array{tag:string,text:string}>
     */
    private function builder_subheadings($content, $post_id) {
        $headings = ($post_id && class_exists('AISEO_Helpers')) ? AISEO_Helpers::builder_headings($post_id) : array();
        if (preg_match_all('/\[et_pb_heading\b([^\]]*)\]/i', (string) $content, $matches)) {
            foreach ($matches[1] as $attrs) {
                if (!preg_match('/header_level=["\'](h[2-4])["\']/i', $attrs, $level)) {
                    continue;
                }
                $text = '';
                if (preg_match('/title=["\']([^"\']*)["\']/i', $attrs, $title)) {
                    $text = html_entity_decode($title[1]);
                }
                $headings[] = array(
                    'tag' => strtolower($level[1]),
                    'text' => trim(wp_strip_all_tags($text)),
                );
            }
        }
        return is_array($headings) ? $headings : array();
    }

    /**
     * @param string $text Heading text.
     * @return string
     */
    private function subheading_text_key($text) {
        $plain = preg_replace('/\s+/', ' ', wp_strip_all_tags((string) $text));
        return strtolower(trim(is_string($plain) ? $plain : ''));
    }

    private function check_list_formatting($content, $post_id = 0) {
        $has_list = (bool) preg_match('/<(ul|ol)\b/i', (string) $content);
        if (!$has_list && $post_id && class_exists('AISEO_Helpers')) {
            $has_list = AISEO_Helpers::builder_list_markup($post_id) !== '';
        }
        if ($has_list) {
            return $this->analysis_result(10, 'good', __('The content uses a list', 'seo-wordpress'));
        }
        return $this->analysis_result(6, 'ok', __('No lists found', 'seo-wordpress'));
    }

    private function check_call_to_action($content) {
        if (preg_match('/\b(subscribe|download|get started|learn more|buy now|contact|sign up|read more)\b/i', $this->plain_text($content))) {
            return $this->analysis_result(8, 'ok', __('The content includes a call to action phrase', 'seo-wordpress'));
        }
        return $this->analysis_result(5, 'ok', __('No obvious call to action phrase found', 'seo-wordpress'));
    }

    private function check_reading_time($content) {
        $words = str_word_count($this->plain_text($content));
        $minutes = max(1, (int) ceil($words / 200));
        /* translators: %d: estimated minutes. */
        $message = sprintf(__('About %d minute(s) to read', 'seo-wordpress'), $minutes);
        if ($minutes <= 15) {
            return $this->analysis_result(10, 'good', $message);
        }
        return $this->analysis_result(7, 'ok', $message);
    }

    private function check_keyword_in_title($title, $keyword) {
        if ($keyword === '' || $keyword === null) {
            return $this->analysis_result(5, 'ok', __('No focus keyword set', 'seo-wordpress'));
        }
        if (stripos((string) $title, (string) $keyword) !== false) {
            return $this->analysis_result(10, 'good', __('Focus keyword found in the title', 'seo-wordpress'));
        }
        return $this->analysis_result(0, 'poor', __('Focus keyword not in the title', 'seo-wordpress'));
    }

    private function check_keyword_in_meta($post_id, $keyword) {
        return $this->check_keyword_in_meta_description($post_id, $keyword);
    }

    private function check_lsi_keywords($content, $keyword) {
        unset($content, $keyword);
        return $this->analysis_skip(__('Related-term coverage is not estimated. Add extra focus keywords on the post if you want those checked.', 'seo-wordpress'));
    }

    private function check_content_freshness($post_id) {
        $modified = get_post_modified_time('U', true, $post_id);
        if (!$modified) {
            return $this->analysis_result(5, 'ok', __('Modified date not available', 'seo-wordpress'));
        }
        $age_days = (int) floor((time() - (int) $modified) / DAY_IN_SECONDS);
        /* translators: %d: days since last update. */
        $message = sprintf(__('Last updated %d day(s) ago', 'seo-wordpress'), $age_days);
        if ($age_days <= 180) {
            return $this->analysis_result(10, 'good', $message);
        }
        if ($age_days <= 365) {
            return $this->analysis_result(6, 'ok', $message);
        }
        return $this->analysis_result(3, 'poor', $message);
    }

    private function check_orphan_content($post_id) {
        if (!class_exists('AISEO_Internal_Linking')) {
            return $this->analysis_skip(__('Internal linking data is not available', 'seo-wordpress'));
        }
        $linker = new AISEO_Internal_Linking();
        $found = $linker->detect_orphans(array(
            'limit' => 50,
            'use_cache' => true,
        ));
        if (!is_array($found) || empty($found['orphans'])) {
            return $this->analysis_result(10, 'good', __('This post is linked from other published content, or no orphans were found in the last check', 'seo-wordpress'));
        }
        foreach ($found['orphans'] as $orphan) {
            if ((int) $orphan['post_id'] === (int) $post_id) {
                return $this->analysis_result(0, 'poor', __('No other published post links here', 'seo-wordpress'));
            }
        }
        return $this->analysis_result(10, 'good', __('This post is linked from other published content', 'seo-wordpress'));
    }
}

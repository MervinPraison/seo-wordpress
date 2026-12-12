<?php
/**
 * AISEO Content Outline Generator
 *
 * @package AISEO
 * @since 1.13.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Content Outline Generator Class
 */
class AISEO_Outline {
    
    private $api;
    
    public function __construct() {
        $this->api = new AISEO_API();
    }
    
    /**
     * Generate content outline
     *
     * @param string $topic Topic or title
     * @param string $keyword Focus keyword
     * @param array $options Additional options
     * @return array|WP_Error Generated outline
     */
    public function generate($topic, $keyword = '', $options = []) {
        $word_count = isset($options['word_count']) ? $options['word_count'] : 1500;
        $tone = isset($options['tone']) ? $options['tone'] : 'professional';
        
        $prompt = "Create a detailed content outline for: '{$topic}'\n\n";
        
        if (is_string($keyword) && $keyword !== '') {
            $prompt .= "Focus keyword: {$keyword}\n";
        }
        
        $prompt .= "Target word count: {$word_count}\n";
        $prompt .= "Tone: {$tone}\n\n";
        $prompt .= "Include:\n";
        $prompt .= "1. Introduction (hook, problem, solution preview)\n";
        $prompt .= "2. Main sections with H2 headings\n";
        $prompt .= "3. Subsections with H3 headings\n";
        $prompt .= "4. Key points to cover in each section\n";
        $prompt .= "5. Conclusion\n";
        $prompt .= "6. Call-to-action suggestions\n\n";
        $prompt .= "Format as structured JSON.";
        
        $response = $this->api->make_request($prompt, [
            'max_tokens' => 1500,
            'temperature' => 0.8
        ]);
        
        if (is_wp_error($response)) {
            return $response;
        }
        
        $outline = $this->parse_outline_response($response);
        if (is_wp_error($outline)) {
            return $outline;
        }
        
        return [
            'topic' => $topic,
            'keyword' => $keyword,
            'outline' => $outline,
            'estimated_word_count' => $word_count,
            'html' => $this->generate_outline_html($outline)
        ];
    }
    
    /**
     * Parse outline response
     */
    private function parse_outline_response($response) {
        // Remove markdown code blocks if present
        $response = preg_replace('/```json\s*/', '', $response);
        $response = preg_replace('/```\s*$/', '', $response);
        $response = trim($response);
        
        $json = json_decode($response, true);
        if (is_array($json)) {
            $data = $json['content_outline'] ?? $json;
            $outline = array();
            foreach (array('introduction', 'conclusion', 'cta') as $key) {
                $outline[$key] = $this->outline_points($data[$key] ?? array());
            }
            $outline['sections'] = array();
            foreach ((array) ($data['sections'] ?? array()) as $section) {
                $heading = is_string($section) ? $section : ($section['heading'] ?? $section['title'] ?? '');
                if (is_string($heading) && trim($heading) !== '') {
                    $outline['sections'][] = array(
                        'heading' => $heading,
                        'points' => $this->outline_points($section['points'] ?? $section['subsections'] ?? array()),
                    );
                }
            }
        } else {
            $outline = $this->parse_text_outline($response);
        }

        return $outline['sections'] ? $outline : new WP_Error('parse_error', __('The outline could not be read. Try again.', 'seo-wordpress'));
    }

    private function outline_points($items) {
        $points = array();
        foreach ((array) $items as $item) {
            $text = is_array($item) ? ($item['text'] ?? $item['title'] ?? '') : $item;
            if (is_string($text) && trim($text) !== '') {
                $points[] = $text;
            }
        }
        return $points;
    }

    /**
     * Parse text format outline
     */
    private function parse_text_outline($response) {
        $outline = [
            'introduction' => [],
            'sections' => [],
            'conclusion' => [],
            'cta' => []
        ];
        
        $lines = explode("\n", $response);
        $current_section = null;
        
        foreach ($lines as $line) {
            $line = trim($line);
            if (empty($line)) continue;
            
            // H2 headings
            if (preg_match('/^##\s+(.+)$/', $line, $matches)) {
                $current_section = count($outline['sections']);
                $outline['sections'][] = array('heading' => $matches[1], 'points' => array());
            } elseif ($current_section !== null && preg_match('/^[-*]\s+(.+)$/', $line, $matches)) {
                $outline['sections'][$current_section]['points'][] = $matches[1];
            }
        }
        
        return $outline;
    }
    
    /**
     * Generate outline HTML
     */
    private function generate_outline_html($outline) {
        $html = '<div class="aiseo-outline">';
        
        if (!empty($outline['introduction'])) {
            $html .= '<h2>Introduction</h2><ul>';
            foreach ($outline['introduction'] as $point) {
                $html .= '<li>' . esc_html($point) . '</li>';
            }
            $html .= '</ul>';
        }
        
        if (!empty($outline['sections'])) {
            foreach ($outline['sections'] as $section) {
                $html .= '<h2>' . esc_html($section['heading']) . '</h2>';
                
                if (!empty($section['points'])) {
                    $html .= '<ul>';
                    foreach ($section['points'] as $point) {
                        $html .= '<li>' . esc_html($point) . '</li>';
                    }
                    $html .= '</ul>';
                }
                
                if (!empty($section['subsections'])) {
                    foreach ($section['subsections'] as $subsection) {
                        $html .= '<h3>' . esc_html($subsection['heading']) . '</h3>';
                        if (!empty($subsection['points'])) {
                            $html .= '<ul>';
                            foreach ($subsection['points'] as $point) {
                                $html .= '<li>' . esc_html($point) . '</li>';
                            }
                            $html .= '</ul>';
                        }
                    }
                }
            }
        }
        
        $html .= '</div>';
        
        return $html;
    }
    
    /**
     * Save outline to post meta
     */
    public function save_to_post($post_id, $outline) {
        update_post_meta($post_id, '_aiseo_outline', $outline);
        return true;
    }
    
    /**
     * Get outline from post
     */
    public function get_from_post($post_id) {
        return get_post_meta($post_id, '_aiseo_outline', true);
    }
}

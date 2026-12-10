<?php
/**
 * AISEO Smart Content Rewriter
 *
 * @package AISEO
 * @since 1.14.0
 */

if (!defined('ABSPATH')) {
    exit;
}

/**
 * Smart Content Rewriter Class
 */
class AISEO_Rewriter {

    /**
     * AI API client.
     *
     * @var AISEO_API
     */
    private $api;

    /**
     * Constructor.
     */
    public function __construct() {
        $this->api = new AISEO_API();
    }

    /**
     * Rewrite content.
     *
     * Accepts either an options array or a legacy string mode for backwards compatibility.
     *
     * @param string       $content Original content (may include inline HTML tags).
     * @param array|string $options Rewrite options or mode slug.
     * @return array|WP_Error Rewritten content payload.
     */
    public function rewrite($content, $options = array()) {
        if (is_string($options)) {
            $options = array('mode' => $options);
        } elseif (!is_array($options)) {
            $options = array();
        }

        $mode = isset($options['mode']) ? sanitize_key((string) $options['mode']) : 'improve';
        $tone = isset($options['tone']) ? sanitize_key((string) $options['tone']) : 'professional';
        $keyword = isset($options['keyword']) ? sanitize_text_field((string) $options['keyword']) : '';

        $prompts = array(
            'improve' => 'Improve the following content while maintaining its core message. Make it more engaging, clear, and SEO-friendly.',
            'grammar' => 'Fix grammar, spelling, and punctuation errors in the following content while preserving the original meaning, voice, and structure.',
            'clarity' => 'Rewrite the following content to improve clarity, flow, and readability while preserving its exact meaning.',
            'concise' => 'Make the following content more concise and tight while keeping every important point intact.',
            'simplify' => "Rewrite the following content in simpler language that's easier to understand.",
            'expand' => 'Expand the following content with more details, examples, and explanations.',
            'shorten' => 'Condense the following content while keeping the key points.',
            'professional' => 'Rewrite the following content in a more professional tone.',
            'casual' => 'Rewrite the following content in a more casual, conversational tone.',
        );

        $prompt = isset($prompts[$mode]) ? $prompts[$mode] : $prompts['improve'];

        if (!empty($keyword)) {
            $prompt .= ' Naturally incorporate the focus keyword: ' . $keyword . '.';
        }

        $prompt .= ' Preserve existing inline HTML tags such as <strong>, <em>, <a>, and <code> where appropriate. Return ONLY the rewritten text with no preamble, quotes, or markdown code fences.';

        // Preserve inline HTML rather than running wp_trim_words() which strips all tags.
        $safe_input = wp_kses_post((string) $content);
        if (function_exists('mb_strlen') && mb_strlen($safe_input, 'UTF-8') > 8000) {
            $safe_input = mb_substr($safe_input, 0, 8000, 'UTF-8');
        } elseif (strlen($safe_input) > 8000) {
            $safe_input = substr($safe_input, 0, 8000);
        }

        $prompt .= "\n\nOriginal content:\n" . $safe_input;

        $response = $this->api->make_request($prompt, array(
            'max_tokens' => 2000,
            'temperature' => 0.7,
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        $rewritten = wp_kses_post(trim((string) $response));

        return array(
            'original' => $safe_input,
            'rewritten' => $rewritten,
            'mode' => $mode,
            'tone' => $tone,
            'improvements' => $this->analyze_improvements($safe_input, $rewritten),
        );
    }

    /**
     * Analyze improvements.
     *
     * @param string $original  Original content.
     * @param string $rewritten Rewritten content.
     * @return array
     */
    private function analyze_improvements($original, $rewritten) {
        $original_words = str_word_count(wp_strip_all_tags($original));
        $rewritten_words = str_word_count(wp_strip_all_tags($rewritten));

        return array(
            'word_count_change' => $rewritten_words - $original_words,
            'word_count_percentage' => $original_words > 0 ? round((($rewritten_words - $original_words) / $original_words) * 100, 1) : 0,
            'original_words' => $original_words,
            'rewritten_words' => $rewritten_words,
        );
    }

    /**
     * Rewrite paragraph.
     *
     * @param string $paragraph Paragraph text/HTML.
     * @param array  $options   Options.
     * @return string|WP_Error
     */
    public function rewrite_paragraph($paragraph, $options = array()) {
        $mode = is_array($options) && isset($options['mode']) ? sanitize_key((string) $options['mode']) : 'improve';
        $safe_input = wp_kses_post((string) $paragraph);

        $prompt = "Rewrite this paragraph to {$mode} it. Preserve inline HTML tags (<strong>, <em>, <a>, <code>) and return only the rewritten paragraph:\n\n{$safe_input}";

        $response = $this->api->make_request($prompt, array(
            'max_tokens' => 500,
            'temperature' => 0.7,
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        return wp_kses_post(trim((string) $response));
    }

    /**
     * Rewrite sentence.
     *
     * @param string $sentence Sentence text/HTML.
     * @param array  $options  Options.
     * @return string|WP_Error
     */
    public function rewrite_sentence($sentence, $options = array()) {
        $mode = is_array($options) && isset($options['mode']) ? sanitize_key((string) $options['mode']) : 'improve';
        $safe_input = wp_kses_post((string) $sentence);

        $prompt = "Rewrite this sentence to {$mode} it. Preserve inline HTML tags (<strong>, <em>, <a>, <code>) and return only the rewritten sentence:\n\n{$safe_input}";

        $response = $this->api->make_request($prompt, array(
            'max_tokens' => 200,
            'temperature' => 0.7,
        ));

        if (is_wp_error($response)) {
            return $response;
        }

        return wp_kses_post(trim((string) $response));
    }
}

<?php
/**
 * Gutenberg blocks: FAQ (schema-backed), table of contents, and related editor assets.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Blocks {

    /**
     * Heading anchors already assigned on this request.
     *
     * @var string[]
     */
    private $heading_ids = array();

    /**
     * Register blocks.
     */
    public function init() {
        add_action('init', array($this, 'register_blocks'));
        add_action('enqueue_block_editor_assets', array($this, 'enqueue_editor'));
        add_filter('render_block', array($this, 'add_heading_anchors'), 10, 2);
        add_filter('the_content', array($this, 'anchor_content_headings'), 12);
    }

    /**
     * FAQ block used for FAQPage schema, like Yoast and Rank Math FAQ blocks.
     */
    public function register_blocks() {
        if (!function_exists('register_block_type')) {
            return;
        }
        register_block_type('aiseo/faq', array(
            'api_version' => 2,
            'title' => __('AISEO FAQ', 'seo-wordpress'),
            'description' => __('Questions and answers that Praison AI SEO can mark up as FAQ schema.', 'seo-wordpress'),
            'category' => 'widgets',
            'icon' => 'editor-help',
            'attributes' => array(
                'questions' => array(
                    'type' => 'array',
                    'default' => array(),
                ),
            ),
            'render_callback' => array($this, 'render_faq'),
        ));
        register_block_type('aiseo/toc', array(
            'api_version' => 2,
            'title' => __('Table of contents', 'seo-wordpress'),
            'description' => __('Lists the headings on this page. Insert it where a long article needs a table of contents.', 'seo-wordpress'),
            'category' => 'widgets',
            'icon' => 'editor-ul',
            'attributes' => array(
                'title' => array(
                    'type' => 'string',
                    'default' => '',
                ),
            ),
            'render_callback' => array($this, 'render_toc'),
        ));
    }

    /**
     * Editor script for the FAQ block.
     */
    public function enqueue_editor() {
        wp_enqueue_script(
            'aiseo-faq-block',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-faq-block.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-i18n'),
            AISEO_VERSION,
            true
        );
        wp_localize_script('aiseo-faq-block', 'aiseoFaqBlock', array(
            'i18n' => array(
                'title' => __('AISEO FAQ', 'seo-wordpress'),
                'description' => __('Questions and answers for FAQ schema.', 'seo-wordpress'),
                'question' => __('Question', 'seo-wordpress'),
                'answer' => __('Answer', 'seo-wordpress'),
                'add' => __('Add question', 'seo-wordpress'),
                'remove' => __('Remove', 'seo-wordpress'),
                'empty' => __('Add a question to show an FAQ on this page.', 'seo-wordpress'),
            ),
        ));
        wp_enqueue_script(
            'aiseo-toc-block',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-toc-block.js',
            array('wp-blocks', 'wp-element', 'wp-block-editor', 'wp-components', 'wp-data', 'wp-i18n'),
            AISEO_VERSION,
            true
        );
        wp_localize_script('aiseo-toc-block', 'aiseoTocBlock', array(
            'i18n' => array(
                'title' => __('Table of contents', 'seo-wordpress'),
                'description' => __('Lists the headings on this page.', 'seo-wordpress'),
                'heading' => __('Heading', 'seo-wordpress'),
                'empty' => __('Add a heading to this page. Heading blocks and Divi heading modules are listed. An Elementor or Bricks heading is listed when that heading already has an HTML id.', 'seo-wordpress'),
                'help' => __('The list uses Heading blocks and Divi heading modules. An Elementor or Bricks heading is listed when that heading already has an HTML id. Analysis can recognise this table of contents.', 'seo-wordpress'),
            ),
            'builderHeadings' => $this->editor_toc_builder_headings(),
        ));
    }

    /**
     * Saved Elementor and Bricks headings for the editor preview.
     * Same headings the front end lists: text, and only when an HTML id is already set.
     *
     * @return array<int,array{level:int,text:string,id:string}>
     */
    private function editor_toc_builder_headings() {
        $post = get_post();
        if (!$post instanceof WP_Post) {
            return array();
        }
        $items = array();
        foreach ($this->builder_toc_headings($post->ID) as $heading) {
            if (!is_array($heading) || !isset($heading['id']) || !is_string($heading['id']) || trim($heading['id']) === '') {
                continue;
            }
            $text = isset($heading['text']) ? $heading['text'] : '';
            if (!is_string($text) || $text === '') {
                continue;
            }
            $items[] = array(
                'level' => isset($heading['level']) ? (int) $heading['level'] : 2,
                'text' => $text,
                'id' => trim($heading['id']),
            );
        }
        return $items;
    }

    /**
     * @param array $attributes Block attributes.
     * @return string
     */
    public function render_faq($attributes) {
        $questions = isset($attributes['questions']) && is_array($attributes['questions']) ? $attributes['questions'] : array();
        $items = array();
        foreach ($questions as $item) {
            if (!is_array($item)) {
                continue;
            }
            $question = isset($item['question']) ? sanitize_text_field($item['question']) : '';
            $answer = isset($item['answer']) ? wp_kses_post($item['answer']) : '';
            if ($question === '' || $answer === '') {
                continue;
            }
            $items[] = array(
                'question' => $question,
                'answer' => $answer,
            );
        }
        if (!$items) {
            return '';
        }
        $html = '<div class="aiseo-faq">';
        foreach ($items as $item) {
            $html .= '<div class="aiseo-faq-item">';
            $html .= '<h3 class="aiseo-faq-question">' . esc_html($item['question']) . '</h3>';
            $html .= '<div class="aiseo-faq-answer">' . wp_kses_post(wpautop($item['answer'])) . '</div>';
            $html .= '</div>';
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * Front-end table of contents from the headings in this post.
     *
     * @param array $attributes Block attributes.
     * @return string
     */
    public function render_toc($attributes) {
        $post = get_post();
        if (!$post instanceof WP_Post) {
            return '';
        }
        $headings = $this->merge_toc_headings($this->extract_headings($post->post_content), $this->builder_toc_headings($post->ID));
        if (!$headings) {
            return '';
        }
        $title = isset($attributes['title']) ? sanitize_text_field($attributes['title']) : '';
        if ($title === '') {
            $title = __('Table of contents', 'seo-wordpress');
        }
        $html = '<nav id="toc" class="aiseo-table-of-contents" aria-label="' . esc_attr($title) . '">';
        $html .= '<p class="aiseo-toc-title">' . esc_html($title) . '</p><ol>';
        foreach ($headings as $heading) {
            $html .= '<li class="aiseo-toc-level-' . (int) $heading['level'] . '">';
            $html .= '<a href="#' . esc_attr($heading['id']) . '">' . esc_html($heading['text']) . '</a>';
            $html .= '</li>';
        }
        $html .= '</ol></nav>';
        return $html;
    }

    /**
     * Give heading blocks the same anchors the table of contents links to.
     *
     * @param string $html  Rendered block.
     * @param array  $block Block data.
     * @return string
     */
    public function add_heading_anchors($html, $block) {
        if (!is_array($block) || empty($block['blockName']) || $block['blockName'] !== 'core/heading') {
            return $html;
        }
        $post = get_post();
        if (!$post instanceof WP_Post || !has_block('aiseo/toc', $post)) {
            return $html;
        }
        if (preg_match('/\sid=/', $html)) {
            return $html;
        }
        $text = trim(wp_strip_all_tags($html));
        $id = $this->unique_heading_id($text);
        if ($id === '') {
            return $html;
        }
        $anchored = preg_replace('/<h([1-6])\b/', '<h$1 id="' . esc_attr($id) . '"', $html, 1);
        return is_string($anchored) ? $anchored : $html;
    }

    /**
     * One entry per heading. A builder heading keeps its existing HTML id.
     *
     * @param array $html    Headings from the post HTML.
     * @param array $builder Headings from Elementor or Bricks.
     * @return array<int,array{level:int,text:string,id:string}>
     */
    private function merge_toc_headings($html, $builder) {
        $used = array();
        $merged = array();
        foreach ($html as $heading) {
            if (!is_array($heading)) {
                continue;
            }
            $key = strtolower(trim(wp_strip_all_tags(isset($heading['text']) ? (string) $heading['text'] : '')));
            if ($key !== '') {
                foreach ($builder as $index => $builder_heading) {
                    if (isset($used[$index]) || !is_array($builder_heading)) {
                        continue;
                    }
                    $builder_key = strtolower(trim(wp_strip_all_tags(isset($builder_heading['text']) ? (string) $builder_heading['text'] : '')));
                    if ($builder_key !== $key) {
                        continue;
                    }
                    if (!empty($builder_heading['id']) && is_string($builder_heading['id'])) {
                        $heading['id'] = $builder_heading['id'];
                    }
                    $used[$index] = true;
                    break;
                }
            }
            $merged[] = $heading;
        }
        foreach ($builder as $index => $builder_heading) {
            if (!isset($used[$index]) && is_array($builder_heading)) {
                $merged[] = $builder_heading;
            }
        }
        return $merged;
    }

    /**
     * @param string $content Post content.
     * @return array<int,array{level:int,text:string,id:string}>
     */
    private function extract_headings($content) {
        $headings = array();
        $seen = array();
        if (!is_string($content) || $content === '') {
            return $headings;
        }
        if (preg_match_all('/<h([2-3])\b[^>]*>(.*?)<\/h\1>|\[et_pb_heading\b([^\]]*)\]/is', $content, $matches, PREG_SET_ORDER)) {
            foreach ($matches as $match) {
                if (!empty($match[1])) {
                    $text = trim(wp_strip_all_tags($match[2]));
                    $level = (int) $match[1];
                } else {
                    $attrs = isset($match[3]) ? $match[3] : '';
                    $level = 2;
                    if (preg_match('/\bheader_level=["\']h([1-6])["\']/i', $attrs, $level_match)) {
                        $level = (int) $level_match[1];
                        if (!in_array($level, array(2, 3), true)) {
                            continue;
                        }
                    }
                    if (!preg_match('/\btitle=["\']([^"\']+)["\']/i', $attrs, $title)) {
                        continue;
                    }
                    $text = trim(html_entity_decode($title[1]));
                }
                $id = $this->unique_heading_id($text, $seen);
                if ($id === '') {
                    continue;
                }
                $headings[] = array(
                    'level' => $level,
                    'text' => $text,
                    'id' => $id,
                );
            }
        }
        return $headings;
    }

    /**
     * Elementor and Bricks headings that already have an HTML id.
     *
     * @param int $post_id Post ID.
     * @return array<int,array{level:int,text:string,id:string}>
     */
    private function builder_toc_headings($post_id) {
        $headings = array();
        foreach (array('_elementor_data', '_bricks_page_content_2') as $key) {
            $raw = get_post_meta((int) $post_id, $key, true);
            $decoded = is_array($raw) ? $raw : (is_string($raw) ? json_decode($raw, true) : null);
            if (!is_array($decoded) && is_string($raw)) {
                $decoded = json_decode(str_replace('\\/', '/', $raw), true);
            }
            if (is_array($decoded)) {
                $this->collect_builder_toc_headings($decoded, $headings);
            }
        }
        return $headings;
    }

    /**
     * @param mixed $value    Builder JSON.
     * @param array $headings Collected headings.
     */
    private function collect_builder_toc_headings($value, &$headings) {
        if (!is_array($value)) {
            return;
        }
        $widget = (isset($value['widgetType']) && is_string($value['widgetType'])) ? $value['widgetType'] : '';
        $name = (isset($value['name']) && is_string($value['name'])) ? $value['name'] : '';
        $settings = (isset($value['settings']) && is_array($value['settings'])) ? $value['settings'] : array();
        if ($widget === 'heading' || ($widget === '' && $name === 'heading')) {
            $heading = $this->builder_toc_heading($widget === 'heading' ? 'elementor' : 'bricks', $settings);
            if ($heading) {
                $headings[] = $heading;
            }
        }
        foreach ($value as $child) {
            if (is_array($child)) {
                $this->collect_builder_toc_headings($child, $headings);
            }
        }
    }

    /**
     * @param string $builder  elementor or bricks.
     * @param array  $settings Widget settings.
     * @return array{level:int,text:string,id:string}|null
     */
    private function builder_toc_heading($builder, $settings) {
        if ($builder === 'elementor') {
            $id = isset($settings['_element_id']) ? $settings['_element_id'] : '';
            $tag = isset($settings['header_size']) ? $settings['header_size'] : 'h2';
            $text = isset($settings['title']) ? $settings['title'] : '';
        } else {
            $id = isset($settings['_cssId']) ? $settings['_cssId'] : '';
            $tag = isset($settings['tag']) ? $settings['tag'] : 'h3';
            if (is_string($tag) && strtolower($tag) === 'custom') {
                $tag = isset($settings['customTag']) ? $settings['customTag'] : '';
            }
            $text = isset($settings['text']) ? $settings['text'] : '';
        }
        if (!is_string($id)) {
            return null;
        }
        $id = trim($id);
        if ($id === '') {
            return null;
        }
        $tag = is_string($tag) ? strtolower(trim($tag)) : '';
        if (!in_array($tag, array('h2', 'h3'), true)) {
            return null;
        }
        $text = trim(wp_strip_all_tags(is_string($text) ? $text : ''));
        if ($text === '') {
            return null;
        }
        return array(
            'level' => (int) substr($tag, 1),
            'text' => $text,
            'id' => $id,
        );
    }

    /**
     * Add the same anchors to headings that are rendered from shortcodes.
     *
     * @param string $content Post HTML.
     * @return string
     */
    public function anchor_content_headings($content) {
        if (!is_string($content) || strpos($content, 'aiseo-table-of-contents') === false) {
            return $content;
        }
        $seen = array();
        $anchored = preg_replace_callback('/<h([2-3])\b([^>]*)>(.*?)<\/h\1>/is', function ($match) use (&$seen) {
            $text = trim(wp_strip_all_tags($match[3]));
            $id = $this->unique_heading_id($text, $seen);
            if ($id === '' || preg_match('/\sid=/i', $match[2])) {
                return $match[0];
            }
            return '<h' . $match[1] . ' id="' . esc_attr($id) . '"' . $match[2] . '>' . $match[3] . '</h' . $match[1] . '>';
        }, $content);
        return is_string($anchored) ? $anchored : $content;
    }

    /**
     * @param string        $text Heading text.
     * @param string[]|null $seen Ids already used. Defaults to the request list.
     * @return string
     */
    private function unique_heading_id($text, &$seen = null) {
        $base = sanitize_title($text);
        if ($base === '') {
            return '';
        }
        if ($seen === null) {
            $seen = &$this->heading_ids;
        }
        $id = $base;
        $n = 2;
        while (in_array($id, $seen, true)) {
            $id = $base . '-' . $n;
            $n++;
        }
        $seen[] = $id;
        return $id;
    }
}

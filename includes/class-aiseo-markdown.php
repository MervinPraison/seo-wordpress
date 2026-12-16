<?php
/**
 * Zero-dependency HTML-to-Markdown converter and post/index Markdown renderer.
 *
 * Designed for AI agents, llms.txt / llms-full.txt excerpts, and Markdown twins.
 * Never executes arbitrary shortcodes or dynamic blocks.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Markdown {

    /**
     * Allowlisted static Gutenberg blocks safe to render into Markdown.
     *
     * @var string[]
     */
    private static $safe_blocks = array(
        'core/paragraph',
        'core/heading',
        'core/list',
        'core/list-item',
        'core/quote',
        'core/pullquote',
        'core/table',
        'core/code',
        'core/preformatted',
        'core/verse',
        'core/image',
        'core/columns',
        'core/column',
        'core/group',
        'core/details',
        'core/separator',
        'core/freeform',
        'aiseo/faq',
    );

    /**
     * HTML elements whose entire subtrees are dropped during conversion.
     *
     * @var array<string, bool>
     */
    private static $dropped_tags = array(
        'script'   => true,
        'style'    => true,
        'noscript' => true,
        'svg'      => true,
        'form'     => true,
        'input'    => true,
        'button'   => true,
        'select'   => true,
        'textarea' => true,
        'nav'      => true,
        'iframe'   => true,
        'template' => true,
    );

    /**
     * Rough LLM token count (~4 UTF-8 characters per token).
     *
     * @param string $markdown Markdown text.
     * @return int
     */
    public static function estimate_tokens($markdown) {
        $text = (string) $markdown;
        $length = function_exists('mb_strlen') ? mb_strlen($text, 'UTF-8') : strlen($text);
        return max(1, (int) ceil($length / 4));
    }

    /**
     * Render a single post as YAML 1.2 frontmatter + clean Markdown.
     *
     * @param WP_Post $post Post object.
     * @return string
     */
    public function render_post(WP_Post $post) {
        $title = $this->clean_inline_text($post->post_title);
        $permalink = esc_url_raw((string) get_permalink($post));
        $canonical = $this->resolve_canonical($post, $permalink);
        $body = $this->post_body_to_markdown($post);
        $description = $this->public_summary($post, $body);

        $published = $this->format_iso_date($post->post_date_gmt, $post->post_date);
        $modified = $this->format_iso_date($post->post_modified_gmt, $post->post_modified);
        $language = $this->clean_inline_text((string) get_bloginfo('language'));

        $frontmatter = array(
            'title'       => $title,
            'description' => $description,
            'url'         => $permalink,
            'canonical'   => $canonical,
            'published'   => $published,
            'modified'    => $modified,
            'type'        => sanitize_key((string) $post->post_type),
            'language'    => $language,
        );

        $author_name = $this->safe_author_display_name($post);
        if ($author_name !== '') {
            $frontmatter['author'] = $author_name;
        }

        $categories = $this->term_names($post->ID, 'category');
        if ($categories) {
            $frontmatter['categories'] = $categories;
        }

        $tags = $this->term_names($post->ID, 'post_tag');
        if ($tags) {
            $frontmatter['tags'] = $tags;
        }

        $parts = array($this->build_frontmatter($frontmatter));

        $body_trimmed = trim($body);
        if ($title !== '' && !$this->starts_with_h1($body_trimmed)) {
            $parts[] = '# ' . $title;
        }
        if ($body_trimmed !== '') {
            $parts[] = $body_trimmed;
        }

        $markdown = implode("\n\n", $parts) . "\n";

        /**
         * Filter the rendered Markdown document for a post.
         *
         * @param string  $markdown Rendered Markdown including YAML frontmatter.
         * @param WP_Post $post     Post object.
         */
        return (string) apply_filters('aiseo_markdown_post_content', $markdown, $post);
    }

    /**
     * Offer navigation for a missing page without echoing untrusted request data.
     *
     * @return string
     */
    public function render_not_found() {
        $lines = array(
            '# ' . __('404 — Page not found', 'seo-wordpress'),
            '',
            __('The requested page could not be found. Check the URL or use one of these links.', 'seo-wordpress'),
            '',
            '- [' . __('Home', 'seo-wordpress') . '](' . esc_url_raw(home_url('/')) . ')',
        );
        if (!in_array(get_option('aiseo_enable_llms', '1'), array(false, 0, '0', ''), true)) {
            $lines[] = '- [llms.txt](' . esc_url_raw(home_url('/llms.txt')) . ')';
        }
        if (!in_array(get_option('aiseo_enable_sitemap', '1'), array(false, 0, '0', ''), true)) {
            $lines[] = '- [' . __('XML sitemap', 'seo-wordpress') . '](' . esc_url_raw(home_url('/sitemap.xml')) . ')';
        }
        return implode("\n", $lines) . "\n";
    }

    /**
     * Render the site homepage / index as Markdown.
     *
     * @param WP_Post|null $posts_page Separate, publicly exposable WordPress posts page.
     * @return string
     */
    public function render_index($posts_page = null) {
        if (class_exists('AISEO_Agent_Discovery') && (!AISEO_Agent_Discovery::is_site_public()
            || ($posts_page && !AISEO_Agent_Discovery::is_post_publicly_exposable($posts_page)))) {
            return '';
        }
        if (!$posts_page && get_option('show_on_front') === 'page') {
            $front_id = absint(get_option('page_on_front', 0));
            if ($front_id > 0) {
                $front_post = get_post($front_id);
                if (
                    $front_post instanceof WP_Post
                    && (!class_exists('AISEO_Agent_Discovery') || AISEO_Agent_Discovery::is_post_publicly_exposable($front_post))
                ) {
                    return $this->render_post($front_post);
                }
                return '';
            }
        }

        $site_name = $this->clean_inline_text($posts_page ? $posts_page->post_title : (string) get_bloginfo('name'));
        $tagline = $posts_page ? $this->public_summary($posts_page) : $this->clean_inline_text((string) get_bloginfo('description'));
        $home_url = esc_url_raw($posts_page ? get_permalink($posts_page) : home_url('/'));
        $language = $this->clean_inline_text((string) get_bloginfo('language'));

        $frontmatter = array(
            'title'       => $site_name,
            'description' => $tagline,
            'url'         => $home_url,
            'canonical'   => $home_url,
            'type'        => 'index',
            'language'    => $language,
        );

        $lines = array($this->build_frontmatter($frontmatter), '');
        if ($site_name !== '') {
            $lines[] = '# ' . $site_name;
            $lines[] = '';
        }
        if ($tagline !== '') {
            $lines[] = '> ' . $tagline;
            $lines[] = '';
        }

        $use_md_links = class_exists('AISEO_Agent_Discovery')
            && AISEO_Agent_Discovery::get_settings()['markdown_twins'] === '1';

        $posts = get_posts(array(
            'post_type'              => 'post',
            'post_status'            => 'publish',
            'posts_per_page'         => 20,
            'orderby'                => 'date',
            'order'                  => 'DESC',
            'has_password'           => false,
            'suppress_filters'       => false,
            'no_found_rows'          => true,
            'update_post_term_cache' => false,
        ));

        $items = array();
        foreach ($posts as $post) {
            if (!$post instanceof WP_Post) {
                continue;
            }
            if (class_exists('AISEO_Agent_Discovery') && !AISEO_Agent_Discovery::is_post_publicly_exposable($post)) {
                continue;
            }
            $post_title = str_replace(array('[', ']'), '', $this->clean_inline_text($post->post_title));
            if ($post_title === '') {
                continue;
            }
            $link = $use_md_links
                ? AISEO_Agent_Discovery::markdown_url_for_post($post)
                : esc_url_raw((string) get_permalink($post));
            if ($link === '') {
                continue;
            }
            $summary = $this->public_summary($post);
            $line = '- [' . $post_title . '](' . $link . ')';
            if ($summary !== '') {
                $line .= ': ' . $summary;
            }
            $items[] = $line;
        }

        if ($items) {
            $lines[] = '## Recent Posts';
            $lines[] = '';
            $lines = array_merge($lines, $items);
        }

        $markdown = rtrim(implode("\n", $lines)) . "\n";

        /**
         * Filter the rendered Markdown document for the site index.
         *
         * @param string $markdown Rendered Markdown index.
         */
        return (string) apply_filters('aiseo_markdown_index_content', $markdown);
    }

    /**
     * Convert a post's content body into clean Markdown without executing shortcodes
     * or dynamic blocks.
     *
     * @param WP_Post $post Post object.
     * @return string
     */
    public function post_body_to_markdown(WP_Post $post) {
        return $this->content_to_markdown((string) $post->post_content);
    }

    /** Apply the same block allowlist to excerpts and post bodies. */
    private function content_to_markdown($raw) {
        if (trim($raw) === '') {
            return '';
        }

        if (function_exists('has_blocks') && has_blocks($raw) && function_exists('parse_blocks')) {
            $blocks = parse_blocks($raw);
            $html = $this->render_safe_blocks($blocks);
        } else {
            $html = wpautop($raw);
        }

        $html = strip_shortcodes($html);
        return $this->html_to_markdown($html);
    }

    /**
     * Convert sanitized HTML into clean GitHub-Flavored Markdown.
     *
     * @param string $html HTML input.
     * @return string
     */
    public function html_to_markdown($html) {
        if (!is_string($html) || trim($html) === '') {
            return '';
        }

        if (!class_exists('DOMDocument') || !class_exists('DOMXPath')) {
            return $this->fallback_html_to_markdown($html);
        }

        $previous = libxml_use_internal_errors(true);
        $dom = new DOMDocument('1.0', 'UTF-8');
        $wrapped = '<!DOCTYPE html><html><head><meta http-equiv="Content-Type" content="text/html; charset=utf-8"></head><body>'
            . $html
            . '</body></html>';

        $flags = 0;
        if (defined('LIBXML_NONET')) {
            $flags |= LIBXML_NONET;
        }
        if (defined('LIBXML_NOERROR')) {
            $flags |= LIBXML_NOERROR;
        }
        if (defined('LIBXML_NOWARNING')) {
            $flags |= LIBXML_NOWARNING;
        }

        $dom->loadHTML($wrapped, $flags);
        libxml_clear_errors();
        libxml_use_internal_errors($previous);

        $bodies = $dom->getElementsByTagName('body');
        if ($bodies->length === 0) {
            return '';
        }

        $body = $bodies->item(0);
        if (!$body instanceof DOMNode) {
            return '';
        }

        // Also remove excluded descendants before renderers that read textContent directly.
        $xpath = new DOMXPath($dom);
        $excluded = $xpath->query('//*[@hidden or @data-nosnippet]|//' . implode('|//', array_keys(self::$dropped_tags)));
        foreach ($excluded as $node) {
            if ($node->parentNode) {
                $node->parentNode->removeChild($node);
            }
        }

        $markdown = $this->render_children($body, array(
            'list_depth' => 0,
            'in_pre'     => false,
            'in_table'   => false,
        ));

        return $this->normalize_markdown($markdown);
    }

    /** Whether a raw-content extractor could read text omitted by the public renderer. */
    public static function requires_filtered_summary($raw) {
        if (!is_string($raw) || $raw === '') {
            return false;
        }
        if (self::has_excluded_html($raw)) {
            return true;
        }
        if (!has_blocks($raw)) {
            return false;
        }
        $blocks = parse_blocks($raw);
        while ($blocks) {
            $block = array_pop($blocks);
            if (!empty($block['blockName']) && !in_array($block['blockName'], self::$safe_blocks, true)) {
                return true;
            }
            foreach ($block['innerBlocks'] ?? array() as $child) {
                $blocks[] = $child;
            }
        }
        return false;
    }

    private static function has_excluded_html($html) {
        return (bool) preg_match('/<(?:' . implode('|', array_keys(self::$dropped_tags)) . ')\b|<[^>]*\s(?:hidden|data-nosnippet)\b/i', $html);
    }

    /**
     * Render only allowlisted static Gutenberg blocks into HTML without running dynamic callbacks.
     *
     * @param array $blocks Parsed blocks from parse_blocks().
     * @return string
     */
    private function render_safe_blocks($blocks) {
        if (!is_array($blocks)) {
            return '';
        }
        $out = '';
        foreach ($blocks as $block) {
            if (!is_array($block)) {
                continue;
            }
            $name = isset($block['blockName']) ? (string) $block['blockName'] : '';
            if ($name !== '' && !in_array($name, self::$safe_blocks, true)) {
                continue;
            }

            if ($name === 'aiseo/faq') {
                $out .= $this->render_faq_block_html($block);
                continue;
            }

            $inner_blocks = isset($block['innerBlocks']) && is_array($block['innerBlocks']) ? $block['innerBlocks'] : array();
            $inner_content = isset($block['innerContent']) && is_array($block['innerContent']) ? $block['innerContent'] : array();

            if ($inner_content) {
                $inner_idx = 0;
                foreach ($inner_content as $chunk) {
                    if ($chunk === null) {
                        if (isset($inner_blocks[$inner_idx])) {
                            $out .= $this->render_safe_blocks(array($inner_blocks[$inner_idx]));
                        }
                        $inner_idx++;
                    } elseif (is_string($chunk)) {
                        $out .= $chunk;
                    }
                }
            } else {
                if (isset($block['innerHTML']) && is_string($block['innerHTML'])) {
                    $out .= $block['innerHTML'];
                }
                if ($inner_blocks) {
                    $out .= $this->render_safe_blocks($inner_blocks);
                }
            }
        }
        return $out;
    }

    /**
     * Safely render our own aiseo/faq block attributes into static HTML.
     *
     * @param array $block Parsed block.
     * @return string
     */
    private function render_faq_block_html($block) {
        $attrs = isset($block['attrs']) && is_array($block['attrs']) ? $block['attrs'] : array();
        $questions = isset($attrs['questions']) && is_array($attrs['questions']) ? $attrs['questions'] : array();
        if (!$questions) {
            return '';
        }
        $html = '<div class="aiseo-faq">';
        foreach ($questions as $item) {
            if (!is_array($item)) {
                continue;
            }
            $q = isset($item['question']) ? sanitize_text_field((string) $item['question']) : '';
            $a = isset($item['answer']) ? wp_kses_post((string) $item['answer']) : '';
            if ($q === '' || $a === '') {
                continue;
            }
            $html .= '<h3>' . esc_html($q) . '</h3>' . wpautop($a);
        }
        $html .= '</div>';
        return $html;
    }

    /**
     * Recursively convert child DOM nodes.
     *
     * @param DOMNode $parent  Parent node.
     * @param array   $context Traversal context.
     * @return string
     */
    private function render_children(DOMNode $parent, array $context) {
        $result = '';
        foreach ($parent->childNodes as $child) {
            $result .= $this->render_node($child, $context);
        }
        return $result;
    }

    /**
     * Convert a single DOM node into Markdown.
     *
     * @param DOMNode $node    DOM node.
     * @param array   $context Traversal context.
     * @return string
     */
    private function render_node(DOMNode $node, array $context) {
        if ($node->nodeType === XML_TEXT_NODE) {
            $text = $node->nodeValue;
            if (!empty($context['in_pre'])) {
                return (string) $text;
            }
            $collapsed = preg_replace('/[\r\n\t ]+/u', ' ', (string) $text);
            return (string) $collapsed;
        }

        if ($node->nodeType !== XML_ELEMENT_NODE || !$node instanceof DOMElement) {
            return '';
        }

        $tag = strtolower($node->nodeName);
        if (isset(self::$dropped_tags[$tag])) {
            return '';
        }

        switch ($tag) {
            case 'h1':
            case 'h2':
            case 'h3':
            case 'h4':
            case 'h5':
            case 'h6':
                $level = (int) substr($tag, 1);
                $inner = $this->collapse_inline($this->render_children($node, $context));
                if ($inner === '') {
                    return '';
                }
                return "\n\n" . str_repeat('#', $level) . ' ' . $inner . "\n\n";

            case 'p':
                $inner = trim($this->render_children($node, $context));
                if ($inner === '') {
                    return '';
                }
                return "\n\n" . $inner . "\n\n";

            case 'br':
                return !empty($context['in_table']) ? '<br>' : "  \n";

            case 'hr':
                return "\n\n---\n\n";

            case 'strong':
            case 'b':
                return $this->wrap_inline($this->render_children($node, $context), '**');

            case 'em':
            case 'i':
                return $this->wrap_inline($this->render_children($node, $context), '*');

            case 'del':
            case 's':
            case 'strike':
                return $this->wrap_inline($this->render_children($node, $context), '~~');

            case 'code':
                if (!empty($context['in_pre'])) {
                    return (string) $node->textContent;
                }
                return $this->format_inline_code((string) $node->textContent);

            case 'pre':
                return $this->render_pre($node);

            case 'a':
                return $this->render_link($node, $context);

            case 'img':
                return $this->render_image($node);

            case 'ul':
                return $this->render_list($node, false, $context);

            case 'ol':
                return $this->render_list($node, true, $context);

            case 'blockquote':
                $inner = $this->normalize_markdown($this->render_children($node, $context));
                if ($inner === '') {
                    return '';
                }
                $quoted_lines = array();
                foreach (explode("\n", $inner) as $line) {
                    $quoted_lines[] = $line === '' ? '>' : '> ' . $line;
                }
                return "\n\n" . implode("\n", $quoted_lines) . "\n\n";

            case 'table':
                return $this->render_table($node, $context);

            case 'figure':
                return $this->render_figure($node, $context);

            case 'figcaption':
                $caption = $this->collapse_inline($this->render_children($node, $context));
                return $caption !== '' ? "\n\n*" . $caption . "*\n\n" : '';

            case 'dl':
                return $this->render_definition_list($node, $context);

            case 'details':
                return $this->render_details($node, $context);

            case 'div':
            case 'section':
            case 'article':
            case 'main':
            case 'header':
            case 'footer':
            case 'aside':
            case 'address':
                $inner = trim($this->render_children($node, $context));
                return $inner !== '' ? "\n\n" . $inner . "\n\n" : '';

            default:
                return $this->render_children($node, $context);
        }
    }

    /**
     * Wrap inline formatted text without pulling surrounding spaces inside markers.
     *
     * @param string $content Inner Markdown.
     * @param string $marker  Markdown delimiter.
     * @return string
     */
    private function wrap_inline($content, $marker) {
        if (!is_string($content) || trim($content) === '') {
            return '';
        }
        $lead = preg_match('/^\s+/', $content, $m) ? ' ' : '';
        $trail = preg_match('/\s+$/', $content, $m) ? ' ' : '';
        return $lead . $marker . trim($content) . $marker . $trail;
    }

    /**
     * Format inline code with dynamic backtick fencing.
     *
     * @param string $code Raw code text.
     * @return string
     */
    private function format_inline_code($code) {
        $code = str_replace(array("\r\n", "\r", "\n"), ' ', $code);
        if (trim($code) === '') {
            return '';
        }
        $fence_len = $this->longest_backtick_run($code) + 1;
        $fence = str_repeat('`', $fence_len);
        $needs_pad = substr($code, 0, 1) === '`'
            || substr($code, -1) === '`'
            || (substr($code, 0, 1) === ' ' && substr($code, -1) === ' ');
        return $needs_pad ? $fence . ' ' . $code . ' ' . $fence : $fence . $code . $fence;
    }

    /**
     * Render a fenced <pre> / <code> block with language detection and dynamic backtick fence.
     *
     * @param DOMElement $node Pre element.
     * @return string
     */
    private function render_pre(DOMElement $node) {
        $lang = $this->extract_code_language($node);
        $code_el = null;
        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->nodeName) === 'code') {
                $code_el = $child;
                break;
            }
        }
        if ($code_el instanceof DOMElement) {
            if ($lang === '') {
                $lang = $this->extract_code_language($code_el);
            }
            $code = (string) $code_el->textContent;
        } else {
            $code = (string) $node->textContent;
        }

        $code = str_replace(array("\r\n", "\r"), "\n", $code);
        $code = preg_replace('/^\n|\n$/', '', $code);
        if ($code === '') {
            return '';
        }

        $fence_len = max(3, $this->longest_backtick_run($code) + 1);
        $fence = str_repeat('`', $fence_len);
        return "\n\n" . $fence . $lang . "\n" . $code . "\n" . $fence . "\n\n";
    }

    /**
     * Detect a language-* or lang-* CSS class from a code/pre element.
     *
     * @param DOMElement $node Element.
     * @return string
     */
    private function extract_code_language(DOMElement $node) {
        $class = (string) $node->getAttribute('class');
        if ($class !== '' && preg_match('/\b(?:language|lang)-([a-z0-9_+#.-]+)\b/i', $class, $match)) {
            return strtolower($match[1]);
        }
        return '';
    }

    /**
     * Find the longest consecutive run of backticks in a string.
     *
     * @param string $text Input text.
     * @return int
     */
    private function longest_backtick_run($text) {
        if (!preg_match_all('/`+/', $text, $matches) || empty($matches[0])) {
            return 0;
        }
        $max = 0;
        foreach ($matches[0] as $run) {
            $len = strlen($run);
            if ($len > $max) {
                $max = $len;
            }
        }
        return $max;
    }

    /**
     * Render an anchor element with strict URL scheme validation.
     *
     * @param DOMElement $node    Anchor element.
     * @param array      $context Traversal context.
     * @return string
     */
    private function render_link(DOMElement $node, array $context) {
        $label = trim($this->render_children($node, $context));
        if ($label === '') {
            return '';
        }
        $href = $this->validate_url($node->getAttribute('href'), false);
        if ($href === '') {
            return $label;
        }
        $safe_label = str_replace(array("\r", "\n"), ' ', $label);
        $safe_href = str_replace(array(' ', '(', ')'), array('%20', '%28', '%29'), $href);
        return '[' . $safe_label . '](' . $safe_href . ')';
    }

    /**
     * Render an image element, rejecting data: URIs and unsafe schemes.
     *
     * @param DOMElement $node Image element.
     * @return string
     */
    private function render_image(DOMElement $node) {
        $src = $this->validate_url($node->getAttribute('src'), true);
        if ($src === '') {
            return '';
        }
        $alt = str_replace(array('[', ']', "\r", "\n"), array('', '', ' ', ' '), trim((string) $node->getAttribute('alt')));
        $safe_src = str_replace(array(' ', '(', ')'), array('%20', '%28', '%29'), $src);
        return '![' . $alt . '](' . $safe_src . ')';
    }

    /**
     * Allow only http://, https://, or single-leading-slash relative paths.
     * Rejects javascript:, data:, vbscript:, protocol-relative //, and control characters.
     *
     * @param string $url      Raw URL attribute.
     * @param bool   $is_image Whether this is an image src.
     * @return string
     */
    private function validate_url($url, $is_image) {
        $url = trim((string) $url);
        if ($url === '') {
            return '';
        }
        // Strip ASCII control characters.
        $url = preg_replace('/[\x00-\x1F\x7F]/', '', $url);
        if (!is_string($url) || $url === '') {
            return '';
        }

        if ($is_image && stripos($url, 'data:') === 0) {
            return '';
        }

        // Single-slash relative URL (reject protocol-relative //).
        if (substr($url, 0, 1) === '/') {
            if (substr($url, 0, 2) === '//') {
                return '';
            }
            return $url;
        }

        if (stripos($url, 'http://') === 0 || stripos($url, 'https://') === 0) {
            return esc_url_raw($url, array('http', 'https'));
        }

        return '';
    }

    /**
     * Render nested unordered or ordered lists.
     *
     * @param DOMElement $node    List element.
     * @param bool       $ordered True for <ol>, false for <ul>.
     * @param array      $context Traversal context.
     * @return string
     */
    private function render_list(DOMElement $node, $ordered, array $context) {
        $depth = isset($context['list_depth']) ? (int) $context['list_depth'] : 0;
        $indent = str_repeat('  ', $depth);
        $index = 1;
        if ($ordered && $node->hasAttribute('start')) {
            $start = (int) $node->getAttribute('start');
            if ($start > 0) {
                $index = $start;
            }
        }

        $items = array();
        $child_context = $context;
        $child_context['list_depth'] = $depth + 1;

        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement || strtolower($child->nodeName) !== 'li') {
                continue;
            }
            $prefix = $ordered ? ($index . '. ') : '- ';
            $index++;

            $inline_parts = array();
            $nested_lists = array();

            foreach ($child->childNodes as $li_child) {
                if (
                    $li_child instanceof DOMElement
                    && in_array(strtolower($li_child->nodeName), array('ul', 'ol'), true)
                ) {
                    $nested = trim($this->render_node($li_child, $child_context), "\n");
                    if ($nested !== '') {
                        $nested_lists[] = $nested;
                    }
                } else {
                    $inline_parts[] = $this->render_node($li_child, $child_context);
                }
            }

            $item_text = trim($this->normalize_markdown(implode('', $inline_parts)));
            $item_lines = array();
            if ($item_text !== '') {
                $split = explode("\n", $item_text);
                $item_lines[] = $indent . $prefix . array_shift($split);
                $continuation_pad = $indent . str_repeat(' ', strlen($prefix));
                foreach ($split as $cont) {
                    $item_lines[] = $cont === '' ? '' : $continuation_pad . $cont;
                }
            } elseif ($nested_lists) {
                $item_lines[] = $indent . $prefix;
            }

            foreach ($nested_lists as $nested_block) {
                $item_lines[] = $nested_block;
            }

            if ($item_lines) {
                $items[] = implode("\n", $item_lines);
            }
        }

        if (!$items) {
            return '';
        }

        $rendered = implode("\n", $items);
        if ($depth === 0) {
            return "\n\n" . $rendered . "\n\n";
        }
        return "\n" . $rendered;
    }

    /**
     * Render a GitHub-Flavored Markdown table.
     *
     * @param DOMElement $node    Table element.
     * @param array      $context Traversal context.
     * @return string
     */
    private function render_table(DOMElement $node, array $context) {
        $rows = array();
        $table_context = $context;
        $table_context['in_table'] = true;

        $row_nodes = $this->collect_table_rows($node);
        foreach ($row_nodes as $tr) {
            $cells = array();
            foreach ($tr->childNodes as $cell) {
                if (!$cell instanceof DOMElement) {
                    continue;
                }
                $cell_tag = strtolower($cell->nodeName);
                if ($cell_tag !== 'th' && $cell_tag !== 'td') {
                    continue;
                }
                $cell_text = $this->collapse_inline($this->render_children($cell, $table_context));
                $cell_text = str_replace('|', '\\|', $cell_text);
                $cells[] = $cell_text;
            }
            if ($cells) {
                $rows[] = $cells;
            }
        }

        if (!$rows) {
            return '';
        }

        $col_count = 0;
        foreach ($rows as $row) {
            $col_count = max($col_count, count($row));
        }
        if ($col_count === 0) {
            return '';
        }

        $lines = array();
        foreach ($rows as $idx => $row) {
            while (count($row) < $col_count) {
                $row[] = '';
            }
            $lines[] = '| ' . implode(' | ', $row) . ' |';
            if ($idx === 0) {
                $lines[] = '| ' . implode(' | ', array_fill(0, $col_count, '---')) . ' |';
            }
        }

        return "\n\n" . implode("\n", $lines) . "\n\n";
    }

    /**
     * Collect direct table rows in document order (thead, tbody, tfoot, direct tr).
     *
     * @param DOMElement $table Table element.
     * @return DOMElement[]
     */
    private function collect_table_rows(DOMElement $table) {
        $rows = array();
        foreach ($table->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if ($tag === 'tr') {
                $rows[] = $child;
            } elseif (in_array($tag, array('thead', 'tbody', 'tfoot'), true)) {
                foreach ($child->childNodes as $section_child) {
                    if ($section_child instanceof DOMElement && strtolower($section_child->nodeName) === 'tr') {
                        $rows[] = $section_child;
                    }
                }
            }
        }
        return $rows;
    }

    /**
     * Render <figure> with optional <figcaption>.
     *
     * @param DOMElement $node    Figure element.
     * @param array      $context Traversal context.
     * @return string
     */
    private function render_figure(DOMElement $node, array $context) {
        $content_parts = array();
        $captions = array();

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->nodeName) === 'figcaption') {
                $caption = $this->collapse_inline($this->render_children($child, $context));
                if ($caption !== '') {
                    $captions[] = '*' . $caption . '*';
                }
            } else {
                $content_parts[] = $this->render_node($child, $context);
            }
        }

        $body = trim($this->normalize_markdown(implode('', $content_parts)));
        if ($body === '' && !$captions) {
            return '';
        }

        $blocks = array();
        if ($body !== '') {
            $blocks[] = $body;
        }
        foreach ($captions as $cap) {
            $blocks[] = $cap;
        }
        return "\n\n" . implode("\n\n", $blocks) . "\n\n";
    }

    /**
     * Render a definition list (<dl>, <dt>, <dd>).
     *
     * @param DOMElement $node    DL element.
     * @param array      $context Traversal context.
     * @return string
     */
    private function render_definition_list(DOMElement $node, array $context) {
        $lines = array();
        foreach ($node->childNodes as $child) {
            if (!$child instanceof DOMElement) {
                continue;
            }
            $tag = strtolower($child->nodeName);
            if ($tag === 'dt') {
                $term = $this->collapse_inline($this->render_children($child, $context));
                if ($term !== '') {
                    if ($lines) {
                        $lines[] = '';
                    }
                    $lines[] = '**' . $term . '**';
                }
            } elseif ($tag === 'dd') {
                $def = trim($this->normalize_markdown($this->render_children($child, $context)));
                if ($def !== '') {
                    $def_lines = explode("\n", $def);
                    $lines[] = ': ' . array_shift($def_lines);
                    foreach ($def_lines as $extra) {
                        $lines[] = $extra === '' ? '' : '  ' . $extra;
                    }
                }
            }
        }
        if (!$lines) {
            return '';
        }
        return "\n\n" . implode("\n", $lines) . "\n\n";
    }

    /**
     * Render <details> / <summary> block.
     *
     * @param DOMElement $node    Details element.
     * @param array      $context Traversal context.
     * @return string
     */
    private function render_details(DOMElement $node, array $context) {
        $summary = '';
        $body_parts = array();

        foreach ($node->childNodes as $child) {
            if ($child instanceof DOMElement && strtolower($child->nodeName) === 'summary') {
                $summary = $this->collapse_inline($this->render_children($child, $context));
            } else {
                $body_parts[] = $this->render_node($child, $context);
            }
        }

        $blocks = array();
        if ($summary !== '') {
            $blocks[] = '**' . $summary . '**';
        }
        $body = trim($this->normalize_markdown(implode('', $body_parts)));
        if ($body !== '') {
            $blocks[] = $body;
        }
        if (!$blocks) {
            return '';
        }
        return "\n\n" . implode("\n\n", $blocks) . "\n\n";
    }

    /**
     * Regex/strip fallback if ext-dom is unavailable.
     *
     * @param string $html HTML input.
     * @return string
     */
    private function fallback_html_to_markdown($html) {
        // Without a DOM, nested excluded HTML cannot be removed reliably.
        if (self::has_excluded_html($html)) {
            return '';
        }
        $html = preg_replace('/<h([1-6])\b[^>]*>(.*?)<\/h\1>/is', "\n\n# $2\n\n", (string) $html);
        $html = preg_replace('/<br\s*\/?>/i', "  \n", (string) $html);
        $html = preg_replace('/<\/p>/i', "\n\n", (string) $html);
        $text = wp_strip_all_tags((string) $html);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        return $this->normalize_markdown($text);
    }

    /**
     * Build safe YAML 1.2 frontmatter using JSON-encoded string literals.
     *
     * @param array $fields Key/value frontmatter map.
     * @return string
     */
    private function build_frontmatter(array $fields) {
        $lines = array('---');
        foreach ($fields as $key => $value) {
            if (is_array($value)) {
                $encoded_items = array();
                foreach ($value as $item) {
                    $clean_item = $this->clean_inline_text((string) $item);
                    if ($clean_item !== '') {
                        $encoded_items[] = $this->yaml_encode_string($clean_item);
                    }
                }
                if ($encoded_items) {
                    $lines[] = $key . ':';
                    foreach ($encoded_items as $encoded_item) {
                        $lines[] = '  - ' . $encoded_item;
                    }
                }
                continue;
            }
            $str = trim((string) $value);
            if ($str === '') {
                continue;
            }
            $lines[] = $key . ': ' . $this->yaml_encode_string($str);
        }
        $lines[] = '---';
        return implode("\n", $lines);
    }

    /**
     * Encode a scalar string as a valid YAML 1.2 double-quoted string via wp_json_encode().
     *
     * @param string $value Raw string.
     * @return string
     */
    private function yaml_encode_string($value) {
        $encoded = wp_json_encode((string) $value, JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES);
        return is_string($encoded) ? $encoded : '""';
    }

    /**
     * Resolve raw canonical URL for a post.
     *
     * @param WP_Post $post      Post object.
     * @param string  $permalink Fallback raw permalink.
     * @return string
     */
    private function resolve_canonical(WP_Post $post, $permalink) {
        if (class_exists('AISEO_Meta') && method_exists('AISEO_Meta', 'canonical_url_raw')) {
            $raw = (string) AISEO_Meta::canonical_url_raw($post);
            if ($raw !== '') {
                return esc_url_raw($raw);
            }
        }
        $custom = get_post_meta($post->ID, '_aiseo_canonical_url', true);
        if (is_string($custom) && trim($custom) !== '') {
            $sanitized = esc_url_raw(trim($custom));
            if ($sanitized !== '') {
                return $sanitized;
            }
        }
        return $permalink;
    }

    /**
     * Resolve clean description from _aiseo_meta_description, post_excerpt, or body fallback.
     *
     * @param WP_Post $post          Post object.
     * @param string|null $body_markdown Already-rendered public body. Empty means no visible text.
     * @return string
     */
    public function public_summary(WP_Post $post, $body_markdown = null) {
        $meta_desc = get_post_meta($post->ID, '_aiseo_meta_description', true);
        if (is_string($meta_desc) && trim($meta_desc) !== '') {
            return $this->clean_inline_text(strpos($meta_desc, '<') === false ? strip_shortcodes($meta_desc) : $this->content_to_markdown($meta_desc));
        }
        if (is_string($post->post_excerpt) && trim($post->post_excerpt) !== '') {
            return $this->clean_inline_text($this->content_to_markdown($post->post_excerpt));
        }
        $source = $body_markdown ?? $this->post_body_to_markdown($post);
        $plain = $this->clean_inline_text($source);
        if ($plain === '') {
            return '';
        }
        return wp_trim_words($plain, 30, '');
    }

    /**
     * Return author display_name ONLY when author archives are enabled and not noindexed.
     * Never exposes user_email, user_login, or user_nicename.
     *
     * @param WP_Post $post Post object.
     * @return string
     */
    private function safe_author_display_name(WP_Post $post) {
        $author_id = (int) $post->post_author;
        if ($author_id <= 0) {
            return '';
        }
        $robots = get_option('aiseo_robots_settings', array());
        if (is_array($robots) && !empty($robots['noindex_author_archives'])) {
            return '';
        }
        $author_noindex = get_user_meta($author_id, '_aiseo_noindex', true);
        if (in_array($author_noindex, array(true, 1, '1'), true)) {
            return '';
        }
        $user = get_userdata($author_id);
        if (!$user instanceof WP_User) {
            return '';
        }
        $display = $this->clean_inline_text((string) $user->display_name);
        if ($display === '') {
            return '';
        }
        if (is_email($display) || (isset($user->user_email) && strcasecmp($display, (string) $user->user_email) === 0)) {
            return '';
        }
        return $display;
    }

    /**
     * Fetch public taxonomy term names for a post.
     *
     * @param int    $post_id  Post ID.
     * @param string $taxonomy Taxonomy slug.
     * @return string[]
     */
    private function term_names($post_id, $taxonomy) {
        if (!taxonomy_exists($taxonomy)) {
            return array();
        }
        $terms = get_the_terms($post_id, $taxonomy);
        if (!is_array($terms) || !$terms) {
            return array();
        }
        $names = array();
        foreach ($terms as $term) {
            if (is_object($term) && isset($term->name)) {
                $clean = $this->clean_inline_text((string) $term->name);
                if ($clean !== '') {
                    $names[] = $clean;
                }
            }
        }
        return array_values(array_unique($names));
    }

    /**
     * Format a MySQL datetime into ISO-8601.
     *
     * @param string $gmt_date   GMT datetime.
     * @param string $local_date Local datetime fallback.
     * @return string
     */
    private function format_iso_date($gmt_date, $local_date) {
        $date = (is_string($gmt_date) && $gmt_date !== '' && $gmt_date !== '0000-00-00 00:00:00')
            ? $gmt_date
            : (string) $local_date;
        if ($date === '' || $date === '0000-00-00 00:00:00') {
            return '';
        }
        return (string) mysql2date('c', $date, false);
    }

    /**
     * Check whether a Markdown body already begins with an H1 heading.
     *
     * @param string $markdown Markdown text.
     * @return bool
     */
    private function starts_with_h1($markdown) {
        return (bool) preg_match('/^#\s+\S/', ltrim((string) $markdown));
    }

    /**
     * Strip tags, decode HTML entities, and collapse whitespace for single-line fields.
     *
     * @param string $text Input text.
     * @return string
     */
    private function clean_inline_text($text) {
        $text = wp_strip_all_tags((string) $text);
        $text = html_entity_decode($text, ENT_QUOTES | ENT_HTML5, 'UTF-8');
        $text = preg_replace('/[\r\n\t\s]+/u', ' ', $text);
        return trim((string) $text);
    }

    /**
     * Collapse whitespace inside inline Markdown strings (headings, table cells, captions).
     *
     * @param string $text Input Markdown fragment.
     * @return string
     */
    private function collapse_inline($text) {
        $text = preg_replace('/[\r\n\t ]+/u', ' ', (string) $text);
        return trim((string) $text);
    }

    /**
     * Normalize line endings, trim trailing spaces (preserving explicit two-space breaks),
     * and collapse excessive blank lines.
     *
     * @param string $markdown Raw Markdown output.
     * @return string
     */
    private function normalize_markdown($markdown) {
        $markdown = str_replace(array("\r\n", "\r"), "\n", (string) $markdown);
        $lines = explode("\n", $markdown);
        $in_fence = false;
        $fence_char = '';
        $fence_len = 0;

        foreach ($lines as $idx => $line) {
            if (preg_match('/^(`{3,})/', $line, $m)) {
                $len = strlen($m[1]);
                if (!$in_fence) {
                    $in_fence = true;
                    $fence_char = '`';
                    $fence_len = $len;
                } elseif ($fence_char === '`' && $len >= $fence_len && trim(substr($line, $len)) === '') {
                    $in_fence = false;
                }
                continue;
            }
            if ($in_fence) {
                continue;
            }
            if (trim($line) === '') {
                $lines[$idx] = '';
            } elseif (substr($line, -2) === '  ') {
                $lines[$idx] = rtrim($line) . '  ';
            } else {
                $lines[$idx] = rtrim($line);
            }
        }

        $normalized = implode("\n", $lines);
        $normalized = preg_replace("/\n{3,}/", "\n\n", $normalized);
        return trim((string) $normalized);
    }
}

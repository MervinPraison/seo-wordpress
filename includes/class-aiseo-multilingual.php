<?php
/**
 * AISEO Multilingual Support Class
 * 
 * Support for WPML, Polylang, and hreflang tags
 *
 * @package AISEO
 * @since 1.3.0
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Multilingual {
    
    /**
     * Detected multilingual plugin
     */
    private $active_plugin = null;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->detect_multilingual_plugin();
    }

    /**
     * Print hreflang when WPML, Polylang, or TranslatePress is active.
     */
    public function init() {
        if (!$this->active_plugin) {
            return;
        }
        add_action('wp_head', array($this, 'print_hreflang'), 2);
    }

    /**
     * Front-end hreflang tags for the queried post, term, or archive.
     */
    public function print_hreflang() {
        if (is_admin() || is_feed() || is_404() || is_search() || $this->view_is_hidden()) {
            return;
        }
        if (is_singular()) {
            $post_id = get_queried_object_id();
            $post = $post_id ? get_post($post_id) : null;
            if ($post instanceof WP_Post && class_exists('AISEO_Meta') && AISEO_Meta::canonical_points_elsewhere($post)) {
                return;
            }
            if ($post_id) {
                $this->inject_hreflang_tags($post_id);
            }
            return;
        }
        if ($this->archive_canonical_points_elsewhere()) {
            return;
        }
        $this->inject_archive_hreflang_tags();
    }

    /**
     * A hidden post should not be offered as a language alternate.
     *
     * @param int $post_id Post ID.
     * @return bool
     */
    private function translation_is_public($post_id) {
        $post_id = absint($post_id);
        $post = get_post($post_id);
        if (!$post instanceof WP_Post || $post->post_status !== 'publish') {
            return false;
        }
        if (!class_exists('AISEO_Meta')) {
            return true;
        }
        return !AISEO_Meta::post_is_noindex($post_id) && !AISEO_Meta::canonical_points_elsewhere($post);
    }

    /**
     * A category or tag that names another address is not a language alternate.
     *
     * @return bool
     */
    private function archive_canonical_points_elsewhere() {
        if (!is_category() && !is_tag() && !is_tax()) {
            return false;
        }
        $term = get_queried_object();
        if (!$term instanceof WP_Term || !class_exists('AISEO_Taxonomy_SEO') || !class_exists('AISEO_Meta')) {
            return false;
        }
        $meta = (new AISEO_Taxonomy_SEO())->get_term_meta($term->term_id, $term->taxonomy);
        $custom = isset($meta['canonical']) && is_string($meta['canonical']) ? trim($meta['canonical']) : '';
        if ($custom === '') {
            return false;
        }
        $link = get_term_link($term);
        if (is_wp_error($link) || !is_string($link) || $link === '') {
            return true;
        }
        return !AISEO_Meta::urls_are_same($custom, $link);
    }

    /**
     * Skip language links when this view is already hidden from search.
     *
     * @return bool
     */
    private function view_is_hidden() {
        if ('0' === (string) get_option('blog_public')) {
            return true;
        }
        if (is_singular()) {
            return !$this->translation_is_public(get_queried_object_id());
        }
        $robots = array();
        if (class_exists('AISEO_Robots')) {
            $robots = (new AISEO_Robots())->filter_wp_robots($robots);
        }
        if (class_exists('AISEO_Taxonomy_SEO')) {
            $robots = (new AISEO_Taxonomy_SEO())->filter_term_robots($robots);
        }
        return is_array($robots) && !empty($robots['noindex']);
    }
    
    /**
     * Detect active multilingual plugin
     *
     * @return string|null Plugin name or null
     */
    public function detect_multilingual_plugin() {
        if (defined('ICL_SITEPRESS_VERSION')) {
            $this->active_plugin = 'wpml';
        } elseif (function_exists('pll_languages_list')) {
            $this->active_plugin = 'polylang';
        } elseif (class_exists('TRP_Translate_Press')) {
            $this->active_plugin = 'translatepress';
        }
        
        return $this->active_plugin;
    }
    
    /**
     * Get active multilingual plugin
     *
     * @return string|null
     */
    public function get_active_plugin() {
        return $this->active_plugin;
    }
    
    /**
     * Get all available languages
     *
     * @return array Languages array
     */
    public function get_languages() {
        $languages = [];
        
        switch ($this->active_plugin) {
            case 'wpml':
                $languages = $this->get_wpml_languages();
                break;
            case 'polylang':
                $languages = $this->get_polylang_languages();
                break;
            case 'translatepress':
                $languages = $this->get_translatepress_languages();
                break;
        }
        
        return $languages;
    }
    
    /**
     * Get WPML languages
     *
     * @return array
     */
    private function get_wpml_languages() {
        if (!function_exists('icl_get_languages')) {
            return [];
        }
        
        $wpml_languages = icl_get_languages('skip_missing=0');
        $languages = [];
        
        foreach ($wpml_languages as $lang) {
            $languages[] = [
                'code' => $lang['language_code'],
                'name' => $lang['native_name'],
                'locale' => $lang['default_locale'],
                'url' => $lang['url'],
                'active' => $lang['active']
            ];
        }
        
        return $languages;
    }
    
    /**
     * Get Polylang languages
     *
     * @return array
     */
    private function get_polylang_languages() {
        if (!function_exists('pll_languages_list')) {
            return [];
        }
        
        $pll_languages = pll_languages_list(['fields' => '']);
        $languages = [];
        
        foreach ($pll_languages as $lang) {
            $languages[] = [
                'code' => $lang->slug,
                'name' => $lang->name,
                'locale' => $lang->locale,
                'url' => pll_home_url($lang->slug),
                'active' => (pll_current_language() === $lang->slug)
            ];
        }
        
        return $languages;
    }
    
    /**
     * Get TranslatePress languages
     *
     * @return array
     */
    private function get_translatepress_languages() {
        if (!class_exists('TRP_Translate_Press')) {
            return [];
        }
        
        $trp = TRP_Translate_Press::get_trp_instance();
        $trp_languages = $trp->get_component('languages');
        $published_languages = $trp_languages->get_published_languages();
        
        $languages = [];
        foreach ($published_languages as $code) {
            $languages[] = [
                'code' => $code,
                'name' => $trp_languages->get_language_names([$code])[$code],
                'locale' => $code,
                'url' => '',
                'active' => (get_locale() === $code)
            ];
        }
        
        return $languages;
    }
    
    /**
     * Get translations for a post
     *
     * @param int $post_id Post ID
     * @return array Translations
     */
    public function get_post_translations($post_id) {
        $translations = [];
        
        switch ($this->active_plugin) {
            case 'wpml':
                $translations = $this->get_wpml_translations($post_id);
                break;
            case 'polylang':
                $translations = $this->get_polylang_translations($post_id);
                break;
            case 'translatepress':
                $translations = $this->get_translatepress_translations($post_id);
                break;
        }
        
        return $translations;
    }
    
    /**
     * Get WPML translations
     *
     * @param int $post_id
     * @return array
     */
    private function get_wpml_translations($post_id) {
        if (!function_exists('icl_object_id')) {
            return [];
        }
        
        $post_type = get_post_type($post_id);
        $trid = apply_filters('wpml_element_trid', null, $post_id, 'post_' . $post_type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
        $translations_data = apply_filters('wpml_get_element_translations', null, $trid, 'post_' . $post_type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
        
        $translations = [];
        foreach ($translations_data as $lang_code => $translation) {
            $translated_id = isset($translation->element_id) ? (int) $translation->element_id : 0;
            if (!$this->translation_is_public($translated_id)) {
                continue;
            }
            $permalink = get_permalink($translated_id);
            if (!is_string($permalink) || $permalink === '') {
                continue;
            }
            $translations[] = [
                'language' => $lang_code,
                'post_id' => $translated_id,
                'url' => $permalink,
                'title' => get_the_title($translated_id)
            ];
        }
        
        return $translations;
    }
    
    /**
     * Get Polylang translations
     *
     * @param int $post_id
     * @return array
     */
    private function get_polylang_translations($post_id) {
        if (!function_exists('pll_get_post_translations')) {
            return [];
        }
        
        $pll_translations = pll_get_post_translations($post_id);
        $translations = [];
        
        foreach ($pll_translations as $lang_code => $translated_post_id) {
            $translated_post_id = (int) $translated_post_id;
            if (!$this->translation_is_public($translated_post_id)) {
                continue;
            }
            $permalink = get_permalink($translated_post_id);
            if (!is_string($permalink) || $permalink === '') {
                continue;
            }
            $translations[] = [
                'language' => $lang_code,
                'post_id' => $translated_post_id,
                'url' => $permalink,
                'title' => get_the_title($translated_post_id)
            ];
        }
        
        return $translations;
    }
    
    /**
     * Get TranslatePress translations
     *
     * @param int $post_id
     * @return array
     */
    private function get_translatepress_translations($post_id) {
        // TranslatePress doesn't create separate posts for translations
        // It translates content on the fly
        $languages = $this->get_languages();
        $translations = [];
        
        $permalink = get_permalink($post_id);
        if (!is_string($permalink) || $permalink === '') {
            return [];
        }
        foreach ($languages as $lang) {
            $url = $this->translatepress_public_url($lang['code'], $permalink);
            if ($url === '') {
                continue;
            }
            $translations[] = [
                'language' => $lang['code'],
                'post_id' => $post_id,
                'url' => $url,
                'title' => get_the_title($post_id)
            ];
        }
        
        return $translations;
    }

    /**
     * Public TranslatePress URL for a language. Never the visual-editor address.
     *
     * @param string $language Language code.
     * @param string $url      Original URL.
     * @return string
     */
    private function translatepress_public_url($language, $url) {
        if (!class_exists('TRP_Translate_Press')) {
            return '';
        }
        $trp = TRP_Translate_Press::get_trp_instance();
        if (!is_object($trp) || !method_exists($trp, 'get_component')) {
            return '';
        }
        $converter = $trp->get_component('url_converter');
        if (!is_object($converter) || !method_exists($converter, 'get_url_for_language')) {
            return $language === $this->get_default_language() ? $url : '';
        }
        $converted = $converter->get_url_for_language($language, $url);
        if (!is_string($converted) || $converted === '' || strpos($converted, 'trp-edit-translation') !== false) {
            return $language === $this->get_default_language() ? $url : '';
        }
        return $converted;
    }

    /**
     * Google wants language tags with a hyphen, such as en-gb.
     *
     * @param string $code Language code.
     * @return string
     */
    private function hreflang_code($code) {
        $code = is_string($code) ? trim($code) : '';
        if ($code === '' || $code === 'x-default') {
            return $code;
        }
        return strtolower(str_replace('_', '-', $code));
    }
    
    /**
     * Generate hreflang tags for a post
     *
     * @param int $post_id Post ID
     * @return array Hreflang tags
     */
    public function generate_hreflang_tags($post_id) {
        $translations = $this->get_post_translations($post_id);
        $hreflang_tags = [];
        
        foreach ($translations as $translation) {
            $hreflang_tags[] = [
                'hreflang' => $translation['language'],
                'href' => $translation['url']
            ];
        }
        
        // Add x-default if available
        if (!empty($hreflang_tags)) {
            $default_lang = $this->get_default_language();
            foreach ($translations as $translation) {
                if ($translation['language'] === $default_lang) {
                    $hreflang_tags[] = [
                        'hreflang' => 'x-default',
                        'href' => $translation['url']
                    ];
                    break;
                }
            }
        }
        
        return $hreflang_tags;
    }
    
    /**
     * Get default language
     *
     * @return string
     */
    public function get_default_language() {
        switch ($this->active_plugin) {
            case 'wpml':
                return apply_filters('wpml_default_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
            case 'polylang':
                return pll_default_language();
            case 'translatepress':
                $trp = TRP_Translate_Press::get_trp_instance();
                $settings = $trp->get_component('settings')->get_settings();
                return $settings['default-language'];
            default:
                return substr(get_locale(), 0, 2);
        }
    }
    
    /**
     * The same archive page in another language.
     *
     * @param string $url   First page of that language.
     * @param int    $paged Page number.
     * @return string
     */
    private function later_archive_page_url($url, $paged) {
        $paged = (int) $paged;
        if ($paged < 2 || !is_string($url) || $url === '') {
            return is_string($url) ? $url : '';
        }
        if (get_option('permalink_structure') === '') {
            return add_query_arg('paged', $paged, $url);
        }
        global $wp_rewrite;
        $base = ($wp_rewrite instanceof WP_Rewrite && is_string($wp_rewrite->pagination_base) && $wp_rewrite->pagination_base !== '')
            ? $wp_rewrite->pagination_base
            : 'page';
        return user_trailingslashit(trailingslashit($url) . $base . '/' . $paged);
    }

    /**
     * Page number of a split post (the nextpage tag). Archives use a different query.
     *
     * @param int $post_id Post ID.
     * @return int
     */
    private function split_page_number($post_id) {
        if (!is_singular() || (int) get_queried_object_id() !== (int) $post_id) {
            return 1;
        }
        $page = (int) get_query_var('page');
        if ($page < 2) {
            return 1;
        }
        $post = get_post($post_id);
        if (!$post instanceof WP_Post || !is_string($post->post_content) || strpos($post->post_content, '<!--nextpage-->') === false) {
            return 1;
        }
        return $page;
    }

    /**
     * Whether this translation is the static front page, which paginates as /page/2/.
     *
     * @param int    $post_id  Translated post ID.
     * @param string $language Language code.
     * @return bool
     */
    private function translation_is_static_front($post_id, $language) {
        if (get_option('show_on_front') !== 'page') {
            return false;
        }
        $front_id = (int) get_option('page_on_front');
        $post_id = (int) $post_id;
        if ($front_id <= 0 || $post_id <= 0) {
            return false;
        }
        if ($post_id === $front_id) {
            return true;
        }
        $language = is_string($language) ? $language : '';
        if ($language === '') {
            return false;
        }
        if ($this->active_plugin === 'polylang' && function_exists('pll_get_post')) {
            return (int) pll_get_post($front_id, $language) === $post_id;
        }
        if ($this->active_plugin === 'wpml') {
            $type = get_post_type($front_id);
            $translated = apply_filters('wpml_object_id', $front_id, $type ? $type : 'page', true, $language); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
            return (int) $translated === $post_id;
        }
        return false;
    }

    /**
     * The same later page of a split post. A normal post is /2/. The front page uses the pagination base.
     *
     * @param string $url      First page of that language.
     * @param int    $page     Page number.
     * @param bool   $is_front Static front page.
     * @return string
     */
    private function later_split_page_url($url, $page, $is_front) {
        $page = (int) $page;
        if ($page < 2 || !is_string($url) || $url === '') {
            return is_string($url) ? $url : '';
        }
        if (get_option('permalink_structure') === '') {
            return add_query_arg('page', $page, $url);
        }
        if ($is_front) {
            global $wp_rewrite;
            $base = ($wp_rewrite instanceof WP_Rewrite && is_string($wp_rewrite->pagination_base) && $wp_rewrite->pagination_base !== '')
                ? $wp_rewrite->pagination_base
                : 'page';
            return trailingslashit($url) . user_trailingslashit($base . '/' . $page, 'single_paged');
        }
        return trailingslashit($url) . user_trailingslashit((string) $page, 'single_paged');
    }

    /**
     * Point each language at the same later page of a split post.
     *
     * @param array $tags    Hreflang tags.
     * @param int   $post_id Source post ID.
     * @param int   $page    Page number.
     * @return array
     */
    private function point_hreflang_at_split_page($tags, $post_id, $page) {
        $by_lang = array();
        foreach ($this->get_post_translations($post_id) as $translation) {
            if (!is_array($translation) || empty($translation['language']) || empty($translation['url']) || !is_string($translation['url'])) {
                continue;
            }
            $by_lang[$translation['language']] = $translation;
        }
        $default = $this->get_default_language();
        foreach ($tags as $index => $tag) {
            if (!is_array($tag)) {
                continue;
            }
            $lang = isset($tag['hreflang']) ? $tag['hreflang'] : '';
            if ($lang === 'x-default') {
                $lang = is_string($default) ? $default : '';
            }
            if ($lang === '' || !isset($by_lang[$lang])) {
                continue;
            }
            $translation = $by_lang[$lang];
            $translated_id = isset($translation['post_id']) ? (int) $translation['post_id'] : 0;
            $tags[$index]['href'] = $this->later_split_page_url(
                $translation['url'],
                $page,
                $this->translation_is_static_front($translated_id, (string) $translation['language'])
            );
        }
        return $tags;
    }

    /**
     * Hreflang for archives and terms (WPML current-URL map, Polylang term/home).
     */
    private function inject_archive_hreflang_tags() {
        $tags = array();
        if ($this->active_plugin === 'wpml' && function_exists('icl_get_languages')) {
            $languages = icl_get_languages('skip_missing=1'); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals -- WPML API.
            if (is_array($languages)) {
                foreach ($languages as $lang) {
                    if (empty($lang['language_code']) || empty($lang['url'])) {
                        continue;
                    }
                    $tags[] = array(
                        'hreflang' => $lang['language_code'],
                        'href' => $lang['url'],
                    );
                }
                $default = $this->get_default_language();
                foreach ($languages as $lang) {
                    if (!empty($lang['language_code']) && $lang['language_code'] === $default && !empty($lang['url'])) {
                        $tags[] = array(
                            'hreflang' => 'x-default',
                            'href' => $lang['url'],
                        );
                        break;
                    }
                }
            }
        } elseif ($this->active_plugin === 'polylang' && function_exists('pll_languages_list')) {
            $object = get_queried_object();
            $languages = pll_languages_list();
            if (is_array($languages)) {
                $paged = max(1, (int) get_query_var('paged'), (int) get_query_var('page'));
                foreach ($languages as $slug) {
                    $url = '';
                    if ($object instanceof WP_Term && function_exists('pll_get_term')) {
                        $translated = pll_get_term($object->term_id, $slug);
                        if ($translated) {
                            $link = get_term_link((int) $translated, $object->taxonomy);
                            if (!is_wp_error($link)) {
                                $url = $link;
                            }
                            if (is_string($url) && $url !== '' && class_exists('AISEO_Taxonomy_SEO') && class_exists('AISEO_Meta')) {
                                $translated_meta = (new AISEO_Taxonomy_SEO())->get_term_meta((int) $translated, $object->taxonomy);
                                $custom = isset($translated_meta['canonical']) && is_string($translated_meta['canonical']) ? trim($translated_meta['canonical']) : '';
                                if ($custom !== '' && !AISEO_Meta::urls_are_same($custom, $url)) {
                                    $url = '';
                                }
                            }
                        }
                    } elseif ((is_front_page() || is_home()) && function_exists('pll_home_url')) {
                        $url = pll_home_url($slug);
                    }
                    if (is_string($url) && $url !== '') {
                        $tags[] = array(
                            'hreflang' => $slug,
                            'href' => $paged > 1 ? $this->later_archive_page_url($url, $paged) : $url,
                        );
                    }
                }
                $default = $this->get_default_language();
                foreach ($tags as $tag) {
                    if ($tag['hreflang'] === $default) {
                        $tags[] = array(
                            'hreflang' => 'x-default',
                            'href' => $tag['href'],
                        );
                        break;
                    }
                }
            }
        } elseif ($this->active_plugin === 'translatepress') {
            $current = add_query_arg(array());
            if (class_exists('AISEO_Meta')) {
                $current = AISEO_Meta::clean_canonical_url($current);
            }
            foreach ($this->get_languages() as $lang) {
                if (empty($lang['code'])) {
                    continue;
                }
                $url = $this->translatepress_public_url($lang['code'], $current);
                if ($url === '') {
                    continue;
                }
                $tags[] = array(
                    'hreflang' => $lang['code'],
                    'href' => $url,
                );
            }
            $default = $this->get_default_language();
            foreach ($tags as $tag) {
                if ($tag['hreflang'] === $default) {
                    $tags[] = array(
                        'hreflang' => 'x-default',
                        'href' => $tag['href'],
                    );
                    break;
                }
            }
        }
        foreach ($tags as $tag) {
            if (empty($tag['hreflang']) || empty($tag['href'])) {
                continue;
            }
            echo '<link rel="alternate" hreflang="' . esc_attr($this->hreflang_code($tag['hreflang'])) . '" href="' . esc_url($tag['href']) . '" />' . "\n";
        }
    }

    /**
     * Inject hreflang tags into head
     *
     * @param int $post_id Post ID
     */
    public function inject_hreflang_tags($post_id = null) {
        if (!$post_id) {
            $post_id = get_the_ID();
        }
        
        if (!$post_id) {
            return;
        }
        
        $hreflang_tags = $this->generate_hreflang_tags($post_id);
        $page = $this->split_page_number($post_id);
        if ($page > 1) {
            $hreflang_tags = $this->point_hreflang_at_split_page($hreflang_tags, $post_id, $page);
        }

        foreach ($hreflang_tags as $tag) {
            echo '<link rel="alternate" hreflang="' . esc_attr($this->hreflang_code($tag['hreflang'])) . '" href="' . esc_url($tag['href']) . '" />' . "\n";
        }
    }
    
    /**
     * Copy SEO metadata to translation
     *
     * @param int $source_post_id Source post ID
     * @param int $target_post_id Target post ID
     * @param bool $overwrite Overwrite existing metadata
     * @return array Result
     */
    public function copy_metadata_to_translation($source_post_id, $target_post_id, $overwrite = false) {
        $source_post_id = absint($source_post_id);
        $target_post_id = absint($target_post_id);

        if (!current_user_can('edit_post', $source_post_id) || !current_user_can('edit_post', $target_post_id)) {
            return [
                'success' => false,
                'copied' => 0,
                'skipped' => 0,
            ];
        }

        $meta_keys = [
            '_aiseo_meta_title',
            '_aiseo_meta_description',
            '_aiseo_focus_keyword',
            '_aiseo_canonical_url',
            '_aiseo_noindex',
            '_aiseo_nofollow',
            '_aiseo_robots_index',
            '_aiseo_robots_follow',
            '_aiseo_og_title',
            '_aiseo_og_description',
            '_aiseo_twitter_title',
            '_aiseo_twitter_description'
        ];
        
        $copied = 0;
        $skipped = 0;
        
        foreach ($meta_keys as $meta_key) {
            $source_value = get_post_meta($source_post_id, $meta_key, true);
            
            if (empty($source_value)) {
                continue;
            }
            
            $target_value = get_post_meta($target_post_id, $meta_key, true);
            
            if (!empty($target_value) && !$overwrite) {
                $skipped++;
                continue;
            }
            
            update_post_meta($target_post_id, $meta_key, $source_value);
            $copied++;
        }
        
        return [
            'success' => true,
            'copied' => $copied,
            'skipped' => $skipped
        ];
    }
    
    /**
     * Sync metadata across all translations
     *
     * @param int $post_id Post ID
     * @param bool $overwrite Overwrite existing
     * @return array Results
     */
    public function sync_metadata_across_translations($post_id, $overwrite = false) {
        $translations = $this->get_post_translations($post_id);
        $results = [];
        
        foreach ($translations as $translation) {
            if ($translation['post_id'] == $post_id) {
                continue;
            }
            
            $result = $this->copy_metadata_to_translation($post_id, $translation['post_id'], $overwrite);
            $results[$translation['language']] = $result;
        }
        
        return [
            'success' => true,
            'synced_languages' => count($results),
            'results' => $results
        ];
    }
}

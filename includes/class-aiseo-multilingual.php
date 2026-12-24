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
    private $language_tags = null;
    
    /**
     * Constructor
     */
    public function __construct() {
        $this->detect_multilingual_plugin();
    }

    /** Providers publish their own head links. Refresh our sitemap when translation settings change. */
    public function init() {
        if (!$this->active_plugin) {
            return;
        }
        $map = new AISEO_Sitemap();
        foreach (array('pll_save_post', 'pll_save_term', 'update_option_polylang', 'update_option_trp_settings', 'wpml_translation_update') as $hook) {
            add_action($hook, array($map, 'clear_cache'));
        }
    }

    /**
     * Front-end hreflang tags for the queried post, term, or archive.
     */
    public function print_hreflang() {
        if (is_admin() || is_feed() || is_404() || is_search()) {
            return;
        }
        if (is_singular()) {
            $post_id = get_queried_object_id();
            if ($post_id) {
                $this->inject_hreflang_tags($post_id);
            }
            return;
        }
        $this->inject_archive_hreflang_tags();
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
    
    /** Polylang's home_url filter depends on the calling context. */
    public static function posts_home_url() {
        if (!defined('ICL_SITEPRESS_VERSION') && function_exists('pll_current_language') && function_exists('pll_home_url')) {
            $language = pll_current_language();
            if (is_string($language) && $language !== '') {
                $url = pll_home_url($language);
                if (is_string($url) && $url !== '') {
                    return $url;
                }
            }
        }
        return home_url('/');
    }

    /** Use provider-specific routing without treating arbitrary request paths as canonical. */
    public static function localized_archive_url($url) {
        if (defined('ICL_SITEPRESS_VERSION')) {
            $language = apply_filters('wpml_current_language', null); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
            if (is_string($language) && $language !== '' && $language !== 'all') {
                return self::wpml_url($language, $url);
            }
        } elseif (!function_exists('pll_languages_list') && class_exists('TRP_Translate_Press')) {
            return self::translatepress_url(get_locale(), $url);
        }
        return $url;
    }

    private static function wpml_url($language, $url) {
        if (!is_string($url) || $url === '') {
            return $url;
        }
        $localized = apply_filters('wpml_permalink', $url, $language); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
        return is_string($localized) && $localized !== '' ? $localized : $url;
    }

    /** Query all Polylang languages within the sitemap, without switching the request language. */
    public static function sitemap_language_args() {
        return !defined('ICL_SITEPRESS_VERSION') && function_exists('pll_languages_list')
            ? array('lang' => '')
            : array();
    }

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
        $wpml_languages = $this->wpml_languages();
        $languages = [];
        
        foreach ($wpml_languages as $lang) {
            if (empty($lang['language_code'])) {
                continue;
            }
            $languages[] = [
                'code' => $lang['language_code'],
                'name' => $lang['native_name'] ?? $lang['language_code'],
                'locale' => $lang['default_locale'] ?? $lang['language_code'],
                'hreflang' => $lang['hreflang'] ?? $lang['tag'] ?? $lang['default_locale'] ?? $lang['language_code'],
                'url' => $lang['url'] ?? '',
                'active' => $lang['active'] ?? false
            ];
        }
        
        return $languages;
    }

    private function wpml_languages($skip_missing = false) {
        $args = array('skip_missing' => (int) $skip_missing);
        $languages = apply_filters('wpml_active_languages', null, $args); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
        if (!is_array($languages) && function_exists('icl_get_languages')) {
            $languages = icl_get_languages('skip_missing=' . (int) $skip_missing);
        }
        return is_array($languages) ? $languages : array();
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
                'hreflang' => $lang->w3c ?? $lang->locale,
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
        $published_languages = $trp->get_component('settings')->get_settings()['publish-languages'] ?? array();
        $names = $trp_languages->get_language_names($published_languages);
        
        $languages = [];
        foreach ($published_languages as $code) {
            $languages[] = [
                'code' => $code,
                'name' => $names[$code] ?? $code,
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
        $post_type = get_post_type($post_id);
        if (!$post_type) {
            return [];
        }
        
        $trid = apply_filters('wpml_element_trid', null, $post_id, 'post_' . $post_type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
        if (!$trid) {
            return array();
        }
        $translations_data = apply_filters('wpml_get_element_translations', null, $trid, 'post_' . $post_type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
        
        $translations = [];
        if (!is_iterable($translations_data)) {
            return array();
        }
        foreach ($translations_data as $lang_code => $translation) {
            if (empty($translation->element_id)) {
                continue;
            }
            $translations[] = [
                'language' => $lang_code,
                'post_id' => $translation->element_id,
                'url' => self::wpml_url($lang_code, get_permalink($translation->element_id)),
                'title' => get_the_title($translation->element_id)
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
        
        foreach ((array) $pll_translations as $lang_code => $translated_post_id) {
            $translations[] = [
                'language' => $lang_code,
                'post_id' => $translated_post_id,
                'url' => get_permalink($translated_post_id),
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
        foreach ($languages as $lang) {
            $translations[] = [
                'language' => $lang['code'],
                'post_id' => $post_id,
                'url' => self::translatepress_url($lang['code'], $permalink),
                'title' => get_the_title($post_id)
            ];
        }
        
        return $translations;
    }
    
    /**
     * Generate hreflang tags for a post
     *
     * @param int $post_id Post ID
     * @return array Hreflang tags
     */
    public function generate_hreflang_tags($post_id) {
        return $this->alternate_links($this->get_post_translations($post_id));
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
    
    /** Manual archive rendering for integrations; providers own the standard wp_head hook. */
    private function inject_archive_hreflang_tags() {
        if (is_paged()) {
            return;
        }
        $translations = array();
        if ($this->active_plugin === 'wpml') {
            foreach ($this->wpml_languages(true) as $lang) {
                $translations[] = array('language' => $lang['language_code'] ?? '', 'url' => $lang['url'] ?? '');
            }
        } elseif ($this->active_plugin === 'polylang' && function_exists('pll_the_languages')) {
            $languages = pll_the_languages(array('raw' => true, 'hide_if_no_translation' => true));
            foreach ((array) $languages as $lang) {
                $translations[] = array('language' => $lang['slug'] ?? '', 'url' => $lang['url'] ?? '');
            }
        } elseif ($this->active_plugin === 'translatepress') {
            $canonical = AISEO_Meta::archive_canonical_url();
            if ($canonical !== '') {
                foreach ($this->get_languages() as $lang) {
                    $translations[] = array('language' => $lang['code'], 'url' => self::translatepress_url($lang['code'], $canonical));
                }
            }
        }

        foreach ($this->alternate_links($translations) as $tag) {
            echo '<link rel="alternate" hreflang="' . esc_attr($tag['hreflang']) . '" href="' . esc_url($tag['href']) . '" />' . "\n";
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
        
        foreach ($hreflang_tags as $tag) {
            echo '<link rel="alternate" hreflang="' . esc_attr($tag['hreflang']) . '" href="' . esc_url($tag['href']) . '" />' . "\n";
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
            
            // Canonical and indexing policy belong to the target language unless explicitly requested.
            if (!$overwrite && in_array($meta_key, array('_aiseo_canonical_url', '_aiseo_noindex', '_aiseo_nofollow', '_aiseo_robots_index', '_aiseo_robots_follow'), true)) {
                $skipped++;
                continue;
            }
            if (!is_scalar($source_value) || (string) $source_value === '') {
                continue;
            }
            
            $target_value = get_post_meta($target_post_id, $meta_key, true);
            
            if ($target_value !== '' && !$overwrite) {
                $skipped++;
                continue;
            }
            
            update_post_meta($target_post_id, $meta_key, wp_slash($source_value));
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

    private static function translatepress_url($language, $url) {
        if (!class_exists('TRP_Translate_Press') || !is_string($url) || $url === '') {
            return $url;
        }
        $trp = TRP_Translate_Press::get_trp_instance();
        $converter = $trp->get_component('url_converter');
        if ($converter && method_exists($converter, 'get_url_for_language')) {
            $converted = $converter->get_url_for_language($language, $url, '');
            if (is_string($converted) && $converted !== '') {
                return $converted;
            }
        }
        return $url;
    }

    private function get_term_translations($term) {
        $translations = array();
        if ($this->active_plugin === 'polylang' && function_exists('pll_get_term_translations')) {
            $map = pll_get_term_translations($term->term_id);
            if (!is_array($map)) {
                return array();
            }
            foreach ($map as $code => $term_id) {
                $link = get_term_link((int) $term_id);
                if (!is_wp_error($link)) {
                    $translations[] = array('language' => $code, 'url' => $link, 'term_id' => (int) $term_id);
                }
            }
            return $translations;
        }
        if ($this->active_plugin === 'wpml') {
            $type = 'tax_' . $term->taxonomy;
            $trid = apply_filters('wpml_element_trid', null, $term->term_taxonomy_id, $type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
            if (!$trid) {
                return array();
            }
            $rows = apply_filters('wpml_get_element_translations', null, $trid, $type); // phpcs:ignore WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedHooknameFound -- WPML API.
            if (!is_array($rows) && !($rows instanceof Traversable)) {
                return array();
            }
            foreach ($rows as $code => $row) {
                $translated = isset($row->element_id) ? get_term_by('term_taxonomy_id', (int) $row->element_id, $term->taxonomy) : false;
                if (!$translated || $translated->taxonomy !== $term->taxonomy) {
                    continue;
                }
                $link = get_term_link($translated);
                if (!is_wp_error($link)) {
                    $translations[] = array('language' => $code, 'url' => self::wpml_url($code, $link), 'term_id' => $translated->term_id);
                }
            }
            return $translations;
        }
        if ($this->active_plugin === 'translatepress') {
            $url = get_term_link($term);
            if (is_wp_error($url)) {
                return array();
            }
            foreach ($this->get_languages() as $lang) {
                $translations[] = array(
                    'language' => $lang['code'],
                    'url' => self::translatepress_url($lang['code'], $url),
                );
            }
        }
        return $translations;
    }

    /** Only providers with independently indexed post and term IDs can supply reciprocal XML alternates. */
    public function supports_xml_alternates() {
        return in_array($this->active_plugin, array('polylang', 'wpml'), true);
    }

    public function sitemap_term_translations($term) {
        return $this->supports_xml_alternates() ? $this->get_term_translations($term) : array();
    }

    public function sitemap_alternates($translations, $locations, $id_key, $source_url) {
        $translations = array_filter($translations, static function ($translation) use ($locations, $id_key) {
            return isset($translation[$id_key], $locations[$translation[$id_key]])
                && is_string($translation['url'])
                && $locations[$translation[$id_key]] === esc_url_raw($translation['url'], array('http', 'https'));
        });
        return $this->alternate_links($translations, $source_url);
    }

    private function alternate_links($translations, $source_url = '') {
        if (!is_array($translations) || count($translations) < 2) {
            return array();
        }
        $default = $this->get_default_language();
        $default_url = '';
        $links = array();
        $urls = array();
        foreach ($translations as $translation) {
            if (empty($translation['url']) || empty($translation['language'])) {
                continue;
            }
            if ($source_url === '' && isset($translation['post_id']) && !AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($translation['post_id']))) {
                continue;
            }
            $url = esc_url_raw($translation['url'], array('http', 'https'));
            $parts = wp_parse_url($url);
            $language = $this->hreflang_code($translation['language']);
            if (empty($parts['scheme']) || empty($parts['host']) || isset($parts['user']) || isset($parts['pass']) || isset($parts['fragment'])
                || !preg_match('/^[a-z]{2,3}(?:-[a-z]{4})?(?:-(?:[a-z]{2}|[0-9]{3}))?$/iD', $language)
                || isset($links[strtolower($language)]) || isset($urls[$url])) {
                continue;
            }
            $links[strtolower($language)] = array(
                'hreflang' => $language,
                'href' => $url,
            );
            $urls[$url] = true;
            if ((string) $translation['language'] === (string) $default) {
                $default_url = $url;
            }
        }
        if (count($links) < 2 || ($source_url !== '' && !isset($urls[$source_url]))) {
            return array();
        }
        ksort($links);
        $links = array_values($links);
        if ($default_url !== '') {
            $links[] = array(
                'hreflang' => 'x-default',
                'href' => $default_url,
            );
        }
        return $links;
    }

    private function hreflang_code($code) {
        if ($this->language_tags === null) {
            $this->language_tags = array();
            foreach ($this->get_languages() as $language) {
                $this->language_tags[$language['code']] = $language['hreflang'] ?? $language['locale'];
            }
        }
        $tag = (string) ($this->language_tags[$code] ?? $code);
        return str_replace('_', '-', preg_replace('/_formal$/iD', '', $tag));
    }

    public function term_alternates($term) {
        return $this->active_plugin ? $this->alternate_links($this->get_term_translations($term)) : array();
    }
}

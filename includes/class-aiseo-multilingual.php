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
        
        foreach ((array) $wpml_languages as $lang) {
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
        if (!function_exists('icl_object_id')) {
            return [];
        }
        
        $post_type = get_post_type($post_id);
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
                'url' => get_permalink($translation->element_id),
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
                'url' => $this->translatepress_url($lang['code'], $permalink),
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
    
    /**
     * Hreflang for archives and terms (WPML current-URL map, Polylang term/home).
     */
    private function inject_archive_hreflang_tags() {
        $tags = array();
        if ($this->active_plugin === 'translatepress' && (is_category() || is_tag() || is_tax())) {
            $tags = $this->term_alternates(get_queried_object());
        } elseif ($this->active_plugin === 'wpml' && function_exists('icl_get_languages')) {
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
                foreach ($languages as $slug) {
                    $url = '';
                    if ($object instanceof WP_Term && function_exists('pll_get_term')) {
                        $translated = pll_get_term($object->term_id, $slug);
                        if ($translated) {
                            $link = get_term_link((int) $translated, $object->taxonomy);
                            if (!is_wp_error($link)) {
                                $url = $link;
                            }
                        }
                    } elseif ((is_front_page() || is_home()) && function_exists('pll_home_url')) {
                        $url = pll_home_url($slug);
                    }
                    if (is_string($url) && $url !== '') {
                        $tags[] = array(
                            'hreflang' => $slug,
                            'href' => $url,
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
        }
        foreach ($tags as $tag) {
            if (empty($tag['hreflang']) || empty($tag['href'])) {
                continue;
            }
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

    private function translatepress_url($language, $url) {
        if (!class_exists('TRP_Translate_Press') || $url === '') {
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
                    $translations[] = array('language' => $code, 'url' => $link);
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
                    $translations[] = array('language' => $code, 'url' => $link);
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
                    'url' => $this->translatepress_url($lang['code'], $url),
                );
            }
        }
        return $translations;
    }

    private function alternate_links($translations) {
        if (!is_array($translations) || count($translations) < 2) {
            return array();
        }
        $default = $this->get_default_language();
        $default_url = '';
        $links = array();
        foreach ($translations as $translation) {
            if (empty($translation['url']) || empty($translation['language'])) {
                continue;
            }
            if (isset($translation['post_id']) && !AISEO_Agent_Discovery::is_post_publicly_exposable(get_post($translation['post_id']))) {
                continue;
            }
            $links[] = array(
                'hreflang' => $this->hreflang_code($translation['language']),
                'href' => $translation['url'],
            );
            if ((string) $translation['language'] === (string) $default) {
                $default_url = $translation['url'];
            }
        }
        if (count($links) < 2) {
            return array();
        }
        if ($default_url !== '') {
            $links[] = array(
                'hreflang' => 'x-default',
                'href' => $default_url,
            );
        }
        return $links;
    }

    private function hreflang_code($code) {
        return str_replace('_', '-', (string) $code);
    }

    public function term_alternates($term) {
        return $this->active_plugin ? $this->alternate_links($this->get_term_translations($term)) : array();
    }
}

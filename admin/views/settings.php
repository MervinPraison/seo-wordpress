<?php
/**
 * Settings Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_settings_view() {

$aiseo_rank_save_failed = false;
$aiseo_key_save_failed = false;
$aiseo_gsc_save_failed = false;
// Handle form submission
if (isset($_POST['aiseo_settings_submit']) && current_user_can('aiseo_manage_settings') && check_admin_referer('aiseo_settings_nonce', 'aiseo_settings_nonce')) {
    if (current_user_can('manage_options') && isset($_POST['aiseo_serp_login'], $_POST['aiseo_serp_password'])
        && is_string($_POST['aiseo_serp_login']) && is_string($_POST['aiseo_serp_password'])) {
        $aiseo_rank_login = sanitize_email(wp_unslash($_POST['aiseo_serp_login']));
        $aiseo_rank_password = sanitize_text_field(wp_unslash($_POST['aiseo_serp_password']));
        $aiseo_rank_remove = !empty($_POST['aiseo_serp_disconnect']);
        if ($aiseo_rank_remove || $aiseo_rank_login !== '' || $aiseo_rank_password !== '') {
            $aiseo_rank_save_failed = !AISEO_Rank_Tracker::save_provider($aiseo_rank_login, $aiseo_rank_password, $aiseo_rank_remove);
        }
    }
    // API Settings
    if (current_user_can('manage_options') && isset($_POST['aiseo_api_key']) && is_string($_POST['aiseo_api_key'])) {
        $api_key_input = sanitize_text_field(wp_unslash($_POST['aiseo_api_key']));
        // Only save if it's not the masked value
        if (strpos($api_key_input, '*') === false && !empty($api_key_input)) {
            $aiseo_key_save_failed = !AISEO_Helpers::save_api_key($api_key_input);
        }
    }
    if (isset($_POST['aiseo_model'])) {
        $model = sanitize_text_field(wp_unslash($_POST['aiseo_model']));
        update_option('aiseo_model', $model);
        update_option('aiseo_api_model', $model);
    }
    if (isset($_POST['aiseo_max_tokens'])) {
        $max_tokens_val = max(100, min(4000, absint(wp_unslash($_POST['aiseo_max_tokens']))));
        update_option('aiseo_api_max_tokens', $max_tokens_val);
        update_option('aiseo_max_tokens', $max_tokens_val);
    }
    if (isset($_POST['aiseo_temperature'])) {
        $temperature_val = max(0.0, min(2.0, floatval(wp_unslash($_POST['aiseo_temperature']))));
        update_option('aiseo_api_temperature', $temperature_val);
        update_option('aiseo_temperature', $temperature_val);
    }

    // Performance Settings
    if (isset($_POST['aiseo_cache_ttl'])) {
        update_option('aiseo_cache_ttl', absint(wp_unslash($_POST['aiseo_cache_ttl'])));
    }
    if (isset($_POST['aiseo_rate_limit'])) {
        $rate_limit_val = max(1, min(60, absint(wp_unslash($_POST['aiseo_rate_limit']))));
        update_option('aiseo_rate_limit_per_minute', $rate_limit_val);
        update_option('aiseo_rate_limit', $rate_limit_val);
    }

    // Feature Toggles
    update_option('aiseo_auto_generate_title', isset($_POST['aiseo_auto_generate_title']) ? '1' : '0');
    update_option('aiseo_auto_generate_description', isset($_POST['aiseo_auto_generate_description']) ? '1' : '0');
    update_option('aiseo_enable_schema', isset($_POST['aiseo_enable_schema']) ? '1' : '0');
    update_option('aiseo_enable_schema_aggregation', isset($_POST['aiseo_enable_schema_aggregation']) ? '1' : '0');

    update_option('aiseo_enable_social_tags', isset($_POST['aiseo_enable_social_tags']) ? '1' : '0');

    $prev_sitemap = get_option('aiseo_enable_sitemap', '1');
    $next_sitemap = isset($_POST['aiseo_enable_sitemap']) ? '1' : '0';
    update_option('aiseo_enable_sitemap', $next_sitemap);

    update_option('aiseo_enable_llms', isset($_POST['aiseo_enable_llms']) ? '1' : '0');
    update_option('aiseo_enable_llms_full', isset($_POST['aiseo_enable_llms_full']) ? '1' : '0');

    if ((string) $prev_sitemap !== (string) $next_sitemap) {
        delete_option('rewrite_rules');
    }
    AISEO_Llms::clear_cache();
    delete_transient('aiseo_schema_aggregation_doc');

    if (isset($_POST['aiseo_agent_settings_form'])) {
        $raw_mcp_endpoint = isset($_POST['aiseo_agent_mcp_endpoint_url']) && is_string($_POST['aiseo_agent_mcp_endpoint_url'])
            ? trim(esc_url_raw(wp_unslash($_POST['aiseo_agent_mcp_endpoint_url'])))
            : '';
        $raw_agent_settings = array(
            'link_headers' => isset($_POST['aiseo_agent_link_headers']) ? '1' : '0',
            'markdown_twins' => isset($_POST['aiseo_agent_markdown_twins']) ? '1' : '0',
            'accept_markdown' => isset($_POST['aiseo_agent_accept_markdown']) ? '1' : '0',
            'public_api' => current_user_can('manage_options')
                ? (isset($_POST['aiseo_agent_public_api']) && is_string($_POST['aiseo_agent_public_api']) && '1' === sanitize_key(wp_unslash($_POST['aiseo_agent_public_api'])) ? '1' : '0')
                : AISEO_Agent_Discovery::get_settings()['public_api'],
            'api_fallback' => current_user_can('manage_options')
                ? (isset($_POST['aiseo_agent_api_fallback']) && is_string($_POST['aiseo_agent_api_fallback']) && '1' === sanitize_key(wp_unslash($_POST['aiseo_agent_api_fallback'])) ? '1' : '0')
                : AISEO_Agent_Discovery::get_settings()['api_fallback'],
            'mcp_server_card' => isset($_POST['aiseo_agent_mcp_server_card']) ? '1' : '0',
            'mcp_endpoint_url' => $raw_mcp_endpoint,
            'content_signal' => isset($_POST['aiseo_agent_content_signal']) ? '1' : '0',
            'signal_search' => isset($_POST['aiseo_agent_signal_search']) ? sanitize_key(wp_unslash($_POST['aiseo_agent_signal_search'])) : '',
            'signal_ai_input' => isset($_POST['aiseo_agent_signal_ai_input']) ? sanitize_key(wp_unslash($_POST['aiseo_agent_signal_ai_input'])) : '',
            'signal_ai_train' => isset($_POST['aiseo_agent_signal_ai_train']) ? sanitize_key(wp_unslash($_POST['aiseo_agent_signal_ai_train'])) : '',
        );
        if (class_exists('AISEO_Agent_Discovery') && method_exists('AISEO_Agent_Discovery', 'sanitize_settings')) {
            $sanitized_agent_settings = AISEO_Agent_Discovery::sanitize_settings($raw_agent_settings);
        } else {
            $mcp_url = $raw_mcp_endpoint;
            if ($mcp_url !== '' && (strpos($mcp_url, 'https://') !== 0 || !wp_http_validate_url($mcp_url))) {
                $mcp_url = '';
            }
            $valid_signal = static function ($val) {
                return in_array($val, array('yes', 'no', ''), true) ? $val : '';
            };
            $sanitized_agent_settings = array(
                'link_headers' => $raw_agent_settings['link_headers'] === '1' ? '1' : '0',
                'markdown_twins' => $raw_agent_settings['markdown_twins'] === '1' ? '1' : '0',
                'accept_markdown' => $raw_agent_settings['accept_markdown'] === '1' ? '1' : '0',
                'public_api' => $raw_agent_settings['public_api'],
                'api_fallback' => $raw_agent_settings['api_fallback'],
                'mcp_server_card' => $raw_agent_settings['mcp_server_card'] === '1' ? '1' : '0',
                'mcp_endpoint_url' => $mcp_url,
                'content_signal' => $raw_agent_settings['content_signal'] === '1' ? '1' : '0',
                'signal_search' => $valid_signal($raw_agent_settings['signal_search']),
                'signal_ai_input' => $valid_signal($raw_agent_settings['signal_ai_input']),
                'signal_ai_train' => $valid_signal($raw_agent_settings['signal_ai_train']),
            );
        }
        if (!current_user_can('manage_options')) {
            $current_agent_settings = AISEO_Agent_Discovery::get_settings();
            foreach (array('mcp_server_card', 'mcp_endpoint_url') as $admin_field) {
                $sanitized_agent_settings[$admin_field] = $current_agent_settings[$admin_field];
            }
        }
        update_option('aiseo_agent_settings', $sanitized_agent_settings, true);
    }

    update_option('aiseo_enable_indexnow', isset($_POST['aiseo_enable_indexnow']) ? '1' : '0');
    update_option('aiseo_enable_404_logging', isset($_POST['aiseo_enable_404_logging']) ? '1' : '0');

    $llms_types = array();
    $allowed_llms_types = get_post_types(array('public' => true), 'names');
    unset($allowed_llms_types['attachment']);
    if (isset($_POST['aiseo_llms_types']) && is_array($_POST['aiseo_llms_types'])) {
        $posted_llms_types = array_map('sanitize_key', wp_unslash($_POST['aiseo_llms_types']));
        foreach ($posted_llms_types as $llms_type) {
            if (isset($allowed_llms_types[$llms_type])) {
                $llms_types[] = $llms_type;
            }
        }
    }
    update_option('aiseo_llms_types', $llms_types);
    $llms_limit = isset($_POST['aiseo_llms_limit']) ? absint(wp_unslash($_POST['aiseo_llms_limit'])) : 100;
    $llms_limit = max(1, min(500, $llms_limit));
    update_option('aiseo_llms_limit', $llms_limit);
    $llms_extra = isset($_POST['aiseo_llms_extra']) ? sanitize_textarea_field(wp_unslash($_POST['aiseo_llms_extra'])) : '';
    update_option('aiseo_llms_extra', $llms_extra);

    $site_represents = isset($_POST['aiseo_site_represents']) ? sanitize_key(wp_unslash($_POST['aiseo_site_represents'])) : 'organization';
    if (!in_array($site_represents, array('organization', 'person'), true)) {
        $site_represents = 'organization';
    }
    update_option('aiseo_site_represents', $site_represents);
    update_option('aiseo_schema_person_id', isset($_POST['aiseo_schema_person_id']) ? absint(wp_unslash($_POST['aiseo_schema_person_id'])) : 0);

    // Logging
    update_option('aiseo_enable_logging', isset($_POST['aiseo_enable_logging']) ? '1' : '0');
    $log_level = isset($_POST['aiseo_log_level']) ? sanitize_text_field(wp_unslash($_POST['aiseo_log_level'])) : 'error';
    if (!in_array($log_level, array('error', 'warning', 'info', 'debug'), true)) {
        $log_level = 'error';
    }
    update_option('aiseo_log_level', $log_level);

    // Homepage SEO Settings
    $homepage_seo = new AISEO_Homepage_SEO();
    $homepage_settings = array();
    if (isset($_POST['aiseo_home_title']) && is_string($_POST['aiseo_home_title'])) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve supported variables while sanitizing the format.
        $homepage_settings['home_title'] = AISEO_Title_Templates::sanitize_template(wp_unslash($_POST['aiseo_home_title']));
    }
    if (isset($_POST['aiseo_home_description']) && is_string($_POST['aiseo_home_description'])) {
        // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Preserve supported variables while sanitizing the format.
        $homepage_settings['home_description'] = AISEO_Title_Templates::sanitize_template(wp_unslash($_POST['aiseo_home_description']));
    }
    if (isset($_POST['aiseo_home_keywords'])) {
        $homepage_settings['home_keywords'] = sanitize_text_field(wp_unslash($_POST['aiseo_home_keywords']));
    }
    if (isset($_POST['aiseo_blog_title'])) {
        $homepage_settings['blog_title'] = sanitize_text_field(wp_unslash($_POST['aiseo_blog_title']));
    }
    if (isset($_POST['aiseo_blog_description'])) {
        $homepage_settings['blog_description'] = sanitize_textarea_field(wp_unslash($_POST['aiseo_blog_description']));
    }
    if (isset($_POST['aiseo_blog_keywords'])) {
        $homepage_settings['blog_keywords'] = sanitize_text_field(wp_unslash($_POST['aiseo_blog_keywords']));
    }
    $homepage_seo->update_settings($homepage_settings);

    // Webmaster Verification Codes
    $webmaster = new AISEO_Webmaster();
    $verification = array();
    foreach (array('google', 'bing', 'yandex', 'pinterest', 'baidu') as $provider) {
        $field = 'aiseo_verification_' . $provider;
        if (isset($_POST[$field]) && is_string($_POST[$field])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The webmaster verifier extracts the meta attribute before sanitizing and saving the token.
            $verification[$provider] = wp_unslash($_POST[$field]);
        }
    }
    if (current_user_can('manage_options')) {
        if (isset($_POST['aiseo_gsc_client_secret']) && is_string($_POST['aiseo_gsc_client_secret'])) {
            $gsc_secret = sanitize_text_field(wp_unslash($_POST['aiseo_gsc_client_secret']));
            if ($gsc_secret !== '' && strpos($gsc_secret, '*') === false) {
                $encrypted_secret = AISEO_Helpers::encrypt_api_key($gsc_secret);
                $aiseo_gsc_save_failed = $encrypted_secret === '' || !update_option('aiseo_gsc_client_secret', $encrypted_secret, false);
            }
        }
        if (!$aiseo_gsc_save_failed && isset($_POST['aiseo_gsc_client_id']) && is_string($_POST['aiseo_gsc_client_id'])) {
            update_option('aiseo_gsc_client_id', sanitize_text_field(wp_unslash($_POST['aiseo_gsc_client_id'])));
        }
        if (!$aiseo_gsc_save_failed && isset($_POST['aiseo_gsc_property']) && is_string($_POST['aiseo_gsc_property'])) {
            $raw_property = sanitize_text_field(wp_unslash($_POST['aiseo_gsc_property']));
            if ($raw_property === '') {
                delete_option('aiseo_gsc_property');
            } elseif (strpos($raw_property, 'sc-domain:') === 0) {
                update_option('aiseo_gsc_property', $raw_property);
            } else {
                update_option('aiseo_gsc_property', esc_url_raw($raw_property));
            }
            delete_transient('aiseo_gsc_summary');
        }
    }
    $webmaster->update_verification_codes($verification);

    // Analytics Settings
    $analytics = new AISEO_Analytics();
    $analytics_data = array();
    if (isset($_POST['aiseo_ga_tracking_id'])) {
        $analytics_data['tracking_id'] = sanitize_text_field(wp_unslash($_POST['aiseo_ga_tracking_id']));
    }
    $analytics_data['enabled'] = isset($_POST['aiseo_ga_enabled']);
    $analytics_data['anonymize_ip'] = isset($_POST['aiseo_ga_anonymize_ip']);
    $analytics_data['track_admin'] = isset($_POST['aiseo_ga_track_admin']);
    $analytics_data['track_logged_in'] = isset($_POST['aiseo_ga_track_logged_in']);
    $analytics->update_settings($analytics_data);

    if (isset($_POST['aiseo_product_condition']) && function_exists('wc_get_product')) {
        update_option('aiseo_return_days', isset($_POST['aiseo_return_days']) ? absint($_POST['aiseo_return_days']) : 0);
        $return_fees = isset($_POST['aiseo_return_fees']) ? sanitize_key(wp_unslash($_POST['aiseo_return_fees'])) : 'free';
        update_option('aiseo_return_fees', $return_fees === 'customer' ? 'customer' : 'free');
        $shipping_rate = isset($_POST['aiseo_shipping_rate']) && is_string($_POST['aiseo_shipping_rate']) ? str_replace(',', '.', sanitize_text_field(wp_unslash($_POST['aiseo_shipping_rate']))) : '';
        update_option('aiseo_shipping_rate', is_numeric($shipping_rate) && (float) $shipping_rate >= 0 ? $shipping_rate : '');
        update_option('aiseo_shipping_handling_days', isset($_POST['aiseo_shipping_handling_days']) ? absint($_POST['aiseo_shipping_handling_days']) : 1);
        update_option('aiseo_shipping_transit_days', isset($_POST['aiseo_shipping_transit_days']) ? absint($_POST['aiseo_shipping_transit_days']) : 5);
        $product_condition = isset($_POST['aiseo_product_condition']) ? sanitize_key(wp_unslash($_POST['aiseo_product_condition'])) : 'omit';
        if (!in_array($product_condition, array('new', 'used', 'refurbished', 'omit'), true)) {
            $product_condition = 'omit';
        }
        update_option('aiseo_product_condition', $product_condition);
    }
    if (isset($_POST['aiseo_organization_profiles'])) {
        $profiles = array();
        foreach (array('facebook', 'instagram', 'linkedin', 'youtube', 'wikipedia') as $profile_key) {
            if (!isset($_POST['aiseo_profile_' . $profile_key])) {
                continue;
            }
            $profile_url = esc_url_raw(wp_unslash($_POST['aiseo_profile_' . $profile_key]));
            if (is_string($profile_url) && wp_http_validate_url($profile_url)) {
                $profiles[$profile_key] = $profile_url;
            }
        }
        if (isset($_POST['aiseo_extra_profiles']) && is_string($_POST['aiseo_extra_profiles'])) {
            // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- Split first so URL sanitization preserves valid percent encoding on each line.
            $extra_profiles = preg_split('/\R/', wp_unslash($_POST['aiseo_extra_profiles']), 51);
            foreach ($extra_profiles as $url) {
                $url = wp_http_validate_url(esc_url_raw(trim($url)));
                if ($url) {
                    $profiles['imported_' . md5($url)] = $url;
                }
            }
        }
        update_option('aiseo_organization_sameas', $profiles);
        $org_details = array(
            'name' => isset($_POST['aiseo_org_name']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_name'])) : '',
            'logo_id' => isset($_POST['aiseo_org_logo_id']) ? absint(wp_unslash($_POST['aiseo_org_logo_id'])) : 0,
            'legal_name' => isset($_POST['aiseo_org_legal_name']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_legal_name'])) : '',
            'phone' => isset($_POST['aiseo_org_phone']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_phone'])) : '',
            'email' => isset($_POST['aiseo_org_email']) ? sanitize_email(wp_unslash($_POST['aiseo_org_email'])) : '',
            'street' => isset($_POST['aiseo_org_street']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_street'])) : '',
            'locality' => isset($_POST['aiseo_org_locality']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_locality'])) : '',
            'region' => isset($_POST['aiseo_org_region']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_region'])) : '',
            'postal' => isset($_POST['aiseo_org_postal']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_postal'])) : '',
            'opening_hours' => isset($_POST['aiseo_org_opening_hours']) && is_string($_POST['aiseo_org_opening_hours']) ? sanitize_textarea_field(wp_unslash($_POST['aiseo_org_opening_hours'])) : '',
            'price_range' => isset($_POST['aiseo_org_price_range']) && is_string($_POST['aiseo_org_price_range']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_price_range'])) : '',
            'longitude' => isset($_POST['aiseo_org_longitude']) && is_string($_POST['aiseo_org_longitude']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_longitude'])) : '',
            'latitude' => isset($_POST['aiseo_org_latitude']) && is_string($_POST['aiseo_org_latitude']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_latitude'])) : '',
            'country' => isset($_POST['aiseo_org_country']) ? sanitize_text_field(wp_unslash($_POST['aiseo_org_country'])) : '',
        );
        update_option('aiseo_organization_details', $org_details);
        update_option('aiseo_default_og_image', isset($_POST['aiseo_default_og_image']) ? absint(wp_unslash($_POST['aiseo_default_og_image'])) : 0);
        $twitter_handle = isset($_POST['aiseo_twitter_site']) ? sanitize_text_field(wp_unslash($_POST['aiseo_twitter_site'])) : '';
        $twitter_handle = ltrim($twitter_handle, '@');
        if ($twitter_handle !== '' && preg_match('/^[A-Za-z0-9_]{1,15}$/', $twitter_handle)) {
            update_option('aiseo_twitter_site', '@' . $twitter_handle);
        } else {
            update_option('aiseo_twitter_site', '');
        }
        $card_default = isset($_POST['aiseo_twitter_card_default']) ? sanitize_key(wp_unslash($_POST['aiseo_twitter_card_default'])) : '';
        if (in_array($card_default, array('summary', 'summary_large_image'), true)) {
            update_option('aiseo_twitter_card_default', $card_default);
        } else {
            delete_option('aiseo_twitter_card_default');
        }
    }

    $news_name = isset($_POST['aiseo_news_publication']) ? sanitize_text_field(wp_unslash($_POST['aiseo_news_publication'])) : '';
    if ($news_name === '') {
        delete_option('aiseo_news_publication');
    } else {
        update_option('aiseo_news_publication', $news_name);
    }
    $news_lang = isset($_POST['aiseo_news_language']) ? sanitize_text_field(wp_unslash($_POST['aiseo_news_language'])) : '';
    $news_lang = AISEO_Sitemap::normalize_news_language($news_lang);
    if ($news_lang === '') {
        delete_option('aiseo_news_language');
    } else {
        update_option('aiseo_news_language', $news_lang);
    }

    if (isset($_POST['aiseo_breadcrumbs_form'])) {
        $breadcrumb_settings = new AISEO_Breadcrumbs();
        $breadcrumb_update = array(
            'show_in_content' => isset($_POST['aiseo_breadcrumbs_in_content']),
            'yoast_compat' => isset($_POST['aiseo_breadcrumbs_yoast_compat']),
        );
        if (isset($_POST['aiseo_breadcrumbs_schema_form'])) {
            $breadcrumb_update['schema_enabled'] = isset($_POST['aiseo_breadcrumbs_schema']);
        }
        if (isset($_POST['aiseo_breadcrumb_separator'])) {
            $breadcrumb_separator = sanitize_text_field(wp_unslash($_POST['aiseo_breadcrumb_separator']));
            if ($breadcrumb_separator !== '') {
                $breadcrumb_update['separator'] = $breadcrumb_separator;
            }
        }
        if (isset($_POST['aiseo_breadcrumb_home'])) {
            $breadcrumb_home = sanitize_text_field(wp_unslash($_POST['aiseo_breadcrumb_home']));
            if ($breadcrumb_home !== '') {
                $breadcrumb_update['home_text'] = $breadcrumb_home;
            }
        }
        $breadcrumb_settings->update_settings($breadcrumb_update);
    }

    if (isset($_POST['aiseo_title_templates_form'])) {
        $title_templates = new AISEO_Title_Templates();
        $title_update = array();
        if (isset($_POST['aiseo_title_separator'])) {
            $separator = sanitize_text_field(wp_unslash($_POST['aiseo_title_separator']));
            if ($separator !== '') {
                $title_update['separator'] = $separator;
            }
        }
        $template_keys = array('post_title', 'page_title', 'category_title', 'tag_title', 'taxonomy_title', 'author_title', 'search_title', 'archive_title', 'date_title', '404_title', 'post_description', 'page_description', 'category_description', 'tag_description', 'taxonomy_description', 'author_description');
        $template_keys = array_merge($template_keys, array_keys($title_templates->scoped_formats('title') + $title_templates->scoped_formats('description')));
        foreach ($template_keys as $template_key) {
            if (isset($_POST['aiseo_template_' . $template_key])) {
                // phpcs:ignore WordPress.Security.ValidatedSanitizedInput.InputNotSanitized -- The template sanitizer preserves supported variables and sanitizes the surrounding text.
                $title_update[$template_key] = AISEO_Title_Templates::sanitize_template(wp_unslash($_POST['aiseo_template_' . $template_key]));
            }
        }
        $title_templates->update_templates($title_update);
        if (current_user_can('manage_options') && isset($_POST['aiseo_title_template_fields']) && is_string($_POST['aiseo_title_template_fields'])) {
            $title_templates->update_public_fields(sanitize_textarea_field(wp_unslash($_POST['aiseo_title_template_fields'])));
        }
    }

    if (isset($_POST['aiseo_rss_form'])) {
        $rss = new AISEO_RSS();
        $rss->update_settings(array(
            'enabled' => isset($_POST['aiseo_rss_enabled']),
            'featured_image' => isset($_POST['aiseo_rss_featured_image']),
            'before_content' => isset($_POST['aiseo_rss_before']) ? wp_kses_post(wp_unslash($_POST['aiseo_rss_before'])) : '',
            'after_content' => isset($_POST['aiseo_rss_after']) ? wp_kses_post(wp_unslash($_POST['aiseo_rss_after'])) : '',
        ));
    }

    if (isset($_POST['aiseo_crawl_form'])) {
        $crawl = new AISEO_Crawl();
        $values = array();
        foreach (array_keys($crawl->get_settings()) as $key) {
            $values[$key] = isset($_POST['aiseo_crawl_' . $key]);
        }
        update_option(AISEO_Crawl::OPTION_KEY, $values);
        $selected = isset($_POST['aiseo_short_taxonomies']) && is_array($_POST['aiseo_short_taxonomies'])
            ? map_deep(wp_unslash($_POST['aiseo_short_taxonomies']), 'sanitize_key') : array();
        update_option(AISEO_Taxonomy_Base::OPTION_KEY, array_values(array_intersect(array_keys(AISEO_Taxonomy_Base::supported()), array_filter($selected, 'is_string'))));
    }

    if (isset($_POST['aiseo_robots_form']) || isset($_POST['aiseo_robots_block_ai_crawlers'])) {
        $robots_settings = new AISEO_Robots();
        $robots_update = array();
        foreach (array(
            'noindex_search_results',
            'noindex_date_archives',
            'noindex_author_archives',
            'noindex_categories',
            'noindex_tags',
            'noindex_attachment_pages',
            'noindex_empty_taxonomies',
            'noindex_paginated',
            'nofollow_external_links',
            'external_links_sponsored',
            'external_links_new_tab',
            'external_links_ugc',
            'block_ai_crawlers',
            'noindex_out_of_stock',
        ) as $robots_key) {
            $robots_update[$robots_key] = isset($_POST['aiseo_robots_' . $robots_key]);
        }
        foreach (array('noindex_post_types', 'noindex_singular_post_types', 'noindex_taxonomies') as $scope) {
            if (isset($_POST['aiseo_robots_scope_' . $scope])) {
                $field = 'aiseo_robots_' . $scope;
                $robots_update[$scope] = isset($_POST[$field]) && is_array($_POST[$field])
                    ? array_filter(map_deep(wp_unslash($_POST[$field]), 'sanitize_key'), 'is_string') : array();
            }
        }
        $robots_update['external_link_exceptions'] = isset($_POST['aiseo_external_link_exceptions']) && is_string($_POST['aiseo_external_link_exceptions'])
            ? sanitize_textarea_field(wp_unslash($_POST['aiseo_external_link_exceptions'])) : '';
        if (isset($_POST['aiseo_attachment_redirect_target'])) {
            $robots_update['attachment_redirect_target'] = sanitize_key(wp_unslash($_POST['aiseo_attachment_redirect_target']));
        }
        $robots_settings->update_settings($robots_update);
        $posted_agents = isset($_POST['aiseo_robots_ai_agents']) && is_array($_POST['aiseo_robots_ai_agents'])
            ? array_map('sanitize_text_field', wp_unslash($_POST['aiseo_robots_ai_agents']))
            : array();
        $robots_settings->save_blocked_ai_crawlers($posted_agents);
        $extra_robots = isset($_POST['aiseo_robots_extra']) ? sanitize_textarea_field(wp_unslash($_POST['aiseo_robots_extra'])) : '';
        $extra_robots = is_string($extra_robots) ? $robots_settings->sanitize_extra_rules($extra_robots) : '';
        if ($extra_robots === '') {
            delete_option('aiseo_robots_extra');
        } else {
            update_option('aiseo_robots_extra', $extra_robots);
        }
    }

    if ($aiseo_key_save_failed || $aiseo_gsc_save_failed) {
        echo '<div class="notice notice-error"><p>' . esc_html__('A credential could not be saved securely. Check OpenSSL and database access, then re-enter the affected credential.', 'seo-wordpress') . '</p></div>';
    }
    if ($aiseo_rank_save_failed) {
        echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html__('Other settings were saved. Check the rank provider credentials in Connections.', 'seo-wordpress') . '</p></div>';
    } elseif (!$aiseo_key_save_failed && !$aiseo_gsc_save_failed) {
        echo '<div class="notice notice-success is-dismissible"><p>' . esc_html__('Settings saved successfully!', 'seo-wordpress') . '</p></div>';
    }
}

// Get current settings (canonical keys with legacy fallback)
$api_key = current_user_can('manage_options') ? AISEO_Helpers::get_api_key() : '';
$model = get_option('aiseo_api_model', get_option('aiseo_model', 'gpt-4o-mini'));

$max_tokens = get_option('aiseo_api_max_tokens', null);
if ($max_tokens === null || $max_tokens === false || $max_tokens === '') {
    $max_tokens = get_option('aiseo_max_tokens', 1000);
}

$temperature = get_option('aiseo_api_temperature', null);
if ($temperature === null || $temperature === false || $temperature === '') {
    $temperature = get_option('aiseo_temperature', 0.7);
}

$cache_ttl = get_option('aiseo_cache_ttl', 86400);

$rate_limit = get_option('aiseo_rate_limit_per_minute', null);
if ($rate_limit === null || $rate_limit === false || $rate_limit === '') {
    $rate_limit = get_option('aiseo_rate_limit', 10);
}

$auto_title = get_option('aiseo_auto_generate_title', '0');
$auto_desc = get_option('aiseo_auto_generate_description', '0');
$enable_schema = get_option('aiseo_enable_schema', '1');
$schema_enabled = !in_array($enable_schema, array(false, 0, '0', ''), true);
$enable_sitemap = get_option('aiseo_enable_sitemap', '1');
$sitemap_enabled = !in_array($enable_sitemap, array(false, 0, '0', ''), true);
$llms_enabled = AISEO_Llms::enabled();
$llms_full_enabled = !in_array(get_option('aiseo_enable_llms_full', '0'), array(false, 0, '0', ''), true);
$schema_aggregation_enabled = !in_array(get_option('aiseo_enable_schema_aggregation', '0'), array(false, 0, '0', ''), true);
$social_tags_enabled = !in_array(get_option('aiseo_enable_social_tags', '1'), array(false, 0, '0', ''), true);
$indexnow_enabled = !in_array(get_option('aiseo_enable_indexnow', '1'), array(false, 0, '0', ''), true);
$enable_404_logging = !in_array(get_option('aiseo_enable_404_logging', '1'), array(false, 0, '0', ''), true);
$enable_logging = get_option('aiseo_enable_logging', '0');
$log_level = get_option('aiseo_log_level', 'error');

$agent_defaults = array(
    'link_headers' => '1',
    'markdown_twins' => '0',
    'accept_markdown' => '0',
    'public_api' => '0',
    'api_fallback' => '0',
    'mcp_server_card' => '0',
    'mcp_endpoint_url' => '',
    'content_signal' => '0',
    'signal_search' => 'yes',
    'signal_ai_input' => 'yes',
    'signal_ai_train' => 'no',
);
if (class_exists('AISEO_Agent_Discovery') && method_exists('AISEO_Agent_Discovery', 'get_settings')) {
    $agent_settings = wp_parse_args(AISEO_Agent_Discovery::get_settings(), $agent_defaults);
} else {
    $raw_agent_option = get_option('aiseo_agent_settings', array());
    $agent_settings = wp_parse_args(is_array($raw_agent_option) ? $raw_agent_option : array(), $agent_defaults);
}
$agent_link_headers = !in_array($agent_settings['link_headers'], array(false, 0, '0', ''), true);
$agent_markdown_twins = !in_array($agent_settings['markdown_twins'], array(false, 0, '0', ''), true);
$agent_accept_markdown = !in_array($agent_settings['accept_markdown'], array(false, 0, '0', ''), true);
$agent_mcp_server_card = !in_array($agent_settings['mcp_server_card'], array(false, 0, '0', ''), true);
$agent_mcp_endpoint_url = is_string($agent_settings['mcp_endpoint_url']) ? $agent_settings['mcp_endpoint_url'] : '';
$agent_content_signal = !in_array($agent_settings['content_signal'], array(false, 0, '0', ''), true);
$agent_signal_search = is_string($agent_settings['signal_search']) ? $agent_settings['signal_search'] : '';
$agent_signal_ai_input = is_string($agent_settings['signal_ai_input']) ? $agent_settings['signal_ai_input'] : '';
$agent_signal_ai_train = is_string($agent_settings['signal_ai_train']) ? $agent_settings['signal_ai_train'] : '';

$wp_ai_ready = class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready();
$connectors_url = (class_exists('AISEO_WP_AI') && method_exists('AISEO_WP_AI', 'connectors_url')) ? AISEO_WP_AI::connectors_url() : '';

// Get homepage SEO settings
$homepage_seo = new AISEO_Homepage_SEO();
$homepage_settings = $homepage_seo->get_settings();

// Get webmaster verification codes
$webmaster = new AISEO_Webmaster();
$verification_codes = $webmaster->get_verification_codes();

// Get analytics settings
$analytics = new AISEO_Analytics();
$analytics_settings = $analytics->get_settings();

$site_name = get_bloginfo('name');
$site_tagline = get_bloginfo('description');
$display_host = (string) wp_parse_url(home_url('/'), PHP_URL_HOST);

$render_switch = static function ($name, $title, $checked, $desc = '', $id = '') {
    $input_id = $id !== '' ? $id : $name;
    ?>
    <div class="aiseo-form-group">
        <label class="aiseo-switch-row" for="<?php echo esc_attr($input_id); ?>">
            <span class="aiseo-switch-copy">
                <strong><?php echo esc_html($title); ?></strong>
                <?php if ($desc !== '') : ?>
                    <span><?php echo esc_html($desc); ?></span>
                <?php endif; ?>
            </span>
            <span class="aiseo-switch">
                <input type="checkbox" id="<?php echo esc_attr($input_id); ?>" name="<?php echo esc_attr($name); ?>" value="1" <?php checked($checked); ?> />
                <span class="aiseo-switch-track" aria-hidden="true"></span>
            </span>
        </label>
    </div>
    <?php
};
?>

<div class="aiseo-settings">
    <?php
    $aiseo_settings_groups = array(
        'general' => array(
            'label' => __('General & AI', 'seo-wordpress'),
            'icon' => 'dashicons-admin-settings',
            'anchor' => 'aiseo-settings-api',
        ),
        'appearance' => array(
            'label' => __('Search Appearance', 'seo-wordpress'),
            'icon' => 'dashicons-visibility',
            'anchor' => 'aiseo-settings-appearance',
        ),
        'social' => array(
            'label' => __('Social & Schema', 'seo-wordpress'),
            'icon' => 'dashicons-share',
            'anchor' => 'aiseo-settings-organisation',
        ),
        'connections' => array(
            'label' => __('Connections', 'seo-wordpress'),
            'icon' => 'dashicons-admin-plugins',
            'anchor' => 'aiseo-settings-gsc',
        ),
        'security' => array(
            'label' => __('Security & Access', 'seo-wordpress'),
            'icon' => 'dashicons-shield',
            'anchor' => 'aiseo-settings-security',
        ),
    );
    ?>
    <aside class="aiseo-settings-sidebar">
        <div class="aiseo-settings-search-wrap">
            <label for="aiseo-settings-search" class="screen-reader-text"><?php esc_html_e('Search settings', 'seo-wordpress'); ?></label>
            <input type="search" id="aiseo-settings-search" class="aiseo-settings-search" placeholder="<?php esc_attr_e('Search settings...', 'seo-wordpress'); ?>" autocomplete="off" />
        </div>
        <nav class="aiseo-settings-nav" role="tablist" aria-label="<?php esc_attr_e('Settings sections', 'seo-wordpress'); ?>">
            <?php
            $first_group = true;
            foreach ($aiseo_settings_groups as $group_key => $group) :
                ?>
                <a
                    href="<?php echo esc_url('#' . $group['anchor']); ?>"
                    id="<?php echo esc_attr('aiseo-settings-tab-' . $group_key); ?>"
                    class="aiseo-settings-nav-item<?php echo $first_group ? ' is-active' : ''; ?>"
                    data-group="<?php echo esc_attr($group_key); ?>"
                    role="tab"
                    aria-selected="<?php echo $first_group ? 'true' : 'false'; ?>"
                    aria-controls="<?php echo esc_attr($group['anchor']); ?>"
                    tabindex="<?php echo $first_group ? '0' : '-1'; ?>"
                >
                    <span class="dashicons <?php echo esc_attr($group['icon']); ?>" aria-hidden="true"></span>
                    <span><?php echo esc_html($group['label']); ?></span>
                </a>
                <?php
                $first_group = false;
            endforeach;
            ?>
        </nav>
        <button type="button" class="aiseo-settings-show-all" id="aiseo-settings-show-all" aria-pressed="false">
            <?php esc_html_e('Show all sections', 'seo-wordpress'); ?>
        </button>
    </aside>
    <form method="post" action="" class="aiseo-settings-form" id="aiseo-settings-form">
        <?php wp_nonce_field('aiseo_settings_nonce', 'aiseo_settings_nonce'); ?>
        <p id="aiseo-settings-search-empty" class="aiseo-muted" hidden><?php esc_html_e('No matching settings found. Try another keyword.', 'seo-wordpress'); ?></p>

        <!-- API Settings -->
        <div class="aiseo-form-section" id="aiseo-settings-api" data-section-group="general" role="tabpanel" aria-labelledby="aiseo-settings-tab-general">
            <h2 class="aiseo-section-title"><?php esc_html_e('API Settings', 'seo-wordpress'); ?></h2>

            <?php if ($connectors_url !== '' && current_user_can('manage_options')) : ?>
                <div class="aiseo-inline-callout aiseo-callout-info aiseo-mb-20">
                    <div class="aiseo-callout-copy">
                        <strong>
                            <?php
                            if ($wp_ai_ready) {
                                esc_html_e('WordPress 7.0 AI Connectors active', 'seo-wordpress');
                            } else {
                                esc_html_e('WordPress 7.0 AI Connectors available', 'seo-wordpress');
                            }
                            ?>
                        </strong>
                        <p>
                            <?php
                            if ($wp_ai_ready) {
                                esc_html_e('AI generation uses your configured WordPress Connectors first. An OpenAI API key below is optional.', 'seo-wordpress');
                            } else {
                                esc_html_e('Connect OpenAI, Anthropic, or Gemini natively in WordPress Connectors, or enter an OpenAI API key below.', 'seo-wordpress');
                            }
                            ?>
                        </p>
                    </div>
                    <div class="aiseo-callout-actions">
                        <a href="<?php echo esc_url($connectors_url); ?>" class="button button-secondary">
                            <?php esc_html_e('Open Settings → Connectors', 'seo-wordpress'); ?>
                        </a>
                    </div>
                </div>
            <?php endif; ?>

            <?php if (current_user_can('manage_options')) : ?>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_api_key">
                    <?php esc_html_e('OpenAI API Key', 'seo-wordpress'); ?>
                    <?php if (!$wp_ai_ready) : ?>
                        <span class="required">*</span>
                    <?php endif; ?>
                </label>
                <input type="password"
                       id="aiseo_api_key"
                       name="aiseo_api_key"
                       value="<?php echo esc_attr($api_key ? str_repeat('*', 20) : ''); ?>"
                       class="large-text"
                       placeholder="sk-..." />
                <span class="aiseo-form-description">
                    <?php if ($wp_ai_ready) : ?>
                        <?php esc_html_e('WordPress 7.0 Connectors are active, so this key is optional. Generation uses Settings → Connectors first.', 'seo-wordpress'); ?>
                    <?php else : ?>
                        <?php esc_html_e('Get your API key from', 'seo-wordpress'); ?>
                        <a href="https://platform.openai.com/api-keys" target="_blank" rel="noopener noreferrer"><?php esc_html_e('OpenAI Platform', 'seo-wordpress'); ?></a>.
                        <?php esc_html_e('On WordPress 7.0 or later you can use Settings → Connectors instead.', 'seo-wordpress'); ?>
                    <?php endif; ?>
                </span>
            </div>

            <?php else : ?>
                <p class="description"><?php esc_html_e('A site administrator can manage the provider key.', 'seo-wordpress'); ?></p>
            <?php endif; ?>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_model"><?php esc_html_e('AI Model', 'seo-wordpress'); ?></label>
                <select id="aiseo_model" name="aiseo_model" class="regular-text">
                    <option value="gpt-4o-mini" <?php selected($model, 'gpt-4o-mini'); ?>><?php esc_html_e('GPT-4o Mini (Recommended)', 'seo-wordpress'); ?></option>
                    <option value="gpt-4o" <?php selected($model, 'gpt-4o'); ?>>GPT-4o</option>
                    <option value="gpt-4" <?php selected($model, 'gpt-4'); ?>>GPT-4</option>
                    <option value="gpt-3.5-turbo" <?php selected($model, 'gpt-3.5-turbo'); ?>>GPT-3.5 Turbo</option>
                </select>
                <span class="aiseo-form-description"><?php esc_html_e('GPT-4o-mini offers the best balance of speed and quality', 'seo-wordpress'); ?></span>
            </div>

            <div class="aiseo-form-group aiseo-advanced-only">
                <label class="aiseo-form-label" for="aiseo_max_tokens"><?php esc_html_e('Max Tokens', 'seo-wordpress'); ?></label>
                <input type="number"
                       id="aiseo_max_tokens"
                       name="aiseo_max_tokens"
                       value="<?php echo esc_attr((string) $max_tokens); ?>"
                       class="small-text"
                       min="100"
                       max="4000" />
                <span class="aiseo-form-description"><?php esc_html_e('Maximum tokens per API request (100-4000)', 'seo-wordpress'); ?></span>
            </div>

            <div class="aiseo-form-group aiseo-advanced-only">
                <label class="aiseo-form-label" for="aiseo_temperature"><?php esc_html_e('Temperature', 'seo-wordpress'); ?></label>
                <input type="number"
                       id="aiseo_temperature"
                       name="aiseo_temperature"
                       value="<?php echo esc_attr((string) $temperature); ?>"
                       class="small-text"
                       min="0"
                       max="2"
                       step="0.1" />
                <span class="aiseo-form-description"><?php esc_html_e('Controls randomness: 0 = focused, 2 = creative (0-2)', 'seo-wordpress'); ?></span>
            </div>
        </div>

        <!-- Performance Settings -->
        <div class="aiseo-form-section aiseo-advanced-only" id="aiseo-settings-performance" data-section-group="general" role="tabpanel" aria-labelledby="aiseo-settings-tab-general">
            <h2 class="aiseo-section-title"><?php esc_html_e('Performance', 'seo-wordpress'); ?></h2>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_cache_ttl"><?php esc_html_e('Cache TTL (seconds)', 'seo-wordpress'); ?></label>
                <input type="number"
                       id="aiseo_cache_ttl"
                       name="aiseo_cache_ttl"
                       value="<?php echo esc_attr((string) $cache_ttl); ?>"
                       class="small-text"
                       min="3600" />
                <span class="aiseo-form-description"><?php esc_html_e('How long to cache AI responses (default: 86400 = 24 hours)', 'seo-wordpress'); ?></span>
            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_rate_limit"><?php esc_html_e('Rate Limit (requests/minute)', 'seo-wordpress'); ?></label>
                <input type="number"
                       id="aiseo_rate_limit"
                       name="aiseo_rate_limit"
                       value="<?php echo esc_attr((string) $rate_limit); ?>"
                       class="small-text"
                       min="1"
                       max="60" />
                <span class="aiseo-form-description"><?php esc_html_e('Maximum API requests per minute (default: 10)', 'seo-wordpress'); ?></span>
            </div>

            <div class="aiseo-form-group">
                <button type="button" id="aiseo-clear-cache" class="button button-secondary">
                    <span class="dashicons dashicons-trash" aria-hidden="true"></span>
                    <?php esc_html_e('Clear All Caches', 'seo-wordpress'); ?>
                </button>
            </div>
        </div>

        <!-- Feature Toggles -->
        <div class="aiseo-form-section" id="aiseo-settings-features" data-section-group="general" role="tabpanel" aria-labelledby="aiseo-settings-tab-general">
            <h2 class="aiseo-section-title"><?php esc_html_e('Features', 'seo-wordpress'); ?></h2>

            <?php
            $render_switch(
                'aiseo_auto_generate_title',
                __('Fill empty SEO titles from the title format when a post is saved', 'seo-wordpress'),
                $auto_title === '1'
            );
            $render_switch(
                'aiseo_auto_generate_description',
                __('Fill empty meta descriptions from the description format when a post is saved', 'seo-wordpress'),
                $auto_desc === '1'
            );
            $render_switch(
                'aiseo_enable_schema',
                __('Enable Schema Markup (JSON-LD)', 'seo-wordpress'),
                $schema_enabled
            );
            $render_switch(
                'aiseo_enable_schema_aggregation',
                __('Publish a site-wide schema map at /aiseo-schema.json for AI systems', 'seo-wordpress'),
                $schema_aggregation_enabled,
                __('Off by default. Only public, indexable posts are included, with Organisation and WebSite nodes deduplicated.', 'seo-wordpress')
            );
            $render_switch(
                'aiseo_enable_social_tags',
                __('Output Open Graph and X card tags', 'seo-wordpress'),
                $social_tags_enabled,
                __('Turn this off if another plugin already prints social tags, to avoid duplicates.', 'seo-wordpress')
            );
            $render_switch(
                'aiseo_enable_sitemap',
                __('Enable XML Sitemap', 'seo-wordpress'),
                $sitemap_enabled,
                __('Add an HTML sitemap to a page with the shortcode [aiseo_html_sitemap].', 'seo-wordpress')
            );
            ?>
            <div class="aiseo-conditional-group" data-depends-on="aiseo_enable_sitemap"<?php echo !$sitemap_enabled ? ' hidden' : ''; ?>>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_news_publication"><?php esc_html_e('Google News publication name', 'seo-wordpress'); ?></label>
                    <input type="text" name="aiseo_news_publication" id="aiseo_news_publication" class="regular-text" value="<?php echo esc_attr((string) get_option('aiseo_news_publication', '')); ?>" placeholder="<?php echo esc_attr($site_name); ?>" />
                </div>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_news_language"><?php esc_html_e('Google News language', 'seo-wordpress'); ?></label>
                    <input type="text" name="aiseo_news_language" id="aiseo_news_language" class="small-text" value="<?php echo esc_attr(AISEO_Sitemap::normalize_news_language(get_option('aiseo_news_language'))); ?>" placeholder="<?php echo esc_attr(AISEO_Sitemap::default_news_language()); ?>" />
                    <p class="description"><?php esc_html_e('Use a language code such as en or pt. For Chinese, use zh-cn or zh-tw. Leave empty to use the site language.', 'seo-wordpress'); ?></p>
                </div>
            </div>

            <?php
            $render_switch(
                'aiseo_enable_llms',
                __('Publish llms.txt for AI assistants', 'seo-wordpress'),
                $llms_enabled
            );
            $llms_types_saved = (new AISEO_Llms())->included_post_types();
            $llms_type_objects = array_filter(get_post_types(array('public' => true), 'objects'), 'is_post_type_viewable');
            unset($llms_type_objects['attachment']);
            $llms_limit = absint(get_option('aiseo_llms_limit', 100));
            if ($llms_limit < 1) {
                $llms_limit = 100;
            }
            $llms_extra = get_option('aiseo_llms_extra', '');
            if (!is_string($llms_extra)) {
                $llms_extra = '';
            }
            ?>
            <div class="aiseo-conditional-group" data-depends-on="aiseo_enable_llms"<?php echo !$llms_enabled ? ' hidden' : ''; ?>>
                <div class="aiseo-form-group aiseo-llms-options">
                    <p class="aiseo-form-label"><?php esc_html_e('Include in llms.txt', 'seo-wordpress'); ?></p>
                    <?php foreach ($llms_type_objects as $llms_type => $llms_object) : ?>
                        <label class="aiseo-checkbox-stack">
                            <input type="checkbox" name="aiseo_llms_types[]" value="<?php echo esc_attr($llms_type); ?>" <?php checked(in_array($llms_type, $llms_types_saved, true)); ?> />
                            <?php echo esc_html($llms_object->labels->name); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_llms_limit"><?php esc_html_e('Maximum items per type', 'seo-wordpress'); ?></label>
                    <input type="number" name="aiseo_llms_limit" id="aiseo_llms_limit" value="<?php echo esc_attr((string) $llms_limit); ?>" min="1" max="500" class="small-text" />
                </div>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_llms_extra"><?php esc_html_e('Extra text at the top of llms.txt', 'seo-wordpress'); ?></label>
                    <textarea name="aiseo_llms_extra" id="aiseo_llms_extra" class="large-text" rows="4"><?php echo esc_textarea($llms_extra); ?></textarea>
                </div>
                <?php
                $render_switch(
                    'aiseo_enable_llms_full',
                    __('Also publish llms-full.txt with longer excerpts', 'seo-wordpress'),
                    $llms_full_enabled
                );
                ?>
            </div>

            <?php
            $render_switch(
                'aiseo_enable_indexnow',
                __('Notify IndexNow when a post or page is published', 'seo-wordpress'),
                $indexnow_enabled
            );
            $render_switch(
                'aiseo_enable_404_logging',
                __('Log 404 errors for monitoring and redirect suggestions', 'seo-wordpress'),
                $enable_404_logging,
                __('Static assets and common bot probes are skipped automatically. Logs older than 30 days are pruned weekly.', 'seo-wordpress')
            );
            ?>

            <div class="aiseo-form-group">
                <p class="aiseo-form-label"><?php esc_html_e('AI assistants (MCP)', 'seo-wordpress'); ?></p>
                <?php if (class_exists('AISEO_Abilities') && AISEO_Abilities::is_supported()) : ?>
                    <p class="description">
                        <?php esc_html_e('This site is on WordPress 6.9 or later. Praison AI SEO registers abilities for site SEO status, listing, updating, and generating post SEO fields, IndexNow, plus sitemap and llms.txt resources. Assistants use the signed-in user’s capabilities. They do not invent search rankings.', 'seo-wordpress'); ?>
                    </p>
                    <p class="description">
                        <code><?php echo esc_html(AISEO_Abilities::rest_list_url()); ?></code>
                    </p>
                    <?php if (AISEO_Abilities::adapter_is_active()) : ?>
                        <p class="description">
                            <?php esc_html_e('Official MCP Adapter is active. Point Claude, Cursor, or ChatGPT at:', 'seo-wordpress'); ?>
                            <code><?php echo esc_html(AISEO_Abilities::adapter_endpoint()); ?></code>
                        </p>
                    <?php else : ?>
                        <p class="description">
                            <?php esc_html_e('Install the official WordPress MCP Adapter plugin to expose these abilities as MCP tools on /wp-json/mcp/mcp-adapter-default-server.', 'seo-wordpress'); ?>
                        </p>
                    <?php endif; ?>
                <?php else : ?>
                    <p class="description">
                        <?php esc_html_e('WordPress 6.9 or later is required for MCP abilities. This site will register them automatically after you update WordPress.', 'seo-wordpress'); ?>
                    </p>
                <?php endif; ?>
            </div>

            <input type="hidden" name="aiseo_agent_settings_form" value="1" />
            <details class="aiseo-cli-hint" id="aiseo-agent-discovery-settings" open>
                <summary><?php esc_html_e('AI Agent Discovery & Dual-Surface Markdown', 'seo-wordpress'); ?></summary>
                <p><a href="<?php echo esc_url('https://seo.praison.ai/docs/integrations/agent-discovery-setup'); ?>"><?php esc_html_e('Agent discovery setup and cache checks', 'seo-wordpress'); ?></a></p>
                <?php if (AISEO_Agent_Discovery::has_unmapped_membership_rules()) : ?>
                    <p class="description"><?php esc_html_e('A membership plugin is active. Public agent tools omit post content unless a site-specific integration verifies access for signed-out visitors.', 'seo-wordpress'); ?></p>
                <?php endif; ?>
                <?php
                $aiseo_home_dir = get_home_path();
                $aiseo_shadowing = array();
                foreach (array('llms.txt', 'robots.txt') as $aiseo_static_file) {
                    if (is_file(trailingslashit($aiseo_home_dir) . $aiseo_static_file)) {
                        $aiseo_shadowing[] = $aiseo_static_file;
                    }
                }
                if ($aiseo_shadowing) :
                    ?>
                    <p class="description"><?php echo esc_html(sprintf(
                        /* translators: %s: names of existing static files. */
                        __('The site directory contains %s. Check whether your web server serves these files before WordPress can generate their responses.', 'seo-wordpress'),
                        implode(', ', $aiseo_shadowing)
                    )); ?></p>
                <?php endif; ?>
                <?php if ((defined('WP_CACHE') && WP_CACHE && is_file(WP_CONTENT_DIR . '/advanced-cache.php')) || isset($_SERVER['HTTP_CF_RAY'])) : ?>
                    <p class="description"><?php esc_html_e('A page-cache or proxy signal was detected. Verify the signed-out responses through your public hostname before enabling same-URL Markdown.', 'seo-wordpress'); ?></p>
                <?php endif; ?>

                <?php
                $render_switch(
                    'aiseo_agent_link_headers',
                    __('HTTP Link: discovery headers', 'seo-wordpress'),
                    $agent_link_headers,
                    __('Advertises enabled /llms.txt, .md mirrors, and MCP card via RFC 8288 Link headers (max 1 KB).', 'seo-wordpress')
                );
                $render_switch(
                    'aiseo_agent_markdown_twins',
                    __('Per-post Markdown twins (/*.md, /index.md)', 'seo-wordpress'),
                    $agent_markdown_twins,
                    __('Serves clean YAML-frontmatter Markdown on separate .md URLs (X-Robots-Tag: noindex, Link: <canonical>; rel="canonical", respects noindex, WooCommerce, and paywalls).', 'seo-wordpress')
                );
                if (current_user_can('manage_options')) {
                    $render_switch(
                        'aiseo_agent_public_api',
                        __('Public read-only API and MCP tools', 'seo-wordpress'),
                        $agent_settings['public_api'] === '1',
                        __('Allow anonymous clients to list public site resources and recent eligible posts. Publishes /openapi.json, /api/praison-seo/, /.well-known/agent-skills/ and /.well-known/mcp independently of WordPress REST authentication. Leave off for restricted sites.', 'seo-wordpress')
                    );
                    if (!function_exists('get_privacy_policy_url') || !get_privacy_policy_url()) {
                        echo '<p class="description"><a href="' . esc_url(admin_url('options-privacy.php')) . '">' . esc_html__('Review your public privacy policy in WordPress before enabling anonymous discovery.', 'seo-wordpress') . '</a></p>';
                    }
                    $render_switch(
                        'aiseo_agent_api_fallback',
                        __('Use unclaimed /api paths', 'seo-wordpress'),
                        $agent_settings['api_fallback'] === '1',
                        __('Requires the public API. Send /api visitors to the guide and return JSON errors for missing paths under /api/. Leave off if another service owns that namespace.', 'seo-wordpress')
                    );
                    $render_switch(
                        'aiseo_agent_mcp_server_card',
                        __('MCP Server Card (/.well-known/mcp/server-card.json)', 'seo-wordpress'),
                        $agent_mcp_server_card,
                        __('Publishes a discovery card for MCP clients. Auto-detects wordpress/mcp-adapter when active.', 'seo-wordpress')
                    );
                    $mcp_adapter_active = class_exists('AISEO_Abilities') && AISEO_Abilities::adapter_is_active();
                    $mcp_detected_endpoint = $mcp_adapter_active ? AISEO_Abilities::adapter_endpoint() : '';
                    ?>
                    <div class="aiseo-conditional-group" data-depends-on="aiseo_agent_mcp_server_card"<?php echo !$agent_mcp_server_card ? ' hidden' : ''; ?>>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo_agent_mcp_endpoint_url"><?php esc_html_e('Custom MCP HTTPS endpoint URL', 'seo-wordpress'); ?></label>
                            <input type="url"
                                   id="aiseo_agent_mcp_endpoint_url"
                                   name="aiseo_agent_mcp_endpoint_url"
                                   class="large-text"
                                   value="<?php echo esc_attr($agent_mcp_endpoint_url); ?>"
                                   placeholder="<?php echo esc_attr($mcp_detected_endpoint !== '' ? $mcp_detected_endpoint : 'https://example.com/wp-json/mcp/mcp-adapter-default-server'); ?>" />
                            <p class="description">
                                <?php if ($mcp_adapter_active) : ?>
                                    <?php esc_html_e('Leave empty to use the auto-detected WordPress MCP Adapter endpoint:', 'seo-wordpress'); ?>
                                    <code><?php echo esc_html($mcp_detected_endpoint); ?></code>
                                <?php else : ?>
                                    <?php esc_html_e('Leave empty to use the public read-only tools when enabled, or enter a public HTTPS address without credentials, fragments or query parameters other than rest_route.', 'seo-wordpress'); ?>
                                <?php endif; ?>
                            </p>
                        </div>
                    </div>
                    <?php
                }
                $render_switch(
                    'aiseo_agent_accept_markdown',
                    __('Same-URL Accept: text/markdown negotiation (Experimental)', 'seo-wordpress'),
                    $agent_accept_markdown,
                    __('Serves Markdown for the homepage, eligible articles and missing pages when a client requests text/markdown.', 'seo-wordpress')
                );
                ?>
                <div class="aiseo-alert aiseo-alert-warning aiseo-notice-warn">
                    <p><?php esc_html_e('Use separate Markdown URLs when your cache cannot vary by Accept. For same-URL Markdown, bypass the cache on requests that accept text/markdown and confirm both formats through the public hostname.', 'seo-wordpress'); ?></p>
                </div>
            </details>
        </div>

        <div class="aiseo-form-section" data-section-group="appearance" role="tabpanel" aria-labelledby="aiseo-settings-tab-appearance">
            <h2 class="aiseo-section-title"><?php esc_html_e('Crawl cleanup', 'seo-wordpress'); ?></h2>
            <input type="hidden" name="aiseo_crawl_form" value="1" />
            <?php
            $crawl_settings = (new AISEO_Crawl())->get_settings();
            $crawl_labels = array(
                'remove_shortlink' => __('Remove shortlink tags and headers', 'seo-wordpress'),
                'remove_rsd' => __('Remove Really Simple Discovery links', 'seo-wordpress'),
                'remove_wlw' => __('Remove Windows Live Writer links', 'seo-wordpress'),
                'remove_generator' => __('Remove generator tags', 'seo-wordpress'),
                'remove_emoji' => __('Remove emoji scripts and styles', 'seo-wordpress'),
                'remove_oembed' => __('Remove oEmbed discovery links and host script', 'seo-wordpress'),
                'remove_rest_link' => __('Remove REST API discovery links', 'seo-wordpress'),
                'remove_replytocom' => __('Redirect comment reply parameters when threaded comments are off', 'seo-wordpress'),
            );
            foreach ($crawl_labels as $key => $label) {
                $render_switch('aiseo_crawl_' . $key, $label, !empty($crawl_settings[$key]));
            }
            ?>
            <fieldset><legend><?php esc_html_e('Remove the URL base for these taxonomies', 'seo-wordpress'); ?></legend>
            <?php $short_taxonomies = AISEO_Taxonomy_Base::selected(); ?>
            <?php foreach (AISEO_Taxonomy_Base::supported() as $name => $type) : ?>
                <label><input type="checkbox" name="aiseo_short_taxonomies[]" value="<?php echo esc_attr($name); ?>" <?php checked(in_array($name, $short_taxonomies, true)); ?> /> <?php echo esc_html($type->labels->name); ?></label>
            <?php endforeach; ?>
            </fieldset>
        </div>

        <!-- RSS -->
        <?php $rss_settings = (new AISEO_RSS())->get_settings(); ?>
        <div class="aiseo-form-section aiseo-advanced-only" id="aiseo-settings-rss" data-section-group="appearance" role="tabpanel" aria-labelledby="aiseo-settings-tab-appearance">
            <h2 class="aiseo-section-title"><?php esc_html_e('RSS feed', 'seo-wordpress'); ?></h2>
            <input type="hidden" name="aiseo_rss_form" value="1" />
            <?php
            $render_switch('aiseo_rss_featured_image', __('Include featured images in RSS items and Media RSS', 'seo-wordpress'), !empty($rss_settings['featured_image']));
            $render_switch(
                'aiseo_rss_enabled',
                __('Add text before or after each post in the RSS feed', 'seo-wordpress'),
                !empty($rss_settings['enabled'])
            );
            ?>
            <div class="aiseo-conditional-group" data-depends-on="aiseo_rss_enabled"<?php echo empty($rss_settings['enabled']) ? ' hidden' : ''; ?>>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_rss_before"><?php esc_html_e('Before each post', 'seo-wordpress'); ?></label>
                    <textarea name="aiseo_rss_before" id="aiseo_rss_before" class="large-text" rows="3"><?php echo esc_textarea($rss_settings['before_content']); ?></textarea>
                </div>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_rss_after"><?php esc_html_e('After each post', 'seo-wordpress'); ?></label>
                    <textarea name="aiseo_rss_after" id="aiseo_rss_after" class="large-text" rows="3"><?php echo esc_textarea($rss_settings['after_content']); ?></textarea>
                    <p class="description"><?php echo esc_html__('Placeholders:', 'seo-wordpress'); ?> %post_title%, %post_url%, %post_author%, %site_name%, %site_url%. <?php esc_html_e('The feed is unchanged until this is switched on.', 'seo-wordpress'); ?></p>
                </div>
            </div>
        </div>

        <!-- Search appearance -->
        <?php
        $robots_controller = new AISEO_Robots();
        $robots_settings = $robots_controller->get_settings();
        ?>
        <div class="aiseo-form-section" id="aiseo-settings-appearance" data-section-group="appearance" role="tabpanel" aria-labelledby="aiseo-settings-tab-appearance">
            <h2 class="aiseo-section-title"><?php esc_html_e('Search appearance', 'seo-wordpress'); ?></h2>
            <input type="hidden" name="aiseo_robots_form" value="1" />
            <p class="description"><?php esc_html_e('Search results and date archives stay out of the index unless you change that here. Individual entries can also be marked noindex from their edit screens.', 'seo-wordpress'); ?></p>
            <?php
            $robots_choices = array(
                'noindex_search_results' => __('Noindex search results', 'seo-wordpress'),
                'noindex_date_archives' => __('Noindex date archives', 'seo-wordpress'),
                'noindex_author_archives' => __('Noindex author archives', 'seo-wordpress'),
                'noindex_categories' => __('Noindex category archives', 'seo-wordpress'),
                'noindex_tags' => __('Noindex tag archives', 'seo-wordpress'),
                'noindex_attachment_pages' => __('Redirect attachment pages', 'seo-wordpress'),
                'noindex_empty_taxonomies' => __('Noindex empty taxonomy archives', 'seo-wordpress'),
                'noindex_paginated' => __('Noindex paginated archives', 'seo-wordpress'),
                'nofollow_external_links' => __('Add nofollow to external links in content', 'seo-wordpress'),
                'external_links_sponsored' => __('Mark external links as sponsored', 'seo-wordpress'),
                'external_links_new_tab' => __('Open external links in a new tab', 'seo-wordpress'),
                'external_links_ugc' => __('Mark external comment links as user-generated', 'seo-wordpress'),
                'block_ai_crawlers' => __('Block known AI training crawlers in robots.txt', 'seo-wordpress'),
                'noindex_out_of_stock' => __('Noindex out-of-stock WooCommerce products (also omits them from the XML sitemap)', 'seo-wordpress'),
            );
            foreach ($robots_choices as $robots_key => $robots_label) {
                $render_switch(
                    'aiseo_robots_' . $robots_key,
                    $robots_label,
                    !empty($robots_settings[$robots_key])
                );
            }
            ?>
            <div class="aiseo-form-group" data-depends-on="aiseo_robots_noindex_attachment_pages"<?php echo empty($robots_settings['noindex_attachment_pages']) ? ' hidden' : ''; ?>>
                <label class="aiseo-form-label" for="aiseo_attachment_redirect_target"><?php esc_html_e('Attachment redirect destination', 'seo-wordpress'); ?></label>
                <select name="aiseo_attachment_redirect_target" id="aiseo_attachment_redirect_target">
                    <option value="parent" <?php selected($robots_settings['attachment_redirect_target'], 'parent'); ?>><?php esc_html_e('Parent post, then media file', 'seo-wordpress'); ?></option>
                    <option value="file" <?php selected($robots_settings['attachment_redirect_target'], 'file'); ?>><?php esc_html_e('Media file', 'seo-wordpress'); ?></option>
                </select>
            </div>
            <?php foreach (array(
                'noindex_post_types' => __('Content types and their archives to noindex', 'seo-wordpress'),
                'noindex_singular_post_types' => __('Individual items to noindex by content type', 'seo-wordpress'),
                'noindex_taxonomies' => __('Taxonomy archives to noindex', 'seo-wordpress'),
            ) as $scope => $scope_label) : ?>
                <?php $choices = AISEO_Robots::indexing_choices($scope); ?>
                <?php if ($choices) : ?>
                    <fieldset class="aiseo-form-group">
                        <legend class="aiseo-form-label"><?php echo esc_html($scope_label); ?></legend>
                        <input type="hidden" name="<?php echo esc_attr('aiseo_robots_scope_' . $scope); ?>" value="1" />
                        <?php foreach ($choices as $slug => $label) : ?>
                            <label>
                                <input type="checkbox" name="<?php echo esc_attr('aiseo_robots_' . $scope); ?>[]" value="<?php echo esc_attr($slug); ?>" <?php checked(in_array($slug, (array) $robots_settings[$scope], true)); ?> />
                                <?php echo esc_html($label); ?>
                            </label>
                        <?php endforeach; ?>
                    </fieldset>
                <?php endif; ?>
            <?php endforeach; ?>
            <label for="aiseo_external_link_exceptions"><?php esc_html_e('Domains excluded from external link settings (one per line)', 'seo-wordpress'); ?></label>
            <textarea class="large-text" id="aiseo_external_link_exceptions" name="aiseo_external_link_exceptions" rows="2"><?php echo esc_textarea($robots_settings['external_link_exceptions']); ?></textarea>
            <div class="aiseo-conditional-group" data-depends-on="aiseo_robots_block_ai_crawlers"<?php echo empty($robots_settings['block_ai_crawlers']) ? ' hidden' : ''; ?>>
                <div class="aiseo-form-group aiseo-ai-crawler-list">
                    <p class="aiseo-form-label"><?php esc_html_e('AI crawlers to block', 'seo-wordpress'); ?></p>
                    <p class="description"><?php esc_html_e('Used when the option above is on. Leave all ticked to block the full list, like Yoast’s AI bot blocker.', 'seo-wordpress'); ?></p>
                    <?php
                    $blocked_agents = $robots_controller->get_blocked_ai_crawlers();
                    foreach ($robots_controller->get_known_ai_crawlers() as $agent_name) :
                        ?>
                        <label class="aiseo-inline-check">
                            <input type="checkbox" name="aiseo_robots_ai_agents[]" value="<?php echo esc_attr($agent_name); ?>" <?php checked(in_array($agent_name, $blocked_agents, true)); ?> />
                            <?php echo esc_html($agent_name); ?>
                        </label>
                    <?php endforeach; ?>
                </div>
            </div>
            <div class="aiseo-advanced-only">
                <?php
                $render_switch(
                    'aiseo_agent_content_signal',
                    __('Content-Signal (robots.txt)', 'seo-wordpress'),
                    $agent_content_signal,
                    __('Adds a Content-Signal directive to robots.txt declaring preferences for search, AI input/grounding, and AI training.', 'seo-wordpress')
                );
                $signal_options = array(
                    'yes' => __('Yes', 'seo-wordpress'),
                    'no' => __('No', 'seo-wordpress'),
                    '' => __('Unset', 'seo-wordpress'),
                );
                ?>
                <div class="aiseo-conditional-group" data-depends-on="aiseo_agent_content_signal"<?php echo !$agent_content_signal ? ' hidden' : ''; ?>>
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_agent_signal_search"><?php esc_html_e('Content-Signal: search', 'seo-wordpress'); ?></label>
                        <select name="aiseo_agent_signal_search" id="aiseo_agent_signal_search" class="regular-text">
                            <?php foreach ($signal_options as $sig_val => $sig_label) : ?>
                                <option value="<?php echo esc_attr($sig_val); ?>" <?php selected($agent_signal_search, $sig_val); ?>><?php echo esc_html($sig_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_agent_signal_ai_input"><?php esc_html_e('Content-Signal: ai-input', 'seo-wordpress'); ?></label>
                        <select name="aiseo_agent_signal_ai_input" id="aiseo_agent_signal_ai_input" class="regular-text">
                            <?php foreach ($signal_options as $sig_val => $sig_label) : ?>
                                <option value="<?php echo esc_attr($sig_val); ?>" <?php selected($agent_signal_ai_input, $sig_val); ?>><?php echo esc_html($sig_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="aiseo_agent_signal_ai_train"><?php esc_html_e('Content-Signal: ai-train', 'seo-wordpress'); ?></label>
                        <select name="aiseo_agent_signal_ai_train" id="aiseo_agent_signal_ai_train" class="regular-text">
                            <?php foreach ($signal_options as $sig_val => $sig_label) : ?>
                                <option value="<?php echo esc_attr($sig_val); ?>" <?php selected($agent_signal_ai_train, $sig_val); ?>><?php echo esc_html($sig_label); ?></option>
                            <?php endforeach; ?>
                        </select>
                    </div>
                </div>
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_robots_extra"><?php esc_html_e('Extra robots.txt rules', 'seo-wordpress'); ?></label>
                <textarea name="aiseo_robots_extra" id="aiseo_robots_extra" class="large-text" rows="6"><?php echo esc_textarea($robots_controller->get_extra_rules()); ?></textarea>
                <p class="description"><?php esc_html_e('One directive per line: User-agent, Disallow, Allow, Crawl-delay, Sitemap or Host. WordPress still respects “Discourage search engines” in Reading settings. Valet local sites may not serve /robots.txt over HTTP.', 'seo-wordpress'); ?></p>
            </div>
        </div>

        <!-- Security & Logging -->
        <div class="aiseo-form-section" id="aiseo-settings-security" data-section-group="security" role="tabpanel" aria-labelledby="aiseo-settings-tab-security">
            <h2 class="aiseo-section-title"><?php esc_html_e('Security & Logging', 'seo-wordpress'); ?></h2>

            <div class="aiseo-card aiseo-callout">
                <p>
                    <strong><?php esc_html_e('Security Status:', 'seo-wordpress'); ?></strong>
                    <?php esc_html_e('API keys are encrypted with AES-256-CBC', 'seo-wordpress'); ?>
                </p>
            </div>

            <?php
            $render_switch(
                'aiseo_enable_logging',
                __('Enable Error Logging', 'seo-wordpress'),
                $enable_logging === '1'
            );
            ?>

            <div class="aiseo-conditional-group" data-depends-on="aiseo_enable_logging"<?php echo $enable_logging !== '1' ? ' hidden' : ''; ?>>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_log_level"><?php esc_html_e('Log Level', 'seo-wordpress'); ?></label>
                    <select name="aiseo_log_level" id="aiseo_log_level" class="regular-text">
                        <option value="error" <?php selected($log_level, 'error'); ?>><?php esc_html_e('Error Only', 'seo-wordpress'); ?></option>
                        <option value="warning" <?php selected($log_level, 'warning'); ?>><?php esc_html_e('Warning & Error', 'seo-wordpress'); ?></option>
                        <option value="info" <?php selected($log_level, 'info'); ?>><?php esc_html_e('Info, Warning & Error', 'seo-wordpress'); ?></option>
                        <option value="debug" <?php selected($log_level, 'debug'); ?>><?php esc_html_e('Debug (All)', 'seo-wordpress'); ?></option>
                    </select>
                </div>
            </div>
        </div>

        <!-- Homepage SEO Settings -->
        <div class="aiseo-form-section" id="aiseo-settings-homepage" data-section-group="appearance" role="tabpanel" aria-labelledby="aiseo-settings-tab-appearance">
            <h2 class="aiseo-section-title"><?php esc_html_e('Homepage SEO', 'seo-wordpress'); ?></h2>

            <?php
            $frontpage_id = get_option('page_on_front');
            $blog_id = get_option('page_for_posts');
            $show_on_front = get_option('show_on_front');

            if ($show_on_front === 'page' && ($frontpage_id || $blog_id)) {
                echo '<div class="aiseo-card aiseo-callout">';
                echo '<p><strong>' . esc_html__('Note:', 'seo-wordpress') . '</strong> ';
                echo esc_html__('You are using a static front page. You can also edit SEO settings directly on:', 'seo-wordpress') . ' ';
                if ($frontpage_id) {
                    echo '<a href="' . esc_url(get_edit_post_link($frontpage_id)) . '">' . esc_html__('Front Page', 'seo-wordpress') . '</a>';
                }
                if ($frontpage_id && $blog_id) {
                    echo ' | ';
                }
                if ($blog_id) {
                    echo '<a href="' . esc_url(get_edit_post_link($blog_id)) . '">' . esc_html__('Blog Page', 'seo-wordpress') . '</a>';
                }
                echo '</p></div>';
            }
            $home_fallback_title = $site_tagline !== '' ? ($site_name . ' | ' . $site_tagline) : $site_name;
            $home_fallback_desc = $site_tagline !== '' ? $site_tagline : __('Add a compelling description for your homepage to improve click-through rates from search.', 'seo-wordpress');
            $home_preview_title = AISEO_Homepage_SEO::format_home_value($homepage_settings['home_title']);
            $home_preview_description = AISEO_Homepage_SEO::format_home_value($homepage_settings['home_description']);
            ?>

            <div class="aiseo-serp-card aiseo-mb-20" id="aiseo-home-serp-preview"
                data-variables="<?php echo esc_attr(wp_json_encode(AISEO_Homepage_SEO::home_variables())); ?>">
                <div class="aiseo-serp-eyebrow"><?php esc_html_e('Live Homepage Search Preview', 'seo-wordpress'); ?></div>
                <div class="aiseo-snippet-url"><?php echo esc_html($display_host); ?></div>
                <div class="aiseo-snippet-title" id="aiseo-home-preview-title" data-fallback="<?php echo esc_attr($home_fallback_title); ?>">
                    <?php echo esc_html($home_preview_title !== '' ? $home_preview_title : $home_fallback_title); ?>
                </div>
                <div class="aiseo-snippet-description" id="aiseo-home-preview-desc" data-fallback="<?php echo esc_attr($home_fallback_desc); ?>">
                    <?php echo esc_html($home_preview_description !== '' ? $home_preview_description : $home_fallback_desc); ?>
                </div>
            </div>

            <h3><?php esc_html_e('Homepage Settings', 'seo-wordpress'); ?></h3>

            <div class="aiseo-form-group">
                <div class="aiseo-label-row">
                    <label class="aiseo-form-label" for="aiseo_home_title"><?php esc_html_e('Homepage Title', 'seo-wordpress'); ?></label>
                    <span class="aiseo-char-count aiseo-meter-count" data-target="aiseo_home_title" data-max="60"><?php echo esc_html((string) mb_strlen((string) $homepage_settings['home_title'])); ?>/60</span>
                </div>
                <input type="text"
                       name="aiseo_home_title"
                       id="aiseo_home_title"
                       value="<?php echo esc_attr($homepage_settings['home_title']); ?>"
                       class="large-text"
                       placeholder="<?php echo esc_attr($home_fallback_title); ?>" />
                <span class="aiseo-form-description"><?php esc_html_e('Custom title for your homepage. Leave empty to use default.', 'seo-wordpress'); ?></span>
            </div>

            <div class="aiseo-form-group">
                <div class="aiseo-label-row">
                    <label class="aiseo-form-label" for="aiseo_home_description"><?php esc_html_e('Homepage Meta Description', 'seo-wordpress'); ?></label>
                    <span class="aiseo-char-count aiseo-meter-count" data-target="aiseo_home_description" data-max="160"><?php echo esc_html((string) mb_strlen((string) $homepage_settings['home_description'])); ?>/160</span>
                </div>
                <textarea name="aiseo_home_description"
                          id="aiseo_home_description"
                          class="large-text"
                          rows="3"
                          placeholder="<?php esc_attr_e('Enter a compelling description for your homepage (155-160 characters recommended)', 'seo-wordpress'); ?>"><?php echo esc_textarea($homepage_settings['home_description']); ?></textarea>
                <span class="aiseo-form-description">
                    <?php esc_html_e('Meta description for your homepage. Recommended: 155-160 characters.', 'seo-wordpress'); ?>
                </span>
            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_home_keywords"><?php esc_html_e('Homepage Meta Keywords', 'seo-wordpress'); ?></label>
                <input type="text"
                       name="aiseo_home_keywords"
                       id="aiseo_home_keywords"
                       value="<?php echo esc_attr($homepage_settings['home_keywords']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('keyword1, keyword2, keyword3', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description"><?php esc_html_e('Comma-separated keywords for your homepage.', 'seo-wordpress'); ?></span>
            </div>

            <h3><?php esc_html_e('Blog Page Settings', 'seo-wordpress'); ?></h3>
            <p class="description"><?php esc_html_e('These settings apply when you have a separate blog page (Settings → Reading → Posts page).', 'seo-wordpress'); ?></p>

            <div class="aiseo-form-group">
                <div class="aiseo-label-row">
                    <label class="aiseo-form-label" for="aiseo_blog_title"><?php esc_html_e('Blog Page Title', 'seo-wordpress'); ?></label>
                    <span class="aiseo-char-count aiseo-meter-count" data-target="aiseo_blog_title" data-max="60"><?php echo esc_html((string) mb_strlen((string) $homepage_settings['blog_title'])); ?>/60</span>
                </div>
                <input type="text"
                       name="aiseo_blog_title"
                       id="aiseo_blog_title"
                       value="<?php echo esc_attr($homepage_settings['blog_title']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('Blog | Your Site Name', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description"><?php esc_html_e('Custom title for your blog page.', 'seo-wordpress'); ?></span>
            </div>

            <div class="aiseo-form-group">
                <div class="aiseo-label-row">
                    <label class="aiseo-form-label" for="aiseo_blog_description"><?php esc_html_e('Blog Page Meta Description', 'seo-wordpress'); ?></label>
                    <span class="aiseo-char-count aiseo-meter-count" data-target="aiseo_blog_description" data-max="160"><?php echo esc_html((string) mb_strlen((string) $homepage_settings['blog_description'])); ?>/160</span>
                </div>
                <textarea name="aiseo_blog_description"
                          id="aiseo_blog_description"
                          class="large-text"
                          rows="3"
                          placeholder="<?php esc_attr_e('Enter a description for your blog page', 'seo-wordpress'); ?>"><?php echo esc_textarea($homepage_settings['blog_description']); ?></textarea>
                <span class="aiseo-form-description"><?php esc_html_e('Meta description for your blog page.', 'seo-wordpress'); ?></span>
            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_blog_keywords"><?php esc_html_e('Blog Page Meta Keywords', 'seo-wordpress'); ?></label>
                <input type="text"
                       name="aiseo_blog_keywords"
                       id="aiseo_blog_keywords"
                       value="<?php echo esc_attr($homepage_settings['blog_keywords']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('blog, articles, news', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description"><?php esc_html_e('Comma-separated keywords for your blog page.', 'seo-wordpress'); ?></span>
            </div>
        </div>

        <!-- Title formats -->
        <?php
        $template_manager = new AISEO_Title_Templates();
        $title_templates = $template_manager->get_templates();
        $public_fields = $template_manager->get_public_fields();
        $public_field_samples = array();
        foreach ($public_fields as $public_field) {
            // translators: %s: Custom field name.
            $public_field_samples['%field_' . $public_field . '%'] = sprintf(__('Example value for %s', 'seo-wordpress'), $public_field);
        }
        $sep_presets = array('|', '-', '–', '—', '•', '»', '/', '·');
        $current_sep = isset($title_templates['separator']) ? (string) $title_templates['separator'] : '|';

        $sample_tokens = array(
            '%title%' => __('Sample Post Title', 'seo-wordpress'),
            '%sep%' => $current_sep,
            '%sitename%' => $site_name !== '' ? $site_name : __('My Site', 'seo-wordpress'),
            '%tagline%' => $site_tagline !== '' ? $site_tagline : __('Just another WordPress site', 'seo-wordpress'),
            '%term%' => __('WordPress SEO', 'seo-wordpress'),
            '%author%' => __('Alex Rivera', 'seo-wordpress'),
            '%date%' => wp_date('F Y'),
            '%archive_type%' => __('Archives', 'seo-wordpress'),
            '%search%' => __('seo tips', 'seo-wordpress'),
            '%page%' => __('Page 2', 'seo-wordpress'),
            '%excerpt%' => __('A concise summary of the post content for search snippets.', 'seo-wordpress'),
            '%content%' => __('A concise summary of the post content for search snippets.', 'seo-wordpress'),
            '%term_description%' => __('Guides and best practices in this category.', 'seo-wordpress'),
            '%author_bio%' => __('Technical SEO writer and WordPress developer.', 'seo-wordpress'),
        );
        $render_preview = static function ($template, $allow_fields) use ($sample_tokens, $public_field_samples) {
            $field_samples = $allow_fields ? $public_field_samples : array();
            $template = preg_replace_callback(AISEO_Title_Templates::FIELD_TOKEN, static function ($match) use ($field_samples) {
                return $field_samples[$match[0]] ?? '';
            }, (string) $template);
            return trim(preg_replace('/\s+/', ' ', strtr((string) $template, $sample_tokens)));
        };

        $title_fields = array(
            'post_title' => array(
                'label' => __('Posts', 'seo-wordpress'),
                'tokens' => array('%title%', '%sep%', '%sitename%', '%tagline%', '%author%', '%page%'),
            ),
            'page_title' => array(
                'label' => __('Pages', 'seo-wordpress'),
                'tokens' => array('%title%', '%sep%', '%sitename%', '%tagline%', '%page%'),
            ),
            'category_title' => array(
                'label' => __('Categories', 'seo-wordpress'),
                'tokens' => array('%term%', '%sep%', '%sitename%', '%tagline%', '%page%'),
            ),
            'tag_title' => array(
                'label' => __('Tags', 'seo-wordpress'),
                'tokens' => array('%term%', '%sep%', '%sitename%', '%tagline%', '%page%'),
            ),
            'taxonomy_title' => array(
                'label' => __('Custom taxonomies', 'seo-wordpress'),
                'tokens' => array('%term%', '%sep%', '%sitename%', '%tagline%', '%page%'),
            ),
            'author_title' => array(
                'label' => __('Authors', 'seo-wordpress'),
                'tokens' => array('%author%', '%sep%', '%sitename%', '%tagline%', '%page%'),
            ),
            'search_title' => array(
                'label' => __('Search results', 'seo-wordpress'),
                'tokens' => array('%search%', '%sep%', '%sitename%', '%page%'),
            ),
            'archive_title' => array(
                'label' => __('Archives', 'seo-wordpress'),
                'tokens' => array('%archive_type%', '%sep%', '%sitename%', '%page%'),
            ),
            'date_title' => array(
                'label' => __('Date archives', 'seo-wordpress'),
                'tokens' => array('%date%', '%sep%', '%sitename%', '%page%'),
            ),
            '404_title' => array(
                'label' => __('404 pages', 'seo-wordpress'),
                'tokens' => array('%sep%', '%sitename%', '%tagline%'),
            ),
        );

        $description_fields = array(
            'post_description' => array(
                'label' => __('Post descriptions', 'seo-wordpress'),
                'tokens' => array('%excerpt%', '%content%', '%title%', '%sep%', '%sitename%', '%author%'),
            ),
            'page_description' => array(
                'label' => __('Page descriptions', 'seo-wordpress'),
                'tokens' => array('%excerpt%', '%content%', '%title%', '%sep%', '%sitename%'),
            ),
            'category_description' => array(
                'label' => __('Category descriptions', 'seo-wordpress'),
                'tokens' => array('%term_description%', '%term%', '%sep%', '%sitename%'),
            ),
            'tag_description' => array(
                'label' => __('Tag descriptions', 'seo-wordpress'),
                'tokens' => array('%term_description%', '%term%', '%sep%', '%sitename%'),
            ),
            'taxonomy_description' => array(
                'label' => __('Custom taxonomy descriptions', 'seo-wordpress'),
                'tokens' => array('%term_description%', '%term%', '%sep%', '%sitename%'),
            ),
            'author_description' => array(
                'label' => __('Author descriptions', 'seo-wordpress'),
                'tokens' => array('%author_bio%', '%author%', '%sep%', '%sitename%'),
            ),
        );
        $title_fields += $template_manager->scoped_formats('title');
        $description_fields += $template_manager->scoped_formats('description');
        ?>
        <div class="aiseo-form-section" id="aiseo-settings-titles" data-section-group="appearance" role="tabpanel" aria-labelledby="aiseo-settings-tab-appearance" data-sitename="<?php echo esc_attr($sample_tokens['%sitename%']); ?>" data-tagline="<?php echo esc_attr($sample_tokens['%tagline%']); ?>" data-field-samples="<?php echo esc_attr(wp_json_encode((object) $public_field_samples)); ?>">
            <h2 class="aiseo-section-title"><?php esc_html_e('Title formats', 'seo-wordpress'); ?></h2>
            <input type="hidden" name="aiseo_title_templates_form" value="1" />
            <p class="description"><?php esc_html_e('Click any variable chip to insert it into the format. A SEO title saved on a post or category replaces that format.', 'seo-wordpress'); ?></p>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_title_separator"><?php esc_html_e('Separator', 'seo-wordpress'); ?></label>
                <div class="aiseo-sep-pills" role="group" aria-label="<?php esc_attr_e('Title separator presets', 'seo-wordpress'); ?>">
                    <?php foreach ($sep_presets as $preset) : ?>
                        <?php $is_sep_active = ($current_sep === $preset); ?>
                        <button type="button" class="aiseo-sep-pill<?php echo $is_sep_active ? ' is-active' : ''; ?>" data-sep="<?php echo esc_attr($preset); ?>" aria-pressed="<?php echo $is_sep_active ? 'true' : 'false'; ?>">
                            <?php echo esc_html($preset); ?>
                        </button>
                    <?php endforeach; ?>
                </div>
                <input type="text" name="aiseo_title_separator" id="aiseo_title_separator" value="<?php echo esc_attr($current_sep); ?>" class="small-text aiseo-mt-10" />
            </div>
            <?php if (current_user_can('manage_options')) : ?>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_title_template_fields"><?php esc_html_e('Custom fields approved for public metadata', 'seo-wordpress'); ?></label>
                    <textarea class="large-text" id="aiseo_title_template_fields" name="aiseo_title_template_fields" rows="3" aria-describedby="aiseo-title-fields-help"><?php echo esc_textarea(implode("\n", $public_fields)); ?></textarea>
                    <p class="description" id="aiseo-title-fields-help">
                        <?php esc_html_e('Enter up to 30 exact field names, separated by commas or new lines. Approve only public text or numbers. Save these settings to add field chips to the post and page formats.', 'seo-wordpress'); ?>
                        <?php
                        // translators: 1: Example format variable, 2: Example custom field name.
                        printf(esc_html__('%1$s reads the %2$s field.', 'seo-wordpress'), '<code>%field_book_title%</code>', '<code>book_title</code>');
                        ?>
                    </p>
                </div>
            <?php endif; ?>
            <?php foreach ($title_fields as $template_key => $field_meta) : ?>
                <?php
                $input_id = 'aiseo_template_' . $template_key;
                $field_val = isset($title_templates[$template_key]) ? (string) $title_templates[$template_key] : '';
                $allow_fields = !empty($field_meta['allow_fields']) || in_array($template_key, array('post_title', 'page_title'), true);
                $tokens = $allow_fields ? array_merge($field_meta['tokens'], array_keys($public_field_samples)) : $field_meta['tokens'];
                ?>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="<?php echo esc_attr($input_id); ?>"><?php echo esc_html($field_meta['label']); ?></label>
                    <input type="text" class="large-text aiseo-template-input" name="<?php echo esc_attr($input_id); ?>" id="<?php echo esc_attr($input_id); ?>" value="<?php echo esc_attr($field_val); ?>" />
                    <div class="aiseo-var-chips">
                        <?php foreach ($tokens as $token) : ?>
                            <button type="button" class="aiseo-var-chip" data-token="<?php echo esc_attr($token); ?>" data-target="<?php echo esc_attr($input_id); ?>"><?php echo esc_html($token); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="aiseo-template-preview" data-preview-for="<?php echo esc_attr($input_id); ?>" aria-live="polite">
                        <?php echo esc_html($render_preview($field_val, $allow_fields)); ?>
                    </div>
                </div>
            <?php endforeach; ?>

            <h3><?php esc_html_e('Meta description formats', 'seo-wordpress'); ?></h3>
            <p class="description"><?php esc_html_e('Used when a post or archive has no saved meta description.', 'seo-wordpress'); ?></p>
            <?php foreach ($description_fields as $template_key => $field_meta) : ?>
                <?php
                $input_id = 'aiseo_template_' . $template_key;
                $field_val = isset($title_templates[$template_key]) ? (string) $title_templates[$template_key] : '';
                $allow_fields = !empty($field_meta['allow_fields']) || in_array($template_key, array('post_description', 'page_description'), true);
                $tokens = $allow_fields ? array_merge($field_meta['tokens'], array_keys($public_field_samples)) : $field_meta['tokens'];
                ?>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="<?php echo esc_attr($input_id); ?>"><?php echo esc_html($field_meta['label']); ?></label>
                    <input type="text" class="large-text aiseo-template-input" name="<?php echo esc_attr($input_id); ?>" id="<?php echo esc_attr($input_id); ?>" value="<?php echo esc_attr($field_val); ?>" />
                    <div class="aiseo-var-chips">
                        <?php foreach ($tokens as $token) : ?>
                            <button type="button" class="aiseo-var-chip" data-token="<?php echo esc_attr($token); ?>" data-target="<?php echo esc_attr($input_id); ?>"><?php echo esc_html($token); ?></button>
                        <?php endforeach; ?>
                    </div>
                    <div class="aiseo-template-preview" data-preview-for="<?php echo esc_attr($input_id); ?>" aria-live="polite">
                        <?php echo esc_html($render_preview($field_val, $allow_fields)); ?>
                    </div>
                </div>
            <?php endforeach; ?>
        </div>

        <!-- Breadcrumbs -->
        <?php $breadcrumb_settings = (new AISEO_Breadcrumbs())->get_settings(); ?>
        <div class="aiseo-form-section" id="aiseo-settings-breadcrumbs" data-section-group="appearance" role="tabpanel" aria-labelledby="aiseo-settings-tab-appearance">
            <h2 class="aiseo-section-title"><?php esc_html_e('Breadcrumbs', 'seo-wordpress'); ?></h2>
            <input type="hidden" name="aiseo_breadcrumbs_form" value="1" />
            <input type="hidden" name="aiseo_breadcrumbs_schema_form" value="1" />
            <?php
            $render_switch(
                'aiseo_breadcrumbs_in_content',
                __('Show the breadcrumb trail at the start of each post and page', 'seo-wordpress'),
                !empty($breadcrumb_settings['show_in_content']),
                __('Leave this off if the theme already prints breadcrumbs. The shortcode [aiseo_breadcrumbs] still works either way.', 'seo-wordpress')
            );
            $render_switch(
                'aiseo_breadcrumbs_schema',
                __('Include structured breadcrumb data', 'seo-wordpress'),
                !empty($breadcrumb_settings['schema_enabled']),
                __('Shares the breadcrumb path with search engines. This setting is independent of where the trail is displayed.', 'seo-wordpress')
            );
            $render_switch(
                'aiseo_breadcrumbs_yoast_compat',
                __('Keep Yoast breadcrumb placements after switching', 'seo-wordpress'),
                !empty($breadcrumb_settings['yoast_compat']),
                __('Uses the Praison trail for the Yoast shortcode or theme call once the source plugin is inactive.', 'seo-wordpress')
            );
            ?>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_breadcrumb_separator"><?php esc_html_e('Separator', 'seo-wordpress'); ?></label>
                <input type="text" name="aiseo_breadcrumb_separator" id="aiseo_breadcrumb_separator" value="<?php echo esc_attr($breadcrumb_settings['separator']); ?>" class="small-text" />
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_breadcrumb_home"><?php esc_html_e('Home label', 'seo-wordpress'); ?></label>
                <input type="text" name="aiseo_breadcrumb_home" id="aiseo_breadcrumb_home" value="<?php echo esc_attr($breadcrumb_settings['home_text']); ?>" class="regular-text" />
            </div>
        </div>

        <!-- Organisation profiles -->
        <?php
        $organization_profiles = get_option('aiseo_organization_sameas', array());
        if (!is_array($organization_profiles)) {
            $organization_profiles = array();
        }
        $profile_fields = array(
            'facebook' => __('Facebook page', 'seo-wordpress'),
            'instagram' => __('Instagram', 'seo-wordpress'),
            'linkedin' => __('LinkedIn', 'seo-wordpress'),
            'youtube' => __('YouTube', 'seo-wordpress'),
            'wikipedia' => __('Wikipedia', 'seo-wordpress'),
        );
        $twitter_site = get_option('aiseo_twitter_site', '');
        ?>
        <?php if (function_exists('wc_get_product')) :
$return_days = absint(get_option('aiseo_return_days', 0));
$return_fees = get_option('aiseo_return_fees', 'free') === 'customer' ? 'customer' : 'free';
$shipping_rate = get_option('aiseo_shipping_rate', '');
$shipping_handling = absint(get_option('aiseo_shipping_handling_days', 1));
$shipping_transit = absint(get_option('aiseo_shipping_transit_days', 5));
$product_condition = get_option('aiseo_product_condition', 'omit');
if (!in_array($product_condition, array('new', 'used', 'refurbished', 'omit'), true)) {
    $product_condition = 'omit';
}
        ?>
        <div class="aiseo-form-section" data-section-group="social">
            <h2 class="aiseo-section-title"><?php esc_html_e('Product offers', 'seo-wordpress'); ?></h2>
            <p class="description"><?php esc_html_e('Added to WooCommerce product offers. Leave the return window or the shipping price empty to omit that part. The country is the two-letter code in Local business, or the WooCommerce shop country. A sale end date on the product is used as the price expiry.', 'seo-wordpress'); ?></p>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_product_condition"><?php esc_html_e('Item condition', 'seo-wordpress'); ?></label>
                <select id="aiseo_product_condition" name="aiseo_product_condition">
                    <option value="new" <?php selected($product_condition, 'new'); ?>><?php esc_html_e('New', 'seo-wordpress'); ?></option>
                    <option value="used" <?php selected($product_condition, 'used'); ?>><?php esc_html_e('Used', 'seo-wordpress'); ?></option>
                    <option value="refurbished" <?php selected($product_condition, 'refurbished'); ?>><?php esc_html_e('Refurbished', 'seo-wordpress'); ?></option>
                    <option value="omit" <?php selected($product_condition, 'omit'); ?>><?php esc_html_e('Do not state a condition', 'seo-wordpress'); ?></option>
                </select>
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_return_days"><?php esc_html_e('Return window (days)', 'seo-wordpress'); ?></label>
                <input type="number" min="0" class="small-text" id="aiseo_return_days" name="aiseo_return_days" value="<?php echo esc_attr($return_days); ?>" />
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_return_fees"><?php esc_html_e('Return fees', 'seo-wordpress'); ?></label>
                <select id="aiseo_return_fees" name="aiseo_return_fees">
                    <option value="free" <?php selected($return_fees, 'free'); ?>><?php esc_html_e('Free returns', 'seo-wordpress'); ?></option>
                    <option value="customer" <?php selected($return_fees, 'customer'); ?>><?php esc_html_e('Customer pays return postage', 'seo-wordpress'); ?></option>
                </select>
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_shipping_rate"><?php esc_html_e('Flat shipping price', 'seo-wordpress'); ?></label>
                <input type="text" class="small-text" id="aiseo_shipping_rate" name="aiseo_shipping_rate" value="<?php echo esc_attr($shipping_rate); ?>" placeholder="0" />
                <span class="aiseo-form-description"><?php esc_html_e('Use 0 for free shipping. The currency is the WooCommerce currency.', 'seo-wordpress'); ?></span>
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_shipping_handling_days"><?php esc_html_e('Handling time, up to (days)', 'seo-wordpress'); ?></label>
                <input type="number" min="0" class="small-text" id="aiseo_shipping_handling_days" name="aiseo_shipping_handling_days" value="<?php echo esc_attr($shipping_handling); ?>" />
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_shipping_transit_days"><?php esc_html_e('Transit time, up to (days)', 'seo-wordpress'); ?></label>
                <input type="number" min="1" class="small-text" id="aiseo_shipping_transit_days" name="aiseo_shipping_transit_days" value="<?php echo esc_attr($shipping_transit); ?>" />
            </div>
        </div>

        <?php endif; ?>
        <div class="aiseo-form-section" id="aiseo-settings-organisation" data-section-group="social" role="tabpanel" aria-labelledby="aiseo-settings-tab-social">
            <h2 class="aiseo-section-title"><?php esc_html_e('Organisation profiles', 'seo-wordpress'); ?></h2>
            <input type="hidden" name="aiseo_organization_profiles" value="1" />
            <?php
            $site_represents = get_option('aiseo_site_represents', 'organization');
            $schema_person_id = absint(get_option('aiseo_schema_person_id', 0));
            $schema_people = get_users(array(
                'capability' => 'edit_posts',
                'orderby' => 'display_name',
                'fields' => array('ID', 'display_name'),
            ));
            $org_details = get_option('aiseo_organization_details', array());
            if (!is_array($org_details)) {
                $org_details = array();
            }
            $org_fields = array(
                'name' => array('aiseo_org_name', __('Organisation name', 'seo-wordpress')),
                'legal_name' => array('aiseo_org_legal_name', __('Legal name', 'seo-wordpress')),
                'phone' => array('aiseo_org_phone', __('Phone', 'seo-wordpress')),
                'email' => array('aiseo_org_email', __('Email', 'seo-wordpress')),
                'street' => array('aiseo_org_street', __('Street address', 'seo-wordpress')),
                'locality' => array('aiseo_org_locality', __('City', 'seo-wordpress')),
                'region' => array('aiseo_org_region', __('Region', 'seo-wordpress')),
                'postal' => array('aiseo_org_postal', __('Postcode', 'seo-wordpress')),
                'latitude' => array('aiseo_org_latitude', __('Latitude', 'seo-wordpress')),
                'longitude' => array('aiseo_org_longitude', __('Longitude', 'seo-wordpress')),
                'price_range' => array('aiseo_org_price_range', __('Price range', 'seo-wordpress')),
                'country' => array('aiseo_org_country', __('Country', 'seo-wordpress')),
            );
            $org_logo_id = isset($org_details['logo_id']) ? absint($org_details['logo_id']) : 0;
            $org_logo_src = $org_logo_id ? wp_get_attachment_image_url($org_logo_id, 'medium') : '';
            $default_og_id = absint(get_option('aiseo_default_og_image', 0));
            $default_og_src = $default_og_id ? wp_get_attachment_image_url($default_og_id, 'medium') : '';
            ?>
            <fieldset class="aiseo-form-group aiseo-fieldset-clean">
                <legend class="aiseo-form-label"><?php esc_html_e('This site represents', 'seo-wordpress'); ?></legend>
                <label class="aiseo-inline-check">
                    <input type="radio" name="aiseo_site_represents" value="organization" <?php checked($site_represents, 'organization'); ?> />
                    <?php esc_html_e('An organisation', 'seo-wordpress'); ?>
                </label>
                <label class="aiseo-inline-check">
                    <input type="radio" name="aiseo_site_represents" value="person" <?php checked($site_represents, 'person'); ?> />
                    <?php esc_html_e('A person', 'seo-wordpress'); ?>
                </label>
            </fieldset>

            <div class="aiseo-conditional-group" data-depends-on="aiseo_site_represents" data-depends-value="person"<?php echo $site_represents !== 'person' ? ' hidden' : ''; ?>>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_schema_person_id"><?php esc_html_e('Person in schema', 'seo-wordpress'); ?></label>
                    <select name="aiseo_schema_person_id" id="aiseo_schema_person_id">
                        <option value="0"><?php esc_html_e('Select a user', 'seo-wordpress'); ?></option>
                        <?php foreach ($schema_people as $schema_person) : ?>
                            <option value="<?php echo esc_attr((string) $schema_person->ID); ?>" <?php selected($schema_person_id, (int) $schema_person->ID); ?>><?php echo esc_html($schema_person->display_name); ?></option>
                        <?php endforeach; ?>
                    </select>
                    <p class="description"><?php esc_html_e('Used when the site represents a person. Select a public profile. Without one, only the site name and URL identify the publisher.', 'seo-wordpress'); ?></p>
                </div>
            </div>

            <div class="aiseo-conditional-group" data-depends-on="aiseo_site_represents" data-depends-value="organization"<?php echo $site_represents !== 'organization' ? ' hidden' : ''; ?>>
                <p class="description"><?php esc_html_e('Contact details, street address and coordinates entered here can appear in public structured data. Use only approved business details. Leave private fields blank.', 'seo-wordpress'); ?></p>
                <?php
                foreach ($org_fields as $org_key => $org_field) :
                    $org_id = $org_field[0];
                    $org_label = $org_field[1];
                    $org_type = ($org_key === 'email') ? 'email' : 'text';
                    ?>
                    <div class="aiseo-form-group">
                        <label class="aiseo-form-label" for="<?php echo esc_attr($org_id); ?>"><?php echo esc_html($org_label); ?></label>
                        <input type="<?php echo esc_attr($org_type); ?>" name="<?php echo esc_attr($org_id); ?>" id="<?php echo esc_attr($org_id); ?>" value="<?php echo esc_attr(isset($org_details[$org_key]) ? $org_details[$org_key] : ''); ?>" class="regular-text" />
                    </div>
                <?php endforeach; ?>
                <p class="description"><?php esc_html_e('Street and city together also mark the organisation as a LocalBusiness in schema.', 'seo-wordpress'); ?></p>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_org_logo_id"><?php esc_html_e('Organisation logo', 'seo-wordpress'); ?></label>
                    <input type="hidden" name="aiseo_org_logo_id" id="aiseo_org_logo_id" value="<?php echo esc_attr((string) $org_logo_id); ?>" />
                    <p>
                        <button type="button" class="button aiseo-media-select" data-target="aiseo_org_logo_id" data-preview="aiseo_org_logo_preview"><?php esc_html_e('Choose logo', 'seo-wordpress'); ?></button>
                        <button type="button" class="button aiseo-media-clear" data-target="aiseo_org_logo_id" data-preview="aiseo_org_logo_preview"><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                    </p>
                    <img id="aiseo_org_logo_preview" class="aiseo-media-preview" src="<?php echo esc_url($org_logo_src ? $org_logo_src : ''); ?>" alt=""<?php echo $org_logo_src ? '' : ' hidden'; ?> />
                </div>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_org_opening_hours"><?php esc_html_e('Opening hours', 'seo-wordpress'); ?></label>
                    <textarea id="aiseo_org_opening_hours" name="aiseo_org_opening_hours" class="large-text" rows="3" placeholder="Mo-Fr 09:00-17:30"><?php echo esc_textarea($org_details['opening_hours'] ?? ''); ?></textarea>
                    <p class="description"><?php esc_html_e('Enter one day or day range per line, followed by opening and closing times.', 'seo-wordpress'); ?></p>
                </div>

            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_default_og_image"><?php esc_html_e('Default social image', 'seo-wordpress'); ?></label>
                <input type="hidden" name="aiseo_default_og_image" id="aiseo_default_og_image" value="<?php echo esc_attr((string) $default_og_id); ?>" />
                <p>
                    <button type="button" class="button aiseo-media-select" data-target="aiseo_default_og_image" data-preview="aiseo_default_og_preview"><?php esc_html_e('Choose image', 'seo-wordpress'); ?></button>
                    <button type="button" class="button aiseo-media-clear" data-target="aiseo_default_og_image" data-preview="aiseo_default_og_preview"><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                </p>
                <p class="description"><?php esc_html_e('Used when a post has no featured image and no social image of its own.', 'seo-wordpress'); ?></p>
                <img id="aiseo_default_og_preview" class="aiseo-media-preview" src="<?php echo esc_url($default_og_src ? $default_og_src : ''); ?>" alt=""<?php echo $default_og_src ? '' : ' hidden'; ?> />
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_twitter_site"><?php esc_html_e('X username', 'seo-wordpress'); ?></label>
                <input type="text" name="aiseo_twitter_site" id="aiseo_twitter_site" value="<?php echo esc_attr($twitter_site); ?>" class="regular-text" placeholder="@name" />
            </div>
            <?php $twitter_card_default = get_option('aiseo_twitter_card_default', ''); ?>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_twitter_card_default"><?php esc_html_e('Default X card type', 'seo-wordpress'); ?></label>
                <select name="aiseo_twitter_card_default" id="aiseo_twitter_card_default">
                    <option value="" <?php selected($twitter_card_default, ''); ?>><?php esc_html_e('Automatic (large image when a featured or social image is set)', 'seo-wordpress'); ?></option>
                    <option value="summary" <?php selected($twitter_card_default, 'summary'); ?>><?php esc_html_e('Summary', 'seo-wordpress'); ?></option>
                    <option value="summary_large_image" <?php selected($twitter_card_default, 'summary_large_image'); ?>><?php esc_html_e('Summary with large image', 'seo-wordpress'); ?></option>
                </select>
            </div>
            <?php foreach ($profile_fields as $profile_key => $profile_label) : ?>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="<?php echo esc_attr('aiseo_profile_' . $profile_key); ?>"><?php echo esc_html($profile_label); ?></label>
                    <input type="url" name="<?php echo esc_attr('aiseo_profile_' . $profile_key); ?>" id="<?php echo esc_attr('aiseo_profile_' . $profile_key); ?>" value="<?php echo esc_attr(isset($organization_profiles[$profile_key]) ? $organization_profiles[$profile_key] : ''); ?>" class="regular-text" placeholder="https://" />
                </div>
            <?php endforeach; ?>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_extra_profiles"><?php esc_html_e('Other profile URLs', 'seo-wordpress'); ?></label>
                    <?php
                    $aiseo_extra_profiles = array_filter((array) $organization_profiles, static function ($key) {
                        return strpos((string) $key, 'imported_') === 0;
                    }, ARRAY_FILTER_USE_KEY);
                    ?>
                    <textarea id="aiseo_extra_profiles" name="aiseo_extra_profiles" class="large-text" rows="3"><?php echo esc_textarea(implode("\n", $aiseo_extra_profiles)); ?></textarea>
                    <p class="description"><?php esc_html_e('Enter one public profile URL per line.', 'seo-wordpress'); ?></p>
                </div>
        </div>

        <div class="aiseo-form-section" id="aiseo-settings-gsc" data-section-group="connections" role="tabpanel" aria-labelledby="aiseo-settings-tab-connections">
            <h2 class="aiseo-section-title"><?php esc_html_e('Google Search Console', 'seo-wordpress'); ?></h2>
            <p class="description"><?php esc_html_e('Connect your own Google Cloud OAuth client to show clicks and impressions from Search Analytics. This plugin does not invent ranking numbers.', 'seo-wordpress'); ?></p>
            <?php
            if (!current_user_can('manage_options')) :
                echo '<p class="description">' . esc_html__('A site administrator can manage the Search Console connection.', 'seo-wordpress') . '</p>';
            else :
            $gsc = class_exists('AISEO_Search_Console') ? new AISEO_Search_Console() : null;
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only OAuth status notice displayed after nonce/state-verified callback redirect.
            $gsc_notice = isset($_GET['aiseo_gsc']) ? sanitize_key(wp_unslash($_GET['aiseo_gsc'])) : '';
            if ($gsc_notice === 'connected') {
                echo '<div class="notice notice-success inline"><p>' . esc_html__('Search Console connected.', 'seo-wordpress') . '</p></div>';
            } elseif ($gsc_notice === 'disconnected') {
                echo '<div class="notice notice-success inline"><p>' . esc_html__('Search Console disconnected.', 'seo-wordpress') . '</p></div>';
            } elseif ($gsc_notice === 'bad_state') {
                echo '<div class="notice notice-error inline"><p>' . esc_html__('This Search Console authorization is no longer valid. Start again from Connect Search Console in this browser.', 'seo-wordpress') . '</p></div>';
            } elseif ($gsc_notice === 'denied') {
                echo '<div class="notice notice-warning inline"><p>' . esc_html__('Google access was not granted. Connect again when you are ready to grant read-only access.', 'seo-wordpress') . '</p></div>';
            } elseif ($gsc_notice !== '') {
                echo '<div class="notice notice-error inline"><p>' . esc_html__('Search Console connection failed. Check the client ID, secret, redirect URI, and that the property matches Search Console.', 'seo-wordpress') . '</p></div>';
            }
            $gsc_client_id = get_option('aiseo_gsc_client_id', '');
            $gsc_secret_saved = get_option('aiseo_gsc_client_secret', '') !== '';
            $gsc_property = get_option('aiseo_gsc_property', '');
            ?>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_gsc_client_id"><?php esc_html_e('OAuth client ID', 'seo-wordpress'); ?></label>
                <input type="text" name="aiseo_gsc_client_id" id="aiseo_gsc_client_id" value="<?php echo esc_attr(is_string($gsc_client_id) ? $gsc_client_id : ''); ?>" class="large-text" autocomplete="off" />
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_gsc_client_secret"><?php esc_html_e('OAuth client secret', 'seo-wordpress'); ?></label>
                <input type="password" name="aiseo_gsc_client_secret" id="aiseo_gsc_client_secret" value="" class="large-text" autocomplete="new-password" placeholder="<?php echo esc_attr($gsc_secret_saved ? __('Saved. Enter a new secret to replace it.', 'seo-wordpress') : ''); ?>" />
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_gsc_property"><?php esc_html_e('Search Console property', 'seo-wordpress'); ?></label>
                <input type="text" name="aiseo_gsc_property" id="aiseo_gsc_property" value="<?php echo esc_attr(is_string($gsc_property) && $gsc_property !== '' ? $gsc_property : home_url('/')); ?>" class="large-text" />
                <span class="aiseo-form-description"><?php esc_html_e('Must match the property in Search Console, for example https://example.com/ or sc-domain:example.com', 'seo-wordpress'); ?></span>
            </div>
            <div class="aiseo-form-group">
                <span class="aiseo-form-label"><?php esc_html_e('Redirect URI', 'seo-wordpress'); ?></span>
                <code><?php echo esc_html($gsc ? $gsc->redirect_uri() : ''); ?></code>
                <span class="aiseo-form-description"><?php esc_html_e('Add this exact URI to the Google Cloud OAuth client.', 'seo-wordpress'); ?></span>
            </div>
            <?php if ($gsc) : ?>
                <p>
                    <?php if ($gsc->is_connected()) : ?>
                        <a class="button" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiseo_gsc_disconnect'), 'aiseo_gsc_disconnect')); ?>"><?php esc_html_e('Disconnect Search Console', 'seo-wordpress'); ?></a>
                    <?php else : ?>
                        <a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiseo_gsc_connect'), 'aiseo_gsc_connect')); ?>"><?php esc_html_e('Connect Search Console', 'seo-wordpress'); ?></a>
                    <?php endif; ?>
                </p>
            <?php endif; ?>
            <?php endif; ?>
        </div>

        <?php if (current_user_can('manage_options')) : ?>
        <div class="aiseo-form-section" id="aiseo-settings-rank" data-section-group="connections" role="tabpanel" aria-labelledby="aiseo-settings-tab-connections">
            <h2 class="aiseo-section-title"><?php esc_html_e('Keyword rank provider', 'seo-wordpress'); ?></h2>
            <p class="description"><?php esc_html_e('Add DataForSEO credentials to check the first page of Google organic results from WP-CLI or REST. DataForSEO charges for each confirmed lookup.', 'seo-wordpress'); ?></p>
            <?php if ($aiseo_rank_save_failed) : ?>
                <div class="notice notice-error inline"><p><?php esc_html_e('Rank credentials were not saved. Enter both the DataForSEO login email and API password.', 'seo-wordpress'); ?></p></div>
            <?php endif; ?>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo-serp-login"><?php esc_html_e('DataForSEO login email', 'seo-wordpress'); ?></label>
                <input type="email" id="aiseo-serp-login" name="aiseo_serp_login" class="regular-text" maxlength="254" autocomplete="off">
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo-serp-password"><?php esc_html_e('DataForSEO API password', 'seo-wordpress'); ?></label>
                <input type="password" id="aiseo-serp-password" name="aiseo_serp_password" class="regular-text" maxlength="256" autocomplete="new-password">
            </div>
            <?php if (AISEO_Rank_Tracker::has_provider()) : ?>
                <p class="description"><?php esc_html_e('Credentials saved. Leave both fields blank to keep the current connection.', 'seo-wordpress'); ?></p>
                <label><input type="checkbox" name="aiseo_serp_disconnect" value="1"> <?php esc_html_e('Remove saved DataForSEO credentials', 'seo-wordpress'); ?></label>
            <?php endif; ?>
        </div>
        <?php endif; ?>

        <!-- Webmaster Verification -->
        <div class="aiseo-form-section" id="aiseo-settings-webmaster" data-section-group="connections" role="tabpanel" aria-labelledby="aiseo-settings-tab-connections">
            <h2 class="aiseo-section-title"><?php esc_html_e('Webmaster Verification', 'seo-wordpress'); ?></h2>
            <p class="description"><?php esc_html_e('Enter verification codes from search engines and webmaster tools. You can paste the full meta tag or just the verification code.', 'seo-wordpress'); ?></p>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_verification_google"><?php esc_html_e('Google Search Console', 'seo-wordpress'); ?></label>
                <input type="text"
                       id="aiseo_verification_google"
                       name="aiseo_verification_google"
                       value="<?php echo esc_attr($verification_codes['google']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('Enter Google verification code', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description">
                    <?php esc_html_e('Get your code from', 'seo-wordpress'); ?>
                    <a href="https://search.google.com/search-console" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Google Search Console', 'seo-wordpress'); ?></a>
                </span>
            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_verification_bing"><?php esc_html_e('Bing Webmaster Tools', 'seo-wordpress'); ?></label>
                <input type="text"
                       id="aiseo_verification_bing"
                       name="aiseo_verification_bing"
                       value="<?php echo esc_attr($verification_codes['bing']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('Enter Bing verification code', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description">
                    <?php esc_html_e('Get your code from', 'seo-wordpress'); ?>
                    <a href="https://www.bing.com/webmasters" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Bing Webmaster Tools', 'seo-wordpress'); ?></a>
                </span>
            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_verification_yandex"><?php esc_html_e('Yandex Webmaster', 'seo-wordpress'); ?></label>
                <input type="text"
                       id="aiseo_verification_yandex"
                       name="aiseo_verification_yandex"
                       value="<?php echo esc_attr($verification_codes['yandex']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('Enter Yandex verification code', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description">
                    <?php esc_html_e('Get your code from', 'seo-wordpress'); ?>
                    <a href="https://webmaster.yandex.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Yandex Webmaster', 'seo-wordpress'); ?></a>
                </span>
            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_verification_pinterest"><?php esc_html_e('Pinterest', 'seo-wordpress'); ?></label>
                <input type="text"
                       id="aiseo_verification_pinterest"
                       name="aiseo_verification_pinterest"
                       value="<?php echo esc_attr($verification_codes['pinterest']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('Enter Pinterest verification code', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description">
                    <?php esc_html_e('Get your code from', 'seo-wordpress'); ?>
                    <a href="https://pinterest.com/settings/claim" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Pinterest Settings', 'seo-wordpress'); ?></a>
                </span>
            </div>

            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo_verification_baidu"><?php esc_html_e('Baidu Webmaster', 'seo-wordpress'); ?></label>
                <input type="text"
                       id="aiseo_verification_baidu"
                       name="aiseo_verification_baidu"
                       value="<?php echo esc_attr($verification_codes['baidu']); ?>"
                       class="large-text"
                       placeholder="<?php esc_attr_e('Enter Baidu verification code', 'seo-wordpress'); ?>" />
                <span class="aiseo-form-description">
                    <?php esc_html_e('Get your code from', 'seo-wordpress'); ?>
                    <a href="https://ziyuan.baidu.com" target="_blank" rel="noopener noreferrer"><?php esc_html_e('Baidu Webmaster', 'seo-wordpress'); ?></a>
                </span>
            </div>
        </div>

        <!-- Google Analytics -->
        <div class="aiseo-form-section" id="aiseo-settings-analytics" data-section-group="connections" role="tabpanel" aria-labelledby="aiseo-settings-tab-connections">
            <h2 class="aiseo-section-title"><?php esc_html_e('Google Analytics', 'seo-wordpress'); ?></h2>

            <?php
            $render_switch(
                'aiseo_ga_enabled',
                __('Enable Google Analytics', 'seo-wordpress'),
                !empty($analytics_settings['enabled'])
            );
            ?>

            <div class="aiseo-conditional-group" data-depends-on="aiseo_ga_enabled"<?php echo empty($analytics_settings['enabled']) ? ' hidden' : ''; ?>>
                <div class="aiseo-form-group">
                    <label class="aiseo-form-label" for="aiseo_ga_tracking_id"><?php esc_html_e('Tracking ID', 'seo-wordpress'); ?></label>
                    <input type="text"
                           id="aiseo_ga_tracking_id"
                           name="aiseo_ga_tracking_id"
                           value="<?php echo esc_attr($analytics_settings['tracking_id']); ?>"
                           class="regular-text"
                           placeholder="<?php esc_attr_e('G-XXXXXXXXXX or UA-XXXXX-X', 'seo-wordpress'); ?>" />
                    <span class="aiseo-form-description">
                        <?php esc_html_e('Enter your GA4 (G-XXXXXXXXXX) or Universal Analytics (UA-XXXXX-X) tracking ID.', 'seo-wordpress'); ?>
                    </span>
                </div>

                <?php
                $render_switch(
                    'aiseo_ga_anonymize_ip',
                    __('Anonymize IP addresses (recommended for GDPR compliance)', 'seo-wordpress'),
                    !empty($analytics_settings['anonymize_ip'])
                );
                $render_switch(
                    'aiseo_ga_track_logged_in',
                    __('Track logged-in users', 'seo-wordpress'),
                    !empty($analytics_settings['track_logged_in'])
                );
                $render_switch(
                    'aiseo_ga_track_admin',
                    __('Track admin pages', 'seo-wordpress'),
                    !empty($analytics_settings['track_admin'])
                );
                ?>
            </div>
        </div>

        <!-- Submit Button -->
        <div class="aiseo-settings-save">
            <span class="aiseo-unsaved-badge" id="aiseo-unsaved-badge" hidden>
                <span class="aiseo-status-dot" aria-hidden="true"></span>
                <?php esc_html_e('Unsaved changes', 'seo-wordpress'); ?>
            </span>
            <button type="submit" name="aiseo_settings_submit" class="button button-primary button-large">
                <span class="dashicons dashicons-saved" aria-hidden="true"></span>
                <?php esc_html_e('Save Settings', 'seo-wordpress'); ?>
            </button>
        </div>
    </form>
</div>
<?php
}
aiseo_render_settings_view();

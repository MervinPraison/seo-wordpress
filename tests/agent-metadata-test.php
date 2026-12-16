<?php
/**
 * Run with wp eval-file tests/agent-metadata-test.php on a disposable WordPress installation.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

global $wp_query;
$original = $wp_query;
$checks = 0;
$check = static function ($result, $name) use (&$checks) {
    if (!$result) {
        throw new RuntimeException($name);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $name);
};
$options = array(
    'show_on_front' => 'posts', 'blogdescription' => 'Public tagline', 'blogname' => 'Example',
    'aiseo_home_description' => 'Our <b>public</b> summary', 'aiseo_enable_schema' => '1',
    'aiseo_organization_details' => array(), 'aiseo_organization_sameas' => array(),
    'aiseo_schema_person_id' => 0, 'aiseo_site_represents' => 'organization', 'aiseo_default_og_image' => 0,
    'aiseo_twitter_site' => '', 'aiseo_title_templates' => array(),
    'admin_email' => 'private@example.org',
);
$hooks = array();
foreach (array_keys($options) as $key) {
    $hooks[$key] = static function () use (&$options, $key) {
        return $options[$key];
    };
    add_filter('pre_option_' . $key, $hooks[$key]);
}
$icon = 'https://cdn.example.org/icon.png?v=4';
$logo = 0;
$get_icon = static function () use (&$icon) {
    return $icon;
};
$get_logo = static function () use (&$logo) {
    return $logo;
};
$images = static function ($image, $id) {
    return in_array($id, array(981001, 981002, 981003), true)
        ? array('https://cdn.example.org/' . $id . '.jpg', 1200, 630, false) : false;
};
add_filter('get_site_icon_url', $get_icon, 999);
add_filter('theme_mod_custom_logo', $get_logo, 999);
add_filter('wp_get_attachment_image_src', $images, 999, 2);
$head = static function () {
    ob_start();
    try {
        (new AISEO_Social())->inject_social_tags();
        (new AISEO_Schema())->print_front_schema();
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    if (!preg_match('~<script[^>]+application/ld\+json[^>]*>(.*?)</script>~s', $html, $match)) {
        throw new RuntimeException('Missing homepage graph');
    }
    $graph = json_decode($match[1], true)['@graph'];
    return array($html, $graph[0], $graph[1]);
};
$post_id = 0;
try {
    $wp_query = new WP_Query();
    $wp_query->is_home = true;
    list($html, $site, $org) = $head();
    $check(substr_count($html, 'property="og:image"') === 1 && strpos($html, 'property="og:image" content="' . $icon . '"') !== false, 'Theme-provided icon on posts homepage');
    $check(strpos($html, 'name="twitter:image" content="' . $icon . '"') !== false, 'X card shares the icon');
    $check($org['logo']['url'] === $icon && !isset($org['logo']['width']), 'Publisher icon without fabricated dimensions');
    $check($org['description'] === 'Our public summary' && $site['description'] === $org['description'], 'Public homepage summary in both graph nodes');
    $check(!isset($org['contactPoint']) && !isset($org['address']) && strpos($html, 'private@example.org') === false, 'No inferred contact or address');
    $icon = 'data:image/png;base64,AAA';
    $options['aiseo_home_description'] = '';
    list($html, $site, $org) = $head();
    $check(!isset($org['logo']) && strpos($html, 'property="og:image"') === false, 'No invalid or empty image tags');
    $check($org['description'] === 'Public tagline', 'Tagline fallback');
    $logo = 981001;
    $options['aiseo_default_og_image'] = 981002;
    $options['aiseo_organization_details'] = array('logo_id' => 981003, 'email' => 'public@example.org', 'locality' => 'York', 'country' => 'GB');
    $options['aiseo_organization_sameas'] = array(home_url('/profile/'), home_url('/profile/'), 'javascript:alert(1)');
    $options['aiseo_twitter_site'] = '@sample';
    list($html, $site, $org) = $head();
    $check(strpos($html, 'property="og:image" content="https://cdn.example.org/981002.jpg"') !== false, 'Default share image wins over brand logo');
    $check($org['logo']['url'] === 'https://cdn.example.org/981003.jpg' && $org['logo']['width'] === 1200, 'Publisher uses its own logo');
    $check($org['contactPoint']['email'] === 'public@example.org' && !empty($org['contactPoint']['contactType']) && !isset($org['telephone']), 'Email-only contact');
    $check($org['address']['@type'] === 'PostalAddress' && $org['address']['addressLocality'] === 'York' && $org['@type'] === 'Organization', 'Partial address does not imply a storefront');
    $check($org['sameAs'] === array(home_url('/profile/'), 'https://x.com/sample'), 'Valid profiles only, deduplicated');
    $options['aiseo_default_og_image'] = 981004;
    $options['aiseo_organization_details'] = array('logo_id' => 981005, 'phone' => '+44 1234 123456', 'email' => 'invalid', 'street' => 'Example', 'locality' => 'York');
    list($html, $site, $org) = $head();
    $check(strpos($html, 'property="og:image" content="https://cdn.example.org/981001.jpg"') !== false && $org['logo']['url'] === 'https://cdn.example.org/981001.jpg', 'Deleted attachments fall through to theme logo');
    $check(!isset($org['email']) && $org['contactPoint']['telephone'] === $org['telephone'] && in_array('LocalBusiness', $org['@type'], true), 'Phone and local business preserved');
    $schema = new AISEO_Schema();
    $warm = $schema->aggregation_document(true);
    $check(isset($warm['@graph'][1]['address']), 'Organization address cached before changing identity');
    $options['aiseo_site_represents'] = 'person';
    foreach (array(0, PHP_INT_MAX) as $missing_id) {
        $options['aiseo_schema_person_id'] = $missing_id;
        list($html, $site, $missing) = $head();
        $check(array_diff(array_keys($missing), array('@id', '@type', 'name', 'url')) === array()
            && $missing['name'] === 'Example', 'Missing Person uses only the public site identity');
        $check($schema->aggregation_document()['@graph'][1] === $missing, 'Missing Person cannot reuse cached organization details');
    }
    delete_transient('aiseo_schema_aggregation_doc');
    $options['aiseo_schema_person_id'] = (int) get_users(array('fields' => 'ID', 'number' => 1))[0];
    list($html, $site, $person) = $head();
    $check($person['@type'] === 'Person' && !isset($person['address']) && !isset($person['telephone']) && !isset($person['logo']), 'Hidden organization details do not describe a Person');
    $options['aiseo_site_represents'] = 'organization';
    $post_id = wp_insert_post(array('post_type' => 'page', 'post_title' => 'Example', 'post_status' => 'draft', 'post_content' => '[tabs_vertical][tab title="General"][one_half]<p>Useful [SEO] text</p>[/one_half][/tab][/tabs_vertical]<img src="/photo.jpg">'), true);
    if (is_wp_error($post_id)) {
        throw new RuntimeException($post_id->get_error_message());
    }
    $post = get_post($post_id);
    $tags = (new AISEO_Social())->get_social_tags($post_id);
    $check((new AISEO_Meta())->get_meta_description($post) === 'Useful [SEO] text', 'Abandoned builder markup stripped, plain brackets retained');
    $check(AISEO_Helpers::strip_shortcodes_and_tags('[cf7form cf7key="contact-form-1"]') === '', 'Do not describe form configuration');
    $schema = (new AISEO_Schema())->generate_schema($post_id, 'webpage');
    $check($schema['main']['description'] === 'Useful [SEO] text' && $tags['open_graph']['og:description'] === $schema['main']['description'], 'Schema and share copy use the clean description');
    $check($tags['open_graph']['og:image'] === WP_Http::make_absolute_url('/photo.jpg', home_url('/')), 'Root-relative content image becomes absolute');
    update_post_meta($post_id, '_aiseo_noimageindex', '1');
    update_post_meta($post_id, '_aiseo_twitter_image', 981002);
    $tags = (new AISEO_Social())->get_social_tags($post_id);
    $check(empty($tags['twitter']['twitter:image']) && empty($tags['open_graph']['og:image']), 'Image suppression also overrides explicit social images');
} finally {
    if (is_int($post_id) && $post_id > 0) {
        wp_delete_post($post_id, true);
    }
    $wp_query = $original;
    foreach ($hooks as $key => $hook) {
        remove_filter('pre_option_' . $key, $hook);
    }
    remove_filter('get_site_icon_url', $get_icon, 999);
    remove_filter('theme_mod_custom_logo', $get_logo, 999);
    remove_filter('wp_get_attachment_image_src', $images, 999);
}
WP_CLI::success($checks . ' metadata checks passed');

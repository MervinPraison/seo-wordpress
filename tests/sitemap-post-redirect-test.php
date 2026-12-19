<?php
/** Run via wp eval-file on a disposable WordPress installation. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$assert = static function ($passed, $label) use (&$checks) {
    if (!$passed) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
$map = new AISEO_Sitemap();
$seed = strtolower(wp_generate_password(8, false));
$posts = array();
$enabled = static function () {
    return array('post');
};
$restrict_query = static function ($query) use (&$posts) {
    if ($query->get('aiseo_xml_sitemap')) {
        $query->set('post__in', array_values($posts));
    }
};
$read_map = static function ($method, $args = array()) use ($map, $assert) {
    $renderer = new ReflectionMethod($map, $method);
    $renderer->setAccessible(true);
    ob_start();
    try {
        $renderer->invokeArgs($map, $args);
        $source = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $xml = simplexml_load_string($source, 'SimpleXMLElement', LIBXML_NONET);
    $assert($xml instanceof SimpleXMLElement, 'Valid XML from ' . $method);
    return $xml;
};
$locations = static function ($xml) {
    return array_map('strval', $xml->xpath('/*/*/*[local-name()="loc"]'));
};

add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
add_filter('pre_option_aiseo_sitemap_post_types', $enabled);
add_action('pre_get_posts', $restrict_query);

try {
    $fixtures = array('replacement', '301', '308', '410', '302', '307', 'invalid', 'empty', 'unsupported', 'self');
    foreach ($fixtures as $name) {
        $image = home_url('/' . $seed . '-' . $name . '.jpg');
        $id = wp_insert_post(array(
            'post_type' => 'post',
            'post_status' => 'publish',
            'post_title' => 'Sitemap redirect ' . $seed . ' ' . $name,
            'post_content' => '<img src="' . esc_url($image) . '" alt="Fixture image">' . "\nhttps://youtu.be/dQw4w9WgXcQ",
            'post_excerpt' => 'Media fixture for the redirect eligibility test.',
            'meta_input' => array('_aiseo_schema_type' => 'newsarticle'),
        ), true);
        $assert(is_int($id) && $id > 0, 'Create fixture ' . $name);
        $posts[$name] = $id;
    }
    $permalinks = array_map('get_permalink', $posts);
    $replacement = $permalinks['replacement'];
    $relative = substr($replacement, strlen(untrailingslashit(home_url())));
    $assert(substr($relative, 0, 1) === '/', 'Same-site replacement has a root-relative form');
    $rules = array(
        '301' => array('301', $relative),
        '308' => array('308', $replacement),
        '410' => array('410', ''),
        '302' => array('302', $relative),
        '307' => array('307', $replacement),
        'invalid' => array('301', 'javascript:alert(1)'),
        'empty' => array('308', ''),
        'unsupported' => array('303', $replacement),
        'self' => array('301', untrailingslashit($permalinks['self'])),
    );
    foreach ($rules as $name => list($type, $target)) {
        update_post_meta($posts[$name], '_aiseo_redirect_type', $type);
        if ($target !== '') {
            update_post_meta($posts[$name], '_aiseo_redirect_to', $target);
        }
    }

    $retained = array_diff_key($permalinks, array_flip(array(301, 308, 410)));
    $post_xml = $read_map('output_sitemap', array('post'));
    $post_locs = $locations($post_xml);
    $assert(count($post_locs) === count($retained) && !array_diff($retained, $post_locs), 'Post map contains one row per eligible source and replacement');
    $assert(strpos($post_xml->asXML(), $seed . '-301.jpg') === false, 'A moved post supplies no inline image');
    $assert(strpos($post_xml->asXML(), $seed . '-replacement.jpg') !== false, 'The replacement supplies its own inline image');

    foreach (array('image', 'video', 'news') as $kind) {
        $media_locs = $locations($read_map('output_' . $kind . '_sitemap'));
        $assert(count($media_locs) === count($retained) && !array_diff($retained, $media_locs), 'Only eligible sources supply rows to the ' . $kind . ' map');
    }

    $generation = get_option('aiseo_sitemap_generation');
    $assert($locations($read_map('output_sitemap', array('post'))) === $post_locs, 'Read the primed XML cache');
    update_post_meta($posts['302'], '_aiseo_redirect_type', '301');
    $assert($generation !== get_option('aiseo_sitemap_generation'), 'A redirect status change invalidates the sitemap cache');
    $assert(!in_array($permalinks['302'], $locations($read_map('output_sitemap', array('post'))), true), 'The refreshed map omits the newly permanent redirect');
    delete_post_meta($posts['302'], '_aiseo_redirect_to');
    $assert(in_array($permalinks['302'], $locations($read_map('output_sitemap', array('post'))), true), 'Removing the target restores sitemap eligibility');
    update_post_meta($posts['302'], '_aiseo_redirect_type', '302');
    update_post_meta($posts['302'], '_aiseo_redirect_to', $relative);
    update_post_meta($posts['410'], '_aiseo_redirect_to', $replacement);
    $assert(!in_array($permalinks['410'], $locations($read_map('output_sitemap', array('post'))), true), 'A stale destination does not override a 410');

    if (getenv('AISEO_REDIRECT_HTTP') === '1') {
        $assert(wp_parse_url(home_url(), PHP_URL_HOST) === '127.0.0.1', 'HTTP checks require a loopback WordPress fixture');
        foreach (array(301, 308, 410, 302, 307) as $code) {
            $assert(wp_parse_url($permalinks[$code], PHP_URL_HOST) === '127.0.0.1', 'Fixture permalink uses loopback for ' . $code);
            $response = wp_remote_get($permalinks[$code], array('redirection' => 0));
            $assert(!is_wp_error($response) && wp_remote_retrieve_response_code($response) === $code, 'First response has status ' . $code);
            $assert(wp_remote_retrieve_header($response, 'location') === ($code === 410 ? '' : $replacement), 'First response has the expected Location for ' . $code);
        }
    }

    delete_post_meta($posts['410'], '_aiseo_redirect_type');
    $assert(in_array($permalinks['410'], $locations($read_map('output_sitemap', array('post'))), true), 'Removing a 410 restores sitemap eligibility');
} finally {
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    remove_action('pre_get_posts', $restrict_query);
    remove_filter('pre_option_aiseo_sitemap_post_types', $enabled);
    remove_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
}

WP_CLI::success($checks . ' redirect sitemap checks passed.');

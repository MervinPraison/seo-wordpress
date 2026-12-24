<?php
/** Run via wp eval-file on a disposable WordPress installation. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$assert = static function ($condition, $label) use (&$checks) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
$previous = array();
$options = array(
    'blog_public' => '1',
    'show_on_front' => 'posts',
    'page_on_front' => 0,
    'aiseo_enable_llms' => '1',
    'aiseo_enable_llms_full' => '1',
    'aiseo_llms_types' => array('post', 'page'),
    'aiseo_enable_schema' => '1',
    'aiseo_enable_schema_aggregation' => '1',
    'aiseo_enable_indexnow' => '0',
    'aiseo_agent_settings' => array('markdown_twins' => '1', 'accept_markdown' => '1', 'public_api' => '1'),
);
foreach (array_merge(array_keys($options), array('aiseo_indexnow_history', 'aiseo_indexnow_key')) as $option) {
    $previous[$option] = get_option($option, null);
}
$seed = strtolower(wp_generate_password(10, false));
$marker = 'Discovery retirement ' . $seed;
$posts = array();
$url = '';
$submissions = array();
$mock_indexnow = static function ($result, $args, $endpoint) use (&$submissions) {
    if ($endpoint !== AISEO_IndexNow::ENDPOINT) {
        return $result;
    }
    $submissions[] = json_decode($args['body'], true)['urlList'];
    return array('headers' => array(), 'body' => '', 'response' => array('code' => 200));
};

try {
    foreach ($options as $key => $value) {
        update_option($key, $value);
    }
    foreach (array('post', 'page') as $type) {
        $id = wp_insert_post(array(
            'post_type' => $type, 'post_status' => 'publish', 'post_title' => $marker . ' ' . $type,
            'post_content' => 'This is the public fixture ' . $seed,
        ), true);
        $assert(is_int($id) && $id > 0, 'Create ' . $type . ' fixture');
        $posts[$type] = $id;
    }
    $post = get_post($posts['post']);
    $url = get_permalink($post);
    $twin = AISEO_Agent_Discovery::markdown_url_for_post($post);
    $llms = new AISEO_Llms();
    $schema = new AISEO_Schema();
    $markdown = new AISEO_Markdown();
    $documents = static function () use ($llms, $schema, $markdown) {
        return array(
            'Markdown index' => $markdown->render_index(),
            'llms.txt' => $llms->document(),
            'llms-full.txt' => $llms->document_full(),
            'schema map' => wp_json_encode($schema->aggregation_document()),
            'public posts API' => wp_json_encode(AISEO_Public_API::get(AISEO_Public_API::ROOT . 'posts', '10')[1]),
        );
    };
    foreach ($documents() as $name => $body) {
        $assert(strpos($body, $marker . ' post') !== false, 'Public post is visible in ' . $name);
    }
    $old_schema = get_transient('aiseo_schema_aggregation_doc');
    $assert(is_array($old_schema) && get_transient(AISEO_Llms::cache_key(false)) && get_transient(AISEO_Llms::cache_key(true)), 'Warm discovery caches before retiring the post');
    update_post_meta($post->ID, '_aiseo_redirect_type', '410');
    foreach ($documents() as $name => $body) {
        $assert(strpos($body, $marker . ' post') === false, 'Retired post is omitted from ' . $name);
    }
    // Simulate a persisted schema projection from before the retirement rule existed.
    $old_schema['_visitor_projection'] = true;
    set_transient('aiseo_schema_aggregation_doc', $old_schema);
    $assert(strpos(wp_json_encode($schema->aggregation_document()), $marker . ' post') === false, 'Ignore the previous schema cache format on upgrade');

    $home_twin = home_url('/index.md');
    $assert(strpos($llms->document(), $home_twin) !== false, 'The public homepage Markdown is advertised');
    update_post_meta($posts['page'], '_aiseo_redirect_type', '410');
    update_option('show_on_front', 'page');
    $assert(strpos($llms->document(), $home_twin) !== false, 'The homepage Markdown is advertised while no static page is selected');
    update_option('page_on_front', $posts['page']);
    $assert($markdown->render_index() === '' && strpos($llms->document(), $home_twin) === false, 'The retired static front page no longer advertises or renders Markdown');

    if (getenv('AISEO_RETIREMENT_HTTP') === '1') {
        $assert((bool) get_option('permalink_structure'), 'HTTP checks require pretty permalinks');
        $fetch = static function ($address, $accept, $status) use ($assert) {
            $assert(wp_parse_url($address, PHP_URL_HOST) === '127.0.0.1', 'Use a loopback fixture for HTTP checks');
            $response = wp_remote_get($address, array('headers' => array('Accept' => $accept), 'redirection' => 0));
            $assert(!is_wp_error($response) && wp_remote_retrieve_response_code($response) === $status, 'Expected ' . $status . ' at ' . $address . ', received ' . wp_remote_retrieve_response_code($response));
            return wp_remote_retrieve_body($response);
        };
        foreach (array(
            array($url, 'text/html', 410),
            array($url, 'text/markdown', 410),
            array(add_query_arg('aiseo_format', 'markdown', $url), 'text/markdown', 410),
            array($twin, 'text/markdown', 404),
            array($home_twin, 'text/markdown', 404),
            array(home_url('/llms.txt'), 'text/markdown', 200),
            array(home_url('/llms-full.txt'), 'text/markdown', 200),
            array(home_url('/aiseo-schema.json'), 'application/ld+json', 200),
            array(home_url(AISEO_Public_API::ROOT . 'posts'), 'application/json', 200),
        ) as list($address, $accept, $status)) {
            $body = $fetch($address, $accept, $status);
            // The HTML theme can link to the requested URL on its 410 error page.
            $assert(strpos($body, 'This is the public fixture ' . $seed) === false, 'No retired fixture text in ' . $address);
            if ($status !== 410) {
                $assert(strpos($body, $marker) === false, 'No retired fixture listing in ' . $address);
            }
        }
    }

    update_option('aiseo_enable_indexnow', '1');
    add_filter('pre_http_request', $mock_indexnow, 10, 3);
    $indexnow = new AISEO_IndexNow();
    $indexnow->queue_submission('publish', 'publish', $post);
    $assert((bool) wp_next_scheduled('aiseo_indexnow_submit', array($url)), 'IndexNow can queue the retired original URL');
    $assert(!is_wp_error($indexnow->submit_url($url)) && $submissions === array(array($url)), 'IndexNow still sends a removal notification for that URL');
    update_post_meta($post->ID, '_aiseo_noindex', '1');
    $assert(is_wp_error($indexnow->submit_url($url)) && count($submissions) === 1, 'IndexNow still honors the noindex guard');
    update_option('aiseo_enable_indexnow', '0');
    delete_post_meta($post->ID, '_aiseo_noindex');
    delete_post_meta($post->ID, '_aiseo_redirect_type');
    delete_post_meta($posts['page'], '_aiseo_redirect_type');
    $assert(strpos($llms->document(), $home_twin) !== false && strpos($markdown->render_index(), $seed) !== false, 'Restoring the static front page restores its Markdown');
    update_option('show_on_front', 'posts');
    foreach ($documents() as $name => $body) {
        $assert(strpos($body, $marker . ' post') !== false, 'Restored post is visible in ' . $name);
    }
    if (isset($fetch)) {
        $assert(strpos($fetch($twin, 'text/markdown', 200), $seed) !== false, 'The restored post serves its Markdown twin again');
    }
} finally {
    remove_filter('pre_http_request', $mock_indexnow, 10);
    if ($url !== '') {
        wp_clear_scheduled_hook('aiseo_indexnow_submit', array($url));
    }
    update_option('aiseo_enable_indexnow', '0');
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    foreach ($previous as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
}

WP_CLI::success($checks . ' discovery retirement checks passed.');

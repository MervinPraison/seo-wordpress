<?php
/** Run via wp eval-file as an administrator on a disposable test site. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$before = array();
foreach (array('blog_public', 'show_on_front', 'page_on_front', 'aiseo_llms_types', 'aiseo_llms_limit', 'aiseo_agent_settings', 'wp_page_for_privacy_policy', 'aiseo_enable_schema', 'aiseo_enable_schema_aggregation') as $key) {
    $before[$key] = get_option($key, null);
}
$checks = 0;
$assert = static function ($ok, $label) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
$id = 0;
$policy_id = 0;
$user_id = get_current_user_id();
$restricted = false;
$rule = static function ($allowed, $post) use (&$id, &$restricted) {
    return $allowed && ($post->ID !== $id || !$restricted || is_user_logged_in());
};
try {
    update_option('blog_public', '1');
    update_option('show_on_front', 'posts');
    update_option('aiseo_enable_schema', '1');
    update_option('aiseo_enable_schema_aggregation', '1');
    update_option('aiseo_agent_settings', AISEO_Agent_Discovery::sanitize_settings(array('public_api' => '1')));
    update_option('aiseo_llms_limit', 50);
    delete_option('aiseo_llms_types');
    $index = new AISEO_Llms();
    $markdown = new AISEO_Markdown();
    $marker = wp_generate_password(12, false);
    $title = 'Discovery ' . $marker;
    $visible = 'Visible' . $marker;
    $omit = 'Excluded' . $marker;
    $private_block = "<!-- wp:example/restricted --><p>$omit</p><!-- /wp:example/restricted -->";
    $id = wp_insert_post(array(
        'post_title'   => $title,
        'post_content' => $private_block . "<!-- wp:paragraph --><p>$visible</p><!-- /wp:paragraph -->",
        'post_status'  => 'publish',
    ));
    $assert($id > 0, 'create mixed-visibility post');
    $post = get_post($id);
    foreach (array(
        'post'       => $markdown->render_post($post),
        'home'       => $markdown->render_index(),
        'short'      => $index->document(),
        'full'       => $index->document_full(),
    ) as $label => $text) {
        $assert(strpos($text, $visible) !== false && strpos($text, $omit) === false, 'public text only in ' . $label);
    }
    if (class_exists('AISEO_Public_Skills')) {
        $skills_url = home_url(AISEO_Public_Skills::INDEX_PATH);
        $assert(strpos($index->document(), $skills_url) !== false, 'enabled API advertises the skills index');
        add_filter('aiseo_public_skills_enabled', '__return_false');
        $assert(strpos($index->document(), $skills_url) === false && strpos($index->document_full(), $skills_url) === false, 'skills opt-out takes precedence over cached links');
        remove_filter('aiseo_public_skills_enabled', '__return_false');
    }
    $assert(in_array($title, array_column(AISEO_Public_API::get(AISEO_Public_API::ROOT . 'posts', '10')[1]['posts'], 'title'), true), 'API lists the public fixture');
    $schema = new AISEO_Schema();
    $projection = $schema->aggregation_document(true);
    $encoded = wp_json_encode($projection);
    $assert(strpos($encoded, $visible) !== false && strpos($encoded, $omit) === false, 'schema map has public text only');
    $assert($schema->aggregation_document() === $projection && !isset($projection['_visitor_projection']), 'schema cache maintains the public contract');
    $assert(!AISEO_Markdown::requires_filtered_summary('<!-- wp:paragraph --><p>Public</p><!-- /wp:paragraph -->')
        && AISEO_Markdown::requires_filtered_summary('<!-- wp:group -->' . $private_block . '<!-- /wp:group -->'), 'only restricted blocks need a limited projection');
    $copy = clone $post;
    $copy->post_content = $private_block;
    $assert($markdown->public_summary($copy) === '' && strpos($markdown->render_post($copy), $omit) === false, 'empty safe body stays empty');
    $copy->post_excerpt = $private_block;
    $assert($markdown->public_summary($copy) === '', 'excerpt follows the same block rules');
    $html = "<p>$visible<span hidden>$omit</span></p><pre><code><span data-nosnippet>$omit</span></code></pre><form>$omit</form>";
    $converted = $markdown->html_to_markdown($html);
    $assert(strpos($converted, $omit) === false && (!class_exists('DOMDocument') || !class_exists('DOMXPath') || strpos($converted, $visible) !== false), 'skip excluded HTML including code descendants');
    $assert(get_transient(AISEO_Llms::cache_key(false)) !== false && get_transient(AISEO_Llms::cache_key(true)) !== false, 'warm static indexes');

    $home = untrailingslashit(home_url('/'));
    $origin_key = AISEO_Llms::cache_key(false);
    $alias = 'https://discovery-alias.example.test/subdirectory';
    $alias_home = static function ($url) use ($home, $alias) {
        return $alias . substr($url, strlen($home));
    };
    $with_alias = static function ($callback) use ($alias_home) {
        add_filter('home_url', $alias_home);
        try {
            $callback();
        } finally {
            remove_filter('home_url', $alias_home);
        }
    };
    $with_alias(static function () use ($index, $home, $alias, $assert, $origin_key) {
        $assert(AISEO_Llms::cache_key(false) !== $origin_key, 'alternate host and home path have their own key');
        foreach (array($index->document(), $index->document_full()) as $body) {
            $assert(strpos($body, $alias . '/') !== false && strpos($body, $home . '/') === false, 'documents use the current site URL');
        }
    });
    $alternate_locale = static function () {
        return 'de_DE';
    };
    if (get_locale() !== $alternate_locale()) {
        add_filter('locale', $alternate_locale);
        try {
            $assert(AISEO_Llms::cache_key(false) !== $origin_key, 'alternate locale has its own key');
        } finally {
            remove_filter('locale', $alternate_locale);
        }
    }
    update_post_meta($id, '_aiseo_nosnippet', '1');
    $with_alias(static function () use ($index, $title, $assert) {
        $assert(strpos($index->document(), $title) === false && strpos($index->document_full(), $title) === false,
            'visibility changes invalidate cached alternate host documents');
        delete_transient(AISEO_Llms::cache_key(false));
        delete_transient(AISEO_Llms::cache_key(true));
    });
    delete_post_meta($id, '_aiseo_nosnippet');
    $assert(strpos($index->document(), $title) !== false && strpos($index->document_full(), $title) !== false,
        'original host retains its own refreshed documents');

    add_filter('aiseo_markdown_can_expose_post', $rule, 10, 2);
    $restricted = true;
    $assert(strpos($index->document(), $title) === false && strpos($index->document_full(), $title) === false, 'new visitor restriction takes precedence over warmed cache');
    $api = AISEO_Public_API::get(AISEO_Public_API::ROOT . 'posts', '10');
    $rpc = AISEO_Public_API::rpc(wp_json_encode(array(
        'jsonrpc' => '2.0', 'id' => 1, 'method' => 'tools/call',
        'params' => array('name' => 'listRecentPosts', 'arguments' => array('limit' => 10)),
    )));
    $assert($api[0] === 200 && !in_array($title, array_column($api[1]['posts'], 'title'), true), 'PHP API obeys visitor restriction');
    $assert($rpc[0] === 200 && $rpc[1]['result']['structuredContent'] === $api[1], 'MCP obeys the same restriction');
    $rest = $schema->rest_aggregation();
    $assert($rest instanceof WP_REST_Response && strpos(wp_json_encode($rest->get_data()), $title) === false, 'REST schema checks current visitor access before reading cache');
    $assert(strpos($rest->get_headers()['Cache-Control'], 'no-store') !== false, 'schema REST response is not shared by HTTP caches');
    $assert(get_current_user_id() === $user_id, 'reader identity restored');
    AISEO_Llms::clear_cache();
    $restricted = false;
    delete_transient('aiseo_schema_aggregation_doc');
    $assert(strpos(wp_json_encode($schema->aggregation_document()), $visible) !== false
        && get_transient('aiseo_schema_aggregation_doc') === false, 'dynamic schema does not populate a shared transient');
    $assert(strpos($index->document(), $title) !== false && strpos($index->document_full(), $title) !== false, 'visitor rule permits post again');
    $assert(get_transient(AISEO_Llms::cache_key(false)) === false && get_transient(AISEO_Llms::cache_key(true)) === false, 'dynamic results are not shared');
    remove_filter('aiseo_markdown_can_expose_post', $rule, 10);
    $index->document();
    $index->document_full();
    add_option('aiseo_llms_types', array('page'));
    $assert(strpos($index->document(), $title) === false && strpos($index->document_full(), $title) === false, 'first post-type exclusion invalidates both indexes');
    delete_option('aiseo_llms_types');
    $assert(strpos($index->document(), $title) !== false && strpos($index->document_full(), $title) !== false, 'removing post-type restriction invalidates both indexes');
    $policy_id = wp_insert_post(array(
        'post_type' => 'page', 'post_title' => 'Policy ' . $marker, 'post_status' => 'draft',
    ));
    $assert($policy_id > 0, 'create disposable privacy policy');
    update_option('wp_page_for_privacy_policy', $policy_id);
    $assert(strpos($index->document(), '[Privacy policy](') === false, 'draft policy has no reference');
    wp_update_post(array('ID' => $policy_id, 'post_status' => 'publish'));
    $policy_link = '[Privacy policy](' . get_permalink($policy_id) . ')';
    $assert(strpos($index->document(), $policy_link) !== false && strpos($index->document_full(), $policy_link) !== false, 'published WordPress privacy policy advertised');
    update_option('wp_page_for_privacy_policy', 0);
    $assert(strpos($index->document(), $policy_link) === false, 'removing the assigned policy clears the cached reference');
    update_option('wp_page_for_privacy_policy', $policy_id);
    update_option('aiseo_llms_types', array('post'));
    $assert(strpos($index->document(), $policy_link) === false, 'excluded page type has no reference');
    delete_option('aiseo_llms_types');
    update_post_meta($policy_id, '_aiseo_nosnippet', '1');
    $assert(strpos($index->document(), $policy_link) === false, 'restricted policy has no reference');
    delete_post_meta($policy_id, '_aiseo_nosnippet');
    wp_update_post(array('ID' => $policy_id, 'post_password' => $marker));
    $assert(strpos($index->document(), $policy_link) === false, 'password-protected policy has no reference');
    update_option('blog_public', '0');
    $assert(!$schema->rest_aggregation_permission() && is_wp_error($schema->rest_aggregation())
        && $schema->aggregation_document()['@graph'] === array(), 'private site suppresses schema map');
    $assert($index->document() === '' && $index->document_full() === '' && $markdown->render_index() === '', 'private sites generate no public index');
    update_option('blog_public', '1');
    update_post_meta($id, '_aiseo_nosnippet', '1');
    $assert($markdown->render_index($post) === '', 'restricted posts page has no Markdown index');
    update_option('show_on_front', 'page');
    update_option('page_on_front', $id);
    $assert($markdown->render_index() === '', 'restricted front page does not fall back to a generic index');
} finally {
    remove_filter('aiseo_public_skills_enabled', '__return_false');
    remove_filter('aiseo_markdown_can_expose_post', $rule, 10);
    wp_set_current_user($user_id);
    foreach ($before as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
    if ($policy_id) {
        wp_delete_post($policy_id, true);
    }
    if ($id) {
        wp_delete_post($id, true);
    }
    AISEO_Llms::clear_cache();
}
WP_CLI::success($checks . ' discovery privacy checks passed');

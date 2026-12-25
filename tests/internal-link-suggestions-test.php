<?php
/** Run on a disposable WordPress install using wp eval-file. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

function wc_memberships_is_post_content_restricted($post_id) {
    return !is_user_logged_in() && in_array((int) $post_id, $GLOBALS['aiseo_link_membership_fixture'], true);
}

$GLOBALS['aiseo_link_membership_fixture'] = array();
$checks = 0;
$verify = static function ($condition, $label) use (&$checks) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
$ids = array();
$create = static function ($title, $args = array()) use (&$ids) {
    $id = wp_insert_post(array_merge(array(
        'post_title' => $title,
        'post_content' => 'Gardening supplies and greenhouse care',
        'post_status' => 'publish',
        'post_type' => 'aiseo_link_fixture',
    ), $args), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $ids[] = $id;
    return $id;
};

$types_before = get_option('aiseo_sitemap_post_types');
$reviewer_id = get_current_user_id();
$previous_key = getenv('OPENAI_API_KEY');
$prompts = array();
$response_ids = array();
$filter_protected = 0;
$access_filter = static function ($required, $post) use (&$filter_protected) {
    return $required || (!is_user_logged_in() && (int) $post->ID === $filter_protected);
};
$intercept = static function ($pre, $args, $url) use (&$prompts, &$response_ids) {
    if ($url !== AISEO_API::API_ENDPOINT) {
        return new WP_Error('fixture_blocked', 'Only the mocked provider is available.');
    }
    $request = json_decode($args['body'], true);
    $prompt = $request['messages'][1]['content'];
    $prompts[] = $prompt;
    $content = strpos($prompt, 'Available Posts:') !== false ? $response_ids : array('greenhouse care');
    return array(
        'response' => array('code' => 200),
        'body' => wp_json_encode(array(
            'choices' => array(array('message' => array('content' => wp_json_encode($content)))),
        )),
    );
};

register_post_type('aiseo_link_fixture', array('public' => true));
register_post_type('aiseo_link_hidden', array('public' => true, 'publicly_queryable' => false));
update_option('aiseo_sitemap_post_types', array('aiseo_link_fixture', 'aiseo_link_hidden'));
putenv('OPENAI_API_KEY=fixture-local-mock');
add_filter('pre_http_request', $intercept, 10, 3);
add_filter('post_password_required', $access_filter, 10, 2);
add_shortcode('aiseo_member_fixture', '__return_empty_string');
$linking = new AISEO_Internal_Linking();

try {
    $source = $create('Gardening guide', array(
        'post_content' => 'Gardening supplies and greenhouse care [aiseo_member_fixture]Member-only source shortcode[/aiseo_member_fixture]',
    ));
    $target = $create('Greenhouse care', array(
        'post_content' => '<!-- wp:paragraph --><p>Gardening and greenhouse care</p><!-- /wp:paragraph -->'
            . '<!-- wp:example/restricted --><p>Member-only block</p><!-- /wp:example/restricted -->',
    ));
    $excluded = $create('Excluded gardening page');
    $protected = $create('Protected gardening notes', array('post_password' => 'fixture-only', 'post_content' => 'Protected fixture text'));
    $private = $create('Private gardening notes', array('post_status' => 'private'));
    $hidden = $create('Hidden gardening notes', array('post_type' => 'aiseo_link_hidden'));
    $member_only = $create('Members gardening notes', array('post_content' => 'Members fixture text'));
    $filter_protected = $create('Filter-protected gardening notes', array('post_content' => 'Filter-protected fixture text'));
    $GLOBALS['aiseo_link_membership_fixture'][] = $member_only;
    $draft_source = $create('Draft gardening guide', array('post_status' => 'draft'));
    update_post_meta($protected, '_aiseo_cornerstone', '1');

    $response_ids = array(
        array('id' => $protected), array('id' => $private), array('id' => $hidden), array('id' => $member_only), array('id' => $filter_protected),
        array('id' => $excluded), array('id' => $source), array('id' => array($target)),
        array('id' => (string) $target, 'relevance_score' => 0.9), array('id' => $target),
    );
    set_transient('aiseo_linking_suggestions_' . $source, array(
        'suggestions' => array(array('post_id' => $target, 'reason' => 'Old provider output')),
    ), HOUR_IN_SECONDS);
    $options = array('exclude_ids' => array($excluded));
    $result = $linking->get_suggestions($source, $options);
    $verify(count($prompts) === 2, 'A public candidate gets one ranking and one anchor request.');
    $verify(strpos($prompts[0], 'Greenhouse care') !== false, 'The public destination is offered to the provider.');
    foreach (array(
        'Protected fixture text', 'Private gardening notes', 'Hidden gardening notes',
        'Members fixture text', 'Excluded gardening page', 'Member-only source shortcode', 'Member-only block', 'Filter-protected fixture text',
    ) as $excluded_text) {
        $verify(strpos(implode("\n", $prompts), $excluded_text) === false, 'Unavailable destinations stay out of the provider requests.');
    }
    $verify($reviewer_id > 0 && get_current_user_id() === $reviewer_id, 'Membership checks restore the signed-in reviewer.');
    $verify(array_column($result['suggestions'], 'post_id') === array($target), 'Only unique, offered IDs become suggestions.');
    $verify($result['suggestions'][0]['anchor_suggestions'] === array('greenhouse care'), 'Valid provider anchors still work.');

    $result = $linking->get_suggestions($source, $options);
    $verify($result['cached'] && count($prompts) === 2, 'A fresh cache hit needs no provider call.');
    wp_update_post(array('ID' => $source, 'post_content' => 'Gardening supplies, greenhouse care, and irrigation'));
    $result = $linking->get_suggestions($source, $options);
    $verify(!$result['cached'] && strpos($prompts[2], 'irrigation') !== false, 'An edit to the source refreshes the suggestion context.');
    wp_update_post(array('ID' => $target, 'post_name' => 'greenhouse-care-updated'));
    $result = $linking->get_suggestions($source, $options);
    $verify(!$result['cached'] && $result['suggestions'][0]['post_url'] === get_permalink($target), 'A changed permalink invalidates the stored suggestion.');
    wp_update_post(array('ID' => $target, 'post_password' => 'updated-fixture'));
    $result = $linking->get_suggestions($source, $options);
    $verify($result['suggestions'] === array(), 'A newly protected destination is removed from cached suggestions.');

    $request_count = count($prompts);
    $result = $linking->get_suggestions($protected);
    $verify(count($prompts) === $request_count && !is_wp_error($result), 'Explicitly selected password-protected sources stay local.');
    $result = $linking->get_suggestions($private);
    $targets = array_column($result['suggestions'], 'post_id');
    sort($targets);
    $verify(count($prompts) === $request_count && $targets === array($source, $excluded), 'Private sources still receive local keyword suggestions.');
    $linking->get_suggestions($member_only, array('limit' => array(5), 'exclude_ids' => array(array($excluded))));
    $verify(count($prompts) === $request_count, 'Membership-protected sources stay local and accept only scalar option values.');

    $response_ids = array(array('id' => $source));
    $result = $linking->get_suggestions($draft_source, array('use_cache' => false));
    $verify(count($prompts) === $request_count + 2 && $result['suggestions'][0]['post_id'] === $source, 'An intentionally selected draft still supports assisted suggestions.');

    $prompts = array();
    $batch = $linking->batch_process_suggestions(array('post_type' => 'aiseo_link_fixture', 'force_refresh' => true));
    $verify($batch['processed'] === 2, 'The batch processes only public, unprotected sources.');
    foreach (array('Protected fixture text', 'Members fixture text') as $excluded_text) {
        $verify(strpos(implode("\n", $prompts), $excluded_text) === false, 'No protected source content is sent in the batch.');
    }
} finally {
    remove_filter('pre_http_request', $intercept, 10);
    remove_filter('post_password_required', $access_filter, 10);
    remove_shortcode('aiseo_member_fixture');
    putenv($previous_key === false ? 'OPENAI_API_KEY' : 'OPENAI_API_KEY=' . $previous_key);
    foreach ($ids as $id) {
        $linking->clear_cache($id);
        delete_transient('aiseo_linking_suggestions_' . $id);
        wp_delete_post($id, true);
    }
    if ($types_before === false) {
        delete_option('aiseo_sitemap_post_types');
    } else {
        update_option('aiseo_sitemap_post_types', $types_before);
    }
    unregister_post_type('aiseo_link_fixture');
    unregister_post_type('aiseo_link_hidden');
    unset($GLOBALS['aiseo_link_membership_fixture']);
}

WP_CLI::success($checks . ' internal link suggestion checks passed.');

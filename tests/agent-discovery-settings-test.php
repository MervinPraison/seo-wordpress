<?php
/** Exercise discovery settings and index cache invalidation on a disposable test site. */
if ( ! defined( 'ABSPATH' ) || ! defined( 'WP_CLI' ) || ! WP_CLI || ! current_user_can( 'manage_options' ) ) {
    exit;
}
$before = array();
foreach (array('blog_public', 'aiseo_agent_settings', 'aiseo_llms_extra') as $key) {
    $before[$key] = get_option($key, null);
}
$checks = 0;
$assert = static function ($ok, $label) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
try {
    foreach (array('?key=example', '?access_token=example', '#example', '?rest_route=/mcp&key=test') as $suffix) {
        $custom = array('mcp_endpoint_url' => 'https://1.1.1.1/mcp' . $suffix);
        $assert(AISEO_Agent_Discovery::active_mcp_endpoint($custom) === '', 'Do not publish a credential-bearing endpoint.');
    }
    $plain = 'https://1.1.1.1/?rest_route=/mcp/v1';
    $assert(AISEO_Agent_Discovery::active_mcp_endpoint(array('mcp_endpoint_url' => $plain)) === $plain, 'Plain permalink support.');
    update_option('blog_public', '1');
    delete_option('aiseo_agent_settings');
    delete_option('aiseo_llms_extra');
    AISEO_Llms::clear_cache();
    $index = new AISEO_Llms();
    $user_id = get_current_user_id();
    $readers = array();
    $reader = static function ($types) use (&$readers) {
        $readers[] = get_current_user_id();
        return $types;
    };
    add_filter('pre_option_aiseo_llms_types', $reader);
    $default = $index->document();
    $index->document_full();
    remove_filter('pre_option_aiseo_llms_types', $reader);
    $assert(count($readers) >= 2 && !array_filter($readers) && get_current_user_id() === $user_id, 'public indexes build as visitor and restore account');
    $assert(!AISEO_Public_API::enabled() && strpos($default, 'openapi.json') === false, 'no API by default');
    $assert(strpos($default, '## When to use') !== false, 'default guidance');
    foreach (array('false', '0', array('1'), 'anything') as $bad) {
        $assert(AISEO_Agent_Discovery::sanitize_settings(array('public_api' => $bad))['public_api'] === '0', 'explicit opt-in required');
    }
    $settings = AISEO_Agent_Discovery::sanitize_settings(array('public_api' => '1', 'mcp_server_card' => '1', 'accept_markdown' => '1'));
    add_option('aiseo_agent_settings', $settings);
    $doc = $index->document();
    foreach (array('Accept: text/markdown', '/openapi.json', '/api/praison-seo/', '/.well-known/mcp)', '/.well-known/mcp/server-card.json') as $expected) {
        $assert(strpos($doc, $expected) !== false, 'missing index reference ' . $expected);
    }
    $card = (new AISEO_Public_API())->server_card(AISEO_Agent_Discovery::build_mcp_server_card());
    $assert($card['endpoint'] === home_url('/.well-known/mcp') && $card['authentication']['type'] === 'none', 'read-only local service');
    $external = (new AISEO_Public_API())->server_card(array('endpoint' => 'https://example.org/mcp', 'authentication' => array('type' => 'wordpress')));
    $assert($external['authentication']['type'] === 'wordpress', 'external authentication preserved');
    add_option('aiseo_llms_extra', "## When to use these guides\n\n- Read the examples.");
    $assert(substr_count($index->document(), '## When to use') === 1, 'preserve custom guidance');
    delete_option('aiseo_agent_settings');
    $assert(strpos($index->document(), 'openapi.json') === false, 'remove stale references');
} finally {
    foreach ($before as $key => $old) {
        if ($old === null) {
            delete_option($key);
        } else {
            update_option($key, $old);
        }
    }
    AISEO_Llms::clear_cache();
}
WP_CLI::success($checks . ' discovery settings checks passed');

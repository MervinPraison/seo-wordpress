<?php
/** Test sitemap ownership with wp eval-file on a disposable install. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

if (!class_exists('Jetpack_Sitemap_Manager', false)) {
    class Jetpack_Sitemap_Manager {
        public function callback_action_catch_sitemap_urls() {
        }
    }
}

$check = static function ($expectation, $message) {
    if (!$expectation) {
        throw new RuntimeException($message);
    }
};

$sitemap = new AISEO_Sitemap();
$ownership_hook_found = false;
foreach ($GLOBALS['wp_filter']['wp_loaded']->callbacks[0] ?? array() as $hook) {
    $callback = $hook['function'];
    if (is_array($callback) && $callback[0] instanceof AISEO_Sitemap && $callback[1] === 'claim_jetpack_sitemap_alias') {
        $ownership_hook_found = true;
    }
}
$check($ownership_hook_found, 'The ownership check runs before Jetpack handles the request');
$jetpack = new ReflectionClass('Jetpack_Sitemap_Manager');
$route_callback = array($jetpack->newInstanceWithoutConstructor(), 'callback_action_catch_sitemap_urls');
$hosted_callback = array($jetpack->newInstanceWithoutConstructor(), 'callback_action_catch_sitemap_urls');
$other_callback = static function () {};
$original_request = $_SERVER['REQUEST_URI'] ?? null;
$enabled = '1';
$standby = '0';
$options = array(
    'aiseo_enable_sitemap' => static function () use (&$enabled) { return $enabled; },
    AISEO_Migration_Standby::OPTION => static function () use (&$standby) { return $standby; },
    'active_plugins' => static function () { return array('wordpress-seo/wp-seo.php'); },
    'home' => static function () { return 'https://qa.example.test/subsite'; },
);

foreach ($options as $option => $filter) {
    add_filter('pre_option_' . $option, $filter);
}
try {
    $scenarios = array(
        array('/subsite/sitemap.xml', '1', '0', true, false),
        array('/subsite/sitemap.xml/', '1', '0', true, false),
        array('/subsite/news-sitemap.xml', '1', '0', false, false),
        array('/subsite/?jetpack-sitemap=sitemap.xml', '1', '0', false, false),
        array('/subsite/index.php/sitemap.xml', '1', '0', false, false),
        array('/subsite/other/sitemap.xml', '1', '0', false, false),
        array('/sitemap.xml', '1', '0', false, false),
        array('/subsite/sitemap.xml', '0', '0', false, true),
        array('/subsite/sitemap.xml', '1', '1', false, true),
    );
    foreach ($scenarios as [$request, $enabled, $standby, $claim, $discover]) {
        $_SERVER['REQUEST_URI'] = $request;
        add_action('wp_loaded', $route_callback, 10);
        add_action('wp_loaded', $hosted_callback, 100);
        add_action('wp_loaded', $other_callback, 10);
        $sitemap->claim_jetpack_sitemap_alias();

        $message = "request {$request} with enabled={$enabled}, standby={$standby}";
        $check((!has_action('wp_loaded', $route_callback)) === $claim, 'Jetpack route ownership for ' . $message);
        $check((!has_action('wp_loaded', $hosted_callback)) === $claim, 'Jetpack route at hosted-site priority for ' . $message);
        $check(has_action('wp_loaded', $other_callback) === 10, 'Other callbacks survive for ' . $message);
        $check(apply_filters('jetpack_sitemap_include_in_robotstxt', true) === $discover, 'Master sitemap discovery for ' . $message);
        $check(apply_filters('jetpack_news_sitemap_include_in_robotstxt', true) === true, 'Jetpack News discovery survives for ' . $message);
    }
} finally {
    foreach ($options as $option => $filter) {
        remove_filter('pre_option_' . $option, $filter);
    }
    remove_action('wp_loaded', $route_callback, 10);
    remove_action('wp_loaded', $hosted_callback, 100);
    remove_action('wp_loaded', $other_callback, 10);
    if ($original_request === null) {
        unset($_SERVER['REQUEST_URI']);
    } else {
        $_SERVER['REQUEST_URI'] = $original_request;
    }
}

WP_CLI::success(count($scenarios) . ' Jetpack sitemap ownership scenarios passed.');

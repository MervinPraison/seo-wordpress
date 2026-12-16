<?php
/** Run on isolated WordPress with wp --user=admin eval-file tests/seo-essentials-test.php */
if ( ! defined( 'ABSPATH' ) || !defined('WP_CLI') || !WP_CLI ) { exit; }
if (!current_user_can('manage_options')) { WP_CLI::error('Test requires an administrator.'); }
add_filter('pre_option_aiseo_enable_indexnow', '__return_zero');
add_filter('pre_http_request', static function () { return new WP_Error('offline'); });
$passes = 0;
$assert = static function ($value, $message) use (&$passes) {
    if (!$value) { WP_CLI::error($message); }
    ++$passes;
    WP_CLI::log('PASS ' . $message);
};
$ids = array();
$make = static function ($name, $type = 'page') use (&$ids) {
    $id = wp_insert_post(array('post_title' => $name, 'post_type' => $type, 'post_status' => 'publish',
        'post_content' => 'A guide to getting to the harbour, including the station route, east gate and opening times.'));
    $ids[] = $id;
    return $id;
};
$category = wp_insert_term(uniqid('Seaside'), 'category')['term_id'];
$schema = get_option('aiseo_enable_schema', '1');
$user = get_current_user_id();
try {
    $a = $make('East port');
    $b = $make('Port Est');
    update_post_meta($a, '_aiseo_noindex', '1');
    update_post_meta($a, '_aiseo_canonical_url', get_permalink($a));
    update_post_meta($b, '_aiseo_noindex', '0');
    (new AISEO_Multilingual())->copy_metadata_to_translation($a, $b, false);
    $assert(!AISEO_Meta::post_is_noindex($b) && AISEO_Meta::canonical_url_raw($b) === get_permalink($b), 'Translation keeps explicit false and independent canonical');
    update_option('aiseo_enable_schema', '1');
    $report = AISEO_Unified_Report::generate_report($b);
    foreach (array('meta_title','meta_description','schema_markup','canonical_url') as $metric) {
        $assert($report['sections']['technical_seo']['metrics'][$metric]['status'] === 'good', 'Generated ' . $metric . ' recognized');
    }
    $title = '_aiseo_meta_title';
    update_post_meta($b, $title, 'Ferry timetable');
    $entry = AISEO_Editorial_History::entries($b)[0];
    $assert($entry['field'] === $title && $entry['before'] === null, 'Added title captured');
    $report = AISEO_Unified_Report::generate_report($b);
    $assert($report['sections']['technical_seo']['metrics']['meta_title']['value'] === 'Ferry timetable', 'Cache invalidated on save');
    update_post_meta($b, $title, 'Port timetable');
    $latest = AISEO_Editorial_History::entries($b)[0];
    update_post_meta($b, '_aiseo_focus_keyword', 'east');
    $assert(!AISEO_Editorial_History::restore($b, $entry['id']), 'Stale edit blocked');
    wp_set_current_user(0);
    $assert(!AISEO_Editorial_History::restore($b, $latest['id']), 'Non-editor blocked');
    wp_set_current_user($user);
    $assert(AISEO_Editorial_History::restore($b, $latest['id']) && get_post_meta($b, $title, true) === 'Ferry timetable'
        && get_post_meta($b, '_aiseo_focus_keyword', true) === 'east', 'Restore only the selected field');
    for ($i = 0; $i < 12; ++$i) {
        update_post_meta($b, $title, 'Test ' . $i);
        AISEO_Unified_Report::generate_report($b, array('force_refresh' => true));
    }
    $history = AISEO_Unified_Report::get_history($b, 99);
    $assert(count($history) === 10 && $history[0]['sections']['technical_seo']['metrics']['meta_title']['value'] === 'Test 11'
        && $history[9]['sections']['technical_seo']['metrics']['meta_title']['value'] === 'Test 2', 'Ten bounded report versions, newest first');
    foreach (array('_aiseo_twitter_title', '_aiseo_twitter_description', '_aiseo_robots_index', '_aiseo_robots_follow') as $key) {
        update_post_meta($b, $key, 'one');
        update_post_meta($b, $key, 'two');
        $change = AISEO_Editorial_History::entries($b)[0];
        $assert(AISEO_Editorial_History::restore($b, $change['id']) && get_post_meta($b, $key, true) === 'one', 'Restore legacy field ' . $key);
    }
    $post = $make('Branch story', 'post');
    wp_set_post_categories($post, array($category));
    $migration = new AISEO_Import_Export();
    $baseline = $migration->get_source_counts()['yoast'];
    update_post_meta($post, '_yoast_wpseo_primary_category', (string) $category);
    $assert($migration->get_source_counts()['yoast'] === $baseline + 1, 'Primary-only Yoast posts appear in the source count');
    update_post_meta($post, '_yoast_wpseo_meta-robots-noindex', '1');
    $args = array('only_fields' => array('primary_category'));
    $migration->import_from('yoast', $args + array('dry_run' => true));
    $assert(!metadata_exists('post', $post, '_aiseo_primary_category'), 'Read-only category preview');
    $migration->import_from('yoast', $args);
    $assert((int) get_post_meta($post, '_aiseo_primary_category', true) === $category && !AISEO_Meta::post_is_noindex($post), 'Selective category import leaves robots alone');
    $assert(is_wp_error($migration->import_from('yoast', array('report' => true, 'only_fields' => array('unrecognized')))), 'Unknown field fails closed');
    foreach (array($a,$b) as $id) {
        update_post_meta($id, '_aiseo_location', array('enabled' => true, 'name' => get_the_title($id), 'streetAddress' => '10 Gate Street',
            'addressLocality' => 'Dover', 'addressCountry' => 'GB', 'hours' => 'Monday 09:00-17:00', 'exceptions' => '2027-01-01 closed'));
    }
    $node = AISEO_Local_Stores::node($a);
    $assert($node['@id'] !== AISEO_Local_Stores::node($b)['@id'] && $node['specialOpeningHoursSpecification'][0]['closes'] === '00:00', 'Unique location and closed holiday');
    $list = do_shortcode('[aiseo_locations]');
    $assert(strpos($list, 'Port Est') !== false && strpos($list, 'East port') === false, 'Directory excludes noindex location');
    $product = array('name'=>'Shirt', 'sku'=>'BLUE', 'offers'=>array('price'=>10, 'priceCurrency'=>'GBP'));
    $warnings = AISEO_Local_Stores::product_checks(array('@type'=>'ProductGroup', 'hasVariant'=>array($product,$product)));
    $assert(strpos(implode(' ', $warnings), 'Duplicate') !== false, 'Shared SKU detected');
    if (class_exists('WC_Product_Simple')) {
        $product = new WC_Product_Simple();
        $product->set_name('Test blue shirt');
        $product->set_status('publish');
        $product->set_regular_price('20');
        $product->set_sale_price('15');
        $product->set_stock_status('outofstock');
        $ids[] = $product->save();
        $main = (new AISEO_Schema())->generate_schema($product->get_id())['main'];
        $assert($main['@type'] === 'Product' && (float) $main['offers']['price'] === 15.0
            && strpos($main['offers']['availability'], 'OutOfStock') !== false, 'Real WooCommerce sale price and availability');
    }
} finally {
    wp_set_current_user($user);
    foreach ($ids as $id) { wp_delete_post($id, true); }
    wp_delete_term($category, 'category');
    update_option('aiseo_enable_schema', $schema);
}
WP_CLI::success($passes . ' SEO essentials checks');

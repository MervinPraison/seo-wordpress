<?php
/** Test classic and REST image alt through WordPress on a disposable install. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$check = static function ($expectation, $message) {
    if (!$expectation) {
        throw new RuntimeException($message);
    }
};
$callbacks = $GLOBALS['wp_filter']['rest_after_insert_attachment']->callbacks[10] ?? array();
$service = new AISEO_Image_SEO();
$check(!has_action('rest_after_insert_attachment', array($service, 'handle_rest_attachment_added')), 'Service creation must not add hooks');
$init_count = 0;
foreach ($callbacks as $entry) {
    if (is_array($entry['function']) && $entry['function'][0] instanceof AISEO_Image_SEO) {
        $init_count++;
    }
}
$check($init_count === 1, 'Only the bootstrapped service must register upload hooks');

$uploads = array();
$key = '_wp_attachment_image_alt';
$png = base64_decode('iVBORw0KGgoAAAANSUhEUgAAAAEAAAABCAQAAAC1HAwCAAAAC0lEQVR42mP8/x8AAwMCAO+jRxoAAAAASUVORK5CYII=');
$rest_upload = static function ($filename, $params = array()) use ($png, $check, &$uploads) {
    $request = new WP_REST_Request('POST', '/wp/v2/media');
    $request->set_header('content_type', 'image/png');
    $request->set_header('content_disposition', 'attachment; filename="' . $filename . '"');
    $request->set_body($png);
    $request->set_query_params($params);
    $response = rest_do_request($request);
    $data = $response->get_data();
    if (isset($data['id'])) {
        $uploads[] = $data['id'];
    }
    $check($response->get_status() === 201, 'REST image upload failed: ' . wp_json_encode($data));
    return $data;
};
$enabled = '1';
$standby = '0';
$options = array(
    'aiseo_enable_image_alt' => static function () use (&$enabled) { return $enabled; },
    AISEO_Migration_Standby::OPTION => static function () use (&$standby) { return $standby; },
    'active_plugins' => static function () { return array('wordpress-seo/wp-seo.php'); },
);
foreach ($options as $option => $filter) {
    add_filter('pre_option_' . $option, $filter);
}
try {
    $file = wp_upload_bits('mountain-trail.png', null, $png);
    $check(!$file['error'], 'Classic image fixture could not be written');
    $classic = wp_insert_attachment(array('post_mime_type' => 'image/png', 'post_title' => 'Mountain trail', 'post_status' => 'inherit'), $file['file']);
    $uploads[] = $classic;
    $check($classic > 0 && get_post_meta($classic, $key, true) === 'Mountain trail', 'Classic upload fallback missing');

    $descriptive = $rest_upload('forest-walking-trail.png');
    $check($descriptive['alt_text'] === 'forest walking trail', 'REST response must contain the saved descriptive fallback');
    $check(strpos(wp_get_attachment_image($descriptive['id'], 'full'), 'alt="forest walking trail"') !== false, 'WordPress did not render the saved fallback');
    $check(strpos(wp_get_attachment_image($descriptive['id'], 'full', false, array('alt' => '')), 'alt=""') !== false, 'An explicit decorative alt override was modified');

    $decorative = $rest_upload('decorative-border.png', array('alt_text' => ''));
    $check(metadata_exists('post', $decorative['id'], $key) && $decorative['alt_text'] === '', 'Explicit empty REST alt was replaced');
    $service->maybe_set_alt_from_filename($decorative['id']);
    $check(get_post_meta($decorative['id'], $key, true) === '', 'Existing decorative alt was replaced');
    $authored = $rest_upload('detail-photo.png', array('alt_text' => 'Handwritten label'));
    $check($authored['alt_text'] === 'Handwritten label', 'Authored alt was replaced');

    foreach (array('IMG_0069.png', 'PXL_20260302_093915.MP.png', 'Screenshot-2026-09-12-at-00.39.41.png') as $filename) {
        $file = $rest_upload($filename);
        $check(!metadata_exists('post', $file['id'], $key), 'Camera or screenshot name was used as alt text');
    }
    $camera_with_title = $rest_upload('DSC_0070.png', array('title' => 'Morning light over the lake'));
    $check($camera_with_title['alt_text'] === 'Morning light over the lake', 'A descriptive title was discarded');

    $tamil = str_repeat('தமிழ்', 12);
    update_post_meta($authored['id'], $key, $tamil);
    $score = $service->analyze_image_seo($authored['id']);
    $check($score['checks']['alt_text_length']['status'] === 'good', 'The score measured bytes instead of characters');
    $long = $rest_upload('lake-panorama.png', array('title' => str_repeat('தமிழ்', 35)));
    $check(preg_match('//u', $long['alt_text']) && mb_strlen($long['alt_text'], 'UTF-8') === 125, 'Multilingual alt was not truncated safely');

    $enabled = '0';
    $disabled = $rest_upload('mountain-view.png');
    $check(!metadata_exists('post', $disabled['id'], $key), 'Disabled fallback wrote alt text');
    $enabled = '1';
    $standby = '1';
    $standby_upload = $rest_upload('lakeside-forest.png');
    $check(!metadata_exists('post', $standby_upload['id'], $key), 'Migration standby wrote alt text');
} finally {
    foreach ($uploads as $id) {
        wp_delete_attachment($id, true);
    }
    foreach ($options as $option => $filter) {
        remove_filter('pre_option_' . $option, $filter);
    }
}

WP_CLI::success('Classic and REST image uploads, decorative alt, migration standby, and UTF-8 scoring passed.');

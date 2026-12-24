<?php
/**
 * Exercise webmaster token parsing and syndication metadata in a disposable WordPress site.
 * Run with wp eval-file tests/webmaster-and-feed-test.php.
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

global $wp_query, $post;
$saved_query = $wp_query;
$saved_post = $post;
$webmaster = new AISEO_Webmaster();
$google = get_option(AISEO_Webmaster::OPTION_GOOGLE, false);
$rss = new AISEO_RSS();
$id = wp_insert_post(array('post_title' => 'Feed test fixture', 'post_status' => 'draft'), true);
if (is_wp_error($id)) {
    WP_CLI::error($id->get_error_message());
}
$checks = 0;
$assert = static function ($condition, $label) use (&$checks) {
    if (!$condition) {
        throw new RuntimeException($label);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $label);
};
try {
    $webmaster->update_verification_codes(array('google' => 'plain_token-123'));
    $assert($webmaster->get_verification_codes()['google'] === 'plain_token-123', 'A plain verification token still saves');
    $webmaster->update_verification_codes(array('google' => '<META name="google-site-verification" CONTENT = "copied_token-456" />'));
    $assert($webmaster->get_verification_codes()['google'] === 'copied_token-456', 'A copied verification tag saves the content attribute regardless of case or spacing');
    $webmaster->update_verification_codes(array('google' => array()));
    $assert($webmaster->get_verification_codes()['google'] === 'copied_token-456', 'A nonscalar verification field leaves the previous token intact');
    $webmaster->update_verification_codes(array('google' => ''));
    $assert($webmaster->get_verification_codes()['google'] === '', 'A deliberately empty field clears the verification token');

    update_post_meta($id, '_aiseo_meta_title', 'Feed &mdash; A & B');
    update_post_meta($id, '_aiseo_meta_description', 'Feed summary ends with ]]> punctuation');
    $wp_query = new WP_Query();
    $wp_query->is_feed = true;
    $post = get_post($id);
    $title = apply_filters('the_title_rss', $post->post_title);
    $description = $rss->feed_description('Excerpt');
    $item = simplexml_load_string('<item><title>' . $title . '</title><description><![CDATA[' . $description . ']]></description></item>');
    $assert($item && (string) $item->title === 'Feed — A & B', 'RSS titles with typographic entities form valid XML');
    $assert(html_entity_decode((string) $item->description, ENT_QUOTES, 'UTF-8') === 'Feed summary ends with ]]> punctuation', 'An SEO description cannot terminate the feed CDATA section');

    $wp_query->is_comment_feed = true;
    $assert($rss->feed_title('Core comment title') === 'Core comment title' && $rss->feed_description('Core comment excerpt') === 'Core comment excerpt', 'Comments feeds keep WordPress titles and excerpts');
    $wp_query->is_comment_feed = false;
    $post->post_password = 'fixture-protection';
    $assert($rss->feed_title('Protected title') === 'Protected title' && $rss->feed_description('Protected excerpt') === 'Protected excerpt', 'Protected posts keep WordPress feed metadata');
} finally {
    if ($google === false) {
        delete_option(AISEO_Webmaster::OPTION_GOOGLE);
    } else {
        update_option(AISEO_Webmaster::OPTION_GOOGLE, $google);
    }
    wp_delete_post($id, true);
    $wp_query = $saved_query;
    $post = $saved_post;
}
WP_CLI::success($checks . ' webmaster and feed checks passed.');

<?php
/**
 * Run with wp eval-file tests/frontend-content-metadata-test.php on a disposable site.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

$check = static function ($passed, $label) {
    if (!$passed) {
        throw new RuntimeException($label);
    }
    WP_CLI::log('PASS ' . $label);
};
$render = static function ($callback) {
    ob_start();
    try {
        $callback();
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
};
$created = array();
$create = static function ($content) use (&$created) {
    $id = wp_insert_post(wp_slash(array(
        'post_title' => 'Frontend content metadata fixture',
        'post_status' => 'publish',
        'post_content' => $content,
    )), true);
    if (is_wp_error($id) || !$id) {
        throw new RuntimeException('Could not create fixture post');
    }
    $created[] = $id;
    return get_post($id);
};
$templates = static function () {
    return array();
};
$attachment_url = home_url('/photo.webp');
$attachment = static function ($image, $id) use ($attachment_url) {
    return $id === 932001 ? array($attachment_url, 1200, 630, false) : $image;
};
add_filter('pre_option_aiseo_title_templates', $templates);
add_filter('wp_get_attachment_image_src', $attachment, 10, 2);

global $wp_query, $post;
$previous_query = $wp_query;
$previous_post = $post;
try {
    $source = <<<'HTML'
<h2 title="x > y">Grace</h2><p>Scripture&#8211;based&nbsp;Joseph&#039;s [SEO].</p>
<table><tr><th>Question</th><td>Answer</td></tr></table>
https://youtu.be/ifa9Q7ATfVA
<p>https://vimeo.com/123456789</p>
<noscript>Hidden text</noscript>
<p>See <strong>re</strong>write at https://example.org/docs.</p>
HTML;
    $summary = "Grace Scripture–based Joseph's [SEO]. Question Answer See rewrite at https://example.org/docs.";
    $post = $create($source);
    $meta = new AISEO_Meta();
    $schema = new AISEO_Schema();
    $social = new AISEO_Social();
    $check($meta->get_meta_description($post) === $summary, 'Generated description preserves blocks, words, entities and links');
    $check($social->get_social_tags($post->ID)['open_graph']['og:description'] === $summary, 'Open Graph shares the same generated summary');
    $check($schema->generate_schema($post->ID, 'blogposting')['main']['description'] === $summary, 'Structured data shares the same generated summary');
    $check(AISEO_Helpers::strip_shortcodes_and_tags('<p>2 &lt; 3</p>') === '2 &lt; 3', 'Encoded literal angle brackets survive cleanup');

    $tamil = '<p>தமிழ் மொழி</p><p>மிகவும் அழகானது</p>';
    $post = $create($tamil);
    $node = $schema->generate_schema($post->ID, 'auto')['main'];
    $check($node['wordCount'] === 4 && $node['timeRequired'] === 'PT1M', 'Tamil schema records words and timeRequired');
    $long_tamil = str_repeat('தமிழ் மொழி ', 501);
    $post = $create($long_tamil);
    $node = $schema->generate_schema($post->ID, 'auto')['main'];
    $check($node['@type'] === 'Article' && $node['wordCount'] === 1002 && $node['timeRequired'] === 'PT6M', 'Long Tamil posts qualify as articles');
    $check((int) AISEO_Helpers::calculate_reading_time($long_tamil) === 6, 'Reading time uses the same multilingual word count');
    $post = $create('<img src="/known.jpg" alt="Picture">');
    $node = $schema->generate_schema($post->ID, 'auto')['main'];
    $check(!isset($node['wordCount']) && !isset($node['timeRequired']), 'Image-only content omits unavailable word metrics');
    $check(AISEO_Helpers::count_words("Design d'été don't re-read 2026 தமிழ்") === 6, 'Counts accented words, contractions, numerals and Tamil');

    $images = <<<'HTML'
<!-- <img src="/comment.jpg" alt="Comment"> -->
<img alt="Empty source">
<img src="/photo.webp" class="lead wp-image-932001 photo" alt="Father's view > garden &amp; sea">
<img src="/second.webp" alt="Wrong image">
HTML;
    $post = $create($images);
    $wp_query = new WP_Query();
    $wp_query->is_singular = true;
    $wp_query->queried_object = $post;
    $wp_query->queried_object_id = $post->ID;
    $html = $render(array($social, 'inject_social_tags'));
    $expected_alt = esc_attr("Father's view > garden & sea");
    $check(strpos($html, 'property="og:image" content="' . esc_url($attachment_url) . '"') !== false, 'Share image selects the first usable root-relative source');
    $check(strpos($html, 'property="og:image:alt" content="' . $expected_alt . '"') !== false, 'Open Graph preserves full decoded alt text');
    $check(strpos($html, 'name="twitter:image:alt" content="' . $expected_alt . '"') !== false, 'X card preserves full decoded alt text');
    $check(strpos($html, 'property="og:image:width" content="1200"') !== false
        && strpos($html, 'property="og:image:height" content="630"') !== false, 'WordPress attachment supplies matching intrinsic dimensions');

    $post = $create('<img src="/external-crop.webp" class="wp-image-932001" width="640" height="360">'
        . '<img src="/second.webp" alt="Wrong image">');
    $wp_query->queried_object = $post;
    $wp_query->queried_object_id = $post->ID;
    $html = $render(array($social, 'inject_social_tags'));
    $check(strpos($html, 'property="og:image:width" content="640"') !== false
        && strpos($html, 'property="og:image:height" content="360"') !== false, 'Different image URL keeps its own inline dimensions');
    $check(strpos($html, 'Wrong image') === false, 'Alt text never comes from a separate image');

    $term = get_term((int) get_option('default_category'), 'category');
    $wp_query = new WP_Query();
    $wp_query->is_archive = true;
    $wp_query->is_category = true;
    $wp_query->queried_object = $term;
    $wp_query->queried_object_id = $term->term_id;
    $entries = array();
    for ($number = 1; $number <= 55; $number++) {
        $entry = clone $post;
        $entry->post_title = 'Fixture ' . $number;
        $entry->post_name = 'fixture-' . $number;
        $entries[] = $entry;
    }
    foreach (array(2, 55) as $size) {
        $wp_query->posts = array_slice($entries, 0, $size);
        $html = $render(array($schema, 'print_archive_schema'));
        preg_match('~<script[^>]+application/ld\+json[^>]*>(.*?)</script>~s', $html, $match);
        $graph = json_decode($match[1] ?? '', true)['@graph'] ?? array();
        $items = $graph[2]['itemListElement'] ?? array();
        $expected = min($size, 50);
        $check(($graph[0]['@type'] ?? '') === 'CollectionPage' && ($graph[2]['@type'] ?? '') === 'ItemList'
            && count($items) === $expected && $items[0]['position'] === 1
            && $items[$expected - 1]['position'] === $expected
            && $items[$expected - 1]['name'] === 'Fixture ' . $expected,
            "Archive with $size results preserves the graph order and reports $expected items");
    }

    $archive_title = 'Q&amp;A &lt; Editorial "Guide"';
    $expected_title = 'Q&amp;A &lt; Editorial &quot;Guide&quot;';
    $fake_term_meta = static function () use ($term, $archive_title) {
        return array('category' => array($term->term_id => array('title' => $archive_title)));
    };
    $author = get_user_by('id', $post->post_author);
    $fake_user_meta = static function ($metadata, $user_id, $key) use ($author, $archive_title) {
        return $user_id === $author->ID && $key === '_aiseo_title' ? array($archive_title) : $metadata;
    };
    $fake_cpt_title = static function () use ($archive_title) {
        return array('meta_title' => $archive_title);
    };
    $front_display = 'posts';
    $fake_front_display = static function () use (&$front_display) {
        return $front_display;
    };
    $home_title = $archive_title;
    $fake_home_title = static function () use (&$home_title) {
        return $home_title;
    };
    $fake_blog_title = static function () use ($archive_title) {
        return $archive_title;
    };
    register_post_type('aiseo_title_fixture', array('public' => true, 'has_archive' => true));
    $filters = array(
        'pre_option_' . AISEO_Taxonomy_SEO::OPTION_KEY => $fake_term_meta,
        'pre_option_aiseo_archive_aiseo_title_fixture' => $fake_cpt_title,
        'pre_option_show_on_front' => $fake_front_display,
        'pre_option_aiseo_home_title' => $fake_home_title,
        'pre_option_aiseo_blog_title' => $fake_blog_title,
    );
    foreach ($filters as $hook => $callback) {
        add_filter($hook, $callback);
    }
    add_filter('get_user_metadata', $fake_user_meta, 10, 3);
    try {
        $check(wp_get_document_title() === $expected_title, 'Saved taxonomy title escapes literal characters and preserves entities');
        $wp_query->set('paged', 2);
        $check(wp_get_document_title() === $expected_title . ' | Page 2', 'Saved taxonomy archive title includes page number');

        $wp_query = new WP_Query();
        $wp_query->is_archive = true;
        $wp_query->is_author = true;
        $wp_query->queried_object = $author;
        $wp_query->queried_object_id = $author->ID;
        $wp_query->set('paged', 3);
        $check(wp_get_document_title() === $expected_title . ' | Page 3', 'Saved author title escapes once and includes page number');

        $wp_query = new WP_Query();
        $wp_query->is_archive = true;
        $wp_query->is_post_type_archive = true;
        $wp_query->queried_object = get_post_type_object('aiseo_title_fixture');
        $wp_query->set('post_type', 'aiseo_title_fixture');
        $wp_query->set('paged', 4);
        $check(wp_get_document_title() === $expected_title . ' | Page 4', 'Saved custom post type archive title includes page number');

        $wp_query = new WP_Query();
        $wp_query->is_home = true;
        $wp_query->set('paged', 5);
        $check(wp_get_document_title() === $expected_title . ' | Page 5', 'Saved latest-posts homepage title includes page number');
        $home_title = '%page% ' . $archive_title;
        $check(wp_get_document_title() === 'Page 5 ' . $expected_title, 'Explicit homepage page token keeps its position and is never added twice');
        $front_display = 'page';
        $check(wp_get_document_title() === $expected_title . ' | Page 5', 'Saved posts-page title includes page number');

        $wp_query = new WP_Query();
        $wp_query->is_404 = true;
        $wp_query->set('paged', 12);
        $title = wp_get_document_title();
        $check(strpos($title, 'Page Not Found') !== false && strpos($title, 'Page 12') === false, '404 title ignores a stray archive page number');
    } finally {
        foreach ($filters as $hook => $callback) {
            remove_filter($hook, $callback);
        }
        remove_filter('get_user_metadata', $fake_user_meta, 10);
        unregister_post_type('aiseo_title_fixture');
    }
} finally {
    $wp_query = $previous_query;
    $post = $previous_post;
    remove_filter('pre_option_aiseo_title_templates', $templates);
    remove_filter('wp_get_attachment_image_src', $attachment, 10);
    foreach ($created as $id) {
        wp_delete_post($id, true);
    }
}

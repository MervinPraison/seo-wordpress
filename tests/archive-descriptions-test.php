<?php
/**
 * Exercise public archive head output with temporary query contexts on a disposable WP site.
 * Run via wp eval-file tests/archive-descriptions-test.php.
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

global $wp_query;
$original_query = $wp_query;
$original_request = $_SERVER['REQUEST_URI'] ?? null;
$meta = new AISEO_Meta();
$home = new AISEO_Homepage_SEO();
$tax = new AISEO_Taxonomy_SEO();
$checks = 0;
$assert = static function ($value, $label) use (&$checks) {
    if (!$value) {
        throw new RuntimeException($label);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $label);
};
$description = static function () use ($meta, $home, $tax) {
    ob_start();
    try {
        $home->output_homepage_meta();
        $meta->output_author_description();
        $meta->output_date_description();
        $meta->output_post_type_description();
        $tax->output_taxonomy_meta();
        $html = ob_get_contents();
    } finally {
        ob_end_clean();
    }
    $n = preg_match_all('/<meta name="description" content="([^"]*)"/', $html, $matches);
    if ($n > 1) {
        throw new RuntimeException('Multiple descriptions in a single archive head');
    }
    return $n ? html_entity_decode($matches[1][0], ENT_QUOTES, 'UTF-8') : '';
};
$options = array(
    'show_on_front' => 'posts', 'blogdescription' => 'Widgets and guides',
    'aiseo_home_description' => '', 'aiseo_blog_description' => 'Journal',
    'aiseo_title_templates' => array(), 'page_for_posts' => 0, 'aiseo_archive_archiveqa' => array(),
    'aiseo_taxonomy_meta' => array('post_tag' => array(873066 => array('description' => 'Collected tutorials'))),
);
$hooks = array();
foreach (array_keys($options) as $name) {
    $hooks[$name] = static function () use (&$options, $name) {
        return $options[$name];
    };
    add_filter('pre_option_' . $name, $hooks[$name]);
}
$author_copy = array('_aiseo_description' => '', 'description' => '');
$author_meta = static function ($value, $id, $name) use (&$author_copy) {
    return $id === 873066 && isset($author_copy[$name]) ? array($author_copy[$name]) : $value;
};
add_filter('get_user_metadata', $author_meta, 10, 3);
try {
    $wp_query = new WP_Query();
    $wp_query->is_home = true;
    $assert($description() === 'Widgets and guides', 'Latest posts can use the site tagline');
    $options['aiseo_home_description'] = 'Tips & "tricks"';
    $assert($description() === 'Tips & "tricks"', 'Saved homepage punctuation survives escaped HTML');
    $wp_query->set('paged', 2);
    $assert($description() === 'Page 2 — Tips & "tricks"', 'The second page has a distinct description');
    $options['aiseo_home_description'] = 'Read Page 2 of the journal';
    $assert($description() === 'Read Page 2 of the journal', 'An existing page marker is not repeated');
    $options['show_on_front'] = 'page';
    $assert($description() === 'Page 2 — Journal', 'A separate blog uses its own settings');
    $wp_query = new WP_Query();
    $wp_query->is_singular = true;
    $assert($description() === '', 'Archive emitters never add a second singular description');

    $wp_query = new WP_Query();
    $wp_query->is_post_type_archive = true;
    $type = new WP_Post_Type('archiveqa', array('public' => true, 'label' => 'Books', 'has_archive' => true));
    $wp_query->queried_object = $type;
    $assert(strpos($description(), 'Books') !== false, 'An empty archive can use its content type label');
    $type->description = 'Books for readers';
    $assert($description() === 'Books for readers', 'Registered type descriptions take priority over generated copy');
    $options['aiseo_archive_archiveqa']['meta_description'] = 'A curated <b>reading</b> list';
    $assert($description() === 'A curated reading list', 'The archive SEO field overrides the registered description safely');
    $wp_query->is_search = true;
    $assert($description() === '', 'A search scoped to a post type is not its archive');

    $wp_query = new WP_Query();
    $wp_query->is_author = true;
    $user = new WP_User();
    $user->data = (object) array('ID' => 873066, 'display_name' => 'Author Example');
    $user->ID = 873066;
    $wp_query->queried_object = $user;
    $assert(strpos($description(), 'Author Example') !== false, 'Empty author biographies use only the public display name');
    $author_copy['description'] = 'Public biography';
    $assert($description() === 'Public biography', 'A public biography remains the author fallback');
    $options['aiseo_title_templates']['author_description'] = '%author% %sep% %author_bio%';
    $assert($description() === 'Author Example | Public biography', 'The saved author template renders supported public tokens');
    $author_copy['_aiseo_description'] = 'Profile summary';
    $assert($description() === 'Profile summary', 'A custom author summary overrides the biography');

    $wp_query = new WP_Query();
    $wp_query->is_date = true;
    $wp_query->set('year', 2026);
    $assert(strpos($description(), '2026') !== false, 'Date archives work without a loop post');
    $wp_query->set('monthnum', 3);
    $assert(strpos($description(), 'March 2026') !== false, 'Monthly archives use the queried month');
    $_SERVER['REQUEST_URI'] = '/unrelated/?utm_source=campaign';
    $assert(AISEO_Meta::archive_canonical_url() === get_month_link(2026, 3), 'Month canonical uses the date query and ignores tracking parameters');
    $localized_month = static function ($url) {
        return add_query_arg('lang', 'ta', $url);
    };
    add_filter('month_link', $localized_month);
    try {
        $wp_query->set('paged', 2);
        $expected = get_month_link(2026, 3);
        if ($GLOBALS['wp_rewrite']->using_permalinks()) {
            $expected = user_trailingslashit(trailingslashit(strtok($expected, '?')) . $GLOBALS['wp_rewrite']->pagination_base . '/2', 'paged') . '?lang=ta';
        } else {
            $expected = add_query_arg('paged', 2, $expected);
        }
        $assert(AISEO_Meta::archive_canonical_url() === $expected, 'Archive page 2 keeps the trusted locale argument and its own canonical URL');
    } finally {
        remove_filter('month_link', $localized_month);
    }
    $wp_query->is_404 = true;
    $assert($description() === '', 'A missing archive does not get a date summary');
    $assert(AISEO_Meta::archive_canonical_url() === '', 'A missing archive has no default canonical');

    $wp_query = new WP_Query();
    $wp_query->is_tag = true;
    $wp_query->queried_object = new WP_Term((object) array('term_id' => 873066, 'name' => 'Guides', 'taxonomy' => 'post_tag', 'slug' => 'guides'));
    $wp_query->set('paged', 3);
    $assert($description() === 'Page 3 — Collected tutorials', 'Taxonomy custom text and pagination share one tag');
    $options['aiseo_taxonomy_meta'] = array();
    $assert(strpos($description(), 'Guides') !== false && substr_count($description(), 'Page 3') === 1, 'An empty paginated term mentions its subject and page once');
    $options['aiseo_title_templates']['tag_description'] = 'Learn about %term%';
    $assert(strpos($description(), 'Learn about Guides') !== false && substr_count($description(), 'Page 3') === 1, 'An explicit term template retains its own page suffix');
    $options['aiseo_taxonomy_meta'] = array('post_tag' => array(873066 => array('canonical' => 'https://example.test/guides/')));
    $assert(AISEO_Meta::archive_canonical_url() === 'https://example.test/guides/', 'An explicit external term canonical remains unchanged on paginated views');
} finally {
    $wp_query = $original_query;
    if ($original_request === null) {
        unset($_SERVER['REQUEST_URI']);
    } else {
        $_SERVER['REQUEST_URI'] = $original_request;
    }
    foreach ($hooks as $name => $callback) {
        remove_filter('pre_option_' . $name, $callback);
    }
    remove_filter('get_user_metadata', $author_meta, 10);
}
WP_CLI::success($checks . ' archive description checks passed.');

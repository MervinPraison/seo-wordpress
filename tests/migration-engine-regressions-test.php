<?php
/**
 * Migration regressions against disposable WordPress data.
 *
 * Run: wp --user=admin eval-file tests/migration-engine-regressions-test.php
 *
 * @package AISEO
 */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}
if (!current_user_can('manage_options') || is_multisite()) {
    WP_CLI::error('Use a disposable single-site WordPress installation with an administrator.');
}

$assert = static function ($condition, $message) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    WP_CLI::log('PASS ' . $message);
};
$original_user = get_current_user_id();
$fixture_type = 'aiseo_migration_case';
$fixture_taxonomy = 'aiseo_migration_tax';
$before_options = array();
foreach (array(
    'wpseo', 'wpseo_titles', 'wpseo_taxonomy_meta', 'rank-math-options-titles', 'aioseo_options_dynamic',
    'seopress_titles_option_name', AISEO_Taxonomy_SEO::OPTION_KEY,
    AISEO_Webmaster::OPTION_GOOGLE, AISEO_Webmaster::OPTION_BING,
    AISEO_Robots::OPTION_KEY, AISEO_Title_Templates::OPTION_KEY, 'aiseo_archive_' . $fixture_type,
) as $key) {
    $before_options[$key] = get_option($key, null);
}
$fixture_ids = array();
$fixture_terms = array();
$attachment = 0;
$author = 0;
$failure = null;
register_post_type($fixture_type, array('public' => true, 'has_archive' => true, 'taxonomies' => array('category')));
register_taxonomy($fixture_taxonomy, $fixture_type, array('public' => true));
register_post_status('aiseo-review', array('protected' => true, 'exclude_from_search' => true));
register_post_status('aiseo-internal', array('internal' => true, 'exclude_from_search' => false));
global $wpdb;
$aioseo_table = $wpdb->prefix . 'aioseo_posts';
$aioseo_table_created = false;
$product_types_created = false;
$product_terms = array();
try {
    $importer = new AISEO_Import_Export();
    $scope = array('post_type' => $fixture_type);
    $statuses = array('publish', 'draft', 'pending', 'private', 'future', 'aiseo-review', 'aiseo-internal');
    $plain_title = 'Migration Example';
    foreach ($statuses as $status) {
        $fixture_id = wp_insert_post(array(
            'post_type' => $fixture_type, 'post_status' => $status, 'post_title' => $plain_title,
            'post_date' => $status === 'future' ? gmdate('Y-m-d H:i:s', time() + DAY_IN_SECONDS) : current_time('mysql'),
        ), true);
        $assert(!is_wp_error($fixture_id) && get_post_status($fixture_id) === $status, "Created the {$status} fixture.");
        $fixture_ids[] = $fixture_id;
        update_post_meta($fixture_id, '_yoast_wpseo_title', '%%title%% %%page%% %%sep%% %%sitename%%');
    }
    list($published, $draft, $pending, $private, $future, $custom, $internal) = $fixture_ids;
    update_post_meta($published, '_yoast_wpseo_title', '%%cf_example%%');
    update_post_meta($draft, '_yoast_wpseo_primary_product_cat', '999999');
    update_post_meta($draft, '_yoast_wpseo_meta-robots-adv', 'noimageindex,nosnippet');
    update_option('wpseo_titles', array('separator' => 'sc-pipe'));

    $first = $importer->import_from('yoast', $scope + array('batch_size' => 1, 'dry_run' => true));
    $assert($first['next_after_id'] === $published && $first['has_more'] && $first['count'] === 0 && $first['review_items'] === array(
        array('kind' => 'post', 'id' => $published, 'field' => 'meta_title', 'outcome' => 'review'),
    ), 'A repair-only first page reports a review and advances the cursor.');
    $second = $importer->import_from('yoast', $scope + array('batch_size' => 1, 'after_id' => $first['next_after_id']));
    $assert($second['next_after_id'] === $draft && $second['has_more'] && $second['imported_fields']['meta_title'] === 1
        && $second['fields']['post.primary_product_category']['review'] === 1
        && $second['review_items'][0]['field'] === 'primary_product_category'
        && !metadata_exists('post', $draft, '_aiseo_primary_product_cat'), 'The next page saves supported fields and flags product categories for review.');
    $expected_title = $plain_title . ' | ' . get_bloginfo('name');
    $assert(get_post_meta($draft, '_aiseo_meta_title', true) === $expected_title
        && get_post_meta($draft, '_aiseo_nosnippet', true) === '1'
        && get_post_meta($draft, '_aiseo_noimageindex', true) === '1', 'Yoast pagination variables and explicit robots protections transfer.');
    $retry = $importer->import_from('yoast', $scope + array('batch_size' => 1, 'after_id' => $published, 'overwrite' => true));
    $assert($retry['next_after_id'] === $draft && $retry['has_more'] && $retry['count'] === 0 && $retry['imported_fields'] === array(),
        'Replaying a completed cursor is idempotent.');
    $last = $importer->import_from('yoast', $scope + array('batch_size' => 250, 'after_id' => $draft));
    $assert(!$last['has_more'] && $last['next_after_id'] === $custom && $last['count'] === 4
        && get_post_meta($pending, '_aiseo_meta_title', true) === $expected_title
        && get_post_meta($private, '_aiseo_meta_title', true) === $expected_title
        && get_post_meta($future, '_aiseo_meta_title', true) === $expected_title
        && get_post_meta($custom, '_aiseo_meta_title', true) === $expected_title
        && !metadata_exists('post', $internal, '_aiseo_meta_title'), 'An unrestricted import includes editable statuses and skips internal records.');
    $empty = $importer->import_from('yoast', $scope + array('batch_size' => 1, 'after_id' => $custom));
    $assert($empty['next_after_id'] === $custom && !$empty['has_more'] && $empty['review_items'] === array(),
        'A completed cursor returns a terminal page.');
    foreach (array(array('batch_size' => 251), array('batch_size' => 2, 'limit' => 1), array('after_id' => 1),
        array('batch_size' => 2, 'after_id' => -1), array('batch_size' => 2, 'include_templates' => true)) as $invalid) {
        $assert(is_wp_error($importer->import_from('yoast', $scope + $invalid)), 'An invalid batch or conflicting scope is rejected.');
    }
    wp_set_current_user(0);
    $denied = $importer->import_from('yoast', $scope + array('batch_size' => 1));
    wp_set_current_user($original_user);
    $assert($denied['failed'] === 1 && $denied['review_items'] === array()
        && !metadata_exists('post', $published, '_aiseo_meta_title'), 'A denied post remains untouched and is omitted from complete field diagnostics.');

    $attachment = wp_insert_attachment(array(
        'post_title' => 'Migration fixture image', 'post_status' => 'inherit', 'post_mime_type' => 'image/png',
    ), false, $published, true);
    $assert(!is_wp_error($attachment), 'WordPress created the migration attachment.');
    update_post_meta($attachment, '_wp_attached_file', '2026/12/migration-fixture.png');
    $image_url = wp_get_attachment_url($attachment);
    $default_category = (int) get_option('default_category');
    wp_set_post_categories($published, array($default_category));
    update_post_meta($published, '_yoast_wpseo_primary_category', (string) $default_category);
    update_post_meta($published, '_yoast_wpseo_opengraph-title', 'Social %%title%%');
    update_post_meta($published, '_yoast_wpseo_opengraph-image', $image_url);
    update_post_meta($published, '_yoast_wpseo_twitter-image-id', $attachment);
    update_post_meta($published, '_yoast_wpseo_bctitle', 'Start here');
    update_post_meta($published, '_yoast_wpseo_is_cornerstone', '1');
    $plain_yoast = $importer->import_from('yoast', $scope + array('limit' => 1));
    $assert($plain_yoast['count'] === 1 && get_post_meta($published, '_aiseo_og_title', true) === 'Social ' . $plain_title
        && (int) get_post_meta($published, '_aiseo_og_image', true) === $attachment
        && (int) get_post_meta($published, '_aiseo_twitter_image', true) === $attachment
        && (int) get_post_meta($published, '_aiseo_primary_category', true) === $default_category
        && get_post_meta($published, '_aiseo_breadcrumb_title', true) === 'Start here'
        && get_post_meta($published, '_aiseo_cornerstone', true) === '1',
        'An ordinary Yoast import preserves the richer mapped fields through the shared migrator.');

    update_post_meta($published, 'rank_math_title', '%title% %page% %sep% %sitename%');
    update_post_meta($published, 'rank_math_focus_keyword', 'primary, first, primary, second, third, fourth, fifth');
    update_post_meta($published, 'rank_math_robots', array('nofollow', 'noarchive'));
    update_post_meta($published, 'rank_math_advanced_robots', array('max-snippet' => 55, 'max-video-preview' => 0, 'max-image-preview' => 'large'));
    $rank = $importer->import_from_rankmath($scope);
    $assert($rank['count'] === 1 && strpos(get_post_meta($published, '_aiseo_meta_title', true), '%') === false
        && get_post_meta($published, '_aiseo_additional_keywords', true) === 'first, second, third, fourth'
        && get_post_meta($published, '_aiseo_noarchive', true) === '1'
        && get_post_meta($published, '_aiseo_max_snippet', true) === '55'
        && get_post_meta($published, '_aiseo_max_video_preview', true) === '0'
        && get_post_meta($published, '_aiseo_max_image_preview', true) === 'large',
        'Named Rank Math import resolves title tokens and copies supported robots and keyword data.');
    update_post_meta($published, '_seopress_titles_title', 'Review %%title%%');
    update_post_meta($published, '_seopress_social_fb_img', 'https://example.invalid/external.png');
    update_post_meta($published, '_seopress_robots_primary_cat', $default_category);
    $seo = $importer->import_from_seopress($scope + array('overwrite' => true));
    $assert($seo['fields']['post.og_image']['review'] === 1
        && (int) get_post_meta($published, '_aiseo_og_image', true) === $attachment
        && get_post_meta($published, '_aiseo_meta_title', true) === 'Review ' . $plain_title,
        'SEOPress expands saved tokens and reports external image URLs without replacing an existing local image.');

    $assert($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($aioseo_table))) !== $aioseo_table,
        'The disposable site has no existing All in One SEO posts table.');
    $aioseo_table_created = $wpdb->query("CREATE TABLE `{$aioseo_table}` (id bigint unsigned NOT NULL PRIMARY KEY,
        post_id bigint unsigned, title text, description text, additional_keywords text, robots_default tinyint, robots_noindex tinyint,
        robots_nosnippet tinyint, twitter_use_og tinyint, og_image_type text, og_image_custom_url text)") !== false;
    $assert($aioseo_table_created, 'All in One SEO can be modeled with a partial source schema.');
    $wpdb->insert($aioseo_table, array(
        'id' => 1, 'post_id' => $published, 'title' => '#post_title #WordPress #wordpress #author_group',
        'description' => '#custom_field-test', 'additional_keywords' => wp_json_encode(array(array('word' => 'extra'))),
        'robots_default' => 0, 'robots_noindex' => 0, 'robots_nosnippet' => 1, 'twitter_use_og' => 1,
        'og_image_type' => 'custom_image', 'og_image_custom_url' => $image_url,
    ));
    $aioseo = $importer->import_from('aioseo', $scope + array('batch_size' => 1, 'overwrite' => true));
    $assert($aioseo['count'] === 1 && $aioseo['fields']['post.meta_description']['review'] === 1
        && get_post_meta($published, '_aiseo_meta_title', true) === $plain_title . ' #WordPress #wordpress #author_group'
        && get_post_meta($published, '_aiseo_additional_keywords', true) === 'extra'
        && get_post_meta($published, '_aiseo_nosnippet', true) === '1',
        'Recognized AIOSEO smart tags transfer where supported and literal hashtags remain intact.');
    $aio_select = $importer->import_from('aioseo', $scope + array('only_fields' => array('meta_title'), 'dry_run' => true));
    $assert(array_keys($aio_select['fields']) === array('post.meta_title'), 'AIOSEO respects selective field scope.');

    update_post_meta($published, '_aiseo_meta_title', 'Destination title');
    update_post_meta($published, '_aiseo_noindex', '0');
    $backup = array('posts' => array(array(
        'post_id' => $published,
        'metadata' => array('meta_title' => 'Backup title', 'robots_index' => 'noindex', 'meta_description' => 'Backslash \and notes'),
    )));
    set_transient('aiseo_dashboard_counts', array('marker'));
    $restore = $importer->import_from_json($backup);
    $assert($restore['count'] === 1 && get_post_meta($published, '_aiseo_meta_title', true) === 'Destination title'
        && get_post_meta($published, '_aiseo_noindex', true) === '0'
        && get_post_meta($published, '_aiseo_meta_description', true) === 'Backslash \and notes'
        && get_transient('aiseo_dashboard_counts') === false, 'JSON defaults protect existing text and explicit zero while adding missing values.');
    $assert($importer->import_from_json($backup, array('overwrite' => true, 'skip_existing' => true))['count'] === 0,
        'JSON skip-existing takes priority over overwrite.');
    $assert($importer->import_from_json($backup, array('overwrite' => true))['count'] === 1
        && get_post_meta($published, '_aiseo_noindex', true) === '1'
        && get_post_meta($published, '_aiseo_meta_title', true) === 'Backup title',
        'JSON replacement requires an explicit overwrite.');
    update_post_meta($published, '_aiseo_canonical_url', 'https://example.com/migration');
    $invalid_backup = array('posts' => array(
        array('post_id' => -$published, 'metadata' => array('meta_title' => 'Invalid post ID')),
        array('post_id' => $published, 'post_type' => 'page', 'metadata' => array('meta_title' => 'Wrong post type')),
        array('post_id' => $published, 'metadata' => array('robots_index' => 'unknown', 'canonical_url' => '/relative')),
    ));
    $invalid_result = $importer->import_from_json($invalid_backup, array('overwrite' => true));
    $assert($invalid_result['count'] === 0 && $invalid_result['failed'] === 2
        && get_post_meta($published, '_aiseo_meta_title', true) === 'Backup title'
        && get_post_meta($published, '_aiseo_noindex', true) === '1'
        && get_post_meta($published, '_aiseo_canonical_url', true) === 'https://example.com/migration',
        'JSON ignores malformed canonical and robot fields and fails invalid IDs and mismatched post types.');

    require_once ABSPATH . 'wp-admin/includes/user.php';
    $author = wp_insert_user(array(
        'user_login' => 'aiseo_migration_' . strtolower(wp_generate_password(8, false, false)),
        'user_pass' => wp_generate_password(), 'role' => 'author', 'display_name' => 'Migration Author',
    ));
    $assert(!is_wp_error($author), 'Created the fixture author.');
    update_user_meta($author, 'wpseo_title', '%%name%% %%sep%% %%sitename%%');
    update_user_meta($author, 'wpseo_noindex_author', 'on');
    update_user_meta($author, 'wpseo_metadesc', '%%cf_secret%%');
    update_option('wpseo', array('googleverify' => 'fixture-ownership-token', 'msverify' => '<meta content="invalid">'));
    delete_option(AISEO_Webmaster::OPTION_GOOGLE);
    delete_option(AISEO_Webmaster::OPTION_BING);
    $extras = array('skip_posts' => true, 'include_authors' => true, 'include_settings' => true);
    $preview = $importer->import_from('yoast', $extras + array('dry_run' => true));
    $assert($preview['authors'] === 1 && $preview['settings'] === 1 && $preview['count'] === 0
        && $preview['fields']['author.description']['review'] === 1 && $preview['fields']['setting.verification_bing']['review'] === 1
        && strpos(wp_json_encode($preview), 'fixture-ownership-token') === false
        && get_user_meta($author, '_aiseo_title', true) === '' && !get_option(AISEO_Webmaster::OPTION_GOOGLE),
        'Author and verification preview is write-free, reports incompatible values, and omits verification tokens.');
    wp_set_current_user($author);
    $assert(is_wp_error($importer->import_from('yoast', $extras)), 'Author accounts cannot import administrator-only scopes.');
    wp_set_current_user($original_user);
    $apply = $importer->import_from('yoast', $extras);
    $assert($apply['fields'] === $preview['fields'] && $apply['authors'] === 1 && $apply['settings'] === 1
        && get_user_meta($author, '_aiseo_title', true) === 'Migration Author | ' . get_bloginfo('name')
        && get_user_meta($author, '_aiseo_noindex', true) === '1'
        && get_option(AISEO_Webmaster::OPTION_GOOGLE) === 'fixture-ownership-token'
        && !get_option(AISEO_Webmaster::OPTION_BING) && $importer->import_from('yoast', $extras)['authors'] === 0,
        'Administrator-only settings and author apply match the preview and can be repeated safely.');

    $assert(!post_type_exists('product') && !taxonomy_exists('product_cat'), 'Product category fixtures run with WooCommerce inactive.');
    register_post_type('product', array('public' => true));
    register_taxonomy('product_cat', 'product', array('public' => true, 'hierarchical' => true));
    $product_types_created = true;
    $product = wp_insert_post(array('post_type' => 'product', 'post_status' => 'publish', 'post_title' => 'Migration product'), true);
    $registered_term = wp_insert_term('Migration product category', 'product_cat');
    $assert(!is_wp_error($product) && !is_wp_error($registered_term), 'Created a product and a WooCommerce category fixture.');
    $fixture_ids[] = $product;
    $product_term = (int) $registered_term['term_id'];
    $product_terms[] = $product_term;
    wp_set_object_terms($product, array($product_term), 'product_cat');
    update_post_meta($product, '_yoast_wpseo_primary_product_cat', (string) $product_term);
    update_post_meta($product, '_yoast_wpseo_primary_category', (string) $default_category);
    $product_scope = array('post_type' => 'product', 'only_fields' => array('primary_product_category'));
    update_post_meta($product, '_aiseo_primary_category', '0');
    $assert($importer->import_from('yoast', $product_scope)['fields']['post.primary_product_category']['preserved'] === 1,
        'A saved product category opt-out is preserved.');
    $product_import = $importer->import_from('yoast', array('post_type' => 'product', 'overwrite' => true));
    $assert($product_import['fields']['post.primary_product_category']['changed'] === 1
        && $product_import['fields']['post.primary_category']['review'] === 1
        && (int) get_post_meta($product, '_aiseo_primary_category', true) === $product_term,
        'An assigned product category takes the existing destination key while the mismatched category requires review.');
    $product_export = $importer->export_to_json(array('post_type' => 'product', 'include_posts' => array($product)));
    $assert($product_export['posts'][0]['metadata']['primary_product_category'] === (string) $product_term
        && !isset($product_export['posts'][0]['metadata']['primary_category']),
        'A product backup writes the product category alias once.');
    delete_post_meta($product, '_aiseo_primary_category');
    $restore = $importer->import_from_json($product_export);
    $assert($restore['count'] === 1 && (int) get_post_meta($product, '_aiseo_primary_category', true) === $product_term,
        'JSON restore validates and restores the assigned product category.');
    $product_export['posts'][0]['metadata']['primary_product_category'] = (string) $default_category;
    $assert($importer->import_from_json($product_export, array('overwrite' => true))['count'] === 0
        && (int) get_post_meta($product, '_aiseo_primary_category', true) === $product_term,
        'JSON restore cannot replace a product category with a different taxonomy.');
    $older_term = wp_insert_term('Earlier migration product category', 'product_cat');
    $assert(!is_wp_error($older_term), 'Created the prior product category fixture.');
    $older_term = (int) $older_term['term_id'];
    $product_terms[] = $older_term;
    wp_set_object_terms($product, array($product_term, $older_term), 'product_cat');
    update_post_meta($product, '_aiseo_primary_category', (string) $older_term);
    $assert($importer->import_from('yoast', $product_scope + array('overwrite' => true))['count'] === 1,
        'A selected product category replaces the prior assigned category on explicit overwrite.');
    $history = AISEO_Editorial_History::entries($product)[0];
    $assert($history['field'] === '_aiseo_primary_category' && AISEO_Editorial_History::restore($product, $history['id'])
        && (int) get_post_meta($product, '_aiseo_primary_category', true) === $older_term,
        'Editorial history restores a previous assigned WooCommerce category.');
    wp_set_object_terms($product, array($older_term), 'product_cat');
    $history = AISEO_Editorial_History::entries($product)[0];
    $assert(!AISEO_Editorial_History::restore($product, $history['id']), 'Editorial history cannot restore a removed product category.');
    wp_set_object_terms($product, array(), 'product_cat');
    $assert($importer->import_from('yoast', $product_scope)['fields']['post.primary_product_category']['review'] === 1,
        'An unassigned product term stays in manual review.');

    $source_terms = array();
    for ($index = 1; $index <= 101; $index++) {
        $name = 'Migration term ' . $index;
        $term = wp_insert_term($name, $fixture_taxonomy);
        if (is_wp_error($term)) {
            throw new RuntimeException($term->get_error_message());
        }
        $fixture_terms[] = $term['term_id'];
        $source_terms[$term['term_id']] = array('wpseo_title' => 'Title for %%term_title%%', 'wpseo_desc' => 'Description for %%term_title%%');
    }
    update_option('wpseo_taxonomy_meta', array($fixture_taxonomy => $source_terms));
    $tax_seo = new AISEO_Taxonomy_SEO();
    $tax_seo->update_term_meta($fixture_terms[0], $fixture_taxonomy, array('title' => 'Destination term title'));
    $term_writes = 0;
    $count_writes = static function () use (&$term_writes) {
        $term_writes++;
    };
    $write_hook = 'update_option_' . AISEO_Taxonomy_SEO::OPTION_KEY;
    add_action($write_hook, $count_writes);
    try {
        $term_scope = array('skip_posts' => true, 'include_terms' => true);
        $term_preview = $importer->import_from('yoast', $term_scope + array('dry_run' => true));
        $assert($term_preview['terms'] === 101 && $term_writes === 0, 'Term preview reports every change without writing.');
        $term_apply = $importer->import_from('yoast', $term_scope);
        $assert($term_apply['fields'] === $term_preview['fields'] && $term_apply['terms'] === 101 && $term_writes === 2
            && $tax_seo->get_term_meta($fixture_terms[0], $fixture_taxonomy)['title'] === 'Destination term title'
            && $tax_seo->get_term_meta($fixture_terms[100], $fixture_taxonomy)['description'] === 'Description for Migration term 101',
            '101 term changes require two option writes and preserve existing SEO on the normal editing surface.');
        $assert($importer->import_from('yoast', $term_scope)['terms'] === 0 && $term_writes === 2,
            'Term retries leave the shared option untouched.');
    } finally {
        remove_action($write_hook, $count_writes);
    }

    $title_options = array(
        'title-' . $fixture_type => '%%title%% %%page%% %%sep%% %%sitename%%',
        'title-ptarchive-' . $fixture_type => 'Custom archive %%archive_title%%',
        'title-tax-' . $fixture_taxonomy => 'Topic %%term_title%%',
        'title-search-wpseo' => 'Matches for %%searchphrase%%',
        'title-archive-wpseo' => 'Date %%date%%',
        'noindex-' . $fixture_type => true,
        'noindex-ptarchive-' . $fixture_type => true,
        'noindex-tax-' . $fixture_taxonomy => true,
    );
    update_option('wpseo_titles', $title_options + array('separator' => 'sc-pipe'));
    update_option(AISEO_Robots::OPTION_KEY, array('noindex_tags' => true));
    update_option(AISEO_Title_Templates::OPTION_KEY, array());
    delete_option('aiseo_archive_' . $fixture_type);
    $globals = array('skip_posts' => true, 'include_templates' => true, 'include_settings' => true);
    $dry_globals = $importer->import_from('yoast', $globals + array('dry_run' => true));
    $assert($dry_globals['templates'] === 5 && $dry_globals['settings'] === 3
        && get_option(AISEO_Title_Templates::OPTION_KEY) === array()
        && get_option(AISEO_Robots::OPTION_KEY) === array('noindex_tags' => true),
        'Scoped template and indexing preview reports custom source options without writing.');
    $apply_globals = $importer->import_from('yoast', $globals);
    $templates = get_option(AISEO_Title_Templates::OPTION_KEY);
    $assert($apply_globals['fields'] === $dry_globals['fields']
        && $templates['post_type_' . $fixture_type . '_title'] === '%title% %page% %sep% %sitename%'
        && $templates['archive_' . $fixture_type . '_title'] === 'Custom archive %archive_type%'
        && $templates['taxonomy_' . $fixture_taxonomy . '_title'] === 'Topic %term%'
        && $templates['search_title'] === 'Matches for %search%' && $templates['date_title'] === 'Date %date%'
        && AISEO_Robots::scope_is_noindex('noindex_singular_post_types', $fixture_type)
        && AISEO_Robots::scope_is_noindex('noindex_taxonomies', $fixture_taxonomy)
        && (new AISEO_CPT())->get_archive_seo($fixture_type)['robots_index'] === 'noindex'
        && get_option(AISEO_Robots::OPTION_KEY)['noindex_tags'],
        'Compatible custom templates and explicit noindex settings apply while unrelated indexing choices survive.');
    $repeat_globals = $importer->import_from('yoast', $globals);
    $assert($repeat_globals['templates'] === 0 && $repeat_globals['settings'] === 0,
        'Repeating scoped template and indexing migration is idempotent.');

    $robots = new AISEO_Robots();
    $wp_query_before = $GLOBALS['wp_query'];
    try {
        $GLOBALS['wp_query'] = new WP_Query(array('post_type' => $fixture_type));
        $assert(is_post_type_archive($fixture_type) && !empty($robots->filter_wp_robots(array())['noindex']),
            'An imported archive rule survives on the public archive.');
        unset($title_options['noindex-ptarchive-' . $fixture_type]);
        update_option('wpseo_titles', $title_options);
        delete_option('aiseo_archive_' . $fixture_type);
        update_option(AISEO_Robots::OPTION_KEY, array());
        $importer->import_from('yoast', array('skip_posts' => true, 'include_settings' => true));
        $assert(AISEO_Meta::post_is_noindex($draft) && empty($robots->filter_wp_robots(array())['noindex'])
            && !in_array($fixture_type, (new AISEO_Sitemap())->get_enabled_post_types(), true),
            'A singular-only source exclusion stays out of the sitemap without changing archive indexing.');
        $robots->update_settings(array('noindex_post_types' => array($fixture_type)));
        $assert(!empty($robots->filter_wp_robots(array())['noindex']),
            'The existing combined content-type setting still excludes its archive.');
        delete_option('aiseo_archive_' . $fixture_type);
        update_option(AISEO_Robots::OPTION_KEY, array());
        update_option('rank-math-options-titles', array(
            'pt_' . $fixture_type . '_custom_robots' => 'on',
            'pt_' . $fixture_type . '_robots' => array('noindex'),
        ));
        $combined_rule = $importer->import_from('rankmath', array('skip_posts' => true, 'include_settings' => true));
        $assert($combined_rule['settings'] === 2 && AISEO_Meta::post_is_noindex($draft)
            && !empty($robots->filter_wp_robots(array())['noindex']), 'Rank Math shared post type rules cover both the items and the archive.');

        $index_scope = array('skip_posts' => true, 'include_settings' => true);
        $scope_field = 'setting.post_type_' . $fixture_type . '_indexing_exceptions';
        update_post_meta($draft, '_yoast_wpseo_meta-robots-noindex', '2');
        $source_terms[$fixture_terms[0]]['wpseo_noindex'] = 'index';
        update_option('wpseo_taxonomy_meta', array($fixture_taxonomy => $source_terms));
        update_option(AISEO_Robots::OPTION_KEY, array());
        delete_option('aiseo_archive_' . $fixture_type);
        $yoast_preview = $importer->import_from('yoast', $index_scope + array('dry_run' => true));
        $yoast_apply = $importer->import_from('yoast', $index_scope);
        $assert($yoast_preview['fields'] === $yoast_apply['fields'] && $yoast_apply['settings'] === 0
            && $yoast_apply['fields'][$scope_field]['review'] === 1
            && $yoast_apply['fields']['setting.taxonomy_' . $fixture_taxonomy . '_indexing_exceptions']['review'] === 1
            && !AISEO_Meta::post_is_noindex($draft)
            && !AISEO_Robots::scope_is_noindex('noindex_taxonomies', $fixture_taxonomy),
            'Yoast singular and term indexing exceptions prevent conflicting global imports and appear in preview.');

        update_post_meta($draft, 'rank_math_robots', array('index'));
        $rank_exception = $importer->import_from('rankmath', $index_scope);
        $assert($rank_exception['fields'][$scope_field]['review'] === 1 && $rank_exception['settings'] === 1
            && !AISEO_Meta::post_is_noindex($draft) && !empty($robots->filter_wp_robots(array())['noindex']),
            'Rank Math keeps the archive exclusion and skips a conflicting singular exclusion.');

        update_option('aioseo_options_dynamic', wp_json_encode(array('searchAppearance' => array('postTypes' => array(
            $fixture_type => array('show' => false),
        )))));
        $aio_exception = $importer->import_from('aioseo', $index_scope);
        $assert($aio_exception['fields'][$scope_field]['review'] === 1 && $aio_exception['settings'] === 0,
            'All in One SEO explicit post robots can override the source type rule.');

        update_post_meta($draft, '_seopress_robots_index', 'index');
        update_option('seopress_titles_option_name', array('seopress_titles_single_titles' => array(
            $fixture_type => array('noindex' => '1'),
        )));
        $seo_exception = $importer->import_from('seopress', $index_scope);
        $assert($seo_exception['fields'][$scope_field]['review'] === 1 && $seo_exception['settings'] === 0,
            'SEOPress saved index choices prevent conflicting singular rule imports.');
    } finally {
        $GLOBALS['wp_query'] = $wp_query_before;
    }
} catch (Throwable $error) {
    $failure = $error;
} finally {
    wp_set_current_user($original_user);
    if ($aioseo_table_created) {
        $wpdb->query("DROP TABLE `{$aioseo_table}`");
    }
    if ($attachment && !is_wp_error($attachment)) {
        wp_delete_attachment($attachment, true);
    }
    foreach ($fixture_ids as $fixture_id) {
        wp_delete_post($fixture_id, true);
    }
    foreach ($fixture_terms as $term_id) {
        wp_delete_term($term_id, $fixture_taxonomy);
    }
    if ($author && !is_wp_error($author)) {
        wp_delete_user($author);
    }
    foreach ($before_options as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
    if ($product_types_created) {
        foreach ($product_terms as $term_id) {
            wp_delete_term($term_id, 'product_cat');
        }
        unregister_taxonomy('product_cat');
        unregister_post_type('product');
    }
    unregister_taxonomy($fixture_taxonomy);
    unregister_post_type($fixture_type);
}
if ($failure) {
    WP_CLI::error($failure->getMessage());
}
WP_CLI::success('Migration engine regressions passed.');

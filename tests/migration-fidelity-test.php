<?php
/**
 * Regression checks for metadata previews and native redirect matching.
 *
 * Run on a disposable site: wp --user=admin eval-file tests/migration-fidelity-test.php
 *
 * @package AISEO
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options')) {
    WP_CLI::error('Use a disposable WordPress site with an administrator.');
}

$prefix = 'aiseo-fidelity-' . wp_generate_password(8, false, false);
$prefix = strtolower($prefix);
$original_user = get_current_user_id();
$post = wp_insert_post(array('post_title' => 'Field guide', 'post_status' => 'publish'), true);
$term = wp_insert_term($prefix, 'category', array('description' => 'Category introduction'));
if (is_wp_error($post) || is_wp_error($term)) {
    WP_CLI::error('Could not set up fixtures.');
}
$term_id = $term['term_id'];
$aioseo_terms = array();
$aioseo_table_created = false;
global $wpdb;
$aioseo_table = $wpdb->prefix . 'aioseo_terms';
$saved_options = array();
foreach (array('wpseo_titles', 'wpseo_taxonomy_meta', 'rank-math-options-titles', 'seopress_titles_option_name', 'aioseo_options', 'aioseo_options_dynamic', AISEO_Taxonomy_SEO::OPTION_KEY, AISEO_Title_Templates::OPTION_KEY) as $option) {
    $saved_options[$option] = get_option($option, null);
}
$checks = 0;
$assert = static function ($ok, $message) use (&$checks) {
    if (!$ok) {
        throw new RuntimeException($message);
    }
    $checks++;
    WP_CLI::log('PASS ' . $message);
};

$failure = null;
try {
    update_post_meta($post, '_yoast_wpseo_title', '%%title%% %%sep%% custom');
    update_post_meta($post, '_yoast_wpseo_metadesc', '%%cf_private_token%%');
    update_post_meta($post, '_yoast_wpseo_canonical', 'https://example.org/field-guide');
    update_post_meta($post, '_yoast_wpseo_meta-robots-noindex', '1');
    update_post_meta($post, '_aiseo_meta_title', 'Existing Praison title');
    update_post_meta($post, '_aiseo_noindex', '0');
    update_option('wpseo_titles', array(
        'separator' => 'sc-pipe', 'title-post' => '%%title%% %%sep%% %%sitename%%',
        'title-page' => '%%cf_private_token%%', 'metadesc-tax-category' => '%%term_description%%',
    ));
    update_option('wpseo_taxonomy_meta', array('category' => array($term_id => array(
        'wpseo_title' => '%%term_title%% recipes', 'wpseo_noindex' => 'index',
    ))));
    update_option(AISEO_Taxonomy_SEO::OPTION_KEY, array());
    update_option(AISEO_Title_Templates::OPTION_KEY, array('category_description' => 'Protected template'));
    $importer = new AISEO_Import_Export();
    $scope = array('report' => true, 'include_terms' => true, 'include_templates' => true);

    $preview = $importer->import_from('yoast', $scope + array('dry_run' => true));
    $assert(is_array($preview) && $preview['dry_run'] && $preview['count'] === 1 && $preview['terms'] === 1 && $preview['templates'] === 1, 'Preview counts transferable records in all selected scopes.');
    $assert($preview['fields']['post.meta_description']['review'] === 1 && $preview['fields']['template.page_title']['review'] === 1, 'Unsupported variables appear as manual review.');
    $assert($preview['fields']['post.meta_title']['preserved'] === 1 && $preview['fields']['post.robots_index']['preserved'] === 1 && $preview['fields']['template.category_description']['preserved'] === 1, 'Preview protects the saved title, index override, and global template.');
    $assert(strpos(wp_json_encode($preview), 'private_token') === false && !metadata_exists('post', $post, '_aiseo_canonical_url'), 'Preview omits source values and does not write post metadata.');
    $assert(get_option(AISEO_Taxonomy_SEO::OPTION_KEY) === array() && get_option(AISEO_Title_Templates::OPTION_KEY) === array('category_description' => 'Protected template'), 'Preview does not write taxonomy metadata or global options.');

    $route = new WP_REST_Request('POST', '/aiseo/v1/import/metadata/yoast');
    $rest = rest_do_request($route);
    $assert($rest->get_status() === 200 && $rest->get_data()['data']['dry_run'], 'REST metadata endpoint defaults to preview.');
    wp_set_current_user(0);
    $assert(rest_do_request($route)->get_status() === 401 && is_wp_error($importer->import_from('yoast', $scope)), 'REST and global migration scope check permissions.');
    wp_set_current_user($original_user);

    $applied = $importer->import_from('yoast', $scope);
    $assert($applied['fields'] === $preview['fields'] && $applied['terms'] === 1 && $applied['templates'] === 1, 'Apply agrees with preview when data and permissions stay the same.');
    $taxonomy = new AISEO_Taxonomy_SEO();
    $saved_term = $taxonomy->get_term_meta($term_id, 'category');
    $assert($saved_term['title'] === $prefix . ' recipes' && $saved_term['noindex'] === false, 'Taxonomy title and explicit index setting transfer.');
    $assert(get_option(AISEO_Title_Templates::OPTION_KEY)['post_title'] === '%title% %sep% %sitename%' && count(get_option(AISEO_Title_Templates::OPTION_KEY)) === 2, 'Only selected compatible fields are saved and the source separator is preserved.');
    $assert(get_post_meta($post, '_aiseo_canonical_url', true) === 'https://example.org/field-guide' && get_post_meta($post, '_aiseo_noindex', true) === '0', 'Existing explicit index remains protected on apply.');

    $repeat = $importer->import_from('yoast', $scope);
    $assert($repeat['count'] === 0 && $repeat['terms'] === 0 && $repeat['templates'] === 0, 'Reapplying the same import is idempotent.');
    $overwritten = $importer->import_from('yoast', $scope + array('overwrite' => true));
    $assert($overwritten['count'] === 1 && get_post_meta($post, '_aiseo_meta_title', true) === 'Field guide | custom' && get_post_meta($post, '_aiseo_noindex', true) === '1', 'An explicit overwrite reevaluates and updates supported fields.');

    // Category excluders can change get_posts() through pre_get_posts even with suppress_filters.
    $draft = wp_insert_post(array('post_title' => 'Private working copy', 'post_status' => 'draft'));
    $assert($draft > 0, 'Created a draft outside the published migration scope.');
    foreach (array($post, $draft) as $fixture_id) {
        wp_set_post_categories($fixture_id, array($term_id));
        update_post_meta($fixture_id, '_yoast_wpseo_primary_category', (string) $term_id);
        update_post_meta($fixture_id, '_aioseop_title', 'Imported title');
    }
    $exclude = static function ($query) use ($term_id) {
        $query->set('category__not_in', array($term_id));
    };
    add_action('pre_get_posts', $exclude);
    try {
        $assert(!get_posts(array('include' => array($post), 'fields' => 'ids')), 'The fixture filter hides the published post from ordinary queries.');
        $published = array('published_only' => true, 'only_fields' => array('primary_category'), 'post_type' => 'post');
        $dry = $importer->import_from('yoast', $published + array('dry_run' => true));
        $assert($dry['count'] === 1 && !metadata_exists('post', $post, '_aiseo_primary_category'), 'Published preview sees a filtered category without writing.');
        $all = $importer->import_from('yoast', array('dry_run' => true, 'only_fields' => array('primary_category')));
        $assert($all['count'] === 2, 'Default scope still includes editable drafts.');
        $mixed = $importer->import_from('yoast', array('published_only' => true, 'include_terms' => true, 'dry_run' => true));
        $assert(is_array($mixed) && $mixed['count'] === 1
            && !metadata_exists('post', $draft, '_aiseo_primary_category'), 'Published-only mode limits posts while previewing taxonomy records separately.');
        $aio = $importer->import_from('aioseo', array('published_only' => true, 'dry_run' => true, 'overwrite' => true));
        $assert($aio['count'] === 1, 'All in One SEO obeys the same status restriction.');
        wp_set_current_user(0);
        $blocked = $importer->import_from('yoast', $published);
        wp_set_current_user($original_user);
        $assert($blocked['failed'] === 1 && !metadata_exists('post', $post, '_aiseo_primary_category'), 'Filtered records still require permission to edit each post.');
        $applied = $importer->import_from('yoast', $published);
        $assert($applied['fields'] === $dry['fields'] && (int) get_post_meta($post, '_aiseo_primary_category', true) === (int) $term_id
            && !metadata_exists('post', $draft, '_aiseo_primary_category'), 'Published apply matches preview and leaves drafts alone.');
        $assert($importer->import_from('yoast', $published)['count'] === 0, 'Published category imports are idempotent.');
    } finally {
        remove_action('pre_get_posts', $exclude);
        wp_set_current_user($original_user);
        wp_delete_post($draft, true);
        delete_post_meta($post, '_aioseop_title');
    }

    // A topic belongs to the site's custom taxonomy and must never be assigned as a category.
    $topic_type = 'aiseo_lesson';
    $assert(!taxonomy_exists('topic') && !post_type_exists($topic_type), 'Topic fixtures run on a disposable site.');
    register_post_type($topic_type, array('public' => true, 'has_archive' => true));
    register_taxonomy('topic', $topic_type, array('public' => true, 'hierarchical' => true));
    $lesson = wp_insert_post(array('post_title' => 'Lessons', 'post_status' => 'publish', 'post_type' => $topic_type));
    $parent = wp_insert_term($prefix . '-course', 'topic')['term_id'];
    $child = wp_insert_term($prefix . '-lesson', 'topic', array('parent' => $parent))['term_id'];
    try {
        $topics = array('published_only' => true, 'only_fields' => array('primary_topic'), 'post_type' => $topic_type);
        $permalink = get_permalink($lesson);
        update_post_meta($lesson, '_yoast_wpseo_primary_topic', (string) $child);
        $assert($importer->get_source_counts()['yoast'] >= 2, 'Topic-only posts participate in Yoast detection.');
        foreach (array('0', '-1', (string) $term_id, (string) $child) as $bad) {
            update_post_meta($lesson, '_yoast_wpseo_primary_topic', $bad);
            $review = $importer->import_from('yoast', $topics);
            $assert($review['fields']['post.primary_topic']['review'] === 1 && !metadata_exists('post', $lesson, '_aiseo_primary_topic'), 'Invalid or unassigned topic requires review.');
        }
        wp_set_object_terms($lesson, array((int) $child), 'topic');
        $dry = $importer->import_from('yoast', $topics + array('dry_run' => true));
        $assert($dry['count'] === 1 && !metadata_exists('post', $lesson, '_aiseo_primary_topic'), 'Topic preview makes no changes.');
        wp_set_current_user(0);
        $blocked = $importer->import_from('yoast', $topics);
        wp_set_current_user($original_user);
        $assert($blocked['failed'] === 1 && !metadata_exists('post', $lesson, '_aiseo_primary_topic'), 'Topic apply requires edit access.');
        update_post_meta($lesson, '_aiseo_primary_topic', '0');
        $assert($importer->import_from('yoast', $topics)['fields']['post.primary_topic']['preserved'] === 1, 'Explicit topic opt-out is preserved.');
        delete_post_meta($lesson, '_aiseo_primary_topic');
        $apply = $importer->import_from('yoast', $topics);
        $assert($apply['fields'] === $dry['fields'] && (int) get_post_meta($lesson, '_aiseo_primary_topic', true) === (int) $child
            && !metadata_exists('post', $lesson, '_aiseo_primary_category') && get_permalink($lesson) === $permalink, 'Topic migration leaves categories and permalinks unchanged.');
        $assert($importer->import_from('yoast', $topics)['count'] === 0, 'Topic migration is idempotent.');
        $trail = AISEO_Breadcrumbs::topic_trail(get_post($lesson));
        $markup = (new AISEO_Schema())->generate_schema($lesson, 'article');
        $assert(array_column($trail, 'title') === array($prefix . '-course', $prefix . '-lesson')
            && in_array($trail[1]['url'], array_column($markup['breadcrumb']['itemListElement'], 'item'), true)
            && $markup['main']['articleSection'] === $trail[1]['title'], 'Primary topic and ancestors appear in navigation and schema.');
        $history = AISEO_Editorial_History::entries($lesson);
        $assert($history[0]['field'] === '_aiseo_primary_topic' && AISEO_Editorial_History::restore($lesson, $history[0]['id'])
            && !metadata_exists('post', $lesson, '_aiseo_primary_topic'), 'Undo removes the migrated choice without deleting the topic assignment.');
        $legacy = $importer->import_from_yoast(array('post_type' => $topic_type));
        $assert($legacy['success'] === 1 && (int) get_post_meta($lesson, '_aiseo_primary_topic', true) === (int) $child,
            'The legacy Yoast command shares the validated topic importer.');
        wp_set_object_terms($lesson, array(), 'topic');
        $assert(!AISEO_Breadcrumbs::topic_trail(get_post($lesson)), 'Removed topic no longer appears in breadcrumbs.');
    } finally {
        wp_set_current_user($original_user);
        wp_delete_post($lesson, true);
        wp_delete_term($child, 'topic');
        wp_delete_term($parent, 'topic');
        unregister_taxonomy('topic');
        unregister_post_type($topic_type);
    }

    update_term_meta($term_id, 'rank_math_description', '%term% reference');
    update_term_meta($term_id, 'rank_math_robots', array('nofollow', 'noarchive'));
    update_option('rank-math-options-titles', array('pt_page_title' => '%title% %sep% %sitename%', 'title_separator' => '~'));
    $rank = $importer->import_from('rankmath', $scope);
    $saved_term = $taxonomy->get_term_meta($term_id, 'category');
    $assert($rank['terms'] === 1 && $rank['templates'] === 1 && $saved_term['description'] === $prefix . ' reference' && $saved_term['nofollow'] && $saved_term['noarchive'], 'Rank Math term fields and page template use verified source storage.');
    update_term_meta($term_id, '_seopress_social_fb_title', '%%term_title%% social');
    update_option('seopress_titles_option_name', array('seopress_titles_tax_titles' => array('post_tag' => array('title' => '%%term_title%% %%sep%% %%sitetitle%%'))));
    $seo = $importer->import_from('seopress', $scope);
    $assert($seo['terms'] === 1 && $seo['templates'] === 1 && $taxonomy->get_term_meta($term_id, 'category')['og_title'] === $prefix . ' social', 'SEOPress term social titles and tag templates transfer from saved settings.');
    $additional = $importer->import_from('slim-seo', $scope + array('dry_run' => true));
    $assert($additional['unsupported'] === array('terms', 'templates'), 'Sources with no verified extra mapping explain the skipped scopes.');

    $assert($wpdb->get_var($wpdb->prepare('SHOW TABLES LIKE %s', $wpdb->esc_like($aioseo_table))) !== $aioseo_table,
        'The disposable site has no existing All in One SEO Pro term table.');
    $aioseo_table_created = $wpdb->query("CREATE TABLE `{$aioseo_table}` (term_id bigint unsigned NOT NULL PRIMARY KEY,
        title text, description text, canonical_url text, og_title text, robots_default tinyint, robots_noindex tinyint, robots_nofollow tinyint)") !== false;
    $assert($aioseo_table_created, 'A fixture can model saved term data with a partial source schema.');
    foreach (array('explicit', 'inherited') as $kind) {
        $new_term = wp_insert_term($prefix . '-' . $kind, 'category', array('description' => 'Trail notes'));
        $assert(!is_wp_error($new_term), 'WordPress creates a category for the ' . $kind . ' robots fixture.');
        $aioseo_terms[$kind] = $new_term['term_id'];
        $wpdb->insert($aioseo_table, array(
            'term_id' => $new_term['term_id'], 'title' => '#taxonomy_title #separator_sa #site_title',
            'description' => '#taxonomy_description', 'canonical_url' => 'https://example.org/archive/',
            'og_title' => '#custom_field-unsafe', 'robots_default' => $kind === 'inherited' ? 1 : 0,
            'robots_noindex' => 1, 'robots_nofollow' => 1,
        ));
    }
    update_option('aioseo_options', wp_json_encode(array('searchAppearance' => array('global' => array('separator' => '&mdash;')))));
    update_option('aioseo_options_dynamic', wp_json_encode(array('searchAppearance' => array(
        'postTypes' => array('page' => array('title' => 'Leave the destination title', 'metaDescription' => '#post_excerpt'), 'post' => array('show' => false)),
        'taxonomies' => array('category' => array('title' => '#taxonomy_title #separator_sa #site_title')),
    ))));
    $before_aio_terms = get_option(AISEO_Taxonomy_SEO::OPTION_KEY);
    $before_aio_templates = get_option(AISEO_Title_Templates::OPTION_KEY);
    $aio_preview = $importer->import_from('aioseo', $scope + array('dry_run' => true));
    $assert($aio_preview['terms'] === 2 && $aio_preview['templates'] === 2 && !$aio_preview['unsupported']
        && $aio_preview['fields']['term.og_title']['review'] === 2
        && $aio_preview['fields']['template.post_indexing']['review'] === 1
        && $aio_preview['fields']['template.page_title']['preserved'] === 1
        && get_option(AISEO_Taxonomy_SEO::OPTION_KEY) === $before_aio_terms
        && get_option(AISEO_Title_Templates::OPTION_KEY) === $before_aio_templates,
        'All in One SEO preview preserves destination data and reports unsupported source tags and global indexing rules.');
    $aio_import = $importer->import_from('aioseo', $scope);
    $aio_term = $taxonomy->get_term_meta($aioseo_terms['explicit'], 'category');
    $aio_inherited = $taxonomy->get_term_meta($aioseo_terms['inherited'], 'category');
    $aio_templates = get_option(AISEO_Title_Templates::OPTION_KEY);
    $assert($aio_import['fields'] === $aio_preview['fields'] && $aio_term['title'] === $prefix . '-explicit — ' . get_bloginfo('name')
        && $aio_term['description'] === 'Trail notes' && $aio_term['canonical'] === 'https://example.org/archive/'
        && $aio_term['noindex'] && $aio_term['nofollow'] && !$aio_inherited['noindex'] && !$aio_inherited['nofollow']
        && $aio_templates['category_title'] === '%term% — %sitename%' && $aio_templates['page_description'] === '%excerpt%',
        'Apply matches the preview, translates templates, and preserves only explicit term robots directives.');
    $aio_repeat = $importer->import_from('aioseo', $scope);
    $assert($aio_repeat['terms'] === 0 && $aio_repeat['templates'] === 0, 'Reapplying All in One SEO term and template imports is idempotent.');
    $wpdb->update($aioseo_table, array('robots_noindex' => 0), array('term_id' => $aioseo_terms['explicit']));
    $aio_preserved = $importer->import_from('aioseo', $scope);
    $assert($aio_preserved['fields']['term.noindex']['preserved'] === 1
        && $taxonomy->get_term_meta($aioseo_terms['explicit'], 'category')['noindex'],
        'An explicit All in One SEO indexing preference preserves a saved Praison directive by default.');
    $aio_overwrite = $importer->import_from('aioseo', $scope + array('overwrite' => true));
    $assert($aio_overwrite['terms'] === 1 && !$taxonomy->get_term_meta($aioseo_terms['explicit'], 'category')['noindex'],
        'An intentional overwrite copies a cleared All in One SEO robots flag.');

    $redirects = new AISEO_Redirects();
    $path = '/' . $prefix;
    $native = array('enabled' => true, 'match_type' => 'url', 'action_type' => 'url', 'action_code' => 307, 'action_data' => array('url' => $path . '-destination?keep=1'));
    $red_data = array('groups' => array(
        array('id' => 1, 'status' => 'enabled', 'module_id' => 1),
        array('id' => 2, 'status' => 'disabled', 'module_id' => 1),
    ), 'redirects' => array(
        $native + array('url' => $path . '-Exact/', 'group_id' => 1, 'match_data' => array('source' => array('flag_query' => 'exact', 'flag_case' => false, 'flag_trailing' => false))),
        $native + array('url' => $path . '-Ignore/', 'match_data' => array('source' => array('flag_query' => 'ignore', 'flag_case' => true, 'flag_trailing' => true))),
        $native + array('url' => $path . '-Needs-Review?role=member'),
        $native + array('url' => $path . '-Missing-Group', 'group_id' => 901),
        $native + array('url' => $path . '-Disabled-Group', 'group_id' => 2),
    ));
    $red = $redirects->import_redirect_file(wp_json_encode($red_data));
    $assert($red['imported'] === 3 && count($red['errors']) === 2, 'Redirection imports unconditional rules and supported source queries and reports missing or disabled native groups.');
    $rank_csv = "id,source,matching,destination,type,category,status,ignore\r\n1,{$path}-rank,exact,{$path}-destination?keep=1,302,,active,case\r\n2,{$path}-disabled,exact,{$path}-destination,302,,inactive,\r\n3,{$path}-regex,regex,{$path}-destination,302,,active,\r\n";
    $rank_red = $redirects->import_redirect_file($rank_csv);
    $assert($rank_red['imported'] === 1 && count($rank_red['errors']) === 2, 'Rank Math CSV handles active exact rules and skips disabled or regex rows.');
    $ambiguous = $redirects->import_redirect_file("source,matching,destination,status,condition\n{$path}-unknown,exact,{$path}-destination,active,mobile\n");
    $assert($ambiguous['imported'] === 0 && count($ambiguous['errors']) === 1, 'An unknown vendor condition column blocks reinterpretation.');
    $duplicate = $redirects->import_redirect_file("source,matching,destination,status,status\n{$path}-unknown,exact,{$path}-destination,active,inactive\n");
    $assert($duplicate['imported'] === 0 && count($duplicate['errors']) === 1, 'Duplicate header columns cannot turn a disabled redirect into an active one.');
    $yoast_red = $redirects->import_redirect_file("Origin,Target,Type,Format\n{$path}-yoast,{$path}-destination,301,plain\n");
    $seo_red = $redirects->import_redirect_file("{$path}-seo;{$path}-destination?keep=1;301;yes;with_ignored_param;0;;;both\n", 'seopress');
    $assert($yoast_red['imported'] === 1 && $seo_red['imported'] === 1, 'Native Yoast and explicitly selected SEOPress exports import supported rows.');
    $assert(!is_wp_error($redirects->create_redirect($path . '-legacy', $path . '-destination')), 'An existing manual redirect uses legacy semantics.');

    $read_rule = static function ($source) use ($wpdb) {
        return $wpdb->get_row($wpdb->prepare("SELECT * FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s", $source), ARRAY_A);
    };
    $match = new ReflectionMethod(AISEO_Redirects::class, 'match_imported_request');
    if (PHP_VERSION_ID < 80100) {
        $match->setAccessible(true);
    }
    $exact = $read_rule($path . '-Exact');
    $ignore = $read_rule($path . '-Ignore');
    $assert($match->invoke(null, $exact, $path . '-Exact/') && !$match->invoke(null, $exact, $path . '-Exact') && !$match->invoke(null, $exact, $path . '-exact/') && !$match->invoke(null, $exact, $path . '-Exact/?extra=1'), 'Exact matching respects the source case, slash and query constraints.');
    $assert($match->invoke(null, $ignore, $path . '-ignore?extra=1')['target_url'] === $path . '-destination?keep=1' && !$match->invoke(null, $ignore, $path . '-ignore//') && $match->invoke(null, $ignore, $path . '-%69gnore/'), 'Redirection ignores case, one trailing slash and query when configured and decodes the request path.');
    $query_rule = $read_rule($path . '-Needs-Review');
    $assert($match->invoke(null, $query_rule, $path . '-Needs-Review?role=member')
        && !$match->invoke(null, $query_rule, $path . '-Needs-Review?role=visitor'), 'File import preserves an exact source query.');
    $rank_rule = $read_rule($path . '-rank');
    $assert($match->invoke(null, $rank_rule, $path . '-RANK//?keep=2&q=a+b')['target_url'] === $path . '-destination?keep=1&keep=2&q=a%20b', 'Rank Math preserves query ordering, repeated keys and URL decoding.');
    $assert($read_rule($path . '-legacy')['source_match'] === '', 'Legacy manual rules carry no imported conditions.');
    $assert($redirects->import_redirect_file(wp_json_encode($red_data))['imported'] === 0, 'An existing source blocks importing the same rule again.');
    $csv = $redirects->export_redirects();
    $redirects->delete_redirect((int) $exact['id']);
    $roundtrip = $redirects->import_redirect_file($csv);
    $assert($roundtrip['imported'] === 1 && $read_rule($path . '-Exact')['source_match'] === $exact['source_match'], 'A Praison CSV round trip preserves imported conditions exactly.');
} catch (Throwable $error) {
    $failure = $error->getMessage();
} finally {
    wp_set_current_user($original_user);
    foreach ($aioseo_terms as $aioseo_term_id) {
        wp_delete_term($aioseo_term_id, 'category');
    }
    if ($aioseo_table_created) {
        $wpdb->query("DROP TABLE `{$aioseo_table}`");
    }
    wp_delete_post($post, true);
    wp_delete_term($term_id, 'category');
    foreach ($saved_options as $option => $value) {
        if ($value === null) {
            delete_option($option);
        } else {
            update_option($option, $value);
        }
    }
    if (isset($redirects, $path)) {
        $owned_ids = $wpdb->get_col($wpdb->prepare(
            "SELECT id FROM {$wpdb->prefix}aiseo_redirects WHERE managed_object IN (%s, %s)",
            'post-' . $post,
            'term-' . $term_id
        ));
        foreach ($owned_ids as $id) {
            $redirects->delete_redirect((int) $id);
        }
        foreach (array('-Exact', '-Ignore', '-rank', '-yoast', '-seo', '-legacy', '-unknown', '-Missing-Group', '-Disabled-Group') as $suffix) {
            $id = $wpdb->get_var($wpdb->prepare("SELECT id FROM {$wpdb->prefix}aiseo_redirects WHERE source_url = %s", $path . $suffix));
            if ($id) {
                $redirects->delete_redirect((int) $id);
            }
        }
    }
}
if ($failure) {
    WP_CLI::error($failure);
}
WP_CLI::success(sprintf('%d migration fidelity checks passed.', $checks));

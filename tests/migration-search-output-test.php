<?php
/** Run via wp eval-file with an administrator on a disposable WordPress site. */
if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI || !current_user_can('manage_options')) {
    exit;
}

$checks = 0;
$assert = static function ($passed, $label) use (&$checks) {
    if (!$passed) {
        throw new RuntimeException($label);
    }
    ++$checks;
};
$call = static function ($object, $method, $args = array()) {
    $reflection = new ReflectionMethod($object, $method);
    $reflection->setAccessible(true);
    return $reflection->invokeArgs($object, $args);
};
$capture = static function ($callback) {
    ob_start();
    try {
        $callback();
        return ob_get_contents();
    } finally {
        ob_end_clean();
    }
};
$schema = new AISEO_Schema();
$graph = static function () use ($capture, $schema) {
    $html = $capture(array($schema, 'print_archive_schema'));
    preg_match('~<script[^>]*>(.*?)</script>~s', $html, $matches);
    return json_decode($matches[1] ?? '', true)['@graph'] ?? array();
};
$query = $GLOBALS['wp_query'];
$global_post = $GLOBALS['post'] ?? null;
$request = $_SERVER['REQUEST_URI'] ?? null;
$seed = strtolower(wp_generate_password(8, false));
$author_id = wp_insert_user(array(
    'user_login' => 'seo-audit-' . $seed, 'user_pass' => wp_generate_password(),
    'display_name' => 'Example Writer',
));
$assert(is_int($author_id), 'Create isolated author');
$published = array();
$terms = array();
$redirect_ids = array();
$hooks = array();
$filters = array();
$direct_options = array();
$add_filter = static function ($name, $callback, $args = 1) use (&$filters) {
    $filters[$name] = $callback;
    add_filter($name, $callback, 10, $args);
};
$set_option = static function ($name, $value) use (&$hooks) {
    $hooks[$name] = static function () use ($value) {
        return $value;
    };
    add_filter('pre_option_' . $name, $hooks[$name]);
};
$make_post = static function ($extra) use (&$published, $assert, $author_id, $seed) {
    $id = wp_insert_post(array_merge(array(
        'post_status' => 'publish', 'post_type' => 'post',
        'post_title' => 'Sample article ' . $seed, 'post_author' => $author_id,
        'post_content' => 'Sample post content for migration SEO validation.',
    ), $extra), true);
    $assert(is_int($id), 'Create isolated post');
    $published[] = $id;
    return get_post($id);
};

try {
    $set_option('aiseo_enable_indexnow', '0');
    $set_option('aiseo_enable_schema', '1');
    $set_option('aiseo_sitemap_post_types', array('post'));
    $set_option('show_on_front', 'page');
    $set_option('siteurl', home_url('/wordpress-core'));
    $post = $make_post(array(
        'post_title' => 'Dave’s notes & answers',
        'meta_input' => array('_aiseo_focus_keyword' => 'editor-only focus phrase'),
    ));
    $blog = $make_post(array('post_type' => 'page', 'post_title' => 'Company Notes'));
    $set_option('page_for_posts', $blog->ID);
    $GLOBALS['post'] = $post;
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_singular = true;
    $GLOBALS['wp_query']->is_single = true;
    $GLOBALS['wp_query']->queried_object = $post;
    $GLOBALS['wp_query']->queried_object_id = $post->ID;
    $custom_title = static function () {
        return 'Q&A: Dave\'s "Guide"';
    };
    $separator_calls = 0;
    $track_separator = static function ($separator) use (&$separator_calls) {
        ++$separator_calls;
        return $separator;
    };
    add_filter('aiseo_title', $custom_title);
    add_filter('document_title_separator', $track_separator);
    try {
        $expected = 'Q&amp;A: Dave&#039;s &quot;Guide&quot;';
        $assert(wp_get_document_title() === $expected, 'A generated title escapes apostrophes, quotes and ampersands once');
        if (version_compare(get_bloginfo('version'), '5.8', '>=')) {
            $assert($separator_calls === 1, 'WordPress assembles the generated title separator once');
        }
        update_post_meta($post->ID, '_aiseo_meta_title', 'Saved & title');
        $assert(wp_get_document_title() === $expected, 'A saved title escapes apostrophes, quotes and ampersands once');
        delete_post_meta($post->ID, '_aiseo_meta_title');
    } finally {
        remove_filter('aiseo_title', $custom_title);
        remove_filter('document_title_separator', $track_separator);
    }
    $head = $capture(static function () {
        (new AISEO_Meta())->inject_meta_tags();
        (new AISEO_Social())->inject_social_tags();
    });
    $assert(substr_count($head, 'property="article:published_time"') === 1, 'Each article has one Open Graph publication timestamp');
    $assert(substr_count($head, 'property="article:modified_time"') === 1, 'Each article has one Open Graph modification timestamp');
    $assert(strpos($head, 'news_keywords') === false, 'Focus keywords stay out of obsolete public metadata');
    $crumb = $call($schema, 'generate_breadcrumb_schema', array($post));
    $assert($crumb['itemListElement'][0]['item'] === home_url('/'), 'Breadcrumb root follows public Home URL');
    wp_update_post(array('ID' => $post->ID, 'post_content' => '<a href="' . home_url('/article/') . '">Internal</a>'
        . '<a href="https://example.invalid/?next=' . home_url('/') . '">Offsite</a>'
        . '<a href="//example.invalid/article/">Offsite protocol-relative</a>'));
    $post = get_post($post->ID);
    $links = (new AISEO_Internal_Linking())->analyze_distribution($post->ID);
    $assert($links['total_internal_links'] === 1, 'Link distribution uses the home origin and excludes external URLs');

    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_author = true;
    $GLOBALS['wp_query']->queried_object = get_userdata($author_id);
    $GLOBALS['wp_query']->posts = array($post);
    $linked_url = static function () use ($post) {
        return esc_url(home_url('/?p=' . $post->ID . '&view=compact'));
    };
    add_filter('post_link', $linked_url);
    $nodes = $graph();
    remove_filter('post_link', $linked_url);
    $assert($nodes[0]['@type'] === 'ProfilePage' && $nodes[0]['mainEntity']['@type'] === 'Person'
        && $nodes[0]['mainEntity']['name'] === 'Example Writer', 'ProfilePage describes its author');
    $assert($nodes[0]['isPartOf'] === array('@id' => home_url('/') . '#website'), 'Archive refers to the single shared website node');
    $assert($nodes[2]['itemListElement'][0]['url'] === home_url('/?p=' . $post->ID . '&view=compact'), 'JSON-LD item URLs keep a raw query separator');
    $title_entities = static function () {
        return 'Dave&#8217;s notes &#038; answers';
    };
    add_filter('the_title', $title_entities, 99);
    try {
        $assert($graph()[2]['itemListElement'][0]['name'] === 'Dave’s notes & answers', 'JSON-LD item names decode HTML entities');
    } finally {
        remove_filter('the_title', $title_entities, 99);
    }

    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_home = true;
    $nodes = $graph();
    $assert($nodes[0]['@type'] === 'CollectionPage' && $nodes[0]['url'] === get_permalink($blog), 'A configured posts page has collection schema');
    $GLOBALS['wp_query']->is_home = false;
    $GLOBALS['wp_query']->is_date = true;
    $GLOBALS['wp_query']->is_year = true;
    $GLOBALS['wp_query']->set('year', 2026);
    $_SERVER['REQUEST_URI'] = '/2026/';
    $nodes = $graph();
    $assert($nodes[0]['@type'] === 'CollectionPage', 'A date archive has collection schema');
    $GLOBALS['wp_query']->is_404 = true;
    $assert($graph() === array(), 'Missing dates do not publish schema');

    $type = 'catalogqa';
    register_post_type($type, array('public' => true, 'label' => 'Catalog', 'has_archive' => true));
    $set_option('aiseo_archive_' . $type, array('meta_title' => 'Catalog & Stories', 'robots_index' => 'noindex', 'robots_follow' => 'nofollow'));
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_post_type_archive = true;
    $GLOBALS['wp_query']->queried_object = get_post_type_object($type);
    $title_parts = (new AISEO_Title_Templates())->filter_title_parts(array('title' => 'Core'));
    $assert($title_parts['title'] === 'Catalog &amp; Stories', 'Custom archive title is used and escaped');
    $directives = (new AISEO_Robots())->filter_wp_robots(array('index' => true, 'follow' => true));
    $assert(isset($directives['noindex'], $directives['nofollow']) && !isset($directives['index'], $directives['follow']), 'CPT archive uses saved noindex and nofollow');

    $parent = wp_insert_term('Parent sitemap ' . $seed, 'category');
    $assert(is_array($parent), 'Create parent term');
    $terms[] = $parent['term_id'];
    $child = wp_insert_term('Child sitemap ' . $seed, 'category', array('parent' => $parent['term_id']));
    $assert(is_array($child), 'Create child term');
    $terms[] = $child['term_id'];
    wp_set_post_terms($post->ID, array($child['term_id']), 'category');
    $later_noindex = $make_post(array('meta_input' => array('_aiseo_noindex' => '1')));
    wp_set_post_terms($later_noindex->ID, array($child['term_id']), 'category');
    global $wpdb;
    $wpdb->update($wpdb->posts, array('post_modified_gmt' => '2020-01-01 00:00:00'), array('ID' => $post->ID));
    clean_post_cache($post->ID);
    $sitemap = new AISEO_Sitemap();
    $old_cache = 'aiseo_sitemap_cache_v6_' . md5(home_url('/') . get_locale()) . '_index_1';
    $current_cache = $call($sitemap, 'cache_key', array('index', 1));
    try {
        set_transient($old_cache, array(
            'generation' => get_option('aiseo_sitemap_generation', 'v2'),
            'xml' => '<?xml-stylesheet type="text/xsl" href="sitemap.xsl"?>',
        ), MINUTE_IN_SECONDS);
        $xml = $capture(static function () use ($call, $sitemap) {
            $call($sitemap, 'output_sitemap_index');
        });
        $assert(strpos($xml, 'sitemap.css') !== false && strpos($xml, 'sitemap.xsl') === false, 'The sitemap bypasses a cached index that still references the retired XSL');
    } finally {
        delete_transient($old_cache);
        delete_transient($current_cache);
    }
    $aggregate_queries = 0;
    $track_query = static function ($sql) use (&$aggregate_queries) {
        if (strpos($sql, 'AS object_id, MAX(') !== false) {
            ++$aggregate_queries;
        }
        return $sql;
    };
    add_filter('query', $track_query);
    $map = $call($sitemap, 'taxonomy_last_modified', array('category', array(get_term($parent['term_id']), get_term($child['term_id']))));
    remove_filter('query', $track_query);
    $modified = get_post_modified_time('c', true, get_post($post->ID));
    $assert(is_array($map) && $map[$parent['term_id']] === $modified && $map[$child['term_id']] === $modified, 'A term and its parent share the latest eligible descendant date');
    $assert($aggregate_queries === 1, 'One grouped query covers both terms');
    $map = $call($sitemap, 'author_last_modified', array(array((object) array('ID' => $author_id))));
    $assert(is_array($map) && $map[$author_id] === $modified, 'Author query returns the latest eligible date');

    foreach (array('post-sitemap2.xml' => 'posts-post-2', 'catalogqa-sitemap3.xml' => 'posts-catalogqa-3',
        'category-sitemap2.xml' => 'taxonomies-category-2', 'author-sitemap2.xml' => 'users-2') as $suffix => $expected) {
        $_SERVER['REQUEST_URI'] = wp_parse_url(home_url('/' . $suffix), PHP_URL_PATH);
        $assert($call($sitemap, 'sitemap_var_from_request') === $expected, 'Legacy paginated sitemap resolves for ' . $suffix);
    }

    $catalog = $make_post(array('post_type' => $type, 'post_title' => 'Notebook', 'post_excerpt' => 'A pocket notebook.'));
    register_taxonomy('catalogsubject', array($type), array('public' => true, 'label' => 'Catalog Subjects'));
    $subject = wp_insert_term('Stationery ' . $seed, 'catalogsubject', array('description' => 'Made for writing.'));
    $assert(is_array($subject), 'Create custom taxonomy term');
    $terms[] = array($subject['term_id'], 'catalogsubject');
    wp_set_post_terms($catalog->ID, array($subject['term_id']), 'catalogsubject');
    foreach (array(AISEO_Title_Templates::OPTION_KEY, AISEO_Robots::OPTION_KEY) as $option) {
        $direct_options[$option] = get_option($option, null);
    }
    $templates = new AISEO_Title_Templates();
    $templates->update_templates(array('post_title' => 'From our blog: %title%', 'post_type_catalogqa_title' => ''), false);
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_singular = true;
    $GLOBALS['wp_query']->queried_object = $catalog;
    $default_title = array('title' => 'Notebook', 'site' => 'Catalog');
    $assert($templates->filter_title_parts($default_title) === $default_title, 'The Posts title format leaves unconfigured custom types at their existing WordPress title');
    $assert(AISEO_Title_Templates::sanitize_template('<b>%date%</b> %sep% %sitename%') === '%date% %sep% %sitename%', 'Template sanitation preserves the date variable');
    $assert($templates->update_templates(array(
        'post_type_catalogqa_title' => 'Our %title%',
        'post_type_catalogqa_description' => '%excerpt% Catalog',
        'archive_catalogqa_title' => 'Read our %archive_type%',
        'taxonomy_catalogsubject_title' => 'Browse %term%',
        'taxonomy_catalogsubject_description' => '%term_description% Visit us.',
        'post_type_unregistered_title' => 'Do not save',
    ), false), 'Save formats for registered public scopes');
    $assert($templates->format_post_title($catalog) === 'Our Notebook'
        && $templates->format_post_description($catalog) === 'A pocket notebook. Catalog'
        && !isset($templates->get_templates()['post_type_unregistered_title']), 'Apply custom type formats and reject unknown scopes');
    $assert($templates->filter_title_parts($default_title) === array('title' => 'Our Notebook'), 'A saved custom type format changes its document title');
    $GLOBALS['wp_query'] = new WP_Query();
    $GLOBALS['wp_query']->is_tax = true;
    $term = get_term($subject['term_id']);
    $GLOBALS['wp_query']->queried_object = $term;
    $GLOBALS['wp_query']->posts = array($catalog);
    $parts = $templates->filter_title_parts(array('title' => 'Core'));
    $assert($parts['title'] === 'Browse ' . $term->name
        && $templates->format_term_description($term) === 'Made for writing. Visit us.', 'Apply custom taxonomy title and description formats');

    $robots = new AISEO_Robots();
    $assert($robots->update_settings(array(
        'noindex_post_types' => array($type, 'unregistered', array('invalid')),
        'noindex_taxonomies' => array('catalogsubject'),
    )), 'Save validated per-scope robots controls');
    $assert(!empty($robots->filter_wp_robots(array())['noindex'])
        && !in_array('catalogsubject', $sitemap->get_enabled_taxonomies(), true), 'Global taxonomy indexing preference applies to robots and XML');
    $assert(AISEO_Meta::post_is_noindex($catalog->ID) && !AISEO_Agent_Discovery::is_post_publicly_exposable($catalog), 'Type indexing preference applies to singular and public agent visibility');
    $assert($robots->get_settings()['noindex_post_types'] === array($type), 'Invalid and unknown scope selections are ignored');

    $add_filter('aiseo_title', static function () {
        return 'Editorial & archive';
    });
    $add_filter('aiseo_metadesc', static function () {
        return 'Archive summary';
    });
    $add_filter('aiseo_canonical', static function () {
        return home_url('/custom-canonical/');
    });
    $add_filter('aiseo_robots', static function () {
        return 'noindex, index, nofollow, max-snippet:45';
    });
    $add_filter('aiseo_opengraph_title', static function () {
        return 'Custom social headline';
    });
    $add_filter('aiseo_twitter_description', static function () {
        return 'Custom short share copy';
    });
    $add_filter('aiseo_schema_graph', static function ($nodes, $context) {
        $nodes[0]['alternateName'] = $context instanceof WP_Term ? $context->name : '';
        return $nodes;
    }, 2);
    $tax = new AISEO_Taxonomy_SEO();
    $head = $capture(static function () use ($tax) {
        $tax->output_taxonomy_meta();
        (new AISEO_Social())->inject_social_tags();
    });
    $assert(wp_get_document_title() === 'Editorial &amp; archive', 'The title filter runs for non-singular routes');
    $assert(strpos($head, 'Archive summary') !== false && strpos($head, home_url('/custom-canonical/')) !== false, 'Description and canonical filters appear in public metadata');
    $assert(strpos($head, 'Custom social headline') !== false && strpos($head, 'Custom short share copy') !== false, 'Social filters apply to archive markup');
    $filtered_robots = $robots->filter_public_robots(array());
    $assert(isset($filtered_robots['noindex'], $filtered_robots['nofollow']) && !isset($filtered_robots['index']) && $filtered_robots['max-snippet'] === '45', 'Legacy robots string becomes normalized directives');
    $assert($graph()[0]['alternateName'] === $term->name, 'Schema filters receive the queried object');
    remove_filter('aiseo_schema_graph', $filters['aiseo_schema_graph']);
    $GLOBALS['wp_query'] = new WP_Query();
    $add_filter('aiseo_schema_graph', static function ($nodes) {
        return $nodes ?: array(array('@type' => 'WebPage', 'name' => 'Custom public route'));
    });
    $assert($graph()[0]['name'] === 'Custom public route', 'A graph filter can supply virtual route schema');

    $add_filter('aiseo_sitemap_exclude_post_ids', static function () use ($post) {
        return array($post->ID);
    });
    $add_filter('aiseo_sitemap_post_type_urls', static function ($urls, $post_type, $page) {
        return $post_type === 'post' && $page === 1 ? array_merge($urls, array(home_url('/custom-public/'), 'https://example.invalid/outside')) : $urls;
    }, 3);
    $add_filter('aiseo_sitemap_index_links', static function ($links) {
        $links[] = array('loc' => home_url('/extra-sitemap.xml'));
        return $links;
    });
    $xml = $sitemap->generate_sitemap('post');
    $assert(strpos($xml, home_url('/custom-public/')) !== false && strpos($xml, get_permalink($post)) === false
        && strpos($xml, 'example.invalid') === false, 'Sitemap hooks exclude post IDs and accept local custom URLs');
    $assert(strpos($call($sitemap, 'generate_sitemap_index'), home_url('/extra-sitemap.xml')) !== false, 'Sitemap index hook accepts a same-site map');

    $redirects = new AISEO_Redirects();
    $path = '/' . $seed . '/தமிழ்+test@blog';
    $target = '/' . $seed . '/new';
    $result = $redirects->import_redirect_file("Origin,Target,Type,Format\n$path,$target,301,plain\n");
    $assert($result['imported'] === 1, 'Import native UTF-8 redirect with valid URL punctuation ' . implode(', ', $result['errors']));
    $encoded = '/' . $seed . '/' . rawurlencode('தமிழ்') . '+test@blog';
    $stored = $call($redirects, 'find_exact_redirect', array($encoded));
    $assert(is_array($stored), 'Unicode redirect keeps canonical encoded index key');
    $redirect_ids[] = (int) $stored['id'];
    $lower_escape = preg_replace_callback('/%[A-F0-9]{2}/', static function ($match) {
        return strtolower($match[0]);
    }, $encoded);
    $assert(is_array($call($redirects, 'match_imported_request', array($stored, $path)))
        && is_array($call($redirects, 'match_imported_request', array($stored, $lower_escape))), 'The same rule matches raw and percent-encoded requests');
    $assert($call($redirects, 'match_imported_request', array($stored, $encoded . '?page=1')) === null, 'Unicode import preserves the exact query match mode');
} finally {
    foreach ($hooks as $name => $filter) {
        remove_filter('pre_option_' . $name, $filter);
    }
    remove_filter('post_link', $linked_url ?? '__return_false');
    remove_filter('query', $track_query ?? '__return_false');
    foreach ($redirect_ids as $id) {
        $redirects->delete_redirect($id);
    }
    foreach ($published as $id) {
        wp_delete_post($id, true);
    }
    foreach (array_reverse($terms) as $entry) {
        $term = is_array($entry) ? $entry : array($entry, 'category');
        wp_delete_term($term[0], $term[1]);
    }
    foreach ($filters as $name => $callback) {
        remove_filter($name, $callback);
    }
    foreach ($direct_options as $name => $value) {
        if ($value === null) {
            delete_option($name);
        } else {
            update_option($name, $value);
        }
    }
    if (taxonomy_exists('catalogsubject')) {
        unregister_taxonomy('catalogsubject');
    }
    if (post_type_exists('catalogqa')) {
        unregister_post_type('catalogqa');
    }
    require_once ABSPATH . 'wp-admin/includes/user.php';
    wp_delete_user($author_id);
    $GLOBALS['wp_query'] = $query;
    $GLOBALS['post'] = $global_post;
    if ($request === null) {
        unset($_SERVER['REQUEST_URI']);
    } else {
        $_SERVER['REQUEST_URI'] = $request;
    }
}
WP_CLI::success($checks . ' migration search output checks passed.');

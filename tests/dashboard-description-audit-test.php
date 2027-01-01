<?php
/**
 * Run on a disposable WordPress site as an administrator.
 *
 * wp --user=reviewer eval-file tests/dashboard-description-audit-test.php
 */

if (!defined('ABSPATH') || !defined('WP_CLI') || !WP_CLI) {
    exit;
}

if (!current_user_can('manage_options')) {
    WP_CLI::error('Run the audit test as an administrator on a disposable site.');
}

$checks = 0;
$expect = static function ($condition, $message) use (&$checks) {
    if (!$condition) {
        throw new RuntimeException($message);
    }
    ++$checks;
    WP_CLI::log('PASS ' . $message);
};

$admin = get_current_user_id();
$author = 0;
$posts = array();
$redirect = 0;
$requests = 0;
$original_audit = get_transient('aiseo_dashboard_audit');
$options = array();
foreach (array('blog_public', 'show_on_front', 'page_for_posts', 'page_on_front', AISEO_Migration_Standby::OPTION,
    AISEO_Title_Templates::OPTION_KEY, 'permalink_structure', 'rewrite_rules', 'aiseo_enable_indexnow', 'aiseo_sitemap_post_types',
    'aiseo_sitemap_generation') as $option) {
    $options[$option] = get_option($option, null);
}

$add_post = static function ($title, $description = '', $overrides = array()) use (&$posts, $admin) {
    $id = wp_insert_post(array_merge(array(
        'post_type' => 'post',
        'post_author' => $admin,
        'post_status' => 'publish',
        'post_title' => $title,
    ), $overrides), true);
    if (is_wp_error($id)) {
        throw new RuntimeException($id->get_error_message());
    }
    $posts[] = $id;
    if ($description !== '') {
        update_post_meta($id, '_aiseo_meta_description', $description);
    }
    return $id;
};

try {
    update_option('aiseo_enable_indexnow', '0');
    update_option('blog_public', '1');
    update_option(AISEO_Migration_Standby::OPTION, '0');
    update_option('aiseo_sitemap_post_types', array('page'));
    (new AISEO_Title_Templates())->update_templates(array('post_description' => '%excerpt%'));
    $author = wp_insert_user(array('user_login' => 'audit-' . wp_generate_uuid4(), 'user_pass' => wp_generate_password(), 'role' => 'author'));
    if (is_wp_error($author)) {
        throw new RuntimeException($author->get_error_message());
    }

    $tag = 'Audit-' . wp_generate_uuid4();
    $shared = $tag . ' map &amp; compass check';
    $manual = $add_post('Saved audit description', $tag . ' map &amp; compass&nbsp; check');
    $generated = $add_post('Generated audit description', '', array('post_excerpt' => $shared, 'post_author' => $author));
    $filtered = $add_post('Filtered audit description', 'Replacement value');
    $desc_filter = static function ($description, $context) use ($filtered, $shared) {
        return $context instanceof WP_Post && (int) $context->ID === $filtered ? $shared : $description;
    };
    add_filter('aiseo_metadesc', $desc_filter, 10, 2);

    $blank = $add_post('Empty audit description');
    $noindex = $add_post('Noindex audit description', $shared);
    update_post_meta($noindex, '_aiseo_robots_index', 'noindex');
    $alias = $add_post('Local canonical alias audit description', $shared);
    update_post_meta($alias, '_aiseo_canonical_url', get_permalink($manual));
    $external = $add_post('External canonical audit description', $shared);
    update_post_meta($external, '_aiseo_canonical_url', 'https://example.org/replacement/');
    $gone = $add_post('Removed audit description', $shared);
    update_post_meta($gone, '_aiseo_redirect_type', '410');
    $permanent = $add_post('Managed redirect audit description', $shared);
    $redirects = new AISEO_Redirects();
    $redirect = $redirects->create_redirect(get_permalink($permanent), get_permalink($manual), '301');
    if (is_wp_error($redirect)) {
        throw new RuntimeException($redirect->get_error_message());
    }
    $add_post('Protected audit description', $shared, array('post_password' => 'fixture'));
    $add_post('Draft audit description', $shared, array('post_status' => 'draft'));
    $add_post('Near match audit description', $shared . '.');

    $front = $add_post('Static front page audit description', $shared, array('post_type' => 'page'));
    $posts_page = $add_post('Blog archive audit description', $shared, array('post_type' => 'page'));
    update_option('show_on_front', 'page');
    update_option('page_on_front', $front);
    update_option('page_for_posts', $posts_page);

    $collision_text = $tag . ' same URL';
    $left = $add_post('First shared URL', $collision_text);
    $right = $add_post('Second shared URL', $collision_text);
    $shared_link = static function ($url, $post) use ($left, $right) {
        return in_array((int) $post->ID, array($left, $right), true) ? home_url('/audit-shared-url/') : $url;
    };
    add_filter('post_link', $shared_link, 10, 2);

    $prefix = $tag . str_repeat(' description', 20);
    $add_post('First long audit description', $prefix . ' A');
    $add_post('Second long audit description', $prefix . ' B');

    $observe_http = static function () use (&$requests) {
        ++$requests;
        return new WP_Error('aiseo_fixture_network', 'Network requests are disabled during the audit test.');
    };
    add_filter('pre_http_request', $observe_http);
    set_transient('aiseo_dashboard_audit', array('checked' => -1, 'duplicates' => array(), 'missing_description' => array(),
        'missing_keyword' => array()), MINUTE_IN_SECONDS);
    ob_start();
    require_once AISEO_PLUGIN_DIR . 'admin/views/dashboard.php';
    $dashboard = ob_get_clean();
    $audit = aiseo_collect_dashboard_audit(array('post', 'page'));
    $groups = $audit['duplicate_descriptions'];
    $match = array_values(array_filter($groups, static function ($group) use ($tag) {
        return strpos($group['description'], $tag) === 0;
    }));
    $ids = $match[0]['ids'] ?? array();
    sort($ids);
    $expected = array($manual, $generated, $filtered, $front);
    sort($expected);
    $expect(count($match) === 1 && $ids === $expected && $match[0]['description'] === $tag . ' map & compass check',
        'Saved, generated and filtered descriptions with equivalent text group distinct singular URL owners.');
    $expect(isset($audit['checked']) && $audit['checked'] > 0 && $audit['limit'] === 200
        && in_array($blank, $audit['missing_description'], true) && !in_array($generated, $audit['missing_description'], true),
        'An old cache is rebuilt within the 200-item limit. Empty and generated descriptions retain their existing classification.');
    $expect($audit === aiseo_collect_dashboard_audit(array('post', 'page')), 'A repeat audit reuses the current cached result.');
    $expect($requests === 0, 'The dashboard description scan and render make no HTTP requests.');

    $section = static function ($html) use ($tag) {
        preg_match_all('~<details class="aiseo-audit-description-group">.*?</details>~s', $html, $groups);
        foreach ($groups[0] as $group) {
            if (strpos($group, $tag . ' map &amp; compass check') !== false) {
                return html_entity_decode($group, ENT_QUOTES, 'UTF-8');
            }
        }
        return '';
    };
    $group_html = $section($dashboard);
    $expect(strpos($group_html, '4 pages') !== false && strpos($group_html, "post=$manual&action=edit&aiseo_panel=seo") !== false,
        'The administrator sees a disclosure with a count and a link directly to the SEO controls.');
    wp_set_current_user($author);
    ob_start();
    aiseo_render_dashboard_view();
    $restricted_html = $section(ob_get_clean());
    $expect(get_transient('aiseo_dashboard_audit')['scope']['viewer'] === $author,
        'An audit with metadata callbacks is cached for the current editor.');
    $expect(strpos($restricted_html, 'Saved audit description') !== false && strpos($restricted_html, "post=$manual&action=edit") === false
        && strpos($restricted_html, "post=$generated&action=edit&aiseo_panel=seo") !== false,
        'Authors can open their own SEO controls and see other matching page titles without edit links.');
    wp_set_current_user($admin);

    $other_scope = aiseo_collect_dashboard_audit(array('page'));
    $expect($other_scope['scope']['post_types'] === array('page') && !$other_scope['duplicate_descriptions'],
        'A different post type scope does not reuse the previous result.');
    update_option('blog_public', '0');
    $private = aiseo_collect_dashboard_audit(array('post', 'page'));
    $expect(!$private['scope']['compare_descriptions'] && !$private['duplicate_descriptions'],
        'A site that discourages indexing skips the duplicate description comparison immediately.');
    update_option('blog_public', '1');
    $source = static function () {
        return array('wordpress-seo/wp-seo.php');
    };
    add_filter('pre_option_active_plugins', $source);
    update_option(AISEO_Migration_Standby::OPTION, '1');
    try {
        $standby = aiseo_collect_dashboard_audit(array('post', 'page'));
        $expect(!$standby['scope']['compare_descriptions'] && !$standby['duplicate_descriptions'],
            'A site in migration standby skips the comparison while the source plugin owns metadata.');
    } finally {
        remove_filter('pre_option_active_plugins', $source);
        update_option(AISEO_Migration_Standby::OPTION, '0');
    }

    global $wp_rewrite;
    $wp_rewrite->set_permalink_structure('');
    $plain = aiseo_collect_dashboard_audit(array('post'));
    $plain_ids = array();
    foreach ($plain['duplicate_descriptions'] as $group) {
        if ($group['description'] === $match[0]['description']) {
            $plain_ids = $group['ids'];
        }
    }
    $expect(in_array($manual, $plain_ids, true) && in_array($generated, $plain_ids, true) && in_array($filtered, $plain_ids, true),
        'Plain permalink URLs still distinguish the individual query-string post IDs.');

    update_post_meta($generated, '_aiseo_meta_description', $tag . ' make this description unique');
    $after_edit = aiseo_collect_dashboard_audit(array('post'));
    $remaining_ids = array();
    foreach ($after_edit['duplicate_descriptions'] as $group) {
        if ($group['description'] === $match[0]['description']) {
            $remaining_ids = $group['ids'];
            break;
        }
    }
    $expect(in_array($manual, $remaining_ids, true) && !in_array($generated, $remaining_ids, true),
        'Editing a description clears the cached duplicate association.');
} finally {
    wp_set_current_user($admin);
    if (isset($observe_http)) {
        remove_filter('pre_http_request', $observe_http);
    }
    if (isset($desc_filter)) {
        remove_filter('aiseo_metadesc', $desc_filter, 10);
    }
    if (isset($shared_link)) {
        remove_filter('post_link', $shared_link, 10);
    }
    if ($redirect && !is_wp_error($redirect)) {
        $redirects->delete_redirect($redirect);
    }
    foreach ($posts as $id) {
        wp_delete_post($id, true);
    }
    if ($author && !is_wp_error($author)) {
        require_once ABSPATH . 'wp-admin/includes/user.php';
        wp_delete_user($author);
    }
    foreach ($options as $key => $value) {
        if ($value === null) {
            delete_option($key);
        } else {
            update_option($key, $value);
        }
    }
    $GLOBALS['wp_rewrite']->init();
    if ($original_audit === false) {
        delete_transient('aiseo_dashboard_audit');
    } else {
        set_transient('aiseo_dashboard_audit', $original_audit, MINUTE_IN_SECONDS);
    }
}

WP_CLI::success("$checks dashboard description audit checks passed.");

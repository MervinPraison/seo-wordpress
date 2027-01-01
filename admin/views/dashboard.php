<?php
/**
 * Dashboard Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

// Exit if accessed directly
if (!defined('ABSPATH')) {
    exit;
}

/**
 * Inspect the same bounded set of recent content for each dashboard metadata check.
 *
 * @param string[] $post_types Public post types.
 * @return array Dashboard audit counts and groups.
 */
function aiseo_collect_dashboard_audit($post_types) {
    $limit = 200;
    $scope = array(
        'post_types' => $post_types ? $post_types : array('post'),
        'home' => home_url('/'),
        'locale' => get_locale(),
        'permalink_structure' => get_option('permalink_structure'),
        // Extension callbacks can vary their output by viewer.
        'viewer' => has_filter('aiseo_metadesc') || has_filter('aiseo_canonical') ? get_current_user_id() : 0,
        'route_generation' => get_option('aiseo_sitemap_generation', 'v2'),
        'posts_page' => get_option('show_on_front') === 'page' ? (int) get_option('page_for_posts') : 0,
        'compare_descriptions' => (bool) get_option('blog_public') && !AISEO_Migration_Standby::active(),
    );
    $cached = get_transient('aiseo_dashboard_audit');
    if (is_array($cached) && isset($cached['scope'], $cached['duplicate_descriptions']) && $cached['scope'] === $scope) {
        return $cached;
    }
    $posts = get_posts(array(
        'post_type' => $scope['post_types'],
        'post_status' => 'publish',
        'posts_per_page' => $limit,
        'orderby' => array('modified' => 'DESC', 'ID' => 'DESC'),
        'no_found_rows' => true,
        'has_password' => false,
        'update_post_term_cache' => false,
    ));
    $titles = array();
    $descriptions = array();
    $missing_description = array();
    $missing_keyword = array();
    $meta = new AISEO_Meta();
    foreach ($posts as $post) {
        $post_id = (int) $post->ID;
        $title = $meta->get_meta_title($post);
        $key = strtolower(trim(wp_strip_all_tags((string) $title)));
        if ($key !== '') {
            $titles[$key][] = $post_id;
        }
        $description = $meta->get_meta_description($post);
        if (!is_string($description) || $description === '') {
            $missing_description[] = $post_id;
        }
        if ($scope['compare_descriptions'] && $post_id !== $scope['posts_page'] && is_post_type_viewable($post->post_type)) {
            $public_description = AISEO_Meta::filter_public_description($description, $post);
            $decoded = html_entity_decode($public_description, ENT_QUOTES | ENT_HTML5, 'UTF-8');
            $normalized = trim(preg_replace('/[\p{Z}\s]+/u', ' ', $decoded) ?? '');
            if ($normalized !== '') {
                $descriptions[$normalized][] = $post;
            }
        }
        $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        if (!is_string($keyword) || $keyword === '') {
            $missing_keyword[] = $post_id;
        }
    }
    $duplicates = array();
    foreach ($titles as $title_key => $ids) {
        if (count($ids) > 1) {
            $duplicates[] = array(
                'title' => $title_key,
                'ids' => $ids,
            );
        }
    }
    $audit = array(
        'scope' => $scope,
        'limit' => $limit,
        'checked' => count($posts),
        'duplicates' => $duplicates,
        'duplicate_descriptions' => aiseo_dashboard_duplicate_descriptions($descriptions),
        'missing_description' => $missing_description,
        'missing_keyword' => $missing_keyword,
    );
    set_transient('aiseo_dashboard_audit', $audit, 5 * MINUTE_IN_SECONDS);
    return $audit;
}

/** Keep only duplicate groups with distinct public URL owners. */
function aiseo_dashboard_duplicate_descriptions($descriptions) {
    $candidates = array();
    foreach ($descriptions as $posts) {
        if (count($posts) > 1) {
            $candidates = array_merge($candidates, $posts);
        }
    }
    if (!$candidates) {
        return array();
    }

    $sitemap = new AISEO_Sitemap();
    $sitemap->prime_post_routes($candidates);
    $groups = array();
    foreach ($descriptions as $description => $posts) {
        if (count($posts) < 2) {
            continue;
        }
        $ids = array();
        foreach ($posts as $post) {
            if (AISEO_Meta::post_is_noindex($post->ID)) {
                continue;
            }
            $url = $sitemap->post_sitemap_url($post);
            if ($url !== '' && !isset($ids[$url])) {
                $ids[$url] = $post->ID;
            }
        }
        if (count($ids) > 1) {
            $description = (string) $description;
            $preview = mb_substr($description, 0, 120, 'UTF-8');
            $groups[] = array(
                'description' => $preview === $description ? $preview : rtrim($preview) . '…',
                'ids' => array_values($ids),
            );
        }
    }
    return $groups;
}

/**
 * Recommend up to three available actions using the existing dashboard data.
 */
function aiseo_dashboard_next_actions($site_is_public, $site_audit, $total, $wizard_done, $gsc_connected) {
    $actions = array();
    $can_manage = current_user_can('aiseo_manage_settings');
    $can_configure_wordpress = current_user_can('manage_options');
    if (!$site_is_public && $can_configure_wordpress) {
        $actions[] = array(
            'label' => __('Review search visibility', 'seo-wordpress'),
            'reason' => __('WordPress discourages indexing. Allow it when your site is ready to appear in search.', 'seo-wordpress'),
            'url' => admin_url('options-reading.php'),
        );
    }
    if ($can_manage && $site_is_public && $total) {
        foreach (AISEO_Link_Repairs::dashboard_issues() as $issue) {
            $actions[] = array(
                'post_id' => $issue['post_id'],
                'label' => __('Review a crawl issue', 'seo-wordpress'),
                'reason' => $issue['reason'] . ' · ' . $issue['url'],
                'url' => $issue['action_url'],
            );
        }
        if ($gsc_connected && $can_configure_wordpress) {
            foreach ((new AISEO_Search_Console())->dashboard_opportunities() as $item) {
                $actions[] = array(
                    'post_id' => $item['post_id'],
                    'label' => $item['action'],
                    'reason' => get_the_title($item['post_id']) . ' · ' . $item['reason'],
                    'url' => get_edit_post_link($item['post_id'], 'raw'),
                );
            }
        }
    }
    if (!$wizard_done && $can_manage) {
        $actions[] = array(
            'label' => __('Finish site setup', 'seo-wordpress'),
            'reason' => __('Review your site details and choose which SEO features to use.', 'seo-wordpress'),
            'url' => admin_url('admin.php?page=aiseo-setup'),
        );
    }
    if ($can_manage && $site_is_public) {
        $redirects = get_transient('aiseo_redirect_stats');
        $recent_hits = wp_date('Y-m-d H:i:s', time() - WEEK_IN_SECONDS);
        foreach (($redirects['top_404s'] ?? array()) as $item) {
            if (($item['hits'] ?? 0) >= 3 && ($item['last_hit'] ?? '') >= $recent_hits) {
                $actions[] = array(
                    'label' => __('Review repeated 404 errors', 'seo-wordpress'),
                    'reason' => __('A missing URL has been requested repeatedly. Check for a broken link or a page that moved.', 'seo-wordpress'),
                    'url' => admin_url('admin.php?page=aiseo&tab=monitoring#aiseo-mon-tab-404'),
                );
                break;
            }
        }
    }
    $duplicate_ids = array();
    foreach (array_slice($site_audit['duplicates'], 0, 5) as $group) {
        $duplicate_ids = array_merge($duplicate_ids, $group['ids']);
    }
    $meta_candidates = array(
        array(
            'ids' => $duplicate_ids,
            'label' => __('Review a duplicate SEO title', 'seo-wordpress'),
        ),
        array(
            'ids' => $site_audit['missing_description'],
            'label' => __('Customize a search description', 'seo-wordpress'),
        ),
    );
    $selected_post = 0;
    foreach ($meta_candidates as $candidate) {
        foreach (array_slice($candidate['ids'], 0, 10) as $post_id) {
            $post = get_post($post_id);
            if (!$post || $post->ID === $selected_post || $post->post_status !== 'publish' || $post->post_password !== ''
                || AISEO_Meta::post_is_noindex($post_id)) {
                continue;
            }
            $url = get_edit_post_link($post_id, 'raw');
            if ($url) {
                $actions[] = array(
                    'post_id' => $post_id,
                    'label' => $candidate['label'],
                    'reason' => get_the_title($post_id) ?: __('Untitled post', 'seo-wordpress'),
                    'url' => add_query_arg('aiseo_panel', 'seo', $url),
                );
                $selected_post = $post->ID;
                break;
            }
        }
    }
    if (!$total && current_user_can(get_post_type_object('post')->cap->create_posts)) {
        $actions[] = array(
            'label' => __('Write your first post', 'seo-wordpress'),
            'reason' => __('Open the SEO controls as you draft to preview its title and description.', 'seo-wordpress'),
            'url' => admin_url('post-new.php'),
        );
    }
    if ($can_manage && $can_configure_wordpress && $site_is_public && !$gsc_connected) {
        $actions[] = array(
            'label' => __('Connect Google Search Console', 'seo-wordpress'),
            'reason' => __('Use a verified property to measure clicks, impressions and search queries.', 'seo-wordpress'),
            'url' => admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-gsc'),
        );
    }
    $visible = array();
    foreach ($actions as $action) {
        $id = $action['post_id'] ?? 0;
        if ($id && $can_manage && current_user_can('edit_post', $id)) {
            $token = md5($action['label'] . $action['reason']);
            $states = get_post_meta($id, '_aiseo_next_action', true);
            $state = is_array($states) && isset($states[$token]) && is_array($states[$token]) ? $states[$token] : array();
            if (($state['until'] ?? 0) > time()) {
                continue;
            }
            $action['issue'] = $token;
            $action['owner'] = $state['owner'] ?? 0;
        }
        $visible[] = $action;
        if (count($visible) === 3) {
            break;
        }
    }
    return $visible;
}

function aiseo_render_dashboard_view() {

$api_key = AISEO_Helpers::get_api_key();
$model = get_option('aiseo_api_model', '');
if ($model === '' || $model === false) {
    $model = get_option('aiseo_model', 'gpt-4o-mini');
}

$recent_types = get_post_types(array('public' => true), 'names');
unset($recent_types['attachment']);
$recent_types = array_values($recent_types);

$counts = get_transient('aiseo_dashboard_counts');
if (!is_array($counts) || !isset($counts['total'], $counts['missing_title'])) {
    $target_types = $recent_types ? $recent_types : array('post');
    $total = 0;
    foreach ($target_types as $target_type) {
        $type_counts = wp_count_posts($target_type);
        if (is_object($type_counts) && isset($type_counts->publish)) {
            $total += (int) $type_counts->publish;
        }
    }
    global $wpdb;
    $placeholders = implode(', ', array_fill(0, count($target_types), '%s'));
    $query_params = array_merge(
        array('_aiseo_meta_title', '_aiseo_focus_keyword'),
        $target_types
    );
    // phpcs:disable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber -- Grouped KPI count cached in 5-minute transient below.
    $meta_rows = $wpdb->get_results(
        $wpdb->prepare(
            "SELECT pm.meta_key, COUNT(DISTINCT pm.post_id) AS cnt
            FROM {$wpdb->postmeta} pm
            INNER JOIN {$wpdb->posts} p ON p.ID = pm.post_id
            WHERE pm.meta_key IN (%s, %s)
              AND pm.meta_value <> ''
              AND p.post_status = 'publish'
              AND p.post_type IN ({$placeholders})
            GROUP BY pm.meta_key",
            $query_params
        )
    );
    // phpcs:enable WordPress.DB.DirectDatabaseQuery.DirectQuery, WordPress.DB.DirectDatabaseQuery.NoCaching, WordPress.DB.PreparedSQL.InterpolatedNotPrepared, WordPress.DB.PreparedSQLPlaceholders.UnfinishedPrepare, WordPress.DB.PreparedSQLPlaceholders.ReplacementsWrongNumber
    $with_title = 0;
    $with_keyword = 0;
    if (is_array($meta_rows)) {
        foreach ($meta_rows as $meta_row) {
            if ($meta_row->meta_key === '_aiseo_meta_title') {
                $with_title = (int) $meta_row->cnt;
            } elseif ($meta_row->meta_key === '_aiseo_focus_keyword') {
                $with_keyword = (int) $meta_row->cnt;
            }
        }
    }
    $counts = array(
        'total' => $total,
        'metadata' => $with_title,
        'analyzed' => $with_keyword,
        'missing_title' => max(0, $total - $with_title),
    );
    set_transient('aiseo_dashboard_counts', $counts, 5 * MINUTE_IN_SECONDS);
}

$recent_args = array(
    'post_type' => $recent_types,
    'posts_per_page' => 5,
    'orderby' => 'modified',
    'order' => 'DESC',
    'post_status' => current_user_can('edit_others_posts')
        ? array('publish', 'draft', 'pending', 'future', 'private')
        : array('publish', 'draft', 'pending'),
);
if (!current_user_can('edit_others_posts')) {
    $recent_args['author'] = get_current_user_id();
}
$recent_posts = get_posts($recent_args);

$badge_for_status = static function ($status) {
    if ($status === 'publish') {
        return 'success';
    }
    if ($status === 'trash') {
        return 'error';
    }
    if ($status === 'pending') {
        return 'warning';
    }
    return 'info';
};

$feature_on = static function ($option) {
    if ($option === 'aiseo_enable_llms') {
        return AISEO_Llms::enabled();
    }
    return !in_array(get_option($option, '1'), array(false, 0, '0', ''), true);
};

$site_is_public = (string) get_option('blog_public') !== '0';
$can_manage = current_user_can('aiseo_manage_settings');
$gsc = $can_manage && class_exists('AISEO_Search_Console') ? new AISEO_Search_Console() : null;
$gsc_connected = $gsc && $gsc->is_connected();
$setup_checks = array(
    array(
        'label' => __('Search engines allowed', 'seo-wordpress'),
        'pass' => $site_is_public,
    ),
    array(
        'label' => __('Schema markup', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_schema'),
    ),
    array(
        'label' => __('XML sitemap', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_sitemap'),
    ),
    array(
        'label' => __('llms.txt', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_llms'),
    ),
    array(
        'label' => __('IndexNow', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_indexnow'),
    ),
);
if ($can_manage) {
    $setup_checks[] = array(
        'label' => __('Search Console', 'seo-wordpress'),
        'pass' => $gsc_connected,
    );
}
$setup_pass = 0;
foreach ($setup_checks as $setup_check) {
    if (!empty($setup_check['pass'])) {
        $setup_pass++;
    }
}
$setup_score = (int) round(100 * $setup_pass / max(1, count($setup_checks)));
$site_audit = aiseo_collect_dashboard_audit($recent_types);
$duplicate_count = 0;
foreach ($site_audit['duplicates'] as $duplicate_group) {
    $duplicate_count += count($duplicate_group['ids']);
}
$duplicate_description_ids = array();
foreach ($site_audit['duplicate_descriptions'] as $group) {
    $duplicate_description_ids = array_merge($duplicate_description_ids, $group['ids']);
}
$duplicate_description_count = count($duplicate_description_ids);
$missing_description_count = count($site_audit['missing_description']);
$missing_keyword_count = count($site_audit['missing_keyword']);
$gsc_summary = null;
$gsc_error = '';
if ($gsc_connected) {
    $gsc_result = $gsc->summary(false);
    if (is_wp_error($gsc_result)) {
        $gsc_error = $gsc_result->get_error_message();
    } else {
        $gsc_summary = $gsc_result;
    }
}
$ai_ready = class_exists('AISEO_Admin') ? AISEO_Admin::ai_is_ready() : !empty($api_key);
$wp_connectors_ready = class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready();
$connectors_url = (class_exists('AISEO_WP_AI') && method_exists('AISEO_WP_AI', 'connectors_url')) ? AISEO_WP_AI::connectors_url() : '';
$wizard_done = class_exists('AISEO_Setup') ? (new AISEO_Setup())->is_complete() : true;
$next_actions = aiseo_dashboard_next_actions($site_is_public, $site_audit, $counts['total'], $wizard_done, $gsc_connected);
$score_tone = $setup_score >= 80 ? 'good' : ($setup_score >= 50 ? 'warn' : 'poor');
$stroke_dash = round(($setup_score / 100) * 213.6, 1);

$module_cards = array(
    array(
        'option' => 'aiseo_enable_schema',
        'title' => __('Schema Markup', 'seo-wordpress'),
        'desc' => __('Automatic JSON-LD for articles, pages, FAQs, and products.', 'seo-wordpress'),
        'icon' => 'dashicons-editor-code',
        'on' => $feature_on('aiseo_enable_schema'),
        'link_url' => $feature_on('aiseo_enable_schema') && !in_array(get_option('aiseo_enable_schema_aggregation', '0'), array(false, 0, '0', ''), true) ? home_url('/aiseo-schema.json') : admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-organisation'),
        'link_label' => __('Configure', 'seo-wordpress'),
    ),
    array(
        'option' => 'aiseo_enable_sitemap',
        'title' => __('XML Sitemaps', 'seo-wordpress'),
        'desc' => __('Auto-updated sitemaps for posts, pages, taxonomies, and media.', 'seo-wordpress'),
        'icon' => 'dashicons-networking',
        'on' => $feature_on('aiseo_enable_sitemap'),
        'link_url' => home_url('/sitemap_index.xml'),
        'link_label' => __('View sitemap', 'seo-wordpress'),
        'external' => true,
    ),
    array(
        'option' => 'aiseo_enable_llms',
        'title' => __('llms.txt Discovery', 'seo-wordpress'),
        'desc' => __('Publishes a clean /llms.txt index for AI assistants and crawlers.', 'seo-wordpress'),
        'icon' => 'dashicons-media-text',
        'on' => $feature_on('aiseo_enable_llms'),
        'link_url' => home_url('/llms.txt'),
        'link_label' => __('View llms.txt', 'seo-wordpress'),
        'external' => true,
    ),
    array(
        'option' => 'aiseo_enable_indexnow',
        'title' => __('IndexNow', 'seo-wordpress'),
        'desc' => __('Pings search engines immediately when you publish or update.', 'seo-wordpress'),
        'icon' => 'dashicons-megaphone',
        'on' => $feature_on('aiseo_enable_indexnow'),
        'link_url' => admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-features'),
        'link_label' => __('Settings', 'seo-wordpress'),
    ),
    array(
        'option' => 'aiseo_enable_social_tags',
        'title' => __('Social Meta Tags', 'seo-wordpress'),
        'desc' => __('Open Graph and X/Twitter cards for rich link sharing.', 'seo-wordpress'),
        'icon' => 'dashicons-share',
        'on' => $feature_on('aiseo_enable_social_tags'),
        'link_url' => admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-organisation'),
        'link_label' => __('Configure', 'seo-wordpress'),
    ),
);
?>

<div class="aiseo-dashboard">
    <?php if (!$site_is_public) : ?>
        <div class="aiseo-inline-callout aiseo-callout-error aiseo-mb-20">
            <div class="aiseo-callout-copy">
                <strong><?php esc_html_e('WordPress is discouraging search engine indexing', 'seo-wordpress'); ?></strong>
            </div>
        </div>
    <?php endif; ?>

    <section class="aiseo-card" id="aiseo-next-actions" aria-labelledby="aiseo-next-actions-title">
        <div class="aiseo-card-header">
            <h2 class="aiseo-card-title" id="aiseo-next-actions-title"><?php esc_html_e('Next actions', 'seo-wordpress'); ?></h2>
        </div>
        <?php if ($next_actions) : ?>
            <ol class="aiseo-next-actions">
                <?php foreach ($next_actions as $next_action) : ?>
                    <li>
                        <a href="<?php echo esc_url($next_action['url']); ?>"><?php echo esc_html($next_action['label']); ?></a>
                        <span class="aiseo-muted"><?php echo esc_html($next_action['reason']); ?></span>
                        <?php if (isset($next_action['issue'])) : ?>
                            <details><summary><?php esc_html_e('Assign or remind me later', 'seo-wordpress'); ?></summary>
                                <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                    <input type="hidden" name="action" value="aiseo_action_state">
                                    <input type="hidden" name="post_id" value="<?php echo esc_attr($next_action['post_id']); ?>">
                                    <input type="hidden" name="issue" value="<?php echo esc_attr($next_action['issue']); ?>">
                                    <?php echo '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('aiseo_task_' . $next_action['post_id'] . '_' . $next_action['issue'])) . '">'; ?>
                                    <label><?php esc_html_e('Owner', 'seo-wordpress'); ?>
                                    <?php wp_dropdown_users(array('name' => 'owner', 'id' => 'owner-' . $next_action['issue'], 'role__in' => array('administrator', 'editor', 'author'), 'selected' => $next_action['owner'], 'show_option_all' => __('Unassigned', 'seo-wordpress'))); ?>
                                    </label>
                                    <button class="button"><?php esc_html_e('Save', 'seo-wordpress'); ?></button>
                                    <button class="button" name="later" value="1"><?php esc_html_e('Hide for 7 days', 'seo-wordpress'); ?></button>
                                </form>
                            </details>
                        <?php endif; ?>
                    </li>
                <?php endforeach; ?>
            </ol>
        <?php else : ?>
            <p class="aiseo-muted"><?php esc_html_e('You’re caught up with the available checks. Use SEO Tools to review your content any time.', 'seo-wordpress'); ?></p>
            <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=seo-tools')); ?>"><?php esc_html_e('Open SEO Tools', 'seo-wordpress'); ?></a>
        <?php endif; ?>
    </section>

    <!-- Clean WordPress-Native Overview Banner -->
    <section class="aiseo-overview-card">
        <div class="aiseo-overview-main">
            <div class="aiseo-score-ring-lg is-<?php echo esc_attr($score_tone); ?>" aria-label="<?php echo esc_attr(sprintf(/* translators: %d: percentage of setup checks that are on */ __('Setup score %d percent', 'seo-wordpress'), $setup_score)); ?>">
                <svg viewBox="0 0 80 80" width="84" height="84" aria-hidden="true">
                    <circle cx="40" cy="40" r="34" fill="none" stroke="#e2e4e7" stroke-width="6"/>
                    <circle class="aiseo-ring-progress" cx="40" cy="40" r="34" fill="none" stroke-width="6" stroke-linecap="round" stroke-dasharray="<?php echo esc_attr((string) $stroke_dash); ?> 213.6" transform="rotate(-90 40 40)"/>
                </svg>
                <div class="aiseo-ring-center">
                    <strong class="aiseo-num"><?php echo esc_html((string) $setup_score); ?>%</strong>
                    <span><?php esc_html_e('Setup', 'seo-wordpress'); ?></span>
                </div>
            </div>

            <div class="aiseo-overview-copy">
                <h2><?php esc_html_e('Site SEO Overview', 'seo-wordpress'); ?></h2>
                <p class="aiseo-muted">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: passing checks, 2: total checks */
                        __('%1$d of %2$d readiness checks are enabled.', 'seo-wordpress'),
                        $setup_pass,
                        count($setup_checks)
                    ));
                    ?>
                </p>
                <ul class="aiseo-check-chips">
                    <?php foreach ($setup_checks as $setup_check) : ?>
                        <li class="<?php echo esc_attr(!empty($setup_check['pass']) ? 'is-pass' : 'is-pending'); ?>">
                            <span class="dashicons <?php echo esc_attr(!empty($setup_check['pass']) ? 'dashicons-yes-alt' : 'dashicons-marker'); ?>" aria-hidden="true"></span>
                            <span><?php echo esc_html($setup_check['label']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>

        <div class="aiseo-overview-kpis">
            <a class="aiseo-kpi-tile" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=seo-tools')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($counts['analyzed'])); ?></strong>
                <span><?php esc_html_e('Focus Keywords', 'seo-wordpress'); ?></span>
            </a>
            <a class="aiseo-kpi-tile" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=seo-tools')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($counts['metadata'])); ?></strong>
                <span><?php esc_html_e('Custom SEO titles', 'seo-wordpress'); ?></span>
            </a>
            <a class="aiseo-kpi-tile<?php echo !empty($counts['missing_title']) ? ' is-warn' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n(isset($counts['missing_title']) ? $counts['missing_title'] : 0)); ?></strong>
                <span><?php esc_html_e('Using default title', 'seo-wordpress'); ?></span>
            </a>
            <a class="aiseo-kpi-tile<?php echo $missing_description_count ? ' is-warn' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($missing_description_count)); ?></strong>
                <span><?php esc_html_e('Missing description', 'seo-wordpress'); ?></span>
            </a>
        </div>
    </section>

    <!-- Interactive Core Modules Grid -->
    <section class="aiseo-section-block">
        <div class="aiseo-section-head">
            <div>
                <h2 class="aiseo-page-heading"><?php esc_html_e('Core SEO Modules', 'seo-wordpress'); ?></h2>
                <p class="aiseo-muted"><?php esc_html_e('Toggle essential site-wide SEO features directly—changes take effect immediately.', 'seo-wordpress'); ?></p>
            </div>
            <?php if ($can_manage) : ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings')); ?>" class="button button-secondary"><?php esc_html_e('All Settings', 'seo-wordpress'); ?></a>
            <?php endif; ?>
        </div>

        <div class="aiseo-module-grid">
            <?php foreach ($module_cards as $mod) : ?>
                <div class="aiseo-module-card<?php echo $mod['on'] ? ' is-active' : ''; ?>">
                    <div class="aiseo-module-top">
                        <span class="aiseo-module-icon" aria-hidden="true">
                            <span class="dashicons <?php echo esc_attr($mod['icon']); ?>"></span>
                        </span>
                        <label class="aiseo-switch">
                            <input
                                type="checkbox"
                                class="aiseo-feature-toggle"
                                data-option="<?php echo esc_attr($mod['option']); ?>"
                                aria-label="<?php echo esc_attr($mod['title']); ?>"
                                <?php checked($mod['on']); ?>
                                <?php disabled(!$can_manage); ?>
                            />
                            <span class="aiseo-switch-track" aria-hidden="true"></span>
                        </label>
                    </div>
                    <h3 class="aiseo-module-title"><?php echo esc_html($mod['title']); ?></h3>
                    <p class="aiseo-module-desc"><?php echo esc_html($mod['desc']); ?></p>
                    <div class="aiseo-module-footer">
                        <span class="aiseo-module-state"><?php echo $mod['on'] ? esc_html__('Active', 'seo-wordpress') : esc_html__('Off', 'seo-wordpress'); ?></span>
                        <a href="<?php echo esc_url($mod['link_url']); ?>"<?php echo !empty($mod['external']) ? ' target="_blank" rel="noopener noreferrer"' : ''; ?>>
                            <?php echo esc_html($mod['link_label']); ?> &rarr;
                        </a>
                    </div>
                </div>
            <?php endforeach; ?>

            <!-- AI Assistant & Connectors Status Module -->
            <div class="aiseo-module-card<?php echo $ai_ready ? ' is-active' : ''; ?>">
                <div class="aiseo-module-top">
                    <span class="aiseo-module-icon" aria-hidden="true">
                        <span class="dashicons dashicons-superhero-alt"></span>
                    </span>
                    <span class="aiseo-badge <?php echo $ai_ready ? 'aiseo-badge-success' : 'aiseo-badge-info'; ?>">
                        <?php echo $ai_ready ? esc_html__('Ready', 'seo-wordpress') : esc_html__('Optional', 'seo-wordpress'); ?>
                    </span>
                </div>
                <h3 class="aiseo-module-title"><?php esc_html_e('AI Writing & Alt Text', 'seo-wordpress'); ?></h3>
                <p class="aiseo-module-desc">
                    <?php
                    if ($wp_connectors_ready) {
                        esc_html_e('Connected via WordPress 7.0 AI Connectors. Titles, descriptions, and alt text generation are ready.', 'seo-wordpress');
                    } elseif (!empty($api_key)) {
                        echo esc_html(sprintf(
                            /* translators: %s: AI model name */
                            __('OpenAI API connected using %s.', 'seo-wordpress'),
                            $model
                        ));
                    } else {
                        esc_html_e('Core SEO works without AI. Connect WordPress Connectors or an OpenAI key for AI writing.', 'seo-wordpress');
                    }
                    ?>
                </p>
                <div class="aiseo-module-footer">
                    <span class="aiseo-module-state">
                        <?php
                        if (class_exists('AISEO_Abilities') && AISEO_Abilities::is_supported()) {
                            esc_html_e('MCP Abilities On', 'seo-wordpress');
                        } else {
                            echo $ai_ready ? esc_html__('Connected', 'seo-wordpress') : esc_html__('Not configured', 'seo-wordpress');
                        }
                        ?>
                    </span>
                    <div class="aiseo-inline-actions">
                        <?php if ($connectors_url !== '' && current_user_can('manage_options')) : ?>
                            <a href="<?php echo esc_url($connectors_url); ?>" class="button button-small">
                                <?php esc_html_e('Settings → Connectors', 'seo-wordpress'); ?>
                            </a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-api')); ?>">
                            <?php echo $ai_ready ? esc_html__('Manage AI', 'seo-wordpress') : esc_html__('Connect AI', 'seo-wordpress'); ?> &rarr;
                        </a>
                    </div>
                </div>
            </div>
        </div>

        <?php if ($feature_on('aiseo_enable_sitemap')) : ?>
            <?php
            $sitemap_links = array(
                __('Index', 'seo-wordpress') => home_url('/sitemap_index.xml'),
            );
            if (class_exists('AISEO_Sitemap')) {
                foreach ((new AISEO_Sitemap())->get_populated_post_types() as $sitemap_type) {
                    $sitemap_object = get_post_type_object($sitemap_type);
                    $sitemap_label = ($sitemap_object && !empty($sitemap_object->labels->name)) ? $sitemap_object->labels->name : $sitemap_type;
                    $sitemap_links[$sitemap_label] = home_url('/' . $sitemap_type . '-sitemap.xml');
                }
            }
            $sitemap_links[__('Categories', 'seo-wordpress')] = home_url('/category-sitemap.xml');
            $sitemap_links[__('Tags', 'seo-wordpress')] = home_url('/post_tag-sitemap.xml');
            $sitemap_links[__('Images', 'seo-wordpress')] = home_url('/image-sitemap.xml');
            ?>
            <div class="aiseo-sitemap-bar">
                <span class="aiseo-sitemap-bar-label"><?php esc_html_e('Live Sitemaps:', 'seo-wordpress'); ?></span>
                <ul class="aiseo-sitemap-links">
                    <?php foreach ($sitemap_links as $sitemap_label => $sitemap_url) : ?>
                        <li><a href="<?php echo esc_url($sitemap_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($sitemap_label); ?></a></li>
                    <?php endforeach; ?>
                </ul>
            </div>
        <?php endif; ?>
    </section>

    <div class="aiseo-dashboard-split">
        <!-- Site Audit & Orphans -->
        <?php
        $orphan_transient = get_transient('aiseo_orphan_posts');
        $orphan_report = null;
        if (is_array($orphan_transient)) {
            if (isset($orphan_transient['orphans']) && is_array($orphan_transient['orphans'])) {
                $orphan_report = $orphan_transient;
            } else {
                $default_orphan_hash = md5(wp_json_encode(array(
                    'post_type' => 'post',
                    'limit' => 20,
                    'offset' => 0,
                )));
                if (isset($orphan_transient[$default_orphan_hash]) && is_array($orphan_transient[$default_orphan_hash])) {
                    $orphan_report = $orphan_transient[$default_orphan_hash];
                } else {
                    $first_orphan_entry = reset($orphan_transient);
                    if (is_array($first_orphan_entry) && isset($first_orphan_entry['orphans']) && is_array($first_orphan_entry['orphans'])) {
                        $orphan_report = $first_orphan_entry;
                    }
                }
            }
        }
        $orphans_loaded = is_array($orphan_report);
        $orphans = $orphans_loaded ? array_slice($orphan_report['orphans'], 0, 5) : array();
        $orphan_total = $orphans_loaded
            ? (isset($orphan_report['total']) ? (int) $orphan_report['total'] : count($orphan_report['orphans']))
            : 0;
        $audit_details_ids = array_merge($duplicate_description_ids, array_slice($site_audit['missing_description'], 0, 5));
        if ($audit_details_ids) {
            _prime_post_caches($audit_details_ids, false, false);
        }
        ?>
        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-chart-bar" aria-hidden="true"></span>
                    <?php esc_html_e('Content Health Audit', 'seo-wordpress'); ?>
                </h3>
                <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations')); ?>"><?php esc_html_e('Bulk Fix', 'seo-wordpress'); ?></a>
            </div>
            <div class="aiseo-card-body">
                <p class="aiseo-muted">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: number of items checked, 2: maximum sample size */
                        __('Checked %1$s of up to %2$s recently updated, published items.', 'seo-wordpress'),
                        number_format_i18n($site_audit['checked']),
                        number_format_i18n($site_audit['limit'])
                    ));
                    ?>
                </p>
                <div class="aiseo-audit-summary">
                    <div class="aiseo-audit-chip<?php echo $duplicate_count ? ' is-alert' : ''; ?>">
                        <strong class="aiseo-num"><?php echo esc_html((string) $duplicate_count); ?></strong>
                        <span><?php esc_html_e('Duplicate titles', 'seo-wordpress'); ?></span>
                    </div>
                    <div class="aiseo-audit-chip<?php echo $missing_description_count ? ' is-alert' : ''; ?>">
                        <strong class="aiseo-num"><?php echo esc_html((string) $missing_description_count); ?></strong>
                        <span><?php esc_html_e('Missing descriptions', 'seo-wordpress'); ?></span>
                    </div>
                    <?php if ($site_audit['scope']['compare_descriptions']) : ?>
                        <div class="aiseo-audit-chip<?php echo $duplicate_description_count ? ' is-alert' : ''; ?>">
                            <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($duplicate_description_count)); ?></strong>
                            <span><?php esc_html_e('Pages with duplicate descriptions', 'seo-wordpress'); ?></span>
                        </div>
                    <?php endif; ?>
                    <div class="aiseo-audit-chip<?php echo $missing_keyword_count ? ' is-alert' : ''; ?>">
                        <strong class="aiseo-num"><?php echo esc_html((string) $missing_keyword_count); ?></strong>
                        <span><?php esc_html_e('Missing keywords', 'seo-wordpress'); ?></span>
                    </div>
                    <div class="aiseo-audit-chip<?php echo $orphan_total ? ' is-alert' : ''; ?>"<?php echo !$orphans_loaded ? ' data-aiseo-orphan-chip="1"' : ''; ?>>
                        <strong class="aiseo-num" data-aiseo-orphan-count="1"><?php echo $orphans_loaded ? esc_html((string) $orphan_total) : '&hellip;'; ?></strong>
                        <span><?php esc_html_e('Orphan pages', 'seo-wordpress'); ?></span>
                    </div>
                </div>
                <?php if (!$orphans_loaded) : ?>
                    <div class="aiseo-async-orphans aiseo-mt-15" data-aiseo-async-orphans="1" aria-live="polite">
                        <p class="aiseo-muted"><?php esc_html_e('Scanning for orphan pages in the background…', 'seo-wordpress'); ?></p>
                    </div>
                <?php elseif (!empty($orphans)) : ?>
                    <h4 class="aiseo-subhead"><?php esc_html_e('Orphan pages — add internal links', 'seo-wordpress'); ?></h4>
                    <ul class="aiseo-list-compact">
                        <?php foreach ($orphans as $orphan_item) : ?>
                            <?php
                            $orphan_id = is_array($orphan_item) && isset($orphan_item['post_id']) ? absint($orphan_item['post_id']) : (is_array($orphan_item) && isset($orphan_item['ID']) ? absint($orphan_item['ID']) : 0);
                            $orphan_title = is_array($orphan_item) && !empty($orphan_item['title']) ? (string) $orphan_item['title'] : ($orphan_id ? get_the_title($orphan_id) : '');
                            if ($orphan_title === '') {
                                continue;
                            }
                            $orphan_edit = ($orphan_id && current_user_can('edit_post', $orphan_id)) ? get_edit_post_link($orphan_id, 'raw') : '';
                            ?>
                            <li>
                                <?php if ($orphan_edit) : ?>
                                    <a href="<?php echo esc_url($orphan_edit); ?>"><?php echo esc_html($orphan_title); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html($orphan_title); ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($site_audit['missing_description']) : ?>
                    <h4 class="aiseo-subhead"><?php esc_html_e('Posts without descriptions', 'seo-wordpress'); ?></h4>
                    <ul class="aiseo-list-compact">
                        <?php foreach (array_slice($site_audit['missing_description'], 0, 5) as $missing_id) : ?>
                            <li>
                                <?php if (current_user_can('edit_post', $missing_id) && get_edit_post_link($missing_id, 'raw')) : ?>
                                    <a href="<?php echo esc_url(get_edit_post_link($missing_id, 'raw')); ?>"><?php echo esc_html(get_the_title($missing_id)); ?></a>
                                <?php else : ?>
                                    <?php echo esc_html(get_the_title($missing_id)); ?>
                                <?php endif; ?>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
                <?php if ($site_audit['duplicate_descriptions']) : ?>
                    <h4 class="aiseo-subhead"><?php esc_html_e('Duplicate descriptions', 'seo-wordpress'); ?></h4>
                    <p class="aiseo-muted"><?php esc_html_e('Open a group to see which pages share a description. Give pages with different purposes their own summary.', 'seo-wordpress'); ?></p>
                    <?php foreach ($site_audit['duplicate_descriptions'] as $group) : ?>
                        <details class="aiseo-audit-description-group">
                            <summary>
                                <?php echo esc_html($group['description']); ?>
                                <span class="aiseo-muted">
                                    <?php
                                    $count = count($group['ids']);
                                    /* translators: %s: number of pages that share this description */
                                    echo esc_html(sprintf(_n('%s page', '%s pages', $count, 'seo-wordpress'), number_format_i18n($count)));
                                    ?>
                                </span>
                            </summary>
                            <ul class="aiseo-list-compact">
                                <?php foreach ($group['ids'] as $id) : ?>
                                    <?php
                                    $title = get_the_title($id) ?: __('Untitled post', 'seo-wordpress');
                                    $edit_url = get_edit_post_link($id, 'raw');
                                    ?>
                                    <li>
                                        <?php if ($edit_url) : ?>
                                            <a href="<?php echo esc_url(add_query_arg('aiseo_panel', 'seo', $edit_url)); ?>"><?php echo esc_html($title); ?></a>
                                        <?php else : ?>
                                            <?php echo esc_html($title); ?>
                                        <?php endif; ?>
                                    </li>
                                <?php endforeach; ?>
                            </ul>
                        </details>
                    <?php endforeach; ?>
                <?php endif; ?>
                <?php if ($site_audit['duplicates']) : ?>
                    <h4 class="aiseo-subhead"><?php esc_html_e('Duplicate titles to resolve', 'seo-wordpress'); ?></h4>
                    <ul class="aiseo-list-compact">
                        <?php foreach (array_slice($site_audit['duplicates'], 0, 3) as $duplicate_group) : ?>
                            <li>
                                <?php echo esc_html($duplicate_group['title']); ?>
                                <span class="aiseo-muted">(<?php echo esc_html((string) count($duplicate_group['ids'])); ?>)</span>
                            </li>
                        <?php endforeach; ?>
                    </ul>
                <?php endif; ?>
            </div>
        </div>

        <!-- Search Console & Indexing -->
        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-shield" aria-hidden="true"></span>
                    <?php esc_html_e('Indexing & Search Console', 'seo-wordpress'); ?>
                </h3>
                <?php if ($can_manage) : ?>
                    <a class="button button-small" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-gsc')); ?>"><?php esc_html_e('Configure', 'seo-wordpress'); ?></a>
                <?php endif; ?>
            </div>
            <div class="aiseo-card-body">
                <?php if ($gsc_connected && is_array($gsc_summary)) : ?>
                    <div class="aiseo-audit-summary">
                        <div class="aiseo-audit-chip">
                            <strong class="aiseo-num"><?php echo esc_html(number_format_i18n((int) $gsc_summary['clicks'])); ?></strong>
                            <span><?php esc_html_e('Clicks', 'seo-wordpress'); ?></span>
                        </div>
                        <div class="aiseo-audit-chip">
                            <strong class="aiseo-num"><?php echo esc_html(number_format_i18n((int) $gsc_summary['impressions'])); ?></strong>
                            <span><?php esc_html_e('Impressions', 'seo-wordpress'); ?></span>
                        </div>
                        <div class="aiseo-audit-chip">
                            <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($gsc_summary['ctr'] * 100, 1)); ?>%</strong>
                            <span><?php esc_html_e('CTR', 'seo-wordpress'); ?></span>
                        </div>
                        <div class="aiseo-audit-chip">
                            <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($gsc_summary['position'], 1)); ?></strong>
                            <span><?php esc_html_e('Avg. position', 'seo-wordpress'); ?></span>
                        </div>
                    </div>
                    <p class="aiseo-mt-15">
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=monitoring')); ?>">
                            <?php esc_html_e('View full Search Performance →', 'seo-wordpress'); ?>
                        </a>
                    </p>
                <?php elseif ($gsc_error !== '') : ?>
                    <p class="aiseo-muted"><?php echo esc_html($gsc_error); ?></p>
                    <p class="aiseo-inline-actions aiseo-mt-15">
                        <?php if (current_user_can('manage_options')) : ?>
                            <a class="button button-small" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiseo_gsc_refresh'), 'aiseo_gsc_refresh')); ?>">
                                <?php esc_html_e('Refresh Now', 'seo-wordpress'); ?>
                            </a>
                        <?php endif; ?>
                        <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=monitoring')); ?>">
                            <?php esc_html_e('View full Search Performance →', 'seo-wordpress'); ?>
                        </a>
                    </p>
                <?php elseif ($can_manage && current_user_can('manage_options')) : ?>
                    <div class="aiseo-compact-cta aiseo-mb-15">
                        <div>
                            <strong><?php esc_html_e('Google Search Console', 'seo-wordpress'); ?></strong>
                            <p class="aiseo-muted"><?php esc_html_e('Connect to view real clicks, impressions, and top queries here.', 'seo-wordpress'); ?></p>
                        </div>
                        <a class="button button-secondary button-small" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-gsc')); ?>"><?php esc_html_e('Connect', 'seo-wordpress'); ?></a>
                    </div>
                <?php endif; ?>

                <?php
                $robots_settings = class_exists('AISEO_Robots') ? (new AISEO_Robots())->get_settings() : array();
                $home_settings = class_exists('AISEO_Homepage_SEO') ? (new AISEO_Homepage_SEO())->get_settings() : array();
                $indexing_rows = array(
                    array(
                        'label' => __('Search engines', 'seo-wordpress'),
                        'value' => $site_is_public ? __('Allowed', 'seo-wordpress') : __('Discouraged', 'seo-wordpress'),
                        'warn' => !$site_is_public,
                    ),
                    array(
                        'label' => __('Search result pages', 'seo-wordpress'),
                        'value' => !empty($robots_settings['noindex_search_results']) ? __('Noindex', 'seo-wordpress') : __('Index', 'seo-wordpress'),
                        'warn' => empty($robots_settings['noindex_search_results']),
                    ),
                    array(
                        'label' => __('Attachment pages', 'seo-wordpress'),
                        'value' => !empty($robots_settings['noindex_attachment_pages']) ? __('Redirected', 'seo-wordpress') : __('Left in place', 'seo-wordpress'),
                        'warn' => empty($robots_settings['noindex_attachment_pages']),
                    ),
                    array(
                        'label' => __('AI crawlers', 'seo-wordpress'),
                        'value' => !empty($robots_settings['block_ai_crawlers']) ? __('Blocked', 'seo-wordpress') : __('Allowed', 'seo-wordpress'),
                        'warn' => false,
                    ),
                    array(
                        'label' => __('Homepage description', 'seo-wordpress'),
                        'value' => !empty($home_settings['home_description']) ? __('Set', 'seo-wordpress') : __('Using tagline', 'seo-wordpress'),
                        'warn' => empty($home_settings['home_description']),
                    ),
                );
                ?>
                <ul class="aiseo-index-list">
                    <?php foreach ($indexing_rows as $indexing_row) : ?>
                        <li>
                            <span class="aiseo-index-label"><?php echo esc_html($indexing_row['label']); ?></span>
                            <span class="<?php echo esc_attr(!empty($indexing_row['warn']) ? 'aiseo-index-warn' : 'aiseo-index-ok'); ?>"><?php echo esc_html($indexing_row['value']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
            </div>
        </div>
    </div>

    <div class="aiseo-card">
        <div class="aiseo-card-header aiseo-card-header-flex">
            <h3 class="aiseo-card-title">
                <span class="dashicons dashicons-clock" aria-hidden="true"></span>
                <?php esc_html_e('Recent Content', 'seo-wordpress'); ?>
            </h3>
            <a href="<?php echo esc_url(admin_url('edit.php')); ?>" class="button button-small"><?php esc_html_e('All Posts', 'seo-wordpress'); ?></a>
        </div>
        <div class="aiseo-card-body">
            <?php if (!empty($recent_posts)) : ?>
                <div class="aiseo-table-wrap">
                <table class="wp-list-table widefat fixed striped">
                    <thead>
                        <tr>
                            <th scope="col"><?php esc_html_e('Title', 'seo-wordpress'); ?></th>
                            <th scope="col"><?php esc_html_e('Type', 'seo-wordpress'); ?></th>
                            <th scope="col"><?php esc_html_e('Status', 'seo-wordpress'); ?></th>
                            <th scope="col"><?php esc_html_e('Focus Keyword', 'seo-wordpress'); ?></th>
                            <th scope="col"><?php esc_html_e('Updated', 'seo-wordpress'); ?></th>
                            <th scope="col"><?php esc_html_e('Actions', 'seo-wordpress'); ?></th>
                        </tr>
                    </thead>
                    <tbody>
                        <?php foreach ($recent_posts as $recent_post) : ?>
                            <?php
                            if (!current_user_can('edit_post', $recent_post->ID)) {
                                continue;
                            }
                            $edit_link = get_edit_post_link($recent_post->ID, 'raw');
                            $view_link = get_permalink($recent_post);
                            $title = $recent_post->post_title !== '' ? $recent_post->post_title : __('(no title)', 'seo-wordpress');
                            $focus_keyword = get_post_meta($recent_post->ID, '_aiseo_focus_keyword', true);
                            $type_object = get_post_type_object($recent_post->post_type);
                            $type_label = ($type_object && !empty($type_object->labels->singular_name)) ? $type_object->labels->singular_name : $recent_post->post_type;
                            ?>
                            <tr>
                                <td>
                                    <?php if ($edit_link) : ?>
                                        <strong><a href="<?php echo esc_url($edit_link); ?>"><?php echo esc_html($title); ?></a></strong>
                                    <?php else : ?>
                                        <strong><?php echo esc_html($title); ?></strong>
                                    <?php endif; ?>
                                </td>
                                <td><?php echo esc_html($type_label); ?></td>
                                <td>
                                    <span class="aiseo-badge aiseo-badge-<?php echo esc_attr($badge_for_status($recent_post->post_status)); ?>">
                                        <?php echo esc_html(ucfirst($recent_post->post_status)); ?>
                                    </span>
                                </td>
                                <td>
                                    <?php if (is_string($focus_keyword) && $focus_keyword !== '') : ?>
                                        <?php echo esc_html($focus_keyword); ?>
                                    <?php else : ?>
                                        <span class="aiseo-badge aiseo-badge-warning"><?php esc_html_e('Missing', 'seo-wordpress'); ?></span>
                                    <?php endif; ?>
                                </td>
                                <td class="aiseo-num"><?php echo esc_html(get_the_modified_date(get_option('date_format'), $recent_post)); ?></td>
                                <td class="aiseo-table-actions">
                                    <?php if ($edit_link) : ?>
                                        <a href="<?php echo esc_url($edit_link); ?>"><?php esc_html_e('Edit', 'seo-wordpress'); ?></a>
                                    <?php endif; ?>
                                    <?php if ($view_link && $recent_post->post_status === 'publish') : ?>
                                        <?php if ($edit_link) : ?> &middot; <?php endif; ?>
                                        <a href="<?php echo esc_url($view_link); ?>" target="_blank" rel="noopener noreferrer"><?php esc_html_e('View', 'seo-wordpress'); ?></a>
                                    <?php endif; ?>
                                </td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
                </div>
            <?php else : ?>
                <div class="aiseo-empty-state">
                    <span class="dashicons dashicons-admin-post" aria-hidden="true"></span>
                    <h3><?php esc_html_e('No posts yet', 'seo-wordpress'); ?></h3>
                    <p><?php esc_html_e('Publish your first post or generate a draft with AI Content Studio.', 'seo-wordpress'); ?></p>
                    <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=ai-content')); ?>"><?php esc_html_e('Open AI Content', 'seo-wordpress'); ?></a>
                </div>
            <?php endif; ?>
        </div>
    </div>

</div>
<?php
}
aiseo_render_dashboard_view();

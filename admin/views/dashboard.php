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
 * Duplicate titles and missing descriptions from published posts.
 *
 * @param string[] $post_types Public post types.
 * @return array{checked:int,duplicates:array<int,array{title:string,ids:int[]}>,missing_description:int[],missing_keyword:int[]}
 */
function aiseo_collect_dashboard_audit($post_types) {
    $cached = get_transient('aiseo_dashboard_audit');
    if (is_array($cached) && isset($cached['checked'], $cached['duplicates'], $cached['missing_description'], $cached['missing_keyword'], $cached['missing_title'])) {
        return $cached;
    }
    $posts = get_posts(array(
        'post_type' => $post_types ? $post_types : array('post'),
        'post_status' => 'publish',
        'posts_per_page' => 200,
        'orderby' => 'modified',
        'order' => 'DESC',
        'fields' => 'ids',
        'no_found_rows' => true,
        'has_password' => false,
    ));
    $titles = array();
    $missing_description = array();
    $missing_title = array();
    $missing_keyword = array();
    $description_templates = class_exists('AISEO_Title_Templates') ? new AISEO_Title_Templates() : null;
    foreach ($posts as $post_id) {
        $post_id = absint($post_id);
        if (!$post_id) {
            continue;
        }
        $post = get_post($post_id);
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($post->ID) || AISEO_Meta::canonical_points_elsewhere($post))) {
            continue;
        }
        $saved_title = get_post_meta($post_id, '_aiseo_meta_title', true);
        $title = is_string($saved_title) ? trim($saved_title) : '';
        if ($title === '' && $description_templates) {
            $title = $description_templates->format_post_title($post);
        }
        if ($title === '') {
            $missing_title[] = $post_id;
            $title = get_the_title($post_id);
        }
        $key = strtolower(trim(wp_strip_all_tags((string) $title)));
        if ($key !== '') {
            if (!isset($titles[$key])) {
                $titles[$key] = array();
            }
            $titles[$key][] = $post_id;
        }
        $description = get_post_meta($post_id, '_aiseo_meta_description', true);
        $description_missing = !is_string($description) || trim(wp_strip_all_tags($description)) === '';
        if ($description_missing && $description_templates && $description_templates->format_post_description($post) !== '') {
            $description_missing = false;
        }
        if ($description_missing) {
            $missing_description[] = $post_id;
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
        'checked' => count($posts),
        'duplicates' => $duplicates,
        'missing_description' => $missing_description,
        'missing_title' => $missing_title,
        'missing_keyword' => $missing_keyword,
    );
    set_transient('aiseo_dashboard_audit', $audit, 5 * MINUTE_IN_SECONDS);
    return $audit;
}

/**
 * Whether a published post still has no title or description after the automatic format.
 *
 * @param string[] $post_types Public post types.
 * @return bool
 */
function aiseo_dashboard_has_blank_metadata($post_types) {
    $cached = get_transient('aiseo_dashboard_blank_meta');
    if ($cached === 'yes' || $cached === 'no') {
        return $cached === 'yes';
    }
    $posts = get_posts(array(
        'post_type' => $post_types ? $post_types : array('post'),
        'post_status' => 'publish',
        'posts_per_page' => 100,
        'orderby' => 'modified',
        'order' => 'DESC',
        'has_password' => false,
        'no_found_rows' => true,
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Easy dashboard check, cached for five minutes.
        'meta_query' => array(
            'relation' => 'OR',
            array(
                'relation' => 'OR',
                array(
                    'key' => '_aiseo_meta_title',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key' => '_aiseo_meta_title',
                    'value' => '',
                    'compare' => '=',
                ),
            ),
            array(
                'relation' => 'OR',
                array(
                    'key' => '_aiseo_meta_description',
                    'compare' => 'NOT EXISTS',
                ),
                array(
                    'key' => '_aiseo_meta_description',
                    'value' => '',
                    'compare' => '=',
                ),
            ),
        ),
    ));
    $templates = class_exists('AISEO_Title_Templates') ? new AISEO_Title_Templates() : null;
    $blank = false;
    foreach ($posts as $post) {
        if (!$post instanceof WP_Post) {
            continue;
        }
        if (class_exists('AISEO_Meta') && (AISEO_Meta::post_is_noindex($post->ID) || AISEO_Meta::canonical_points_elsewhere($post))) {
            continue;
        }
        $saved_title = get_post_meta($post->ID, '_aiseo_meta_title', true);
        $saved_description = get_post_meta($post->ID, '_aiseo_meta_description', true);
        $missing_title = !is_string($saved_title) || trim($saved_title) === '';
        $missing_description = !is_string($saved_description) || trim(wp_strip_all_tags($saved_description)) === '';
        if ($templates) {
            if ($missing_title && $templates->format_post_title($post) !== '') {
                $missing_title = false;
            }
            if ($missing_description && $templates->format_post_description($post) !== '') {
                $missing_description = false;
            }
        }
        if ($missing_title || $missing_description) {
            $blank = true;
            break;
        }
    }
    set_transient('aiseo_dashboard_blank_meta', $blank ? 'yes' : 'no', 5 * MINUTE_IN_SECONDS);
    return $blank;
}

function aiseo_render_dashboard_view() {

$dashboard_easy = class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy';
$api_key = AISEO_Helpers::get_api_key();
$model = get_option('aiseo_api_model', '');
if ($model === '' || $model === false) {
    $model = get_option('aiseo_model', 'gpt-4o-mini');
}

$recent_types = get_post_types(array('public' => true), 'names');
unset($recent_types['attachment']);
$recent_types = array_values($recent_types);

$counts = get_transient('aiseo_dashboard_counts');
if (!is_array($counts) || !isset($counts['total'], $counts['missing_title'], $counts['missing_description'])) {
    $count_args = array(
        'post_type' => $recent_types ? $recent_types : array('post'),
        'post_status' => 'publish',
        'posts_per_page' => 1,
        'fields' => 'ids',
        'no_found_rows' => false,
    );
    $total_query = new WP_Query($count_args);
    $metadata_query = new WP_Query(array_merge($count_args, array(
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin dashboard count cached in 5-minute transient.
        'meta_query' => array(
            array(
                'key' => '_aiseo_meta_title',
                'value' => '',
                'compare' => '!=',
            ),
        ),
    )));
    $missing_description_query = new WP_Query(array_merge($count_args, array(
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin dashboard count cached in 5-minute transient.
        'meta_query' => array(
            'relation' => 'OR',
            array(
                'key' => '_aiseo_meta_description',
                'compare' => 'NOT EXISTS',
            ),
            array(
                'key' => '_aiseo_meta_description',
                'value' => '',
                'compare' => '=',
            ),
        ),
    )));
    $keyword_query = new WP_Query(array_merge($count_args, array(
        // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin dashboard count cached in 5-minute transient.
        'meta_query' => array(
            array(
                'key' => '_aiseo_focus_keyword',
                'compare' => 'EXISTS',
            ),
        ),
    )));
    $total = (int) $total_query->found_posts;
    $with_title = (int) $metadata_query->found_posts;
    $counts = array(
        'total' => $total,
        'metadata' => $with_title,
        'analyzed' => (int) $keyword_query->found_posts,
        'missing_title' => max(0, $total - $with_title),
        'missing_description' => (int) $missing_description_query->found_posts,
    );
    wp_reset_postdata();
    set_transient('aiseo_dashboard_counts', $counts, 5 * MINUTE_IN_SECONDS);
}

$ai_posts_created = 0;
if (!$dashboard_easy && class_exists('AISEO_Post_Creator')) {
    $creator = new AISEO_Post_Creator();
    $stats = $creator->get_statistics();
    $ai_posts_created = isset($stats['total_ai_posts']) ? (int) $stats['total_ai_posts'] : 0;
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
$recent_posts = $dashboard_easy ? array() : get_posts($recent_args);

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
    return !in_array(get_option($option, '1'), array(false, 0, '0', ''), true);
};
$features = array(
    array(
        'label' => __('Schema markup', 'seo-wordpress'),
        'on' => $feature_on('aiseo_enable_schema'),
        'url' => '',
    ),
    array(
        'label' => __('XML sitemap', 'seo-wordpress'),
        'on' => $feature_on('aiseo_enable_sitemap'),
        'url' => home_url('/sitemap_index.xml'),
    ),
    array(
        'label' => __('llms.txt', 'seo-wordpress'),
        'on' => $feature_on('aiseo_enable_llms'),
        'url' => home_url('/llms.txt'),
    ),
    array(
        'label' => __('IndexNow', 'seo-wordpress'),
        'on' => $feature_on('aiseo_enable_indexnow'),
        'url' => '',
    ),
    array(
        'label' => __('Schema map', 'seo-wordpress'),
        'on' => $feature_on('aiseo_enable_schema') && !in_array(get_option('aiseo_enable_schema_aggregation', '0'), array(false, 0, '0', ''), true),
        'url' => home_url('/aiseo-schema.json'),
    ),
    array(
        'label' => __('llms-full.txt', 'seo-wordpress'),
        'on' => $feature_on('aiseo_enable_llms') && !in_array(get_option('aiseo_enable_llms_full', '0'), array(false, 0, '0', ''), true),
        'url' => home_url('/llms-full.txt'),
    ),
    array(
        'label' => __('MCP abilities', 'seo-wordpress'),
        'on' => class_exists('AISEO_Abilities') && AISEO_Abilities::is_supported(),
        'url' => (class_exists('AISEO_Abilities') && AISEO_Abilities::adapter_is_active()) ? AISEO_Abilities::adapter_endpoint() : admin_url('admin.php?page=aiseo&tab=settings'),
    ),
);
if (class_exists('WooCommerce')) {
    $features[] = array(
        'label' => __('WooCommerce product schema', 'seo-wordpress'),
        'on' => $feature_on('aiseo_enable_schema'),
        'url' => '',
    );
}

$site_is_public = (get_option('blog_public') !== '0');
$setup_checks = array(
    array(
        'label' => __('Search engines allowed', 'seo-wordpress'),
        'pass' => $site_is_public,
        'href' => admin_url('options-reading.php'),
        'cta' => __('Allow search engines in Reading settings', 'seo-wordpress'),
        'easy' => true,
    ),
    array(
        'label' => __('Schema markup', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_schema'),
        'href' => admin_url('admin.php?page=aiseo&tab=settings'),
        'cta' => __('Turn on schema markup', 'seo-wordpress'),
    ),
    array(
        'label' => __('XML sitemap', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_sitemap'),
        'href' => admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-features'),
        'cta' => __('Turn on the XML sitemap', 'seo-wordpress'),
        'easy' => true,
    ),
    array(
        'label' => __('llms.txt', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_llms'),
        'href' => admin_url('admin.php?page=aiseo&tab=settings'),
        'cta' => __('Turn on llms.txt', 'seo-wordpress'),
    ),
    array(
        'label' => __('IndexNow', 'seo-wordpress'),
        'pass' => $feature_on('aiseo_enable_indexnow'),
        'href' => admin_url('admin.php?page=aiseo&tab=settings'),
        'cta' => __('Turn on IndexNow', 'seo-wordpress'),
    ),
    array(
        'label' => __('Search Console', 'seo-wordpress'),
        'pass' => class_exists('AISEO_Search_Console') && (new AISEO_Search_Console())->is_connected(),
        'href' => admin_url('admin.php?page=aiseo&tab=settings'),
        'cta' => __('Connect Search Console', 'seo-wordpress'),
    ),
);
$setup_pass = 0;
foreach ($setup_checks as $setup_check) {
    if (!empty($setup_check['pass'])) {
        $setup_pass++;
    }
}
$setup_score = (int) round(100 * $setup_pass / max(1, count($setup_checks)));
if ($dashboard_easy) {
    $site_audit = array(
        'checked' => 0,
        'duplicates' => array(),
        'missing_description' => array(),
        'missing_keyword' => array(),
    );
    $duplicate_count = 0;
    $missing_description_count = isset($counts['missing_description']) ? (int) $counts['missing_description'] : 0;
    $missing_keyword_count = 0;
} else {
    $site_audit = aiseo_collect_dashboard_audit($recent_types);
    $duplicate_count = 0;
    foreach ($site_audit['duplicates'] as $duplicate_group) {
        $duplicate_count += count($duplicate_group['ids']);
    }
    $missing_description_count = count($site_audit['missing_description']);
    $missing_title_count = count($site_audit['missing_title']);
    $missing_keyword_count = count($site_audit['missing_keyword']);
}
$gsc = class_exists('AISEO_Search_Console') ? new AISEO_Search_Console() : null;
$gsc_summary = null;
$gsc_error = '';
if (!$dashboard_easy && $gsc && $gsc->is_connected()) {
    $gsc_result = $gsc->summary();
    if (is_wp_error($gsc_result)) {
        $gsc_error = $gsc_result->get_error_message();
    } else {
        $gsc_summary = $gsc_result;
    }
}
$ai_ready = class_exists('AISEO_Admin') ? AISEO_Admin::ai_is_ready() : !empty($api_key);
$wp_connectors_ready = class_exists('AISEO_WP_AI') && AISEO_WP_AI::is_ready();
$can_manage = current_user_can('aiseo_manage_settings');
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
        'link_url' => admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-appearance'),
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
    <?php $easy = $dashboard_easy; ?>
    <?php if (!$site_is_public) : ?>
        <div class="aiseo-inline-callout aiseo-callout-error aiseo-mb-20">
            <div class="aiseo-callout-copy">
                <strong><?php esc_html_e('Search engines are currently blocked from indexing this site', 'seo-wordpress'); ?></strong>
                <p><?php esc_html_e('WordPress Reading settings have "Discourage search engines" enabled. Turn it off when your site is ready to rank.', 'seo-wordpress'); ?></p>
            </div>
            <div class="aiseo-callout-actions">
                <a class="button button-primary" href="<?php echo esc_url(admin_url('options-reading.php')); ?>"><?php esc_html_e('Open Reading Settings', 'seo-wordpress'); ?></a>
            </div>
        </div>
    <?php endif; ?>

    <!-- Clean WordPress-Native Overview Banner -->
    <?php if (!($easy && !$site_is_public)) : ?>
    <section class="aiseo-overview-card">
        <div class="aiseo-overview-main">
            <?php if (!$easy) : ?>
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
            <?php endif; ?>

            <div class="aiseo-overview-copy">
                <?php if (!$easy) : ?>
                <h2><?php esc_html_e('Site SEO Overview', 'seo-wordpress'); ?></h2>
                <p class="aiseo-muted">
                    <?php
                    echo esc_html(sprintf(
                        /* translators: 1: passing checks, 2: total checks */
                        __('%1$d of %2$d essential site checks are configured.', 'seo-wordpress'),
                        $setup_pass,
                        count($setup_checks)
                    ));
                    ?>
                </p>
                <?php endif; ?>
                <?php if (!$easy) : ?>
                <ul class="aiseo-check-chips">
                    <?php foreach ($setup_checks as $setup_check) : ?>
                        <li class="<?php echo esc_attr(!empty($setup_check['pass']) ? 'is-pass' : 'is-pending'); ?>">
                            <span class="dashicons <?php echo esc_attr(!empty($setup_check['pass']) ? 'dashicons-yes-alt' : 'dashicons-marker'); ?>" aria-hidden="true"></span>
                            <span><?php echo esc_html($setup_check['label']); ?></span>
                        </li>
                    <?php endforeach; ?>
                </ul>
                <?php endif; ?>
                <?php
                $setup_next = null;
                foreach ($setup_checks as $setup_check) {
                    if (!empty($setup_check['pass'])) {
                        continue;
                    }
                    if ($easy && empty($setup_check['easy'])) {
                        continue;
                    }
                    $setup_next = $setup_check;
                    break;
                }
                $wizard_done = class_exists('AISEO_Setup') ? (new AISEO_Setup())->is_complete() : true;
                $missing_meta = $dashboard_easy ? aiseo_dashboard_has_blank_metadata($recent_types) : (!empty($counts['missing_title']) || $missing_description_count > 0);
                $home_tagline = trim(wp_strip_all_tags((string) get_bloginfo('description')));
                $home_name = trim(wp_strip_all_tags((string) get_bloginfo('name')));
                $home_needs_description = $easy && $can_manage && get_option('show_on_front') !== 'page' && trim((string) get_option('aiseo_home_description', '')) === '' && $home_tagline === '' && $home_name === '';
                $easy_lead = '';
                if ($easy) {
                    if (!$wizard_done && $can_manage) {
                        $easy_lead = __('Finish setup. It takes about a minute.', 'seo-wordpress');
                    } elseif ($setup_next) {
                        $easy_lead = $setup_next['label'];
                    } elseif ($missing_meta && $can_manage) {
                        $easy_lead = __('Some pages have no title or description.', 'seo-wordpress');
                    } elseif ($home_needs_description) {
                        $easy_lead = __('The homepage has no description.', 'seo-wordpress');
                    } else {
                        $easy_lead = __('Your site is ready for search.', 'seo-wordpress');
                    }
                }
                ?>
                <?php if ($easy_lead !== '') : ?>
                    <h2><?php echo esc_html($easy_lead); ?></h2>
                <?php endif; ?>
                <?php if (!($easy && $wizard_done && !$setup_next && !$missing_meta && !$home_needs_description)) : ?>
                <div class="aiseo-overview-actions">
                    <?php if (!$wizard_done && $can_manage) : ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aiseo-setup')); ?>"><?php esc_html_e('Start 60-Second Setup Wizard', 'seo-wordpress'); ?></a>
                    <?php elseif ($missing_meta && !$easy) : ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations')); ?>"><?php esc_html_e('Fix Missing Metadata', 'seo-wordpress'); ?></a>
                    <?php elseif ($setup_next) : ?>
                        <a class="button button-primary" href="<?php echo esc_url($setup_next['href']); ?>"><?php echo esc_html($setup_next['cta']); ?></a>
                    <?php elseif ($easy && $missing_meta && $can_manage) : ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations')); ?>"><?php esc_html_e('Fix Missing Metadata', 'seo-wordpress'); ?></a>
                    <?php elseif ($home_needs_description) : ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-homepage')); ?>"><?php esc_html_e('Add a homepage description', 'seo-wordpress'); ?></a>
                    <?php elseif ($easy) : ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('edit.php')); ?>"><?php esc_html_e('Edit posts', 'seo-wordpress'); ?></a>
                    <?php else : ?>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=seo-tools')); ?>"><?php esc_html_e('Optimize Content', 'seo-wordpress'); ?></a>
                    <?php endif; ?>
                </div>
                <?php endif; ?>
            </div>
        </div>

        <?php if (!class_exists('AISEO_Admin') || AISEO_Admin::get_ui_mode() !== 'easy') : ?>
        <div class="aiseo-overview-kpis">
            <a class="aiseo-kpi-tile" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=seo-tools')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($counts['analyzed'])); ?></strong>
                <span><?php esc_html_e('Focus Keywords', 'seo-wordpress'); ?></span>
            </a>
            <a class="aiseo-kpi-tile" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=seo-tools')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($counts['metadata'])); ?></strong>
                <span><?php esc_html_e('SEO Titles Set', 'seo-wordpress'); ?></span>
            </a>
            <a class="aiseo-kpi-tile<?php echo !empty($missing_title_count) ? ' is-warn' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($missing_title_count)); ?></strong>
                <span><?php esc_html_e('Missing Title', 'seo-wordpress'); ?></span>
            </a>
            <a class="aiseo-kpi-tile<?php echo $missing_description_count ? ' is-warn' : ''; ?>" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=bulk-operations')); ?>">
                <strong class="aiseo-num"><?php echo esc_html(number_format_i18n($missing_description_count)); ?></strong>
                <span><?php esc_html_e('Missing Description', 'seo-wordpress'); ?></span>
            </a>
        </div>
        <?php endif; ?>
    </section>
    <?php endif; ?>

    <?php if (!class_exists('AISEO_Admin') || AISEO_Admin::get_ui_mode() !== 'easy') : ?>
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
                        <label class="aiseo-switch" aria-label="<?php echo esc_attr($mod['title']); ?>">
                            <input
                                type="checkbox"
                                class="aiseo-feature-toggle"
                                data-option="<?php echo esc_attr($mod['option']); ?>"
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
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-api')); ?>">
                        <?php echo $ai_ready ? esc_html__('Manage AI', 'seo-wordpress') : esc_html__('Connect AI', 'seo-wordpress'); ?> &rarr;
                    </a>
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
    <?php endif; ?>

    <?php if (!class_exists('AISEO_Admin') || AISEO_Admin::get_ui_mode() !== 'easy') : ?>
    <div class="aiseo-dashboard-split">
        <!-- Site Audit & Orphans -->
        <?php
        $orphan_report = array('orphans' => array(), 'checked' => 0);
        if (class_exists('AISEO_Internal_Linking')) {
            $linker = new AISEO_Internal_Linking();
            $found = $linker->detect_orphans(array(
                'limit' => 20,
                'use_cache' => true,
            ));
            if (is_array($found)) {
                $orphan_report = $found;
            }
        }
        $orphans = array_slice($orphan_report['orphans'], 0, 5);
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
                        /* translators: %d: number of recent published posts checked. */
                        __('Duplicate titles, missing titles, and missing descriptions are from the latest %d published posts. A title or description filled by the automatic format is not counted as missing.', 'seo-wordpress'),
                        (int) $site_audit['checked']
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
                    <div class="aiseo-audit-chip<?php echo $missing_keyword_count ? ' is-alert' : ''; ?>">
                        <strong class="aiseo-num"><?php echo esc_html((string) $missing_keyword_count); ?></strong>
                        <span><?php esc_html_e('Missing keywords', 'seo-wordpress'); ?></span>
                    </div>
                    <div class="aiseo-audit-chip<?php echo count($orphans) ? ' is-alert' : ''; ?>">
                        <strong class="aiseo-num"><?php echo esc_html((string) count($orphan_report['orphans'])); ?></strong>
                        <span><?php esc_html_e('Orphan pages', 'seo-wordpress'); ?></span>
                    </div>
                </div>
                <?php if ($site_audit['missing_description']) : ?>
                    <h4 class="aiseo-subhead"><?php esc_html_e('Quick wins — add meta descriptions', 'seo-wordpress'); ?></h4>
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
                <?php if ($gsc && $gsc->is_connected() && is_array($gsc_summary)) : ?>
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
                    <?php
                    $gsc_lists = array(
                        'queries' => __('Top queries', 'seo-wordpress'),
                        'pages' => __('Top pages', 'seo-wordpress'),
                        'countries' => __('Countries', 'seo-wordpress'),
                        'devices' => __('Devices', 'seo-wordpress'),
                    );
                    foreach ($gsc_lists as $gsc_key => $gsc_label) :
                        $gsc_rows = isset($gsc_summary[$gsc_key]) && is_array($gsc_summary[$gsc_key]) ? $gsc_summary[$gsc_key] : array();
                        if ($gsc_rows === array()) {
                            continue;
                        }
                        ?>
                        <h4 class="aiseo-subhead"><?php echo esc_html($gsc_label); ?></h4>
                        <ul class="aiseo-list-compact">
                            <?php foreach (array_slice($gsc_rows, 0, 5) as $gsc_row) :
                                if (!is_array($gsc_row) || empty($gsc_row['label'])) {
                                    continue;
                                }
                                ?>
                                <li>
                                    <?php echo esc_html((string) $gsc_row['label']); ?>
                                    <span class="aiseo-muted">(<?php echo esc_html(number_format_i18n((int) $gsc_row['clicks'])); ?>)</span>
                                </li>
                            <?php endforeach; ?>
                        </ul>
                    <?php endforeach; ?>
                <?php elseif ($gsc_error !== '') : ?>
                    <p class="aiseo-muted"><?php echo esc_html($gsc_error); ?></p>
                <?php else : ?>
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
    <?php endif; ?>

</div>
<?php
}
aiseo_render_dashboard_view();

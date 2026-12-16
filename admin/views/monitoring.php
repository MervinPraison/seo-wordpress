<?php
/**
 * Monitoring Tab View — Interactive 4-Tab Workbench
 * (Search Performance / GSC, 404 Monitor, Backlinks, Competitors)
 *
 * @package AISEO
 * @since 1.0.0
 */

if (!defined('ABSPATH')) {
    exit;
}

function aiseo_render_monitoring_view() {
    // 1. Search Console data (non-blocking cached read).
    $gsc = class_exists('AISEO_Search_Console') ? new AISEO_Search_Console() : null;
    $gsc_connected = $gsc && $gsc->is_connected();
    $gsc_summary = null;
    $gsc_error = '';
    $snippet_review = array();
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only selection of an already cached report.
    $gsc_report_mode = current_user_can('manage_options') && isset($_GET['gsc_report']) ? sanitize_key(wp_unslash($_GET['gsc_report'])) : '';
    $show_detailed = in_array($gsc_report_mode, array('detailed', 'site-detailed'), true);
    $detailed_report = null;
    $inspection = null;
    if ($gsc_connected) {
        $detailed_report = $gsc->detailed_report(null, $gsc_report_mode === 'site-detailed');
        $inspection = $gsc->inspect_page();
        $gsc_result = $show_detailed && $detailed_report ? $detailed_report : $gsc->summary(false);
        if (is_wp_error($gsc_result)) {
            $gsc_error = $gsc_result->get_error_message();
        } elseif (is_array($gsc_result)) {
            $gsc_summary = $gsc_result;
            foreach ($gsc_summary['snippet_opportunities'] ?? array() as $opportunity) {
                $post = get_post($opportunity['post_id']);
                if ($post && $post->post_status === 'publish' && $post->post_password === ''
                    && is_post_type_viewable($post->post_type) && !AISEO_Meta::post_is_noindex($post->ID)
                    && AISEO_Meta::is_site_url($opportunity['label'])) {
                    $snippet_review[] = $opportunity;
                }
            }
        }
    }

    $aiseo_segment = $gsc_summary['filters']['scope'] ?? 'web';
    $aiseo_ai = $aiseo_segment === 'generativeAi';

    // 2. 404 & Redirects statistics.
    $monitoring = array(
        'redirects' => 0,
        'hits' => 0,
        'errors' => 0,
        'top_404s' => array(),
    );
    if (class_exists('AISEO_Redirects')) {
        $redirects = new AISEO_Redirects();
        $live = $redirects->get_statistics();
        if (is_array($live)) {
            $monitoring['redirects'] = isset($live['total_redirects']) ? (int) $live['total_redirects'] : 0;
            $monitoring['hits'] = isset($live['total_redirect_hits']) ? (int) $live['total_redirect_hits'] : 0;
            $monitoring['errors'] = isset($live['total_404_errors']) ? (int) $live['total_404_errors'] : 0;
            $monitoring['top_404s'] = isset($live['top_404s']) && is_array($live['top_404s']) ? $live['top_404s'] : array();
        }
    }

    // 3. Backlinks data.
    $backlink_summary = array(
        'total_backlinks' => 0,
        'active' => 0,
        'lost' => 0,
        'broken' => 0,
    );
    $backlinks = array();
    if (class_exists('AISEO_Backlink')) {
        $backlink_mgr = new AISEO_Backlink();
        $summary_data = $backlink_mgr->get_summary();
        if (is_array($summary_data)) {
            $backlink_summary = wp_parse_args($summary_data, $backlink_summary);
        }
        $bl_list = $backlink_mgr->get_backlinks();
        if (is_array($bl_list)) {
            $backlinks = $bl_list;
        }
    }

    // 4. Competitors data.
    $competitors = array();
    if (class_exists('AISEO_Competitor')) {
        $competitor_mgr = new AISEO_Competitor();
        $comp_list = $competitor_mgr->get_competitors();
        if (is_array($comp_list)) {
            $competitors = $comp_list;
        }
    }

    // Recent published posts for competitor side-by-side comparison.
    $compare_posts = get_posts(array(
        'post_type' => array('post', 'page'),
        'post_status' => 'publish',
        'posts_per_page' => 30,
        'orderby' => 'modified',
        'order' => 'DESC',
        'no_found_rows' => true,
        'update_post_meta_cache' => false,
        'update_post_term_cache' => false,
    ));

    $can_manage_redirects = current_user_can('aiseo_manage_redirects') || current_user_can('aiseo_manage_settings');
    $can_manage_settings = current_user_can('aiseo_manage_settings');

    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only status notice after nonce-verified refresh redirect.
    $gsc_notice = isset($_GET['aiseo_gsc']) ? sanitize_key(wp_unslash($_GET['aiseo_gsc'])) : '';
?>

<div class="aiseo-monitoring">

    <?php if ($gsc_notice === 'refreshed') : ?>
        <div class="notice notice-success is-dismissible aiseo-mb-15">
            <p><?php esc_html_e('Search Console data refreshed.', 'seo-wordpress'); ?></p>
        </div>
    <?php elseif ($gsc_notice === 'refresh_failed') : ?>
        <div class="notice notice-warning is-dismissible aiseo-mb-15">
            <p><?php esc_html_e('Search Console could not refresh the report. Check the connection and property, then try again. Any available report shows the last successful refresh.', 'seo-wordpress'); ?></p>
        </div>
    <?php elseif (in_array($gsc_notice, array('report_failed', 'inspection_failed'), true)) : ?>
        <div class="notice notice-warning is-dismissible aiseo-mb-15">
            <p><?php esc_html_e('Google did not return the requested data. Verify the connected property and try again. Any previous result is labeled with its date.', 'seo-wordpress'); ?></p>
        </div>
    <?php elseif (in_array($gsc_notice, array('report_invalid', 'inspection_invalid', 'watch_invalid'), true)) : ?>
        <div class="notice notice-error is-dismissible aiseo-mb-15">
            <p><?php esc_html_e('Enter the permalink of a published page you can edit within the connected Search Console property.', 'seo-wordpress'); ?></p>
        </div>
    <?php elseif ($gsc_notice === 'scope_unavailable') : ?>
        <div class="notice notice-warning"><p><?php esc_html_e('Google returned no usable rows for this segment or period. Try 28 days or another segment. Any report below is from a previous refresh.', 'seo-wordpress'); ?></p></div>
    <?php elseif ($gsc_notice === 'report_country') : ?>
        <div class="notice notice-error is-dismissible aiseo-mb-15">
            <p><?php esc_html_e('Enter a three-letter country code.', 'seo-wordpress'); ?></p>
        </div>
    <?php elseif ($gsc_notice === 'report_expired') : ?>
        <div class="notice notice-warning is-dismissible aiseo-mb-15">
            <p><?php esc_html_e('Run the site report again to view queries for its comparison period.', 'seo-wordpress'); ?></p>
        </div>
    <?php elseif ($gsc_notice === 'watch_saved') : ?>
        <div class="notice notice-success is-dismissible aiseo-mb-15">
            <p><?php esc_html_e('Scheduled inspection list updated.', 'seo-wordpress'); ?></p>
        </div>
    <?php elseif (in_array($gsc_notice, array('watch_limit', 'watch_busy', 'watch_failed', 'inspection_quota'), true)) : ?>
        <div class="notice notice-warning is-dismissible aiseo-mb-15">
            <p>
                <?php
                $gsc_watch_notices = array(
                    'watch_limit' => __('Remove a page before adding another scheduled inspection.', 'seo-wordpress'),
                    'watch_busy' => __('Another URL Inspection operation is running. Try again shortly.', 'seo-wordpress'),
                    'watch_failed' => __('WordPress could not schedule the URL check.', 'seo-wordpress'),
                    'inspection_quota' => __('This property reached a URL Inspection limit. Try again later.', 'seo-wordpress'),
                );
                echo esc_html($gsc_watch_notices[$gsc_notice]);
                ?>
            </p>
        </div>
    <?php endif; ?>

    <div class="aiseo-subtabs" role="tablist" aria-label="<?php esc_attr_e('Monitoring tools', 'seo-wordpress'); ?>">
        <button
            type="button"
            class="aiseo-subtab is-active"
            id="aiseo-mon-tab-gsc"
            role="tab"
            aria-selected="true"
            aria-controls="aiseo-mon-panel-gsc"
            tabindex="0"
            data-panel="aiseo-mon-panel-gsc"
            data-subtab="gsc"
        >
            <span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
            <?php esc_html_e('Search Performance (GSC)', 'seo-wordpress'); ?>
        </button>
        <button
            type="button"
            class="aiseo-subtab"
            id="aiseo-mon-tab-404"
            role="tab"
            aria-selected="false"
            aria-controls="aiseo-mon-panel-404"
            tabindex="-1"
            data-panel="aiseo-mon-panel-404"
            data-subtab="404"
        >
            <span class="dashicons dashicons-warning" aria-hidden="true"></span>
            <?php esc_html_e('404 Monitor', 'seo-wordpress'); ?>
            <?php if ($monitoring['errors'] > 0) : ?>
                <span class="aiseo-badge aiseo-badge-warning"><?php echo esc_html(number_format_i18n($monitoring['errors'])); ?></span>
            <?php endif; ?>
        </button>
        <button
            type="button"
            class="aiseo-subtab"
            id="aiseo-mon-tab-backlinks"
            role="tab"
            aria-selected="false"
            aria-controls="aiseo-mon-panel-backlinks"
            tabindex="-1"
            data-panel="aiseo-mon-panel-backlinks"
            data-subtab="backlinks"
        >
            <span class="dashicons dashicons-admin-links" aria-hidden="true"></span>
            <?php esc_html_e('Backlinks', 'seo-wordpress'); ?>
        </button>
        <button
            type="button"
            class="aiseo-subtab"
            id="aiseo-mon-tab-competitors"
            role="tab"
            aria-selected="false"
            aria-controls="aiseo-mon-panel-competitors"
            tabindex="-1"
            data-panel="aiseo-mon-panel-competitors"
            data-subtab="competitors"
        >
            <span class="dashicons dashicons-groups" aria-hidden="true"></span>
            <?php esc_html_e('Competitors', 'seo-wordpress'); ?>
        </button>
    </div>

    <!-- Tab 1: Search Performance (Google Search Console) -->
    <div class="aiseo-tool-panel is-active" id="aiseo-mon-panel-gsc" role="tabpanel" aria-labelledby="aiseo-mon-tab-gsc" data-subtab-panel="gsc">
        <?php if (current_user_can('manage_options')) { require __DIR__ . '/rank-monitor.php'; } ?>
        <?php if ($gsc_connected) : ?>
            <div class="aiseo-card aiseo-mb-20">
                <div class="aiseo-card-header aiseo-card-header-flex">
                    <div>
                        <h3 class="aiseo-card-title">
                            <span class="dashicons dashicons-chart-area" aria-hidden="true"></span>
                            <?php esc_html_e('Google Search Console Performance', 'seo-wordpress'); ?>
                        </h3>
                        <?php if (is_array($gsc_summary) && !empty($gsc_summary['start']) && !empty($gsc_summary['end'])) : ?>
                            <span class="aiseo-badge aiseo-badge-info">
                                <?php
                                echo esc_html(sprintf(
                                    /* translators: 1: start date, 2: end date */
                                    __('%1$s to %2$s', 'seo-wordpress'),
                                    $gsc_summary['start'],
                                    $gsc_summary['end']
                                ));
                                ?>
                            </span>
                        <?php endif; ?>
                    </div>
                    <div class="aiseo-inline-actions">
                        <?php if (current_user_can('manage_options') && !($show_detailed && $detailed_report)) : ?>
                            <a class="button button-secondary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiseo_gsc_refresh'), 'aiseo_gsc_refresh')); ?>">
                                <span class="dashicons dashicons-update" aria-hidden="true"></span>
                                <?php esc_html_e('Refresh Data', 'seo-wordpress'); ?>
                            </a>
                        <?php endif; ?>
                        <?php if ($can_manage_settings) : ?>
                            <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-gsc')); ?>">
                                <?php esc_html_e('GSC Settings', 'seo-wordpress'); ?>
                            </a>
                        <?php endif; ?>
                    </div>
                </div>
                <div class="aiseo-card-body">
                    <?php if (current_user_can('manage_options')) : ?>
                        <?php require __DIR__ . '/search-console-controls.php'; ?>
                    <?php endif; ?>
                    <?php if (is_array($gsc_summary)) : ?>
                        <?php if ($show_detailed && isset($aiseo_scopes[$aiseo_segment])) : ?>
                            <p><strong><?php echo esc_html($aiseo_scopes[$aiseo_segment]); ?></strong>
                            <?php if ($aiseo_ai) : ?>
                                <?php esc_html_e('These clicks and impressions are already included in web totals. Google provides no individual search terms or rankings for this segment.', 'seo-wordpress'); ?>
                            <?php endif; ?></p>
                        <?php endif; ?>
                        <div class="aiseo-kpi-grid aiseo-kpi-grid-4 aiseo-mb-20">
                            <div class="aiseo-kpi-card">
                                <span class="aiseo-kpi-label"><?php esc_html_e('Total Clicks', 'seo-wordpress'); ?></span>
                                <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n((int) $gsc_summary['clicks'])); ?></strong>
                            </div>
                            <div class="aiseo-kpi-card">
                                <span class="aiseo-kpi-label"><?php esc_html_e('Total Impressions', 'seo-wordpress'); ?></span>
                                <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n((int) $gsc_summary['impressions'])); ?></strong>
                            </div>
                            <div class="aiseo-kpi-card is-good">
                                <span class="aiseo-kpi-label"><?php esc_html_e('Average CTR', 'seo-wordpress'); ?></span>
                                <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n((float) $gsc_summary['ctr'] * 100, 1)); ?>%</strong>
                            </div>
                            <?php if (!$aiseo_ai) : ?>
                            <div class="aiseo-kpi-card">
                                <span class="aiseo-kpi-label"><?php esc_html_e('Average Position', 'seo-wordpress'); ?></span>
                                <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(isset($gsc_summary['position']) ? number_format_i18n((float) $gsc_summary['position'], 1) : '—'); ?></strong>
                            </div>
                            <?php endif; ?>
                        </div>

                        <?php if ($show_detailed && $detailed_report) : ?>
                            <?php require __DIR__ . '/search-console-report.php'; ?>
                        <?php endif; ?>

                        <?php if (!$aiseo_ai) : ?>
                        <section class="aiseo-card aiseo-mb-20" aria-labelledby="aiseo-gsc-snippet-heading">
                            <div class="aiseo-card-header">
                                <h4 class="aiseo-card-title" id="aiseo-gsc-snippet-heading"><?php esc_html_e('Pages to review', 'seo-wordpress'); ?></h4>
                            </div>
                            <div class="aiseo-card-body">
                                <?php if (!isset($gsc_summary['snippet_opportunities'])) : ?>
                                    <p><?php esc_html_e('Refresh the report to find pages with room to improve their search snippets.', 'seo-wordpress'); ?></p>
                                <?php else : ?>
                                    <p><?php esc_html_e('Review pages with at least 50 impressions and a CTR below three quarters of the rate for pages in a similar position. With too few comparable pages, the review uses a 2% CTR threshold.', 'seo-wordpress'); ?></p>
                                    <?php if ($snippet_review) : ?>
                                        <div class="aiseo-table-wrap">
                                            <table class="wp-list-table widefat striped" aria-labelledby="aiseo-gsc-snippet-heading">
                                                <thead>
                                                    <tr>
                                                        <th scope="col"><?php esc_html_e('Page', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('Impressions', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('CTR', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('Avg. Pos', 'seo-wordpress'); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($snippet_review as $opportunity) : ?>
                                                        <?php
                                                        $title = get_the_title($opportunity['post_id']);
                                                        $edit_url = get_edit_post_link($opportunity['post_id'], 'raw');
                                                        ?>
                                                        <tr>
                                                            <td>
                                                                <?php if ($edit_url) : ?>
                                                                    <a href="<?php echo esc_url($edit_url); ?>">
                                                                        <span class="screen-reader-text"><?php esc_html_e('Edit', 'seo-wordpress'); ?> </span><?php echo esc_html($title !== '' ? $title : $opportunity['label']); ?>
                                                                    </a>
                                                                <?php else : ?>
                                                                    <?php echo esc_html($title !== '' ? $title : $opportunity['label']); ?>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="aiseo-num"><?php echo esc_html(number_format_i18n($opportunity['impressions'])); ?></td>
                                                            <td class="aiseo-num"><?php echo esc_html(number_format_i18n($opportunity['ctr'] * 100, 1)); ?>%
                                                                <?php if (isset($opportunity['peer_ctr'])) : ?>
                                                                    <br><small><?php echo esc_html(sprintf(/* translators: %s: click-through rate of comparable pages. */ __('Similar pages %s%%', 'seo-wordpress'), number_format_i18n(100 * $opportunity['peer_ctr'], 1))); ?></small>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="aiseo-num"><?php echo esc_html(isset($opportunity['position']) ? number_format_i18n($opportunity['position'], 1) : '—'); ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else : ?>
                                        <p class="aiseo-muted"><?php esc_html_e('No published pages matched this review in the available Search Console rows.', 'seo-wordpress'); ?></p>
                                    <?php endif; ?>
                                <?php endif; ?>
                            </div>
                        </section>

                        <?php endif; ?>
                        <div class="aiseo-dashboard-split">
                            <?php if ($aiseo_segment === 'web') : ?>
                            <!-- Top Queries -->
                            <div class="aiseo-card">
                                <div class="aiseo-card-header">
                                    <h4 class="aiseo-card-title"><?php esc_html_e('Top Queries', 'seo-wordpress'); ?></h4>
                                    <?php if ($show_detailed && !empty($detailed_report['report_id']) && !empty($detailed_report['queries'])) : ?>
                                        <a class="button button-small" href="<?php echo esc_url(AISEO_Search_Console::report_export_url($detailed_report['report_id'], 'queries', $gsc_report_mode === 'site-detailed')); ?>"><?php esc_html_e('Download queries CSV', 'seo-wordpress'); ?></a>
                                    <?php endif; ?>
                                </div>
                                <div class="aiseo-card-body">
                                    <?php if (!empty($gsc_summary['queries']) && is_array($gsc_summary['queries'])) : ?>
                                        <div class="aiseo-table-wrap">
                                            <table class="wp-list-table widefat fixed striped aiseo-gsc-table">
                                                <thead>
                                                    <tr>
                                                        <th scope="col"><?php esc_html_e('Query', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('Clicks', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('Impressions', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('Avg. Pos', 'seo-wordpress'); ?></th>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($gsc_summary['queries'] as $q_row) : ?>
                                                        <tr>
                                                            <td><?php echo esc_html(isset($q_row['label']) ? (string) $q_row['label'] : ''); ?></td>
                                                            <td class="aiseo-num"><?php echo esc_html(number_format_i18n(isset($q_row['clicks']) ? (int) $q_row['clicks'] : 0)); ?></td>
                                                            <td class="aiseo-num"><?php echo esc_html(number_format_i18n(isset($q_row['impressions']) ? (int) $q_row['impressions'] : 0)); ?></td>
                                                            <td class="aiseo-num"><?php echo esc_html(isset($q_row['position']) ? number_format_i18n((float) $q_row['position'], 1) : '—'); ?></td>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else : ?>
                                        <p class="aiseo-muted"><?php esc_html_e('No search queries recorded for this date range yet.', 'seo-wordpress'); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>

                            <?php endif; ?>
                            <!-- Top Pages -->
                            <div class="aiseo-card">
                                <div class="aiseo-card-header">
                                    <h4 class="aiseo-card-title"><?php esc_html_e('Top Pages', 'seo-wordpress'); ?></h4>
                                </div>
                                <div class="aiseo-card-body">
                                    <?php if (!empty($gsc_summary['pages']) && is_array($gsc_summary['pages'])) : ?>
                                        <div class="aiseo-table-wrap">
                                            <table class="wp-list-table widefat fixed striped aiseo-gsc-table">
                                                <thead>
                                                    <tr>
                                                        <th scope="col"><?php esc_html_e('Page', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('Clicks', 'seo-wordpress'); ?></th>
                                                        <th scope="col"><?php esc_html_e('Impressions', 'seo-wordpress'); ?></th>
                                                        <?php if (!$aiseo_ai) : ?><th scope="col"><?php esc_html_e('Avg. Pos', 'seo-wordpress'); ?></th><?php endif; ?>
                                                    </tr>
                                                </thead>
                                                <tbody>
                                                    <?php foreach ($gsc_summary['pages'] as $p_row) : ?>
                                                        <?php $page_url = isset($p_row['label']) ? (string) $p_row['label'] : ''; ?>
                                                        <tr>
                                                            <td>
                                                                <?php if (wp_parse_url($page_url, PHP_URL_HOST) && in_array(wp_parse_url($page_url, PHP_URL_SCHEME), array('http', 'https'), true)) : ?>
                                                                    <a href="<?php echo esc_url($page_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($page_url); ?></a>
                                                                <?php else : ?>
                                                                    <?php echo esc_html($page_url); ?>
                                                                <?php endif; ?>
                                                            </td>
                                                            <td class="aiseo-num"><?php echo esc_html(number_format_i18n(isset($p_row['clicks']) ? (int) $p_row['clicks'] : 0)); ?></td>
                                                            <td class="aiseo-num"><?php echo esc_html(number_format_i18n(isset($p_row['impressions']) ? (int) $p_row['impressions'] : 0)); ?></td>
                                                            <?php if (!$aiseo_ai) : ?><td class="aiseo-num"><?php echo esc_html(isset($p_row['position']) ? number_format_i18n((float) $p_row['position'], 1) : '—'); ?></td><?php endif; ?>
                                                        </tr>
                                                    <?php endforeach; ?>
                                                </tbody>
                                            </table>
                                        </div>
                                    <?php else : ?>
                                        <p class="aiseo-muted"><?php esc_html_e('No top pages recorded for this date range yet.', 'seo-wordpress'); ?></p>
                                    <?php endif; ?>
                                </div>
                            </div>
                        </div>
                    <?php else : ?>
                        <div class="aiseo-inline-callout aiseo-callout-info">
                            <div class="aiseo-callout-copy">
                                <strong><?php esc_html_e('Waiting for Search Console data', 'seo-wordpress'); ?></strong>
                                <p><?php echo esc_html($gsc_error !== '' ? $gsc_error : __('Click Refresh Data to fetch the latest 28-day Search Analytics report from Google.', 'seo-wordpress')); ?></p>
                            </div>
                            <?php if (current_user_can('manage_options')) : ?>
                                <div class="aiseo-callout-actions">
                                    <a class="button button-primary" href="<?php echo esc_url(wp_nonce_url(admin_url('admin-post.php?action=aiseo_gsc_refresh'), 'aiseo_gsc_refresh')); ?>">
                                        <?php esc_html_e('Refresh Data', 'seo-wordpress'); ?>
                                    </a>
                                </div>
                            <?php endif; ?>
                        </div>
                    <?php endif; ?>
                </div>
            </div>
        <?php else : ?>
            <div class="aiseo-card">
                <div class="aiseo-card-body">
                    <div class="aiseo-empty-state">
                        <span class="dashicons dashicons-chart-line" aria-hidden="true"></span>
                        <h3><?php esc_html_e('Connect Google Search Console', 'seo-wordpress'); ?></h3>
                        <p><?php esc_html_e('View real clicks, impressions, average CTR, average position, top queries, and top pages directly from Google Search Analytics—no invented estimates.', 'seo-wordpress'); ?></p>
                        <a class="button button-primary" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings#aiseo-settings-gsc')); ?>">
                            <?php esc_html_e('Connect Search Console in Settings', 'seo-wordpress'); ?>
                        </a>
                    </div>
                </div>
            </div>
        <?php endif; ?>
    </div>

    <!-- Tab 2: 404 Error Monitor -->
    <div class="aiseo-tool-panel" id="aiseo-mon-panel-404" role="tabpanel" aria-labelledby="aiseo-mon-tab-404" data-subtab-panel="404" hidden>
        <div class="aiseo-kpi-grid aiseo-kpi-grid-3 aiseo-mb-20">
            <div class="aiseo-kpi-card">
                <span class="aiseo-kpi-label"><?php esc_html_e('Active Redirects', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n($monitoring['redirects'])); ?></strong>
            </div>
            <div class="aiseo-kpi-card is-good">
                <span class="aiseo-kpi-label"><?php esc_html_e('Redirect Hits', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value aiseo-num"><?php echo esc_html(number_format_i18n($monitoring['hits'])); ?></strong>
            </div>
            <div class="aiseo-kpi-card<?php echo $monitoring['errors'] > 0 ? ' is-warn' : ''; ?>">
                <span class="aiseo-kpi-label"><?php esc_html_e('404 Errors Logged', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value aiseo-num" id="aiseo-404-total-count"><?php echo esc_html(number_format_i18n($monitoring['errors'])); ?></strong>
            </div>
        </div>

        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title">
                    <span class="dashicons dashicons-warning" aria-hidden="true"></span>
                    <?php esc_html_e('404 Error Log', 'seo-wordpress'); ?>
                </h3>
                <div class="aiseo-inline-actions">
                    <label class="screen-reader-text" for="aiseo-404-search"><?php esc_html_e('Filter 404 URLs', 'seo-wordpress'); ?></label>
                    <input type="search" id="aiseo-404-search" class="aiseo-inline-search" placeholder="<?php esc_attr_e('Filter 404 URLs...', 'seo-wordpress'); ?>" autocomplete="off" />
                    <?php if ($can_manage_redirects) : ?>
                        <button type="button" class="button button-secondary" id="aiseo-clear-404-log">
                            <span class="dashicons dashicons-trash" aria-hidden="true"></span>
                            <?php esc_html_e('Clear 404 Log', 'seo-wordpress'); ?>
                        </button>
                    <?php endif; ?>
                </div>
            </div>
            <div class="aiseo-card-body">
                <p class="aiseo-muted aiseo-mb-15"><?php esc_html_e('Convert broken URLs into 301 redirects inline, or manage all redirects under Technical SEO.', 'seo-wordpress'); ?></p>
                <?php if (!empty($monitoring['top_404s'])) : ?>
                    <div class="aiseo-table-wrap">
                        <table class="wp-list-table widefat fixed striped aiseo-table" id="aiseo-404-table">
                            <thead>
                                <tr>
                                    <th scope="col"><?php esc_html_e('URL', 'seo-wordpress'); ?></th>
                                    <th scope="col"><?php esc_html_e('Hits', 'seo-wordpress'); ?></th>
                                    <th scope="col"><?php esc_html_e('Last seen', 'seo-wordpress'); ?></th>
                                    <?php if ($can_manage_redirects) : ?>
                                        <th scope="col"><?php esc_html_e('Redirect to', 'seo-wordpress'); ?></th>
                                    <?php endif; ?>
                                </tr>
                            </thead>
                            <tbody id="aiseo-404-tbody">
                                <?php foreach ($monitoring['top_404s'] as $error) :
                                    $error_url = isset($error['url']) ? (string) $error['url'] : '';
                                    $last_hit = isset($error['last_hit']) ? (string) $error['last_hit'] : '';
                                    $row_hash = md5($error_url);
                                    ?>
                                    <tr data-url="<?php echo esc_attr(strtolower($error_url)); ?>">
                                        <td><code><?php echo esc_html($error_url); ?></code></td>
                                        <td class="aiseo-num"><?php echo esc_html(number_format_i18n(isset($error['hits']) ? (int) $error['hits'] : 0)); ?></td>
                                        <td class="aiseo-num"><?php echo $last_hit !== '' ? esc_html($last_hit) : '&mdash;'; ?></td>
                                        <?php if ($can_manage_redirects) : ?>
                                            <td>
                                                <div class="aiseo-inline-actions">
                                                    <label class="screen-reader-text" for="<?php echo esc_attr('aiseo-404-to-' . $row_hash); ?>"><?php esc_html_e('Redirect target', 'seo-wordpress'); ?></label>
                                                    <input type="text" class="regular-text aiseo-404-target" id="<?php echo esc_attr('aiseo-404-to-' . $row_hash); ?>" placeholder="<?php esc_attr_e('/new-page', 'seo-wordpress'); ?>" />
                                                    <button type="button" class="button button-small button-primary aiseo-404-add-redirect" data-from="<?php echo esc_attr($error_url); ?>"><?php esc_html_e('Add 301', 'seo-wordpress'); ?></button>
                                                </div>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    </div>
                <?php else : ?>
                    <div class="aiseo-empty-state" id="aiseo-404-empty">
                        <span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>
                        <h3><?php esc_html_e('No 404 errors recorded', 'seo-wordpress'); ?></h3>
                        <p><?php esc_html_e('Your site has no logged 404 errors. New broken requests will appear here automatically.', 'seo-wordpress'); ?></p>
                    </div>
                <?php endif; ?>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo 404 list</code><br>
                    <code>wp aiseo 404 suggest-redirects</code>
                </details>
            </div>
        </div>
    </div>

    <!-- Tab 3: Backlinks -->
    <div class="aiseo-tool-panel" id="aiseo-mon-panel-backlinks" role="tabpanel" aria-labelledby="aiseo-mon-tab-backlinks" data-subtab-panel="backlinks" hidden>
        <div class="aiseo-kpi-grid aiseo-kpi-grid-4 aiseo-mb-20">
            <div class="aiseo-kpi-card">
                <span class="aiseo-kpi-label"><?php esc_html_e('Tracked Backlinks', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value aiseo-num" data-bl-stat="total"><?php echo esc_html(number_format_i18n((int) $backlink_summary['total_backlinks'])); ?></strong>
            </div>
            <div class="aiseo-kpi-card is-good">
                <span class="aiseo-kpi-label"><?php esc_html_e('Active', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value aiseo-num" data-bl-stat="active"><?php echo esc_html(number_format_i18n((int) $backlink_summary['active'])); ?></strong>
            </div>
            <div class="aiseo-kpi-card is-warn">
                <span class="aiseo-kpi-label"><?php esc_html_e('Lost', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value aiseo-num" data-bl-stat="lost"><?php echo esc_html(number_format_i18n((int) $backlink_summary['lost'])); ?></strong>
            </div>
            <div class="aiseo-kpi-card">
                <span class="aiseo-kpi-label"><?php esc_html_e('Broken', 'seo-wordpress'); ?></span>
                <strong class="aiseo-kpi-value aiseo-num" data-bl-stat="broken"><?php echo esc_html(number_format_i18n((int) $backlink_summary['broken'])); ?></strong>
            </div>
        </div>

        <?php if ($can_manage_settings) : ?>
        <div class="aiseo-card aiseo-mb-20">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Add Backlink to Monitor', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p class="aiseo-muted aiseo-mb-15"><?php esc_html_e('Record referring pages and verify whether your link is still live using safe HTTP checks.', 'seo-wordpress'); ?></p>
                <form id="aiseo-backlink-form" class="aiseo-form">
                    <div class="aiseo-form-row-2">
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-backlink-source"><?php esc_html_e('Source URL (Referring Page)', 'seo-wordpress'); ?></label>
                            <input type="url" id="aiseo-backlink-source" name="source_url" class="large-text" placeholder="https://referring-site.com/article" required />
                        </div>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-backlink-target"><?php esc_html_e('Target URL (Your Page)', 'seo-wordpress'); ?></label>
                            <input type="url" id="aiseo-backlink-target" name="target_url" class="large-text" value="<?php echo esc_url(home_url('/')); ?>" required />
                        </div>
                    </div>
                    <div class="aiseo-form-row-2">
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-backlink-anchor"><?php esc_html_e('Anchor Text (Optional)', 'seo-wordpress'); ?></label>
                            <input type="text" id="aiseo-backlink-anchor" name="anchor_text" class="regular-text" placeholder="<?php esc_attr_e('e.g., WordPress SEO guide', 'seo-wordpress'); ?>" />
                        </div>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-backlink-follow"><?php esc_html_e('Link Type', 'seo-wordpress'); ?></label>
                            <select id="aiseo-backlink-follow" name="follow" class="regular-text">
                                <option value="1" selected><?php esc_html_e('Dofollow', 'seo-wordpress'); ?></option>
                                <option value="0"><?php esc_html_e('Nofollow', 'seo-wordpress'); ?></option>
                            </select>
                        </div>
                    </div>
                    <button type="submit" class="button button-primary">
                        <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                        <?php esc_html_e('Add Backlink', 'seo-wordpress'); ?>
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title"><?php esc_html_e('Tracked Backlinks', 'seo-wordpress'); ?></h3>
                <?php if ($can_manage_settings) : ?>
                <div class="aiseo-inline-actions">
                    <button type="button" class="button button-secondary" id="aiseo-backlinks-check-all">
                        <span class="dashicons dashicons-update" aria-hidden="true"></span>
                        <?php esc_html_e('Check All', 'seo-wordpress'); ?>
                    </button>
                    <button type="button" class="button button-secondary" id="aiseo-backlinks-disavow">
                        <span class="dashicons dashicons-download" aria-hidden="true"></span>
                        <?php esc_html_e('Export Disavow', 'seo-wordpress'); ?>
                    </button>
                </div>
                <?php endif; ?>
            </div>
            <div class="aiseo-card-body">
                <div class="aiseo-table-wrap">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Source URL', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Target URL', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Anchor', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Type', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Status', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Last Checked', 'seo-wordpress'); ?></th>
                                <?php if ($can_manage_settings) : ?>
                                    <th scope="col"><?php esc_html_e('Actions', 'seo-wordpress'); ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody id="aiseo-backlinks-tbody">
                            <?php if (!empty($backlinks)) : ?>
                                <?php foreach ($backlinks as $bl) : ?>
                                    <?php
                                    $bl_id = isset($bl['id']) ? (string) $bl['id'] : '';
                                    $bl_source = isset($bl['source_url']) ? (string) $bl['source_url'] : '';
                                    $bl_target = isset($bl['target_url']) ? (string) $bl['target_url'] : '';
                                    $bl_anchor = isset($bl['anchor_text']) ? (string) $bl['anchor_text'] : '';
                                    $bl_follow = !empty($bl['follow']);
                                    $bl_status = isset($bl['status']) ? (string) $bl['status'] : 'active';
                                    $bl_checked = isset($bl['last_checked']) ? (string) $bl['last_checked'] : '';
                                    $status_badge = $bl_status === 'active' ? 'aiseo-badge-success' : ($bl_status === 'lost' ? 'aiseo-badge-warning' : 'aiseo-badge-error');
                                    ?>
                                    <tr data-backlink-id="<?php echo esc_attr($bl_id); ?>">
                                        <td>
                                            <a href="<?php echo esc_url($bl_source); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($bl_source); ?></a>
                                        </td>
                                        <td>
                                            <a href="<?php echo esc_url($bl_target); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($bl_target); ?></a>
                                        </td>
                                        <td><?php echo $bl_anchor !== '' ? esc_html($bl_anchor) : '&mdash;'; ?></td>
                                        <td>
                                            <span class="aiseo-badge aiseo-badge-info"><?php echo $bl_follow ? esc_html__('Dofollow', 'seo-wordpress') : esc_html__('Nofollow', 'seo-wordpress'); ?></span>
                                        </td>
                                        <td>
                                            <span class="aiseo-badge <?php echo esc_attr($status_badge); ?> aiseo-bl-status"><?php echo esc_html(ucfirst($bl_status)); ?></span>
                                        </td>
                                        <td class="aiseo-num aiseo-bl-checked"><?php echo $bl_checked !== '' ? esc_html($bl_checked) : '&mdash;'; ?></td>
                                        <?php if ($can_manage_settings) : ?>
                                            <td class="aiseo-inline-actions">
                                                <button type="button" class="button button-small aiseo-backlink-check" data-id="<?php echo esc_attr($bl_id); ?>"><?php esc_html_e('Check', 'seo-wordpress'); ?></button>
                                                <button type="button" class="button button-small aiseo-backlink-remove" data-id="<?php echo esc_attr($bl_id); ?>"><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr class="aiseo-empty-row">
                                    <td colspan="<?php echo $can_manage_settings ? '7' : '6'; ?>" class="aiseo-muted"><?php esc_html_e('No backlinks tracked yet. Add a referring URL above to start monitoring.', 'seo-wordpress'); ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo backlink add --source="https://example.com" --target="<?php echo esc_html(home_url('/')); ?>"</code><br>
                    <code>wp aiseo backlink check --id=ID</code>
                </details>
            </div>
        </div>
    </div>

    <!-- Tab 4: Competitors -->
    <div class="aiseo-tool-panel" id="aiseo-mon-panel-competitors" role="tabpanel" aria-labelledby="aiseo-mon-tab-competitors" data-subtab-panel="competitors" hidden>
        <?php if ($can_manage_settings) : ?>
        <div class="aiseo-card aiseo-mb-20">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Add Competitor Page', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p class="aiseo-muted aiseo-mb-15"><?php esc_html_e('Fetch a public competitor URL to inspect its title, meta description, heading structure, word count, and schema markup.', 'seo-wordpress'); ?></p>
                <form id="aiseo-competitor-form" class="aiseo-form">
                    <div class="aiseo-form-row-2">
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-competitor-url"><?php esc_html_e('Competitor URL', 'seo-wordpress'); ?></label>
                            <input type="url" id="aiseo-competitor-url" name="url" class="large-text" placeholder="https://competitor.com/guide" required />
                        </div>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo-competitor-name"><?php esc_html_e('Competitor Name (Optional)', 'seo-wordpress'); ?></label>
                            <input type="text" id="aiseo-competitor-name" name="name" class="regular-text" placeholder="<?php esc_attr_e('e.g., Competitor Guide', 'seo-wordpress'); ?>" />
                        </div>
                    </div>
                    <button type="submit" class="button button-primary">
                        <span class="dashicons dashicons-plus" aria-hidden="true"></span>
                        <?php esc_html_e('Add Competitor', 'seo-wordpress'); ?>
                    </button>
                </form>
            </div>
        </div>
        <?php endif; ?>

        <div class="aiseo-card">
            <div class="aiseo-card-header aiseo-card-header-flex">
                <h3 class="aiseo-card-title"><?php esc_html_e('Tracked Competitors', 'seo-wordpress'); ?></h3>
                <?php if ($can_manage_settings) : ?>
                <div class="aiseo-inline-actions">
                    <label for="aiseo-competitor-compare-post" class="aiseo-muted"><?php esc_html_e('Compare with:', 'seo-wordpress'); ?></label>
                    <select id="aiseo-competitor-compare-post">
                        <option value=""><?php esc_html_e('Homepage (site default)', 'seo-wordpress'); ?></option>
                        <?php foreach ($compare_posts as $cp) : ?>
                            <option value="<?php echo esc_attr((string) $cp->ID); ?>">
                                <?php echo esc_html($cp->post_title !== '' ? $cp->post_title : __('(no title)', 'seo-wordpress')); ?>
                            </option>
                        <?php endforeach; ?>
                    </select>
                </div>
                <?php endif; ?>
            </div>
            <div class="aiseo-card-body">
                <div class="aiseo-table-wrap">
                    <table class="wp-list-table widefat fixed striped">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('Name', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('URL', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Last Analyzed', 'seo-wordpress'); ?></th>
                                <?php if ($can_manage_settings) : ?>
                                    <th scope="col"><?php esc_html_e('Actions', 'seo-wordpress'); ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody id="aiseo-competitors-tbody">
                            <?php if (!empty($competitors)) : ?>
                                <?php foreach ($competitors as $comp) : ?>
                                    <?php
                                    $comp_id = isset($comp['id']) ? (string) $comp['id'] : '';
                                    $comp_name = isset($comp['name']) ? (string) $comp['name'] : '';
                                    $comp_url = isset($comp['url']) ? (string) $comp['url'] : '';
                                    $comp_analyzed = !empty($comp['last_analyzed']) ? (string) $comp['last_analyzed'] : '';
                                    ?>
                                    <tr data-competitor-id="<?php echo esc_attr($comp_id); ?>">
                                        <td><strong><?php echo esc_html($comp_name); ?></strong></td>
                                        <td>
                                            <a href="<?php echo esc_url($comp_url); ?>" target="_blank" rel="noopener noreferrer"><?php echo esc_html($comp_url); ?></a>
                                        </td>
                                        <td class="aiseo-num aiseo-comp-analyzed"><?php echo $comp_analyzed !== '' ? esc_html($comp_analyzed) : esc_html__('Not analyzed yet', 'seo-wordpress'); ?></td>
                                        <?php if ($can_manage_settings) : ?>
                                            <td class="aiseo-inline-actions">
                                                <button type="button" class="button button-small button-primary aiseo-competitor-analyze" data-id="<?php echo esc_attr($comp_id); ?>"><?php esc_html_e('Analyze', 'seo-wordpress'); ?></button>
                                                <button type="button" class="button button-small aiseo-competitor-compare" data-id="<?php echo esc_attr($comp_id); ?>"><?php esc_html_e('Compare', 'seo-wordpress'); ?></button>
                                                <button type="button" class="button button-small aiseo-competitor-remove" data-id="<?php echo esc_attr($comp_id); ?>"><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                                            </td>
                                        <?php endif; ?>
                                    </tr>
                                <?php endforeach; ?>
                            <?php else : ?>
                                <tr class="aiseo-empty-row">
                                    <td colspan="<?php echo $can_manage_settings ? '4' : '3'; ?>" class="aiseo-muted"><?php esc_html_e('No competitors tracked yet. Add a competitor URL above to compare on-page SEO.', 'seo-wordpress'); ?></td>
                                </tr>
                            <?php endif; ?>
                        </tbody>
                    </table>
                </div>

                <!-- Side-by-side comparison drawer -->
                <div id="aiseo-competitor-compare-drawer" class="aiseo-result-box aiseo-mt-20" aria-live="polite" hidden></div>

                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI command', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo competitor analyze "https://example.com"</code>
                </details>
            </div>
        </div>
    </div>

</div>
<?php
}
aiseo_render_monitoring_view();

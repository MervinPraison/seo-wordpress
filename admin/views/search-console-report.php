<?php
/**
 * Detailed Search Console tables rendered from the current cached report.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

$aiseo_ai = ($detailed_report['filters']['scope'] ?? '') === 'generativeAi';
$aiseo_breakdowns = array(
    'date' => array(__('Daily figures for the current period', 'seo-wordpress'), __('Date', 'seo-wordpress')),
    'previous_date' => array(__('Daily figures for the previous period', 'seo-wordpress'), __('Date', 'seo-wordpress')),
    'device' => array(__('Device breakdown', 'seo-wordpress'), __('Device', 'seo-wordpress')),
    'country' => array(__('Top 30 countries by clicks', 'seo-wordpress'), __('Country code', 'seo-wordpress')),
);
$aiseo_previous_period = $detailed_report['previous'];
$aiseo_change_number = static function ($value, $signed = false) {
    return $value === null ? '—' : (($signed && $value > 0 ? '+' : '') . number_format_i18n($value));
};
?>
<section aria-labelledby="aiseo-gsc-comparison-heading" class="aiseo-card aiseo-card-body aiseo-mb-15">
    <h4 class="aiseo-card-title" id="aiseo-gsc-comparison-heading"><?php esc_html_e('Compare with the previous period', 'seo-wordpress'); ?></h4>
    <?php if (is_array($aiseo_previous_period)) : ?>
        <p>
            <?php
            printf(
                /* translators: 1: start date of the previous period, 2: end date. */
                esc_html__('Previous period: %1$s to %2$s', 'seo-wordpress'),
                esc_html($aiseo_previous_period['start']),
                esc_html($aiseo_previous_period['end'])
            );
            ?>
        </p>
        <div class="aiseo-table-wrap">
            <table class="wp-list-table widefat striped" aria-labelledby="aiseo-gsc-comparison-heading">
                <thead><tr>
                    <th scope="col"><?php esc_html_e('Metric', 'seo-wordpress'); ?></th>
                    <th scope="col"><?php esc_html_e('Current period', 'seo-wordpress'); ?></th>
                    <th scope="col"><?php esc_html_e('Previous period', 'seo-wordpress'); ?></th>
                </tr></thead>
                <tbody>
                    <tr>
                        <th scope="row"><?php esc_html_e('Clicks', 'seo-wordpress'); ?></th>
                        <td><?php echo esc_html(number_format_i18n($detailed_report['clicks'])); ?></td>
                        <td><?php echo esc_html(number_format_i18n($aiseo_previous_period['clicks'])); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('Impressions', 'seo-wordpress'); ?></th>
                        <td><?php echo esc_html(number_format_i18n($detailed_report['impressions'])); ?></td>
                        <td><?php echo esc_html(number_format_i18n($aiseo_previous_period['impressions'])); ?></td>
                    </tr>
                    <tr>
                        <th scope="row"><?php esc_html_e('CTR', 'seo-wordpress'); ?></th>
                        <td><?php echo esc_html(number_format_i18n($detailed_report['ctr'] * 100, 1)); ?>%</td>
                        <td><?php echo esc_html(number_format_i18n($aiseo_previous_period['ctr'] * 100, 1)); ?>%</td>
                    </tr>
                    <?php if (!$aiseo_ai) : ?><tr>
                        <th scope="row"><?php esc_html_e('Average position', 'seo-wordpress'); ?></th>
                        <td><?php echo esc_html($detailed_report['impressions'] && isset($detailed_report['position']) ? number_format_i18n($detailed_report['position'], 1) : '—'); ?></td>
                        <td><?php echo esc_html($aiseo_previous_period['impressions'] && isset($aiseo_previous_period['position']) ? number_format_i18n($aiseo_previous_period['position'], 1) : '—'); ?></td>
                    </tr><?php endif; ?>
                </tbody>
            </table>
        </div>
    <?php else : ?>
        <p><?php esc_html_e('Google did not return a comparison for this refresh.', 'seo-wordpress'); ?></p>
    <?php endif; ?>
</section>

<?php if (!empty($detailed_report['date']) || !empty($detailed_report['previous_date'])) : ?>
    <?php require AISEO_PLUGIN_DIR . 'admin/views/search-console-trends.php'; ?>
    <?php if (!empty($detailed_report['filters']['page']) && is_callable(array('AISEO_Editorial_History', 'trend_markers'))) {
        AISEO_Editorial_History::trend_markers($detailed_report['filters']['page']);
    } ?>
<?php endif; ?>

<?php require __DIR__ . '/search-console-actions.php'; ?>

<?php if (array_key_exists('page_changes', $detailed_report)) : ?>
    <section id="aiseo-gsc-page-changes" aria-labelledby="aiseo-gsc-page-changes-heading" class="aiseo-card aiseo-card-body aiseo-mb-15">
        <h4 class="aiseo-card-title" id="aiseo-gsc-page-changes-heading"><?php esc_html_e('Page gains and losses', 'seo-wordpress'); ?></h4>
        <?php if (is_array($detailed_report['page_changes']) && $detailed_report['page_changes']) : ?>
            <?php
            // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Sorting and paging read only a cached report.
            $aiseo_change_sort = isset($_GET['gsc_sort']) ? sanitize_key(wp_unslash($_GET['gsc_sort'])) : 'gains';
            $aiseo_change_page = isset($_GET['gsc_paged']) ? max(1, absint(wp_unslash($_GET['gsc_paged']))) : 1;
            // phpcs:enable WordPress.Security.NonceVerification.Recommended
            $aiseo_change_sorts = array(
                'gains' => __('Biggest click gains', 'seo-wordpress'),
                'losses' => __('Biggest click losses', 'seo-wordpress'),
                'impression-gains' => __('Biggest impression gains', 'seo-wordpress'),
                'impression-losses' => __('Biggest impression losses', 'seo-wordpress'),
                'clicks' => __('Most current clicks', 'seo-wordpress'),
            );
            $aiseo_change_sort = isset($aiseo_change_sorts[$aiseo_change_sort]) ? $aiseo_change_sort : 'gains';
            $aiseo_sorted_pages = AISEO_Search_Console::sort_page_changes($detailed_report['page_changes'], $aiseo_change_sort);
            $aiseo_change_page_count = (int) ceil(count($aiseo_sorted_pages) / 15);
            $aiseo_change_page = min($aiseo_change_page, $aiseo_change_page_count);
            $aiseo_page_rows = array_slice($aiseo_sorted_pages, ($aiseo_change_page - 1) * 15, 15);
            $aiseo_change_url = add_query_arg(array('page' => 'aiseo', 'tab' => 'monitoring', 'gsc_report' => 'site-detailed', 'gsc_sort' => $aiseo_change_sort), admin_url('admin.php'));
            ?>
            <p><?php esc_html_e('A dash means Google did not return that page for one or both periods.', 'seo-wordpress'); ?></p>
            <form class="aiseo-inline-actions aiseo-mb-15" method="get" action="<?php echo esc_url(admin_url('admin.php') . '#aiseo-gsc-page-changes'); ?>">
                <input type="hidden" name="page" value="aiseo">
                <input type="hidden" name="tab" value="monitoring">
                <input type="hidden" name="gsc_report" value="site-detailed">
                <label for="aiseo-gsc-change-sort"><?php esc_html_e('Sort pages', 'seo-wordpress'); ?></label>
                <select id="aiseo-gsc-change-sort" name="gsc_sort">
                    <?php foreach ($aiseo_change_sorts as $aiseo_sort_key => $aiseo_sort_name) : ?>
                        <option value="<?php echo esc_attr($aiseo_sort_key); ?>" <?php selected($aiseo_change_sort, $aiseo_sort_key); ?>><?php echo esc_html($aiseo_sort_name); ?></option>
                    <?php endforeach; ?>
                </select>
                <button class="button" type="submit"><?php esc_html_e('Sort', 'seo-wordpress'); ?></button>
                <?php if (!empty($detailed_report['report_id'])) : ?>
                    <a class="button" href="<?php echo esc_url(AISEO_Search_Console::report_export_url($detailed_report['report_id'], 'page-changes', $gsc_report_mode === 'site-detailed', $aiseo_change_sort)); ?>"><?php esc_html_e('Download page changes CSV', 'seo-wordpress'); ?></a>
                <?php endif; ?>
            </form>
            <div class="aiseo-table-wrap">
                <table class="widefat striped" aria-labelledby="aiseo-gsc-page-changes-heading">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e('Page', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Current clicks', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Previous clicks', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Click change', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Impression change', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Action', 'seo-wordpress'); ?></th>
                    </tr></thead>
                    <tbody>
                    <?php foreach ($aiseo_page_rows as $aiseo_page_row) : ?>
                        <tr>
                            <th scope="row"><?php echo esc_html($aiseo_page_row['url']); ?></th>
                            <td><?php echo esc_html($aiseo_change_number($aiseo_page_row['clicks'])); ?></td>
                            <td><?php echo esc_html($aiseo_change_number($aiseo_page_row['previous_clicks'])); ?></td>
                            <td><?php echo esc_html($aiseo_change_number($aiseo_page_row['click_change'], true)); ?></td>
                            <td><?php echo esc_html($aiseo_change_number($aiseo_page_row['impression_change'], true)); ?></td>
                            <td>
                                <?php if (($detailed_report['filters']['scope'] ?? 'web') === 'web' && $gsc->can_query_page($aiseo_page_row['url'])) : ?>
                                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                        <input type="hidden" name="action" value="aiseo_gsc_report">
                                        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('aiseo_gsc_report')); ?>">
                                        <input type="hidden" name="site_query" value="<?php echo esc_attr($detailed_report['report_id']); ?>">
                                        <input type="hidden" name="page_url" value="<?php echo esc_attr($aiseo_page_row['url']); ?>">
                                        <button class="button" type="submit" aria-label="<?php echo esc_attr(sprintf(/* translators: %s: page URL. */ __('View queries for %s', 'seo-wordpress'), $aiseo_page_row['url'])); ?>"><?php esc_html_e('View queries', 'seo-wordpress'); ?></button>
                                    </form>
                                <?php endif; ?>
                            </td>
                        </tr>
                    <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
            <?php if ($aiseo_change_page_count > 1) : ?>
                <nav class="aiseo-inline-actions aiseo-mt-15" aria-label="<?php esc_attr_e('Page comparison results', 'seo-wordpress'); ?>">
                    <?php if ($aiseo_change_page > 1) : ?>
                        <a class="button" href="<?php echo esc_url(add_query_arg('gsc_paged', $aiseo_change_page - 1, $aiseo_change_url) . '#aiseo-gsc-page-changes'); ?>"><?php esc_html_e('Previous', 'seo-wordpress'); ?></a>
                    <?php endif; ?>
                    <span><?php echo esc_html(sprintf(/* translators: 1: current page, 2: total pages. */ __('Page %1$d of %2$d', 'seo-wordpress'), $aiseo_change_page, $aiseo_change_page_count)); ?></span>
                    <?php if ($aiseo_change_page < $aiseo_change_page_count) : ?>
                        <a class="button" href="<?php echo esc_url(add_query_arg('gsc_paged', $aiseo_change_page + 1, $aiseo_change_url) . '#aiseo-gsc-page-changes'); ?>"><?php esc_html_e('Next', 'seo-wordpress'); ?></a>
                    <?php endif; ?>
                </nav>
            <?php endif; ?>
        <?php else : ?>
            <p><?php echo esc_html($detailed_report['page_changes'] === null ? __('Google did not return the previous page sample.', 'seo-wordpress') : __('Google did not return pages for these filters.', 'seo-wordpress')); ?></p>
        <?php endif; ?>
    </section>
<?php endif; ?>

<?php if (array_key_exists('query_changes', $detailed_report)) : ?>
    <details class="aiseo-card aiseo-card-body aiseo-mb-15">
        <summary id="aiseo-gsc-query-changes"><?php esc_html_e('Query gains and losses', 'seo-wordpress'); ?></summary>
        <?php if ($detailed_report['query_changes']) : ?>
            <p><?php esc_html_e('Compare returned queries for each period, ordered by the size of the click change. A dash means Google omitted the query from that period’s sample.', 'seo-wordpress'); ?></p>
            <p><a class="button" href="<?php echo esc_url(AISEO_Search_Console::report_export_url($detailed_report['report_id'], 'query-changes', $gsc_report_mode === 'site-detailed', 'movement')); ?>"><?php esc_html_e('Download query changes CSV', 'seo-wordpress'); ?></a></p>
            <div class="aiseo-table-wrap">
                <table class="widefat striped" aria-labelledby="aiseo-gsc-query-changes">
                    <thead><tr>
                        <th scope="col"><?php esc_html_e('Query', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Current clicks', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Previous clicks', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Click change', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Impression change', 'seo-wordpress'); ?></th>
                    </tr></thead>
                    <tbody>
                        <?php foreach (AISEO_Search_Console::sort_changes($detailed_report['query_changes'], 'query', 'movement') as $aiseo_query_row) : ?>
                            <tr>
                                <th scope="row"><?php echo esc_html($aiseo_query_row['query']); ?></th>
                                <td><?php echo esc_html($aiseo_change_number($aiseo_query_row['clicks'])); ?></td>
                                <td><?php echo esc_html($aiseo_change_number($aiseo_query_row['previous_clicks'])); ?></td>
                                <td><?php echo esc_html($aiseo_change_number($aiseo_query_row['click_change'], true)); ?></td>
                                <td><?php echo esc_html($aiseo_change_number($aiseo_query_row['impression_change'], true)); ?></td>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php else : ?>
            <p><?php echo esc_html($detailed_report['query_changes'] === null ? __('Google did not return the previous query sample.', 'seo-wordpress') : __('Google did not return queries for these filters.', 'seo-wordpress')); ?></p>
        <?php endif; ?>
    </details>
<?php endif; ?>

<?php foreach ($aiseo_breakdowns as $aiseo_dimension => $aiseo_labels) : ?>
    <?php if (!array_key_exists($aiseo_dimension, $detailed_report)) { continue; } ?>
    <?php $aiseo_breakdown_rows = $detailed_report[$aiseo_dimension]; ?>
    <details class="aiseo-card aiseo-card-body aiseo-mb-15">
        <summary id="<?php echo esc_attr('aiseo-gsc-breakdown-' . $aiseo_dimension); ?>"><?php echo esc_html($aiseo_labels[0]); ?></summary>
        <?php if ($aiseo_breakdown_rows) : ?>
            <?php if ($aiseo_dimension !== 'previous_date' && !empty($detailed_report['report_id'])) : ?>
                <p><a class="button button-small" href="<?php echo esc_url(AISEO_Search_Console::report_export_url($detailed_report['report_id'], $aiseo_dimension, $gsc_report_mode === 'site-detailed')); ?>"><?php esc_html_e('Download CSV', 'seo-wordpress'); ?></a></p>
            <?php endif; ?>
            <div class="aiseo-table-wrap aiseo-mt-15">
                <table class="wp-list-table widefat striped" aria-labelledby="<?php echo esc_attr('aiseo-gsc-breakdown-' . $aiseo_dimension); ?>">
                    <thead><tr>
                        <th scope="col"><?php echo esc_html($aiseo_labels[1]); ?></th>
                        <th scope="col"><?php esc_html_e('Clicks', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('Impressions', 'seo-wordpress'); ?></th>
                        <th scope="col"><?php esc_html_e('CTR', 'seo-wordpress'); ?></th>
                        <?php if (!$aiseo_ai) : ?><th scope="col"><?php esc_html_e('Avg. position', 'seo-wordpress'); ?></th><?php endif; ?>
                    </tr></thead>
                    <tbody>
                        <?php foreach ($aiseo_breakdown_rows as $aiseo_metric_row) : ?>
                            <tr>
                                <th scope="row"><?php echo esc_html($aiseo_dimension === 'country' ? strtoupper($aiseo_metric_row['label']) : ($aiseo_device_labels[strtolower($aiseo_metric_row['label'])] ?? $aiseo_metric_row['label'])); ?></th>
                                <td><?php echo esc_html(number_format_i18n($aiseo_metric_row['clicks'])); ?></td>
                                <td><?php echo esc_html(number_format_i18n($aiseo_metric_row['impressions'])); ?></td>
                                <td><?php echo esc_html(number_format_i18n($aiseo_metric_row['ctr'] * 100, 1)); ?>%</td>
                                <?php if (!$aiseo_ai) : ?><td><?php echo esc_html(isset($aiseo_metric_row['position']) ? number_format_i18n($aiseo_metric_row['position'], 1) : '—'); ?></td><?php endif; ?>
                            </tr>
                        <?php endforeach; ?>
                    </tbody>
                </table>
            </div>
        <?php elseif ($aiseo_breakdown_rows === null) : ?>
            <p><?php esc_html_e('This breakdown was unavailable when the report ran.', 'seo-wordpress'); ?></p>
        <?php else : ?>
            <p><?php esc_html_e('Google returned no rows for these filters.', 'seo-wordpress'); ?></p>
        <?php endif; ?>
    </details>
<?php endforeach; ?>

<details class="aiseo-card aiseo-card-body aiseo-mb-20">
    <summary id="aiseo-gsc-sitemaps"><?php esc_html_e('Submitted sitemaps', 'seo-wordpress'); ?></summary>
    <?php if ($detailed_report['sitemaps']) : ?>
        <div class="aiseo-table-wrap aiseo-mt-15">
            <table class="wp-list-table widefat striped" aria-labelledby="aiseo-gsc-sitemaps">
                <thead><tr>
                    <th scope="col"><?php esc_html_e('Sitemap', 'seo-wordpress'); ?></th>
                    <th scope="col"><?php esc_html_e('Last read by Google', 'seo-wordpress'); ?></th>
                    <th scope="col"><?php esc_html_e('Errors', 'seo-wordpress'); ?></th>
                    <th scope="col"><?php esc_html_e('Warnings', 'seo-wordpress'); ?></th>
                </tr></thead>
                <tbody>
                    <?php foreach ($detailed_report['sitemaps'] as $aiseo_sitemap_row) : ?>
                        <?php $aiseo_last_read = $aiseo_sitemap_row['last_downloaded'] ? strtotime($aiseo_sitemap_row['last_downloaded']) : false; ?>
                        <tr>
                            <th scope="row"><a href="<?php echo esc_url($aiseo_sitemap_row['url']); ?>"><?php echo esc_html($aiseo_sitemap_row['url']); ?></a></th>
                            <td><?php echo esc_html($aiseo_sitemap_row['pending'] ? __('Pending', 'seo-wordpress') : ($aiseo_last_read ? wp_date(get_option('date_format'), $aiseo_last_read) : '—')); ?></td>
                            <td><?php echo esc_html(number_format_i18n($aiseo_sitemap_row['errors'])); ?></td>
                            <td><?php echo esc_html(number_format_i18n($aiseo_sitemap_row['warnings'])); ?></td>
                        </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php elseif ($detailed_report['sitemaps'] === null) : ?>
        <p><?php esc_html_e('Google could not return the sitemap list.', 'seo-wordpress'); ?></p>
    <?php else : ?>
        <p><?php esc_html_e('Google returned no submitted sitemaps for this property.', 'seo-wordpress'); ?></p>
    <?php endif; ?>
</details>

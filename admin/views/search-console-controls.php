<?php
/**
 * Search Console report and inspection controls.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

$aiseo_gsc_filters = $detailed_report['filters'] ?? AISEO_Search_Console::report_filters(array());
$aiseo_scopes = array(
    'web' => __('Web search (all)', 'seo-wordpress'),
    'generativeAi' => __('Google AI search features', 'seo-wordpress'),
    'BRANDED' => __('Branded searches', 'seo-wordpress'),
    'NON_BRANDED' => __('Non-branded searches', 'seo-wordpress'),
);
$aiseo_device_labels = array(
    'desktop' => __('Desktop', 'seo-wordpress'),
    'mobile' => __('Mobile', 'seo-wordpress'),
    'tablet' => __('Tablet', 'seo-wordpress'),
);
?>
<details class="aiseo-card aiseo-card-body aiseo-mb-15"<?php echo $show_detailed ? ' open' : ''; ?>>
    <summary><?php esc_html_e('Detailed performance report', 'seo-wordpress'); ?></summary>
    <form class="aiseo-form aiseo-mt-15" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="aiseo_gsc_report">
        <?php wp_nonce_field('aiseo_gsc_report'); ?>
        <div class="aiseo-form-group">
            <label class="aiseo-form-label" for="aiseo-gsc-scope"><?php esc_html_e('Search segment', 'seo-wordpress'); ?></label>
            <select name="scope" id="aiseo-gsc-scope">
                <?php foreach ($aiseo_scopes as $aiseo_scope => $aiseo_scope_label) : ?>
                    <option value="<?php echo esc_attr($aiseo_scope); ?>" <?php selected($aiseo_gsc_filters['scope'] ?? 'web', $aiseo_scope); ?>><?php echo esc_html($aiseo_scope_label); ?></option>
                <?php endforeach; ?>
            </select>
            <small><?php esc_html_e('Brand filters require an eligible top-level property. Google AI activity is included in web totals.', 'seo-wordpress'); ?></small>
        </div>
        <div class="aiseo-form-row-2">
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo-gsc-days"><?php esc_html_e('Reporting period', 'seo-wordpress'); ?></label>
                <select name="days" id="aiseo-gsc-days">
                    <option value="28" <?php selected($aiseo_gsc_filters['days'], 28); ?>><?php esc_html_e('28 days', 'seo-wordpress'); ?></option>
                    <option value="90" <?php selected($aiseo_gsc_filters['days'], 90); ?>><?php esc_html_e('90 days', 'seo-wordpress'); ?></option>
                </select>
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo-gsc-device"><?php esc_html_e('Device', 'seo-wordpress'); ?></label>
                <select name="device" id="aiseo-gsc-device">
                    <option value=""><?php esc_html_e('All devices', 'seo-wordpress'); ?></option>
                    <?php foreach ($aiseo_device_labels as $aiseo_device => $aiseo_device_label) : ?>
                        <option value="<?php echo esc_attr($aiseo_device); ?>" <?php selected($aiseo_gsc_filters['device'], $aiseo_device); ?>><?php echo esc_html($aiseo_device_label); ?></option>
                    <?php endforeach; ?>
                </select>
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo-gsc-country"><?php esc_html_e('Country code', 'seo-wordpress'); ?></label>
                <input type="text" name="country" id="aiseo-gsc-country" pattern="[A-Za-z]{3}" maxlength="3" size="5" placeholder="GBR" aria-describedby="aiseo-gsc-country-help" value="<?php echo esc_attr(strtoupper($aiseo_gsc_filters['country'])); ?>">
                <small id="aiseo-gsc-country-help"><?php esc_html_e('Enter a three-letter country code or leave blank for all countries.', 'seo-wordpress'); ?></small>
            </div>
            <div class="aiseo-form-group">
                <label class="aiseo-form-label" for="aiseo-gsc-page"><?php esc_html_e('Page permalink (optional)', 'seo-wordpress'); ?></label>
                <input type="url" class="large-text" name="page_url" id="aiseo-gsc-page" value="<?php echo esc_attr($aiseo_gsc_filters['page'] ?? ''); ?>">
            </div>
        </div>
        <p><label><input type="checkbox" name="expanded" value="1" <?php checked(!empty($aiseo_gsc_filters['expanded'])); ?>>
            <?php esc_html_e('Expand the sample and check for competing pages in all web searches. Uses up to six additional Google requests.', 'seo-wordpress'); ?></label></p>
        <div class="aiseo-inline-actions">
            <button type="submit" class="button button-primary"><?php esc_html_e('Run report', 'seo-wordpress'); ?></button>
            <?php if ($show_detailed) : ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=monitoring')); ?>"><?php esc_html_e('Back to site overview', 'seo-wordpress'); ?></a>
                <?php if ($aiseo_gsc_filters['page'] !== '' && $gsc->detailed_report(null, true)) : ?>
                    <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=monitoring&gsc_report=site-detailed')); ?>"><?php esc_html_e('Back to page changes', 'seo-wordpress'); ?></a>
                <?php endif; ?>
            <?php elseif ($detailed_report) : ?>
                <a href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=monitoring&gsc_report=detailed')); ?>"><?php esc_html_e('Open last detailed report', 'seo-wordpress'); ?></a>
            <?php endif; ?>
        </div>
    </form>
</details>

<?php
$aiseo_watched_pages = $gsc->watched_pages();
$aiseo_inspection_labels = array(
    'fetch' => __('Page fetch', 'seo-wordpress'), 'robots' => __('Robots access', 'seo-wordpress'),
    'indexing' => __('Indexing allowed', 'seo-wordpress'), 'verdict' => __('Verdict', 'seo-wordpress'),
    'coverage' => __('Coverage', 'seo-wordpress'), 'google_canonical' => __('Google canonical', 'seo-wordpress'),
    'user_canonical' => __('Declared canonical', 'seo-wordpress'),
);
?>
<details class="aiseo-card aiseo-card-body aiseo-mb-20" id="aiseo-gsc-watch"<?php echo $aiseo_watched_pages || strpos($gsc_notice, 'watch_') === 0 ? ' open' : ''; ?>>
    <summary><?php esc_html_e('Scheduled URL checks', 'seo-wordpress'); ?></summary>
    <p class="description"><?php esc_html_e('WordPress sends up to three due URLs per hour to Google. The list holds up to 100 published pages. Priority schedules run daily, and standard schedules every two days when cron and quota allow. One-time checks are available for up to a week.', 'seo-wordpress'); ?></p>
    <form class="aiseo-form" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="aiseo_gsc_watch">
        <input type="hidden" name="detailed" value="<?php echo $show_detailed ? '1' : '0'; ?>">
        <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('aiseo_gsc_watch')); ?>">
        <label class="aiseo-form-label" for="aiseo-gsc-watch-url"><?php esc_html_e('Permalink to check on a schedule', 'seo-wordpress'); ?></label>
        <input type="url" name="page_url" id="aiseo-gsc-watch-url" required class="large-text" value="<?php echo esc_attr($inspection['url'] ?? ''); ?>">
        <p><label><input type="checkbox" value="1" name="priority" checked> <?php esc_html_e('Priority page', 'seo-wordpress'); ?></label></p>
        <p><button type="submit" class="button button-secondary"><?php esc_html_e('Schedule check', 'seo-wordpress'); ?></button></p>
    </form>
    <?php if ($aiseo_watched_pages) : ?>
        <div class="aiseo-table-wrap">
            <table class="widefat striped">
                <thead><tr>
                    <th scope="col"><?php esc_html_e('Page', 'seo-wordpress'); ?></th>
                    <th scope="col"><?php esc_html_e('Last successful result', 'seo-wordpress'); ?></th>
                    <th scope="col"><?php esc_html_e('Action', 'seo-wordpress'); ?></th>
                </tr></thead>
                <tbody>
                <?php foreach ($aiseo_watched_pages as $aiseo_watched_page) : ?>
                    <?php
                    $aiseo_scheduled_result = $aiseo_watched_page['saved']['report'] ?? null;
                    $aiseo_once = $aiseo_watched_page['once'];
                    ?>
                    <tr>
                        <th scope="row"><?php echo esc_html($aiseo_watched_page['url'] ?: __('Page is no longer eligible', 'seo-wordpress')); ?>
                            <?php if ($aiseo_once) : ?>
                                <br><small><?php echo esc_html(empty($aiseo_once['attempted']) ? __('One-time check queued', 'seo-wordpress') : __('One-time check', 'seo-wordpress')); ?></small>
                            <?php elseif ($aiseo_watched_page['priority']) : ?>
                                <br><small><?php esc_html_e('Priority', 'seo-wordpress'); ?></small>
                            <?php endif; ?>
                        </th>
                        <td>
                            <?php if (is_array($aiseo_scheduled_result)) : ?>
                                <?php if (time() - $aiseo_scheduled_result['checked'] > AISEO_Search_Console::INSPECTION_STALE_AFTER) : ?>
                                    <strong><?php esc_html_e('Stale result', 'seo-wordpress'); ?></strong><br>
                                <?php endif; ?>
                                <?php if (!empty($aiseo_scheduled_result['google_canonical']) && $aiseo_scheduled_result['google_canonical'] !== ($aiseo_scheduled_result['user_canonical'] ?: $aiseo_scheduled_result['url'])) : ?>
                                    <strong><?php esc_html_e('Google chose a different canonical', 'seo-wordpress'); ?></strong><br>
                                <?php endif; ?>
                                <?php echo esc_html($aiseo_scheduled_result['coverage'] ?: __('Index status unavailable', 'seo-wordpress')); ?>
                                <br><small><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $aiseo_scheduled_result['checked'])); ?></small>
                                <details>
                                    <summary><?php echo esc_html(!empty($aiseo_watched_page['saved']['changes']) ? __('Status changes and details', 'seo-wordpress') : __('Inspection details', 'seo-wordpress')); ?></summary>
                                    <?php foreach ($aiseo_inspection_labels as $aiseo_field => $aiseo_name) : ?>
                                        <p><?php echo esc_html($aiseo_name . ' · ' . (($aiseo_scheduled_result[$aiseo_field] ?? '') ?: '—')); ?></p>
                                    <?php endforeach; ?>
                                    <?php foreach ($aiseo_watched_page['saved']['changes'] ?? array() as $aiseo_change) : ?>
                                        <p><?php echo esc_html(wp_date(get_option('date_format'), $aiseo_change['time']) . ' · ' . $aiseo_inspection_labels[$aiseo_change['field']] . ' · ' . ($aiseo_change['from'] ?: '—') . ' → ' . ($aiseo_change['to'] ?: '—')); ?></p>
                                    <?php endforeach; ?>
                                </details>
                            <?php elseif ($aiseo_watched_page['url'] !== '' && !empty($aiseo_once['attempted'])) : ?>
                                <?php esc_html_e('No report available. Use the bulk action to try again.', 'seo-wordpress'); ?>
                            <?php elseif ($aiseo_watched_page['url'] !== '') : ?>
                                <?php esc_html_e('Waiting for a successful check', 'seo-wordpress'); ?>
                            <?php endif; ?>
                            <?php if (!empty($aiseo_watched_page['saved']['failed'])) : ?>
                                <br><small><?php esc_html_e('The last scheduled check was unavailable.', 'seo-wordpress'); ?></small>
                            <?php endif; ?>
                        </td>
                        <td><form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                            <input type="hidden" name="action" value="aiseo_gsc_watch">
                            <input type="hidden" name="detailed" value="<?php echo $show_detailed ? '1' : '0'; ?>">
                            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('aiseo_gsc_watch')); ?>">
                            <button type="submit" name="remove_id" value="<?php echo esc_attr($aiseo_watched_page['id']); ?>" class="button"><?php esc_html_e('Remove', 'seo-wordpress'); ?></button>
                        </form></td>
                    </tr>
                <?php endforeach; ?>
                </tbody>
            </table>
        </div>
    <?php endif; ?>
</details>

<details class="aiseo-card aiseo-card-body aiseo-mb-20" id="aiseo-gsc-inspection"<?php echo $inspection || strpos($gsc_notice, 'inspection_') === 0 ? ' open' : ''; ?>>
    <summary><?php esc_html_e('URL Inspection', 'seo-wordpress'); ?></summary>
    <form class="aiseo-form aiseo-mt-15" method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <input type="hidden" name="action" value="aiseo_gsc_inspect">
        <input type="hidden" name="detailed" value="<?php echo $show_detailed ? '1' : '0'; ?>">
        <?php wp_nonce_field('aiseo_gsc_inspect'); ?>
        <label class="aiseo-form-label" for="aiseo-gsc-inspect-url"><?php esc_html_e('Published page permalink', 'seo-wordpress'); ?></label>
        <input type="url" required class="large-text" name="page_url" id="aiseo-gsc-inspect-url" value="<?php echo esc_attr($inspection['url'] ?? ''); ?>">
        <p class="description"><?php esc_html_e('See the information Google recorded when it last crawled or indexed this URL.', 'seo-wordpress'); ?></p>
        <button type="submit" class="button"><?php esc_html_e('Inspect URL', 'seo-wordpress'); ?></button>
    </form>
    <?php if ($inspection) : ?>
        <dl>
            <dt><?php esc_html_e('Inspected URL', 'seo-wordpress'); ?></dt>
            <dd><?php echo esc_html($inspection['url']); ?></dd>
            <dt><?php esc_html_e('Google index status', 'seo-wordpress'); ?></dt>
            <dd><?php echo esc_html($inspection['coverage'] ?: __('Status unavailable', 'seo-wordpress')); ?></dd>
            <dt><?php esc_html_e('Checked', 'seo-wordpress'); ?></dt>
            <dd><?php echo esc_html(wp_date(get_option('date_format') . ' ' . get_option('time_format'), $inspection['checked'])); ?></dd>
            <?php foreach (array('fetch', 'robots', 'indexing') as $aiseo_field) : ?>
                <dt><?php echo esc_html($aiseo_inspection_labels[$aiseo_field]); ?></dt>
                <dd><?php echo esc_html(($inspection[$aiseo_field] ?? '') ?: '—'); ?></dd>
            <?php endforeach; ?>
            <?php if ($inspection['last_crawl'] && strtotime($inspection['last_crawl'])) : ?>
                <dt><?php esc_html_e('Last crawl', 'seo-wordpress'); ?></dt>
                <dd><?php echo esc_html(wp_date(get_option('date_format'), strtotime($inspection['last_crawl']))); ?></dd>
            <?php endif; ?>
            <?php if ($inspection['google_canonical'] !== '' || $inspection['user_canonical'] !== '') : ?>
                <dt><?php esc_html_e('Canonical declared by the page', 'seo-wordpress'); ?></dt>
                <dd><?php echo esc_html($inspection['user_canonical'] ?: __('Unavailable', 'seo-wordpress')); ?></dd>
                <dt><?php esc_html_e('Canonical selected by Google', 'seo-wordpress'); ?></dt>
                <dd><?php echo esc_html($inspection['google_canonical'] ?: __('Unavailable', 'seo-wordpress')); ?></dd>
            <?php endif; ?>
        </dl>
        <?php if ($inspection['result_url']) : ?>
            <p><a href="<?php echo esc_url($inspection['result_url']); ?>"><?php esc_html_e('Open inspection in Google Search Console', 'seo-wordpress'); ?></a></p>
        <?php endif; ?>
    <?php endif; ?>
</details>

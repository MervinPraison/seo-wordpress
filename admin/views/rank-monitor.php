<?php
/**
 * Rank checks and IndexNow deliveries work independently of Search Console.
 *
 * @package AISEO
 */
if (!defined('ABSPATH')) {
    exit;
}
if (!current_user_can('manage_options')) {
    return;
}

$aiseo_rank_notice = get_transient('aiseo_rank_notice_' . get_current_user_id());
$aiseo_rank_jobs = (array) get_option(AISEO_Rank_Monitor::SCHEDULES, array());
$aiseo_rank_history = (array) get_option('aiseo_rank_snapshots', array());
$aiseo_deliveries = (array) get_option('aiseo_indexnow_history', array());
?>
<details class="aiseo-card aiseo-card-body aiseo-mb-15" id="aiseo-ranks"<?php echo $aiseo_rank_notice ? ' open' : ''; ?>>
    <summary><?php esc_html_e('Keyword rank tracker', 'seo-wordpress'); ?></summary>
    <?php if ($aiseo_rank_notice) : ?>
        <p role="status"><?php echo esc_html($aiseo_rank_notice); ?></p>
    <?php endif; ?>
    <p><?php esc_html_e('Check the first ten results for one search phrase. A single observation can differ from the average position in Search Console.', 'seo-wordpress'); ?></p>
    <?php if (!AISEO_Rank_Tracker::has_provider()) : ?>
        <a class="button" href="<?php echo esc_url(admin_url('admin.php?page=aiseo&tab=settings')); ?>"><?php esc_html_e('Connect DataForSEO in Settings', 'seo-wordpress'); ?></a>
    <?php else : ?>
        <?php
        $aiseo_ticket = wp_generate_uuid4();
        set_transient('aiseo_rank_ticket_' . get_current_user_id() . '_' . md5($aiseo_ticket), 1, HOUR_IN_SECONDS);
        ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="aiseo_rank_monitor">
            <input type="hidden" name="ticket" value="<?php echo esc_attr($aiseo_ticket); ?>">
            <?php wp_nonce_field('aiseo_rank_monitor'); ?>
            <div class="aiseo-form-row-2">
                <p><label><?php esc_html_e('Search phrase', 'seo-wordpress'); ?> <input name="keyword" maxlength="255" required></label></p>
                <p><label><?php esc_html_e('Keyword group', 'seo-wordpress'); ?> <input name="group" maxlength="100"></label></p>
                <p><label><?php esc_html_e('Target permalink (blank for the entire site)', 'seo-wordpress'); ?> <input class="large-text" name="page" type="url"></label></p>
                <p><label><?php esc_html_e('Market', 'seo-wordpress'); ?>
                    <select name="location">
                        <?php foreach (AISEO_Rank_Tracker::LOCATIONS as $aiseo_market => $aiseo_code) : ?>
                            <option value="<?php echo esc_attr($aiseo_market); ?>" <?php selected($aiseo_market, 'US'); ?>><?php echo esc_html($aiseo_market); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label><?php esc_html_e('Language', 'seo-wordpress'); ?>
                    <select name="language">
                        <?php foreach (AISEO_Rank_Tracker::LANGUAGES as $aiseo_lang) : ?>
                            <option value="<?php echo esc_attr($aiseo_lang); ?>"><?php echo esc_html($aiseo_lang); ?></option>
                        <?php endforeach; ?>
                    </select></label>
                    <label><?php esc_html_e('Device', 'seo-wordpress'); ?>
                    <select name="device"><option value="desktop"><?php esc_html_e('Desktop', 'seo-wordpress'); ?></option><option value="mobile"><?php esc_html_e('Mobile', 'seo-wordpress'); ?></option></select></label></p>
            </div>
            <label><?php esc_html_e('Paid checks', 'seo-wordpress'); ?>
                <select name="checks">
                    <option value="1"><?php esc_html_e('One check now', 'seo-wordpress'); ?></option>
                    <option value="4"><?php esc_html_e('Weekly, up to 4 checks total', 'seo-wordpress'); ?></option>
                    <option value="8"><?php esc_html_e('Weekly, up to 8 checks total', 'seo-wordpress'); ?></option>
                </select>
            </label>
            <p><label><input type="checkbox" name="consent" value="1" required>
                <?php esc_html_e('I approve sending the phrase, language, market and device to DataForSEO and paying for the selected number of checks at my provider rate. Failed attempts count toward this limit.', 'seo-wordpress'); ?>
            </label></p>
            <button class="button button-primary" type="submit"><?php esc_html_e('Confirm paid checks', 'seo-wordpress'); ?></button>
        </form>
    <?php endif; ?>
    <?php foreach ($aiseo_rank_jobs as $aiseo_job_id => $aiseo_job) : ?>
        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
            <input type="hidden" name="action" value="aiseo_rank_monitor">
            <input type="hidden" name="_wpnonce" value="<?php echo esc_attr(wp_create_nonce('aiseo_rank_monitor')); ?>">
            <p><?php echo esc_html(implode(' · ', array_filter(array($aiseo_job['group'], $aiseo_job['keyword'], $aiseo_job['location'], $aiseo_job['language'], $aiseo_job['device'], $aiseo_job['page'])))); ?>
                <?php echo esc_html(sprintf(/* translators: 1: remaining check count, 2: next check date. */ __('%1$d remaining, next due %2$s', 'seo-wordpress'), $aiseo_job['remaining'], wp_date(get_option('date_format'), $aiseo_job['due']))); ?>
                <button class="button" name="cancel" value="<?php echo esc_attr($aiseo_job_id); ?>"><?php esc_html_e('Cancel schedule', 'seo-wordpress'); ?></button></p>
        </form>
    <?php endforeach; ?>
    <?php if ($aiseo_rank_history) : ?>
        <details open>
            <summary><?php esc_html_e('Recent search results', 'seo-wordpress'); ?></summary>
            <?php foreach ($aiseo_rank_history as $aiseo_snapshot) : ?>
                <details>
                    <summary><?php echo esc_html(implode(' · ', array_filter(array(wp_date(get_option('date_format'), $aiseo_snapshot['checked']), $aiseo_snapshot['group'], $aiseo_snapshot['keyword'], $aiseo_snapshot['location'], $aiseo_snapshot['language'], $aiseo_snapshot['device'],
                        $aiseo_snapshot['position'] ? '#' . $aiseo_snapshot['position'] : __('Outside returned results', 'seo-wordpress'))))); ?></summary>
                    <p><?php echo esc_html($aiseo_snapshot['page'] ?: home_url('/')); ?></p>
                    <?php if ($aiseo_snapshot['serp_features']) : ?><p><?php echo esc_html(implode(', ', $aiseo_snapshot['serp_features'])); ?></p><?php endif; ?>
                    <ul><?php foreach ($aiseo_snapshot['competitors'] as $aiseo_domain => $aiseo_rank) : ?>
                        <li><?php echo esc_html('#' . $aiseo_rank . ' · ' . $aiseo_domain); ?></li>
                    <?php endforeach; ?></ul>
                </details>
            <?php endforeach; ?>
        </details>
    <?php endif; ?>
</details>
<?php if ($aiseo_deliveries) : ?>
    <details class="aiseo-card aiseo-card-body aiseo-mb-15">
        <summary><?php esc_html_e('IndexNow delivery history', 'seo-wordpress'); ?></summary>
        <p><?php esc_html_e('A submission receipt does not confirm crawling or indexing. Temporary failures are retried at most twice.', 'seo-wordpress'); ?></p>
        <div class="aiseo-table-wrap"><table class="widefat striped">
            <thead><tr><th><?php esc_html_e('Submitted', 'seo-wordpress'); ?></th><th><?php esc_html_e('URL', 'seo-wordpress'); ?></th><th><?php esc_html_e('Response', 'seo-wordpress'); ?></th><th><?php esc_html_e('Retry scheduled', 'seo-wordpress'); ?></th></tr></thead>
            <tbody>
            <?php foreach ($aiseo_deliveries as $aiseo_delivery) : ?>
                <tr><td><?php echo esc_html(wp_date('Y-m-d H:i', $aiseo_delivery['time'])); ?></td>
                    <th scope="row"><?php echo esc_html($aiseo_delivery['url']); ?></th>
                    <td><?php echo esc_html($aiseo_delivery['code'] === 200 ? __('Received', 'seo-wordpress') : ($aiseo_delivery['code'] === 202 ? __('Awaiting key verification', 'seo-wordpress') : ($aiseo_delivery['code'] ? 'HTTP ' . $aiseo_delivery['code'] : __('Connection failed', 'seo-wordpress')))); ?></td>
                    <td><?php echo esc_html($aiseo_delivery['retry'] ? wp_date('Y-m-d H:i', $aiseo_delivery['retry']) : '—'); ?></td></tr>
            <?php endforeach; ?>
            </tbody>
        </table></div>
    </details>
<?php endif; ?>

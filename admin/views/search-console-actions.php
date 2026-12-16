<?php
/**
 * Review measured declines, overlapping searches and page-level evidence.
 *
 * @package AISEO
 */
if (!defined('ABSPATH')) {
    exit;
}
?>
<?php if (!empty($detailed_report['sample_incomplete'])) : ?>
    <p role="alert"><?php esc_html_e('One or more additional batches could not be loaded. These comparisons use the available rows only.', 'seo-wordpress'); ?></p>
<?php endif; ?>
<p class="description"><?php echo esc_html(!empty($detailed_report['filters']['expanded'])
    ? __('Expanded sample of up to 1,000 pages and 200 searches per period. Google can omit private and lower-volume rows. A missing row is unknown.', 'seo-wordpress')
    : __('Sample of up to 500 pages and 25 searches per period where available. Google can omit private and lower-volume rows.', 'seo-wordpress')); ?></p>
<?php if (!empty($detailed_report['opportunities'])) : ?>
    <section class="aiseo-card aiseo-card-body aiseo-mb-15">
        <h4><?php esc_html_e('Recover lost clicks', 'seo-wordpress'); ?></h4>
        <p><?php esc_html_e('Compare similar seasons, devices and markets. These patterns suggest what to check but cannot establish a cause.', 'seo-wordpress'); ?></p>
        <?php foreach ($detailed_report['opportunities'] as $aiseo_action) : ?>
            <?php $aiseo_metrics = $aiseo_action['metrics']; ?>
            <details>
                <summary><?php echo esc_html('−' . number_format_i18n($aiseo_action['lost_clicks']) . ' · ' . $aiseo_action['reason'] . ' · ' . $aiseo_action['url']); ?></summary>
                <p><?php echo esc_html(sprintf(
                    /* translators: 1 and 2: impressions, 3 and 4: CTR percentages, 5 and 6: average positions. */
                    __('Impressions %1$s → %2$s · CTR %3$s%% → %4$s%% · Average position %5$s → %6$s', 'seo-wordpress'),
                    number_format_i18n($aiseo_metrics['previous_impressions']), number_format_i18n($aiseo_metrics['impressions']),
                    number_format_i18n(100 * $aiseo_metrics['previous_clicks'] / $aiseo_metrics['previous_impressions'], 1),
                    number_format_i18n(100 * $aiseo_metrics['clicks'] / $aiseo_metrics['impressions'], 1),
                    isset($aiseo_metrics['previous_position']) ? number_format_i18n($aiseo_metrics['previous_position'], 1) : '—',
                    isset($aiseo_metrics['position']) ? number_format_i18n($aiseo_metrics['position'], 1) : '—'
                )); ?></p>
                <p><?php echo esc_html($aiseo_action['action']); ?></p>
                <?php if ($gsc->can_query_page($aiseo_action['url'])) : ?>
                    <a class="button" href="<?php echo esc_url(get_edit_post_link(url_to_postid($aiseo_action['url']), 'raw')); ?>"><?php esc_html_e('Review page', 'seo-wordpress'); ?></a>
                <?php endif; ?>
            </details>
        <?php endforeach; ?>
    </section>
<?php endif; ?>
<?php if (array_key_exists('overlap', $detailed_report)) : ?>
    <details class="aiseo-card aiseo-card-body aiseo-mb-15">
        <summary><?php esc_html_e('Searches shared by multiple pages', 'seo-wordpress'); ?></summary>
        <p><?php esc_html_e('Review the leading pages for different search intent before changing links or consolidating content. Counts are impressions from up to 1,000 search and page pairs per period with at least 10 impressions each.', 'seo-wordpress'); ?></p>
        <?php if (!$detailed_report['overlap']) : ?>
            <p><?php echo esc_html($detailed_report['overlap'] === null ? __('Google could not return both samples.', 'seo-wordpress') : __('No overlap in this sample.', 'seo-wordpress')); ?></p>
        <?php endif; ?>
        <?php foreach ($detailed_report['overlap'] ?? array() as $aiseo_pair) : ?>
            <details>
                <summary><?php echo esc_html($aiseo_pair['query'] . ($aiseo_pair['changed'] ? __(' · Leading URL changed', 'seo-wordpress') : '')); ?></summary>
                <table class="widefat striped">
                    <thead><tr><th><?php esc_html_e('URL', 'seo-wordpress'); ?></th><th><?php esc_html_e('Previous', 'seo-wordpress'); ?></th><th><?php esc_html_e('Current', 'seo-wordpress'); ?></th></tr></thead>
                    <?php foreach ($aiseo_pair['now'] + $aiseo_pair['before'] as $aiseo_url => $aiseo_count) : ?>
                        <tr><th scope="row"><a href="<?php echo esc_url($aiseo_url); ?>"><?php echo esc_html($aiseo_url); ?></a></th>
                            <td><?php echo esc_html($aiseo_pair['before'][$aiseo_url] ?? '—'); ?></td><td><?php echo esc_html($aiseo_pair['now'][$aiseo_url] ?? '—'); ?></td></tr>
                    <?php endforeach; ?>
                </table>
            </details>
        <?php endforeach; ?>
    </details>
<?php endif; ?>
<?php
if (empty($detailed_report['filters']['page']) || empty($detailed_report['queries']) || empty($detailed_report['report_id'])) {
    return;
}
$aiseo_brief_post = get_post(url_to_postid($detailed_report['filters']['page']));
if (!$aiseo_brief_post || !current_user_can('edit_post', $aiseo_brief_post->ID)) {
    return;
}
$aiseo_brief = get_transient('aiseo_gsc_brief_' . get_current_user_id());
$aiseo_brief = ($aiseo_brief['id'] ?? '') === $detailed_report['report_id'] ? $aiseo_brief : array();
?>
<details id="aiseo-brief" class="aiseo-card aiseo-card-body aiseo-mb-15"<?php echo $aiseo_brief ? ' open' : ''; ?>>
    <summary><?php esc_html_e('Improve an answer using a measured search', 'seo-wordpress'); ?></summary>
    <p><?php esc_html_e('Check the question against your page. Verify dated claims and add first-hand evidence before sharing the selected passage with AI.', 'seo-wordpress'); ?></p>
    <?php if (!empty($aiseo_brief['draft'])) : ?>
        <h4><?php echo esc_html($aiseo_brief['query']); ?></h4>
        <p><?php esc_html_e('Review the suggested changes. Verify every claim before copying any wording into the editor.', 'seo-wordpress'); ?></p>
        <?php
        if (function_exists('wp_text_diff')) {
            echo wp_kses_post(wp_text_diff($aiseo_brief['excerpt'], $aiseo_brief['draft']));
        }
        ?>
        <textarea class="large-text" rows="8" aria-label="<?php esc_attr_e('Editable draft', 'seo-wordpress'); ?>"><?php echo esc_textarea($aiseo_brief['draft']); ?></textarea>
        <p>[1] <a href="<?php echo esc_url($aiseo_brief['source']); ?>"><?php echo esc_html($aiseo_brief['source']); ?></a></p>
        <a class="button" href="<?php echo esc_url(get_edit_post_link($aiseo_brief_post->ID, 'raw')); ?>"><?php esc_html_e('Open editor', 'seo-wordpress'); ?></a>
    <?php elseif ($aiseo_brief) : ?>
        <p><?php esc_html_e('A draft was unavailable. Check your AI provider settings before retrying.', 'seo-wordpress'); ?></p>
    <?php endif; ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
        <?php wp_nonce_field('aiseo_gsc_brief'); ?>
        <input type="hidden" name="action" value="aiseo_gsc_brief">
        <input type="hidden" name="report_id" value="<?php echo esc_attr($detailed_report['report_id']); ?>">
        <p><label><?php esc_html_e('Measured search and impressions', 'seo-wordpress'); ?>
            <select name="query_index" required>
                <?php foreach ($detailed_report['queries'] as $aiseo_index => $aiseo_query) : ?>
                    <option value="<?php echo esc_attr($aiseo_index); ?>" <?php selected($aiseo_brief['query'] ?? '', $aiseo_query['label']); ?>><?php echo esc_html($aiseo_query['label'] . ' · ' . $aiseo_query['impressions']); ?></option>
                <?php endforeach; ?>
            </select></label></p>
        <p><label><?php esc_html_e('Passage to review', 'seo-wordpress'); ?>
            <textarea name="excerpt" class="large-text" rows="5" required maxlength="2000"><?php echo esc_textarea($aiseo_brief['excerpt'] ?? AISEO_Search_Opportunities::excerpt($aiseo_brief_post)); ?></textarea></label></p>
        <p><label><?php esc_html_e('Verified evidence', 'seo-wordpress'); ?>
            <textarea name="evidence" class="large-text" rows="3" required maxlength="2000"><?php echo esc_textarea($aiseo_brief['evidence'] ?? ''); ?></textarea></label></p>
        <p><label><?php esc_html_e('Public source URL without login details, query string or fragment', 'seo-wordpress'); ?>
            <input class="large-text" type="url" name="source" required value="<?php echo esc_attr($aiseo_brief['source'] ?? ''); ?>"></label></p>
        <p><label><input type="checkbox" name="consent" value="1" required> <?php esc_html_e('Send the selected search phrase, passage, evidence and source URL to the configured AI provider. Charges may apply. No content is published.', 'seo-wordpress'); ?></label></p>
        <button class="button" type="submit"><?php esc_html_e('Draft changes for review', 'seo-wordpress'); ?></button>
    </form>
</details>

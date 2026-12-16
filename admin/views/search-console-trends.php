<?php
/**
 * Daily Search Console charts from the saved site or page report.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

$aiseo_trend_series = array(
    array(
        'label' => __('Current period', 'seo-wordpress'),
        'start' => $detailed_report['start'],
        'rows' => (array) ($detailed_report['date'] ?? array()),
    ),
    array(
        'label' => __('Previous period', 'seo-wordpress'),
        'start' => $detailed_report['previous_date_start'] ?? '',
        'rows' => (array) ($detailed_report['previous_date'] ?? array()),
    ),
);
$aiseo_trend_days = (int) $detailed_report['filters']['days'] === 90 ? 90 : 28;
?>
<section class="aiseo-card aiseo-card-body aiseo-mb-15" aria-labelledby="aiseo-gsc-trend-heading" id="aiseo-gsc-trend">
    <h4 class="aiseo-card-title" id="aiseo-gsc-trend-heading"><?php esc_html_e('Daily search trends', 'seo-wordpress'); ?></h4>
    <p class="aiseo-muted"><?php esc_html_e('Compare the same day within each period. Gaps are days Google did not report. Open the daily figures below for exact values.', 'seo-wordpress'); ?></p>
    <ul class="aiseo-gsc-trend-legend">
        <?php foreach ($aiseo_trend_series as $aiseo_series_index => $aiseo_series) : ?>
            <?php if ($aiseo_series['rows']) : ?>
                <li class="<?php echo $aiseo_series_index ? 'aiseo-gsc-trend-prior' : 'aiseo-gsc-trend-current'; ?>"><?php echo esc_html($aiseo_series['label']); ?></li>
            <?php endif; ?>
        <?php endforeach; ?>
    </ul>
    <?php foreach (array('clicks' => __('Clicks', 'seo-wordpress'), 'impressions' => __('Impressions', 'seo-wordpress')) as $aiseo_metric => $aiseo_metric_label) : ?>
        <?php
        $aiseo_values = array_column(array_merge($aiseo_trend_series[0]['rows'], $aiseo_trend_series[1]['rows']), $aiseo_metric);
        $aiseo_scale = max(array_merge(array(1), $aiseo_values));
        ?>
        <details <?php if ($aiseo_metric === 'clicks') : ?>open<?php endif; ?>>
            <summary><?php echo esc_html($aiseo_metric_label); ?></summary>
            <div class="aiseo-gsc-trend-figure" aria-hidden="true">
                <div class="aiseo-gsc-trend-axis">
                    <span><?php echo esc_html(number_format_i18n($aiseo_scale)); ?></span>
                    <span>0</span>
                </div>
                <svg viewBox="0 0 600 100" preserveAspectRatio="none" focusable="false">
                    <?php foreach ($aiseo_trend_series as $aiseo_series_index => $aiseo_series) : ?>
                        <?php
                        if (!$aiseo_series['rows']) {
                            continue;
                        }
                        $aiseo_day_start = strtotime($aiseo_series['start'] . ' UTC');
                        if ($aiseo_day_start === false) {
                            continue;
                        }
                        $aiseo_series_values = array_column($aiseo_series['rows'], $aiseo_metric, 'label');
                        $aiseo_path = array();
                        $aiseo_points = array();
                        $aiseo_connected = false;
                        for ($aiseo_day = 0; $aiseo_day < $aiseo_trend_days; $aiseo_day++) {
                            $aiseo_day_label = gmdate('Y-m-d', $aiseo_day_start + $aiseo_day * DAY_IN_SECONDS);
                            if (!isset($aiseo_series_values[$aiseo_day_label])) {
                                $aiseo_connected = false;
                                continue;
                            }
                            $aiseo_x = (int) round(4 + 592 * $aiseo_day / ($aiseo_trend_days - 1));
                            $aiseo_y = (int) round(96 - 92 * $aiseo_series_values[$aiseo_day_label] / $aiseo_scale);
                            $aiseo_path[] = ($aiseo_connected ? 'L' : 'M') . $aiseo_x . ' ' . $aiseo_y;
                            $aiseo_points[] = 'M' . $aiseo_x . ' ' . $aiseo_y . 'h0';
                            $aiseo_connected = true;
                        }
                        $aiseo_series_class = $aiseo_series_index ? 'aiseo-gsc-trend-prior' : 'aiseo-gsc-trend-current';
                        ?>
                        <path class="<?php echo esc_attr($aiseo_series_class); ?>" d="<?php echo esc_attr(implode(' ', $aiseo_path)); ?>" vector-effect="non-scaling-stroke" />
                        <path class="<?php echo esc_attr($aiseo_series_class); ?> aiseo-gsc-trend-points" d="<?php echo esc_attr(implode(' ', $aiseo_points)); ?>" vector-effect="non-scaling-stroke" />
                    <?php endforeach; ?>
                </svg>
                <span class="aiseo-gsc-trend-day"><?php esc_html_e('Day 1', 'seo-wordpress'); ?></span>
                <span class="aiseo-gsc-trend-day">
                    <?php
                    printf(
                        /* translators: %s: number of days in the selected period. */
                        esc_html__('Day %s', 'seo-wordpress'),
                        esc_html(number_format_i18n($aiseo_trend_days))
                    );
                    ?>
                </span>
            </div>
        </details>
    <?php endforeach; ?>
</section>

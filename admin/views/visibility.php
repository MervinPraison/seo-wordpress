<?php
/** Measurements are separate because they represent different populations. */
if (!defined('ABSPATH')) {
    exit;
}
(static function () use ($notice, $visibility) {
$views = array(
    'access' => __('URL access', 'seo-wordpress'),
    'traffic' => __('Referrals & crawlers', 'seo-wordpress'),
    'bing' => __('Bing citations', 'seo-wordpress'),
    'sample' => __('Brand samples', 'seo-wordpress'),
    'results' => __('Conversions & speed', 'seo-wordpress'),
);
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selection.
$view = isset($_GET['view']) && is_string($_GET['view']) ? sanitize_key(wp_unslash($_GET['view'])) : '';
$view = isset($views[$view]) ? $view : 'access';
$table = static function ($labels) {
    echo '<div style="overflow:auto"><table class="widefat striped"><thead><tr>';
    foreach ($labels as $label) {
        echo '<th scope="col">' . esc_html($label) . '</th>';
    }
    echo '</tr></thead><tbody>';
};
$row = static function ($values) {
    echo '<tr>';
    foreach ($values as $value) {
        echo '<td style="overflow-wrap:anywhere">' . esc_html((string) $value) . '</td>';
    }
    echo '</tr>';
};
$end = static function () {
    echo '</tbody></table></div>';
};
$input = static function ($name, $label, $value = '', $type = 'text', $required = true) {
    echo '<p><label>' . esc_html($label) . '<br><input class="regular-text" type="' . esc_attr($type) . '" name="' . esc_attr($name) . '" value="' . esc_attr($value) . '"';
    if ($type === 'password') {
        echo ' autocomplete="new-password"';
    }
    if ($required) {
        echo ' required';
    }
    echo '></label></p>';
};
$date = static function ($time) {
    return wp_date('Y-m-d H:i T', $time);
};
$unknown = __('Unavailable', 'seo-wordpress');
?>
<div class="wrap">
    <?php if (class_exists('AISEO_Admin')) : ?>
        <?php AISEO_Admin::render_shell_header('visibility'); ?>
    <?php endif; ?>
<h1><?php esc_html_e('AI visibility & results', 'seo-wordpress'); ?></h1>
<?php if ($notice) : ?>
    <div class="notice notice-<?php echo esc_attr($notice[0]); ?>"><p><?php echo esc_html($notice[1]); ?></p></div>
<?php endif; ?>
<nav class="nav-tab-wrapper" aria-label="<?php esc_attr_e('Visibility reports', 'seo-wordpress'); ?>">
<?php foreach ($views as $id => $label) : ?>
    <a class="nav-tab <?php echo $id === $view ? 'nav-tab-active' : ''; ?>" <?php if ($id === $view) { echo 'aria-current="page"'; } ?> href="<?php echo esc_url(add_query_arg(array('page' => AISEO_Visibility::SLUG, 'view' => $id), admin_url('admin.php'))); ?>"><?php echo esc_html($label); ?></a>
<?php endforeach; ?>
</nav>

<?php if ($view === 'access') :
    $audit = get_transient('aiseo_visibility_access_' . get_current_user_id());
    ?>
    <h2><?php esc_html_e('Can crawlers reach this page?', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Check the public page, robots.txt and discovery files without logging in. Your latest check is visible to you for one hour.', 'seo-wordpress'); ?></p>
    <?php $visibility->form('access');
    $input('url', __('Published URL on this site', 'seo-wordpress'), $audit['url'] ?? home_url('/'), 'url');
    $visibility->end_form(__('Check public access', 'seo-wordpress'));
    if ($audit) :
        ?>
        <h3><?php echo esc_html($audit['url'] . ' · ' . $date($audit['time'])); ?></h3>
        <?php
        $table(array(__('Page HTTP', 'seo-wordpress'), __('robots.txt HTTP', 'seo-wordpress'), __('Preview directives in HTML', 'seo-wordpress'), 'X-Robots-Tag', __('Eligible for discovery', 'seo-wordpress')));
        $row(array($audit['http'] ?: $unknown, $audit['robots'] ?: $unknown, $audit['directives'] ?: '—', $audit['header'] ?: '—', $audit['eligible'] ? __('Yes', 'seo-wordpress') : __('No', 'seo-wordpress')));
        $end();
        $table(array(__('Discovery file', 'seo-wordpress'), __('Enabled', 'seo-wordpress'), 'HTTP', __('Page detected', 'seo-wordpress')));
        foreach ($audit['files'] as $name => $file) {
            $row(array($name, $file['enabled'] ? __('Yes', 'seo-wordpress') : __('No', 'seo-wordpress'), $file['status'] ?: $unknown, $file['present'] === null ? $unknown : ($file['present'] ? __('Yes', 'seo-wordpress') : __('No', 'seo-wordpress'))));
        }
        $end();
        if (array_filter($audit['files'], static function ($file) use ($audit) {
            return $file['present'] && (!$audit['eligible'] || !$file['enabled'] || preg_match('/nosnippet|max-snippet:\s*0\b|noindex/i', $audit['directives'] . ' ' . $audit['header']));
        })) :
            ?>
            <p class="notice notice-warning inline"><?php esc_html_e('Check for exposed content. A discovery file includes this page despite an exclusion, preview restriction or disabled setting. Review excerpts and clear any server or CDN cache before retesting.', 'seo-wordpress'); ?></p>
        <?php endif; ?>
        <?php if (!empty($audit['well_known'])) : ?>
            <h3><?php esc_html_e('Well-known endpoints', 'seo-wordpress'); ?></h3>
            <?php
            $table(array(__('Endpoint', 'seo-wordpress'), __('Enabled', 'seo-wordpress'), 'HTTP', __('Expected JSON', 'seo-wordpress')));
            $names = array('mcp' => __('MCP Server Card', 'seo-wordpress'), 'skills' => __('Agent Skills index', 'seo-wordpress'));
            foreach ($audit['well_known'] as $name => $endpoint) {
                $row(array($names[$name] ?? $name, $endpoint['enabled'] ? __('Yes', 'seo-wordpress') : __('No', 'seo-wordpress'),
                    $endpoint['status'] ?: $unknown, $endpoint['valid'] === null ? $unknown : ($endpoint['valid'] ? __('Yes', 'seo-wordpress') : __('No', 'seo-wordpress'))));
            }
            $end();
            ?>
        <?php endif; ?>
        <h3><?php esc_html_e('Rules for this path', 'seo-wordpress'); ?></h3>
        <p><?php esc_html_e('A difference may come from wildcard rules, manual edits or a CDN. The request tests public instructions, not each crawler’s network access. User-triggered fetches may ignore these rules.', 'seo-wordpress'); ?></p>
        <?php
        $table(array(__('Crawler or policy token', 'seo-wordpress'), __('Plugin block list', 'seo-wordpress'), __('Public robots.txt', 'seo-wordpress'), __('Review', 'seo-wordpress')));
        foreach ($audit['agents'] as $agent) {
            $row(array($agent['label'], $agent['blocked'] ? __('Blocked', 'seo-wordpress') : __('No block set', 'seo-wordpress'),
                $agent['allowed'] === null ? $unknown : ($agent['allowed'] ? __('Allowed', 'seo-wordpress') : __('Blocked', 'seo-wordpress')),
                $agent['allowed'] === $agent['blocked'] ? __('Rules differ', 'seo-wordpress') : '—'));
        }
        $end();
    endif; ?>
    <p><?php esc_html_e('Googlebot handles Google Search. Google-Extended covers separate training and grounding uses. Review Search generative AI controls in Search Console.', 'seo-wordpress'); ?>
        <a href="https://developers.google.com/search/docs/fundamentals/gen-ai-controls"><?php esc_html_e('Google controls', 'seo-wordpress'); ?></a> ·
        <a href="https://developers.openai.com/api/docs/bots"><?php esc_html_e('OpenAI crawlers', 'seo-wordpress'); ?></a>
    </p>
<?php elseif ($view === 'traffic') :
    $enabled = (bool) get_option('aiseo_visibility_counting');
    ?>
    <h2><?php esc_html_e('Which requests reached WordPress?', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Optional counts cover anonymous GET requests for eligible pages. They exclude logged-in visitors, Do Not Track and Global Privacy Control. Cached responses, stripped referrers and concurrent visits can cause undercounts.', 'seo-wordpress'); ?></p>
    <?php $visibility->form('traffic'); ?>
    <label><input type="checkbox" name="enable" value="1" <?php checked($enabled); ?>> <?php esc_html_e('Keep daily counts by page ID and recognized source for up to 14 days. Turning this off erases counts and bot lists.', 'seo-wordpress'); ?></label>
    <?php $visibility->end_form(__('Save counting preference', 'seo-wordpress'));
    if ($enabled) :
        $days = AISEO_Visibility_Traffic::days();
        if ($days) {
            $table(array(__('Day (UTC)', 'seo-wordpress'), __('Landing page', 'seo-wordpress'), __('Signal', 'seo-wordpress'), __('Source', 'seo-wordpress'), __('Requests', 'seo-wordpress')));
            $types = array('matched' => __('Bot · direct IP matched', 'seo-wordpress'), 'claimed' => __('Bot · unverified', 'seo-wordpress'), 'referral' => __('Referral', 'seo-wordpress'));
            foreach ($days as $day => $hits) {
                foreach ($hits as $id => $counts) {
                    $page = $id < 0 ? __('Other pages', 'seo-wordpress') : (!$id ? home_url('/') : (get_post_status($id) === 'publish' ? get_the_title($id) : $unknown));
                    foreach ($counts as $type => $sources) {
                        foreach ($sources as $source => $count) {
                            $row(array($day, $page, $types[$type], $source, $count));
                        }
                    }
                }
            }
            $end();
        } else {
            echo '<p>' . esc_html__('No recognized requests yet.', 'seo-wordpress') . '</p>';
        }
        $visibility->form('ranges'); ?>
        <p><?php esc_html_e('Compare the direct connection address against OpenAI’s public ranges for 24 hours. No visitor information goes to OpenAI. Reverse proxies can hide a match. Other crawlers stay unverified.', 'seo-wordpress'); ?></p>
        <?php $visibility->end_form(get_transient('aiseo_visibility_ranges') ? __('Refresh OpenAI IP lists', 'seo-wordpress') : __('Download OpenAI IP lists', 'seo-wordpress'), 'secondary');
    endif; ?>
<?php elseif ($view === 'bing') : ?>
    <h2><?php esc_html_e('Record Bing AI Performance observations', 'seo-wordpress'); ?></h2>
    <p><a href="https://www.bing.com/webmasters/"><?php esc_html_e('Open Bing Webmaster Tools', 'seo-wordpress'); ?></a>
        <?php esc_html_e('Select AI Performance for this site. Copy one metric at a time. Grounding phrases are sampled retrieval terms, separate from page counts. Recording the same item and dates updates the existing row.', 'seo-wordpress'); ?></p>
    <?php $visibility->form('bing');
    $input('start', __('From', 'seo-wordpress'), '', 'date');
    $input('end', __('Through', 'seo-wordpress'), '', 'date'); ?>
    <label><?php esc_html_e('Report metric', 'seo-wordpress'); ?>
        <select name="kind"><option value="total"><?php esc_html_e('Total citations', 'seo-wordpress'); ?></option><option value="page"><?php esc_html_e('Citations for a URL', 'seo-wordpress'); ?></option><option value="query"><?php esc_html_e('Sample grounding phrase', 'seo-wordpress'); ?></option></select>
    </label>
    <?php
    $input('value', __('Page URL or grounding phrase (leave blank for site totals)', 'seo-wordpress'), '', 'text', false);
    $input('count', __('Citation count (omit for phrases)', 'seo-wordpress'), '', 'number', false);
    $visibility->end_form(__('Save manual observation', 'seo-wordpress'));
    $bing = get_option('aiseo_visibility_bing', array());
    if ($bing) {
        $table(array(__('Bing · entered manually', 'seo-wordpress'), __('Period', 'seo-wordpress'), __('Metric', 'seo-wordpress'), __('Citations', 'seo-wordpress'), __('Change vs preceding equal period', 'seo-wordpress')));
        $lookup = array('total' => __('Site total', 'seo-wordpress'), 'page' => __('Cited page', 'seo-wordpress'), 'query' => __('Grounding phrase', 'seo-wordpress'));
        foreach ($bing as $item) {
            $delta = '—';
            $start = strtotime($item['start'] . ' UTC');
            $last = strtotime($item['end'] . ' UTC');
            $key = md5(wp_json_encode(array(gmdate('Y-m-d', 2 * $start - $last - DAY_IN_SECONDS), gmdate('Y-m-d', $start - DAY_IN_SECONDS), $item['kind'], $item['value'])));
            if ($item['count'] !== null && isset($bing[$key])) {
                $delta = sprintf('%+d', $item['count'] - $bing[$key]['count']);
            }
            $row(array($item['value'] ?: home_url('/'), $item['start'] . ' – ' . $item['end'], $lookup[$item['kind']], $item['count'] ?? '—', $delta));
        }
        $end();
    }
    ?>
<?php elseif ($view === 'sample') :
    $samples = get_option('aiseo_visibility_samples', array());
    $repeat = $samples[0] ?? array();
    ?>
    <h2><?php esc_html_e('Which brands appear in an answer?', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Use the same question and locale to compare runs. Add comparison domains under Monitoring → Competitors. Only the question and locale go to your configured AI provider. A pasted answer stays on this site.', 'seo-wordpress'); ?></p>
    <details><summary><?php esc_html_e('Monthly provider sample limit', 'seo-wordpress'); ?> · <?php echo esc_html((string) get_option('aiseo_visibility_budget', 0)); ?></summary>
    <?php $visibility->form('budget');
    $input('limit', __('Provider samples per site per UTC month (0–20)', 'seo-wordpress'), (string) get_option('aiseo_visibility_budget', 0), 'number');
    $visibility->end_form(__('Set limit', 'seo-wordpress'), 'secondary'); ?>
    </details>
    <?php $visibility->form('sample');
    $input('question', __('Question', 'seo-wordpress'), $repeat['question'] ?? '');
    $input('locale', __('Locale', 'seo-wordpress'), $repeat['locale'] ?? str_replace('_', '-', get_locale()));
    $input('aliases', __('Brand names separated by commas', 'seo-wordpress'), isset($repeat['aliases']) ? implode(', ', $repeat['aliases']) : get_bloginfo('name'));
    $input('model', __('Engine and model for a pasted answer', 'seo-wordpress'), '', 'text', false); ?>
    <p><label><?php esc_html_e('Paste a public answer with source URLs, or leave blank to run a sample', 'seo-wordpress'); ?><br><textarea name="answer" rows="4" maxlength="6000" class="large-text"></textarea></label></p>
    <label><input type="checkbox" name="consent" value="1"> <?php esc_html_e('If the answer is blank, send one sample to my AI provider. Charges and provider retries may apply. Failed attempts count. Set any monetary cap at the provider.', 'seo-wordpress'); ?></label>
    <?php $visibility->end_form(__('Record sample', 'seo-wordpress'));
    if ($samples) :
        ?>
        <h3><?php esc_html_e('Sample history', 'seo-wordpress'); ?></h3>
        <p><?php esc_html_e('Up to 40 answers are saved. A link in generated text is unverified. Results may vary and do not measure search rankings or audience share.', 'seo-wordpress'); ?></p>
        <?php foreach ($samples as $index => $sample) :
            $similar = array_filter(array_slice($samples, $index), static function ($previous) use ($sample) {
                foreach (array('question', 'model', 'locale', 'aliases', 'automatic') as $field) {
                    if ($sample[$field] !== $previous[$field]) {
                        return false;
                    }
                }
                return true;
            });
            ?>
            <details <?php if ($index === 0) { echo 'open'; } ?>>
                <summary><?php echo esc_html($date($sample['time']) . ' · ' . $sample['model'] . ' · ' . $sample['locale'] . ' · ' . $sample['question']); ?></summary>
                <p><?php echo esc_html($sample['automatic'] ? __('Configured provider', 'seo-wordpress') : __('Pasted answer', 'seo-wordpress')); ?></p>
                <?php
                $table(array(__('Domain', 'seo-wordpress'), __('Mentioned here', 'seo-wordpress'), __('Linked here', 'seo-wordpress'), __('Links / comparable samples so far', 'seo-wordpress')));
                foreach ($sample['results'] as $domain => $flags) {
                    $matching = array_filter($similar, static function ($previous) use ($domain) { return isset($previous['results'][$domain]); });
                    $linked = array_filter($matching, static function ($previous) use ($domain) { return $previous['results'][$domain]['linked']; });
                    $row(array($domain, $flags['mentioned'] ? __('Yes', 'seo-wordpress') : __('No', 'seo-wordpress'), $flags['linked'] ? __('Yes', 'seo-wordpress') : __('No', 'seo-wordpress'), count($linked) . ' / ' . count($matching)));
                }
                $end();
                ?>
                <blockquote><?php echo nl2br(esc_html($sample['answer'])); ?></blockquote>
                <?php foreach ($sample['links'] as $url) : ?>
                    <p><a rel="noreferrer noopener nofollow" href="<?php echo esc_url($url); ?>"><?php echo esc_html($url); ?></a></p>
                <?php endforeach; ?>
            </details>
        <?php endforeach;
    endif;
else :
    $analytics = get_transient('aiseo_visibility_analytics_' . get_current_user_id());
    ?>
    <h2><?php esc_html_e('Organic landing pages in GA4', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Compare the last 28 complete days with the previous 28 in your property’s timezone. Use an analytics.readonly access token. This does not add tracking code. The report is private to your account for one day.', 'seo-wordpress'); ?>
        <a href="https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport"><?php esc_html_e('Google authorization scopes', 'seo-wordpress'); ?></a></p>
    <?php if (!is_ssl()) : ?>
        <p class="notice notice-warning inline"><?php esc_html_e('Open WordPress admin over HTTPS to enter Google credentials.', 'seo-wordpress'); ?></p>
    <?php else :
    $visibility->form('analytics');
    $input('property', __('Numeric GA4 property ID', 'seo-wordpress'), $analytics['property'] ?? '');
    $input('token', __('Short-lived OAuth access token', 'seo-wordpress'), '', 'password'); ?>
    <label><input type="checkbox" name="consent" value="1" required> <?php esc_html_e('Request both periods from Google Analytics. Do not store my token.', 'seo-wordpress'); ?></label>
    <?php $visibility->end_form(__('Read GA4 results', 'seo-wordpress'));
    endif;
    if ($analytics) :
        ?>
        <h3><?php echo esc_html($analytics['property'] . ' · ' . $analytics['meta']['zone'] . ' · ' . $analytics['meta']['currency'] . ' · ' . $date($analytics['time'])); ?></h3>
        <p><?php esc_html_e('Top 100 paths per period. Changes appear in parentheses. Missing or restricted values stay blank. Review low-volume results before acting.', 'seo-wordpress'); ?></p>
        <?php
        if ($analytics['limited']) {
            echo '<p><strong>' . esc_html__('Coverage is partial, sampled or subject to reporting thresholds.', 'seo-wordpress') . '</strong></p>';
        }
        $table(array(__('Landing path', 'seo-wordpress'), __('Organic sessions', 'seo-wordpress'), __('Key events', 'seo-wordpress'), __('Revenue', 'seo-wordpress')));
        foreach ($analytics['rows'] as $path => $metrics) {
            $cells = array($path);
            foreach (array('sessions', 'events', 'revenue') as $field) {
                $value = $metrics['now'][$field] ?? null;
                $previous = $metrics['prior'][$field] ?? null;
                $decimals = $field === 'sessions' ? 0 : 2;
                $cells[] = $value === null ? '—' : number_format_i18n($value, $decimals) . ($previous === null ? '' : ' (' . ($value > $previous ? '+' : '') . number_format_i18n($value - $previous, $decimals) . ')');
            }
            $row($cells);
        }
        $end();
    endif; ?>
    <h2><?php esc_html_e('Mobile Core Web Vitals by template', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Check representative pages from each template. Each result shows the 75th percentile of real mobile visits for that URL. The latest 30 URLs are kept. Results are page samples, not full-template averages.', 'seo-wordpress'); ?></p>
    <?php if (is_ssl()) :
    $visibility->form('crux');
    $input('url', __('Published URL', 'seo-wordpress'), home_url('/'), 'url');
    $input('key', __('Chrome UX Report API key', 'seo-wordpress'), '', 'password'); ?>
    <label><input type="checkbox" name="consent" value="1" required> <?php esc_html_e('Send this page URL to Google for field metrics. Do not store my key.', 'seo-wordpress'); ?></label>
    <?php
    $visibility->end_form(__('Check field data', 'seo-wordpress'));
    endif;
    $reports = get_option('aiseo_visibility_crux', array());
    if ($reports) {
        usort($reports, static function ($a, $b) { return strcmp($a['template'], $b['template']); });
        $table(array(__('Template or type', 'seo-wordpress'), __('URL', 'seo-wordpress'), __('Collection period', 'seo-wordpress'), 'LCP (ms)', 'INP (ms)', 'CLS', __('Above good threshold', 'seo-wordpress')));
        foreach ($reports as $report) {
            $v = $report['values'];
            $slow = array();
            foreach (array('LCP' => 2500, 'INP' => 200, 'CLS' => 0.1) as $metric => $limit) {
                if (isset($v[$metric]) && $v[$metric] > $limit) {
                    $slow[] = $metric;
                }
            }
            $row(array($report['template'], $report['url'], $report['period'] ?: $unknown, $v['LCP'] ?? '—', $v['INP'] ?? '—', $v['CLS'] ?? '—', implode(', ', $slow) ?: '—'));
        }
        $end();
    }
endif; ?>
<hr>
<details>
    <summary><?php esc_html_e('Manage saved data', 'seo-wordpress'); ?></summary>
    <?php $visibility->form('clear'); ?>
    <label><input type="checkbox" name="confirm" value="1" required> <?php esc_html_e('Delete shared samples, Bing observations, field results and request counts. Disable counting and paid samples. Clear my access and GA4 reports. Monthly usage reservations remain.', 'seo-wordpress'); ?></label>
    <?php $visibility->end_form(__('Clear visibility reports', 'seo-wordpress'), 'delete'); ?>
</details>
</div>
<?php
})();

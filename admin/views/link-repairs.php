<?php
/** Link repair workspace. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only target filter.
$aiseo_target = isset($_GET['target']) ? absint(wp_unslash($_GET['target'])) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only source filter.
$aiseo_source = isset($_GET['source']) ? absint(wp_unslash($_GET['source'])) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only issue filter.
$aiseo_issue = isset($_GET['issue']) ? absint(wp_unslash($_GET['issue'])) : 0;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only pagination parameter.
$aiseo_page_no = isset($_GET['batch']) ? max(1, absint(wp_unslash($_GET['batch']))) : 1;
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only tab selector.
$aiseo_section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';
$aiseo_manager = current_user_can('aiseo_manage_settings');
if ($aiseo_issue) {
    $aiseo_section = 'scan';
}
if (!$aiseo_manager || !in_array($aiseo_section, array('scan', 'sources'), true)) {
    $aiseo_section = 'links';
}
$aiseo_form = static function ($task, $label, $values = array(), $extra = null) {
    ?>
    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" style="display:inline-block">
        <?php echo '<input type="hidden" name="_wpnonce" value="' . esc_attr(wp_create_nonce('aiseo_link_repair')) . '">'; ?>
        <input type="hidden" name="action" value="aiseo_link_repair">
        <input type="hidden" name="task" value="<?php echo esc_attr($task); ?>">
        <?php foreach ($values as $key => $value) : ?>
            <input type="hidden" name="<?php echo esc_attr($key); ?>" value="<?php echo esc_attr($value); ?>">
        <?php endforeach; ?>
        <?php if ($extra) { $extra(); } ?>
        <button class="button" type="submit"><?php echo esc_html($label); ?></button>
    </form>
    <?php
};
$aiseo_paginate = static function ($more) use ($aiseo_page_no, $aiseo_section) {
    foreach (array(-1 => __('Previous', 'seo-wordpress'), 1 => __('Next', 'seo-wordpress')) as $delta => $label) {
        if (($delta < 0 && $aiseo_page_no > 1) || ($delta > 0 && $more)) {
            echo ' <a class="button" href="' . esc_url(AISEO_Link_Repairs::url(array('section' => $aiseo_section, 'batch' => $aiseo_page_no + $delta))) . '">' . esc_html($label) . '</a>';
        }
    }
};
?>
<div class="wrap">
<h1><?php esc_html_e('Link repairs', 'seo-wordpress'); ?></h1>
<?php
// phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice flag.
if (isset($_GET['done'])) :
    ?>
    <div class="notice notice-success"><p>
    <?php
    // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice count.
    if (isset($_GET['added'])) {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only redirect notice count.
        printf(/* translators: %d: number of newly imported links. */ esc_html__('Added %d new backlinks. Duplicates and invalid rows were skipped.', 'seo-wordpress'), absint(wp_unslash($_GET['added'])));
    } else {
        esc_html_e('Action completed. Review the updated results below.', 'seo-wordpress');
    }
    ?>
    </p></div>
<?php endif; ?>
<nav class="nav-tab-wrapper">
<?php foreach (array('links' => __('Incoming links', 'seo-wordpress'), 'scan' => __('Site scan', 'seo-wordpress'), 'sources' => __('Tracked backlinks', 'seo-wordpress')) as $aiseo_key => $aiseo_title) :
    if (!$aiseo_manager && $aiseo_key !== 'links') { continue; } ?>
    <a class="nav-tab <?php echo $aiseo_section === $aiseo_key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(self::url(array('section' => $aiseo_key))); ?>"><?php echo esc_html($aiseo_title); ?></a>
<?php endforeach; ?>
</nav>
<?php if ($aiseo_section === 'links') :
    $aiseo_linker = new AISEO_Internal_Linking();
    if ($aiseo_target && AISEO_Link_Index::eligible(get_post($aiseo_target))) :
        $aiseo_status = $aiseo_linker->incoming_status($aiseo_target);
        ?>
        <h2><?php echo esc_html(get_the_title($aiseo_target)); ?></h2>
        <p><?php printf(/* translators: %d: number of source pages. */ esc_html__('Incoming content links from %d other pages.', 'seo-wordpress'), (int) $aiseo_status['incoming_count']); ?>
        <?php if (!$aiseo_status['complete']) { esc_html_e('Indexing is still in progress.', 'seo-wordpress'); } ?></p>
        <?php foreach ($aiseo_status['sources'] as $aiseo_id) :
            if (!current_user_can('edit_post', $aiseo_id)) { continue; } ?>
            <p><a href="<?php echo esc_url(get_edit_post_link($aiseo_id, 'raw')); ?>"><?php echo esc_html(get_the_title($aiseo_id)); ?></a></p>
        <?php endforeach;
        foreach (array_unique(array_merge($aiseo_status['sources'], array($aiseo_source))) as $aiseo_id) {
            if (!$aiseo_id || !current_user_can('edit_post', $aiseo_id)) { continue; }
            $aiseo_undo = get_post_meta($aiseo_id, self::UNDO, true);
            if ($aiseo_undo && (int) $aiseo_undo['target'] === $aiseo_target && hash_equals($aiseo_undo['hash'], hash('sha256', get_post_field('post_content', $aiseo_id, 'raw')))) {
                $aiseo_form('undo', sprintf(/* translators: %s: source title. */ __('Undo link in %s', 'seo-wordpress'), get_the_title($aiseo_id)), array('source' => $aiseo_id, 'target' => $aiseo_target, 'hash' => $aiseo_undo['hash']));
            }
        }
        $aiseo_suggestions = self::suggestions($aiseo_target);
        if (!$aiseo_suggestions) : ?>
            <p><?php esc_html_e('No safe text match in the most recent 40 matching sources. Add a relevant link manually in the editor.', 'seo-wordpress'); ?></p>
        <?php endif;
        foreach ($aiseo_suggestions as $aiseo_item) : ?>
            <div class="card">
                <h3><a href="<?php echo esc_url(get_edit_post_link($aiseo_item['source'], 'raw')); ?>"><?php echo esc_html(get_the_title($aiseo_item['source'])); ?></a></h3>
                <p><?php echo esc_html(wp_trim_words($aiseo_item['before'], 35)); ?> <mark><?php echo esc_html($aiseo_item['anchor']); ?></mark> <?php echo esc_html(wp_trim_words($aiseo_item['after'], 35)); ?></p>
                <p><?php echo esc_url(get_permalink($aiseo_target)); ?></p>
                <?php $aiseo_form('insert', __('Insert highlighted link', 'seo-wordpress'), array_intersect_key($aiseo_item, array_flip(array('source','target','hash')))); ?>
            </div>
        <?php endforeach;
    else :
        $aiseo_report = $aiseo_linker->detect_orphans(array('post_type' => AISEO_Link_Index::types(), 'limit' => 25, 'offset' => ($aiseo_page_no - 1) * 25));
        $aiseo_items = $aiseo_report['orphans'];
        $aiseo_summary = $aiseo_manager ? (new AISEO_Search_Console())->detailed_report(null, true) : null;
        $aiseo_changes = array_column($aiseo_summary['page_changes'] ?? array(), 'click_change', 'url');
        foreach ($aiseo_items as &$aiseo_item) {
            $aiseo_item['cornerstone'] = get_post_meta($aiseo_item['post_id'], '_aiseo_cornerstone', true) === '1';
            $aiseo_item['loss'] = max(0, -(int) ($aiseo_changes[$aiseo_item['post_url']] ?? 0));
        }
        unset($aiseo_item);
        usort($aiseo_items, static function ($a, $b) {
            return array($b['cornerstone'], $b['loss']) <=> array($a['cornerstone'], $a['loss']);
        });
        ?>
        <h2><?php esc_html_e('Pages without incoming content links', 'seo-wordpress'); ?></h2>
        <p><?php esc_html_e('Checks links in published content, excluding menus and self-links. Each group shows cornerstone pages and pages losing clicks first.', 'seo-wordpress'); ?></p>
        <?php if (!$aiseo_report['complete']) : ?>
            <p><?php esc_html_e('Indexing published content in batches. Refresh for the next batch or let WordPress continue in the background.', 'seo-wordpress'); ?></p>
        <?php else : ?>
            <p><?php printf(/* translators: %d: number of pages checked. */ esc_html__('Checked %d pages in this group.', 'seo-wordpress'), (int) $aiseo_report['checked']); ?></p>
            <?php foreach ($aiseo_items as $aiseo_item) :
                if (AISEO_Meta::post_is_noindex($aiseo_item['post_id'])) { continue; } ?>
                <p><a href="<?php echo esc_url(self::url(array('target' => $aiseo_item['post_id']))); ?>"><?php echo esc_html($aiseo_item['post_title'] ?: $aiseo_item['post_url']); ?></a>
                <?php if ($aiseo_item['cornerstone']) { esc_html_e(' · Cornerstone', 'seo-wordpress'); }
                if ($aiseo_item['loss']) { printf(/* translators: %d: number of clicks lost. */ esc_html__(' · %d fewer clicks', 'seo-wordpress'), (int) $aiseo_item['loss']); } ?></p>
            <?php endforeach;
            $aiseo_paginate($aiseo_report['checked'] === 25);
        endif;
    endif;
elseif ($aiseo_section === 'scan') :
    $aiseo_state = get_option(AISEO_Link_Crawl::STATE);
    ?>
    <h2><?php esc_html_e('Check public pages and link destinations', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Checks public posts, sitemap entries, links in post content and tracked backlink destinations on this site. WordPress processes small batches. A new scan replaces previous results.', 'seo-wordpress'); ?></p>
    <?php if (!$aiseo_state || $aiseo_state['phase'] === 'done') { $aiseo_form('start', __('Start a new scan', 'seo-wordpress')); }
    if ($aiseo_state) :
        $aiseo_counts = AISEO_Link_Crawl::counts();
        if ($aiseo_state['phase'] !== 'done') {
            $aiseo_form($aiseo_state['paused'] ? 'resume' : 'pause', $aiseo_state['paused'] ? __('Resume scan', 'seo-wordpress') : __('Pause scan', 'seo-wordpress'));
        } else {
            $aiseo_form('retry', __('Recheck issues', 'seo-wordpress'));
        }
        ?>
        <a class="button" href="<?php echo esc_url(self::url(array('section' => 'scan'))); ?>"><?php esc_html_e('Refresh results', 'seo-wordpress'); ?></a>
        <p><?php echo esc_html($aiseo_state['paused'] ? __('Paused. Resume after server limits or errors clear.', 'seo-wordpress') :
            ($aiseo_state['phase'] === 'done' ? __('Finished', 'seo-wordpress') : __('Running', 'seo-wordpress'))); ?>
        <?php printf(/* translators: 1: pending, 2: passed, 3: issues, 4: unavailable. */ esc_html__(' · %1$d pending · %2$d passed · %3$d issues · %4$d unavailable', 'seo-wordpress'),
            (int) ($aiseo_counts['pending']->total ?? 0), (int) ($aiseo_counts['ok']->total ?? 0), (int) ($aiseo_counts['issue']->total ?? 0) + (int) ($aiseo_counts['duplicate']->total ?? 0), (int) ($aiseo_counts['unknown']->total ?? 0)); ?></p>
        <?php
        $aiseo_rows = AISEO_Link_Crawl::issues(21, ($aiseo_page_no - 1) * 20, $aiseo_issue);
        $aiseo_backlinks = (new AISEO_Backlink())->get_backlinks();
        $aiseo_redirects = new AISEO_Redirects();
        $aiseo_logs = $aiseo_redirects->get_404_errors(array('limit' => 100, 'orderby' => 'hits'));
        foreach (array_slice($aiseo_rows, 0, 20) as $aiseo_row) : ?>
            <div class="card" style="max-width:850px;overflow-wrap:anywhere">
            <h3><?php echo esc_html($aiseo_row['template'] . ' · ' . implode(', ', $aiseo_row['issues'])); ?></h3>
            <p><a href="<?php echo esc_url($aiseo_row['url']); ?>"><?php echo esc_html($aiseo_row['url']); ?></a></p>
            <?php if (!empty($aiseo_row['redirects'])) { echo '<p>' . esc_html(implode(' → ', $aiseo_row['redirects'])) . '</p>'; }
            foreach (AISEO_Link_Crawl::sources($aiseo_row['url']) as $aiseo_id) :
                if (!current_user_can('edit_post', $aiseo_id)) { continue; } ?>
                <p><a href="<?php echo esc_url(get_edit_post_link($aiseo_id, 'raw')); ?>"><?php printf(/* translators: %s: title of the linking post. */ esc_html__('Edit source · %s', 'seo-wordpress'), esc_html(get_the_title($aiseo_id))); ?></a></p>
            <?php endforeach;
            foreach ($aiseo_backlinks as $aiseo_backlink) {
                if (AISEO_Link_Index::key($aiseo_backlink['target_url']) === AISEO_Link_Index::key($aiseo_row['url'])) {
                    echo '<p>' . esc_html($aiseo_backlink['source_url'] . ' · ' . $aiseo_backlink['status']) . '</p>';
                }
            }
            foreach ($aiseo_logs['errors'] as $aiseo_log) {
                if (AISEO_Redirects::normalize_path($aiseo_log['url']) === AISEO_Redirects::normalize_path($aiseo_row['url'])) {
                    printf('<p>' . /* translators: %d: number of requests. */ esc_html__('Recent 404 hits · %d', 'seo-wordpress') . '</p>', (int) $aiseo_log['hits']);
                }
            }
            if (in_array($aiseo_row['status'], array(404,410), true) && current_user_can('aiseo_manage_redirects') && empty($aiseo_row['redirects'])) {
                $aiseo_suggestion = $aiseo_redirects->suggest_redirect($aiseo_row['url']);
                $aiseo_form('redirect', __('Approve 301 redirect', 'seo-wordpress'), array('from' => $aiseo_row['url']), static function () use ($aiseo_suggestion) {
                    ?>
                    <p><label><?php esc_html_e('Replacement page', 'seo-wordpress'); ?>
                    <input required type="url" class="regular-text" name="to" value="<?php echo esc_attr(is_wp_error($aiseo_suggestion) ? '' : $aiseo_suggestion['suggested_url']); ?>"></label></p>
                    <?php
                });
            } ?>
            </div>
        <?php endforeach;
        if (!$aiseo_issue) { $aiseo_paginate(count($aiseo_rows) > 20); }
    endif;
else : ?>
    <h2><?php esc_html_e('Import and verify external links', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Paste up to 100 CSV rows. Verification contacts the external source. Start a new site scan to check the destinations.', 'seo-wordpress'); ?></p>
    <?php $aiseo_form('import', __('Import rows', 'seo-wordpress'), array(), static function () { ?>
        <p><label><?php esc_html_e('External source URL, destination URL', 'seo-wordpress'); ?><br>
        <textarea required rows="4" cols="70" name="rows" placeholder="https://example.org/article,https://yoursite.com/old-page/"></textarea></label></p>
    <?php });
    $aiseo_rows = (new AISEO_Backlink())->get_backlinks();
    foreach (array_slice($aiseo_rows, ($aiseo_page_no - 1) * 20, 20) as $aiseo_link) : ?>
        <p><?php echo esc_html($aiseo_link['source_url'] . ' → ' . $aiseo_link['target_url'] . ' · ' . $aiseo_link['status']); ?></p>
        <?php $aiseo_form('verify', __('Verify source', 'seo-wordpress'), array('hash' => $aiseo_link['id']));
    endforeach;
    $aiseo_paginate(count($aiseo_rows) > $aiseo_page_no * 20);
endif; ?>
</div>

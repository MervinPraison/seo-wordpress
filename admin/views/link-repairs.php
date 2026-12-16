<?php
/** Link repair workspace. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

// phpcs:disable WordPress.NamingConventions.PrefixAllGlobals.NonPrefixedVariableFound -- This template is included in AISEO_Link_Repairs::page() scope.
// phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only pagination and notices. All mutations use a verified admin-post nonce.
$target = isset($_GET['target']) ? absint(wp_unslash($_GET['target'])) : 0;
$source = isset($_GET['source']) ? absint(wp_unslash($_GET['source'])) : 0;
$issue = isset($_GET['issue']) ? absint(wp_unslash($_GET['issue'])) : 0;
$page_no = isset($_GET['batch']) ? max(1, absint(wp_unslash($_GET['batch']))) : 1;
$section = isset($_GET['section']) ? sanitize_key(wp_unslash($_GET['section'])) : '';
$manager = current_user_can('aiseo_manage_settings');
if ($issue) {
    $section = 'scan';
}
if (!$manager || !in_array($section, array('scan', 'sources'), true)) {
    $section = 'links';
}
$form = static function ($task, $label, $values = array(), $extra = null) {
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
$paginate = static function ($more) use ($page_no, $section) {
    foreach (array(-1 => __('Previous', 'seo-wordpress'), 1 => __('Next', 'seo-wordpress')) as $delta => $label) {
        if (($delta < 0 && $page_no > 1) || ($delta > 0 && $more)) {
            echo ' <a class="button" href="' . esc_url(AISEO_Link_Repairs::url(array('section' => $section, 'batch' => $page_no + $delta))) . '">' . esc_html($label) . '</a>';
        }
    }
};
?>
<div class="wrap">
<h1><?php esc_html_e('Link repairs', 'seo-wordpress'); ?></h1>
<?php if (isset($_GET['done'])) : ?>
    <div class="notice notice-success"><p>
    <?php if (isset($_GET['added'])) {
        printf(/* translators: %d: number of newly imported links. */ esc_html__('Added %d new backlinks. Duplicates and invalid rows were skipped.', 'seo-wordpress'), absint(wp_unslash($_GET['added'])));
    } else {
        esc_html_e('Action completed. Review the updated results below.', 'seo-wordpress');
    } ?>
    </p></div>
<?php endif; ?>
<nav class="nav-tab-wrapper">
<?php foreach (array('links' => __('Incoming links', 'seo-wordpress'), 'scan' => __('Site scan', 'seo-wordpress'), 'sources' => __('Tracked backlinks', 'seo-wordpress')) as $key => $title) :
    if (!$manager && $key !== 'links') { continue; } ?>
    <a class="nav-tab <?php echo $section === $key ? 'nav-tab-active' : ''; ?>" href="<?php echo esc_url(self::url(array('section' => $key))); ?>"><?php echo esc_html($title); ?></a>
<?php endforeach; ?>
</nav>
<?php if ($section === 'links') :
    $linker = new AISEO_Internal_Linking();
    if ($target && AISEO_Link_Index::eligible(get_post($target))) :
        $status = $linker->incoming_status($target);
        ?>
        <h2><?php echo esc_html(get_the_title($target)); ?></h2>
        <p><?php printf(/* translators: %d: number of source pages. */ esc_html__('Incoming content links from %d other pages.', 'seo-wordpress'), (int) $status['incoming_count']); ?>
        <?php if (!$status['complete']) { esc_html_e('Indexing is still in progress.', 'seo-wordpress'); } ?></p>
        <?php foreach ($status['sources'] as $id) :
            if (!current_user_can('edit_post', $id)) { continue; } ?>
            <p><a href="<?php echo esc_url(get_edit_post_link($id, 'raw')); ?>"><?php echo esc_html(get_the_title($id)); ?></a></p>
        <?php endforeach;
        foreach (array_unique(array_merge($status['sources'], array($source))) as $id) {
            if (!$id || !current_user_can('edit_post', $id)) { continue; }
            $undo = get_post_meta($id, self::UNDO, true);
            if ($undo && (int) $undo['target'] === $target && hash_equals($undo['hash'], hash('sha256', get_post_field('post_content', $id, 'raw')))) {
                $form('undo', sprintf(/* translators: %s: source title. */ __('Undo link in %s', 'seo-wordpress'), get_the_title($id)), array('source' => $id, 'target' => $target, 'hash' => $undo['hash']));
            }
        }
        $suggestions = self::suggestions($target);
        if (!$suggestions) : ?>
            <p><?php esc_html_e('No safe text match in the most recent 40 matching sources. Add a relevant link manually in the editor.', 'seo-wordpress'); ?></p>
        <?php endif;
        foreach ($suggestions as $item) : ?>
            <div class="card">
                <h3><a href="<?php echo esc_url(get_edit_post_link($item['source'], 'raw')); ?>"><?php echo esc_html(get_the_title($item['source'])); ?></a></h3>
                <p><?php echo esc_html(wp_trim_words($item['before'], 35)); ?> <mark><?php echo esc_html($item['anchor']); ?></mark> <?php echo esc_html(wp_trim_words($item['after'], 35)); ?></p>
                <p><?php echo esc_url(get_permalink($target)); ?></p>
                <?php $form('insert', __('Insert highlighted link', 'seo-wordpress'), array_intersect_key($item, array_flip(array('source','target','hash')))); ?>
            </div>
        <?php endforeach;
    else :
        $report = $linker->detect_orphans(array('post_type' => AISEO_Link_Index::types(), 'limit' => 25, 'offset' => ($page_no - 1) * 25));
        $items = $report['orphans'];
        $summary = $manager ? (new AISEO_Search_Console())->detailed_report(null, true) : null;
        $changes = array_column($summary['page_changes'] ?? array(), 'click_change', 'url');
        foreach ($items as &$item) {
            $item['cornerstone'] = get_post_meta($item['post_id'], '_aiseo_cornerstone', true) === '1';
            $item['loss'] = max(0, -(int) ($changes[$item['post_url']] ?? 0));
        }
        unset($item);
        usort($items, static function ($a, $b) {
            return array($b['cornerstone'], $b['loss']) <=> array($a['cornerstone'], $a['loss']);
        });
        ?>
        <h2><?php esc_html_e('Pages without incoming content links', 'seo-wordpress'); ?></h2>
        <p><?php esc_html_e('Checks links in published content, excluding menus and self-links. Each group shows cornerstone pages and pages losing clicks first.', 'seo-wordpress'); ?></p>
        <?php if (!$report['complete']) : ?>
            <p><?php esc_html_e('Indexing published content in batches. Refresh for the next batch or let WordPress continue in the background.', 'seo-wordpress'); ?></p>
        <?php else : ?>
            <p><?php printf(/* translators: %d: number of pages checked. */ esc_html__('Checked %d pages in this group.', 'seo-wordpress'), (int) $report['checked']); ?></p>
            <?php foreach ($items as $item) :
                if (AISEO_Meta::post_is_noindex($item['post_id'])) { continue; } ?>
                <p><a href="<?php echo esc_url(self::url(array('target' => $item['post_id']))); ?>"><?php echo esc_html($item['post_title'] ?: $item['post_url']); ?></a>
                <?php if ($item['cornerstone']) { esc_html_e(' · Cornerstone', 'seo-wordpress'); }
                if ($item['loss']) { printf(/* translators: %d: number of clicks lost. */ esc_html__(' · %d fewer clicks', 'seo-wordpress'), (int) $item['loss']); } ?></p>
            <?php endforeach;
            $paginate($report['checked'] === 25);
        endif;
    endif;
elseif ($section === 'scan') :
    $state = get_option(AISEO_Link_Crawl::STATE);
    ?>
    <h2><?php esc_html_e('Check public pages and link destinations', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Checks public posts, sitemap entries, links in post content and tracked backlink destinations on this site. WordPress processes small batches. A new scan replaces previous results.', 'seo-wordpress'); ?></p>
    <?php if (!$state || $state['phase'] === 'done') { $form('start', __('Start a new scan', 'seo-wordpress')); }
    if ($state) :
        $counts = AISEO_Link_Crawl::counts();
        if ($state['phase'] !== 'done') {
            $form($state['paused'] ? 'resume' : 'pause', $state['paused'] ? __('Resume scan', 'seo-wordpress') : __('Pause scan', 'seo-wordpress'));
        } else {
            $form('retry', __('Recheck issues', 'seo-wordpress'));
        }
        ?>
        <a class="button" href="<?php echo esc_url(self::url(array('section' => 'scan'))); ?>"><?php esc_html_e('Refresh results', 'seo-wordpress'); ?></a>
        <p><?php echo esc_html($state['paused'] ? __('Paused. Resume after server limits or errors clear.', 'seo-wordpress') :
            ($state['phase'] === 'done' ? __('Finished', 'seo-wordpress') : __('Running', 'seo-wordpress'))); ?>
        <?php printf(/* translators: 1: pending, 2: passed, 3: issues, 4: unavailable. */ esc_html__(' · %1$d pending · %2$d passed · %3$d issues · %4$d unavailable', 'seo-wordpress'),
            (int) ($counts['pending']->total ?? 0), (int) ($counts['ok']->total ?? 0), (int) ($counts['issue']->total ?? 0) + (int) ($counts['duplicate']->total ?? 0), (int) ($counts['unknown']->total ?? 0)); ?></p>
        <?php
        $rows = AISEO_Link_Crawl::issues(21, ($page_no - 1) * 20, $issue);
        $backlinks = (new AISEO_Backlink())->get_backlinks();
        $redirects = new AISEO_Redirects();
        $logs = $redirects->get_404_errors(array('limit' => 100, 'orderby' => 'hits'));
        foreach (array_slice($rows, 0, 20) as $row) : ?>
            <div class="card" style="max-width:850px;overflow-wrap:anywhere">
            <h3><?php echo esc_html($row['template'] . ' · ' . implode(', ', $row['issues'])); ?></h3>
            <p><a href="<?php echo esc_url($row['url']); ?>"><?php echo esc_html($row['url']); ?></a></p>
            <?php if (!empty($row['redirects'])) { echo '<p>' . esc_html(implode(' → ', $row['redirects'])) . '</p>'; }
            foreach (AISEO_Link_Crawl::sources($row['url']) as $id) :
                if (!current_user_can('edit_post', $id)) { continue; } ?>
                <p><a href="<?php echo esc_url(get_edit_post_link($id, 'raw')); ?>"><?php printf(/* translators: %s: title of the linking post. */ esc_html__('Edit source · %s', 'seo-wordpress'), esc_html(get_the_title($id))); ?></a></p>
            <?php endforeach;
            foreach ($backlinks as $backlink) {
                if (AISEO_Link_Index::key($backlink['target_url']) === AISEO_Link_Index::key($row['url'])) {
                    echo '<p>' . esc_html($backlink['source_url'] . ' · ' . $backlink['status']) . '</p>';
                }
            }
            foreach ($logs['errors'] as $log) {
                if (AISEO_Redirects::normalize_path($log['url']) === AISEO_Redirects::normalize_path($row['url'])) {
                    printf('<p>' . /* translators: %d: number of requests. */ esc_html__('Recent 404 hits · %d', 'seo-wordpress') . '</p>', (int) $log['hits']);
                }
            }
            if (in_array($row['status'], array(404,410), true) && current_user_can('aiseo_manage_redirects') && empty($row['redirects'])) {
                $suggestion = $redirects->suggest_redirect($row['url']);
                $form('redirect', __('Approve 301 redirect', 'seo-wordpress'), array('from' => $row['url']), static function () use ($suggestion) {
                    ?>
                    <p><label><?php esc_html_e('Replacement page', 'seo-wordpress'); ?>
                    <input required type="url" class="regular-text" name="to" value="<?php echo esc_attr(is_wp_error($suggestion) ? '' : $suggestion['suggested_url']); ?>"></label></p>
                    <?php
                });
            } ?>
            </div>
        <?php endforeach;
        if (!$issue) { $paginate(count($rows) > 20); }
    endif;
else : ?>
    <h2><?php esc_html_e('Import and verify external links', 'seo-wordpress'); ?></h2>
    <p><?php esc_html_e('Paste up to 100 CSV rows. Verification contacts the external source. Start a new site scan to check the destinations.', 'seo-wordpress'); ?></p>
    <?php $form('import', __('Import rows', 'seo-wordpress'), array(), static function () { ?>
        <p><label><?php esc_html_e('External source URL, destination URL', 'seo-wordpress'); ?><br>
        <textarea required rows="4" cols="70" name="rows" placeholder="https://example.org/article,https://yoursite.com/old-page/"></textarea></label></p>
    <?php });
    $rows = (new AISEO_Backlink())->get_backlinks();
    foreach (array_slice($rows, ($page_no - 1) * 20, 20) as $link) : ?>
        <p><?php echo esc_html($link['source_url'] . ' → ' . $link['target_url'] . ' · ' . $link['status']); ?></p>
        <?php $form('verify', __('Verify source', 'seo-wordpress'), array('hash' => $link['id']));
    endforeach;
    $paginate(count($rows) > $page_no * 20);
endif; ?>
</div>

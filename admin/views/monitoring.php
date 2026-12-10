<?php
/**
 * Monitoring Tab View
 *
 * @package AISEO
 * @since 1.0.0
 */

if (!defined('ABSPATH')) exit;

function aiseo_render_monitoring_view() {

$monitoring = array(
    'redirects' => 0,
    'hits' => 0,
    'errors' => 0,
    'top_404s' => array(),
);
if (class_exists('AISEO_Redirects')) {
    $redirects = new AISEO_Redirects();
    $redirects->ensure_tables();
    $live = $redirects->get_statistics();
    $monitoring['redirects'] = (int) $live['total_redirects'];
    $monitoring['hits'] = (int) $live['total_redirect_hits'];
    $monitoring['errors'] = (int) $live['total_404_errors'];
    $monitoring['top_404s'] = is_array($live['top_404s']) ? $live['top_404s'] : array();
}
$can_monitor = current_user_can('aiseo_manage_settings');
$monitor_easy = class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy';
$notify_email = sanitize_email((string) get_option('aiseo_404_notify_email', ''));
$saved_backlinks = class_exists('AISEO_Backlink') ? (new AISEO_Backlink())->get_backlinks() : array();
$saved_competitors = class_exists('AISEO_Competitor') ? (new AISEO_Competitor())->get_competitors() : array();
$monitor_code = isset($_GET['aiseo_monitor']) ? sanitize_key(wp_unslash($_GET['aiseo_monitor'])) : '';
$monitor_messages = array(
    'backlink_added' => __('Backlink saved. Use Check to see if the source page still links here.', 'seo-wordpress'),
    'backlink_checked' => __('Backlink checked against the source page.', 'seo-wordpress'),
    'backlink_error' => __('That backlink could not be saved or checked. Use a full http or https URL.', 'seo-wordpress'),
    'competitor_fetched' => __('Competitor page fetched. Title and description are from that page.', 'seo-wordpress'),
    'competitor_saved' => __('Competitor saved, but the page could not be fetched.', 'seo-wordpress'),
    'competitor_error' => __('That competitor URL could not be used. Use a full http or https URL.', 'seo-wordpress'),
    'notify_saved' => __('404 email updated.', 'seo-wordpress'),
    'notify_error' => __('Enter a valid email, or leave it blank to turn notices off.', 'seo-wordpress'),
);
?>

<div class="aiseo-monitoring">
    <?php if (isset($monitor_messages[$monitor_code])) : ?>
        <div class="aiseo-alert aiseo-alert-info">
            <?php echo esc_html($monitor_messages[$monitor_code]); ?>
        </div>
    <?php endif; ?>
    
    <!-- 404 Monitor -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php
            if ($monitor_easy && empty($monitoring['top_404s'])) {
                esc_html_e('No missing addresses yet', 'seo-wordpress');
            } elseif ($monitor_easy) {
                esc_html_e('Send each missing address somewhere', 'seo-wordpress');
            } else {
                esc_html_e('404 Error Monitor', 'seo-wordpress');
            }
        ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title aiseo-easy-hide"><?php esc_html_e('404 Error Log', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <?php if (!$monitor_easy || !empty($monitoring['top_404s'])) : ?>
                <p><?php echo $monitor_easy ? esc_html__('Type where each missing address should go, then choose Add 301.', 'seo-wordpress') : esc_html__('When a missing address is listed, type where it should go and choose Add 301.', 'seo-wordpress'); ?></p>
                <?php endif; ?>
                <?php if ($can_monitor) : ?>
                    <details class="aiseo-cli-hint aiseo-easy-hide">
                        <summary><?php esc_html_e('Email me when a new 404 appears', 'seo-wordpress'); ?></summary>
                        <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="aiseo-mt-20">
                            <?php wp_nonce_field('aiseo_404_notify'); ?>
                            <input type="hidden" name="action" value="aiseo_404_notify" />
                            <p>
                                <label for="aiseo-404-notify-email"><?php esc_html_e('Email address', 'seo-wordpress'); ?></label><br>
                                <input type="email" class="regular-text" id="aiseo-404-notify-email" name="aiseo_404_notify_email" value="<?php echo esc_attr($notify_email); ?>" placeholder="<?php esc_attr_e('name@example.com', 'seo-wordpress'); ?>" />
                            </p>
                            <p><button type="submit" class="button"><?php esc_html_e('Save 404 email', 'seo-wordpress'); ?></button></p>
                        </form>
                    </details>
                <?php endif; ?>
                <details class="aiseo-cli-hint aiseo-easy-hide">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo 404 list</code><br>
                    <code>wp aiseo 404 suggest-redirects</code>
                </details>
                <?php if (!empty($monitoring['top_404s'])) : ?>
                    <table class="aiseo-table">
                        <thead>
                            <tr>
                                <th scope="col"><?php esc_html_e('URL', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Hits', 'seo-wordpress'); ?></th>
                                <th scope="col"><?php esc_html_e('Last seen', 'seo-wordpress'); ?></th>
                                <?php if (current_user_can('aiseo_manage_redirects')) : ?>
                                    <th scope="col"><?php esc_html_e('Redirect to', 'seo-wordpress'); ?></th>
                                <?php endif; ?>
                            </tr>
                        </thead>
                        <tbody>
                            <?php foreach ($monitoring['top_404s'] as $error) :
                                $error_url = isset($error['url']) ? (string) $error['url'] : '';
                                $last_hit = isset($error['last_hit']) ? (string) $error['last_hit'] : '';
                                ?>
                                <tr>
                                    <td><code><?php echo esc_html($error_url); ?></code></td>
                                    <td><?php echo esc_html(number_format_i18n((int) $error['hits'])); ?></td>
                                    <td><?php echo $last_hit !== '' ? esc_html($last_hit) : '—'; ?></td>
                                    <?php if (current_user_can('aiseo_manage_redirects')) : ?>
                                        <td>
                                            <label class="screen-reader-text" for="<?php echo esc_attr('aiseo-404-to-' . md5($error_url)); ?>"><?php esc_html_e('Redirect target', 'seo-wordpress'); ?></label>
                                            <input type="text" class="regular-text aiseo-404-target" id="<?php echo esc_attr('aiseo-404-to-' . md5($error_url)); ?>" placeholder="<?php esc_attr_e('/new-page', 'seo-wordpress'); ?>" />
                                            <button type="button" class="button button-small aiseo-404-add-redirect" data-from="<?php echo esc_attr($error_url); ?>"><?php esc_html_e('Add 301', 'seo-wordpress'); ?></button>
                                        </td>
                                    <?php endif; ?>
                                </tr>
                            <?php endforeach; ?>
                        </tbody>
                    </table>
                <?php else : ?>
                    <p class="aiseo-easy-hide"><?php esc_html_e('No 404s have been recorded yet.', 'seo-wordpress'); ?></p>
                <?php endif; ?>
            </div>
        </div>
    </div>
    
    <!-- Backlink Monitor -->
    <div class="aiseo-form-section aiseo-easy-hide">
        <h2 class="aiseo-section-title"><?php esc_html_e('Backlink Monitoring', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Monitor Backlinks', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('You can record a source URL and target URL, then re-fetch the source page to see whether the link is still there. Domain authority, spam score, and “new backlinks across the web” are not invented here.', 'seo-wordpress'); ?></p>
                <?php if ($can_monitor) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="aiseo-mt-20">
                        <?php wp_nonce_field('aiseo_monitor_backlink'); ?>
                        <input type="hidden" name="action" value="aiseo_monitor_backlink" />
                        <input type="hidden" name="aiseo_backlink_action" value="add" />
                        <p>
                            <label for="aiseo-backlink-source"><?php esc_html_e('Page that links to you', 'seo-wordpress'); ?></label><br>
                            <input type="url" class="regular-text" id="aiseo-backlink-source" name="source_url" required placeholder="https://" />
                        </p>
                        <p>
                            <label for="aiseo-backlink-target"><?php esc_html_e('Your page', 'seo-wordpress'); ?></label><br>
                            <input type="url" class="regular-text" id="aiseo-backlink-target" name="target_url" required value="<?php echo esc_attr(home_url('/')); ?>" />
                        </p>
                        <p>
                            <label for="aiseo-backlink-anchor"><?php esc_html_e('Anchor text (optional)', 'seo-wordpress'); ?></label><br>
                            <input type="text" class="regular-text" id="aiseo-backlink-anchor" name="anchor_text" />
                        </p>
                        <p><button type="submit" class="button button-primary"><?php esc_html_e('Save backlink', 'seo-wordpress'); ?></button></p>
                    </form>
                    <?php if (!empty($saved_backlinks)) : ?>
                        <table class="aiseo-table">
                            <thead>
                                <tr>
                                    <th scope="col"><?php esc_html_e('Source', 'seo-wordpress'); ?></th>
                                    <th scope="col"><?php esc_html_e('Status', 'seo-wordpress'); ?></th>
                                    <th scope="col"><?php esc_html_e('Check', 'seo-wordpress'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($saved_backlinks as $backlink) :
                                    $backlink_id = isset($backlink['id']) ? (string) $backlink['id'] : '';
                                    $backlink_status = isset($backlink['status']) ? (string) $backlink['status'] : '';
                                    ?>
                                    <tr>
                                        <td><code><?php echo esc_html(isset($backlink['source_url']) ? (string) $backlink['source_url'] : ''); ?></code></td>
                                        <td><?php echo esc_html($backlink_status); ?></td>
                                        <td>
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                                <?php wp_nonce_field('aiseo_monitor_backlink'); ?>
                                                <input type="hidden" name="action" value="aiseo_monitor_backlink" />
                                                <input type="hidden" name="aiseo_backlink_action" value="check" />
                                                <input type="hidden" name="backlink_id" value="<?php echo esc_attr($backlink_id); ?>" />
                                                <button type="submit" class="button button-small"><?php esc_html_e('Check', 'seo-wordpress'); ?></button>
                                            </form>
                                        </td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endif; ?>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI commands', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo backlink add --source="https://example.com" --target="<?php echo esc_html(home_url('/')); ?>"</code><br>
                    <code>wp aiseo backlink check --id=ID</code>
                </details>
            </div>
        </div>
    </div>
    
    <!-- Competitor Analysis -->
    <div class="aiseo-form-section aiseo-easy-hide">
        <h2 class="aiseo-section-title"><?php esc_html_e('Competitor Analysis', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-card-header">
                <h3 class="aiseo-card-title"><?php esc_html_e('Analyze Competitors', 'seo-wordpress'); ?></h3>
            </div>
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Competitor analysis fetches a public URL and compares on-page SEO (title, meta, headings). It does not estimate traffic, ranks, or backlink counts.', 'seo-wordpress'); ?></p>
                <?php if ($can_monitor) : ?>
                    <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>" class="aiseo-mt-20">
                        <?php wp_nonce_field('aiseo_monitor_competitor'); ?>
                        <input type="hidden" name="action" value="aiseo_monitor_competitor" />
                        <input type="hidden" name="aiseo_competitor_action" value="add" />
                        <p>
                            <label for="aiseo-competitor-url"><?php esc_html_e('Competitor page URL', 'seo-wordpress'); ?></label><br>
                            <input type="url" class="regular-text" id="aiseo-competitor-url" name="competitor_url" required placeholder="https://" />
                        </p>
                        <p>
                            <label for="aiseo-competitor-name"><?php esc_html_e('Name (optional)', 'seo-wordpress'); ?></label><br>
                            <input type="text" class="regular-text" id="aiseo-competitor-name" name="competitor_name" />
                        </p>
                        <p><button type="submit" class="button button-primary"><?php esc_html_e('Fetch page', 'seo-wordpress'); ?></button></p>
                    </form>
                    <?php if (!empty($saved_competitors)) : ?>
                        <table class="aiseo-table">
                            <thead>
                                <tr>
                                    <th scope="col"><?php esc_html_e('Page', 'seo-wordpress'); ?></th>
                                    <th scope="col"><?php esc_html_e('Title', 'seo-wordpress'); ?></th>
                                    <th scope="col"><?php esc_html_e('Description', 'seo-wordpress'); ?></th>
                                </tr>
                            </thead>
                            <tbody>
                                <?php foreach ($saved_competitors as $competitor) :
                                    $competitor_id = isset($competitor['id']) ? (string) $competitor['id'] : '';
                                    $analysis = get_option('aiseo_competitor_analysis_' . $competitor_id, array());
                                    $analysis = is_array($analysis) ? $analysis : array();
                                    $competitor_title = isset($analysis['title']) ? (string) $analysis['title'] : '';
                                    $competitor_description = isset($analysis['meta_description']) ? (string) $analysis['meta_description'] : '';
                                    ?>
                                    <tr>
                                        <td>
                                            <code><?php echo esc_html(isset($competitor['url']) ? (string) $competitor['url'] : ''); ?></code>
                                            <form method="post" action="<?php echo esc_url(admin_url('admin-post.php')); ?>">
                                                <?php wp_nonce_field('aiseo_monitor_competitor'); ?>
                                                <input type="hidden" name="action" value="aiseo_monitor_competitor" />
                                                <input type="hidden" name="aiseo_competitor_action" value="fetch" />
                                                <input type="hidden" name="competitor_id" value="<?php echo esc_attr($competitor_id); ?>" />
                                                <button type="submit" class="button button-small"><?php esc_html_e('Fetch again', 'seo-wordpress'); ?></button>
                                            </form>
                                        </td>
                                        <td><?php echo $competitor_title !== '' ? esc_html($competitor_title) : '—'; ?></td>
                                        <td><?php echo $competitor_description !== '' ? esc_html($competitor_description) : '—'; ?></td>
                                    </tr>
                                <?php endforeach; ?>
                            </tbody>
                        </table>
                    <?php endif; ?>
                <?php endif; ?>
                <details class="aiseo-cli-hint">
                    <summary><?php esc_html_e('WP-CLI command', 'seo-wordpress'); ?></summary>
                    <code>wp aiseo competitor analyze "https://example.com"</code>
                </details>
            </div>
        </div>
    </div>
    
    <!-- Statistics Overview -->
    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Monitoring Statistics', 'seo-wordpress'); ?></h2>
        
        <div class="aiseo-card">
            <div class="aiseo-stat-grid">
                <div class="aiseo-stat-item">
                    <div class="aiseo-stat-value"><?php echo esc_html(number_format_i18n($monitoring['redirects'])); ?></div>
                    <div class="aiseo-stat-label"><?php esc_html_e('Redirects', 'seo-wordpress'); ?></div>
                </div>
                <div class="aiseo-stat-item">
                    <div class="aiseo-stat-value"><?php echo esc_html(number_format_i18n($monitoring['hits'])); ?></div>
                    <div class="aiseo-stat-label"><?php esc_html_e('Redirect hits', 'seo-wordpress'); ?></div>
                </div>
                <div class="aiseo-stat-item">
                    <div class="aiseo-stat-value"><?php echo esc_html(number_format_i18n($monitoring['errors'])); ?></div>
                    <div class="aiseo-stat-label"><?php esc_html_e('404 errors', 'seo-wordpress'); ?></div>
                </div>
            </div>
        </div>
    </div>

    <div class="aiseo-form-section">
        <h2 class="aiseo-section-title"><?php esc_html_e('Rank Tracking', 'seo-wordpress'); ?></h2>
        <div class="aiseo-card">
            <div class="aiseo-card-body">
                <p><?php esc_html_e('Search positions are not guessed. They appear here only after a real search-results provider has recorded them.', 'seo-wordpress'); ?></p>
            </div>
        </div>
    </div>
    
</div>
<?php
}
aiseo_render_monitoring_view();

<?php
/**
 * SEO columns, filters, sorting, Quick Edit, and Bulk Edit on post list tables.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Admin_Columns {

    /**
     * Enabled post types for list-table SEO controls.
     *
     * @return string[]
     */
    private function get_enabled_post_types() {
        $types = get_post_types(array('public' => true), 'names');
        unset($types['attachment']);
        return array_values($types);
    }

    /**
     * Register list-table columns, filters, sorting, Quick Edit, and Bulk Edit.
     */
    public function init() {
        add_action('wp_loaded', array($this, 'register_type_columns'));
        add_filter('default_hidden_columns', array($this, 'default_hidden_columns'), 10, 2);
        add_action('admin_enqueue_scripts', array($this, 'enqueue'));
        add_action('admin_notices', array($this, 'description_notice'));
        add_action('admin_notices', array($this, 'inspection_watch_notice'));
        add_action('restrict_manage_posts', array($this, 'render_seo_filter_dropdown'));
        add_action('pre_get_posts', array($this, 'apply_seo_query_filters'));
        add_action('quick_edit_custom_box', array($this, 'quick_edit_box'), 10, 2);
        add_action('bulk_edit_custom_box', array($this, 'bulk_edit_box'), 10, 2);
        add_action('save_post', array($this, 'save_quick_edit'), 10, 2);
        add_action('save_post', array($this, 'save_bulk_edit'), 10, 2);
    }

    /** Register after plugins have declared their custom post types on init. */
    public function register_type_columns() {
        foreach ($this->get_enabled_post_types() as $type) {
            add_filter('manage_' . $type . '_posts_columns', array($this, 'columns'));
            add_action('manage_' . $type . '_posts_custom_column', array($this, 'column_content'), 10, 2);
            add_filter('manage_edit-' . $type . '_sortable_columns', array($this, 'sortable_columns'));
            add_filter('bulk_actions-edit-' . $type, array($this, 'bulk_actions'));
            add_filter('handle_bulk_actions-edit-' . $type, array($this, 'handle_bulk_actions'), 10, 3);
        }
    }

    /**
     * Enqueue compact column CSS (~1 KB) and Quick Edit JS on edit.php only.
     *
     * @param string $hook Admin page.
     */
    public function enqueue($hook) {
        if ($hook !== 'edit.php') {
            return;
        }
        wp_enqueue_style(
            'aiseo-columns',
            AISEO_PLUGIN_URL . 'admin/css/aiseo-columns.css',
            array(),
            AISEO_VERSION
        );
        wp_enqueue_script(
            'aiseo-quick-edit',
            AISEO_PLUGIN_URL . 'admin/js/aiseo-quick-edit.js',
            array('jquery', 'inline-edit-post'),
            AISEO_VERSION,
            true
        );
    }

    /**
     * Register SEO columns on post list tables.
     *
     * @param array $columns Existing columns.
     * @return array
     */
    public function columns($columns) {
        $seo_columns = array(
            'aiseo_score' => __('SEO Details', 'seo-wordpress'),
            'aiseo_title' => __('SEO title', 'seo-wordpress'),
            'aiseo_keyword' => __('Focus keyword', 'seo-wordpress'),
            'aiseo_index' => __('Index', 'seo-wordpress'),
        );
        if (current_user_can('manage_options') && (new AISEO_Search_Console())->is_connected()) {
            $seo_columns['aiseo_google_index'] = __('Google index', 'seo-wordpress');
        }
        $new = array();
        foreach ($columns as $key => $label) {
            $new[$key] = $label;
            if ($key === 'title') {
                $new = array_merge($new, $seo_columns);
            }
        }
        return array_key_exists('title', $columns) ? $new : array_merge($new, $seo_columns);
    }

    /**
     * Hide secondary SEO text columns by default so post titles stay readable on 1280px screens.
     *
     * @param string[]  $hidden Hidden column keys.
     * @param WP_Screen $screen Current admin screen.
     * @return string[]
     */
    public function default_hidden_columns($hidden, $screen) {
        if (!is_object($screen) || $screen->base !== 'edit' || empty($screen->post_type)) {
            return $hidden;
        }
        if (!in_array($screen->post_type, $this->get_enabled_post_types(), true)) {
            return $hidden;
        }
        return array_values(array_unique(array_merge((array) $hidden, array('aiseo_title', 'aiseo_keyword', 'aiseo_index', 'aiseo_google_index'))));
    }

    /**
     * Make the SEO Details score column sortable.
     *
     * @param array $columns Sortable columns.
     * @return array
     */
    public function sortable_columns($columns) {
        $columns['aiseo_score'] = 'aiseo_score';
        return $columns;
    }

    /**
     * Render SEO filter dropdown in list-table tablenav.
     *
     * @param string $post_type Post type slug.
     */
    public function render_seo_filter_dropdown($post_type) {
        if (!in_array($post_type, $this->get_enabled_post_types(), true)) {
            return;
        }
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only WP list-table filter select state.
        $current = isset($_GET['aiseo_seo_filter']) ? sanitize_key(wp_unslash($_GET['aiseo_seo_filter'])) : '';
        $options = array(
            '' => __('All SEO Scores', 'seo-wordpress'),
            'good' => __('SEO: Good (80+)', 'seo-wordpress'),
            'ok' => __('SEO: Needs Improvement (50–79)', 'seo-wordpress'),
            'poor' => __('SEO: Poor (<50)', 'seo-wordpress'),
            'missing_keyword' => __('SEO: Missing Focus Keyword', 'seo-wordpress'),
            'missing_description' => __('SEO: Missing Meta Description', 'seo-wordpress'),
            'noindex' => __('SEO: Noindex', 'seo-wordpress'),
            'cornerstone' => __('SEO: Cornerstone', 'seo-wordpress'),
        );
        echo '<label for="aiseo-seo-filter" class="screen-reader-text">' . esc_html__('Filter by SEO status', 'seo-wordpress') . '</label>';
        echo '<select name="aiseo_seo_filter" id="aiseo-seo-filter">';
        foreach ($options as $value => $label) {
            echo '<option value="' . esc_attr($value) . '"' . selected($current, $value, false) . '>' . esc_html($label) . '</option>';
        }
        echo '</select>';
    }

    /**
     * Apply SEO filter dropdown and score sorting to edit.php main query.
     *
     * @param WP_Query $query Current query.
     */
    public function apply_seo_query_filters($query) {
        if (!is_admin() || !$query->is_main_query()) {
            return;
        }
        global $pagenow;
        if ($pagenow !== 'edit.php') {
            return;
        }

        $existing_meta_query = $query->get('meta_query');
        $meta_query = is_array($existing_meta_query) ? $existing_meta_query : array();

        // Sorting by _aiseo_seo_score via named OR meta_query (LEFT JOIN) so unscored posts are never hidden.
        if ($query->get('orderby') === 'aiseo_score') {
            $order = strtoupper((string) $query->get('order')) === 'ASC' ? 'ASC' : 'DESC';
            $meta_query['aiseo_score_clause'] = array(
                'relation' => 'OR',
                'has_score' => array(
                    'key' => '_aiseo_seo_score',
                    'compare' => 'EXISTS',
                    'type' => 'NUMERIC',
                ),
                'no_score' => array(
                    'key' => '_aiseo_seo_score',
                    'compare' => 'NOT EXISTS',
                ),
            );
            $query->set('orderby', array(
                'has_score' => $order,
                'date' => 'DESC',
            ));
        }

        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only WP list-table filter query arg.
        $filter = isset($_GET['aiseo_seo_filter']) ? sanitize_key(wp_unslash($_GET['aiseo_seo_filter'])) : '';
        if ($filter !== '') {
            switch ($filter) {
                case 'good':
                    $meta_query[] = array(
                        'key' => '_aiseo_seo_score',
                        'value' => 80,
                        'compare' => '>=',
                        'type' => 'NUMERIC',
                    );
                    break;

                case 'ok':
                    $meta_query[] = array(
                        'key' => '_aiseo_seo_score',
                        'value' => array(50, 79),
                        'compare' => 'BETWEEN',
                        'type' => 'NUMERIC',
                    );
                    break;

                case 'poor':
                    $meta_query[] = array(
                        'relation' => 'OR',
                        array(
                            'key' => '_aiseo_seo_score',
                            'value' => 50,
                            'compare' => '<',
                            'type' => 'NUMERIC',
                        ),
                        array(
                            'key' => '_aiseo_seo_score',
                            'compare' => 'NOT EXISTS',
                        ),
                    );
                    break;

                case 'missing_keyword':
                    $meta_query[] = array(
                        'relation' => 'OR',
                        array(
                            'key' => '_aiseo_focus_keyword',
                            'compare' => 'NOT EXISTS',
                        ),
                        array(
                            'key' => '_aiseo_focus_keyword',
                            'value' => '',
                            'compare' => '=',
                        ),
                    );
                    break;

                case 'missing_description':
                    $meta_query[] = array(
                        'relation' => 'OR',
                        array(
                            'key' => '_aiseo_meta_description',
                            'compare' => 'NOT EXISTS',
                        ),
                        array(
                            'key' => '_aiseo_meta_description',
                            'value' => '',
                            'compare' => '=',
                        ),
                    );
                    break;

                case 'noindex':
                    $meta_query[] = array(
                        'key' => '_aiseo_noindex',
                        'value' => '1',
                        'compare' => '=',
                    );
                    break;

                case 'cornerstone':
                    $meta_query[] = array(
                        'key' => '_aiseo_cornerstone',
                        'value' => '1',
                        'compare' => '=',
                    );
                    break;
            }
        }

        if (!empty($meta_query)) {
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_query -- Admin list-table explicit user sort/filter.
            $query->set('meta_query', $meta_query);
        }
    }

    /**
     * Render SEO column content.
     *
     * @param string $column  Column key.
     * @param int    $post_id Post ID.
     */
    public function column_content($column, $post_id) {
        $post_id = absint($post_id);
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            if (in_array($column, array('aiseo_score', 'aiseo_title', 'aiseo_keyword', 'aiseo_index', 'aiseo_google_index'), true)) {
                echo '&mdash;';
            }
            return;
        }

        if ($column === 'aiseo_score') {
            $title = (string) get_post_meta($post_id, '_aiseo_meta_title', true);
            $description = (string) get_post_meta($post_id, '_aiseo_meta_description', true);
            $keyword = (string) get_post_meta($post_id, '_aiseo_focus_keyword', true);
            $noindex = class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post_id);
            $cornerstone = in_array(get_post_meta($post_id, '_aiseo_cornerstone', true), array(true, 1, '1'), true);

            $has_stored_score = metadata_exists('post', $post_id, '_aiseo_seo_score');
            $stored_score = $has_stored_score ? get_post_meta($post_id, '_aiseo_seo_score', true) : '';
            $score = ($has_stored_score && $stored_score !== '' && is_numeric($stored_score))
                ? max(0, min(100, (int) $stored_score))
                : $this->field_score($post_id);

            $status = $score >= 80 ? 'good' : ($score >= 50 ? 'ok' : 'poor');

            $tooltip_parts = array(
                sprintf(
                    /* translators: %s: set or default */
                    __('Title: %s', 'seo-wordpress'),
                    $title !== '' ? __('Custom', 'seo-wordpress') : __('Template/Default', 'seo-wordpress')
                ),
                sprintf(
                    /* translators: %s: set or missing */
                    __('Description: %s', 'seo-wordpress'),
                    $description !== '' ? __('Set', 'seo-wordpress') : __('Missing', 'seo-wordpress')
                ),
                sprintf(
                    /* translators: %s: keyword or none */
                    __('Keyword: %s', 'seo-wordpress'),
                    $keyword !== '' ? $keyword : __('None', 'seo-wordpress')
                ),
            );

            // Attach Quick Edit payload directly to the primary visible column so hiding optional columns never breaks Quick Edit.
            echo '<span class="aiseo-qe-data" hidden data-title="' . esc_attr($title) . '" data-description="' . esc_attr($description) . '" data-keyword="' . esc_attr($keyword) . '" data-noindex="' . esc_attr($noindex ? '1' : '0') . '"></span>';
            echo '<span class="aiseo-col-details">';
            echo '<span class="aiseo-col-score aiseo-col-score-' . esc_attr($status) . '" title="' . esc_attr(implode(' | ', $tooltip_parts)) . '">' . esc_html((string) $score) . '</span>';
            if ($noindex) {
                echo '<span class="aiseo-col-noindex">' . esc_html__('noindex', 'seo-wordpress') . '</span>';
            }
            if ($cornerstone) {
                echo '<span class="aiseo-col-cornerstone dashicons dashicons-star-filled" title="' . esc_attr__('Cornerstone content', 'seo-wordpress') . '" aria-label="' . esc_attr__('Cornerstone content', 'seo-wordpress') . '"></span>';
            }
            echo '</span>';
            return;
        }

        if ($column === 'aiseo_title') {
            $title = get_post_meta($post_id, '_aiseo_meta_title', true);
            echo is_string($title) && $title !== '' ? esc_html(wp_trim_words($title, 12, '…')) : '<span class="aiseo-muted">&mdash;</span>';
            return;
        }

        if ($column === 'aiseo_keyword') {
            $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
            echo is_string($keyword) && $keyword !== '' ? esc_html($keyword) : '<span class="aiseo-muted">&mdash;</span>';
            return;
        }

        if ($column === 'aiseo_google_index') {
            $this->render_google_index($post_id);
            return;
        }

        if ($column === 'aiseo_index') {
            if (class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post_id)) {
                echo '<span class="aiseo-col-noindex">' . esc_html__('noindex', 'seo-wordpress') . '</span>';
            } else {
                echo '<span class="aiseo-col-index">' . esc_html__('index', 'seo-wordpress') . '</span>';
            }
        }
    }

    private function render_google_index($post_id) {
        $saved = (new AISEO_Search_Console())->cached_watch_status($post_id);
        if (!$saved) {
            esc_html_e('No saved result', 'seo-wordpress');
            return;
        }
        $checked = (int) $saved['checked'];
        echo esc_html($saved['coverage'] ?: __('Index status unavailable', 'seo-wordpress'));
        echo '<br><small>' . esc_html(sprintf(
            /* translators: %s: date and time of the saved Google Search Console check. */
            __('Checked %s', 'seo-wordpress'),
            wp_date(get_option('date_format') . ' ' . get_option('time_format'), $checked)
        )) . '</small>';
        if (time() - $checked > AISEO_Search_Console::INSPECTION_STALE_AFTER) {
            echo '<br><small>' . esc_html__('Stale result', 'seo-wordpress') . '</small>';
        }
        if ($saved['failed']) {
            echo '<br><small>' . esc_html__('Last attempt failed', 'seo-wordpress') . '</small>';
        }
    }

    /**
     * Quick Edit fields for list tables (attached to primary visible aiseo_score column).
     *
     * @param string $column    Column key.
     * @param string $post_type Post type.
     */
    public function quick_edit_box($column, $post_type) {
        if ($column !== 'aiseo_score' || !in_array($post_type, $this->get_enabled_post_types(), true)) {
            return;
        }
        wp_nonce_field('aiseo_quick_edit', 'aiseo_quick_edit_nonce');
        ?>
        <fieldset class="inline-edit-col-left aiseo-quick-edit-fields">
            <div class="inline-edit-col">
                <span class="title inline-edit-categories-label"><?php esc_html_e('AISEO', 'seo-wordpress'); ?></span>
                <label>
                    <span class="title"><?php esc_html_e('SEO title', 'seo-wordpress'); ?></span>
                    <span class="input-text-wrap">
                        <input type="text" name="aiseo_qe_title" value="" />
                        <span class="aiseo-qe-counter aiseo-qe-title-counter">0 / 60</span>
                    </span>
                </label>
                <label>
                    <span class="title"><?php esc_html_e('Meta description', 'seo-wordpress'); ?></span>
                    <span class="input-text-wrap">
                        <textarea name="aiseo_qe_description" rows="2"></textarea>
                        <span class="aiseo-qe-counter aiseo-qe-desc-counter">0 / 160</span>
                    </span>
                </label>
                <label>
                    <span class="title"><?php esc_html_e('Keyword', 'seo-wordpress'); ?></span>
                    <span class="input-text-wrap">
                        <input type="text" name="aiseo_qe_keyword" value="" />
                    </span>
                </label>
                <label>
                    <input type="checkbox" name="aiseo_qe_noindex" value="1" />
                    <span class="checkbox-title"><?php esc_html_e('Noindex', 'seo-wordpress'); ?></span>
                </label>
            </div>
        </fieldset>
        <?php
    }

    /**
     * Bulk Edit custom box for Noindex, Sitemap Exclusion, and Cornerstone flags.
     *
     * @param string $column    Column key.
     * @param string $post_type Post type.
     */
    public function bulk_edit_box($column, $post_type) {
        if ($column !== 'aiseo_score' || !in_array($post_type, $this->get_enabled_post_types(), true)) {
            return;
        }
        wp_nonce_field('aiseo_bulk_edit', 'aiseo_bulk_edit_nonce');
        ?>
        <fieldset class="inline-edit-col-right aiseo-bulk-edit-fields">
            <div class="inline-edit-col">
                <span class="title inline-edit-categories-label"><?php esc_html_e('AISEO', 'seo-wordpress'); ?></span>
                <label class="alignleft">
                    <span class="title"><?php esc_html_e('Noindex', 'seo-wordpress'); ?></span>
                    <select name="aiseo_be_noindex">
                        <option value="-1"><?php esc_html_e('— No Change —', 'seo-wordpress'); ?></option>
                        <option value="1"><?php esc_html_e('Noindex', 'seo-wordpress'); ?></option>
                        <option value="0"><?php esc_html_e('Index', 'seo-wordpress'); ?></option>
                    </select>
                </label>
                <label class="alignleft">
                    <span class="title"><?php esc_html_e('Sitemap', 'seo-wordpress'); ?></span>
                    <select name="aiseo_be_exclude_sitemap">
                        <option value="-1"><?php esc_html_e('— No Change —', 'seo-wordpress'); ?></option>
                        <option value="1"><?php esc_html_e('Exclude from sitemap', 'seo-wordpress'); ?></option>
                        <option value="0"><?php esc_html_e('Include in sitemap', 'seo-wordpress'); ?></option>
                    </select>
                </label>
                <label class="alignleft">
                    <span class="title"><?php esc_html_e('Cornerstone', 'seo-wordpress'); ?></span>
                    <select name="aiseo_be_cornerstone">
                        <option value="-1"><?php esc_html_e('— No Change —', 'seo-wordpress'); ?></option>
                        <option value="1"><?php esc_html_e('Mark as cornerstone', 'seo-wordpress'); ?></option>
                        <option value="0"><?php esc_html_e('Unmark cornerstone', 'seo-wordpress'); ?></option>
                    </select>
                </label>
            </div>
        </fieldset>
        <?php
    }

    /**
     * Save Quick Edit fields.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function save_quick_edit($post_id, $post) {
        unset($post);
        $post_id = absint($post_id);
        if (wp_is_post_revision($post_id)) {
            return;
        }
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            return;
        }
        if (!isset($_POST['aiseo_quick_edit_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aiseo_quick_edit_nonce'])), 'aiseo_quick_edit')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }
        if (isset($_POST['aiseo_qe_title'])) {
            $title = sanitize_text_field(wp_unslash($_POST['aiseo_qe_title']));
            if ($title === '') {
                delete_post_meta($post_id, '_aiseo_meta_title');
            } else {
                update_post_meta($post_id, '_aiseo_meta_title', $title);
            }
        }
        if (isset($_POST['aiseo_qe_description'])) {
            $desc = sanitize_textarea_field(wp_unslash($_POST['aiseo_qe_description']));
            if ($desc === '') {
                delete_post_meta($post_id, '_aiseo_meta_description');
            } else {
                update_post_meta($post_id, '_aiseo_meta_description', $desc);
            }
        }
        if (isset($_POST['aiseo_qe_keyword'])) {
            update_post_meta($post_id, '_aiseo_focus_keyword', sanitize_text_field(wp_unslash($_POST['aiseo_qe_keyword'])));
        }
        if (!empty($_POST['aiseo_qe_noindex'])) {
            update_post_meta($post_id, '_aiseo_noindex', '1');
        } else {
            update_post_meta($post_id, '_aiseo_noindex', '0');
        }

        if (class_exists('AISEO_Analysis')) {
            $analysis = new AISEO_Analysis();
            $analysis->compute_and_save_score($post_id);
        }

        delete_transient('aiseo_dashboard_counts');
        delete_transient('aiseo_dashboard_audit');
    }

    /**
     * Save Bulk Edit fields during native WordPress Bulk Edit.
     *
     * @param int     $post_id Post ID.
     * @param WP_Post $post    Post object.
     */
    public function save_bulk_edit($post_id, $post) {
        unset($post);
        $post_id = absint($post_id);
        if (wp_is_post_revision($post_id)) {
            return;
        }
        if (!$post_id || !current_user_can('edit_post', $post_id)) {
            return;
        }
        if (!isset($_REQUEST['aiseo_bulk_edit_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_REQUEST['aiseo_bulk_edit_nonce'])), 'aiseo_bulk_edit')) {
            return;
        }
        if (defined('DOING_AUTOSAVE') && DOING_AUTOSAVE) {
            return;
        }

        $changed = false;
        if (isset($_REQUEST['aiseo_be_noindex'])) {
            $val = sanitize_text_field(wp_unslash($_REQUEST['aiseo_be_noindex']));
            if ($val === '1' || $val === '0') {
                update_post_meta($post_id, '_aiseo_noindex', $val);
                $changed = true;
            }
        }
        if (isset($_REQUEST['aiseo_be_exclude_sitemap'])) {
            $val = sanitize_text_field(wp_unslash($_REQUEST['aiseo_be_exclude_sitemap']));
            if ($val === '1' || $val === '0') {
                update_post_meta($post_id, '_aiseo_exclude_sitemap', $val);
                $changed = true;
            }
        }
        if (isset($_REQUEST['aiseo_be_cornerstone'])) {
            $val = sanitize_text_field(wp_unslash($_REQUEST['aiseo_be_cornerstone']));
            if ($val === '1' || $val === '0') {
                update_post_meta($post_id, '_aiseo_cornerstone', $val);
                $changed = true;
            }
        }

        if ($changed) {
            if (class_exists('AISEO_Analysis')) {
                $analysis = new AISEO_Analysis();
                $analysis->compute_and_save_score($post_id);
            }
            delete_transient('aiseo_dashboard_counts');
            delete_transient('aiseo_dashboard_audit');
        }
    }

    /**
     * Register bulk actions.
     *
     * @param array $actions Bulk actions.
     * @return array
     */
    public function bulk_actions($actions) {
        $actions['aiseo_fill_descriptions'] = __('Fill empty SEO descriptions from page text', 'seo-wordpress');
        $actions['aiseo_exclude_sitemap'] = __('Exclude from XML sitemap', 'seo-wordpress');
        $actions['aiseo_include_sitemap'] = __('Include in XML sitemap', 'seo-wordpress');
        if (current_user_can('manage_options') && (new AISEO_Search_Console())->is_connected()) {
            $actions['aiseo_check_inspection_once'] = __('Check Search Console index status once', 'seo-wordpress');
            $actions['aiseo_watch_inspection'] = __('Add to Search Console inspection watchlist', 'seo-wordpress');
        }
        return $actions;
    }

    /**
     * Handle bulk actions.
     *
     * @param string $redirect Redirect URL.
     * @param string $action   Action.
     * @param array  $ids      Post IDs.
     * @return string
     */
    public function handle_bulk_actions($redirect, $action, $ids) {
        if (in_array($action, array('aiseo_watch_inspection', 'aiseo_check_inspection_once'), true)) {
            check_admin_referer('bulk-posts');
            $once = $action === 'aiseo_check_inspection_once';
            $redirect = remove_query_arg(array('aiseo_watch_error', 'aiseo_watch_added', 'aiseo_watch_skipped', 'aiseo_watch_once'), $redirect);
            $result = (new AISEO_Search_Console())->add_watch_posts((array) $ids, $once);
            return is_wp_error($result)
                ? add_query_arg('aiseo_watch_error', $result->get_error_code(), $redirect)
                : add_query_arg(array('aiseo_watch_added' => $result['added'], 'aiseo_watch_skipped' => $result['skipped'], 'aiseo_watch_once' => (int) $once), $redirect);
        }
        if (!in_array($action, array('aiseo_exclude_sitemap', 'aiseo_include_sitemap', 'aiseo_fill_descriptions'), true)) {
            return $redirect;
        }
        check_admin_referer('bulk-posts');
        $filled = 0;
        $exclude = ($action === 'aiseo_exclude_sitemap') ? '1' : '0';
        foreach ((array) $ids as $post_id) {
            $post_id = absint($post_id);
            if ($post_id && current_user_can('edit_post', $post_id)) {
                if ($action === 'aiseo_fill_descriptions') {
                    $post = get_post($post_id);
                    if (!$post || $post->post_password !== '' || get_post_meta($post_id, '_aiseo_meta_description', true) !== '') {
                        continue;
                    }
                    $description = AISEO_Helpers::truncate_text(wp_strip_all_tags(strip_shortcodes($post->post_excerpt !== '' ? $post->post_excerpt : $post->post_content)), 160);
                    if ($description !== '' && update_post_meta($post_id, '_aiseo_meta_description', wp_slash($description), '')) {
                        $filled++;
                    }
                } else {
                    update_post_meta($post_id, '_aiseo_exclude_sitemap', $exclude);
                }
            }
        }
        return $action === 'aiseo_fill_descriptions' ? add_query_arg('aiseo_filled', $filled, $redirect) : $redirect;
    }

    public function description_notice() {
        // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only notice after the nonce-checked bulk action.
        if (get_current_screen()->base === 'edit' && isset($_GET['aiseo_filled']) && is_scalar($_GET['aiseo_filled'])) {
            // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Display count only.
            $filled = absint(wp_unslash($_GET['aiseo_filled']));
            /* translators: %d: number of posts updated. */
            echo '<div class="notice notice-success is-dismissible"><p>' . esc_html(sprintf(_n('%d SEO description filled.', '%d SEO descriptions filled.', $filled, 'seo-wordpress'), $filled)) . '</p></div>';
        }
    }

    /** Show the result on the post list after its nonce-checked bulk action. */
    public function inspection_watch_notice() {
        $screen = get_current_screen();
        if (!$screen || $screen->base !== 'edit' || !current_user_can('manage_options')) {
            return;
        }
        // phpcs:disable WordPress.Security.NonceVerification.Recommended -- Read-only status after the bulk action redirects.
        $error = isset($_GET['aiseo_watch_error']) && is_string($_GET['aiseo_watch_error']) ? sanitize_key(wp_unslash($_GET['aiseo_watch_error'])) : '';
        if (in_array($error, array('watch_busy', 'watch_failed'), true)) {
            $message = $error === 'watch_busy'
                ? __('Another inspection update is in progress. Try again shortly.', 'seo-wordpress')
                : __('WordPress could not schedule the selected Search Console checks.', 'seo-wordpress');
            echo '<div class="notice notice-warning is-dismissible"><p>' . esc_html($message) . '</p></div>';
            return;
        }
        if (!isset($_GET['aiseo_watch_added'], $_GET['aiseo_watch_skipped']) || !is_string($_GET['aiseo_watch_added']) || !is_string($_GET['aiseo_watch_skipped'])) {
            return;
        }
        $added = absint(wp_unslash($_GET['aiseo_watch_added']));
        $skipped = absint(wp_unslash($_GET['aiseo_watch_skipped']));
        $once = isset($_GET['aiseo_watch_once']) && is_string($_GET['aiseo_watch_once'])
            && sanitize_text_field(wp_unslash($_GET['aiseo_watch_once'])) === '1';
        // phpcs:enable WordPress.Security.NonceVerification.Recommended
        $watch_url = add_query_arg(array('page' => 'aiseo', 'tab' => 'monitoring'), admin_url('admin.php')) . '#aiseo-gsc-watch';
        if ($once) {
            /* translators: 1: number of posts queued, 2: number of posts skipped. */
            $message = sprintf(__('One-time Search Console checks: %1$d queued, %2$d skipped.', 'seo-wordpress'), $added, $skipped);
            $link = __('View scheduled checks', 'seo-wordpress');
        } else {
            /* translators: 1: number of posts added, 2: number of posts skipped. */
            $message = sprintf(__('Scheduled inspection watchlist: %1$d added, %2$d skipped.', 'seo-wordpress'), $added, $skipped);
            $link = __('View the watchlist', 'seo-wordpress');
        }
        echo '<div class="notice notice-info is-dismissible"><p>' . esc_html($message) . ' <a href="' . esc_url($watch_url) . '">' . esc_html($link) . '</a></p></div>';
    }

    /**
     * Fallback score when _aiseo_seo_score has not yet been persisted.
     *
     * @param int $post_id Post ID.
     * @return int 0–100
     */
    private function field_score($post_id) {
        $title = get_post_meta($post_id, '_aiseo_meta_title', true);
        $description = get_post_meta($post_id, '_aiseo_meta_description', true);
        $keyword = get_post_meta($post_id, '_aiseo_focus_keyword', true);
        $score = 0;

        if (is_string($title) && $title !== '') {
            $len = function_exists('mb_strlen') ? mb_strlen($title, 'UTF-8') : strlen($title);
            $score += ($len >= 30 && $len <= 60) ? 30 : 20;
        }
        if (is_string($description) && $description !== '') {
            $len = function_exists('mb_strlen') ? mb_strlen($description, 'UTF-8') : strlen($description);
            $score += ($len >= 120 && $len <= 160) ? 30 : 20;
        }
        if (is_string($keyword) && $keyword !== '') {
            $score += 25;
        }
        if (!(class_exists('AISEO_Meta') && AISEO_Meta::post_is_noindex($post_id))) {
            $score += 15;
        }

        return min(100, $score);
    }
}

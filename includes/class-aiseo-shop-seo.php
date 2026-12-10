<?php
/**
 * SEO settings for the WooCommerce shop page.
 *
 * The shop archive is not a singular page, so the page metabox is not shown
 * there. This screen stores a title, description, and keywords for that archive.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Shop_SEO {

    const OPTION_TITLE = 'aiseo_shop_title';
    const OPTION_DESCRIPTION = 'aiseo_shop_description';
    const OPTION_KEYWORDS = 'aiseo_shop_keywords';

    /**
     * Register front-end output and the shop screen.
     */
    public function init() {
        if (!$this->woocommerce_active()) {
            return;
        }
        add_action('wp_head', array($this, 'output_shop_meta'), 1);
        add_filter('pre_get_document_title', array($this, 'filter_shop_title'), 5);
        add_filter('document_title_parts', array($this, 'filter_title_parts'), 10);
        add_action('admin_menu', array($this, 'add_menu'), 20);
    }

    /**
     * @return bool
     */
    public function woocommerce_active() {
        return class_exists('WooCommerce') && function_exists('is_shop');
    }

    /**
     * @return array{shop_title:string,shop_description:string,shop_keywords:string}
     */
    public function get_settings() {
        return array(
            'shop_title' => $this->option_string(self::OPTION_TITLE),
            'shop_description' => $this->option_string(self::OPTION_DESCRIPTION),
            'shop_keywords' => $this->option_string(self::OPTION_KEYWORDS),
        );
    }

    /**
     * @param array $settings Settings to update.
     * @return bool
     */
    public function update_settings($settings) {
        if (!is_array($settings)) {
            return false;
        }
        $updated = false;
        if (isset($settings['shop_title'])) {
            update_option(self::OPTION_TITLE, sanitize_text_field($settings['shop_title']));
            $updated = true;
        }
        if (isset($settings['shop_description'])) {
            update_option(self::OPTION_DESCRIPTION, sanitize_textarea_field($settings['shop_description']));
            $updated = true;
        }
        if (isset($settings['shop_keywords'])) {
            update_option(self::OPTION_KEYWORDS, sanitize_text_field($settings['shop_keywords']));
            $updated = true;
        }
        return $updated;
    }

    /**
     * Shop SEO submenu. Registered only after WooCommerce is active.
     */
    public function add_menu() {
        add_submenu_page(
            'aiseo',
            __('Shop SEO', 'seo-wordpress'),
            __('Shop SEO', 'seo-wordpress'),
            'aiseo_manage_settings',
            'aiseo-shop-seo',
            array($this, 'render')
        );
    }

    /**
     * Shop SEO screen.
     */
    public function render() {
        if (!current_user_can('aiseo_manage_settings') || !$this->woocommerce_active()) {
            wp_die(esc_html__('You do not have sufficient permissions to access this page.', 'seo-wordpress'));
        }
        $this->maybe_save();
        $settings = $this->get_settings();
        $shop_id = $this->shop_page_id();
        $shop_url = function_exists('wc_get_page_permalink') ? wc_get_page_permalink('shop') : '';
        $shop_easy = class_exists('AISEO_Admin') && AISEO_Admin::get_ui_mode() === 'easy';
        $page_title = trim($this->shop_page_meta('_aiseo_meta_title'));
        $page_description = trim($this->shop_page_meta('_aiseo_meta_description'));
        $shop_post = $shop_id ? get_post($shop_id) : null;
        $derived_title = ($shop_post instanceof WP_Post) ? trim($shop_post->post_title) : '';
        $stored_title = $page_title !== '' || trim($settings['shop_title']) !== '';
        $stored_description = $page_description !== '' || trim($settings['shop_description']) !== '';
        $title_ready = $stored_title || $derived_title !== '';
        $description_ready = $stored_description || $this->fallback_description() !== '';
        $shop_page_text = '';
        if ($shop_post instanceof WP_Post && class_exists('AISEO_Helpers')) {
            $shop_plain = AISEO_Helpers::post_plain_text($shop_post);
            $shop_excerpt = (is_string($shop_post->post_excerpt) && trim($shop_post->post_excerpt) !== '') ? $shop_post->post_excerpt : $shop_plain;
            $shop_page_text = AISEO_Helpers::truncate_text(wp_strip_all_tags($shop_excerpt), 160);
        }
        $shop_uses_tagline = !$stored_description && $shop_page_text === '' && trim(wp_strip_all_tags((string) get_bloginfo('description'))) !== '';
        $edit_link = $shop_id ? get_edit_post_link($shop_id) : '';
        ?>
        <div class="wrap aiseo-admin-wrap aiseo-mode-<?php echo esc_attr(class_exists('AISEO_Admin') ? AISEO_Admin::get_ui_mode() : 'easy'); ?>">
            <?php
            if (class_exists('AISEO_Admin')) {
                AISEO_Admin::render_shell_header('aiseo-shop-seo');
            }
            ?>
            <div class="aiseo-admin-body">
                <?php if (isset($_GET['updated'])) : // phpcs:ignore WordPress.Security.NonceVerification.Recommended -- Read-only success flag after a verified save. ?>
                    <div class="notice notice-success is-dismissible"><p><?php esc_html_e('Shop SEO settings saved.', 'seo-wordpress'); ?></p></div>
                <?php endif; ?>
                <form method="post" class="aiseo-settings-form">
                    <?php wp_nonce_field('aiseo_shop_seo', 'aiseo_shop_seo_nonce'); ?>
                    <div class="aiseo-form-section">
                        <h2 class="aiseo-section-title"><?php
                            if ($shop_easy && $title_ready && $description_ready && $stored_title && $stored_description) {
                                esc_html_e('The shop title and description are filled in', 'seo-wordpress');
                            } elseif ($shop_easy && $title_ready && $description_ready && $shop_uses_tagline) {
                                esc_html_e('Search uses the shop page and the site tagline.', 'seo-wordpress');
                            } elseif ($shop_easy && $title_ready && $description_ready) {
                                esc_html_e('Search uses the shop page.', 'seo-wordpress');
                            } elseif ($shop_easy && !$title_ready && !$description_ready) {
                                esc_html_e('Add a shop title and description', 'seo-wordpress');
                            } elseif ($shop_easy && !$description_ready) {
                                esc_html_e('Add a shop description', 'seo-wordpress');
                            } elseif ($shop_easy) {
                                esc_html_e('Add a shop title', 'seo-wordpress');
                            } else {
                                esc_html_e('Shop page SEO', 'seo-wordpress');
                            }
                        ?></h2>
                        <?php if ($shop_easy && $title_ready && $description_ready) : ?>
                            <?php if ($stored_title && $stored_description) : ?>
                            <p><?php esc_html_e('The shop archive uses the title and description already saved.', 'seo-wordpress'); ?></p>
                            <?php endif; ?>
                        <?php else : ?>
                        <p class="description aiseo-easy-hide">
                            <?php esc_html_e('These fields are used on the WooCommerce shop archive. A title or description saved on the shop page itself is used first.', 'seo-wordpress'); ?>
                            <?php if (is_string($edit_link) && $edit_link !== '') : ?>
                                <a href="<?php echo esc_url($edit_link); ?>"><?php esc_html_e('Edit the shop page', 'seo-wordpress'); ?></a>
                            <?php endif; ?>
                            <?php if (is_string($shop_url) && $shop_url !== '') : ?>
                                | <a href="<?php echo esc_url($shop_url); ?>"><?php esc_html_e('View shop', 'seo-wordpress'); ?></a>
                            <?php endif; ?>
                        </p>
                        <?php if ($shop_easy && $title_ready) : ?>
                            <input type="hidden" name="aiseo_shop_title" value="<?php echo esc_attr($settings['shop_title']); ?>" />
                        <?php else : ?>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo_shop_title"><?php esc_html_e('Shop title', 'seo-wordpress'); ?></label>
                            <input type="text" class="large-text" id="aiseo_shop_title" name="aiseo_shop_title" value="<?php echo esc_attr($settings['shop_title']); ?>" />
                        </div>
                        <?php endif; ?>
                        <?php if ($shop_easy && $description_ready) : ?>
                            <input type="hidden" name="aiseo_shop_description" value="<?php echo esc_attr($settings['shop_description']); ?>" />
                        <?php else : ?>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo_shop_description"><?php esc_html_e('Shop meta description', 'seo-wordpress'); ?></label>
                            <textarea class="large-text" rows="3" id="aiseo_shop_description" name="aiseo_shop_description"><?php echo esc_textarea($settings['shop_description']); ?></textarea>
                            <span class="aiseo-form-description aiseo-easy-hide"><?php
                            $shop_preview = $this->fallback_description();
                            if (trim($settings['shop_description']) === '' && $page_description === '' && $shop_preview !== '') {
                                echo esc_html(sprintf(
                                    /* translators: %s: description search will use. */
                                    __('Leave empty to use “%s”.', 'seo-wordpress'),
                                    $shop_preview
                                ));
                            } else {
                                esc_html_e('Recommended: 155–160 characters.', 'seo-wordpress');
                            }
                            ?></span>
                        </div>
                        <?php endif; ?>
                        <?php if ($shop_easy) : ?>
                            <input type="hidden" name="aiseo_shop_keywords" value="<?php echo esc_attr($settings['shop_keywords']); ?>" />
                        <?php else : ?>
                        <div class="aiseo-form-group">
                            <label class="aiseo-form-label" for="aiseo_shop_keywords"><?php esc_html_e('Shop meta keywords', 'seo-wordpress'); ?></label>
                            <input type="text" class="large-text" id="aiseo_shop_keywords" name="aiseo_shop_keywords" value="<?php echo esc_attr($settings['shop_keywords']); ?>" />
                        </div>
                        <?php endif; ?>
                        <?php endif; ?>
                    </div>
                    <?php if (!$shop_easy || !$title_ready || !$description_ready) : ?>
                        <?php submit_button(__('Save shop SEO', 'seo-wordpress')); ?>
                    <?php endif; ?>
                </form>
            </div>
        </div>
        <?php
    }

    /**
     * Print the shop description when the archive is not the site front page.
     */
    public function output_shop_meta() {
        if (!$this->is_shop_archive()) {
            return;
        }
        $description = $this->shop_page_meta('_aiseo_meta_description');
        $keywords = $this->shop_page_meta('_aiseo_meta_keywords');
        $settings = $this->get_settings();
        if ($description === '') {
            $description = $settings['shop_description'];
        }
        if ($description === '') {
            $description = $this->fallback_description();
        }
        if ($keywords === '') {
            $keywords = $settings['shop_keywords'];
        }
        if (class_exists('AISEO_Meta')) {
            $description = AISEO_Meta::description_for_page($description);
        }
        if ($description !== '') {
            echo '<meta name="description" content="' . esc_attr($description) . '">' . "\n";
        }
        if ($keywords !== '') {
            echo '<meta name="keywords" content="' . esc_attr($keywords) . '">' . "\n";
        }
    }

    /**
     * @param string $title Current title.
     * @return string
     */
    public function filter_shop_title($title) {
        if (!$this->is_shop_archive()) {
            return $title;
        }
        $custom = $this->resolved_title();
        if ($custom === '') {
            return $title;
        }
        return class_exists('AISEO_Meta') ? AISEO_Meta::title_for_later_page($custom) : $custom;
    }

    /**
     * @param array $title_parts Title parts.
     * @return array
     */
    public function filter_title_parts($title_parts) {
        if (!$this->is_shop_archive() || !is_array($title_parts)) {
            return $title_parts;
        }
        $custom = $this->resolved_title();
        if ($custom !== '') {
            $title_parts['title'] = $custom;
        }
        return $title_parts;
    }

    /**
     * Persist the shop screen.
     */
    private function maybe_save() {
        if (!isset($_POST['aiseo_shop_seo_nonce'])) {
            return;
        }
        if (!wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aiseo_shop_seo_nonce'])), 'aiseo_shop_seo')) {
            return;
        }
        $this->update_settings(array(
            'shop_title' => isset($_POST['aiseo_shop_title']) ? wp_unslash($_POST['aiseo_shop_title']) : '',
            'shop_description' => isset($_POST['aiseo_shop_description']) ? wp_unslash($_POST['aiseo_shop_description']) : '',
            'shop_keywords' => isset($_POST['aiseo_shop_keywords']) ? wp_unslash($_POST['aiseo_shop_keywords']) : '',
        ));
        wp_safe_redirect(admin_url('admin.php?page=aiseo-shop-seo&updated=1'));
        exit;
    }

    /**
     * @return bool
     */
    private function is_shop_archive() {
        return function_exists('is_shop') && is_shop() && !is_front_page();
    }

    /**
     * Description from the shop page text, or the site tagline.
     *
     * @return string
     */
    public function fallback_description() {
        $shop_id = $this->shop_page_id();
        $post = $shop_id ? get_post($shop_id) : null;
        $text = '';
        if ($post instanceof WP_Post && class_exists('AISEO_Helpers')) {
            $plain = AISEO_Helpers::post_plain_text($post);
            $excerpt = (is_string($post->post_excerpt) && trim($post->post_excerpt) !== '') ? $post->post_excerpt : $plain;
            $text = AISEO_Helpers::truncate_text(wp_strip_all_tags($excerpt), 160);
        }
        if ($text === '') {
            $tagline = wp_strip_all_tags((string) get_bloginfo('description'));
            $text = class_exists('AISEO_Helpers') ? AISEO_Helpers::truncate_text($tagline, 160) : trim($tagline);
        }
        if ($text === '') {
            $name = trim(wp_strip_all_tags((string) get_bloginfo('name')));
            if ($name !== '') {
                $text = sprintf(
                    /* translators: %s: site name. */
                    __('Products from %s.', 'seo-wordpress'),
                    $name
                );
            }
        }
        return $text;
    }

    /**
     * @return string
     */
    private function resolved_title() {
        $page_title = $this->shop_page_meta('_aiseo_meta_title');
        if ($page_title !== '') {
            return $page_title;
        }
        return $this->get_settings()['shop_title'];
    }

    /**
     * @param string $key Post meta key on the shop page.
     * @return string
     */
    private function shop_page_meta($key) {
        $shop_id = $this->shop_page_id();
        if (!$shop_id) {
            return '';
        }
        $value = get_post_meta($shop_id, $key, true);
        return is_string($value) ? $value : '';
    }

    /**
     * @return int Shop page ID, or 0 when WooCommerce has not assigned one.
     */
    private function shop_page_id() {
        if (!function_exists('wc_get_page_id')) {
            return 0;
        }
        $shop_id = (int) wc_get_page_id('shop');
        return $shop_id > 0 ? $shop_id : 0;
    }

    /**
     * @param string $option Option name.
     * @return string
     */
    private function option_string($option) {
        $value = get_option($option, '');
        return is_string($value) ? $value : '';
    }
}

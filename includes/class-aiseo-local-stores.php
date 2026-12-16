<?php
/** Location pages and checks on the existing WooCommerce product graph. */
if ( ! defined( 'ABSPATH' ) ) { exit; }

class AISEO_Local_Stores {
    const KEY = '_aiseo_location';

    public static function init() {
        add_action('add_meta_boxes_page', array(__CLASS__, 'box'));
        add_action('add_meta_boxes_product', array(__CLASS__, 'box'));
        add_action('save_post_page', array(__CLASS__, 'save'));
        add_shortcode('aiseo_locations', array(__CLASS__, 'directory'));
        add_filter('the_content', array(__CLASS__, 'details'), 20);
    }

    public static function box($post) {
        if ($post->post_type === 'product' && function_exists('wc_get_product')) {
            add_meta_box('aiseo-product-review', __('Product search checks', 'seo-wordpress'), array(__CLASS__, 'review'), 'product', 'normal');
        } elseif ($post->post_type === 'page') {
            add_meta_box('aiseo-location', __('Business location', 'seo-wordpress'), array(__CLASS__, 'editor'), 'page', 'normal', 'low');
        }
    }

    private static function labels() {
        return array('name' => __('Location name', 'seo-wordpress'), 'streetAddress' => __('Street address', 'seo-wordpress'),
            'addressLocality' => __('City', 'seo-wordpress'), 'addressRegion' => __('Region', 'seo-wordpress'),
            'postalCode' => __('Postal code', 'seo-wordpress'), 'addressCountry' => __('Two-letter country code', 'seo-wordpress'),
            'telephone' => __('Telephone', 'seo-wordpress'), 'areaServed' => __('Service area', 'seo-wordpress'),
            'hours' => __('Weekly hours, one per line (Monday 09:00-17:00)', 'seo-wordpress'),
            'exceptions' => __('Special dates, one per line (2027-01-01 closed or 2027-01-02 10:00-15:00)', 'seo-wordpress'));
    }

    public static function editor($post) {
        $data = (array) get_post_meta($post->ID, self::KEY, true);
        wp_nonce_field('aiseo_location_' . $post->ID, 'aiseo_location_nonce');
        echo '<details ' . ($data && !empty($data['enabled']) ? 'open' : '') . '><summary>' . esc_html__('Show a physical branch on this page', 'seo-wordpress') . '</summary>';
        echo '<label><input type="checkbox" name="aiseo_branch[enabled]" value="1" ' . checked(!empty($data['enabled']), true, false) . '> ' .
            esc_html__('Publish contact details below the content and include this page in [aiseo_locations].', 'seo-wordpress') . '</label>';
        echo '<p>' . esc_html__('Use a separate page per location. Add a name, street, city and country for structured data. Check any scheduling errors below after saving.', 'seo-wordpress') . '</p>';
        foreach (self::labels() as $key => $label) {
            echo '<p><label>' . esc_html($label) . '<br>';
            if ($key === 'hours' || $key === 'exceptions') {
                echo '<textarea class="widefat" rows="3" name="aiseo_branch[' . esc_attr($key) . ']">' . esc_textarea($data[$key] ?? '') . '</textarea>';
            } else {
                echo '<input class="widefat" name="aiseo_branch[' . esc_attr($key) . ']" value="' . esc_attr($data[$key] ?? '') . '">';
            }
            echo '</label></p>';
        }
        if (!empty($data['enabled']) && !self::node($post->ID)) {
            echo '<p role="alert">' . esc_html__('Location markup is paused. Check required address fields, country code and hours. Use full English day names and 24-hour times.', 'seo-wordpress') . '</p>';
        }
        echo '</details>';
    }

    public static function save($id) {
        if (empty($_POST['aiseo_location_nonce']) || !wp_verify_nonce(sanitize_text_field(wp_unslash($_POST['aiseo_location_nonce'])), 'aiseo_location_' . $id)
            || !current_user_can('edit_post', $id) || wp_is_post_autosave($id) || wp_is_post_revision($id)) {
            return;
        }
        $data = isset($_POST['aiseo_branch']) && is_array($_POST['aiseo_branch']) ? array_map('sanitize_textarea_field', wp_unslash($_POST['aiseo_branch'])) : array();
        $data = array_filter(array_intersect_key($data, self::labels()), 'strlen');
        if (!empty($_POST['aiseo_branch']['enabled'])) {
            $data['enabled'] = true;
        }
        if ($data) {
            update_post_meta($id, self::KEY, wp_slash($data));
        } else {
            delete_post_meta($id, self::KEY);
        }
    }

    public static function node($id) {
        $data = get_post_meta($id, self::KEY, true);
        if (empty($data['enabled']) || empty($data['name']) || empty($data['streetAddress']) || empty($data['addressLocality'])
            || !preg_match('/^[a-z]{2}$/iD', $data['addressCountry'] ?? '')) {
            return array();
        }
        $address = array_intersect_key($data, array_flip(array('streetAddress', 'addressLocality', 'addressRegion', 'postalCode', 'addressCountry')));
        $address['addressCountry'] = strtoupper($address['addressCountry']);
        $node = array('@type' => 'LocalBusiness', '@id' => home_url('/#location-' . $id), 'name' => $data['name'],
            'url' => get_permalink($id), 'address' => array('@type' => 'PostalAddress') + $address);
        $node += array_intersect_key($data, array_flip(array('telephone', 'areaServed')));
        if (get_option('aiseo_site_represents', 'organization') !== 'person') {
            $node['parentOrganization'] = array('@id' => home_url('/#organization'));
        }
        foreach (array('hours' => 'openingHoursSpecification', 'exceptions' => 'specialOpeningHoursSpecification') as $field => $property) {
            foreach (preg_split('/\R/', trim($data[$field] ?? ''), -1, PREG_SPLIT_NO_EMPTY) as $line) {
                if (!preg_match('/^(\S+)\s+(closed|(?:[01]\d|2[0-3]):[0-5]\d-(?:[01]\d|2[0-3]):[0-5]\d)$/D', trim($line), $m)) {
                    return array();
                }
                $row = array('@type' => 'OpeningHoursSpecification');
                if ($field === 'hours') {
                    if (!in_array($m[1], array('Monday','Tuesday','Wednesday','Thursday','Friday','Saturday','Sunday'), true)) {
                        return array();
                    }
                    $row['dayOfWeek'] = 'https://schema.org/' . $m[1];
                } else {
                    $date = DateTime::createFromFormat('!Y-m-d', $m[1]);
                    if (!$date || $date->format('Y-m-d') !== $m[1]) {
                        return array();
                    }
                    $row['validFrom'] = $m[1];
                    $row['validThrough'] = $m[1];
                }
                list($row['opens'], $row['closes']) = explode('-', $m[2] === 'closed' ? '00:00-00:00' : $m[2]);
                $node[$property][] = $row;
            }
        }
        return $node;
    }

    public static function details($content) {
        if (!is_page() || !is_main_query() || !in_the_loop() || post_password_required() || get_the_ID() !== get_queried_object_id()) {
            return $content;
        }
        $data = get_post_meta(get_the_ID(), self::KEY, true);
        if (empty($data['enabled'])) {
            return $content;
        }
        $html = '<section class="aiseo-location"><h2>' . esc_html($data['name'] ?? get_the_title()) . '</h2>';
        foreach (array_keys(self::labels()) as $key) {
            if ($key !== 'name' && !empty($data[$key])) {
                $html .= '<div>' . nl2br(esc_html($data[$key])) . '</div>';
            }
        }
        return $content . $html . '</section>';
    }

    public static function directory() {
        $items = '';
        $pages = get_posts(array('post_type' => 'page', 'post_status' => 'publish', 'has_password' => false, 'orderby' => 'title',
            'order' => 'ASC', 'posts_per_page' => -1, 'fields' => 'ids',
            // phpcs:ignore WordPress.DB.SlowDBQuery.slow_db_query_meta_key -- Restrict directory to the indexed key on pages explicitly marked as branches.
            'meta_key' => self::KEY));
        if ($pages) {
            update_meta_cache('post', $pages);
        }
        foreach ($pages as $id) {
            $data = get_post_meta($id, self::KEY, true);
            if (!empty($data['enabled']) && !AISEO_Meta::post_is_noindex($id)) {
                $items .= '<li><a href="' . esc_url(get_permalink($id)) . '">' . esc_html($data['name'] ?? get_the_title($id)) .
                    '</a> ' . esc_html($data['addressLocality'] ?? '') . '</li>';
            }
        }
        return $items ? '<ul class="aiseo-locations">' . $items . '</ul>' : '';
    }

    public static function product_checks($main) {
        $issues = array();
        if (!in_array($main['@type'] ?? '', array('Product', 'ProductGroup'), true)) {
            return array(__('No product markup. Check catalog visibility, prices and product status.', 'seo-wordpress'));
        }
        $seen = array();
        foreach ($main['hasVariant'] ?? array($main) as $item) {
            $name = ($item['name'] ?? '') . ' ' . ($item['sku'] ?? '');
            $offer = $item['offers'] ?? array();
            if (empty($item['name']) || (empty($item['image']) && empty($main['image']))) {
                $issues[] = $name . ' · ' . __('Check the product name and main image.', 'seo-wordpress');
            }
            if (!is_numeric($offer['price'] ?? $offer['lowPrice'] ?? null) || !preg_match('/^[A-Z]{3}$/D', $offer['priceCurrency'] ?? '')) {
                $issues[] = $name . ' · ' . __('Review price and currency for this offer.', 'seo-wordpress');
            }
            if (empty($offer['availability'])) {
                $issues[] = $name . ' · ' . __('Check stock availability.', 'seo-wordpress');
            }
            $codes = array_intersect_key($item, array_flip(array('gtin','gtin8','gtin12','gtin13','gtin14','sku','mpn')));
            if (!$codes) {
                $issues[] = $name . ' · ' . __('Add a real product identifier if one is assigned.', 'seo-wordpress');
            }
            foreach ($codes as $key => $code) {
                $token = substr($key, 0, 4) . ':' . $code;
                if (isset($seen[$token]) && $key !== 'mpn') {
                    $issues[] = $name . ' · ' . __('Duplicate variant identifier', 'seo-wordpress') . ' ' . $code;
                }
                $seen[$token] = true;
            }
            if (empty($offer['shippingDetails']) || empty($offer['hasMerchantReturnPolicy'])) {
                $issues[] = $name . ' · ' . __('Optional details to review for physical goods include shipping and returns.', 'seo-wordpress');
            }
        }
        return array_unique($issues);
    }

    public static function review($post) {
        if (!get_option('aiseo_enable_schema', '1')) {
            esc_html_e('Structured data is disabled.', 'seo-wordpress');
            return;
        }
        $schema = (new AISEO_Schema())->generate_schema($post->ID);
        $issues = self::product_checks($schema['main'] ?? array());
        echo '<p>' . esc_html__('Checks the saved data. Compare offers with the storefront after publishing.', 'seo-wordpress') . '</p><ul>';
        foreach ($issues as $message) {
            echo '<li>' . esc_html($message) . '</li>';
        }
        echo '</ul><a href="' . esc_url(add_query_arg('url', get_permalink($post), 'https://search.google.com/test/rich-results')) . '">' . esc_html__('Test public result eligibility', 'seo-wordpress') . '</a>';
    }
}

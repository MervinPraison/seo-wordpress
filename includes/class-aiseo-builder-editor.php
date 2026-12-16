<?php
/**
 * Shared SEO controls in supported page builders.
 *
 * @package AISEO
 */

if (!defined('ABSPATH')) {
    exit;
}

class AISEO_Builder_Editor {
    public function init() {
        add_action('elementor/documents/register_controls', array($this, 'register_elementor_controls'));
        add_action('elementor/editor/after_enqueue_scripts', array($this, 'enqueue_editor_script'));
        add_filter('builder/settings/page/controls_data', array($this, 'register_bricks_controls'));
        add_action('wp_enqueue_scripts', array($this, 'enqueue_bricks_editor_script'));
        add_filter('bricks/frontend/disable_seo', array($this, 'disable_bricks_seo'));
        add_filter('bricks/frontend/disable_opengraph', array($this, 'disable_bricks_opengraph'));
    }

    public function register_elementor_controls($document) {
        $post = get_post($document->get_main_id());
        $control = $this->editor_control($post);
        if ($control === '') {
            return;
        }
        $document->start_controls_section('aiseo_document_search_snippet', array(
            'label' => __('Praison AI SEO', 'seo-wordpress'),
            'tab' => \Elementor\Controls_Manager::TAB_SETTINGS,
        ));
        $document->add_control('aiseo_document_search_snippet_editor', array(
            'type' => \Elementor\Controls_Manager::RAW_HTML,
            'raw' => $control,
        ));
        $document->end_controls_section();
    }

    public function register_bricks_controls($data) {
        if (!function_exists('bricks_is_builder_main') || !bricks_is_builder_main()) {
            return $data;
        }
        $control = $this->editor_control(get_queried_object());
        if ($control !== '') {
            $data['controls']['aiseoSearchSnippet'] = array(
                'label' => esc_html__('Praison AI SEO', 'seo-wordpress'),
                'type' => 'info',
                'content' => $control,
            );
        }
        return $data;
    }

    public function enqueue_bricks_editor_script() {
        if (function_exists('bricks_is_builder_main') && bricks_is_builder_main() && $this->can_edit(get_queried_object())) {
            $this->enqueue_editor_script();
        }
    }

    public function enqueue_editor_script() {
        wp_enqueue_style('aiseo-builder-editor', AISEO_PLUGIN_URL . 'admin/css/aiseo-builder-editor.css', array(), AISEO_VERSION);
        wp_enqueue_script('aiseo-builder-editor', AISEO_PLUGIN_URL . 'admin/js/aiseo-builder-editor.js', array(), AISEO_VERSION, true);
        wp_localize_script('aiseo-builder-editor', 'aiseoBuilderEditor', array(
            'nonce' => wp_create_nonce('wp_rest'),
            'title' => __('SEO title', 'seo-wordpress'),
            'description' => __('Meta description', 'seo-wordpress'),
            'canonical' => __('Canonical URL', 'seo-wordpress'),
            'keyword' => __('Focus keyword', 'seo-wordpress'),
            'social' => __('Social title', 'seo-wordpress'),
            'save' => __('Save SEO metadata', 'seo-wordpress'),
            'saved' => __('SEO metadata saved.', 'seo-wordpress'),
            'loading' => __('Loading SEO metadata…', 'seo-wordpress'),
            'saving' => __('Saving SEO metadata…', 'seo-wordpress'),
            'error' => __('Could not load or save SEO metadata. Try again or open the WordPress editor.', 'seo-wordpress'),
            'help' => __('Leave a field blank to use its default format. These fields save separately from the page layout.', 'seo-wordpress'),
        ));
    }

    public function disable_bricks_seo($disabled) {
        return $disabled || (is_singular() && $this->supports(get_queried_object()));
    }

    public function disable_bricks_opengraph($disabled) {
        return $disabled || (
            !in_array(get_option('aiseo_enable_social_tags', '1'), array(false, 0, '0', ''), true)
            && $this->disable_bricks_seo(false)
        );
    }

    private function supports($post) {
        return $post instanceof WP_Post && $post->post_type !== 'attachment'
            && is_post_type_viewable($post->post_type);
    }

    private function can_edit($post) {
        return $this->supports($post) && current_user_can('edit_post', $post->ID);
    }

    private function editor_control($post) {
        if (!$this->can_edit($post)) {
            return '';
        }
        $edit_url = get_edit_post_link($post->ID, 'raw');
        if (!$edit_url) {
            return '';
        }
        $markup = '<a href="' . esc_url(add_query_arg('aiseo_panel', 'seo', $edit_url)) . '" target="_blank" rel="noopener">'
            . esc_html__('Open the WordPress SEO editor', 'seo-wordpress') . '</a>';
        $type = get_post_type_object($post->post_type);
        if (!$type->show_in_rest || !post_type_supports($type->name, 'custom-fields')) {
            return $markup;
        }
        $route = function_exists('rest_get_route_for_post') ? rest_get_route_for_post($post) : '';
        if ($route === '' && !empty($type->rest_controller_class) && $type->rest_controller_class !== 'WP_REST_Posts_Controller') {
            return $markup;
        }
        if ($route === '') {
            $namespace = empty($type->rest_namespace) ? 'wp/v2' : $type->rest_namespace;
            $base = empty($type->rest_base) ? $type->name : $type->rest_base;
            $route = $namespace . '/' . $base . '/' . $post->ID;
        }
        $endpoint = add_query_arg(array(
            'context' => 'edit',
            '_fields' => 'meta._aiseo_meta_title,meta._aiseo_meta_description,meta._aiseo_canonical_url,meta._aiseo_focus_keyword,meta._aiseo_og_title',
        ), rest_url($route));
        return '<div class="aiseo-builder-control" data-endpoint="' . esc_url($endpoint) . '">' . $markup . '</div>';
    }
}

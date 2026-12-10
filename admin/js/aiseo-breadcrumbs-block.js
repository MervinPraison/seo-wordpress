/**
 * Gutenberg breadcrumbs block (apiVersion 3).
 *
 * @package AISEO
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.blocks || !wp.element || !wp.i18n) {
        return;
    }

    var el = wp.element.createElement;
    var registerBlockType = wp.blocks.registerBlockType;
    var ServerSideRender = wp.serverSideRender;
    var useBlockProps = wp.blockEditor && wp.blockEditor.useBlockProps;
    var InspectorControls = wp.blockEditor && wp.blockEditor.InspectorControls;
    var TextControl = wp.components && wp.components.TextControl;
    var PanelBody = wp.components && wp.components.PanelBody;
    var i18n = window.aiseoBreadcrumbsBlock && aiseoBreadcrumbsBlock.i18n ? aiseoBreadcrumbsBlock.i18n : {};

    function text(key, fallback) {
        return i18n[key] || fallback;
    }

    registerBlockType('aiseo/breadcrumbs', {
        apiVersion: 3,
        title: text('title', wp.i18n.__('AISEO Breadcrumbs', 'seo-wordpress')),
        description: text('description', wp.i18n.__('Breadcrumb trail for the current page.', 'seo-wordpress')),
        icon: 'arrow-right-alt',
        category: 'widgets',
        attributes: {
            separator: { type: 'string', default: '' },
            homeText: { type: 'string', default: '' }
        },
        supports: {
            html: false
        },
        edit: function (props) {
            var blockProps = useBlockProps ? useBlockProps({ className: 'aiseo-breadcrumbs-editor' }) : { className: 'aiseo-breadcrumbs-editor' };
            var attributes = props.attributes;
            var inspector = InspectorControls && PanelBody && TextControl
                ? el(InspectorControls, {},
                    el(PanelBody, { title: text('settings', wp.i18n.__('Breadcrumb settings', 'seo-wordpress')), initialOpen: true },
                        el(TextControl, {
                            label: text('separator', wp.i18n.__('Separator', 'seo-wordpress')),
                            value: attributes.separator,
                            onChange: function (value) {
                                props.setAttributes({ separator: value });
                            }
                        }),
                        el(TextControl, {
                            label: text('home', wp.i18n.__('Home label', 'seo-wordpress')),
                            value: attributes.homeText,
                            onChange: function (value) {
                                props.setAttributes({ homeText: value });
                            }
                        })
                    )
                )
                : null;
            var preview = ServerSideRender
                ? el(ServerSideRender, {
                    block: 'aiseo/breadcrumbs',
                    attributes: attributes
                })
                : el('p', {}, text('placeholder', wp.i18n.__('Breadcrumb trail', 'seo-wordpress')));
            return el('div', blockProps, inspector, preview);
        },
        save: function () {
            return null;
        }
    });
})(window.wp);

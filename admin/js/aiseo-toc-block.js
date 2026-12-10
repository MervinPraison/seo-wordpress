/**
 * Table of contents Gutenberg block.
 *
 * @package AISEO
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.blocks || !wp.element || !wp.components || !wp.data) {
        return;
    }

    var el = wp.element.createElement;
    var registerBlockType = wp.blocks.registerBlockType;
    var TextControl = wp.components.TextControl;
    var useSelect = wp.data.useSelect;
    var i18n = window.aiseoTocBlock && aiseoTocBlock.i18n ? aiseoTocBlock.i18n : {};

    function text(key, fallback) {
        return i18n[key] || fallback;
    }

    function plainHeading(content) {
        return String(content || '').replace(/<[^>]+>/g, '').trim();
    }

    function collectHeadings(blocks, found) {
        (blocks || []).forEach(function (block) {
            if (block.name === 'core/heading') {
                var level = block.attributes && block.attributes.level ? block.attributes.level : 2;
                var label = plainHeading(block.attributes && block.attributes.content);
                if ((level === 2 || level === 3) && label) {
                    found.push({ level: level, text: label });
                }
            }
            if (block.innerBlocks && block.innerBlocks.length) {
                collectHeadings(block.innerBlocks, found);
            }
        });
        return found;
    }

    function diviHeadings(content) {
        var found = [];
        var pattern = /\[et_pb_heading\b([^\]]*)\]/gi;
        var match;
        while ((match = pattern.exec(String(content || '')))) {
            var attrs = match[1];
            var levelMatch = /\bheader_level=["']h([1-6])["']/i.exec(attrs);
            var level = levelMatch ? parseInt(levelMatch[1], 10) : 2;
            if (level !== 2 && level !== 3) {
                continue;
            }
            var title = /\btitle=["']([^"']+)["']/i.exec(attrs);
            if (title && title[1].replace(/\s+/g, ' ').trim()) {
                found.push({ level: level, text: title[1].replace(/\s+/g, ' ').trim() });
            }
        }
        return found;
    }

    function builderHeadings() {
        var found = [];
        var items = window.aiseoTocBlock && aiseoTocBlock.builderHeadings ? aiseoTocBlock.builderHeadings : [];
        (items || []).forEach(function (heading) {
            var label = plainHeading(heading && heading.text);
            var level = heading && heading.level ? parseInt(heading.level, 10) : 0;
            var id = heading && typeof heading.id === 'string' ? heading.id.trim() : '';
            if ((level === 2 || level === 3) && label && id) {
                found.push({ level: level, text: label });
            }
        });
        return found;
    }

    function mergeHeadings(contentHeadings, builder) {
        var used = {};
        var merged = (contentHeadings || []).map(function (heading) {
            var key = plainHeading(heading && heading.text).toLowerCase();
            (builder || []).forEach(function (item, index) {
                if (used[index] || !key) {
                    return;
                }
                if (plainHeading(item && item.text).toLowerCase() === key) {
                    used[index] = true;
                }
            });
            return heading;
        });
        (builder || []).forEach(function (item, index) {
            if (!used[index]) {
                merged.push(item);
            }
        });
        return merged;
    }

    registerBlockType('aiseo/toc', {
        apiVersion: 2,
        title: text('title', 'Table of contents'),
        description: text('description', 'Lists the headings on this page.'),
        icon: 'editor-ul',
        category: 'widgets',
        attributes: {
            title: { type: 'string', default: '' }
        },
        supports: { html: false },
        edit: function (props) {
            var headings = useSelect(function (select) {
                var editor = select('core/block-editor');
                var found = (editor && editor.getBlocks) ? collectHeadings(editor.getBlocks(), []) : [];
                var store = select('core/editor');
                var content = (store && store.getEditedPostContent) ? store.getEditedPostContent() : '';
                return mergeHeadings(found.concat(diviHeadings(content)), builderHeadings());
            }, []);

            var items = headings.map(function (heading, index) {
                return el('li', { key: 'toc-' + index, className: 'aiseo-toc-level-' + heading.level }, heading.text);
            });

            return el('nav', { className: 'aiseo-table-of-contents', id: 'toc' },
                el(TextControl, {
                    label: text('heading', 'Heading'),
                    value: props.attributes.title || '',
                    placeholder: text('title', 'Table of contents'),
                    onChange: function (value) {
                        props.setAttributes({ title: value });
                    }
                }),
                items.length ? el('ol', {}, items) : el('p', {}, text('empty', 'Add a heading to this page. Heading blocks and Divi heading modules are listed. An Elementor or Bricks heading is listed when that heading already has an HTML id.')),
                el('p', { className: 'description' }, text('help', 'The list uses Heading blocks and Divi heading modules. An Elementor or Bricks heading is listed when that heading already has an HTML id. Analysis can recognise this table of contents.'))
            );
        },
        save: function () {
            return null;
        }
    });
})(window.wp);

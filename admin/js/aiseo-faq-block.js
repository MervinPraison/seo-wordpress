/**
 * FAQ Gutenberg block (apiVersion 3).
 *
 * @package AISEO
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.blocks || !wp.element || !wp.components || !wp.i18n) {
        return;
    }

    var el = wp.element.createElement;
    var registerBlockType = wp.blocks.registerBlockType;
    var useBlockProps = wp.blockEditor && wp.blockEditor.useBlockProps;
    var TextControl = wp.components.TextControl;
    var TextareaControl = wp.components.TextareaControl;
    var Button = wp.components.Button;
    var i18n = window.aiseoFaqBlock && aiseoFaqBlock.i18n ? aiseoFaqBlock.i18n : {};

    function text(key, fallback) {
        return i18n[key] || fallback;
    }

    registerBlockType('aiseo/faq', {
        apiVersion: 3,
        title: text('title', wp.i18n.__('AISEO FAQ', 'seo-wordpress')),
        description: text('description', wp.i18n.__('Questions and answers for FAQ schema.', 'seo-wordpress')),
        icon: 'editor-help',
        category: 'widgets',
        attributes: {
            questions: { type: 'array', default: [] }
        },
        supports: { html: false },
        edit: function (props) {
            var blockProps = useBlockProps ? useBlockProps({ className: 'aiseo-faq-editor' }) : { className: 'aiseo-faq-editor' };
            var questions = Array.isArray(props.attributes.questions) ? props.attributes.questions.slice() : [];

            function updateItem(index, key, value) {
                var next = questions.slice();
                var row = Object.assign({ question: '', answer: '' }, next[index] || {});
                row[key] = value;
                next[index] = row;
                props.setAttributes({ questions: next });
            }

            function addItem() {
                props.setAttributes({ questions: questions.concat([{ question: '', answer: '' }]) });
            }

            function removeItem(index) {
                props.setAttributes({ questions: questions.filter(function (item, i) { return i !== index; }) });
            }

            var rows = questions.map(function (item, index) {
                return el('div', { key: 'faq-' + index, className: 'aiseo-faq-editor-item' },
                    el(TextControl, {
                        label: text('question', wp.i18n.__('Question', 'seo-wordpress')),
                        value: item.question || '',
                        onChange: function (value) {
                            updateItem(index, 'question', value);
                        }
                    }),
                    el(TextareaControl, {
                        label: text('answer', wp.i18n.__('Answer', 'seo-wordpress')),
                        value: item.answer || '',
                        onChange: function (value) {
                            updateItem(index, 'answer', value);
                        }
                    }),
                    el(Button, {
                        isDestructive: true,
                        variant: 'link',
                        onClick: function () {
                            removeItem(index);
                        }
                    }, text('remove', wp.i18n.__('Remove', 'seo-wordpress')))
                );
            });

            return el('div', blockProps,
                rows.length ? rows : el('p', {}, text('empty', wp.i18n.__('Add a question to show an FAQ on this page.', 'seo-wordpress'))),
                el(Button, { variant: 'secondary', onClick: addItem }, text('add', wp.i18n.__('Add question', 'seo-wordpress')))
            );
        },
        save: function () {
            return null;
        }
    });
})(window.wp);

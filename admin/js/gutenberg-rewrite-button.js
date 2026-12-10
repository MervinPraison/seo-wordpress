/**
 * Block toolbar dropdown for non-destructive AI rewriting of text blocks.
 *
 * Uses native fetch (no jQuery), restricts to text-attribute blocks, and
 * displays a preview Popover with Replace / Insert below / Discard controls.
 *
 * @package AISEO
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.hooks || !wp.compose || !wp.element || !wp.components || !wp.data || !wp.i18n) {
        return;
    }

    var addFilter = wp.hooks.addFilter;
    var createHigherOrderComponent = wp.compose.createHigherOrderComponent;
    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var useState = wp.element.useState;
    var BlockControls = wp.blockEditor && wp.blockEditor.BlockControls;
    var ToolbarGroup = wp.components.ToolbarGroup;
    var ToolbarDropdownMenu = wp.components.ToolbarDropdownMenu;
    var Popover = wp.components.Popover;
    var Button = wp.components.Button;
    var Spinner = wp.components.Spinner;
    var Notice = wp.components.Notice;
    var select = wp.data.select;
    var dispatch = wp.data.dispatch;
    var __ = wp.i18n.__;

    if (!BlockControls) {
        return;
    }

    var rewriteModes = [
        { title: __('Fix grammar', 'seo-wordpress'), icon: 'yes', mode: 'grammar' },
        { title: __('Improve clarity', 'seo-wordpress'), icon: 'visibility', mode: 'clarity' },
        { title: __('Shorten', 'seo-wordpress'), icon: 'editor-contract', mode: 'concise' },
        { title: __('Professional tone', 'seo-wordpress'), icon: 'businessman', mode: 'professional' },
        { title: __('Casual tone', 'seo-wordpress'), icon: 'smiley', mode: 'casual' },
        { title: __('Simplify', 'seo-wordpress'), icon: 'lightbulb', mode: 'simplify' }
    ];

    var supportedBlocks = [
        'core/paragraph',
        'core/heading',
        'core/list-item',
        'core/verse',
        'core/pullquote'
    ];

    function getRuntimeConfig() {
        var g = window.aiseoGutenbergData || {};
        var e = window.aiseoEditorConfig || {};
        return {
            ajaxUrl: g.ajaxUrl || e.ajaxUrl || window.ajaxurl || '/wp-admin/admin-ajax.php',
            nonce: g.nonce || e.adminNonce || ''
        };
    }

    function getBlockAttrKey(blockName) {
        if (blockName === 'core/pullquote') {
            return 'value';
        }
        return 'content';
    }

    function htmlToPlainText(html) {
        var raw = String(html || '');
        if (!raw) {
            return '';
        }
        if (typeof DOMParser !== 'undefined') {
            var doc = new DOMParser().parseFromString(raw, 'text/html');
            return ((doc.body && doc.body.textContent) || '').trim();
        }
        return raw.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function extractRewrittenText(res) {
        if (!res || !res.success || !res.data) {
            return '';
        }
        if (typeof res.data === 'string') {
            return res.data.trim();
        }
        if (typeof res.data.rewritten === 'string') {
            return res.data.rewritten.trim();
        }
        return '';
    }

    function notifyEditor(msg, status) {
        var notices = dispatch('core/notices');
        if (notices && typeof notices.createNotice === 'function') {
            notices.createNotice(status || 'warning', msg, { type: 'snackbar' });
        }
    }

    var withRewriteButton = createHigherOrderComponent(function (BlockEdit) {
        return function (props) {
            var isSupported = supportedBlocks.indexOf(props.name) !== -1;
            var showButton = props.isSelected && isSupported;

            var statePair = useState({
                open: false,
                loading: false,
                modeTitle: '',
                rewritten: '',
                error: ''
            });
            var previewState = statePair[0];
            var setPreviewState = statePair[1];

            function closePreview() {
                setPreviewState({
                    open: false,
                    loading: false,
                    modeTitle: '',
                    rewritten: '',
                    error: ''
                });
            }

            function requestRewrite(modeObj) {
                var block = select('core/block-editor').getBlock(props.clientId);
                if (!block) {
                    return;
                }
                var attrKey = getBlockAttrKey(block.name);
                var rawContent = (block.attributes && block.attributes[attrKey]) || '';
                var plainText = htmlToPlainText(rawContent);
                if (!plainText) {
                    notifyEditor(__('This block has no text to rewrite.', 'seo-wordpress'), 'warning');
                    return;
                }

                var cfg = getRuntimeConfig();
                setPreviewState({
                    open: true,
                    loading: true,
                    modeTitle: modeObj.title,
                    rewritten: '',
                    error: ''
                });

                var body = new URLSearchParams();
                body.append('action', 'aiseo_rewrite_content');
                body.append('nonce', cfg.nonce);
                body.append('content', String(rawContent));
                body.append('mode', modeObj.mode);
                body.append('minimal', '1');
                body.append('preserve_meaning', '1');

                fetch(cfg.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                })
                    .then(function (res) { return res.json(); })
                    .then(function (json) {
                        var rewritten = extractRewrittenText(json);
                        if (rewritten) {
                            setPreviewState({
                                open: true,
                                loading: false,
                                modeTitle: modeObj.title,
                                rewritten: rewritten,
                                error: ''
                            });
                        } else {
                            var errMsg = (json && typeof json.data === 'string' && json.data)
                                ? json.data
                                : __('Could not rewrite this block.', 'seo-wordpress');
                            setPreviewState({
                                open: true,
                                loading: false,
                                modeTitle: modeObj.title,
                                rewritten: '',
                                error: errMsg
                            });
                        }
                    })
                    .catch(function () {
                        setPreviewState({
                            open: true,
                            loading: false,
                            modeTitle: modeObj.title,
                            rewritten: '',
                            error: __('Connection error. Please try again.', 'seo-wordpress')
                        });
                    });
            }

            function handleReplace() {
                if (!previewState.rewritten) {
                    closePreview();
                    return;
                }
                var attrKey = getBlockAttrKey(props.name);
                var patch = {};
                patch[attrKey] = previewState.rewritten;
                dispatch('core/block-editor').updateBlockAttributes(props.clientId, patch);
                notifyEditor(__('Block updated with AI rewrite.', 'seo-wordpress'), 'success');
                closePreview();
            }

            function handleInsertBelow() {
                if (!previewState.rewritten || !wp.blocks || !wp.blocks.createBlock) {
                    closePreview();
                    return;
                }
                var beSelect = select('core/block-editor');
                var beDispatch = dispatch('core/block-editor');
                var rootClientId = beSelect.getBlockRootClientId ? beSelect.getBlockRootClientId(props.clientId) : '';
                var idx = beSelect.getBlockIndex ? beSelect.getBlockIndex(props.clientId, rootClientId) : -1;
                var targetBlockName = props.name === 'core/list-item' ? 'core/list-item' : 'core/paragraph';
                var newBlock = wp.blocks.createBlock(targetBlockName, { content: previewState.rewritten });
                beDispatch.insertBlock(newBlock, idx >= 0 ? idx + 1 : undefined, rootClientId || undefined);
                notifyEditor(__('Inserted rewritten block below.', 'seo-wordpress'), 'success');
                closePreview();
            }

            var controls = rewriteModes.map(function (modeObj) {
                return {
                    title: modeObj.title,
                    icon: modeObj.icon,
                    onClick: function () {
                        requestRewrite(modeObj);
                    }
                };
            });

            var popoverEl = previewState.open && Popover ? el(
                Popover,
                {
                    position: 'bottom center',
                    onClose: closePreview,
                    className: 'aiseo-rewrite-popover',
                    focusOnMount: 'firstElement'
                },
                el('div', { className: 'aiseo-rewrite-popover-inner' },
                    el('div', { className: 'aiseo-rewrite-popover-head' },
                        el('strong', null, __('AI Rewrite:', 'seo-wordpress') + ' ' + previewState.modeTitle)
                    ),
                    previewState.loading ? el('div', { className: 'aiseo-rewrite-loading' },
                        el(Spinner, null),
                        el('span', null, __('Rewriting…', 'seo-wordpress'))
                    ) : null,
                    previewState.error ? el(Notice, { status: 'error', isDismissible: false }, previewState.error) : null,
                    !previewState.loading && previewState.rewritten ? el(Fragment, null,
                        el('div', { className: 'aiseo-rewrite-preview-text' }, htmlToPlainText(previewState.rewritten)),
                        el('div', { className: 'aiseo-rewrite-actions' },
                            el(Button, { variant: 'primary', onClick: handleReplace }, __('Replace', 'seo-wordpress')),
                            el(Button, { variant: 'secondary', onClick: handleInsertBelow }, __('Insert below', 'seo-wordpress')),
                            el(Button, { variant: 'tertiary', onClick: closePreview }, __('Discard', 'seo-wordpress'))
                        )
                    ) : null,
                    !previewState.loading && previewState.error ? el('div', { className: 'aiseo-rewrite-actions' },
                        el(Button, { variant: 'tertiary', onClick: closePreview }, __('Close', 'seo-wordpress'))
                    ) : null
                )
            ) : null;

            return el(
                Fragment,
                null,
                el(BlockEdit, props),
                showButton ? el(
                    BlockControls,
                    { group: 'block' },
                    el(ToolbarGroup, null,
                        el(ToolbarDropdownMenu, {
                            icon: 'edit',
                            label: __('AI rewrite', 'seo-wordpress'),
                            controls: controls
                        })
                    )
                ) : null,
                popoverEl
            );
        };
    }, 'withRewriteButton');

    addFilter('editor.BlockEdit', 'aiseo/rewrite-button', withRewriteButton);
})(window.wp);

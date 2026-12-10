/**
 * AISEO Gutenberg AI Optimizer Modal.
 *
 * Opened from the unified AISEO PluginSidebar ("AI Optimize") or editor More menu
 * rather than adding a separate PluginDocumentSettingPanel. Proposes reviewed diffs
 * for _aiseo_meta_title and _aiseo_meta_description (never overwrites post H1 title)
 * and optional text block improvements with explicit Apply / Discard controls.
 *
 * @package AISEO
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.plugins || !wp.element || !wp.components || !wp.data || !wp.i18n) {
        return;
    }

    var registerPlugin = wp.plugins.registerPlugin;
    var PluginMoreMenuItem = (wp.editor && wp.editor.PluginMoreMenuItem) ||
        (wp.editPost && wp.editPost.PluginMoreMenuItem);
    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var useState = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var Modal = wp.components.Modal;
    var Button = wp.components.Button;
    var CheckboxControl = wp.components.CheckboxControl;
    var Spinner = wp.components.Spinner;
    var Notice = wp.components.Notice;
    var useSelect = wp.data.useSelect;
    var useDispatch = wp.data.useDispatch;
    var __ = wp.i18n.__;

    function getRuntimeConfig() {
        var imp = window.aiseoSEOImprover || {};
        var ed = window.aiseoEditorConfig || {};
        var metaboxNonceEl = typeof document !== 'undefined' ? document.getElementById('aiseo_metabox_nonce') : null;
        return {
            ajaxUrl: imp.ajaxUrl || ed.ajaxUrl || window.ajaxurl || '/wp-admin/admin-ajax.php',
            adminNonce: imp.nonce || ed.adminNonce || '',
            metaboxNonce: ed.metaboxNonce || (metaboxNonceEl ? metaboxNonceEl.value : '')
        };
    }

    function ajaxPost(url, params) {
        var body = new URLSearchParams();
        Object.keys(params).forEach(function (k) {
            if (typeof params[k] !== 'undefined' && params[k] !== null) {
                body.append(k, String(params[k]));
            }
        });
        return fetch(url, {
            method: 'POST',
            credentials: 'same-origin',
            headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
            body: body.toString()
        })
            .then(function (res) { return res.json(); })
            .then(function (json) {
                if (json && json.success) {
                    return json.data;
                }
                throw new Error((json && typeof json.data === 'string' && json.data) || __('Request failed.', 'seo-wordpress'));
            });
    }

    function htmlToPlainText(html) {
        var raw = String(html || '');
        if (!raw) {
            return '';
        }
        if (typeof DOMParser !== 'undefined') {
            var parsed = new DOMParser().parseFromString(raw, 'text/html');
            return ((parsed.body && parsed.body.textContent) || '').trim();
        }
        return raw.replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function AISEOOptimizerModal() {
        var openPair = useState(false);
        var isOpen = openPair[0];
        var setIsOpen = openPair[1];

        var busyPair = useState(false);
        var isBusy = busyPair[0];
        var setIsBusy = busyPair[1];

        var scorePair = useState(null);
        var currentScore = scorePair[0];
        var setCurrentScore = scorePair[1];

        var statusPair = useState(null);
        var statusMsg = statusPair[0];
        var setStatusMsg = statusPair[1];

        var proposalsPair = useState([]);
        var proposals = proposalsPair[0];
        var setProposals = proposalsPair[1];

        useEffect(function () {
            function onOpen() {
                setIsOpen(true);
            }
            window.addEventListener('aiseo-open-optimizer', onOpen);
            return function () {
                window.removeEventListener('aiseo-open-optimizer', onOpen);
            };
        }, []);

        var post = useSelect(function (select) {
            var editor = select('core/editor');
            var blockEditor = select('core/block-editor');
            return {
                postId: (editor && editor.getCurrentPostId && editor.getCurrentPostId()) || 0,
                postTitle: (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('title')) || '',
                slug: (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('slug')) || '',
                content: (editor && editor.getEditedPostContent && editor.getEditedPostContent()) || '',
                meta: (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('meta')) || {},
                blocks: (blockEditor && blockEditor.getBlocks && blockEditor.getBlocks()) || []
            };
        }, []);

        var editPost = useDispatch('core/editor').editPost;
        var updateBlockAttributes = useDispatch('core/block-editor').updateBlockAttributes;

        function runLiveAnalysis(cfg) {
            var meta = post.meta || {};
            if (cfg.metaboxNonce) {
                return ajaxPost(cfg.ajaxUrl, {
                    action: 'aiseo_metabox_analyze_content',
                    nonce: cfg.metaboxNonce,
                    post_id: post.postId,
                    content: post.content,
                    title: post.postTitle,
                    meta_title: meta._aiseo_meta_title || '',
                    meta_description: meta._aiseo_meta_description || '',
                    focus_keyword: meta._aiseo_focus_keyword || '',
                    slug: post.slug
                });
            }
            return ajaxPost(cfg.ajaxUrl, {
                action: 'aiseo_analyze_content',
                nonce: cfg.adminNonce,
                post_id: post.postId,
                content: post.content,
                title: post.postTitle,
                meta_title: meta._aiseo_meta_title || '',
                meta_description: meta._aiseo_meta_description || '',
                focus_keyword: meta._aiseo_focus_keyword || ''
            });
        }

        function generateProposals() {
            if (!post.postId) {
                setStatusMsg({ status: 'warning', text: __('Save a draft before running AI Optimize.', 'seo-wordpress') });
                return;
            }
            var cfg = getRuntimeConfig();
            var meta = post.meta || {};
            setIsBusy(true);
            setProposals([]);
            setStatusMsg({ status: 'info', text: __('Analyzing live content and generating suggestions…', 'seo-wordpress') });

            runLiveAnalysis(cfg).then(function (analysisData) {
                var score = analysisData && typeof analysisData.overall_score !== 'undefined'
                    ? parseInt(analysisData.overall_score, 10)
                    : 0;
                setCurrentScore(score);

                var nextProposals = [];
                var tasks = [];

                // Generate improved SEO Meta Title (NEVER overwrites post H1 title)
                if (cfg.metaboxNonce) {
                    tasks.push(
                        ajaxPost(cfg.ajaxUrl, {
                            action: 'aiseo_metabox_generate_title',
                            nonce: cfg.metaboxNonce,
                            post_id: post.postId,
                            content: post.content,
                            focus_keyword: meta._aiseo_focus_keyword || ''
                        }).then(function (newTitle) {
                            if (typeof newTitle === 'string' && newTitle.trim()) {
                                nextProposals.push({
                                    id: 'meta_title',
                                    type: 'meta',
                                    metaKey: '_aiseo_meta_title',
                                    label: __('SEO Title (meta)', 'seo-wordpress'),
                                    before: meta._aiseo_meta_title || post.postTitle || '',
                                    after: newTitle.trim(),
                                    selected: true
                                });
                            }
                        }).catch(function () { return null; })
                    );

                    // Generate improved Meta Description
                    tasks.push(
                        ajaxPost(cfg.ajaxUrl, {
                            action: 'aiseo_metabox_generate_description',
                            nonce: cfg.metaboxNonce,
                            post_id: post.postId,
                            content: post.content,
                            focus_keyword: meta._aiseo_focus_keyword || ''
                        }).then(function (newDesc) {
                            if (typeof newDesc === 'string' && newDesc.trim()) {
                                nextProposals.push({
                                    id: 'meta_description',
                                    type: 'meta',
                                    metaKey: '_aiseo_meta_description',
                                    label: __('Meta Description', 'seo-wordpress'),
                                    before: meta._aiseo_meta_description || '',
                                    after: newDesc.trim(),
                                    selected: true
                                });
                            }
                        }).catch(function () { return null; })
                    );
                } else {
                    tasks.push(
                        ajaxPost(cfg.ajaxUrl, {
                            action: 'aiseo_improve_seo_meta',
                            nonce: cfg.adminNonce,
                            post_id: post.postId,
                            current_title: meta._aiseo_meta_title || post.postTitle,
                            analysis: JSON.stringify(analysisData)
                        }).then(function (data) {
                            var improvedTitle = data && (data.meta_title || data.title);
                            var improvedDesc = data && (data.meta_description || data.description);
                            if (improvedTitle) {
                                nextProposals.push({
                                    id: 'meta_title',
                                    type: 'meta',
                                    metaKey: '_aiseo_meta_title',
                                    label: __('SEO Title (meta)', 'seo-wordpress'),
                                    before: meta._aiseo_meta_title || '',
                                    after: String(improvedTitle).trim(),
                                    selected: true
                                });
                            }
                            if (improvedDesc) {
                                nextProposals.push({
                                    id: 'meta_description',
                                    type: 'meta',
                                    metaKey: '_aiseo_meta_description',
                                    label: __('Meta Description', 'seo-wordpress'),
                                    before: meta._aiseo_meta_description || '',
                                    after: String(improvedDesc).trim(),
                                    selected: true
                                });
                            }
                        }).catch(function () { return null; })
                    );
                }

                // Propose clarity rewrite for up to 2 long paragraph blocks (non-destructive review)
                var candidateBlocks = post.blocks.filter(function (b) {
                    if (b.name !== 'core/paragraph' || !b.attributes || !b.attributes.content) {
                        return false;
                    }
                    var plain = htmlToPlainText(b.attributes.content);
                    return plain.split(/\s+/).filter(Boolean).length >= 25;
                }).slice(0, 2);

                candidateBlocks.forEach(function (block, idx) {
                    tasks.push(
                        ajaxPost(cfg.ajaxUrl, {
                            action: 'aiseo_rewrite_content',
                            nonce: cfg.adminNonce,
                            content: block.attributes.content,
                            mode: 'clarity'
                        }).then(function (data) {
                            var rewritten = typeof data === 'string' ? data : (data && data.rewritten ? data.rewritten : '');
                            if (rewritten && rewritten.trim() && rewritten.trim() !== String(block.attributes.content).trim()) {
                                nextProposals.push({
                                    id: 'block-' + block.clientId,
                                    type: 'block',
                                    clientId: block.clientId,
                                    label: __('Paragraph block', 'seo-wordpress') + ' #' + (idx + 1),
                                    before: htmlToPlainText(block.attributes.content),
                                    after: rewritten.trim(),
                                    afterPreview: htmlToPlainText(rewritten.trim()),
                                    selected: false
                                });
                            }
                        }).catch(function () { return null; })
                    );
                });

                return Promise.all(tasks).then(function () {
                    setProposals(nextProposals);
                    if (nextProposals.length) {
                        setStatusMsg({ status: 'success', text: __('Review proposed changes below before applying.', 'seo-wordpress') });
                    } else {
                        setStatusMsg({ status: 'warning', text: __('No suggestions were returned. Check your AI provider settings.', 'seo-wordpress') });
                    }
                });
            }).catch(function (err) {
                setStatusMsg({ status: 'error', text: String(err && err.message ? err.message : err) });
            }).then(function () {
                setIsBusy(false);
            });
        }

        function toggleProposal(id, checked) {
            setProposals(proposals.map(function (item) {
                if (item.id === id) {
                    return Object.assign({}, item, { selected: checked });
                }
                return item;
            }));
        }

        function applySelected() {
            var metaPatch = {};
            var hasMeta = false;
            var appliedCount = 0;

            proposals.forEach(function (item) {
                if (!item.selected) {
                    return;
                }
                if (item.type === 'meta' && item.metaKey) {
                    metaPatch[item.metaKey] = item.after;
                    hasMeta = true;
                    appliedCount++;
                } else if (item.type === 'block' && item.clientId) {
                    updateBlockAttributes(item.clientId, { content: item.after });
                    appliedCount++;
                }
            });

            // Never mutate post H1 title — only write _aiseo_meta_title / _aiseo_meta_description to meta.
            if (hasMeta) {
                editPost({ meta: Object.assign({}, post.meta || {}, metaPatch) });
            }

            setStatusMsg({
                status: 'success',
                text: appliedCount > 0
                    ? __('Applied', 'seo-wordpress') + ' ' + appliedCount + ' ' + __('change(s). Remember to save your post.', 'seo-wordpress')
                    : __('No changes selected.', 'seo-wordpress')
            });
            setProposals([]);
        }

        return el(
            Fragment,
            null,
            PluginMoreMenuItem ? el(
                PluginMoreMenuItem,
                {
                    icon: 'chart-line',
                    onClick: function () { setIsOpen(true); }
                },
                __('AISEO AI Optimize', 'seo-wordpress')
            ) : null,
            isOpen && Modal ? el(
                Modal,
                {
                    title: __('AISEO AI Optimizer', 'seo-wordpress'),
                    onRequestClose: function () { setIsOpen(false); },
                    className: 'aiseo-optimizer-modal'
                },
                el('div', { className: 'aiseo-optimizer-body' },
                    currentScore !== null ? el('p', null,
                        el('strong', null, __('Analyzed SEO score:', 'seo-wordpress') + ' ' + currentScore + '/100')
                    ) : null,
                    statusMsg ? el(Notice, { status: statusMsg.status, isDismissible: false }, statusMsg.text) : null,
                    el('p', { className: 'aiseo-muted' },
                        __('Generates reviewed SEO title, meta description, and readability suggestions without overwriting your post H1 heading or blocks until you approve them.', 'seo-wordpress')
                    ),
                    !proposals.length ? el('div', { className: 'aiseo-optimizer-actions' },
                        el(Button, {
                            variant: 'primary',
                            disabled: isBusy,
                            onClick: generateProposals
                        }, isBusy ? el(Fragment, null, el(Spinner, null), ' ', __('Analyzing…', 'seo-wordpress')) : __('Generate Suggestions', 'seo-wordpress')),
                        el(Button, {
                            variant: 'tertiary',
                            onClick: function () { setIsOpen(false); }
                        }, __('Close', 'seo-wordpress'))
                    ) : el(Fragment, null,
                        el('div', { className: 'aiseo-optimizer-diffs' },
                            proposals.map(function (item) {
                                return el('div', { key: item.id, className: 'aiseo-optimizer-diff-card' },
                                    el(CheckboxControl, {
                                        label: item.label,
                                        checked: Boolean(item.selected),
                                        onChange: function (checked) { toggleProposal(item.id, checked); }
                                    }),
                                    el('div', { className: 'aiseo-diff-before' },
                                        el('strong', null, __('Current:', 'seo-wordpress') + ' '),
                                        item.before || __('(empty)', 'seo-wordpress')
                                    ),
                                    el('div', { className: 'aiseo-diff-after' },
                                        el('strong', null, __('Proposed:', 'seo-wordpress') + ' '),
                                        item.afterPreview || item.after
                                    )
                                );
                            })
                        ),
                        el('div', { className: 'aiseo-optimizer-actions' },
                            el(Button, { variant: 'primary', onClick: applySelected }, __('Apply Selected', 'seo-wordpress')),
                            el(Button, { variant: 'secondary', onClick: function () { setProposals([]); } }, __('Discard', 'seo-wordpress'))
                        )
                    )
                )
            ) : null
        );
    }

    registerPlugin('aiseo-seo-improver', {
        render: AISEOOptimizerModal
    });
})(window.wp);

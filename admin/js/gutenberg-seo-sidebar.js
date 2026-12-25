/**
 * Unified AISEO Gutenberg PluginSidebar with live toolbar score pill
 * and 5-tab interface (General, Readability, Social, Schema, Advanced).
 *
 * @package AISEO
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.plugins || !wp.element || !wp.components || !wp.data || !wp.i18n) {
        return;
    }

    var registerPlugin = wp.plugins.registerPlugin;
    var PluginSidebar = (wp.editor && wp.editor.PluginSidebar) ||
        (wp.editPost && wp.editPost.PluginSidebar);
    var PluginSidebarMoreMenuItem = (wp.editor && wp.editor.PluginSidebarMoreMenuItem) ||
        (wp.editPost && wp.editPost.PluginSidebarMoreMenuItem);
    var el = wp.element.createElement;
    var Fragment = wp.element.Fragment;
    var useState = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var useMemo = wp.element.useMemo;
    var useRef = wp.element.useRef;
    var TabPanel = wp.components.TabPanel;
    var TextControl = wp.components.TextControl;
    var TextareaControl = wp.components.TextareaControl;
    var CheckboxControl = wp.components.CheckboxControl;
    var ToggleControl = wp.components.ToggleControl;
    var SelectControl = wp.components.SelectControl;
    var Button = wp.components.Button;
    var Notice = wp.components.Notice;
    var Spinner = wp.components.Spinner;
    var useSelect = wp.data.useSelect;
    var useDispatch = wp.data.useDispatch;
    var __ = wp.i18n.__;
    var apiFetch = wp.apiFetch;
    var MediaUpload = (wp.blockEditor && wp.blockEditor.MediaUpload) || (wp.editor && wp.editor.MediaUpload);

    if (!PluginSidebar) {
        return;
    }

    function getRuntimeConfig() {
        var sidebarCfg = window.aiseoSidebar || {};
        var editorCfg = window.aiseoEditorConfig || {};
        var metaboxNonceEl = typeof document !== 'undefined' ? document.getElementById('aiseo_metabox_nonce') : null;
        return {
            ajaxUrl: sidebarCfg.ajaxUrl || editorCfg.ajaxUrl || window.ajaxurl || '/wp-admin/admin-ajax.php',
            openSeoPanel: Boolean(sidebarCfg.openSeoPanel),
            metaboxNonce: sidebarCfg.metaboxNonce || sidebarCfg.nonce || editorCfg.metaboxNonce || (metaboxNonceEl ? metaboxNonceEl.value : ''),
            aiReady: typeof sidebarCfg.aiReady !== 'undefined' ? Boolean(sidebarCfg.aiReady) : (typeof editorCfg.aiReady !== 'undefined' ? Boolean(editorCfg.aiReady) : true),
            canRedirect: typeof sidebarCfg.canRedirect !== 'undefined' ? Boolean(sidebarCfg.canRedirect) : Boolean(editorCfg.canRedirect),
            siteUrl: sidebarCfg.siteUrl || editorCfg.siteUrl || (window.location ? window.location.origin : ''),
            siteName: sidebarCfg.siteName || editorCfg.siteName || '',
            separator: sidebarCfg.separator || editorCfg.separator || '|',
            duplicateKeywordCount: typeof sidebarCfg.duplicateKeywordCount === 'number'
                ? sidebarCfg.duplicateKeywordCount
                : (typeof editorCfg.duplicateKeywordCount === 'number' ? editorCfg.duplicateKeywordCount : null),
            duplicatePostTitle: sidebarCfg.duplicatePostTitle || editorCfg.duplicatePostTitle || ''
        };
    }

    function escapeHtml(str) {
        return String(str || '')
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function flagOn(value) {
        return value === true || value === 1 || value === '1';
    }

    function isSafeUrl(url) {
        if (typeof url !== 'string') {
            return false;
        }
        var trimmed = url.trim();
        return /^https?:\/\//i.test(trimmed) || (trimmed.charAt(0) === '/' && trimmed.charAt(1) !== '/');
    }

    function fallbackAnalyze(input) {
        var title = String(input.metaTitle || input.title || '');
        var desc = String(input.metaDescription || '');
        var score = 40;
        if (title.length >= 30 && title.length <= 60) { score += 30; }
        if (desc.length >= 120 && desc.length <= 160) { score += 30; }
        return {
            score: Math.min(100, score),
            grade: score >= 80 ? 'good' : (score >= 50 ? 'ok' : 'poor'),
            counts: { pass: 0, warn: 0, fail: 0 },
            groups: { basic: [], links_media: [], readability: [] },
            stats: {
                words: 0,
                readingMinutes: 1,
                titleChars: title.length,
                titlePx: Math.round(title.length * 9.5),
                descChars: desc.length,
                descPx: Math.round(desc.length * 7),
                flesch: 0,
                passivePct: 0,
                transitionPct: 0
            }
        };
    }

    function expandVariables(str, postTitle, sep, siteName, categoryName) {
        return String(str || '')
            .replace(/%title%/g, postTitle || '')
            .replace(/%sep%/g, sep || '|')
            .replace(/%sitename%/g, siteName || '')
            .replace(/%category%/g, categoryName || '');
    }

    function meterTone(len, min, max, hard, px, pxMax) {
        if (!len) { return ''; }
        if (len >= min && len <= max && (!pxMax || px <= pxMax)) { return 'is-good'; }
        if (len > hard || (pxMax && px > pxMax)) { return 'is-poor'; }
        return 'is-warn';
    }

    function renderMeter(len, min, max, hard, px, pxMax) {
        var pct = Math.min(100, Math.round((len / hard) * 100));
        var tone = meterTone(len, min, max, hard, px, pxMax);
        return el('div', { className: 'aiseo-meter-track aiseo-sidebar-meter', 'aria-hidden': 'true' },
            el('div', { className: 'aiseo-meter-fill ' + tone, style: { width: pct + '%' } })
        );
    }

    function ScorePillIcon(props) {
        var score = typeof props.score === 'number' ? props.score : 0;
        var grade = props.grade || 'poor';
        return el('span', {
            className: 'aiseo-toolbar-score-pill is-' + grade,
            'aria-label': __('AISEO score:', 'seo-wordpress') + ' ' + score
        }, String(score));
    }

    function renderCheckList(items) {
        if (!items || !items.length) {
            return el('p', { className: 'aiseo-muted' }, __('No checks available yet.', 'seo-wordpress'));
        }
        return el('ul', { className: 'aiseo-gutenberg-checks' }, items.map(function (item) {
            var cls = item.legacyStatus || (item.status === 'pass' ? 'good' : (item.status === 'fail' ? 'poor' : 'warning'));
            return el('li', { key: item.id, className: 'aiseo-check-' + cls },
                el('strong', null, item.label + ': '),
                item.message
            );
        }));
    }

    function UnifiedSEOSidebar() {
        var cfg = useMemo(getRuntimeConfig, []);

        var editorState = useSelect(function (select) {
            var editor = select('core/editor');
            var core = select('core');
            var meta = (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('meta')) || {};
            var featuredId = (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('featured_media')) || 0;
            var ogImageId = parseInt(meta._aiseo_og_image, 10) || 0;
            var assignedCatIds = (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('categories')) || [];

            var ogMedia = (ogImageId && core && core.getMedia) ? core.getMedia(ogImageId) : null;
            var featuredMedia = (featuredId && core && core.getMedia) ? core.getMedia(featuredId) : null;

            var categories = [];
            if (Array.isArray(assignedCatIds) && assignedCatIds.length && core && core.getEntityRecords) {
                var catRecords = core.getEntityRecords('taxonomy', 'category', {
                    include: assignedCatIds,
                    per_page: 50
                });
                if (Array.isArray(catRecords)) {
                    categories = catRecords;
                }
            }

            return {
                meta: meta,
                content: (editor && editor.getEditedPostContent && editor.getEditedPostContent()) || '',
                postId: (editor && editor.getCurrentPostId && editor.getCurrentPostId()) || 0,
                postTitle: (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('title')) || '',
                slug: (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('slug')) || '',
                permalink: (editor && editor.getPermalink && editor.getPermalink()) || '',
                ogImageUrl: (ogMedia && ogMedia.source_url) || '',
                featuredImageUrl: (featuredMedia && featuredMedia.source_url) || '',
                assignedCatIds: Array.isArray(assignedCatIds) ? assignedCatIds : [],
                categories: categories
            };
        }, []);

        var editPost = useDispatch('core/editor').editPost;
        var meta = editorState.meta || {};

        var serpDeviceState = useState('desktop');
        var serpDevice = serpDeviceState[0];
        var setSerpDevice = serpDeviceState[1];

        var socialPlatformState = useState('facebook');
        var socialPlatform = socialPlatformState[0];
        var setSocialPlatform = socialPlatformState[1];

        var generatingState = useState('');
        var generatingField = generatingState[0];
        var setGeneratingField = generatingState[1];

        var noticeState = useState(null);
        var notice = noticeState[0];
        var setNotice = noticeState[1];

        var relatedState = useState([]);
        var relatedList = relatedState[0];
        var setRelatedList = relatedState[1];

        var relatedStatusState = useState('idle');
        var relatedStatus = relatedStatusState[0];
        var setRelatedStatus = relatedStatusState[1];
        var relatedRequest = useRef(0);

        var copiedIdState = useState(0);
        var copiedId = copiedIdState[0];
        var setCopiedId = copiedIdState[1];

        var insertedIdState = useState(0);
        var insertedId = insertedIdState[0];
        var setInsertedId = insertedIdState[1];

        var dupStatePair = useState({
            count: cfg.duplicateKeywordCount,
            postTitle: cfg.duplicatePostTitle
        });
        var dupState = dupStatePair[0];
        var setDupState = dupStatePair[1];
        var initialKeywordCheckedRef = useRef(false);

        var schemaPreviewOpenState = useState(false);
        var schemaPreviewOpen = schemaPreviewOpenState[0];
        var setSchemaPreviewOpen = schemaPreviewOpenState[1];

        function loadRelatedLinks() {
            if (!editorState.postId || !apiFetch || relatedStatus === 'loading') {
                return;
            }
            var request = ++relatedRequest.current;
            setRelatedList([]);
            setRelatedStatus('loading');
            apiFetch({ path: '/aiseo/v1/internal-linking/suggestions/' + editorState.postId + '?limit=5' })
                .then(function (response) {
                    if (request !== relatedRequest.current) { return; }
                    var items = response && response.data && response.data.suggestions ? response.data.suggestions : [];
                    setRelatedList(items.slice(0, 5));
                    setRelatedStatus('ready');
                })
                .catch(function () {
                    if (request !== relatedRequest.current) { return; }
                    setRelatedStatus('error');
                });
        }

        useEffect(function () {
            setRelatedList([]);
            setRelatedStatus('idle');
            return function () { relatedRequest.current++; };
        }, [editorState.postId]);

        useEffect(function () {
            if (!editorState.postId || !cfg.openSeoPanel) {
                return;
            }
            function openSidebar() {
                var sidebar = 'aiseo-seo-fields/aiseo-unified-sidebar';
                var editorInterface = wp.data.dispatch('core/interface');
                if (editorInterface && editorInterface.enableComplementaryArea) {
                    editorInterface.enableComplementaryArea('core', sidebar);
                    return;
                }
                var editPostStore = wp.data.dispatch('core/edit-post');
                if (editPostStore && editPostStore.openGeneralSidebar) {
                    editPostStore.openGeneralSidebar(sidebar);
                }
            }
            var frame;
            function openAfterLayout() {
                frame = window.requestAnimationFrame(openSidebar);
            }
            // The editor can close complementary panels while it initializes the mobile layout.
            if (document.readyState === 'complete') {
                openAfterLayout();
            } else {
                window.addEventListener('load', openAfterLayout, { once: true });
            }
            return function () {
                window.removeEventListener('load', openAfterLayout);
                window.cancelAnimationFrame(frame);
            };
        }, [editorState.postId, cfg.openSeoPanel]);

        function updateMeta(key, value) {
            var next = {};
            next[key] = value;
            editPost({ meta: Object.assign({}, meta, next) });
        }

        var title = typeof meta._aiseo_meta_title === 'string' ? meta._aiseo_meta_title : '';
        var description = typeof meta._aiseo_meta_description === 'string' ? meta._aiseo_meta_description : '';
        var keyword = typeof meta._aiseo_focus_keyword === 'string' ? meta._aiseo_focus_keyword : '';
        var extra = typeof meta._aiseo_additional_keywords === 'string' ? meta._aiseo_additional_keywords : '';
        var primaryCategory = parseInt(meta._aiseo_primary_category, 10) || 0;
        var noindex = flagOn(meta._aiseo_noindex);
        var nofollow = flagOn(meta._aiseo_nofollow);
        var noarchive = flagOn(meta._aiseo_noarchive);
        var nosnippet = flagOn(meta._aiseo_nosnippet);
        var noimageindex = flagOn(meta._aiseo_noimageindex);
        var maxSnippet = typeof meta._aiseo_max_snippet === 'string' ? meta._aiseo_max_snippet : '';
        var maxImagePreview = typeof meta._aiseo_max_image_preview === 'string' ? meta._aiseo_max_image_preview : '';
        var maxVideoPreview = typeof meta._aiseo_max_video_preview === 'string' ? meta._aiseo_max_video_preview : '';
        var excludeSitemap = flagOn(meta._aiseo_exclude_sitemap);
        var cornerstone = flagOn(meta._aiseo_cornerstone);
        var ogTitle = typeof meta._aiseo_og_title === 'string' ? meta._aiseo_og_title : '';
        var ogDescription = typeof meta._aiseo_og_description === 'string' ? meta._aiseo_og_description : '';
        var ogImage = parseInt(meta._aiseo_og_image, 10) || 0;
        var twitterCard = typeof meta._aiseo_twitter_card_type === 'string' ? meta._aiseo_twitter_card_type : '';
        var schemaType = typeof meta._aiseo_schema_type === 'string' && meta._aiseo_schema_type !== '' ? meta._aiseo_schema_type : 'auto';
        var eventStart = typeof meta._aiseo_event_start === 'string' ? meta._aiseo_event_start : '';
        var eventLocation = typeof meta._aiseo_event_location === 'string' ? meta._aiseo_event_location : '';
        var jobLocation = typeof meta._aiseo_job_location === 'string' ? meta._aiseo_job_location : '';
        var jobType = typeof meta._aiseo_job_type === 'string' && meta._aiseo_job_type !== '' ? meta._aiseo_job_type : 'FULL_TIME';
        var jobThrough = typeof meta._aiseo_job_through === 'string' ? meta._aiseo_job_through : '';
        var canonical = typeof meta._aiseo_canonical_url === 'string' ? meta._aiseo_canonical_url : '';
        var breadcrumbTitle = typeof meta._aiseo_breadcrumb_title === 'string' ? meta._aiseo_breadcrumb_title : '';
        var redirectTo = typeof meta._aiseo_redirect_to === 'string' ? meta._aiseo_redirect_to : '';
        var redirectType = typeof meta._aiseo_redirect_type === 'string' ? meta._aiseo_redirect_type : '';
        var faqItems = Array.isArray(meta._aiseo_faqs) ? meta._aiseo_faqs : [];

        var primaryCategoryName = '';
        if (editorState.categories.length) {
            var matchedCat = null;
            if (primaryCategory) {
                for (var ci = 0; ci < editorState.categories.length; ci++) {
                    if (parseInt(editorState.categories[ci].id, 10) === primaryCategory) {
                        matchedCat = editorState.categories[ci];
                        break;
                    }
                }
            }
            primaryCategoryName = (matchedCat && matchedCat.name) || (editorState.categories[0] && editorState.categories[0].name) || '';
        }

        useEffect(function () {
            var trimmed = String(keyword || '').trim();
            if (!trimmed) {
                initialKeywordCheckedRef.current = true;
                setDupState({ count: null, postTitle: '' });
                return;
            }
            if (!initialKeywordCheckedRef.current && typeof cfg.duplicateKeywordCount === 'number') {
                initialKeywordCheckedRef.current = true;
                return;
            }
            initialKeywordCheckedRef.current = true;

            var cancelled = false;
            var timer = setTimeout(function () {
                var body = new URLSearchParams();
                body.append('action', 'aiseo_check_keyword_unique');
                body.append('nonce', cfg.metaboxNonce);
                body.append('post_id', String(editorState.postId || 0));
                body.append('focus_keyword', trimmed);

                fetch(cfg.ajaxUrl, {
                    method: 'POST',
                    credentials: 'same-origin',
                    headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                    body: body.toString()
                })
                    .then(function (res) { return res.json(); })
                    .then(function (json) {
                        if (cancelled || !json || !json.success || !json.data) {
                            return;
                        }
                        var cnt = typeof json.data.count === 'number' ? json.data.count : null;
                        setDupState({
                            count: cnt,
                            postTitle: String(json.data.first_post_title || '')
                        });
                    })
                    .catch(function () {
                        /* Ignore transient uniqueness lookup errors. */
                    });
            }, 450);

            return function () {
                cancelled = true;
                clearTimeout(timer);
            };
        }, [keyword, editorState.postId]);

        var expandedTitle = title ? expandVariables(title, editorState.postTitle, cfg.separator, cfg.siteName, primaryCategoryName) : '';
        var expandedDesc = description ? expandVariables(description, editorState.postTitle, cfg.separator, cfg.siteName, primaryCategoryName) : '';
        var snippetTitle = expandedTitle || editorState.postTitle || '';
        var snippetUrl = String(canonical || editorState.permalink || '').replace(/^https?:\/\//i, '').split('?')[0];

        var analysis = useMemo(function () {
            var payload = {
                title: editorState.postTitle,
                metaTitle: expandedTitle,
                metaDescription: expandedDesc,
                focusKeyword: keyword,
                secondaryKeywords: extra,
                slug: editorState.slug,
                contentHtml: editorState.content,
                siteUrl: cfg.siteUrl,
                duplicateKeywordCount: dupState.count,
                duplicatePostTitle: dupState.postTitle
            };
            if (window.AISEOLiveAnalyzer && typeof window.AISEOLiveAnalyzer.analyze === 'function') {
                return window.AISEOLiveAnalyzer.analyze(payload);
            }
            return fallbackAnalyze(payload);
        }, [editorState.postTitle, expandedTitle, expandedDesc, keyword, extra, editorState.slug, editorState.content, cfg.siteUrl, dupState.count, dupState.postTitle]);

        var aiUnavailableHint = __('Configure an AI Connector in Settings → Connectors or AISEO Settings', 'seo-wordpress');

        function generateWithAI(field) {
            if (!cfg.aiReady) {
                setNotice({ status: 'warning', text: aiUnavailableHint });
                return;
            }
            if (!editorState.postId) {
                setNotice({ status: 'warning', text: __('Save a draft before generating with AI.', 'seo-wordpress') });
                return;
            }
            setGeneratingField(field);
            setNotice(null);

            var body = new URLSearchParams();
            body.append('action', 'aiseo_metabox_generate_' + field);
            body.append('post_id', String(editorState.postId));
            body.append('nonce', cfg.metaboxNonce);
            body.append('content', editorState.content || '');
            body.append('focus_keyword', keyword || '');

            fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8' },
                body: body.toString()
            })
                .then(function (res) { return res.json(); })
                .then(function (json) {
                    if (json && json.success && typeof json.data === 'string') {
                        var metaKey = field === 'keyword'
                            ? '_aiseo_focus_keyword'
                            : (field === 'title' ? '_aiseo_meta_title' : '_aiseo_meta_description');
                        updateMeta(metaKey, json.data);
                        setNotice({ status: 'success', text: __('Generated with AI. Review before saving.', 'seo-wordpress') });
                    } else {
                        setNotice({ status: 'error', text: String((json && json.data) || __('Could not generate content.', 'seo-wordpress')) });
                    }
                })
                .catch(function () {
                    setNotice({ status: 'error', text: __('Connection error. Please try again.', 'seo-wordpress') });
                })
                .then(function () {
                    setGeneratingField('');
                });
        }

        function copyLinkUrl(item) {
            if (!item || !isSafeUrl(item.post_url)) {
                return;
            }
            if (navigator.clipboard && navigator.clipboard.writeText) {
                navigator.clipboard.writeText(item.post_url).then(function () {
                    setCopiedId(item.post_id);
                    setTimeout(function () { setCopiedId(0); }, 2000);
                }).catch(function () {});
            }
        }

        function insertInternalLink(item) {
            if (!item || !isSafeUrl(item.post_url) || !wp.blocks || !wp.blocks.createBlock) {
                return;
            }
            var beDispatch = wp.data.dispatch && wp.data.dispatch('core/block-editor');
            if (!beDispatch || typeof beDispatch.insertBlocks !== 'function') {
                return;
            }
            var safeUrl = item.post_url.trim();
            var linkLabel = String(item.post_title || safeUrl).trim();
            var anchorHtml = '<a href="' + escapeHtml(safeUrl) + '">' + escapeHtml(linkLabel) + '</a>';
            var block = wp.blocks.createBlock('core/paragraph', { content: anchorHtml });
            beDispatch.insertBlocks(block);
            setInsertedId(item.post_id);
            setTimeout(function () { setInsertedId(0); }, 2000);
            var notices = wp.data.dispatch && wp.data.dispatch('core/notices');
            if (notices && typeof notices.createNotice === 'function') {
                notices.createNotice('success', __('Inserted internal link block.', 'seo-wordpress'), { type: 'snackbar' });
            }
        }

        function buildJsonLdPreview() {
            var typeMap = {
                auto: 'Article',
                article: 'Article',
                blogposting: 'BlogPosting',
                webpage: 'WebPage',
                newsarticle: 'NewsArticle',
                product: 'Product',
                howto: 'HowTo',
                recipe: 'Recipe',
                event: 'Event',
                course: 'Course',
                jobposting: 'JobPosting'
            };
            var mainNode = {
                '@type': typeMap[schemaType] || 'Article',
                headline: snippetTitle || __('Untitled', 'seo-wordpress'),
                description: expandedDesc,
                url: editorState.permalink || ''
            };
            if (schemaType === 'event') {
                if (eventStart) { mainNode.startDate = eventStart; }
                if (eventLocation) { mainNode.location = { '@type': 'Place', name: eventLocation }; }
            } else if (schemaType === 'jobposting') {
                mainNode.employmentType = jobType;
                if (jobLocation) { mainNode.jobLocation = { '@type': 'Place', name: jobLocation }; }
                if (jobThrough) { mainNode.validThrough = jobThrough; }
            }
            var graph = [mainNode];
            var validFaqs = faqItems.filter(function (f) { return f && f.question && f.answer; });
            if (validFaqs.length) {
                graph.push({
                    '@type': 'FAQPage',
                    mainEntity: validFaqs.map(function (f) {
                        return {
                            '@type': 'Question',
                            name: f.question,
                            acceptedAnswer: { '@type': 'Answer', text: f.answer }
                        };
                    })
                });
            }
            return JSON.stringify({ '@context': 'https://schema.org', '@graph': graph }, null, 2);
        }

        function updateFaqItem(index, field, val) {
            var next = faqItems.map(function (item) {
                return { question: (item && item.question) || '', answer: (item && item.answer) || '' };
            });
            if (!next[index]) {
                next[index] = { question: '', answer: '' };
            }
            next[index][field] = val;
            updateMeta('_aiseo_faqs', next);
        }

        function addFaqItem() {
            if (faqItems.length >= 20) {
                return;
            }
            updateMeta('_aiseo_faqs', faqItems.concat([{ question: '', answer: '' }]));
        }

        function removeFaqItem(index) {
            updateMeta('_aiseo_faqs', faqItems.filter(function (item, idx) { return idx !== index; }));
        }

        function renderGeneralTab() {
            var categoryOptions = [{ label: __('First category', 'seo-wordpress'), value: '0' }];
            editorState.categories.forEach(function (cat) {
                categoryOptions.push({ label: cat.name || ('#' + cat.id), value: String(cat.id) });
            });

            return el('div', { className: 'aiseo-sidebar-tab-body' },
                notice ? el(Notice, {
                    status: notice.status,
                    isDismissible: true,
                    onRemove: function () { setNotice(null); }
                }, notice.text) : null,

                // Score summary header + AI Optimize button
                el('div', { className: 'aiseo-sidebar-score-bar' },
                    el('div', { className: 'aiseo-sidebar-score-meta' },
                        el(ScorePillIcon, { score: analysis.score, grade: analysis.grade }),
                        el('span', { className: 'aiseo-sidebar-score-counts' },
                            analysis.counts.pass + ' ' + __('pass', 'seo-wordpress') + ' · ' +
                            analysis.counts.warn + ' ' + __('warn', 'seo-wordpress') + ' · ' +
                            analysis.counts.fail + ' ' + __('fail', 'seo-wordpress')
                        )
                    ),
                    el(Button, {
                        variant: 'secondary',
                        size: 'small',
                        onClick: function () {
                            window.dispatchEvent(new CustomEvent('aiseo-open-optimizer'));
                        }
                    }, __('AI Optimize', 'seo-wordpress'))
                ),

                // Desktop/Mobile SERP Preview
                el('div', { className: 'aiseo-preview-head aiseo-sidebar-serp-head' },
                    el('strong', null, __('Search preview', 'seo-wordpress')),
                    el('div', { className: 'aiseo-preview-device', role: 'group' },
                        el('button', {
                            type: 'button',
                            className: 'aiseo-device-btn' + (serpDevice === 'desktop' ? ' is-active' : ''),
                            'aria-pressed': serpDevice === 'desktop' ? 'true' : 'false',
                            onClick: function () { setSerpDevice('desktop'); }
                        }, __('Desktop', 'seo-wordpress')),
                        el('button', {
                            type: 'button',
                            className: 'aiseo-device-btn' + (serpDevice === 'mobile' ? ' is-active' : ''),
                            'aria-pressed': serpDevice === 'mobile' ? 'true' : 'false',
                            onClick: function () { setSerpDevice('mobile'); }
                        }, __('Mobile', 'seo-wordpress'))
                    )
                ),
                el('div', { className: 'aiseo-preview-content aiseo-gutenberg-snippet', 'data-device': serpDevice },
                    el('div', { className: 'aiseo-snippet-url' }, snippetUrl || cfg.siteUrl),
                    el('div', { className: 'aiseo-snippet-title' }, snippetTitle || __('Untitled', 'seo-wordpress')),
                    el('div', { className: 'aiseo-snippet-description' }, expandedDesc || __('Add a meta description to preview your search snippet.', 'seo-wordpress'))
                ),

                !cfg.aiReady ? el('p', { className: 'components-base-control__help aiseo-ai-setup-note' }, aiUnavailableHint) : null,

                // Focus Keyword + AI button
                el('div', { className: 'aiseo-sidebar-ai-row' },
                    el('span', { className: 'aiseo-sidebar-field-label' }, __('Focus keyword', 'seo-wordpress')),
                    el(Button, {
                        variant: 'secondary',
                        size: 'small',
                        disabled: !cfg.aiReady || Boolean(generatingField),
                        title: !cfg.aiReady ? aiUnavailableHint : undefined,
                        onClick: function () { generateWithAI('keyword'); }
                    }, generatingField === 'keyword' ? el(Spinner) : __('Generate with AI', 'seo-wordpress'))
                ),
                el(TextControl, {
                    label: __('Focus keyword', 'seo-wordpress'),
                    hideLabelFromVision: true,
                    value: keyword,
                    placeholder: __('e.g. wordpress seo', 'seo-wordpress'),
                    onChange: function (value) { updateMeta('_aiseo_focus_keyword', value); }
                }),

                el(TextareaControl, {
                    label: __('Secondary keywords', 'seo-wordpress'),
                    value: extra,
                    rows: 2,
                    onChange: function (value) { updateMeta('_aiseo_additional_keywords', value); },
                    help: __('Up to four phrases, separated by commas.', 'seo-wordpress')
                }),

                // SEO Title + AI button + variable chips + px meter
                el('div', { className: 'aiseo-sidebar-ai-row' },
                    el('span', { className: 'aiseo-sidebar-field-label' }, __('SEO title', 'seo-wordpress')),
                    el(Button, {
                        variant: 'secondary',
                        size: 'small',
                        disabled: !cfg.aiReady || Boolean(generatingField),
                        title: !cfg.aiReady ? aiUnavailableHint : undefined,
                        onClick: function () { generateWithAI('title'); }
                    }, generatingField === 'title' ? el(Spinner) : __('Generate with AI', 'seo-wordpress'))
                ),
                el(TextControl, {
                    label: __('SEO title', 'seo-wordpress'),
                    hideLabelFromVision: true,
                    value: title,
                    placeholder: editorState.postTitle || __('Auto-generated from title template', 'seo-wordpress'),
                    onChange: function (value) { updateMeta('_aiseo_meta_title', value); },
                    help: analysis.stats.titleChars + ' / 60 · ' + analysis.stats.titlePx + ' / 580px'
                }),
                el('div', { className: 'aiseo-var-chips' },
                    ['%title%', '%sep%', '%sitename%', '%category%'].map(function (tok) {
                        return el('button', {
                            key: tok,
                            type: 'button',
                            className: 'aiseo-var-chip',
                            onClick: function () {
                                var spacer = title && !/\s$/.test(title) ? ' ' : '';
                                updateMeta('_aiseo_meta_title', title + spacer + tok);
                            }
                        }, tok);
                    })
                ),
                renderMeter(analysis.stats.titleChars, 30, 60, 65, analysis.stats.titlePx, 580),

                // Meta Description + AI button + px meter
                el('div', { className: 'aiseo-sidebar-ai-row' },
                    el('span', { className: 'aiseo-sidebar-field-label' }, __('Meta description', 'seo-wordpress')),
                    el(Button, {
                        variant: 'secondary',
                        size: 'small',
                        disabled: !cfg.aiReady || Boolean(generatingField),
                        title: !cfg.aiReady ? aiUnavailableHint : undefined,
                        onClick: function () { generateWithAI('description'); }
                    }, generatingField === 'description' ? el(Spinner) : __('Generate with AI', 'seo-wordpress'))
                ),
                el(TextareaControl, {
                    label: __('Meta description', 'seo-wordpress'),
                    hideLabelFromVision: true,
                    value: description,
                    rows: 3,
                    placeholder: __('Auto-generated if empty', 'seo-wordpress'),
                    onChange: function (value) { updateMeta('_aiseo_meta_description', value); },
                    help: analysis.stats.descChars + ' / 160 · ' + analysis.stats.descPx + ' / 920px'
                }),
                renderMeter(analysis.stats.descChars, 120, 160, 170, analysis.stats.descPx, 920),

                // Primary Category (filtered to post's assigned categories)
                editorState.assignedCatIds.length > 0 ? el(SelectControl, {
                    label: __('Primary category', 'seo-wordpress'),
                    value: String(primaryCategory),
                    options: categoryOptions,
                    onChange: function (value) { updateMeta('_aiseo_primary_category', parseInt(value, 10) || 0); },
                    help: __('Filtered to categories currently assigned to this post.', 'seo-wordpress')
                }) : null,

                // Collapsible Basic SEO & Links/Media buckets
                el('details', { className: 'aiseo-sidebar-details', open: true },
                    el('summary', null, __('Basic SEO checks', 'seo-wordpress') + ' (' + (analysis.groups.basic || []).length + ')'),
                    renderCheckList(analysis.groups.basic)
                ),
                el('details', { className: 'aiseo-sidebar-details' },
                    el('summary', null, __('Links & Media checks', 'seo-wordpress') + ' (' + (analysis.groups.links_media || []).length + ')'),
                    renderCheckList(analysis.groups.links_media)
                ),

                // Related Internal Links with explicit requests and copy/insert actions.
                el('div', { className: 'aiseo-related-links' },
                    el('div', { className: 'aiseo-sidebar-ai-row' },
                        el('strong', null, __('Internal link suggestions', 'seo-wordpress')),
                        el(Button, {
                            variant: 'link',
                            size: 'small',
                            disabled: !editorState.postId || !apiFetch || relatedStatus === 'loading',
                            onClick: loadRelatedLinks
                        }, __('Get suggestions', 'seo-wordpress'))
                    ),
                    relatedList.length ? relatedList.map(function (item) {
                        var safeHref = isSafeUrl(item.post_url) ? item.post_url : '#';
                        return el('div', { key: String(item.post_id), className: 'aiseo-related-link-row' },
                            el('a', { href: safeHref, target: '_blank', rel: 'noopener noreferrer' }, item.post_title || ''),
                            el('div', { className: 'aiseo-related-link-actions' },
                                el(Button, {
                                    variant: 'secondary',
                                    size: 'small',
                                    disabled: !isSafeUrl(item.post_url),
                                    onClick: function () { insertInternalLink(item); }
                                }, insertedId === item.post_id ? __('Inserted', 'seo-wordpress') : __('Insert link', 'seo-wordpress')),
                                el(Button, {
                                    variant: 'secondary',
                                    size: 'small',
                                    disabled: !isSafeUrl(item.post_url),
                                    onClick: function () { copyLinkUrl(item); }
                                }, copiedId === item.post_id ? __('Copied', 'seo-wordpress') : __('Copy URL', 'seo-wordpress'))
                            )
                        );
                    }) : el('p', { className: 'aiseo-muted', role: 'status' },
                        relatedStatus === 'loading' ? __('Finding related posts…', 'seo-wordpress')
                            : relatedStatus === 'error' ? __('Suggestions could not be loaded. Try again.', 'seo-wordpress')
                                : relatedStatus === 'ready' ? __('No eligible related posts found.', 'seo-wordpress')
                                    : __('Get suggestions for the saved version of this post.', 'seo-wordpress'))
                )
            );
        }

        function renderReadabilityTab() {
            var stats = analysis.stats || {};
            return el('div', { className: 'aiseo-sidebar-tab-body' },
                el('div', { className: 'aiseo-readability-stats aiseo-sidebar-read-grid' },
                    el('div', { className: 'aiseo-read-stat' },
                        el('strong', null, String(stats.flesch || 0)),
                        el('span', null, __('Flesch Ease', 'seo-wordpress'))
                    ),
                    el('div', { className: 'aiseo-read-stat' },
                        el('strong', null, String(stats.words || 0)),
                        el('span', null, __('Words', 'seo-wordpress'))
                    ),
                    el('div', { className: 'aiseo-read-stat' },
                        el('strong', null, String(stats.readingMinutes || 1) + 'm'),
                        el('span', null, __('Read time', 'seo-wordpress'))
                    ),
                    el('div', { className: 'aiseo-read-stat' },
                        el('strong', null, String(stats.passivePct || 0) + '%'),
                        el('span', null, __('Passive voice', 'seo-wordpress'))
                    ),
                    el('div', { className: 'aiseo-read-stat' },
                        el('strong', null, String(stats.transitionPct || 0) + '%'),
                        el('span', null, __('Transitions', 'seo-wordpress'))
                    )
                ),
                el('h4', { className: 'aiseo-sidebar-subheading' }, __('Readability checks', 'seo-wordpress')),
                renderCheckList(analysis.groups.readability)
            );
        }

        function renderSocialTab() {
            var previewImage = editorState.ogImageUrl || editorState.featuredImageUrl || '';
            var cardTitle = ogTitle || snippetTitle || __('Untitled', 'seo-wordpress');
            var cardDesc = ogDescription || expandedDesc || '';
            var isSummary = socialPlatform === 'twitter' && twitterCard === 'summary';
            var host = String(cfg.siteUrl || '').replace(/^https?:\/\//i, '').split('/')[0];

            return el('div', { className: 'aiseo-sidebar-tab-body' },
                el('div', { className: 'aiseo-preview-head aiseo-sidebar-serp-head' },
                    el('strong', null, __('Social share preview', 'seo-wordpress')),
                    el('div', { className: 'aiseo-preview-device', role: 'group' },
                        el('button', {
                            type: 'button',
                            className: 'aiseo-device-btn' + (socialPlatform === 'facebook' ? ' is-active' : ''),
                            'aria-pressed': socialPlatform === 'facebook' ? 'true' : 'false',
                            onClick: function () { setSocialPlatform('facebook'); }
                        }, __('Facebook', 'seo-wordpress')),
                        el('button', {
                            type: 'button',
                            className: 'aiseo-device-btn' + (socialPlatform === 'twitter' ? ' is-active' : ''),
                            'aria-pressed': socialPlatform === 'twitter' ? 'true' : 'false',
                            onClick: function () { setSocialPlatform('twitter'); }
                        }, __('X', 'seo-wordpress'))
                    )
                ),
                el('div', {
                    className: 'aiseo-share-card aiseo-share-card--' + socialPlatform + (isSummary ? ' aiseo-share-card--summary' : ' aiseo-share-card--large')
                },
                    previewImage ? el('img', { src: previewImage, alt: '', className: 'aiseo-share-image' }) : null,
                    el('div', { className: 'aiseo-share-card-body' },
                        el('div', { className: 'aiseo-share-host' }, host),
                        el('div', { className: 'aiseo-share-title' }, cardTitle),
                        el('div', { className: 'aiseo-share-description' }, cardDesc)
                    )
                ),
                el(TextControl, {
                    label: __('Social title', 'seo-wordpress'),
                    value: ogTitle,
                    placeholder: snippetTitle,
                    onChange: function (value) { updateMeta('_aiseo_og_title', value); },
                    help: __('Leave blank to use the SEO title.', 'seo-wordpress')
                }),
                el(TextareaControl, {
                    label: __('Social description', 'seo-wordpress'),
                    value: ogDescription,
                    rows: 3,
                    placeholder: expandedDesc,
                    onChange: function (value) { updateMeta('_aiseo_og_description', value); },
                    help: __('Leave blank to use the meta description.', 'seo-wordpress')
                }),
                el(SelectControl, {
                    label: __('X card type', 'seo-wordpress'),
                    value: twitterCard,
                    options: [
                        { label: __('Automatic', 'seo-wordpress'), value: '' },
                        { label: __('Summary', 'seo-wordpress'), value: 'summary' },
                        { label: __('Summary with large image', 'seo-wordpress'), value: 'summary_large_image' }
                    ],
                    onChange: function (value) { updateMeta('_aiseo_twitter_card_type', value); }
                }),
                el('div', { className: 'aiseo-sidebar-media-actions' },
                    MediaUpload ? el(MediaUpload, {
                        onSelect: function (media) { updateMeta('_aiseo_og_image', media && media.id ? media.id : 0); },
                        allowedTypes: ['image'],
                        value: ogImage,
                        render: function (obj) {
                            return el(Button, { variant: 'secondary', onClick: obj.open }, ogImage ? __('Change image', 'seo-wordpress') : __('Select social image', 'seo-wordpress'));
                        }
                    }) : null,
                    ogImage ? el(Button, {
                        variant: 'link',
                        isDestructive: true,
                        onClick: function () { updateMeta('_aiseo_og_image', 0); }
                    }, __('Remove image', 'seo-wordpress')) : null
                )
            );
        }

        function renderSchemaTab() {
            var richResultsUrl = 'https://search.google.com/test/rich-results?url=' + encodeURIComponent(editorState.permalink || '');
            return el('div', { className: 'aiseo-sidebar-tab-body' },
                el(SelectControl, {
                    label: __('Schema type', 'seo-wordpress'),
                    value: schemaType,
                    options: [
                        { label: __('Automatic', 'seo-wordpress'), value: 'auto' },
                        { label: __('Article', 'seo-wordpress'), value: 'article' },
                        { label: __('Blog posting', 'seo-wordpress'), value: 'blogposting' },
                        { label: __('Web page', 'seo-wordpress'), value: 'webpage' },
                        { label: __('News article', 'seo-wordpress'), value: 'newsarticle' },
                        { label: __('Product', 'seo-wordpress'), value: 'product' },
                        { label: __('How-to', 'seo-wordpress'), value: 'howto' },
                        { label: __('Recipe', 'seo-wordpress'), value: 'recipe' },
                        { label: __('Event', 'seo-wordpress'), value: 'event' },
                        { label: __('Course', 'seo-wordpress'), value: 'course' },
                        { label: __('Job posting', 'seo-wordpress'), value: 'jobposting' }
                    ],
                    onChange: function (value) { updateMeta('_aiseo_schema_type', value); }
                }),

                schemaType === 'event' ? el(Fragment, null,
                    el(TextControl, {
                        label: __('Event start', 'seo-wordpress'),
                        type: 'datetime-local',
                        value: eventStart,
                        onChange: function (value) { updateMeta('_aiseo_event_start', value); }
                    }),
                    el(TextControl, {
                        label: __('Event location', 'seo-wordpress'),
                        value: eventLocation,
                        onChange: function (value) { updateMeta('_aiseo_event_location', value); }
                    })
                ) : null,

                schemaType === 'jobposting' ? el(Fragment, null,
                    el(TextControl, {
                        label: __('Job location', 'seo-wordpress'),
                        value: jobLocation,
                        onChange: function (value) { updateMeta('_aiseo_job_location', value); }
                    }),
                    el(SelectControl, {
                        label: __('Employment type', 'seo-wordpress'),
                        value: jobType,
                        options: [
                            { label: __('Full time', 'seo-wordpress'), value: 'FULL_TIME' },
                            { label: __('Part time', 'seo-wordpress'), value: 'PART_TIME' },
                            { label: __('Contractor', 'seo-wordpress'), value: 'CONTRACTOR' },
                            { label: __('Temporary', 'seo-wordpress'), value: 'TEMPORARY' },
                            { label: __('Intern', 'seo-wordpress'), value: 'INTERN' },
                            { label: __('Volunteer', 'seo-wordpress'), value: 'VOLUNTEER' },
                            { label: __('Other', 'seo-wordpress'), value: 'OTHER' }
                        ],
                        onChange: function (value) { updateMeta('_aiseo_job_type', value); }
                    }),
                    el(TextControl, {
                        label: __('Application closes', 'seo-wordpress'),
                        type: 'datetime-local',
                        value: jobThrough,
                        onChange: function (value) { updateMeta('_aiseo_job_through', value); }
                    })
                ) : null,

                // Dynamic FAQ Repeater
                el('div', { className: 'aiseo-sidebar-faq' },
                    el('h4', { className: 'aiseo-sidebar-subheading' }, __('FAQ Schema', 'seo-wordpress')),
                    faqItems.map(function (item, idx) {
                        return el('div', { key: 'sfaq-' + idx, className: 'aiseo-faq-row' },
                            el('div', { className: 'aiseo-faq-row-head' },
                                el('span', null, __('Question', 'seo-wordpress') + ' ' + (idx + 1)),
                                el(Button, {
                                    variant: 'link',
                                    isDestructive: true,
                                    onClick: function () { removeFaqItem(idx); }
                                }, __('Remove', 'seo-wordpress'))
                            ),
                            el(TextControl, {
                                label: __('Question', 'seo-wordpress'),
                                hideLabelFromVision: true,
                                placeholder: __('Question', 'seo-wordpress'),
                                value: (item && item.question) || '',
                                onChange: function (val) { updateFaqItem(idx, 'question', val); }
                            }),
                            el(TextareaControl, {
                                label: __('Answer', 'seo-wordpress'),
                                hideLabelFromVision: true,
                                placeholder: __('Answer', 'seo-wordpress'),
                                rows: 2,
                                value: (item && item.answer) || '',
                                onChange: function (val) { updateFaqItem(idx, 'answer', val); }
                            })
                        );
                    }),
                    el(Button, { variant: 'secondary', onClick: addFaqItem }, __('+ Add Question', 'seo-wordpress'))
                ),

                // Collapsible JSON-LD preview
                el('div', { className: 'aiseo-sidebar-json-wrap' },
                    el(Button, {
                        variant: 'secondary',
                        onClick: function () { setSchemaPreviewOpen(!schemaPreviewOpen); }
                    }, schemaPreviewOpen ? __('Hide JSON-LD preview', 'seo-wordpress') : __('Preview JSON-LD', 'seo-wordpress')),
                    schemaPreviewOpen ? el(Fragment, null,
                        el('pre', { className: 'aiseo-schema-json-preview' }, buildJsonLdPreview()),
                        isSafeUrl(richResultsUrl) ? el('p', null,
                            el('a', {
                                href: richResultsUrl,
                                target: '_blank',
                                rel: 'noopener noreferrer',
                                className: 'components-button is-secondary'
                            }, __('Test in Google Rich Results', 'seo-wordpress'))
                        ) : null
                    ) : null
                )
            );
        }

        function renderAdvancedTab() {
            return el('div', { className: 'aiseo-sidebar-tab-body' },
                el(TextControl, {
                    label: __('Canonical URL', 'seo-wordpress'),
                    type: 'url',
                    value: canonical,
                    placeholder: editorState.permalink || '',
                    onChange: function (value) { updateMeta('_aiseo_canonical_url', value); },
                    help: __('Leave empty to use the default permalink.', 'seo-wordpress')
                }),
                el(TextControl, {
                    label: __('Breadcrumb title', 'seo-wordpress'),
                    value: breadcrumbTitle,
                    onChange: function (value) { updateMeta('_aiseo_breadcrumb_title', value); }
                }),
                el(CheckboxControl, {
                    label: __('Noindex this post', 'seo-wordpress'),
                    checked: noindex,
                    onChange: function (checked) { updateMeta('_aiseo_noindex', checked ? '1' : '0'); }
                }),
                el(CheckboxControl, {
                    label: __('No follow', 'seo-wordpress'),
                    checked: nofollow,
                    onChange: function (checked) { updateMeta('_aiseo_nofollow', checked ? '1' : '0'); }
                }),
                el(CheckboxControl, {
                    label: __('No archive', 'seo-wordpress'),
                    checked: noarchive,
                    onChange: function (checked) { updateMeta('_aiseo_noarchive', checked ? '1' : '0'); }
                }),
                el(CheckboxControl, {
                    label: __('No snippet', 'seo-wordpress'),
                    checked: nosnippet,
                    onChange: function (checked) { updateMeta('_aiseo_nosnippet', checked ? '1' : '0'); }
                }),
                el(CheckboxControl, {
                    label: __('Do not index images', 'seo-wordpress'),
                    checked: noimageindex,
                    onChange: function (checked) { updateMeta('_aiseo_noimageindex', checked ? '1' : '0'); }
                }),
                el(TextControl, {
                    label: __('Max snippet (chars)', 'seo-wordpress'),
                    type: 'number',
                    value: maxSnippet,
                    placeholder: '-1',
                    onChange: function (value) { updateMeta('_aiseo_max_snippet', value); },
                    help: __('-1 = unlimited, 0 = none.', 'seo-wordpress')
                }),
                el(SelectControl, {
                    label: __('Max image preview', 'seo-wordpress'),
                    value: maxImagePreview,
                    options: [
                        { label: __('Default', 'seo-wordpress'), value: '' },
                        { label: __('None', 'seo-wordpress'), value: 'none' },
                        { label: __('Standard', 'seo-wordpress'), value: 'standard' },
                        { label: __('Large', 'seo-wordpress'), value: 'large' }
                    ],
                    onChange: function (value) { updateMeta('_aiseo_max_image_preview', value); }
                }),
                el(TextControl, {
                    label: __('Max video preview (sec)', 'seo-wordpress'),
                    type: 'number',
                    value: maxVideoPreview,
                    placeholder: '-1',
                    onChange: function (value) { updateMeta('_aiseo_max_video_preview', value); }
                }),
                el(ToggleControl, {
                    label: __('Cornerstone content', 'seo-wordpress'),
                    checked: cornerstone,
                    onChange: function (checked) { updateMeta('_aiseo_cornerstone', checked ? '1' : '0'); }
                }),
                el(ToggleControl, {
                    label: __('Exclude from XML sitemap', 'seo-wordpress'),
                    checked: excludeSitemap,
                    onChange: function (checked) { updateMeta('_aiseo_exclude_sitemap', checked ? '1' : '0'); }
                }),
                cfg.canRedirect ? el(Fragment, null,
                    el(SelectControl, {
                        label: __('Redirect type', 'seo-wordpress'),
                        value: redirectType,
                        options: [
                            { label: __('None', 'seo-wordpress'), value: '' },
                            { label: '301 (Permanent)', value: '301' },
                            { label: '302 (Temporary)', value: '302' },
                            { label: '307 (Temporary)', value: '307' },
                            { label: '308 (Permanent)', value: '308' },
                            { label: '410 (Deleted)', value: '410' }
                        ],
                        onChange: function (value) { updateMeta('_aiseo_redirect_type', value); }
                    }),
                    redirectType !== '410' ? el(TextControl, {
                        label: __('Redirect target URL', 'seo-wordpress'),
                        type: 'url',
                        value: redirectTo,
                        placeholder: '/new-page',
                        onChange: function (value) { updateMeta('_aiseo_redirect_to', value); }
                    }) : null
                ) : null
            );
        }

        var tabs = [
            { name: 'general', title: __('General', 'seo-wordpress') },
            { name: 'readability', title: __('Readability', 'seo-wordpress') },
            { name: 'social', title: __('Social', 'seo-wordpress') },
            { name: 'schema', title: __('Schema', 'seo-wordpress') },
            { name: 'advanced', title: __('Advanced', 'seo-wordpress') }
        ];

        var pillIcon = el(ScorePillIcon, { score: analysis.score, grade: analysis.grade });

        return el(
            Fragment,
            null,
            PluginSidebarMoreMenuItem ? el(
                PluginSidebarMoreMenuItem,
                { target: 'aiseo-unified-sidebar', icon: pillIcon },
                __('Praison AI SEO', 'seo-wordpress')
            ) : null,
            el(
                PluginSidebar,
                {
                    name: 'aiseo-unified-sidebar',
                    title: __('Praison AI SEO', 'seo-wordpress'),
                    icon: pillIcon
                },
                el(TabPanel, {
                    className: 'aiseo-sidebar-tabs',
                    activeClass: 'is-active',
                    tabs: tabs
                }, function (tab) {
                    if (tab.name === 'readability') {
                        return renderReadabilityTab();
                    }
                    if (tab.name === 'social') {
                        return renderSocialTab();
                    }
                    if (tab.name === 'schema') {
                        return renderSchemaTab();
                    }
                    if (tab.name === 'advanced') {
                        return renderAdvancedTab();
                    }
                    return renderGeneralTab();
                })
            )
        );
    }

    registerPlugin('aiseo-seo-fields', {
        render: UnifiedSEOSidebar
    });
})(window.wp);

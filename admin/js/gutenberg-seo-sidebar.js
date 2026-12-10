/**
 * Block editor SEO panel for title, description, keyword and noindex.
 *
 * @package AISEO
 */
(function (wp) {
    'use strict';

    if (!wp || !wp.plugins || !wp.element || !wp.components || !wp.data || !wp.i18n) {
        return;
    }

    var registerPlugin = wp.plugins.registerPlugin;
    var PluginDocumentSettingPanel = (wp.editor && wp.editor.PluginDocumentSettingPanel) ||
        (wp.editPost && wp.editPost.PluginDocumentSettingPanel);
    var el = wp.element.createElement;
    var TextControl = wp.components.TextControl;
    var TextareaControl = wp.components.TextareaControl;
    var CheckboxControl = wp.components.CheckboxControl;
    var SelectControl = wp.components.SelectControl;
    var Button = wp.components.Button;
    var useSelect = wp.data.useSelect;
    var useDispatch = wp.data.useDispatch;
    var useState = wp.element.useState;
    var useEffect = wp.element.useEffect;
    var Fragment = wp.element.Fragment;
    var __ = wp.i18n.__;
    var sprintf = wp.i18n.sprintf;
    var _n = wp.i18n._n;
    var apiFetch = wp.apiFetch;
    var MediaUpload = (wp.blockEditor && wp.blockEditor.MediaUpload) || (wp.editor && wp.editor.MediaUpload);

    function flagOn(value) {
        return value === true || value === 1 || value === '1';
    }

    function formatSearchTitle(postTitle) {
        var settings = window.aiseoSidebar || {};
        var siteName = typeof settings.siteName === 'string' ? settings.siteName.replace(/\s+/g, ' ').trim() : '';
        var separator = typeof settings.separator === 'string' ? settings.separator.trim() : '';
        var tagline = typeof settings.tagline === 'string' ? settings.tagline.replace(/\s+/g, ' ').trim() : '';
        var template = typeof settings.titleTemplate === 'string' ? settings.titleTemplate : '';
        var pattern = typeof settings.titlePattern === 'string' ? settings.titlePattern : '';
        postTitle = String(postTitle || '').replace(/\s+/g, ' ').trim();
        if (pattern.indexOf('%%AISEO_TITLE%%') !== -1) {
            return pattern.split('%%AISEO_TITLE%%').join(postTitle);
        }
        if (template.indexOf('%') !== -1) {
            return applyTitleTemplate(template, postTitle, siteName, separator, tagline);
        }
        if (!postTitle) {
            return siteName;
        }
        if (!separator || !siteName) {
            return postTitle;
        }
        return (postTitle + ' ' + separator + ' ' + siteName).replace(/\s+/g, ' ').trim();
    }

    function applyTitleTemplate(template, postTitle, siteName, separator, tagline) {
        var title = String(template)
            .replace(/%title%/g, postTitle)
            .replace(/%sitename%/g, siteName)
            .replace(/%tagline%/g, tagline)
            .replace(/%sep%/g, separator)
            .replace(/%page%/g, '');
        title = title.replace(/\s+/g, ' ').trim();
        if (separator) {
            var escaped = separator.replace(/[.*+?^${}()|[\]\\]/g, '\\$&');
            title = title.replace(new RegExp('\\s*' + escaped + '(?:\\s*' + escaped + ')+\\s*', 'g'), ' ' + separator + ' ');
            title = title.replace(new RegExp('^(?:\\s*' + escaped + '\\s*)+|(?:\\s*' + escaped + '\\s*)+$', 'g'), '');
        }
        return title.replace(/\s+/g, ' ').trim();
    }

    if (!PluginDocumentSettingPanel) {
        return;
    }

    function htmlToPlainText(html) {
        if (!html) {
            return '';
        }
        if (window.DOMParser) {
            var doc = new DOMParser().parseFromString(String(html), 'text/html');
            return ((doc.body && doc.body.textContent) || '').replace(/\s+/g, ' ').trim();
        }
        return String(html).replace(/<[^>]+>/g, ' ').replace(/\s+/g, ' ').trim();
    }

    function truncatePreview(text) {
        text = String(text || '').replace(/\s+/g, ' ').trim();
        if (text.length <= 160) {
            return text;
        }
        var cut = text.slice(0, 160);
        var space = cut.lastIndexOf(' ');
        if (space !== -1) {
            cut = cut.slice(0, space);
        }
        return cut + '...';
    }

    function applyDescriptionPattern(pattern, postTitle, excerpt, content) {
        postTitle = String(postTitle || '').replace(/\s+/g, ' ').trim();
        excerpt = String(excerpt || '').replace(/\s+/g, ' ').trim();
        content = String(content || '').replace(/\s+/g, ' ').trim();
        var filled = String(pattern)
            .split('%%AISEO_TITLE%%').join(postTitle)
            .split('%%AISEO_EXCERPT%%').join(truncatePreview(excerpt || content))
            .split('%%AISEO_CONTENT%%').join(truncatePreview(content));
        return truncatePreview(filled);
    }

    function mergePlainText(plain, builder) {
        plain = String(plain || '').replace(/\s+/g, ' ').trim();
        builder = String(builder || '').replace(/\s+/g, ' ').trim();
        if (!builder) {
            return plain;
        }
        if (!plain || builder.indexOf(plain) !== -1) {
            return builder;
        }
        if (plain.indexOf(builder) !== -1) {
            return plain;
        }
        return (plain + ' ' + builder).trim();
    }

    function firstParagraphText(html, builderIntro) {
        var source = String(html || '');
        var pattern = /<p\b[^>]*>([\s\S]*?)<\/p>/gi;
        var found = pattern.exec(source);
        var intro = '';
        var usedParagraph = false;
        while (found) {
            intro = htmlToPlainText(found[1]);
            if (intro) {
                usedParagraph = true;
                break;
            }
            found = pattern.exec(source);
        }
        if (!intro) {
            intro = htmlToPlainText(source);
        }
        if (intro) {
            if (!usedParagraph) {
                intro = intro.split(/\s+/).slice(0, 150).join(' ');
            }
            return intro;
        }
        return String(builderIntro || '').replace(/\s+/g, ' ').trim();
    }

    function fleschEase(html) {
        var text = htmlToPlainText(html);
        if (!text) {
            return null;
        }
        var sentences = text.split(/[.!?]+/).filter(function (part) {
            return part.trim().length > 0;
        }).length;
        var words = text.split(/\s+/).filter(Boolean).length;
        if (!sentences || !words) {
            return null;
        }
        var syllables = 0;
        text.toLowerCase().split(/\s+/).forEach(function (word) {
            var clean = word.replace(/[^a-z]/g, '');
            if (!clean) {
                return;
            }
            var groups = clean.match(/[aeiouy]+/g);
            syllables += groups ? groups.length : 1;
        });
        var score = 206.835 - 1.015 * (words / sentences) - 84.6 * (syllables / words);
        if (score < 0) {
            score = 0;
        }
        if (score > 100) {
            score = 100;
        }
        return Math.round(score * 10) / 10;
    }

    function SEOFieldsPanel() {
        var editorState = useSelect(function (select) {
            var editor = select('core/editor');
            return {
                meta: editor.getEditedPostAttribute('meta') || {},
                content: editor.getEditedPostContent() || '',
                postId: editor.getCurrentPostId(),
                postTitle: editor.getEditedPostAttribute('title') || '',
                excerpt: editor.getEditedPostAttribute('excerpt') || '',
                postPassword: editor.getEditedPostAttribute('password') || '',
                permalink: (editor.getPermalink && editor.getPermalink()) || ''
            };
        }, []);
        var meta = editorState.meta;
        var editPost = useDispatch('core/editor').editPost;
        var related = useState([]);
        var relatedList = related[0];
        var setRelated = related[1];
        var translationState = useState([]);
        var translations = translationState[0];
        var setTranslations = translationState[1];
        var syncPair = useState({ busy: false, message: '' });
        var syncState = syncPair[0];
        var setSyncState = syncPair[1];
        var suggestPair = useState({ busy: false, message: '' });
        var suggestState = suggestPair[0];
        var setSuggestState = suggestPair[1];
        useEffect(function () {
            if (!editorState.postId || !apiFetch) {
                return;
            }
            apiFetch({ path: '/aiseo/v1/internal-linking/suggestions/' + editorState.postId + '?limit=3' }).then(function (response) {
                var items = response && response.data && response.data.suggestions ? response.data.suggestions : [];
                setRelated(items.slice(0, 3));
            }).catch(function () {
                setRelated([]);
            });
            apiFetch({ path: '/aiseo/v1/multilingual/translations/' + editorState.postId }).then(function (response) {
                var items = response && response.translations ? response.translations : [];
                setTranslations(items.filter(function (item) {
                    return item && parseInt(item.post_id, 10) && parseInt(item.post_id, 10) !== parseInt(editorState.postId, 10);
                }));
            }).catch(function () {
                setTranslations([]);
            });
        }, [editorState.postId]);

        function copyToTranslations() {
            if (!editorState.postId || !apiFetch || syncState.busy) {
                return;
            }
            setSyncState({ busy: true, message: '' });
            apiFetch({
                path: '/aiseo/v1/multilingual/sync/' + editorState.postId,
                method: 'POST',
                data: { overwrite: false }
            }).then(function (response) {
                var count = response && response.data && response.data.synced_languages ? response.data.synced_languages : 0;
                var message = count
                    ? sprintf(_n('Copied SEO fields to %d translation. Existing values were kept.', 'Copied SEO fields to %d translations. Existing values were kept.', count, 'seo-wordpress'), count)
                    : __('No translations were updated.', 'seo-wordpress');
                setSyncState({ busy: false, message: message });
            }).catch(function () {
                setSyncState({ busy: false, message: __('Could not copy SEO fields.', 'seo-wordpress') });
            });
        }

        function updateMeta(key, value) {
            var next = {};
            next[key] = value;
            editPost({ meta: Object.assign({}, meta, next) });
        }

        function suggestSeoFields() {
            if (!editorState.postId || suggestState.busy) {
                return;
            }
            setSuggestState({ busy: true, message: '' });
            var run = wp.abilities && typeof wp.abilities.runAbility === 'function' ? wp.abilities.runAbility : null;
            if (!run && !apiFetch) {
                setSuggestState({ busy: false, message: __('Could not suggest SEO fields.', 'seo-wordpress') });
                return;
            }
            var needTitle = title.trim() === '' && (!easyMode || !postHasTitle);
            var needDescription = description.trim() === '' && (!easyMode || !postHasText);
            var fields = [];
            if (needTitle) {
                fields.push('title');
            }
            if (needDescription) {
                fields.push('description');
            }
            if (!fields.length) {
                setSuggestState({ busy: false, message: '' });
                return;
            }
            var request = run
                ? Promise.resolve(run('aiseo/generate-post-seo', {
                    post_id: editorState.postId,
                    fields: fields
                }))
                : apiFetch({
                    path: '/aiseo/v1/generate/post/' + editorState.postId,
                    method: 'POST',
                    data: { meta_types: fields }
                }).then(function (response) {
                    var generated = response && response.generated ? response.generated : {};
                    return {
                        title: generated.title || '',
                        description: generated.description || ''
                    };
                });
            request.then(function (result) {
                var next = Object.assign({}, meta);
                var wrote = false;
                if (needTitle && result && typeof result.title === 'string' && result.title !== '') {
                    next._aiseo_meta_title = result.title;
                    wrote = true;
                }
                if (needDescription && result && typeof result.description === 'string' && result.description !== '') {
                    next._aiseo_meta_description = result.description;
                    wrote = true;
                }
                if (!wrote) {
                    throw new Error('empty');
                }
                editPost({ meta: next });
                setSuggestState({
                    busy: false,
                    message: easyMode ? __('Update the post to keep this.', 'seo-wordpress') : __('Suggested title and description. Review them, then save.', 'seo-wordpress')
                });
            }).catch(function () {
                setSuggestState({
                    busy: false,
                    message: __('Could not suggest SEO fields.', 'seo-wordpress')
                });
            });
        }

        var title = typeof meta._aiseo_meta_title === 'string' ? meta._aiseo_meta_title : '';
        var postTitle = editorState.postTitle || '';
        var snippetTitle = String(title).trim() ? title : formatSearchTitle(postTitle);
        var description = typeof meta._aiseo_meta_description === 'string' ? meta._aiseo_meta_description : '';
        var keyword = typeof meta._aiseo_focus_keyword === 'string' ? meta._aiseo_focus_keyword : '';
        var extra = typeof meta._aiseo_additional_keywords === 'string' ? meta._aiseo_additional_keywords : '';
        var noindex = flagOn(meta._aiseo_noindex);
        var excludeSitemap = flagOn(meta._aiseo_exclude_sitemap);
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
        var imageUrl = useSelect(function (select) {
            if (!ogImage || !select('core') || !select('core').getMedia) {
                return '';
            }
            var media = select('core').getMedia(ogImage);
            return media && media.source_url ? media.source_url : '';
        }, [ogImage]);

        var snippetUrl = canonical || editorState.permalink || '';
        snippetUrl = String(snippetUrl).replace(/^https?:\/\//, '').split('?')[0];
        var plain = htmlToPlainText(editorState.content);
        var builderText = (window.aiseoSidebar && typeof aiseoSidebar.builderText === 'string') ? aiseoSidebar.builderText : '';
        var readable = mergePlainText(plain, builderText);
        var flesch = fleschEase(readable);
        var excerptText = htmlToPlainText(editorState.excerpt || '');
        var previewDescription = String(description || '').replace(/\s+/g, ' ').trim();
        if (!previewDescription) {
            var descriptionPattern = (window.aiseoSidebar && typeof aiseoSidebar.descriptionPattern === 'string') ? aiseoSidebar.descriptionPattern : '';
            if (descriptionPattern) {
                previewDescription = applyDescriptionPattern(descriptionPattern, postTitle, excerptText, readable);
            } else {
                var fallbackText = excerptText || readable;
                previewDescription = truncatePreview(fallbackText);
            }
        }
        var haystack = ((String(title).trim() ? title : postTitle) + ' ' + readable).toLowerCase();
        var extraPhrases = extra.split(/[\n,]+/).map(function (item) {
            return item.trim();
        }).filter(Boolean).slice(0, 4);
        var checks = [];
        var titleLen = snippetTitle.length;
        checks.push({
            status: (titleLen >= 50 && titleLen <= 60) ? 'good' : 'warning',
            message: __('SEO title length is', 'seo-wordpress') + ' ' + titleLen + ' ' + __('characters. Aim for 50 to 60.', 'seo-wordpress')
        });
        var descLen = previewDescription.length;
        checks.push({
            status: (descLen >= 120 && descLen <= 160) ? 'good' : 'warning',
            message: __('Meta description length is', 'seo-wordpress') + ' ' + descLen + ' ' + __('characters. Aim for 120 to 160.', 'seo-wordpress')
        });
        if (keyword) {
            var hasKeyword = haystack.indexOf(keyword.toLowerCase()) !== -1;
            checks.push({
                status: hasKeyword ? 'good' : 'poor',
                message: hasKeyword
                    ? __('The focus keyword appears in the title or content.', 'seo-wordpress')
                    : __('The focus keyword does not appear in the title or content.', 'seo-wordpress')
            });
            var builderIntro = (window.aiseoSidebar && typeof aiseoSidebar.builderIntro === 'string') ? aiseoSidebar.builderIntro : '';
            var intro = firstParagraphText(editorState.content, builderIntro).toLowerCase();
            var inIntro = intro.indexOf(keyword.toLowerCase()) !== -1;
            checks.push({
                status: inIntro ? 'good' : 'warning',
                message: inIntro
                    ? __('The focus keyword is in the first paragraph.', 'seo-wordpress')
                    : __('The focus keyword is not in the first paragraph.', 'seo-wordpress')
            });
        }
        extraPhrases.forEach(function (phrase) {
            if (keyword && phrase.toLowerCase() === keyword.toLowerCase()) {
                return;
            }
            var found = haystack.indexOf(phrase.toLowerCase()) !== -1;
            checks.push({
                status: found ? 'good' : 'warning',
                message: found
                    ? __('Extra keyword appears in the content:', 'seo-wordpress') + ' ' + phrase
                    : __('Extra keyword is missing from the content:', 'seo-wordpress') + ' ' + phrase
            });
        });
        if (flesch !== null) {
            checks.push({
                status: flesch >= 50 ? 'good' : 'warning',
                message: __('Flesch Reading Ease:', 'seo-wordpress') + ' ' + flesch + '. ' + __('60–80 is comfortable to read. This is not a search ranking.', 'seo-wordpress')
            });
        }
        if (noindex) {
            checks.push({
                status: 'warning',
                message: __('This post is set to noindex.', 'seo-wordpress')
            });
        }

        function checkItem(item, index) {
            return el('li', { key: 'check-' + index, className: 'aiseo-check-' + item.status }, item.message);
        }

        function meterTone(len, min, max, hard) {
            if (!len) return '';
            if (len >= min && len <= max) return 'is-good';
            if (len > hard) return 'is-poor';
            return 'is-warn';
        }

        var easyMode = !!(window.aiseoSidebar && aiseoSidebar.easyMode);
        var aiReady = !window.aiseoSidebar || aiseoSidebar.aiReady !== false;
        var postHasTitle = String(editorState.postTitle || '').trim() !== '';
        var postHasText = readable.trim() !== '';
        var titleCovered = title.trim() !== '' || postHasTitle;
        var descriptionCovered = description.trim() !== '' || postHasText;
        var hiddenFromSearch = meta._aiseo_noindex === '1' || meta._aiseo_noindex === 1 || meta._aiseo_noindex === true || String(editorState.postPassword || '').trim() !== '';
        var showSuggest = easyMode && aiReady && !hiddenFromSearch && (!titleCovered || !descriptionCovered);
        var easyMessage = '';
        if (easyMode) {
            if (hiddenFromSearch) {
                easyMessage = __('This post is hidden from search.', 'seo-wordpress');
            } else if (title.trim() !== '' && description.trim() !== '') {
                easyMessage = __('The title and description are filled in.', 'seo-wordpress');
            } else if (postHasTitle && postHasText) {
                easyMessage = __('Search uses this post’s title and text.', 'seo-wordpress');
            } else if (!postHasTitle && !postHasText) {
                easyMessage = __('Add a title and some text to the post.', 'seo-wordpress');
            } else if (!postHasTitle) {
                easyMessage = __('Add a title to the post.', 'seo-wordpress');
            } else {
                easyMessage = __('Add some text to the post.', 'seo-wordpress');
            }
        }

        function renderMeter(len, min, max, hard) {
            var pct = Math.min(100, Math.round((len / hard) * 100));
            var tone = meterTone(len, min, max, hard);
            return el('div', { className: 'aiseo-meter-track aiseo-sidebar-meter', 'aria-hidden': 'true' },
                el('div', { className: 'aiseo-meter-fill ' + tone, style: { width: pct + '%' } })
            );
        }

        return el(
            Fragment,
            null,
            el(
                PluginDocumentSettingPanel,
                {
                    name: 'aiseo-seo-fields',
                    title: __('AISEO', 'seo-wordpress'),
                    icon: 'search'
                },
                easyMode ? null : el('div', { className: 'aiseo-preview-content aiseo-gutenberg-snippet' },
                    el('div', { className: 'aiseo-snippet-url' }, snippetUrl),
                    el('div', { className: 'aiseo-snippet-title' }, snippetTitle || __('Untitled', 'seo-wordpress')),
                    el('div', { className: 'aiseo-snippet-description' }, previewDescription || __('Add a meta description to preview your search snippet.', 'seo-wordpress'))
                ),
                easyMode ? null : el(TextControl, {
                    id: 'aiseo_meta_title',
                    label: easyMode ? __('Title', 'seo-wordpress') : __('SEO title', 'seo-wordpress'),
                    value: title,
                    onChange: function (value) {
                        updateMeta('_aiseo_meta_title', value);
                    },
                    help: easyMode ? '' : snippetTitle.length + ' / 60 ' + __('(recommended 50–60)', 'seo-wordpress')
                }),
                easyMode ? null : renderMeter(snippetTitle.length, 50, 60, 65),
                easyMode ? null : el(TextareaControl, {
                    label: easyMode ? __('Description', 'seo-wordpress') : __('Meta description', 'seo-wordpress'),
                    value: description,
                    onChange: function (value) {
                        updateMeta('_aiseo_meta_description', value);
                    },
                    help: easyMode ? '' : previewDescription.length + ' / 160 ' + __('(recommended 120–160)', 'seo-wordpress')
                }),
                easyMode ? null : renderMeter(previewDescription.length, 120, 160, 170),
                (showSuggest || !easyMode) ? el(Button, {
                    variant: easyMode ? 'primary' : 'secondary',
                    disabled: suggestState.busy || !editorState.postId,
                    onClick: suggestSeoFields
                }, suggestState.busy ? __('Suggesting…', 'seo-wordpress') : (easyMode ? (!titleCovered && !descriptionCovered ? __('Suggest title and description', 'seo-wordpress') : (!titleCovered ? __('Suggest a title', 'seo-wordpress') : __('Suggest a description', 'seo-wordpress'))) : __('Suggest title and description', 'seo-wordpress'))) : (suggestState.message ? null : el('p', { className: 'description' }, easyMessage)),
                suggestState.message ? el('p', { className: 'description' }, suggestState.message) : null,
                easyMode ? null : el(TextControl, {
                    label: __('Focus keyword', 'seo-wordpress'),
                    value: keyword,
                    onChange: function (value) {
                        updateMeta('_aiseo_focus_keyword', value);
                    }
                }),
                easyMode ? null : el(TextareaControl, {
                    label: __('Secondary keywords', 'seo-wordpress'),
                    value: extra,
                    onChange: function (value) {
                        updateMeta('_aiseo_additional_keywords', value);
                    },
                    help: __('Up to four more phrases, separated by commas.', 'seo-wordpress')
                }),
                easyMode ? null : el('ul', { className: 'aiseo-gutenberg-checks' }, checks.map(checkItem)),
                easyMode ? null : el(CheckboxControl, {
                    label: __('Noindex this post', 'seo-wordpress'),
                    checked: noindex,
                    onChange: function (checked) {
                        updateMeta('_aiseo_noindex', checked ? '1' : '0');
                    }
                }),
                easyMode ? null : el(CheckboxControl, {
                    label: __('Exclude from the XML sitemap', 'seo-wordpress'),
                    checked: excludeSitemap,
                    onChange: function (checked) {
                        updateMeta('_aiseo_exclude_sitemap', checked ? '1' : '0');
                    }
                }),
                !easyMode && translations.length ? el('div', { className: 'aiseo-translation-copy' },
                    el(Button, {
                        variant: 'secondary',
                        disabled: syncState.busy,
                        onClick: copyToTranslations
                    }, syncState.busy ? __('Copying…', 'seo-wordpress') : __('Copy SEO fields to translations', 'seo-wordpress')),
                    el('p', { className: 'description' }, sprintf(
                        _n(
                            'Copies the saved SEO fields onto %d translation. Save this post first. Existing values are kept.',
                            'Copies the saved SEO fields onto %d translations. Save this post first. Existing values are kept.',
                            translations.length,
                            'seo-wordpress'
                        ),
                        translations.length
                    )),
                    syncState.message ? el('p', { className: 'aiseo-muted' }, syncState.message) : null
                ) : null,
                !easyMode && relatedList.length ? el('div', { className: 'aiseo-related-links' },
                    el('p', { className: 'aiseo-muted' }, __('Related posts to link', 'seo-wordpress')),
                    relatedList.map(function (item) {
                        return el('p', { key: String(item.post_id) },
                            el('a', { href: item.post_url, target: '_blank', rel: 'noopener noreferrer' }, item.post_title || '')
                        );
                    })
                ) : null
            ),
            easyMode ? null : el(
                PluginDocumentSettingPanel,
                {
                    name: 'aiseo-social',
                    title: __('AISEO Social', 'seo-wordpress'),
                    icon: 'share'
                },
                el(TextControl, {
                    label: __('Social title', 'seo-wordpress'),
                    value: ogTitle,
                    onChange: function (value) {
                        updateMeta('_aiseo_og_title', value);
                    },
                    help: __('Leave blank to use the SEO title.', 'seo-wordpress')
                }),
                el(TextareaControl, {
                    label: __('Social description', 'seo-wordpress'),
                    value: ogDescription,
                    onChange: function (value) {
                        updateMeta('_aiseo_og_description', value);
                    },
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
                    onChange: function (value) {
                        updateMeta('_aiseo_twitter_card_type', value);
                    }
                }),
                imageUrl ? el('img', { src: imageUrl, alt: '', className: 'aiseo-og-preview-img' }) : null,
                MediaUpload ? el(MediaUpload, {
                    onSelect: function (media) {
                        updateMeta('_aiseo_og_image', media && media.id ? media.id : 0);
                    },
                    allowedTypes: ['image'],
                    value: ogImage,
                    render: function (obj) {
                        return el(Button, { isSecondary: true, onClick: obj.open }, ogImage ? __('Change image', 'seo-wordpress') : __('Select social image', 'seo-wordpress'));
                    }
                }) : null,
                ogImage ? el(Button, {
                    isLink: true,
                    isDestructive: true,
                    onClick: function () {
                        updateMeta('_aiseo_og_image', 0);
                    }
                }, __('Remove image', 'seo-wordpress')) : null
            ),
            easyMode ? null : el(
                PluginDocumentSettingPanel,
                {
                    name: 'aiseo-schema',
                    title: __('AISEO Schema', 'seo-wordpress'),
                    icon: 'media-code'
                },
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
                    onChange: function (value) {
                        updateMeta('_aiseo_schema_type', value);
                    },
                    help: __('Product needs WooCommerce. Event and Job posting use the fields below.', 'seo-wordpress')
                }),
                el(TextControl, {
                    label: __('Event start', 'seo-wordpress'),
                    type: 'datetime-local',
                    value: eventStart,
                    onChange: function (value) {
                        updateMeta('_aiseo_event_start', value);
                    }
                }),
                el(TextControl, {
                    label: __('Event location', 'seo-wordpress'),
                    value: eventLocation,
                    onChange: function (value) {
                        updateMeta('_aiseo_event_location', value);
                    }
                }),
                el(TextControl, {
                    label: __('Job location', 'seo-wordpress'),
                    value: jobLocation,
                    onChange: function (value) {
                        updateMeta('_aiseo_job_location', value);
                    }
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
                    onChange: function (value) {
                        updateMeta('_aiseo_job_type', value);
                    }
                }),
                el(TextControl, {
                    label: __('Application closes', 'seo-wordpress'),
                    type: 'datetime-local',
                    value: jobThrough,
                    onChange: function (value) {
                        updateMeta('_aiseo_job_through', value);
                    }
                })
            ),
            easyMode ? null : el(
                PluginDocumentSettingPanel,
                {
                    name: 'aiseo-advanced',
                    title: __('AISEO Advanced', 'seo-wordpress'),
                    icon: 'admin-generic'
                },
                el(TextControl, {
                    label: __('Canonical URL', 'seo-wordpress'),
                    type: 'url',
                    value: canonical,
                    onChange: function (value) {
                        updateMeta('_aiseo_canonical_url', value);
                    },
                    help: __('Leave empty to use the default permalink.', 'seo-wordpress')
                }),
                el(TextControl, {
                    label: __('Breadcrumb title', 'seo-wordpress'),
                    value: breadcrumbTitle,
                    onChange: function (value) {
                        updateMeta('_aiseo_breadcrumb_title', value);
                    }
                }),
                el(CheckboxControl, {
                    label: __('No follow', 'seo-wordpress'),
                    checked: flagOn(meta._aiseo_nofollow),
                    onChange: function (checked) {
                        updateMeta('_aiseo_nofollow', checked ? '1' : '0');
                    }
                }),
                el(CheckboxControl, {
                    label: __('No archive', 'seo-wordpress'),
                    checked: flagOn(meta._aiseo_noarchive),
                    onChange: function (checked) {
                        updateMeta('_aiseo_noarchive', checked ? '1' : '0');
                    }
                }),
                el(CheckboxControl, {
                    label: __('No snippet', 'seo-wordpress'),
                    checked: flagOn(meta._aiseo_nosnippet),
                    onChange: function (checked) {
                        updateMeta('_aiseo_nosnippet', checked ? '1' : '0');
                    }
                }),
                el(CheckboxControl, {
                    label: __('Cornerstone content', 'seo-wordpress'),
                    checked: flagOn(meta._aiseo_cornerstone),
                    onChange: function (checked) {
                        updateMeta('_aiseo_cornerstone', checked ? '1' : '0');
                    }
                }),
                window.aiseoSidebar && aiseoSidebar.canRedirect ? el(TextControl, {
                    label: __('Redirect this URL', 'seo-wordpress'),
                    type: 'url',
                    value: redirectTo,
                    onChange: function (value) {
                        updateMeta('_aiseo_redirect_to', value);
                    }
                }) : null,
                window.aiseoSidebar && aiseoSidebar.canRedirect ? el(SelectControl, {
                    label: __('Redirect type', 'seo-wordpress'),
                    value: redirectType,
                    options: [
                        { label: __('None', 'seo-wordpress'), value: '' },
                        { label: '301', value: '301' },
                        { label: '302', value: '302' },
                        { label: '307', value: '307' },
                        { label: '308', value: '308' },
                        { label: '410', value: '410' }
                    ],
                    onChange: function (value) {
                        updateMeta('_aiseo_redirect_type', value);
                    }
                }) : null
            )
        );
    }

    registerPlugin('aiseo-seo-fields', {
        render: SEOFieldsPanel,
        icon: 'search'
    });

    if (window.location.hash === '#aiseo_meta_title' && wp.domReady) {
        wp.domReady(function () {
            var tries = 0;
            var timer = window.setInterval(function () {
                tries += 1;
                var editPost = wp.data && wp.data.dispatch ? wp.data.dispatch('core/edit-post') : null;
                if (!editPost || !editPost.openGeneralSidebar) {
                    if (tries > 20) {
                        window.clearInterval(timer);
                    }
                    return;
                }
                window.clearInterval(timer);
                editPost.openGeneralSidebar('edit-post/document');
                var select = wp.data.select ? wp.data.select('core/edit-post') : null;
                var panel = 'aiseo-seo-fields/aiseo-seo-fields';
                if (select && select.isEditorPanelOpened && editPost.toggleEditorPanelOpened && !select.isEditorPanelOpened(panel)) {
                    editPost.toggleEditorPanelOpened(panel);
                }
                window.setTimeout(function () {
                    var field = document.getElementById('aiseo_meta_title');
                    if (field && field.focus) {
                        field.focus();
                    }
                }, 300);
            }, 150);
        });
    }
})(window.wp);

/**
 * AI Content tab.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    if (typeof aiseoAdmin === 'undefined') {
        return;
    }

    var i18n = window.aiseoAiContent && aiseoAiContent.i18n ? aiseoAiContent.i18n : {};

    function text(key, fallback) {
        return i18n[key] || fallback;
    }

    function isSafeUrl(url) {
        if (typeof window.aiseoIsSafeUrl === 'function') {
            return window.aiseoIsSafeUrl(url);
        }
        return typeof url === 'string' && /^(https?:\/\/|\/(?!\/))/i.test(url.trim());
    }

    function setBtn($btn, icon, label, disabled) {
        $btn.prop('disabled', Boolean(disabled));
        if (typeof window.aiseoSetButtonLabel === 'function') {
            window.aiseoSetButtonLabel($btn, icon, label);
        } else {
            $btn.text(label);
        }
    }

    function errorParagraph(message) {
        return $('<p class="aiseo-index-warn"></p>').text(String(message || ''));
    }

    function successNotice(editUrl) {
        var notice = $('<div class="notice notice-success is-dismissible"></div>');
        var p = $('<p></p>');
        p.append($('<strong></strong>').text(text('success', 'Success!')));
        p.append(document.createTextNode(' ' + text('postCreated', 'Post created!') + ' '));
        if (editUrl && isSafeUrl(editUrl)) {
            p.append(
                $('<a></a>')
                    .attr({ href: editUrl, target: '_blank', rel: 'noopener noreferrer' })
                    .text(text('editPost', 'Edit post'))
            );
        }
        return notice.append(p);
    }

    function errorNotice(message) {
        var notice = $('<div class="notice notice-error"></div>');
        var p = $('<p></p>');
        p.append($('<strong></strong>').text(text('error', 'Error:')));
        p.append(document.createTextNode(' ' + String(message || '')));
        return notice.append(p);
    }

    function itemText(item) {
        if (typeof item === 'string') {
            return item;
        }
        if (!item || typeof item !== 'object') {
            return String(item == null ? '' : item);
        }
        return item.text || item.title || item.heading || JSON.stringify(item);
    }

    /**
     * Append inline markdown tokens (code, links, strong, em) safely as DOM nodes.
     *
     * @param {HTMLElement|DocumentFragment} parent
     * @param {string} line
     */
    function appendInlineMarkdown(parent, line) {
        var remaining = String(line || '');
        var pattern = /(`[^`]+`|\[[^\]]+\]\([^)]+\)|\*\*[^*]+\*\*|__[^_]+__|\*[^*\n]+\*|_[^_\n]+_)/;

        while (remaining.length > 0) {
            var match = pattern.exec(remaining);
            if (!match) {
                parent.appendChild(document.createTextNode(remaining));
                break;
            }
            if (match.index > 0) {
                parent.appendChild(document.createTextNode(remaining.slice(0, match.index)));
            }
            var token = match[0];
            if (token.charAt(0) === '`') {
                var codeEl = document.createElement('code');
                codeEl.textContent = token.slice(1, -1);
                parent.appendChild(codeEl);
            } else if (token.charAt(0) === '[') {
                var linkParts = /^\[([^\]]+)\]\(([^)]+)\)$/.exec(token);
                if (linkParts && isSafeUrl(linkParts[2])) {
                    var a = document.createElement('a');
                    a.setAttribute('href', linkParts[2].trim());
                    a.setAttribute('target', '_blank');
                    a.setAttribute('rel', 'noopener noreferrer');
                    a.textContent = linkParts[1];
                    parent.appendChild(a);
                } else {
                    parent.appendChild(document.createTextNode(linkParts ? linkParts[1] : token));
                }
            } else if (token.slice(0, 2) === '**' || token.slice(0, 2) === '__') {
                var strong = document.createElement('strong');
                strong.textContent = token.slice(2, -2);
                parent.appendChild(strong);
            } else if (token.charAt(0) === '*' || token.charAt(0) === '_') {
                var em = document.createElement('em');
                em.textContent = token.slice(1, -1);
                parent.appendChild(em);
            } else {
                parent.appendChild(document.createTextNode(token));
            }
            remaining = remaining.slice(match.index + token.length);
        }
    }

    /**
     * Safely render Markdown text into a DocumentFragment using DOM nodes only.
     *
     * @param {string} raw
     * @return {DocumentFragment}
     */
    function renderMarkdownToNode(raw) {
        var frag = document.createDocumentFragment();
        if (!raw) {
            return frag;
        }
        var lines = String(raw).replace(/\r\n/g, '\n').split('\n');
        var listEl = null;
        var listTag = null;
        var paraLines = [];

        function flushPara() {
            if (!paraLines.length) {
                return;
            }
            var p = document.createElement('p');
            for (var j = 0; j < paraLines.length; j++) {
                if (j > 0) {
                    p.appendChild(document.createElement('br'));
                }
                appendInlineMarkdown(p, paraLines[j]);
            }
            frag.appendChild(p);
            paraLines = [];
        }

        function flushList() {
            if (listEl) {
                frag.appendChild(listEl);
                listEl = null;
                listTag = null;
            }
        }

        for (var i = 0; i < lines.length; i++) {
            var line = lines[i];
            var trimmed = line.trim();

            if (!trimmed) {
                flushPara();
                flushList();
                continue;
            }

            var headingMatch = /^(#{1,3})\s+(.+)$/.exec(trimmed);
            if (headingMatch) {
                flushPara();
                flushList();
                var level = headingMatch[1].length;
                var hTag = level === 1 ? 'h2' : (level === 2 ? 'h2' : 'h3');
                var h = document.createElement(hTag);
                appendInlineMarkdown(h, headingMatch[2]);
                frag.appendChild(h);
                continue;
            }

            var ulMatch = /^[-*+]\s+(.+)$/.exec(trimmed);
            if (ulMatch) {
                flushPara();
                if (listTag !== 'ul') {
                    flushList();
                    listTag = 'ul';
                    listEl = document.createElement('ul');
                }
                var ulItem = document.createElement('li');
                appendInlineMarkdown(ulItem, ulMatch[1]);
                listEl.appendChild(ulItem);
                continue;
            }

            var olMatch = /^\d+\.\s+(.+)$/.exec(trimmed);
            if (olMatch) {
                flushPara();
                if (listTag !== 'ol') {
                    flushList();
                    listTag = 'ol';
                    listEl = document.createElement('ol');
                }
                var olItem = document.createElement('li');
                appendInlineMarkdown(olItem, olMatch[1]);
                listEl.appendChild(olItem);
                continue;
            }

            flushList();
            paraLines.push(trimmed);
        }

        flushPara();
        flushList();
        return frag;
    }

    var ALLOWED_HTML_TAGS = {
        h2: 'h2',
        h3: 'h3',
        h4: 'h4',
        p: 'p',
        ul: 'ul',
        ol: 'ol',
        li: 'li',
        strong: 'strong',
        em: 'em',
        b: 'b',
        i: 'i',
        code: 'code',
        br: 'br',
        a: 'a'
    };

    var BLOCKED_HTML_SUBTREES = {
        script: true,
        style: true,
        iframe: true,
        object: true,
        embed: true,
        svg: true,
        template: true,
        noscript: true,
        form: true
    };

    /**
     * Strictly allowlisted DOMParser HTML renderer using pure DOM reconstruction (zero innerHTML).
     *
     * @param {string} html
     * @return {DocumentFragment}
     */
    function renderSafeHtmlToNode(html) {
        var frag = document.createDocumentFragment();
        if (!html) {
            return frag;
        }
        if (typeof DOMParser === 'undefined') {
            return renderMarkdownToNode(stripHtmlSafely(html));
        }
        var doc = new DOMParser().parseFromString(String(html), 'text/html');
        if (!doc || !doc.body) {
            return frag;
        }

        function cloneCleanNode(srcNode, targetParent) {
            if (!srcNode) {
                return;
            }
            if (srcNode.nodeType === 3) {
                targetParent.appendChild(document.createTextNode(srcNode.nodeValue || ''));
                return;
            }
            if (srcNode.nodeType !== 1) {
                return;
            }
            var tag = String(srcNode.tagName || '').toLowerCase();
            if (Object.prototype.hasOwnProperty.call(BLOCKED_HTML_SUBTREES, tag)) {
                return;
            }

            var mappedTag = Object.prototype.hasOwnProperty.call(ALLOWED_HTML_TAGS, tag)
                ? ALLOWED_HTML_TAGS[tag]
                : (tag === 'h1' ? 'h2' : ((tag === 'h5' || tag === 'h6') ? 'h4' : null));

            if (!mappedTag) {
                for (var c = 0; c < srcNode.childNodes.length; c++) {
                    cloneCleanNode(srcNode.childNodes[c], targetParent);
                }
                return;
            }

            if (mappedTag === 'a') {
                var rawHref = srcNode.getAttribute('href') || '';
                if (isSafeUrl(rawHref)) {
                    var aEl = document.createElement('a');
                    aEl.setAttribute('href', rawHref.trim());
                    aEl.setAttribute('target', '_blank');
                    aEl.setAttribute('rel', 'noopener noreferrer');
                    for (var k = 0; k < srcNode.childNodes.length; k++) {
                        cloneCleanNode(srcNode.childNodes[k], aEl);
                    }
                    targetParent.appendChild(aEl);
                } else {
                    for (var u = 0; u < srcNode.childNodes.length; u++) {
                        cloneCleanNode(srcNode.childNodes[u], targetParent);
                    }
                }
                return;
            }

            var cleanEl = document.createElement(mappedTag);
            if (mappedTag !== 'br') {
                for (var j = 0; j < srcNode.childNodes.length; j++) {
                    cloneCleanNode(srcNode.childNodes[j], cleanEl);
                }
            }
            targetParent.appendChild(cleanEl);
        }

        for (var i = 0; i < doc.body.childNodes.length; i++) {
            cloneCleanNode(doc.body.childNodes[i], frag);
        }
        return frag;
    }

    function renderContentToNode(raw) {
        if (typeof raw === 'string' && /<(h[1-6]|p|ul|ol|li|strong|em|a|br)\b/i.test(raw)) {
            return renderSafeHtmlToNode(raw);
        }
        return renderMarkdownToNode(raw);
    }

    /**
     * Safely parse plain text from an HTML string using DOMParser (never executed).
     *
     * @param {string} htmlStr
     * @return {string}
     */
    function stripHtmlSafely(htmlStr) {
        if (!htmlStr) {
            return '';
        }
        if (typeof DOMParser !== 'undefined') {
            var doc = new DOMParser().parseFromString(String(htmlStr), 'text/html');
            return (doc.body && doc.body.textContent) ? doc.body.textContent.trim() : '';
        }
        return String(htmlStr).replace(/<[^>]*>/g, ' ').trim();
    }

    function showResult($box, nodeOrJq, rawContent) {
        $box.removeAttr('hidden').show();
        if (typeof rawContent === 'string') {
            $box.data('aiseo-raw-content', rawContent);
        }
        var $content = $box.find('.aiseo-result-content').empty();
        if (nodeOrJq) {
            $content.append(nodeOrJq);
        }
    }

    $(function () {
        $('#aiseo-creator-post-type').on('change', function () {
            $('#aiseo-post-creator-results .aiseo-post-type-select').val($(this).val());
        });

        $('.aiseo-generate-post').on('click', function () {
            var $btn = $(this);
            var $form = $('#aiseo-create-post-form');
            var topic = ($form.find('[name="topic"]').val() || '').toString().trim();
            var keyword = $form.find('[name="keyword"]').val();
            var postType = $form.find('[name="post_type"]').val();
            var length = $form.find('[name="content_length"]').val();
            var $results = $('#aiseo-post-creator-results');

            if (!topic) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('enterTopic', 'Please enter a topic'), 'warning');
                }
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('generating', 'Generating Content...'), true);

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                timeout: 60000,
                data: {
                    action: 'aiseo_generate_content',
                    nonce: aiseoAdmin.nonce,
                    topic: topic,
                    keyword: keyword,
                    post_type: postType,
                    length: length
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var isObj = typeof response.data === 'object' && response.data !== null;
                        var raw = typeof response.data === 'string'
                            ? response.data
                            : (response.data.content || response.data.text || JSON.stringify(response.data));
                        $results.data('aiseo-generated-title', isObj && response.data.title ? String(response.data.title) : '');
                        $results.data('aiseo-generated-meta-title', isObj && response.data.meta_title ? String(response.data.meta_title) : '');
                        $results.data('aiseo-generated-meta-description', isObj && response.data.meta_description ? String(response.data.meta_description) : '');
                        if (postType) {
                            $results.find('.aiseo-post-type-select').val(postType);
                        }
                        showResult($results, renderContentToNode(raw), raw);
                    } else {
                        showResult($results, errorParagraph(text('error', 'Error:') + ' ' + String((response && response.data) || text('failedContent', 'Failed to generate content'))));
                    }
                },
                error: function (xhr, status) {
                    var message = text('connectionError', 'Connection error');
                    if (status === 'timeout') {
                        message = text('timeout60', 'Request timed out (60s). Please try again with shorter content.');
                    }
                    showResult($results, errorParagraph(text('error', 'Error:') + ' ' + message));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-edit', text('generatePost', 'Generate Post'), false);
                }
            });
        });

        $('.aiseo-create-post-from-generator').on('click', function () {
            var $btn = $(this);
            var $results = $('#aiseo-post-creator-results');
            var content = $results.data('aiseo-raw-content') || $results.find('.aiseo-result-content').text().trim();
            var generatedTitle = ($results.data('aiseo-generated-title') || '').toString().trim();
            var formTopic = ($('#aiseo-create-post-form [name="topic"]').val() || $('#aiseo-post-creator-form [name="topic"]').val() || '').toString().trim();
            var topic = generatedTitle || formTopic;
            var metaTitle = ($results.data('aiseo-generated-meta-title') || '').toString().trim();
            var metaDescription = ($results.data('aiseo-generated-meta-description') || '').toString().trim();
            var postType = $results.find('.aiseo-post-type-select').val() || $('#aiseo-creator-post-type').val() || 'post';

            if (!content) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('noContent', 'No content to create post from'), 'warning');
                }
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('creating', 'Creating Post...'), true);

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                timeout: 30000,
                data: {
                    action: 'aiseo_create_post',
                    nonce: aiseoAdmin.nonce,
                    topic: topic,
                    content: content,
                    post_type: postType,
                    meta_title: metaTitle,
                    meta_description: metaDescription,
                    length: 'medium'
                },
                success: function (response) {
                    sessionStorage.removeItem('aiseo_nonce_refresh_attempted');
                    if (response && response.success && response.data && response.data.edit_url) {
                        $btn.after(successNotice(response.data.edit_url));
                    } else {
                        $btn.after(errorNotice(String((response && response.data) || text('errorOccurred', 'Error occurred'))));
                    }
                },
                error: function (xhr, status) {
                    var message = text('connectionError', 'Connection error');
                    if (status === 'timeout') {
                        message = text('timeout30', 'Request timed out (30s). The post may still be creating in the background.');
                    }
                    $btn.after(errorNotice(message));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-plus', text('createPost', 'Create Post'), false);
                }
            });
        });

        $('.aiseo-rewrite-btn').on('click', function () {
            var $btn = $(this);
            var $form = $('#aiseo-rewrite-form');
            var content = $form.find('[name="content"]').val();
            var mode = $form.find('[name="mode"]').val();
            var $result = $('#aiseo-rewrite-result');

            if (!content) {
                showResult($result, errorParagraph(text('enterRewrite', 'Please enter content to rewrite')));
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('rewriting', 'Rewriting...'), true);

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_rewrite_content',
                    nonce: aiseoAdmin.nonce,
                    content: content,
                    mode: mode
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var rewritten = '';
                        if (typeof response.data === 'string') {
                            rewritten = response.data;
                        } else if (response.data.rewritten) {
                            rewritten = response.data.rewritten;
                        } else if (response.data.content) {
                            rewritten = response.data.content;
                        } else if (response.data.rewritten_content) {
                            rewritten = response.data.rewritten_content;
                        } else if (response.data.text) {
                            rewritten = response.data.text;
                        }
                        if (rewritten) {
                            var wrap = $('<div class="aiseo-result-inner"></div>');
                            wrap[0].appendChild(renderContentToNode(rewritten));
                            showResult($result, wrap, rewritten);
                        } else {
                            showResult($result, errorParagraph(text('unexpectedFormat', 'Rewrite completed but content format is unexpected.')));
                        }
                    } else {
                        var errorMsg = (response && response.data) || text('rewriteFailed', 'Rewrite failed');
                        if (typeof errorMsg === 'object') {
                            errorMsg = JSON.stringify(errorMsg);
                        }
                        showResult($result, errorParagraph(text('error', 'Error:') + ' ' + errorMsg));
                    }
                },
                error: function () {
                    showResult($result, errorParagraph(text('connectionError', 'Connection error')));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-update', text('rewriteContent', 'Rewrite Content'), false);
                }
            });
        });

        $('.aiseo-suggestions-btn').on('click', function () {
            var $btn = $(this);
            var topic = $('#aiseo-suggestions-form').find('[name="topic"]').val();
            var $result = $('#aiseo-suggestions-result');
            var $list = $result.removeAttr('hidden').show().find('.aiseo-result-list').empty();

            if (!topic) {
                $list.append($('<li class="aiseo-index-warn"></li>').text(text('enterTopic', 'Please enter a topic')));
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('gettingSuggestions', 'Getting suggestions...'), true);

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_content_suggestions',
                    nonce: aiseoAdmin.nonce,
                    topic: topic
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var ideas = Array.isArray(response.data)
                            ? response.data
                            : (Array.isArray(response.data.topics) ? response.data.topics : []);
                        if (ideas.length) {
                            $.each(ideas, function (i, suggestion) {
                                var $li = $('<li></li>');
                                if (suggestion && typeof suggestion === 'object') {
                                    $li.append($('<strong></strong>').text(itemText(suggestion)));
                                    var metaParts = [];
                                    if (suggestion.keyword) {
                                        metaParts.push(String(suggestion.keyword));
                                    }
                                    if (suggestion.intent) {
                                        metaParts.push(String(suggestion.intent));
                                    }
                                    if (suggestion.difficulty) {
                                        metaParts.push(String(suggestion.difficulty));
                                    }
                                    if (metaParts.length) {
                                        var $metaWrap = $('<div class="aiseo-idea-meta"></div>');
                                        $.each(metaParts, function (mIdx, part) {
                                            if (mIdx > 0) {
                                                $metaWrap.append(document.createTextNode(' '));
                                            }
                                            $metaWrap.append($('<span class="aiseo-badge aiseo-badge-info"></span>').text(part));
                                        });
                                        $li.append($metaWrap);
                                    }
                                    if (suggestion.description) {
                                        $li.append($('<p class="aiseo-muted"></p>').text(String(suggestion.description)));
                                    }
                                } else {
                                    $li.text(itemText(suggestion));
                                }
                                $list.append($li);
                            });
                        } else {
                            $list.append($('<li></li>').text(text('noSuggestions', 'No suggestions generated. Try a different topic.')));
                        }
                    } else {
                        var errorMsg = (response && response.data) || text('failedSuggestions', 'Failed to get suggestions');
                        if (typeof errorMsg === 'object') {
                            errorMsg = JSON.stringify(errorMsg);
                        }
                        $list.append($('<li class="aiseo-index-warn"></li>').text(text('error', 'Error:') + ' ' + errorMsg));
                    }
                },
                error: function () {
                    $list.append($('<li class="aiseo-index-warn"></li>').text(text('connectionError', 'Connection error')));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-lightbulb', text('getSuggestions', 'Get Suggestions'), false);
                }
            });
        });

        $('.aiseo-outline-btn').on('click', function () {
            var $btn = $(this);
            var $form = $('#aiseo-outline-form');
            var topic = $form.find('[name="topic"]').val();
            var keyword = $form.find('[name="keyword"]').val();
            var $result = $('#aiseo-outline-result');

            if (!topic) {
                showResult($result, errorParagraph(text('enterTopic', 'Please enter a topic')));
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('generating', 'Generating...'), true);

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_generate_outline',
                    nonce: aiseoAdmin.nonce,
                    topic: topic,
                    keyword: keyword
                },
                success: function (response) {
                    if (!response || !response.success || !response.data) {
                        var errorMsg = (response && response.data) || text('failedOutline', 'Failed to generate outline');
                        if (typeof errorMsg === 'object') {
                            errorMsg = JSON.stringify(errorMsg);
                        }
                        showResult($result, errorParagraph(text('error', 'Error:') + ' ' + errorMsg));
                        return;
                    }

                    var wrap = $('<div class="aiseo-result-inner outline-structured"></div>');
                    var data = response.data;
                    var rawLines = [];

                    function appendList(title, items) {
                        if (!items || !items.length) {
                            return;
                        }
                        if (title) {
                            wrap.append($('<h4></h4>').text(title));
                            rawLines.push('## ' + title);
                        }
                        var ul = $('<ul></ul>');
                        $.each(items, function (i, item) {
                            var txt = itemText(item);
                            ul.append($('<li></li>').text(txt));
                            rawLines.push('- ' + txt);
                        });
                        wrap.append(ul);
                    }

                    if (typeof data === 'string') {
                        wrap[0].appendChild(renderContentToNode(data));
                        rawLines.push(data);
                    } else if (data.outline && (data.outline.introduction || data.outline.sections || data.outline.conclusion)) {
                        appendList(text('introduction', 'Introduction'), data.outline.introduction);
                        if (data.outline.sections && data.outline.sections.length) {
                            wrap.append($('<h4></h4>').text(text('mainSections', 'Main Sections')));
                            rawLines.push('## ' + text('mainSections', 'Main Sections'));
                            var sections = $('<ul></ul>');
                            $.each(data.outline.sections, function (i, section) {
                                var li = $('<li></li>');
                                var secTitle = section.title || section.heading || (text('section', 'Section') + ' ' + (i + 1));
                                li.append($('<strong></strong>').text(secTitle));
                                rawLines.push('### ' + secTitle);
                                if (section.subsections && section.subsections.length) {
                                    var sub = $('<ul></ul>');
                                    $.each(section.subsections, function (j, nested) {
                                        var nestedTxt = itemText(nested);
                                        sub.append($('<li></li>').text(nestedTxt));
                                        rawLines.push('- ' + nestedTxt);
                                    });
                                    li.append(sub);
                                }
                                sections.append(li);
                            });
                            wrap.append(sections);
                        }
                        appendList(text('conclusion', 'Conclusion'), data.outline.conclusion);
                        appendList(text('cta', 'Call to Action'), data.outline.cta);
                    } else if (data.outline && typeof data.outline === 'string') {
                        wrap[0].appendChild(renderContentToNode(data.outline));
                        rawLines.push(data.outline);
                    } else if (data.outline && Array.isArray(data.outline)) {
                        appendList('', data.outline);
                    } else if (data.content) {
                        wrap[0].appendChild(renderContentToNode(String(data.content)));
                        rawLines.push(String(data.content));
                    } else if (Array.isArray(data)) {
                        appendList('', data);
                    } else {
                        var serialized = JSON.stringify(data, null, 2);
                        wrap.append($('<pre></pre>').text(serialized));
                        rawLines.push(serialized);
                    }

                    if (wrap.children().length || wrap.text()) {
                        showResult($result, wrap, rawLines.join('\n\n'));
                    } else {
                        showResult($result, errorParagraph(text('emptyOutline', 'No outline generated. Try a different topic or check your API key.')));
                    }
                },
                error: function () {
                    showResult($result, errorParagraph(text('connectionError', 'Connection error')));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-list-view', text('generateOutline', 'Generate Outline'), false);
                }
            });
        });

        $('.aiseo-faq-btn').on('click', function () {
            var $btn = $(this);
            var $form = $('#aiseo-faq-form');
            var content = $form.find('[name="content"]').val();
            var count = $form.find('[name="count"]').val();
            var $result = $('#aiseo-faq-result');

            if (!content) {
                showResult($result, errorParagraph(text('enterContent', 'Please enter content')));
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('generating', 'Generating...'), true);

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_generate_faq',
                    nonce: aiseoAdmin.nonce,
                    content: content,
                    count: count
                },
                success: function (response) {
                    if (!response || !response.success || !response.data) {
                        var errorMsg = (response && response.data) || text('failedFaq', 'Failed to generate FAQs');
                        if (typeof errorMsg === 'object') {
                            errorMsg = JSON.stringify(errorMsg);
                        }
                        showResult($result, errorParagraph(text('error', 'Error:') + ' ' + errorMsg));
                        return;
                    }

                    var faqs = [];
                    if (Array.isArray(response.data)) {
                        faqs = response.data;
                    } else if (response.data.faqs && Array.isArray(response.data.faqs)) {
                        faqs = response.data.faqs;
                    }

                    var wrap = $('<div class="aiseo-result-inner"></div>');
                    if (faqs.length) {
                        var dl = $('<dl class="aiseo-faq-list"></dl>');
                        var rawLines = [];
                        $.each(faqs, function (i, faq) {
                            var q = faq.question || faq.q || text('noQuestion', 'No question');
                            var a = faq.answer || faq.a || text('noAnswer', 'No answer');
                            dl.append($('<dt></dt>').append($('<strong></strong>').text('Q: ' + q)));
                            dl.append($('<dd></dd>').text('A: ' + a));
                            rawLines.push('### ' + q + '\n' + a);
                        });
                        wrap.append(dl);
                        showResult($result, wrap, rawLines.join('\n\n'));
                    } else if (response.data.html && response.data.html !== '<div class="aiseo-faq"></div>') {
                        var plainFallback = stripHtmlSafely(response.data.html);
                        if (plainFallback) {
                            wrap[0].appendChild(renderMarkdownToNode(plainFallback));
                            showResult($result, wrap, plainFallback);
                        } else {
                            showResult($result, errorParagraph(text('emptyFaq', 'No FAQs generated. Try different content or check your API key.')));
                        }
                    } else {
                        showResult($result, errorParagraph(text('emptyFaq', 'No FAQs generated. Try different content or check your API key.')));
                    }
                },
                error: function () {
                    showResult($result, errorParagraph(text('connectionError', 'Connection error')));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-editor-help', text('generateFaqs', 'Generate FAQs'), false);
                }
            });
        });

        $(document).on('click', '.aiseo-copy-result', function () {
            var $btn = $(this);
            var $box = $btn.closest('.aiseo-result-box');
            var copied = $box.data('aiseo-raw-content') || $box.find('.aiseo-result-content').text();
            if (!navigator.clipboard || !navigator.clipboard.writeText) {
                return;
            }
            navigator.clipboard.writeText(copied).then(function () {
                var originalText = $btn.text();
                $btn.text(text('copied', 'Copied!'));
                window.setTimeout(function () {
                    $btn.text(originalText);
                }, 2000);
            });
        });

        $(document).on('click', '.aiseo-create-post-from-result', function () {
            var $btn = $(this);
            var $resultBox = $btn.closest('.aiseo-result-box');
            var $resultContent = $resultBox.find('.aiseo-result-content');
            var content = $resultBox.data('aiseo-raw-content') || $resultContent.text().trim();
            var postType = $resultBox.find('.aiseo-post-type-select').val();
            var source = $btn.data('source');

            if (!content) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('noContent', 'No content to create post from'), 'warning');
                }
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('creating', 'Creating...'), true);

            var title = '';
            if (source === 'faq') {
                var faqText = $resultContent.text().trim();
                var qMatch = faqText.match(/Q:\s*([^?]+\?)/i);
                if (qMatch) {
                    title = qMatch[1].trim();
                }
            }
            if (!title) {
                title = $resultContent.find('h1, h2, h3, h4, dt').first().text().trim();
            }
            if (!title) {
                title = $resultContent.text().trim().split(/[.!?]/)[0].substring(0, 100);
            }
            if (!title) {
                title = text('generatedFrom', 'Generated from') + ' ' + String(source || 'AI');
            }

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                timeout: 30000,
                data: {
                    action: 'aiseo_create_post',
                    nonce: aiseoAdmin.nonce,
                    topic: title,
                    content: content,
                    post_type: postType,
                    length: 'medium'
                },
                success: function (response) {
                    if (response && response.success && response.data && response.data.edit_url) {
                        $resultBox.prepend(successNotice(response.data.edit_url));
                    } else {
                        $resultBox.prepend(errorNotice(String((response && response.data) || text('errorOccurred', 'Error occurred'))));
                    }
                },
                error: function (xhr, status) {
                    var message = text('connectionError', 'Connection error');
                    if (status === 'timeout') {
                        message = text('timeout30', 'Request timed out (30s). The post may still be creating in the background.');
                    } else if (xhr && xhr.status === 500) {
                        message = text('serverError', 'Server error (500). Check if the post was created anyway.');
                    }
                    $resultBox.prepend(errorNotice(message));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-plus', text('createPost', 'Create Post'), false);
                }
            });
        });
    });
})(jQuery);

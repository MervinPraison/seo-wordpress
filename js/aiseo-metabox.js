/**
 * AISEO Metabox JavaScript
 * Handles AI generation buttons and content analysis
 */

(function($) {
    'use strict';
    
    // Wait for DOM ready
    $(document).ready(function() {
        
        // Check if we're on the post editor
        if (!$('.aiseo-metabox').length) {
            return;
        }
        var fallbackDescription = ($('.aiseo-snippet-description').text() || '').replace(/\s+/g, ' ').trim();

        $('.aiseo-metabox-tab').on('click', function() {
            var tab = $(this);
            var panelId = tab.attr('aria-controls');
            tab.addClass('is-active').attr('aria-selected', 'true')
                .siblings('.aiseo-metabox-tab').removeClass('is-active').attr('aria-selected', 'false');
            $('#' + panelId).removeAttr('hidden').addClass('is-active')
                .siblings('.aiseo-metabox-panel').attr('hidden', 'hidden').removeClass('is-active');
        });
        
        function showMetaboxNotice(message, tone) {
            var $notice = $('.aiseo-metabox-notice');
            if (!$notice.length) {
                return;
            }
            $notice.removeClass('is-error is-success is-info')
                .addClass('is-' + (tone || 'info'))
                .text(String(message || ''))
                .removeAttr('hidden');
        }

        function setButtonLabel(btn, iconClass, labelText) {
            var el = btn[0];
            if (!el) {
                return;
            }
            el.textContent = '';
            var icon = document.createElement('span');
            icon.className = 'dashicons ' + iconClass;
            icon.setAttribute('aria-hidden', 'true');
            el.appendChild(icon);
            el.appendChild(document.createTextNode(' ' + labelText));
        }

        // Desktop / Mobile SERP preview switcher
        $('.aiseo-device-btn').on('click', function() {
            var $btn = $(this);
            var device = $btn.data('device') === 'mobile' ? 'mobile' : 'desktop';
            $btn.addClass('is-active').attr('aria-pressed', 'true')
                .siblings('.aiseo-device-btn').removeClass('is-active').attr('aria-pressed', 'false');
            $('.aiseo-preview-content').attr('data-device', device);
        });

        // Character counter + color-coded progress meter
        function updateCharCount(input, counter, meter, idealMin, idealMax, hardMax) {
            var count = (input.val() || '').length;
            counter.find('.aiseo-current-count').text(count);

            var tone = '';
            if (count > 0) {
                if (count >= idealMin && count <= idealMax) {
                    tone = 'is-good';
                } else if (count > hardMax) {
                    tone = 'is-poor';
                } else {
                    tone = 'is-warn';
                }
            }
            counter.removeClass('warning is-good is-warn is-poor');
            if (tone === 'is-poor') {
                counter.addClass('warning is-poor');
            } else if (tone) {
                counter.addClass(tone);
            }
            if (meter && meter.length) {
                var pct = Math.min(100, Math.round((count / hardMax) * 100));
                meter.css('width', pct + '%').removeClass('is-good is-warn is-poor');
                if (tone) {
                    meter.addClass(tone);
                }
            }
        }

        // Initialize character counters
        $('.aiseo-title-input').on('input', function() {
            var $field = $(this).closest('.aiseo-metabox-field');
            updateCharCount($(this), $field.find('.aiseo-char-count'), $field.find('.aiseo-title-meter'), 50, 60, 65);
        }).trigger('input');

        $('.aiseo-description-input').on('input', function() {
            var $field = $(this).closest('.aiseo-metabox-field');
            updateCharCount($(this), $field.find('.aiseo-char-count'), $field.find('.aiseo-desc-meter'), 120, 160, 170);
        }).trigger('input');

        $('#aiseo-suggest-fields').on('click', function (e) {
            e.preventDefault();
            var btn = $(this);
            var postId = $('#post_ID').val();
            if (!postId) {
                showMetaboxNotice('Please save a draft first before generating AI content.', 'info');
                return;
            }
            var needTitle = btn.attr('data-need-title') === '1';
            var needDescription = btn.attr('data-need-description') === '1';
            var label = btn.text();
            btn.prop('disabled', true).text(btn.attr('data-generating') || 'Generating...');
            function request(field) {
                return $.ajax({
                    url: ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_metabox_generate_' + field,
                        post_id: postId,
                        nonce: $('#aiseo_metabox_nonce').val(),
                        save: '1'
                    }
                });
            }
            function showDoneOrRestore() {
                var done = btn.attr('data-done');
                var titleOk = btn.attr('data-need-title') !== '1' || $.trim($('#aiseo_meta_title').val()) !== '';
                var descriptionOk = btn.attr('data-need-description') !== '1' || $.trim($('#aiseo_meta_description').val()) !== '';
                if (titleOk && descriptionOk && done) {
                    btn.replaceWith($('<p class="aiseo-easy-only"></p>').text(done));
                    return;
                }
                btn.prop('disabled', false).text(label);
            }
            var titleChain = needTitle ? request('title') : $.Deferred().resolve({ skipped: true }).promise();
            titleChain.done(function (titleResponse) {
                if (needTitle && titleResponse && titleResponse.success) {
                    $('#aiseo_meta_title').val(titleResponse.data).trigger('input');
                }
                var descChain = needDescription ? request('description') : $.Deferred().resolve({ skipped: true }).promise();
                descChain.always(function (descResponse) {
                    if (needDescription && descResponse && descResponse.success) {
                        $('#aiseo_meta_description').val(descResponse.data).trigger('input');
                    }
                    var saved = (needTitle && titleResponse && titleResponse.success) || (needDescription && descResponse && descResponse.success);
                    if (saved) {
                        showMetaboxNotice('Saved on this post.', 'success');
                    } else if (needTitle || needDescription) {
                        showMetaboxNotice((titleResponse && titleResponse.data) || (descResponse && descResponse.data) || 'Failed to generate.', 'error');
                    }
                    showDoneOrRestore();
                });
            }).fail(function () {
                showMetaboxNotice('Could not reach the server. Please try again.', 'error');
                btn.prop('disabled', false).text(label);
            });
        });

        // Generate with AI button
        $('.aiseo-generate-btn').on('click', function(e) {
            e.preventDefault();

            var btn = $(this);
            var field = btn.data('field');
            var input;

            if (field === 'keyword') {
                input = $('#aiseo_focus_keyword');
            } else if (field === 'title') {
                input = $('#aiseo_meta_title');
            } else {
                input = $('#aiseo_meta_description');
            }

            var postId = $('#post_ID').val();

            if (!postId) {
                showMetaboxNotice('Please save a draft first before generating AI content.', 'info');
                return;
            }

            btn.prop('disabled', true).text('Generating...');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'aiseo_metabox_generate_' + field,
                    post_id: postId,
                    nonce: $('#aiseo_metabox_nonce').val()
                },
                success: function(response) {
                    if (response.success) {
                        input.val(response.data).trigger('input');
                        showMetaboxNotice('Generated with AI. Review and save your post.', 'success');
                    } else {
                        showMetaboxNotice(response.data || 'Failed to generate.', 'error');
                    }
                },
                error: function() {
                    showMetaboxNotice('Could not reach the server. Please try again.', 'error');
                },
                complete: function() {
                    btn.prop('disabled', false);
                    setButtonLabel(btn, 'dashicons-superhero-alt', 'Generate with AI');
                }
            });
        });

        $('#aiseo-copy-translations').on('click', function (e) {
            e.preventDefault();

            var btn = $(this);
            var postId = $('#post_ID').val();

            if (!postId) {
                showMetaboxNotice('Save a draft first.', 'info');
                return;
            }

            btn.prop('disabled', true);

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'aiseo_metabox_sync_translations',
                    post_id: postId,
                    nonce: $('#aiseo_metabox_nonce').val()
                },
                success: function (response) {
                    if (response.success && response.data && response.data.message) {
                        showMetaboxNotice(response.data.message, 'success');
                    } else {
                        showMetaboxNotice((response && response.data) || 'Could not copy SEO fields.', 'error');
                    }
                },
                error: function () {
                    showMetaboxNotice('Could not copy SEO fields.', 'error');
                },
                complete: function () {
                    btn.prop('disabled', false);
                }
            });
        });

        // Analyze content button
        $('.aiseo-analyze-btn').on('click', function(e) {
            e.preventDefault();

            var btn = $(this);
            var postId = $('#post_ID').val();
            var resultsDiv = $('.aiseo-analysis-results');

            if (!postId) {
                showMetaboxNotice('Please save a draft first before analyzing content.', 'info');
                return;
            }

            btn.prop('disabled', true).text('Analyzing...');
            resultsDiv.attr('hidden', 'hidden');

            $.ajax({
                url: ajaxurl,
                type: 'POST',
                data: {
                    action: 'aiseo_metabox_analyze_content',
                    post_id: postId,
                    nonce: $('#aiseo_metabox_nonce').val()
                },
                success: function(response) {
                    if (response.success) {
                        var labels = {
                            'keyword_density': 'Keyword Density',
                            'readability': 'Readability',
                            'paragraph_structure': 'Paragraph Structure',
                            'sentence_length': 'Sentence Length',
                            'content_length': 'Content Length',
                            'keyword_in_title': 'Keyword in Title',
                            'keyword_in_headings': 'Keyword in Headings',
                            'keyword_in_intro': 'Keyword in Introduction',
                            'internal_links': 'Internal Links',
                            'external_links': 'External Links',
                            'images': 'Images'
                        };

                        var container = resultsDiv.find('.aiseo-analysis-content')[0];
                        if (container) {
                            var ul = document.createElement('ul');
                            ul.className = 'aiseo-analysis-list';

                            $.each(response.data.analyses, function(key, analysis) {
                                var label = labels[key] || key;
                                var statusClass = analysis.status === 'good' ? 'good' : (analysis.status === 'ok' ? 'warning' : 'poor');
                                var score = parseInt(analysis.score, 10);
                                if (isNaN(score)) {
                                    score = 0;
                                }
                                var li = document.createElement('li');
                                li.className = 'aiseo-check-' + statusClass;
                                var strong = document.createElement('strong');
                                strong.textContent = label + ': ';
                                li.appendChild(strong);
                                li.appendChild(document.createTextNode(score + '/100 \u2014 ' + String(analysis.message || '')));
                                ul.appendChild(li);
                            });

                            var summary = document.createElement('p');
                            var summaryStrong = document.createElement('strong');
                            summaryStrong.textContent = 'Overall score: ' + String(response.data.overall_score || 0) + '/100';
                            summary.appendChild(summaryStrong);

                            container.replaceChildren(ul, summary);
                        }
                        resultsDiv.removeAttr('hidden');
                    } else {
                        showMetaboxNotice(response.data || 'Failed to analyze content.', 'error');
                    }
                },
                error: function() {
                    showMetaboxNotice('Could not reach the server. Please try again.', 'error');
                },
                complete: function() {
                    btn.prop('disabled', false);
                    setButtonLabel(btn, 'dashicons-chart-bar', 'Analyze Content');
                }
            });
        });
        
        function searchSnippetTitle(seoTitle, postTitle) {
            if (String(seoTitle || '').trim() !== '') {
                return seoTitle;
            }
            var box = document.querySelector('.aiseo-preview-content');
            var separator = box ? String(box.getAttribute('data-separator') || '').trim() : '';
            var siteName = box ? String(box.getAttribute('data-site-name') || '').replace(/\s+/g, ' ').trim() : '';
            var tagline = box ? String(box.getAttribute('data-tagline') || '').replace(/\s+/g, ' ').trim() : '';
            var template = box ? String(box.getAttribute('data-title-template') || '') : '';
            var pattern = box ? String(box.getAttribute('data-title-pattern') || '') : '';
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

        function refreshSnippet() {
            var seoTitle = $('#aiseo_meta_title').val() || '';
            var postTitle = $('.editor-post-title__input').val() || $('input[name="post_title"]').val() || '';
            var description = $('#aiseo_meta_description').val() || '';
            var canonical = $('#aiseo_canonical_url').val();
            var shareTitle = $('#aiseo_og_title').val() || '';
            if (String(shareTitle).trim() === '') {
                shareTitle = searchSnippetTitle(seoTitle, postTitle);
            }
            var shareDescription = $('#aiseo_og_description').val() || description;
            if (String(shareDescription).trim() === '') {
                shareDescription = snippetDescription(description);
            }
            $('.aiseo-snippet-title').text(searchSnippetTitle(seoTitle, postTitle));
            $('.aiseo-snippet-description').text(snippetDescription(description));
            $('.aiseo-share-title').text(shareTitle);
            $('.aiseo-share-description').text(shareDescription);
            if (canonical) {
                $('.aiseo-snippet-url').text(canonical.replace(/^https?:\/\//, '').split('?')[0]);
            }
        }

        $('#aiseo_meta_title, #aiseo_meta_description, #aiseo_canonical_url, #aiseo_og_title, #aiseo_og_description').on('input', refreshSnippet);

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

        function snippetDescription(description) {
            if (String(description || '').trim() !== '') {
                return description;
            }
            var excerpt = $('#excerpt').length ? htmlToPlainText($('#excerpt').val() || '') : '';
            var builderText = (window.aiseoMetabox && typeof aiseoMetabox.builderText === 'string') ? aiseoMetabox.builderText : '';
            var readable = mergePlainText(editorPlainText(), builderText);
            var box = document.querySelector('.aiseo-preview-content');
            var pattern = box ? String(box.getAttribute('data-description-pattern') || '') : '';
            if (pattern) {
                var postTitle = $('.editor-post-title__input').val() || $('input[name="post_title"]').val() || '';
                return applyDescriptionPattern(pattern, postTitle, excerpt, readable);
            }
            var source = excerpt || readable;
            return source ? truncatePreview(source) : fallbackDescription;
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

        function editorHtml() {
            if (window.wp && wp.data && wp.data.select('core/editor')) {
                try {
                    return wp.data.select('core/editor').getEditedPostContent() || '';
                } catch (ignore) {
                    /* Classic editor fallback below. */
                }
            }
            if (window.tinymce && tinymce.get('content')) {
                return tinymce.get('content').getContent() || '';
            }
            return $('#content').val() || '';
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

        function editorPlainText() {
            if (window.wp && wp.data && wp.data.select('core/editor')) {
                try {
                    return htmlToPlainText(wp.data.select('core/editor').getEditedPostContent() || '');
                } catch (ignore) {
                    /* Classic editor fallback below. */
                }
            }
            if (window.tinymce && tinymce.get('content')) {
                return tinymce.get('content').getContent({ format: 'text' }) || '';
            }
            return $('#content').val() || '';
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

        function fleschEase(text) {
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
            return Math.max(0, Math.min(100, Math.round(score * 10) / 10));
        }

        function liveCheckItem(status, message) {
            var icon = status === 'good' ? 'yes-alt' : (status === 'poor' ? 'dismiss' : 'warning');
            return '<li class="aiseo-check-' + status + '"><span class="dashicons dashicons-' + icon + '" aria-hidden="true"></span> ' + $('<div>').text(message).html() + '</li>';
        }

        function refreshLiveChecks() {
            var title = $('#aiseo_meta_title').val() || '';
            var description = $('#aiseo_meta_description').val() || '';
            var keyword = ($('#aiseo_focus_keyword').val() || '').trim();
            var extra = ($('#aiseo_additional_keywords').val() || '').split(/[\n,]+/).map(function (item) {
                return item.trim();
            }).filter(Boolean).slice(0, 4);
            var content = editorPlainText();
            var builderText = (window.aiseoMetabox && typeof aiseoMetabox.builderText === 'string') ? aiseoMetabox.builderText : '';
            var readable = mergePlainText(content, builderText);
            var postTitle = $('input[name="post_title"]').val() || '';
            var haystack = ((String(title).trim() ? title : postTitle) + ' ' + readable).toLowerCase();
            var items = [];
            var titleLen = searchSnippetTitle(title, $('.editor-post-title__input').val() || $('input[name="post_title"]').val() || '').length;
            items.push(liveCheckItem(
                (titleLen >= 50 && titleLen <= 60) ? 'good' : 'warning',
                'SEO title length is ' + titleLen + ' characters. Aim for 50 to 60.'
            ));
            var descLen = snippetDescription(description).length;
            items.push(liveCheckItem(
                (descLen >= 120 && descLen <= 160) ? 'good' : 'warning',
                'Meta description length is ' + descLen + ' characters. Aim for 120 to 160.'
            ));
            if (keyword) {
                items.push(liveCheckItem(
                    haystack.indexOf(keyword.toLowerCase()) !== -1 ? 'good' : 'poor',
                    haystack.indexOf(keyword.toLowerCase()) !== -1
                        ? 'The focus keyword appears in the title or content.'
                        : 'The focus keyword does not appear in the title or content.'
                ));
                var builderIntro = (window.aiseoMetabox && typeof aiseoMetabox.builderIntro === 'string') ? aiseoMetabox.builderIntro : '';
                var intro = firstParagraphText(editorHtml(), builderIntro).toLowerCase();
                var inIntro = intro.indexOf(keyword.toLowerCase()) !== -1;
                items.push(liveCheckItem(
                    inIntro ? 'good' : 'warning',
                    inIntro
                        ? 'The focus keyword is in the first paragraph.'
                        : 'The focus keyword is not in the first paragraph.'
                ));
            }
            extra.forEach(function (phrase) {
                if (phrase.toLowerCase() === keyword.toLowerCase()) {
                    return;
                }
                items.push(liveCheckItem(
                    haystack.indexOf(phrase.toLowerCase()) !== -1 ? 'good' : 'warning',
                    haystack.indexOf(phrase.toLowerCase()) !== -1
                        ? 'Extra keyword “' + phrase + '” appears in the content.'
                        : 'Extra keyword “' + phrase + '” is missing from the content.'
                ));
            });
            var flesch = fleschEase(readable);
            var readItems = [];
            if (flesch !== null) {
                var readStatus = (flesch >= 60 && flesch <= 80) || flesch >= 80 ? 'good' : (flesch >= 50 ? 'good' : 'warning');
                var readMsg = 'Flesch Reading Ease: ' + flesch + '. 60–80 is comfortable to read. This is not a search ranking.';
                items.push(liveCheckItem(readStatus, readMsg));
                readItems.push(liveCheckItem(readStatus, readMsg));
                $('.aiseo-readability-score strong').text('Flesch Reading Ease: ' + flesch);
            }
            var score = 50;
            if (titleLen >= 50 && titleLen <= 60) {
                score += 15;
            }
            if (descLen >= 120 && descLen <= 160) {
                score += 15;
            }
            if (keyword && haystack.indexOf(keyword.toLowerCase()) !== -1) {
                score += 15;
            }
            if (flesch !== null && flesch >= 50) {
                score += 5;
            }
            if (score > 100) {
                score = 100;
            }
            var ringStatus = score >= 80 ? 'good' : (score >= 50 ? 'ok' : 'poor');
            $('.aiseo-score-ring-number').text(String(score));
            $('.aiseo-score-stroke')
                .attr('stroke-dasharray', ((score / 100) * 188) + ' 188')
                .removeClass('aiseo-score-stroke-good aiseo-score-stroke-ok aiseo-score-stroke-poor')
                .addClass('aiseo-score-stroke-' + ringStatus);
            $('.aiseo-score-ring-copy p').text('Status: ' + ringStatus.charAt(0).toUpperCase() + ringStatus.slice(1));
            $('#aiseo-live-checks').html(items.join(''));
            refreshSnippet();
            if (readItems.length) {
                $('#aiseo-live-readability').html(readItems.join(''));
            }
        }

        var liveTimer;
        function queueLiveChecks() {
            clearTimeout(liveTimer);
            liveTimer = setTimeout(refreshLiveChecks, 300);
        }
        $('#aiseo_meta_title, #aiseo_meta_description, #aiseo_focus_keyword, #aiseo_additional_keywords, #title, #content, #excerpt').on('input', queueLiveChecks);
        $(document).on('tinymce-editor-keyup', queueLiveChecks);
        if (window.wp && wp.data && typeof wp.data.subscribe === 'function') {
            var lastEditorContent = '';
            wp.data.subscribe(function() {
                try {
                    var editor = wp.data.select('core/editor');
                    var next = editor && editor.getEditedPostContent ? (editor.getEditedPostContent() || '') : '';
                    if (next === lastEditorContent) {
                        return;
                    }
                    lastEditorContent = next;
                    queueLiveChecks();
                } catch (ignore) {
                    /* Block editor store not ready. */
                }
            });
        }

        var ogFrame;
        $('.aiseo-og-image-select').on('click', function(e) {
            e.preventDefault();
            if (typeof wp === 'undefined' || !wp.media) {
                return;
            }
            if (ogFrame) {
                ogFrame.open();
                return;
            }
            ogFrame = wp.media({
                title: 'Social image',
                button: { text: 'Use this image' },
                library: { type: 'image' },
                multiple: false
            });
            ogFrame.on('select', function() {
                var attachment = ogFrame.state().get('selection').first().toJSON();
                var url = (attachment.sizes && attachment.sizes.medium) ? attachment.sizes.medium.url : attachment.url;
                $('#aiseo_og_image').val(attachment.id);
                $('.aiseo-og-preview-img, .aiseo-share-image').attr('src', url).show();
                $('.aiseo-og-image-remove').prop('disabled', false);
            });
            ogFrame.open();
        });

        $('.aiseo-og-image-remove').on('click', function(e) {
            e.preventDefault();
            $('#aiseo_og_image').val('0');
            $('.aiseo-og-preview-img').attr('src', '').hide();
            $(this).prop('disabled', true);
        });
        $('.aiseo-preview-btn').on('click', function(e) {
            e.preventDefault();
            $('#aiseo-tab-seo').trigger('click');
            refreshSnippet();
            var resultsDiv = $('.aiseo-preview-results');
            if (resultsDiv.length) {
                $('html, body').animate({ scrollTop: resultsDiv.offset().top - 100 }, 300);
            }
        });
        
    });
    
})(jQuery);

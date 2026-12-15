/**
 * AISEO Metabox JavaScript
 *
 * Handles WAI-ARIA tabs, bidirectional Gutenberg core/editor meta sync,
 * 20-check live content analysis, AI generation, SERP/Social/Schema previews,
 * variable chips, and dynamic Primary Category filtering.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    $(document).ready(function () {
        var $metabox = $('#aiseo_metabox');
        if (!$metabox.length) {
            $metabox = $('.aiseo-metabox').first();
        }
        if (!$metabox.length) {
            return;
        }
        var $metaboxInner = $metabox.hasClass('aiseo-metabox') ? $metabox : $metabox.find('.aiseo-metabox').first();

        var cfg = window.aiseoMetaboxConfig || {};
        if (cfg.openSeoPanel && !cfg.isBlockEditor && $metabox.is(':visible')) {
            $metabox.removeClass('closed').find('.handlediv').first().attr('aria-expanded', 'true');
            $metabox[0].scrollIntoView();
        }

        var isSyncingFromStore = false;
        var dupState = {
            keyword: ($metabox.find('#aiseo_focus_keyword').val() || '').trim().toLowerCase(),
            count: (typeof cfg.duplicateKeywordCount === 'number' && !isNaN(cfg.duplicateKeywordCount)) ? cfg.duplicateKeywordCount : null,
            postTitle: String(cfg.duplicatePostTitle || '')
        };
        var dupTimer = null;
        var dupSeq = 0;

        // -----------------------------------------------------------------
        // 1. WAI-ARIA Tabs with ArrowLeft / ArrowRight / Home / End nav
        // -----------------------------------------------------------------
        var $tabs = $metabox.find('.aiseo-metabox-tab');

        function activateTab($tab, moveFocus) {
            var panelId = $tab.attr('aria-controls');
            $tabs.each(function () {
                var $t = $(this);
                var isCurrent = this === $tab[0];
                $t.toggleClass('is-active', isCurrent)
                    .attr('aria-selected', isCurrent ? 'true' : 'false')
                    .attr('tabindex', isCurrent ? '0' : '-1');
            });
            $metabox.find('.aiseo-metabox-panel').each(function () {
                var $panel = $(this);
                var isTarget = this.id === panelId;
                $panel.toggleClass('is-active', isTarget);
                if (isTarget) {
                    $panel.removeAttr('hidden');
                } else {
                    $panel.attr('hidden', 'hidden');
                }
            });
            if (moveFocus && $tab[0]) {
                $tab[0].focus();
            }
        }

        $tabs.on('click', function () {
            activateTab($(this), false);
        });

        $tabs.on('keydown', function (e) {
            var idx = $tabs.index(this);
            var nextIdx = -1;
            if (e.key === 'ArrowRight') {
                nextIdx = (idx + 1) % $tabs.length;
            } else if (e.key === 'ArrowLeft') {
                nextIdx = (idx - 1 + $tabs.length) % $tabs.length;
            } else if (e.key === 'Home') {
                nextIdx = 0;
            } else if (e.key === 'End') {
                nextIdx = $tabs.length - 1;
            }
            if (nextIdx !== -1) {
                e.preventDefault();
                activateTab($tabs.eq(nextIdx), true);
            }
        });

        // -----------------------------------------------------------------
        // 2. Safe DOM & Notification Helpers
        // -----------------------------------------------------------------
        function showMetaboxNotice(message, tone) {
            var $notice = $metabox.find('.aiseo-metabox-notice');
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

        function hasGutenbergStore() {
            return Boolean(window.wp && wp.data && wp.data.select && wp.data.select('core/editor'));
        }

        function getEditorHtml() {
            if (hasGutenbergStore()) {
                try {
                    return wp.data.select('core/editor').getEditedPostContent() || '';
                } catch (ignore) {
                    /* Classic fallback below. */
                }
            }
            if (window.tinymce && tinymce.get('content')) {
                return tinymce.get('content').getContent() || '';
            }
            return $('#content').val() || '';
        }

        function getEditorTitle() {
            if (hasGutenbergStore()) {
                try {
                    var t = wp.data.select('core/editor').getEditedPostAttribute('title');
                    if (typeof t === 'string') {
                        return t;
                    }
                } catch (ignore) {
                    /* Fallback below. */
                }
            }
            return $('#title').val() || $('input[name="post_title"]').val() || $metabox.find('#aiseo_meta_title').attr('data-fallback') || '';
        }

        function getEditorSlug() {
            if (hasGutenbergStore()) {
                try {
                    var s = wp.data.select('core/editor').getEditedPostAttribute('slug');
                    if (typeof s === 'string' && s) {
                        return s;
                    }
                } catch (ignore) {
                    /* Fallback below. */
                }
            }
            return $('#post_name').val() || $metaboxInner.attr('data-post-slug') || '';
        }

        function expandVariables(str) {
            var val = String(str || '');
            if (!val) {
                return '';
            }
            var postTitle = getEditorTitle();
            var sep = cfg.separator || '|';
            var siteName = cfg.siteName || '';
            var $selectedCat = $metabox.find('#aiseo_primary_category option:selected');
            var primaryCatText = $selectedCat.val() ? $selectedCat.text().trim() : '';
            return val
                .replace(/%title%/g, postTitle)
                .replace(/%sep%/g, sep)
                .replace(/%sitename%/g, siteName)
                .replace(/%category%/g, primaryCatText);
        }

        // -----------------------------------------------------------------
        // 3. Bidirectional Gutenberg core/editor Meta Sync (P0-06)
        // -----------------------------------------------------------------
        var TEXT_META_MAP = {
            '#aiseo_meta_title': '_aiseo_meta_title',
            '#aiseo_meta_description': '_aiseo_meta_description',
            '#aiseo_focus_keyword': '_aiseo_focus_keyword',
            '#aiseo_additional_keywords': '_aiseo_additional_keywords',
            '#aiseo_canonical_url': '_aiseo_canonical_url',
            '#aiseo_breadcrumb_title': '_aiseo_breadcrumb_title',
            '#aiseo_og_title': '_aiseo_og_title',
            '#aiseo_og_description': '_aiseo_og_description',
            '#aiseo_twitter_card_type': '_aiseo_twitter_card_type',
            '#aiseo_schema_type': '_aiseo_schema_type',
            '#aiseo_event_start': '_aiseo_event_start',
            '#aiseo_event_location': '_aiseo_event_location',
            '#aiseo_job_location': '_aiseo_job_location',
            '#aiseo_job_type': '_aiseo_job_type',
            '#aiseo_job_through': '_aiseo_job_through',
            '#aiseo_redirect_to': '_aiseo_redirect_to',
            '#aiseo_redirect_type': '_aiseo_redirect_type',
            '#aiseo_max_snippet': '_aiseo_max_snippet',
            '#aiseo_max_image_preview': '_aiseo_max_image_preview',
            '#aiseo_max_video_preview': '_aiseo_max_video_preview'
        };

        var INT_META_MAP = {
            '#aiseo_og_image': '_aiseo_og_image',
            '#aiseo_primary_category': '_aiseo_primary_category'
        };

        var BOOL_META_MAP = {
            '#aiseo_noindex': '_aiseo_noindex',
            '#aiseo_nofollow': '_aiseo_nofollow',
            '#aiseo_noarchive': '_aiseo_noarchive',
            '#aiseo_nosnippet': '_aiseo_nosnippet',
            '#aiseo_noimageindex': '_aiseo_noimageindex',
            '#aiseo_cornerstone': '_aiseo_cornerstone',
            '#aiseo_exclude_sitemap': '_aiseo_exclude_sitemap'
        };

        function pushMetaToStore(key, value) {
            if (isSyncingFromStore || !hasGutenbergStore()) {
                return;
            }
            try {
                var editor = wp.data.select('core/editor');
                var currentMeta = (editor && editor.getEditedPostAttribute && editor.getEditedPostAttribute('meta')) || {};
                if (currentMeta[key] === value) {
                    return;
                }
                var patch = {};
                patch[key] = value;
                wp.data.dispatch('core/editor').editPost({ meta: Object.assign({}, currentMeta, patch) });
            } catch (ignore) {
                /* Ignore if store unavailable. */
            }
        }

        function flagOn(val) {
            return val === true || val === 1 || val === '1';
        }

        $.each(TEXT_META_MAP, function (selector, metaKey) {
            $metabox.find(selector).on('input change', function () {
                pushMetaToStore(metaKey, String($(this).val() || ''));
            });
        });

        $.each(INT_META_MAP, function (selector, metaKey) {
            $metabox.find(selector).on('change', function () {
                pushMetaToStore(metaKey, parseInt($(this).val(), 10) || 0);
            });
        });

        $.each(BOOL_META_MAP, function (selector, metaKey) {
            $metabox.find(selector).on('change', function () {
                pushMetaToStore(metaKey, $(this).is(':checked') ? '1' : '0');
            });
        });

        function collectFaqsFromDom(includeEmpty) {
            var list = [];
            $metabox.find('#aiseo-faq-rows .aiseo-faq-row').each(function () {
                var q = ($(this).find('input[name="aiseo_faq_question[]"]').val() || '').trim();
                var a = ($(this).find('textarea[name="aiseo_faq_answer[]"]').val() || '').trim();
                if (includeEmpty || (q && a)) {
                    list.push({ question: q, answer: a });
                }
            });
            return list;
        }

        function syncFaqsToStore() {
            pushMetaToStore('_aiseo_faqs', collectFaqsFromDom(false));
        }

        function syncFaqsFromStore(rawFaqs) {
            var $container = $metabox.find('#aiseo-faq-rows');
            if (!$container.length || !Array.isArray(rawFaqs)) {
                return false;
            }
            // Do not rebuild FAQ rows while the user is actively typing inside the metabox FAQ repeater.
            if (document.activeElement && $container[0].contains(document.activeElement)) {
                return false;
            }
            var storeFaqs = rawFaqs.slice(0, 20).map(function (item) {
                return {
                    question: item && typeof item.question === 'string' ? item.question : '',
                    answer: item && typeof item.answer === 'string' ? item.answer : ''
                };
            });
            var domFaqs = collectFaqsFromDom(true);
            var domIsSingleBlank = domFaqs.length === 1 && domFaqs[0].question === '' && domFaqs[0].answer === '';
            if (storeFaqs.length === 0 && domIsSingleBlank) {
                return false;
            }
            if (JSON.stringify(domFaqs) === JSON.stringify(storeFaqs)) {
                return false;
            }
            var frag = document.createDocumentFragment();
            if (storeFaqs.length === 0) {
                frag.appendChild(createFaqRow('', ''));
            } else {
                for (var fi = 0; fi < storeFaqs.length; fi++) {
                    frag.appendChild(createFaqRow(storeFaqs[fi].question, storeFaqs[fi].answer));
                }
            }
            $container[0].replaceChildren(frag);
            renumberFaqRows();
            return true;
        }

        function syncFromStoreMeta(meta) {
            if (!meta || typeof meta !== 'object') {
                return;
            }
            isSyncingFromStore = true;
            var changed = false;
            var keywordChanged = false;
            try {
                $.each(TEXT_META_MAP, function (selector, metaKey) {
                    if (Object.prototype.hasOwnProperty.call(meta, metaKey)) {
                        var nextVal = meta[metaKey] === null || typeof meta[metaKey] === 'undefined' ? '' : String(meta[metaKey]);
                        var $el = $metabox.find(selector);
                        if ($el.length && String($el.val() || '') !== nextVal) {
                            $el.val(nextVal);
                            changed = true;
                            if (metaKey === '_aiseo_focus_keyword') {
                                keywordChanged = true;
                            }
                        }
                    }
                });
                $.each(INT_META_MAP, function (selector, metaKey) {
                    if (Object.prototype.hasOwnProperty.call(meta, metaKey)) {
                        var nextInt = parseInt(meta[metaKey], 10) || 0;
                        var nextStr = nextInt > 0 ? String(nextInt) : '';
                        var $el = $metabox.find(selector);
                        if ($el.length && String($el.val() || '') !== nextStr) {
                            $el.val(nextStr);
                            changed = true;
                        }
                    }
                });
                $.each(BOOL_META_MAP, function (selector, metaKey) {
                    if (Object.prototype.hasOwnProperty.call(meta, metaKey)) {
                        var nextBool = flagOn(meta[metaKey]);
                        var $el = $metabox.find(selector);
                        if ($el.length && $el.is(':checked') !== nextBool) {
                            $el.prop('checked', nextBool);
                            changed = true;
                        }
                    }
                });
                if (Object.prototype.hasOwnProperty.call(meta, '_aiseo_faqs')) {
                    if (syncFaqsFromStore(meta._aiseo_faqs)) {
                        changed = true;
                    }
                }
            } finally {
                isSyncingFromStore = false;
            }
            if (keywordChanged) {
                queueKeywordUniquenessCheck();
            }
            if (changed) {
                updateTitleAndDescMeters();
                refreshSnippet();
                updateSchemaVisibility();
                updateRedirectVisibility();
                updateSocialCardLayout();
                queueLiveChecks();
            }
        }

        // -----------------------------------------------------------------
        // 4. Desktop/Mobile SERP Preview, Variable Chips & Meters
        // -----------------------------------------------------------------
        $metabox.find('.aiseo-device-btn').on('click', function () {
            var $btn = $(this);
            var device = $btn.data('device') === 'mobile' ? 'mobile' : 'desktop';
            $btn.addClass('is-active').attr('aria-pressed', 'true')
                .siblings('.aiseo-device-btn').removeClass('is-active').attr('aria-pressed', 'false');
            $metabox.find('.aiseo-preview-content').attr('data-device', device);
        });

        function updateCharCount(input, counter, meter, idealMin, idealMax, hardMax, pxValue, pxMax) {
            var rawVal = String(input.val() || '');
            var effectiveVal = rawVal !== '' ? expandVariables(rawVal) : String(input.attr('data-fallback') || '');
            var count = rawVal !== '' ? effectiveVal.length : 0;
            counter.find('.aiseo-current-count').text(String(count));

            var $px = counter.find('.aiseo-px-count');
            if ($px.length) {
                $px.text(count > 0 ? ' (' + pxValue + ' / ' + pxMax + 'px)' : '');
            }

            var tone = '';
            if (count > 0) {
                if (count >= idealMin && count <= idealMax && pxValue <= pxMax) {
                    tone = 'is-good';
                } else if (count > hardMax || pxValue > pxMax) {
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

        function updateTitleAndDescMeters() {
            var $title = $metabox.find('#aiseo_meta_title');
            var $desc = $metabox.find('#aiseo_meta_description');
            var measure = (window.AISEOLiveAnalyzer && window.AISEOLiveAnalyzer.measureTextPx)
                ? window.AISEOLiveAnalyzer.measureTextPx
                : function (txt) { return String(txt || '').length * 8; };

            if ($title.length) {
                var tVal = expandVariables($title.val() || '');
                var $tf = $title.closest('.aiseo-metabox-field');
                updateCharCount($title, $tf.find('.aiseo-char-count'), $tf.find('.aiseo-title-meter'), 30, 60, 65, measure(tVal, '20px Arial, sans-serif'), 580);
            }
            if ($desc.length) {
                var dVal = expandVariables($desc.val() || '');
                var $df = $desc.closest('.aiseo-metabox-field');
                updateCharCount($desc, $df.find('.aiseo-char-count'), $df.find('.aiseo-desc-meter'), 120, 160, 170, measure(dVal, '14px Arial, sans-serif'), 920);
            }
        }

        $metabox.find('.aiseo-title-input, .aiseo-description-input').on('input', updateTitleAndDescMeters);

        // Clickable variable chips (scoped strictly to metabox)
        $metabox.on('click', '.aiseo-var-chip', function () {
            var targetId = $(this).attr('data-target');
            var token = $(this).attr('data-var') || '';
            var $target = targetId ? $metabox.find('#' + targetId) : $();
            var el = $target.length ? $target[0] : null;
            if (!el || !token) {
                return;
            }
            var start = typeof el.selectionStart === 'number' ? el.selectionStart : el.value.length;
            var end = typeof el.selectionEnd === 'number' ? el.selectionEnd : el.value.length;
            var before = el.value.slice(0, start);
            var after = el.value.slice(end);
            var spacer = before && !/\s$/.test(before) ? ' ' : '';
            el.value = before + spacer + token + after;
            var nextPos = (before + spacer + token).length;
            el.focus();
            if (typeof el.setSelectionRange === 'function') {
                el.setSelectionRange(nextPos, nextPos);
            }
            $(el).trigger('input');
        });

        function refreshSnippet() {
            var rawTitle = $metabox.find('#aiseo_meta_title').val() || '';
            var fallbackTitle = getEditorTitle();
            var title = rawTitle ? expandVariables(rawTitle) : fallbackTitle;
            var rawDesc = $metabox.find('#aiseo_meta_description').val() || '';
            var fallbackDesc = $metabox.find('#aiseo_meta_description').attr('data-fallback') || '';
            var description = rawDesc ? expandVariables(rawDesc) : fallbackDesc;
            var canonical = ($metabox.find('#aiseo_canonical_url').val() || '').trim();
            var shareTitle = ($metabox.find('#aiseo_og_title').val() || '').trim() || title;
            var shareDescription = ($metabox.find('#aiseo_og_description').val() || '').trim() || description;

            $metabox.find('.aiseo-snippet-title').text(title || 'Untitled');
            $metabox.find('.aiseo-snippet-description').text(description);
            $metabox.find('.aiseo-share-title').text(shareTitle || 'Untitled');
            $metabox.find('.aiseo-share-description').text(shareDescription);

            var $urlEl = $metabox.find('.aiseo-snippet-url');
            if (canonical) {
                $urlEl.text(canonical.replace(/^https?:\/\//i, '').split('?')[0]);
            } else {
                var defaultUrl = $urlEl.attr('data-default-url');
                if (defaultUrl) {
                    $urlEl.text(defaultUrl);
                }
            }
        }

        $metabox.find('#aiseo_meta_title, #aiseo_meta_description, #aiseo_canonical_url, #aiseo_og_title, #aiseo_og_description').on('input', refreshSnippet);
        $('#title').on('input', refreshSnippet);

        // -----------------------------------------------------------------
        // 5. Social Platform Switcher, Card Layout & Image Picker (P1-03)
        // -----------------------------------------------------------------
        var activeSocialPlatform = 'facebook';

        function updateSocialCardLayout() {
            var $card = $metabox.find('.aiseo-share-card');
            if (!$card.length) {
                return;
            }
            var cardType = $metabox.find('#aiseo_twitter_card_type').val() || '';
            var isSummary = activeSocialPlatform === 'twitter' && cardType === 'summary';
            $card.attr('data-platform', activeSocialPlatform)
                .toggleClass('aiseo-share-card--facebook', activeSocialPlatform === 'facebook')
                .toggleClass('aiseo-share-card--twitter', activeSocialPlatform === 'twitter')
                .toggleClass('aiseo-share-card--summary', isSummary)
                .toggleClass('aiseo-share-card--large', !isSummary);
        }

        $metabox.find('.aiseo-social-platform-btn').on('click', function () {
            var $btn = $(this);
            activeSocialPlatform = $btn.data('platform') === 'twitter' ? 'twitter' : 'facebook';
            $btn.addClass('is-active').attr('aria-pressed', 'true')
                .siblings('.aiseo-social-platform-btn').removeClass('is-active').attr('aria-pressed', 'false');
            updateSocialCardLayout();
        });

        $metabox.find('#aiseo_twitter_card_type').on('change', updateSocialCardLayout);

        var ogFrame;
        $metabox.find('.aiseo-og-image-select').on('click', function (e) {
            e.preventDefault();
            if (typeof wp === 'undefined' || !wp.media) {
                showMetaboxNotice('Use the AISEO sidebar Social tab in the Block Editor to select an image.', 'info');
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
            ogFrame.on('select', function () {
                var attachment = ogFrame.state().get('selection').first().toJSON();
                var url = (attachment.sizes && attachment.sizes.medium) ? attachment.sizes.medium.url : attachment.url;
                $metabox.find('#aiseo_og_image').val(attachment.id).trigger('change');
                $metabox.find('.aiseo-og-preview-img').attr('src', url).show();
                $metabox.find('.aiseo-share-image').attr('src', url).removeAttr('hidden').show();
                $metabox.find('.aiseo-og-image-remove').prop('disabled', false);
            });
            ogFrame.open();
        });

        $metabox.find('.aiseo-og-image-remove').on('click', function (e) {
            e.preventDefault();
            $metabox.find('#aiseo_og_image').val('0').trigger('change');
            $metabox.find('.aiseo-og-preview-img').attr('src', '').hide();
            var $shareImg = $metabox.find('.aiseo-share-image');
            var fallbackImg = ($shareImg.attr('data-fallback-image') || '').trim();
            if (fallbackImg) {
                $shareImg.attr('src', fallbackImg).removeAttr('hidden').show();
            } else {
                $shareImg.attr('src', '').attr('hidden', 'hidden');
            }
            $(this).prop('disabled', true);
        });

        // -----------------------------------------------------------------
        // 6. Conditional Schema Groups, Dynamic FAQ Repeater & JSON-LD Preview
        // -----------------------------------------------------------------
        function updateSchemaVisibility() {
            var selectedType = ($metabox.find('#aiseo_schema_type').val() || 'auto').toLowerCase();
            $metabox.find('.aiseo-schema-group').each(function () {
                var target = ($(this).attr('data-schema-for') || '').toLowerCase();
                if (target === selectedType) {
                    $(this).removeAttr('hidden');
                } else {
                    $(this).attr('hidden', 'hidden');
                }
            });
            updateSchemaPreview();
        }

        function updateSchemaPreview() {
            var $pre = $metabox.find('.aiseo-schema-json-preview');
            if (!$pre.length) {
                return;
            }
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
            var selectedType = ($metabox.find('#aiseo_schema_type').val() || 'auto').toLowerCase();
            var rawTitle = $metabox.find('#aiseo_meta_title').val() || '';
            var headline = rawTitle ? expandVariables(rawTitle) : getEditorTitle();
            var rawDesc = $metabox.find('#aiseo_meta_description').val() || '';
            var description = rawDesc ? expandVariables(rawDesc) : ($metabox.find('#aiseo_meta_description').attr('data-fallback') || '');

            var mainNode = {
                '@type': typeMap[selectedType] || 'Article',
                headline: headline,
                description: description,
                url: $metaboxInner.attr('data-permalink') || ''
            };

            if (selectedType === 'event') {
                var evStart = ($metabox.find('#aiseo_event_start').val() || '').trim();
                var evLoc = ($metabox.find('#aiseo_event_location').val() || '').trim();
                if (evStart) { mainNode.startDate = evStart; }
                if (evLoc) { mainNode.location = { '@type': 'Place', name: evLoc }; }
            } else if (selectedType === 'jobposting') {
                var jLoc = ($metabox.find('#aiseo_job_location').val() || '').trim();
                var jType = ($metabox.find('#aiseo_job_type').val() || 'FULL_TIME').trim();
                var jThrough = ($metabox.find('#aiseo_job_through').val() || '').trim();
                mainNode.employmentType = jType;
                if (jLoc) { mainNode.jobLocation = { '@type': 'Place', name: jLoc }; }
                if (jThrough) { mainNode.validThrough = jThrough; }
            }

            var graph = [mainNode];
            var faqs = collectFaqsFromDom(false);
            if (faqs.length) {
                graph.push({
                    '@type': 'FAQPage',
                    mainEntity: faqs.map(function (item) {
                        return {
                            '@type': 'Question',
                            name: item.question,
                            acceptedAnswer: {
                                '@type': 'Answer',
                                text: item.answer
                            }
                        };
                    })
                });
            }

            $pre.text(JSON.stringify({ '@context': 'https://schema.org', '@graph': graph }, null, 2));
        }

        $metabox.find('#aiseo_schema_type, #aiseo_event_start, #aiseo_event_location, #aiseo_job_location, #aiseo_job_type, #aiseo_job_through').on('change input', updateSchemaVisibility);

        function renumberFaqRows() {
            $metabox.find('#aiseo-faq-rows .aiseo-faq-row').each(function (idx) {
                $(this).find('.aiseo-faq-row-head span').text('Question ' + (idx + 1));
            });
        }

        function createFaqRow(questionVal, answerVal) {
            var idx = $metabox.find('#aiseo-faq-rows .aiseo-faq-row').length;
            var row = document.createElement('div');
            row.className = 'aiseo-faq-row';

            var head = document.createElement('div');
            head.className = 'aiseo-faq-row-head';
            var labelSpan = document.createElement('span');
            labelSpan.textContent = 'Question ' + (idx + 1);
            var removeBtn = document.createElement('button');
            removeBtn.type = 'button';
            removeBtn.className = 'button-link aiseo-faq-remove';
            removeBtn.textContent = 'Remove';
            head.appendChild(labelSpan);
            head.appendChild(removeBtn);

            var qInput = document.createElement('input');
            qInput.type = 'text';
            qInput.name = 'aiseo_faq_question[]';
            qInput.className = 'large-text';
            qInput.placeholder = 'Question';
            qInput.value = questionVal || '';

            var aInput = document.createElement('textarea');
            aInput.name = 'aiseo_faq_answer[]';
            aInput.className = 'large-text';
            aInput.rows = 2;
            aInput.placeholder = 'Answer';
            aInput.value = answerVal || '';

            row.appendChild(head);
            row.appendChild(qInput);
            row.appendChild(aInput);
            return row;
        }

        $metabox.on('click', '.aiseo-faq-add', function () {
            var $container = $metabox.find('#aiseo-faq-rows');
            if ($container.find('.aiseo-faq-row').length >= 20) {
                showMetaboxNotice('Maximum of 20 FAQ items reached.', 'info');
                return;
            }
            $container.append(createFaqRow('', ''));
            renumberFaqRows();
        });

        $metabox.on('click', '.aiseo-faq-remove', function () {
            var $rows = $metabox.find('#aiseo-faq-rows .aiseo-faq-row');
            if ($rows.length <= 1) {
                $rows.find('input, textarea').val('');
            } else {
                $(this).closest('.aiseo-faq-row').remove();
                renumberFaqRows();
            }
            syncFaqsToStore();
            updateSchemaPreview();
        });

        $metabox.on('input', 'input[name="aiseo_faq_question[]"], textarea[name="aiseo_faq_answer[]"]', function () {
            syncFaqsToStore();
            updateSchemaPreview();
        });

        // -----------------------------------------------------------------
        // 7. Redirect 410 Target URL Visibility & Primary Category Filtering
        // -----------------------------------------------------------------
        function updateRedirectVisibility() {
            var $wrap = $metabox.find('.aiseo-redirect-target-wrap');
            if (!$wrap.length) {
                return;
            }
            var type = $metabox.find('#aiseo_redirect_type').val() || '';
            if (type === '410') {
                $wrap.attr('hidden', 'hidden');
            } else {
                $wrap.removeAttr('hidden');
            }
        }
        $metabox.find('#aiseo_redirect_type').on('change', updateRedirectVisibility);

        function filterPrimaryCategoryOptions(assignedIds) {
            var $select = $metabox.find('#aiseo_primary_category');
            if (!$select.length || !Array.isArray(assignedIds)) {
                return;
            }
            var allowed = {};
            for (var i = 0; i < assignedIds.length; i++) {
                allowed[String(assignedIds[i])] = true;
            }
            var hasAssigned = assignedIds.length > 0;
            var currentVal = String($select.val() || '');
            $select.find('option').each(function () {
                var val = String(this.value || '');
                if (val === '') {
                    this.hidden = false;
                    this.disabled = false;
                    return;
                }
                var show = !hasAssigned || Boolean(allowed[val]);
                this.hidden = !show;
                this.disabled = !show;
            });
            if (hasAssigned && currentVal && !allowed[currentVal]) {
                $select.val('').trigger('change');
            }
        }

        function refreshPrimaryCategoriesFromClassic() {
            var $checklist = $('#categorychecklist');
            if (!$checklist.length) {
                return;
            }
            var ids = [];
            $checklist.find('input[type="checkbox"]:checked').each(function () {
                var id = parseInt($(this).val(), 10);
                if (id) {
                    ids.push(id);
                }
            });
            filterPrimaryCategoryOptions(ids);
        }

        $('#categorychecklist').on('change', 'input[type="checkbox"]', refreshPrimaryCategoriesFromClassic);

        (function initPrimaryCategoryFilter() {
            var $select = $metabox.find('#aiseo_primary_category');
            if (!$select.length) {
                return;
            }
            if ($('#categorychecklist').length) {
                refreshPrimaryCategoriesFromClassic();
                return;
            }
            try {
                var initial = JSON.parse($select.attr('data-assigned-categories') || '[]');
                if (Array.isArray(initial) && initial.length) {
                    filterPrimaryCategoryOptions(initial);
                }
            } catch (ignore) {
                /* Keep default options. */
            }
        }());

        // -----------------------------------------------------------------
        // 8. AI Generate & Server Analyze AJAX Handlers (P0-07)
        // -----------------------------------------------------------------
        $metabox.find('.aiseo-generate-btn').on('click', function (e) {
            e.preventDefault();
            var btn = $(this);
            var field = btn.data('field');
            var input = field === 'keyword'
                ? $metabox.find('#aiseo_focus_keyword')
                : (field === 'title' ? $metabox.find('#aiseo_meta_title') : $metabox.find('#aiseo_meta_description'));

            var postId = $('#post_ID').val() || $metaboxInner.attr('data-post-id');
            if (!postId) {
                showMetaboxNotice('Please save a draft first before generating AI content.', 'info');
                return;
            }

            btn.prop('disabled', true).text('Generating...');

            $.ajax({
                url: cfg.ajaxUrl || window.ajaxurl,
                type: 'POST',
                data: {
                    action: 'aiseo_metabox_generate_' + field,
                    post_id: postId,
                    nonce: $metabox.find('#aiseo_metabox_nonce').val() || cfg.nonce || '',
                    content: getEditorHtml(),
                    focus_keyword: $metabox.find('#aiseo_focus_keyword').val() || ''
                },
                success: function (response) {
                    if (response && response.success) {
                        input.val(response.data).trigger('input');
                        showMetaboxNotice('Generated with AI. Review and save your post.', 'success');
                    } else {
                        showMetaboxNotice((response && response.data) || 'Failed to generate.', 'error');
                    }
                },
                error: function () {
                    showMetaboxNotice('Could not reach the server. Please try again.', 'error');
                },
                complete: function () {
                    btn.prop('disabled', false);
                    setButtonLabel(btn, 'dashicons-superhero-alt', 'Generate with AI');
                }
            });
        });

        $metabox.find('.aiseo-analyze-btn').on('click', function (e) {
            e.preventDefault();
            var btn = $(this);
            var postId = $('#post_ID').val() || $metaboxInner.attr('data-post-id');
            var resultsDiv = $metabox.find('.aiseo-analysis-results');

            if (!postId) {
                showMetaboxNotice('Please save a draft first before analyzing content.', 'info');
                return;
            }

            btn.prop('disabled', true).text('Analyzing...');
            resultsDiv.attr('hidden', 'hidden');

            $.ajax({
                url: cfg.ajaxUrl || window.ajaxurl,
                type: 'POST',
                data: {
                    action: 'aiseo_metabox_analyze_content',
                    post_id: postId,
                    nonce: $metabox.find('#aiseo_metabox_nonce').val() || cfg.nonce || '',
                    content: getEditorHtml(),
                    title: getEditorTitle(),
                    meta_title: expandVariables($metabox.find('#aiseo_meta_title').val() || ''),
                    meta_description: expandVariables($metabox.find('#aiseo_meta_description').val() || ''),
                    focus_keyword: $metabox.find('#aiseo_focus_keyword').val() || '',
                    additional_keywords: $metabox.find('#aiseo_additional_keywords').val() || '',
                    slug: getEditorSlug()
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var labels = {
                            title_length: 'SEO Title Length',
                            meta_description_length: 'Meta Description Length',
                            keyword_in_title: 'Keyword in Title',
                            keyword_in_description: 'Keyword in Description',
                            keyword_in_slug: 'Keyword in URL',
                            keyword_in_intro: 'Keyword in Introduction',
                            keyword_in_headings: 'Keyword in Headings',
                            keyword_density: 'Keyword Density',
                            keyword_in_image_alt: 'Keyword in Image Alt',
                            keyword_uniqueness: 'Focus Keyword Uniqueness',
                            additional_keywords: 'Secondary Keywords',
                            url_length: 'URL Length',
                            content_length: 'Content Length',
                            internal_links: 'Internal Links',
                            external_links: 'External Links',
                            images: 'Images & Alt Text',
                            readability: 'Readability',
                            paragraph_structure: 'Paragraph Structure',
                            sentence_length: 'Sentence Length',
                            passive_voice: 'Passive Voice',
                            transition_words: 'Transition Words',
                            subheading_distribution: 'Subheading Distribution'
                        };

                        var container = resultsDiv.find('.aiseo-analysis-content')[0];
                        if (container) {
                            var ul = document.createElement('ul');
                            ul.className = 'aiseo-analysis-list';

                            $.each(response.data.analyses || {}, function (key, analysis) {
                                var label = labels[key] || key;
                                var statusClass = analysis.status === 'good' ? 'good' : (analysis.status === 'ok' || analysis.status === 'warning' ? 'warning' : 'poor');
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
                        showMetaboxNotice((response && response.data) || 'Failed to analyze content.', 'error');
                    }
                },
                error: function () {
                    showMetaboxNotice('Could not reach the server. Please try again.', 'error');
                },
                complete: function () {
                    btn.prop('disabled', false);
                    setButtonLabel(btn, 'dashicons-chart-bar', 'Analyze Content');
                }
            });
        });

        // -----------------------------------------------------------------
        // 9. Unified 20-Check Live Content Analyzer Rendering (P1-02)
        // -----------------------------------------------------------------
        function buildCheckListItem(chk) {
            var status = chk.legacyStatus || (chk.status === 'pass' ? 'good' : (chk.status === 'fail' ? 'poor' : 'warning'));
            var iconName = status === 'good' ? 'yes-alt' : (status === 'poor' ? 'dismiss' : 'warning');

            var li = document.createElement('li');
            li.className = 'aiseo-check-' + status;

            var icon = document.createElement('span');
            icon.className = 'dashicons dashicons-' + iconName;
            icon.setAttribute('aria-hidden', 'true');
            li.appendChild(icon);

            var textWrap = document.createElement('span');
            var labelStrong = document.createElement('strong');
            labelStrong.textContent = chk.label + ': ';
            textWrap.appendChild(labelStrong);
            textWrap.appendChild(document.createTextNode(chk.message));
            li.appendChild(textWrap);

            return li;
        }

        function buildBadge(className, label) {
            var span = document.createElement('span');
            span.className = 'aiseo-check-badge ' + className;
            span.textContent = label;
            return span;
        }

        function renderBucketGroup(title, items) {
            var section = document.createElement('div');
            section.className = 'aiseo-check-bucket';

            var heading = document.createElement('h4');
            heading.className = 'aiseo-check-bucket-title';
            var issues = 0;
            for (var i = 0; i < items.length; i++) {
                if (items[i].status !== 'pass') {
                    issues++;
                }
            }
            heading.textContent = title + ' (' + (items.length - issues) + '/' + items.length + ')';
            section.appendChild(heading);

            var ul = document.createElement('ul');
            ul.className = 'aiseo-seo-checks aiseo-metabox-checks';
            for (var j = 0; j < items.length; j++) {
                ul.appendChild(buildCheckListItem(items[j]));
            }
            section.appendChild(ul);
            return section;
        }

        function queueKeywordUniquenessCheck() {
            clearTimeout(dupTimer);
            var rawKw = ($metabox.find('#aiseo_focus_keyword').val() || '').trim();
            if (!rawKw) {
                dupState = { keyword: '', count: null, postTitle: '' };
                queueLiveChecks();
                return;
            }
            var lowKw = rawKw.toLowerCase();
            if (lowKw === dupState.keyword && dupState.count !== null) {
                return;
            }
            dupState = { keyword: lowKw, count: null, postTitle: '' };
            var reqSeq = ++dupSeq;
            dupTimer = setTimeout(function () {
                var postId = $('#post_ID').val() || $metaboxInner.attr('data-post-id') || 0;
                $.ajax({
                    url: cfg.ajaxUrl || window.ajaxurl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_check_keyword_unique',
                        nonce: $metabox.find('#aiseo_metabox_nonce').val() || cfg.nonce || '',
                        post_id: postId,
                        focus_keyword: rawKw
                    },
                    success: function (response) {
                        if (reqSeq !== dupSeq || !response || !response.success || !response.data) {
                            return;
                        }
                        dupState = {
                            keyword: lowKw,
                            count: typeof response.data.count === 'number' ? response.data.count : null,
                            postTitle: String(response.data.first_post_title || '')
                        };
                        refreshLiveChecks();
                    }
                });
            }, 450);
        }

        function refreshLiveChecks() {
            if (!window.AISEOLiveAnalyzer || typeof window.AISEOLiveAnalyzer.analyze !== 'function') {
                return;
            }
            var rawMetaTitle = $metabox.find('#aiseo_meta_title').val() || '';
            var rawMetaDesc = $metabox.find('#aiseo_meta_description').val() || '';

            var result = window.AISEOLiveAnalyzer.analyze({
                title: getEditorTitle(),
                metaTitle: rawMetaTitle ? expandVariables(rawMetaTitle) : '',
                metaDescription: rawMetaDesc ? expandVariables(rawMetaDesc) : '',
                focusKeyword: ($metabox.find('#aiseo_focus_keyword').val() || '').trim(),
                secondaryKeywords: $metabox.find('#aiseo_additional_keywords').val() || '',
                slug: getEditorSlug(),
                contentHtml: getEditorHtml(),
                siteUrl: cfg.siteUrl || window.location.origin,
                duplicateKeywordCount: dupState.count,
                duplicatePostTitle: dupState.postTitle
            });

            // Update score ring (scoped to metabox)
            $metabox.find('.aiseo-score-ring-number').text(String(result.score));
            $metabox.find('.aiseo-score-stroke')
                .attr('stroke-dasharray', ((result.score / 100) * 188) + ' 188')
                .removeClass('aiseo-score-stroke-good aiseo-score-stroke-ok aiseo-score-stroke-poor')
                .addClass('aiseo-score-stroke-' + result.grade);
            $metabox.find('.aiseo-score-ring-copy p').text('Status: ' + result.grade.charAt(0).toUpperCase() + result.grade.slice(1));

            // Update header badge counts
            var badgesEl = $metabox.find('#aiseo-live-badges')[0];
            if (badgesEl) {
                badgesEl.replaceChildren(
                    buildBadge('aiseo-badge-pass', result.counts.pass + ' pass'),
                    buildBadge('aiseo-badge-warn', result.counts.warn + ' warn'),
                    buildBadge('aiseo-badge-fail', result.counts.fail + ' fail')
                );
            }

            // Render 3 grouped buckets inside SEO accordion
            var bucketsEl = $metabox.find('#aiseo-live-checks-buckets')[0];
            if (bucketsEl) {
                bucketsEl.replaceChildren(
                    renderBucketGroup('Basic SEO', result.groups.basic || []),
                    renderBucketGroup('Links & Media', result.groups.links_media || []),
                    renderBucketGroup('Readability', result.groups.readability || [])
                );
            }

            // Update Readability tab stats & list
            $metabox.find('.aiseo-readability-score strong').text('Flesch Reading Ease: ' + result.stats.flesch);
            var statsEl = $metabox.find('#aiseo-live-readability-stats')[0];
            if (statsEl) {
                var statItems = [
                    { label: 'Words', value: String(result.stats.words) },
                    { label: 'Read time', value: result.stats.readingMinutes + ' min' },
                    { label: 'Passive voice', value: result.stats.passivePct + '%' },
                    { label: 'Transitions', value: result.stats.transitionPct + '%' }
                ];
                var frag = document.createDocumentFragment();
                for (var s = 0; s < statItems.length; s++) {
                    var box = document.createElement('div');
                    box.className = 'aiseo-read-stat';
                    var valSpan = document.createElement('strong');
                    valSpan.textContent = statItems[s].value;
                    var lblSpan = document.createElement('span');
                    lblSpan.textContent = statItems[s].label;
                    box.appendChild(valSpan);
                    box.appendChild(lblSpan);
                    frag.appendChild(box);
                }
                statsEl.replaceChildren(frag);
            }

            var readListEl = $metabox.find('#aiseo-live-readability')[0];
            if (readListEl) {
                var readNodes = (result.groups.readability || []).map(buildCheckListItem);
                readListEl.replaceChildren.apply(readListEl, readNodes);
            }

            updateTitleAndDescMeters();
        }

        var liveTimer;
        function queueLiveChecks() {
            clearTimeout(liveTimer);
            liveTimer = setTimeout(refreshLiveChecks, 250);
        }

        $metabox.find('#aiseo_meta_title, #aiseo_meta_description, #aiseo_focus_keyword, #aiseo_additional_keywords').on('input', queueLiveChecks);
        $metabox.find('#aiseo_focus_keyword').on('input change', queueKeywordUniquenessCheck);
        $('#title, #content').on('input', queueLiveChecks);
        $(document).on('tinymce-editor-keyup', queueLiveChecks);

        // Subscribe to Gutenberg store for content, title, categories, AND meta sync
        if (window.wp && wp.data && typeof wp.data.subscribe === 'function') {
            var lastEditorContent = '';
            var lastEditorTitle = '';
            var lastCategoriesKey = '';
            var lastMetaRef = null;

            wp.data.subscribe(function () {
                try {
                    var editor = wp.data.select('core/editor');
                    if (!editor) {
                        return;
                    }
                    var nextMeta = editor.getEditedPostAttribute ? editor.getEditedPostAttribute('meta') : null;
                    if (nextMeta && nextMeta !== lastMetaRef) {
                        lastMetaRef = nextMeta;
                        syncFromStoreMeta(nextMeta);
                    }
                    var nextCats = editor.getEditedPostAttribute ? editor.getEditedPostAttribute('categories') : null;
                    if (Array.isArray(nextCats)) {
                        var catsKey = nextCats.join(',');
                        if (catsKey !== lastCategoriesKey) {
                            lastCategoriesKey = catsKey;
                            filterPrimaryCategoryOptions(nextCats);
                        }
                    }
                    var nextContent = editor.getEditedPostContent ? (editor.getEditedPostContent() || '') : '';
                    var nextTitle = editor.getEditedPostAttribute ? (editor.getEditedPostAttribute('title') || '') : '';
                    if (nextContent !== lastEditorContent || nextTitle !== lastEditorTitle) {
                        lastEditorContent = nextContent;
                        lastEditorTitle = nextTitle;
                        refreshSnippet();
                        queueLiveChecks();
                    }
                } catch (ignore) {
                    /* Block editor store not ready. */
                }
            });
        }

        // Initial render pass
        updateTitleAndDescMeters();
        refreshSnippet();
        updateSchemaVisibility();
        updateRedirectVisibility();
        updateSocialCardLayout();
        refreshLiveChecks();
    });
})(jQuery);

/**
 * SEO Tools tab.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    if (typeof aiseoAdmin === 'undefined') {
        return;
    }

    var i18n = window.aiseoSeoTools && aiseoSeoTools.i18n ? aiseoSeoTools.i18n : {};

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

    function noticeNode(type, message) {
        var safeType = (type === 'success' || type === 'warning' || type === 'info') ? type : 'error';
        return $('<div class="notice"></div>')
            .addClass('notice-' + safeType)
            .append($('<p></p>').text(String(message || '')));
    }

    $(function () {
        sessionStorage.removeItem('aiseo_nonce_refresh_attempted');

        // Debounced AJAX post search for sites with > 20 posts
        $(document).on('input', '.aiseo-post-search-input', function () {
            var $input = $(this);
            var query = ($input.val() || '').toString().trim();
            var prevTimer = $input.data('aiseo-search-timer');
            if (prevTimer) {
                window.clearTimeout(prevTimer);
            }

            var targetId = String($input.data('target') || $input.data('select') || '');
            var targetEl = targetId ? document.getElementById(targetId) : null;
            var $select = targetEl ? $(targetEl) : $input.closest('.aiseo-form-group').find('select').first();
            if (!$select.length) {
                return;
            }

            var timer = window.setTimeout(function () {
                $.ajax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_search_posts',
                        nonce: aiseoAdmin.nonce,
                        q: query,
                        search: query
                    },
                    success: function (response) {
                        if (!response || !response.success) {
                            return;
                        }
                        var items = [];
                        if (Array.isArray(response.data)) {
                            items = response.data;
                        } else if (response.data && Array.isArray(response.data.posts)) {
                            items = response.data.posts;
                        } else if (response.data && Array.isArray(response.data.items)) {
                            items = response.data.items;
                        }

                        var currentVal = String($select.val() || '');
                        var $placeholder = $select.find('option[value=""]').first().clone();
                        $select.empty();
                        if ($placeholder.length) {
                            $select.append($placeholder);
                        } else {
                            $select.append($('<option value=""></option>').text(text('selectPostOption', '-- Select a post --')));
                        }

                        $.each(items, function (i, post) {
                            var id = post.id || post.ID || '';
                            if (!id) {
                                return;
                            }
                            var title = post.title || post.post_title || text('untitled', 'Untitled');
                            var status = post.status || post.post_status || '';
                            var label = status ? (title + ' (' + status + ')') : title;
                            var $opt = $('<option></option>').attr('value', String(id)).text(label);
                            if (String(id) === currentVal) {
                                $opt.prop('selected', true);
                            }
                            $select.append($opt);
                        });
                    }
                });
            }, 250);

            $input.data('aiseo-search-timer', timer);
        });

        function renderMetaResult($results, node, isError) {
            var $alert = $results.find('.aiseo-alert').first();
            var $output = $results.find('#aiseo-meta-output');
            if (!$output.length) {
                if (!$alert.length) {
                    $alert = $('<div class="aiseo-alert"></div>').appendTo($results);
                }
                $output = $('<div id="aiseo-meta-output"></div>').appendTo($alert);
            }
            $alert.removeClass('aiseo-alert-success aiseo-alert-error').addClass(isError ? 'aiseo-alert-error' : 'aiseo-alert-success');
            $output.empty().append(node);
            $results.removeAttr('hidden').show();
        }

        $('.aiseo-generate-meta').on('click', function () {
            var btn = $(this);
            var field = String(btn.data('field') || '');
            var postId = $('#aiseo-meta-post-select').val();
            var $results = $('#aiseo-meta-results');
            if (!postId) {
                renderMetaResult($results, noticeNode('error', text('selectPost', 'Please select a post first')), true);
                return;
            }
            setBtn(btn, 'dashicons-update dashicons-spin', text('generating', 'Generating...'), true);
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_generate_' + field,
                    post_id: postId,
                    nonce: aiseoAdmin.nonce
                },
                success: function (response) {
                    if (response && response.success) {
                        var $frag = $(document.createDocumentFragment());
                        $frag.append($('<strong></strong>').text(field.toUpperCase() + ': '));
                        $frag.append(document.createTextNode(String(response.data == null ? '' : response.data)));
                        renderMetaResult($results, $frag, false);
                    } else {
                        renderMetaResult($results, noticeNode('error', String((response && response.data) || text('failed', 'Failed to generate'))), true);
                    }
                },
                error: function () {
                    renderMetaResult($results, noticeNode('error', text('connectionError', 'Connection error')), true);
                },
                complete: function () {
                    var icon = 'dashicons-edit';
                    var label = text('generateDescription', 'Generate Description');
                    if (field === 'title') {
                        label = text('generateTitle', 'Generate Title');
                    } else if (field === 'keyword') {
                        icon = 'dashicons-tag';
                        label = text('generateKeyword', 'Generate Keyword');
                    }
                    setBtn(btn, icon, label, false);
                }
            });
        });

        $('.aiseo-analyze-content').on('click', function () {
            var btn = $(this);
            var postId = $('#aiseo-analyze-post-select').val();
            if (!postId) {
                $('.aiseo-analysis-results').empty().append(noticeNode('error', text('selectPost', 'Please select a post first'))).removeAttr('hidden').show();
                return;
            }
            setBtn(btn, 'dashicons-update dashicons-spin', text('analyzing', 'Analyzing...'), true);
            $('.aiseo-analysis-results').hide();
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_analyze_content',
                    post_id: postId,
                    nonce: aiseoAdmin.nonce
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var wrap = $('<div class="aiseo-card"></div>');
                        wrap.append($('<h4></h4>').text(text('analysisResults', 'Analysis Results')));
                        var grid = $('<div class="aiseo-stat-grid"></div>');
                        if (typeof response.data.overall_score !== 'undefined') {
                            grid.append(
                                $('<div class="aiseo-stat-item"></div>')
                                    .append($('<div class="aiseo-stat-value"></div>').text(String(response.data.overall_score)))
                                    .append($('<div class="aiseo-stat-label"></div>').text(text('seoScore', 'SEO Score')))
                            );
                        }
                        var metricsSource = (response.data.analyses && typeof response.data.analyses === 'object')
                            ? response.data.analyses
                            : response.data;
                        $.each(metricsSource, function (key, value) {
                            if (key !== 'overall_score' && value && typeof value === 'object' && typeof value.score !== 'undefined') {
                                grid.append(
                                    $('<div class="aiseo-stat-item"></div>')
                                        .append($('<div class="aiseo-stat-value"></div>').text(String(value.score)))
                                        .append($('<div class="aiseo-stat-label"></div>').text(String(key).replace(/_/g, ' ')))
                                );
                            }
                        });
                        wrap.append(grid);
                        $('.aiseo-analysis-results').empty().append(wrap).removeAttr('hidden').show();
                    } else {
                        $('.aiseo-analysis-results').empty().append(noticeNode('error', String((response && response.data) || text('failedAnalyze', 'Failed to analyze')))).removeAttr('hidden').show();
                    }
                },
                error: function () {
                    $('.aiseo-analysis-results').empty().append(noticeNode('error', text('connectionError', 'Connection error'))).removeAttr('hidden').show();
                },
                complete: function () {
                    setBtn(btn, 'dashicons-chart-bar', text('analyzeContent', 'Analyze Content'), false);
                }
            });
        });

        $('.aiseo-get-linking').on('click', function () {
            var btn = $(this);
            var postId = $('#aiseo-linking-post-select').val();
            if (!postId) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('selectPost', 'Please select a post first'), 'warning');
                }
                return;
            }
            setBtn(btn, 'dashicons-update dashicons-spin', text('gettingSuggestions', 'Getting suggestions...'), true);
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_internal_linking',
                    post_id: postId,
                    nonce: aiseoAdmin.nonce
                },
                success: function (response) {
                    var box = $('#aiseo-linking-results').removeAttr('hidden').show().find('.aiseo-result-content').empty();
                    var suggestions = [];
                    if (response && response.success && response.data) {
                        if (Array.isArray(response.data)) {
                            suggestions = response.data;
                        } else if (response.data.suggestions && Array.isArray(response.data.suggestions)) {
                            suggestions = response.data.suggestions;
                        }
                    }
                    if (suggestions.length) {
                        var list = $('<ul class="aiseo-list-compact"></ul>');
                        $.each(suggestions, function (i, link) {
                            var title = link.post_title || link.title || text('untitled', 'Untitled');
                            var url = link.post_url || link.url || link.permalink || '';
                            var item = $('<li></li>');
                            if (url && isSafeUrl(url)) {
                                $('<a></a>').attr({ href: url, target: '_blank', rel: 'noopener noreferrer' }).text(title).appendTo(item);
                            } else {
                                item.text(title);
                            }
                            if (link.relevance_score) {
                                item.append(document.createTextNode(' (' + Math.round(link.relevance_score * 100) + '%)'));
                            }
                            if (link.reason || link.description) {
                                item.append(document.createTextNode(' — ' + String(link.reason || link.description)));
                            }
                            list.append(item);
                        });
                        box.append(list);
                    } else {
                        box.text(response && response.success ? text('noSuggestions', 'No suggestions found') : String((response && response.data) || text('failed', 'Failed to get suggestions')));
                    }
                },
                error: function () {
                    $('#aiseo-linking-results').removeAttr('hidden').show().find('.aiseo-result-content').text(text('connectionError', 'Connection error'));
                },
                complete: function () {
                    setBtn(btn, 'dashicons-admin-links', text('getLinking', 'Get Linking Suggestions'), false);
                }
            });
        });

        function getVariationsContent($results) {
            var $content = $results.find('.aiseo-result-content');
            if (!$content.length) {
                $content = $('<div class="aiseo-result-content"></div>').appendTo($results);
            }
            return $content;
        }

        function loadVariations(type, restoreLabel) {
            var postId = $('#aiseo-variations-post-select').val();
            var $results = $('#aiseo-variations-results');
            if (!postId) {
                getVariationsContent($results).empty().append(noticeNode('error', text('selectPost', 'Please select a post first')));
                $results.removeAttr('hidden').show();
                return false;
            }
            return {
                postId: postId,
                $results: $results,
                restoreLabel: restoreLabel,
                type: type
            };
        }

        function runVariations(btn, type, restoreLabel) {
            var ctx = loadVariations(type, restoreLabel);
            if (!ctx) {
                return;
            }
            setBtn(btn, 'dashicons-update dashicons-spin', text('generating', 'Generating...'), true);
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_meta_variations',
                    post_id: ctx.postId,
                    type: type,
                    nonce: aiseoAdmin.nonce
                },
                success: function (response) {
                    var $content = getVariationsContent(ctx.$results).empty();
                    if (response && response.success && response.data && Array.isArray(response.data) && response.data.length) {
                        var list = $('<ol></ol>');
                        $.each(response.data, function (i, variation) {
                            var value = variation.text || variation.title || variation.description || variation;
                            var length = variation.length || String(value).length;
                            var item = $('<li></li>');
                            $('<strong></strong>').text(String(value)).appendTo(item);
                            item.append(document.createTextNode(' (' + length + ' ' + text('characters', 'characters') + ')'));
                            list.append(item);
                        });
                        $content.append(list);
                        ctx.$results.removeAttr('hidden').show();
                    } else if (response && response.success) {
                        $content.append(noticeNode('warning', text('noVariations', 'No variations generated. Try a different post.')));
                        ctx.$results.removeAttr('hidden').show();
                    } else {
                        $content.append(noticeNode('error', String((response && response.data) || text('failed', 'Failed to generate variations'))));
                        ctx.$results.removeAttr('hidden').show();
                    }
                },
                error: function () {
                    getVariationsContent(ctx.$results).empty().append(noticeNode('error', text('connectionError', 'Connection error')));
                    ctx.$results.removeAttr('hidden').show();
                },
                complete: function () {
                    setBtn(btn, 'dashicons-admin-page', restoreLabel, false);
                }
            });
        }

        $('.aiseo-get-title-variations').on('click', function () {
            runVariations($(this), 'title', text('generateTitleVariations', 'Generate Title Variations'));
        });
        $('.aiseo-get-desc-variations').on('click', function () {
            runVariations($(this), 'description', text('generateDescVariations', 'Generate Description Variations'));
        });
    });
})(jQuery);

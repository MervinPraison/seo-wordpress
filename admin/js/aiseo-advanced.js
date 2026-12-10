/**
 * Advanced tab.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    if (typeof aiseoAdmin === 'undefined') {
        return;
    }

    var i18n = window.aiseoAdvanced && aiseoAdvanced.i18n ? aiseoAdvanced.i18n : {};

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

    function escapeHtmlString(value) {
        return String(value == null ? '' : value)
            .replace(/&/g, '&amp;')
            .replace(/</g, '&lt;')
            .replace(/>/g, '&gt;')
            .replace(/"/g, '&quot;')
            .replace(/'/g, '&#39;');
    }

    function buildErrorNotice(message) {
        return $('<div class="notice notice-error"></div>')
            .append($('<p></p>').text(String(message || text('error', 'Error'))));
    }

    $(function () {
        $('#aiseo-research-keyword').on('click', function () {
            var $btn = $(this);
            var keyword = ($('#aiseo-keyword-input').val() || '').toString().trim();
            var $resultDiv = $btn.parent().nextAll('.aiseo-keyword-results').first();
            if (!$resultDiv.length) {
                $resultDiv = $('<div class="aiseo-result-box aiseo-keyword-results"></div>').insertAfter($btn.parent());
            }
            if (!keyword) {
                $resultDiv.empty().append($('<p class="aiseo-index-warn"></p>').text(text('enterKeyword', 'Please enter a keyword'))).removeAttr('hidden').show();
                return;
            }
            setBtn($btn, 'dashicons-update dashicons-spin', text('researching', 'Researching...'), true);
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_keyword_research',
                    nonce: aiseoAdmin.nonce,
                    keyword: keyword
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var wrap = $('<div class="aiseo-callout"></div>');
                        wrap.append($('<h4></h4>').text(text('suggestionsFor', 'Keyword Suggestions for:') + ' ' + (response.data.keyword || keyword)));
                        var list = $('<ul class="aiseo-list-compact"></ul>');
                        $.each(response.data.suggestions || [], function (i, kw) {
                            list.append($('<li></li>').text(typeof kw === 'string' ? kw : (kw.keyword || kw.text || JSON.stringify(kw))));
                        });
                        wrap.append(list);
                        $resultDiv.empty().append(wrap).removeAttr('hidden').show();
                    } else {
                        $resultDiv.empty().append($('<p class="aiseo-index-warn"></p>').text(String((response && response.data) || text('error', 'Error')))).removeAttr('hidden').show();
                    }
                },
                error: function () {
                    $resultDiv.empty().append($('<p class="aiseo-index-warn"></p>').text(text('connectionError', 'Connection error'))).removeAttr('hidden').show();
                },
                complete: function () {
                    setBtn($btn, 'dashicons-search', text('researchKeyword', 'Research Keyword'), false);
                }
            });
        });

        $('#aiseo-generate-report').on('click', function () {
            var $btn = $(this);
            var $resultDiv = $('#aiseo-report-results');
            setBtn($btn, 'dashicons-update dashicons-spin', text('generating', 'Generating...'), true);
            $resultDiv.empty();
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_generate_report',
                    nonce: aiseoAdmin.nonce
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var data = response.data;
                        var $callout = $('<div class="aiseo-callout"></div>');
                        $callout.append($('<h3></h3>').text(text('reportTitle', 'SEO Report Generated')));

                        var $table = $('<table class="wp-list-table widefat"></table>');
                        var $thead = $('<thead></thead>').append(
                            $('<tr></tr>')
                                .append($('<th scope="col"></th>').text(text('metric', 'Metric')))
                                .append($('<th scope="col"></th>').text(text('value', 'Value')))
                        );
                        var $tbody = $('<tbody></tbody>');
                        var rows = [
                            [text('totalPosts', 'Total Published Posts'), data.total_posts],
                            [text('postsWithSeo', 'Posts with SEO Metadata'), data.posts_with_seo],
                            [text('postsAnalyzed', 'Posts Analyzed'), data.posts_analyzed],
                            [text('metadataGenerated', 'Metadata Generated'), data.metadata_generated],
                            [text('aiPosts', 'AI Posts Created'), data.ai_posts_created],
                            [text('apiRequests', 'API Requests'), data.api_requests]
                        ];
                        $.each(rows, function (i, pair) {
                            $tbody.append(
                                $('<tr></tr>')
                                    .append($('<td></td>').text(pair[0]))
                                    .append($('<td class="aiseo-num"></td>').text(String(pair[1] == null ? 0 : pair[1])))
                            );
                        });
                        $table.append($thead).append($tbody);
                        $callout.append($table);

                        if (Array.isArray(data.recent_scores) && data.recent_scores.length) {
                            $callout.append($('<h4 class="aiseo-mt-20"></h4>').text(text('recentScores', 'Recent Post Scores')));
                            var $scoresTable = $('<table class="wp-list-table widefat fixed striped"></table>');
                            $scoresTable.append(
                                $('<thead></thead>').append(
                                    $('<tr></tr>')
                                        .append($('<th scope="col"></th>').text(text('postTitle', 'Post Title')))
                                        .append($('<th scope="col"></th>').text(text('seoScore', 'SEO Score')))
                                )
                            );
                            var $scoresBody = $('<tbody></tbody>');
                            $.each(data.recent_scores, function (i, item) {
                                var scoreNum = parseInt(item && item.score, 10) || 0;
                                var badgeClass = scoreNum >= 80 ? 'aiseo-badge-success' : (scoreNum >= 50 ? 'aiseo-badge-warning' : 'aiseo-badge-error');
                                $scoresBody.append(
                                    $('<tr></tr>')
                                        .append($('<td></td>').text(String((item && item.title) || '')))
                                        .append(
                                            $('<td class="aiseo-num"></td>').append(
                                                $('<span class="aiseo-badge"></span>').addClass(badgeClass).text(scoreNum + '/100')
                                            )
                                        )
                                );
                            });
                            $scoresTable.append($scoresBody);
                            $callout.append($scoresTable);
                        }

                        $resultDiv.empty().append($callout).removeAttr('hidden').show();
                        $('#aiseo-download-pdf').data('report', data).prop('disabled', false);
                    } else {
                        $resultDiv.empty().append(buildErrorNotice((response && response.data) || text('error', 'Error'))).removeAttr('hidden').show();
                    }
                },
                error: function () {
                    $resultDiv.empty().append(buildErrorNotice(text('connectionError', 'Connection error'))).removeAttr('hidden').show();
                },
                complete: function () {
                    setBtn($btn, 'dashicons-chart-bar', text('generateReport', 'Generate Full Report'), false);
                }
            });
        });

        $('#aiseo-download-pdf').on('click', function () {
            var report = $(this).data('report');
            if (!report) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('noReport', 'No report data available'), 'warning');
                }
                return;
            }
            var parts = [
                '<!DOCTYPE html><html><head><meta charset="UTF-8"><title>AISEO Report</title></head><body>',
                '<h1>' + escapeHtmlString(text('reportHeading', 'AISEO SEO Report')) + '</h1>',
                '<p><strong>' + escapeHtmlString(text('generated', 'Generated')) + ':</strong> ' + escapeHtmlString(report.generated_at) + '</p>',
                '<table><tr><th>' + escapeHtmlString(text('metric', 'Metric')) + '</th><th>' + escapeHtmlString(text('value', 'Value')) + '</th></tr>',
                '<tr><td>' + escapeHtmlString(text('totalPosts', 'Total Published Posts')) + '</td><td>' + escapeHtmlString(report.total_posts == null ? 0 : report.total_posts) + '</td></tr>',
                '<tr><td>' + escapeHtmlString(text('postsWithSeo', 'Posts with SEO Metadata')) + '</td><td>' + escapeHtmlString(report.posts_with_seo == null ? 0 : report.posts_with_seo) + '</td></tr>',
                '<tr><td>' + escapeHtmlString(text('postsAnalyzed', 'Posts Analyzed')) + '</td><td>' + escapeHtmlString(report.posts_analyzed) + '</td></tr>',
                '<tr><td>' + escapeHtmlString(text('metadataGenerated', 'Metadata Generated')) + '</td><td>' + escapeHtmlString(report.metadata_generated) + '</td></tr>',
                '<tr><td>' + escapeHtmlString(text('aiPosts', 'AI Posts Created')) + '</td><td>' + escapeHtmlString(report.ai_posts_created) + '</td></tr>',
                '<tr><td>' + escapeHtmlString(text('apiRequests', 'API Requests')) + '</td><td>' + escapeHtmlString(report.api_requests) + '</td></tr></table>'
            ];
            if (Array.isArray(report.recent_scores) && report.recent_scores.length) {
                parts.push('<h2>' + escapeHtmlString(text('recentScores', 'Recent Post Scores')) + '</h2>');
                parts.push('<table><tr><th>' + escapeHtmlString(text('postTitle', 'Post Title')) + '</th><th>' + escapeHtmlString(text('seoScore', 'SEO Score')) + '</th></tr>');
                $.each(report.recent_scores, function (i, item) {
                    parts.push('<tr><td>' + escapeHtmlString(item.title) + '</td><td>' + escapeHtmlString(item.score) + '</td></tr>');
                });
                parts.push('</table>');
            }
            parts.push('</body></html>');

            var blob = new Blob([parts.join('')], { type: 'text/html' });
            var url = window.URL.createObjectURL(blob);
            var a = document.createElement('a');
            a.href = url;
            a.download = 'aiseo-report-' + Date.now() + '.html';
            document.body.appendChild(a);
            a.click();
            window.URL.revokeObjectURL(url);
            document.body.removeChild(a);
        });

        $('#aiseo-brief-form').on('submit', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $('#aiseo-generate-brief');
            var topic = ($form.find('[name="topic"]').val() || '').toString().trim();
            var keyword = $form.find('[name="keyword"]').val();
            if (!topic) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('enterTopic', 'Please enter a topic'), 'warning');
                }
                return;
            }
            setBtn($btn, 'dashicons-update dashicons-spin', text('generatingBrief', 'Generating Brief...'), true);
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_generate_brief',
                    topic: topic,
                    keyword: keyword,
                    nonce: aiseoAdmin.nonce
                },
                success: function (response) {
                    var $results = $('#aiseo-brief-results');
                    if (response && response.success && response.data) {
                        var brief = response.data;
                        var wrap = $('<div class="content-brief"></div>');
                        var rawLines = [];

                        if (brief.title) {
                            wrap.append($('<h3></h3>').text(String(brief.title)));
                            rawLines.push('## ' + String(brief.title));
                        }
                        if (Array.isArray(brief.keywords) && brief.keywords.length) {
                            wrap.append(
                                $('<p></p>')
                                    .append($('<strong></strong>').text(text('targetKeywords', 'Target keywords')))
                                    .append(document.createTextNode(': ' + brief.keywords.join(', ')))
                            );
                            rawLines.push(text('targetKeywords', 'Target keywords') + ': ' + brief.keywords.join(', '));
                        }
                        if (brief.word_count) {
                            wrap.append(
                                $('<p></p>')
                                    .append($('<strong></strong>').text(text('wordCount', 'Recommended word count')))
                                    .append(document.createTextNode(': ' + String(brief.word_count)))
                            );
                        }
                        if (Array.isArray(brief.structure) && brief.structure.length) {
                            var ol = $('<ol></ol>');
                            rawLines.push('### ' + text('structure', 'Content structure'));
                            $.each(brief.structure, function (i, section) {
                                var secText = typeof section === 'string' ? section : (section.title || section.heading || JSON.stringify(section));
                                ol.append($('<li></li>').text(secText));
                                rawLines.push((i + 1) + '. ' + secText);
                            });
                            wrap.append($('<p></p>').append($('<strong></strong>').text(text('structure', 'Content structure')))).append(ol);
                        }
                        if (Array.isArray(brief.key_topics) && brief.key_topics.length) {
                            var ul = $('<ul></ul>');
                            rawLines.push('### ' + text('keyTopics', 'Key topics'));
                            $.each(brief.key_topics, function (i, item) {
                                var itemStr = typeof item === 'string' ? item : (item.title || item.text || JSON.stringify(item));
                                ul.append($('<li></li>').text(itemStr));
                                rawLines.push('- ' + itemStr);
                            });
                            wrap.append($('<p></p>').append($('<strong></strong>').text(text('keyTopics', 'Key topics')))).append(ul);
                        }
                        if (brief.seo_tips) {
                            var tipsText = Array.isArray(brief.seo_tips) ? brief.seo_tips.join('; ') : String(brief.seo_tips);
                            wrap.append(
                                $('<p></p>')
                                    .append($('<strong></strong>').text(text('seoTips', 'SEO tips')))
                                    .append(document.createTextNode(': ' + tipsText))
                            );
                            rawLines.push(text('seoTips', 'SEO tips') + ': ' + tipsText);
                        }
                        $results.data('aiseo-raw-brief', rawLines.join('\n\n'));
                        $results.removeAttr('hidden').show().find('.aiseo-result-content').empty().append(wrap);
                        $('.aiseo-create-post-from-brief').removeAttr('hidden').show();
                    } else {
                        $results.removeAttr('hidden').show().find('.aiseo-result-content').text(String((response && response.data) || text('failedBrief', 'Failed to generate brief')));
                        $('.aiseo-create-post-from-brief').hide();
                    }
                },
                error: function () {
                    $('#aiseo-brief-results').removeAttr('hidden').show().find('.aiseo-result-content').text(text('connectionError', 'Connection error'));
                    $('.aiseo-create-post-from-brief').hide();
                },
                complete: function () {
                    setBtn($btn, 'dashicons-edit-page', text('generateBrief', 'Generate Content Brief'), false);
                }
            });
        });

        $('.aiseo-create-post-from-brief').on('click', function () {
            var $btn = $(this);
            var $results = $('#aiseo-brief-results');
            var briefContent = $results.data('aiseo-raw-brief') || $results.find('.aiseo-result-content').text().trim();
            var topic = ($('#aiseo-brief-form [name="topic"]').val() || '').toString().trim();
            if (!briefContent) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('noBrief', 'No brief content to create post from'), 'warning');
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
                    topic: topic || text('fromBrief', 'Generated from Content Brief'),
                    content: briefContent,
                    post_type: 'post',
                    length: 'medium'
                },
                success: function (response) {
                    if (response && response.success && response.data && response.data.edit_url) {
                        var $notice = $('<div class="notice notice-success"></div>');
                        var $p = $('<p></p>').append(document.createTextNode(text('postCreated', 'Post created. ')));
                        if (isSafeUrl(response.data.edit_url)) {
                            $p.append(
                                $('<a></a>')
                                    .attr({ href: response.data.edit_url, target: '_blank', rel: 'noopener noreferrer' })
                                    .text(text('editPost', 'Edit post'))
                            );
                        }
                        $notice.append($p);
                        $btn.after($notice);
                    } else {
                        $btn.after(buildErrorNotice((response && response.data) || text('error', 'Error')));
                    }
                },
                error: function () {
                    $btn.after(buildErrorNotice(text('connectionError', 'Connection error')));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-plus', text('createFromBrief', 'Create Post from Brief'), false);
                }
            });
        });
    });
})(jQuery);

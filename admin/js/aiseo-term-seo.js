/**
 * Category and tag SEO generate buttons.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    var cfg = window.aiseoTermSeo || {};
    var i18n = cfg.i18n || {};

    function text(key, fallback) {
        return i18n[key] || fallback;
    }

    $(function () {
        $(document).on('click', '#aiseo-suggest-term', function () {
            var $btn = $(this);
            var termId = parseInt($btn.attr('data-term-id'), 10);
            var needTitle = $btn.attr('data-need-title') === '1';
            var needDescription = $btn.attr('data-need-description') === '1';
            var label = $btn.text();
            var done = $btn.attr('data-done') || '';
            if (!termId || (!needTitle && !needDescription)) {
                return;
            }
            function request(field) {
                return $.ajax({
                    url: cfg.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_generate_term_seo',
                        nonce: cfg.nonce,
                        term_id: termId,
                        taxonomy: cfg.taxonomy || '',
                        field: field
                    }
                });
            }
            $btn.prop('disabled', true).text(text('generating', 'Generating...'));
            var titleChain = needTitle ? request('title') : $.Deferred().resolve({ skipped: true }).promise();
            titleChain.done(function (titleResponse) {
                if (needTitle && titleResponse && titleResponse.success) {
                    $('#aiseo_title').val(titleResponse.data);
                }
                var descChain = needDescription ? request('description') : $.Deferred().resolve({ skipped: true }).promise();
                descChain.done(function (descResponse) {
                    if (needDescription && descResponse && descResponse.success) {
                        $('#aiseo_description').val(descResponse.data);
                    }
                    var saved = (needTitle && titleResponse && titleResponse.success) || (needDescription && descResponse && descResponse.success);
                    if (saved && done) {
                        $btn.replaceWith($('<p></p>').text(done));
                        return;
                    }
                    $btn.siblings('.aiseo-term-notice').remove();
                    $btn.after($('<span class="aiseo-term-notice" role="alert"></span>').text(' ' + String((titleResponse && titleResponse.data) || (descResponse && descResponse.data) || text('failed', 'Failed to generate'))));
                    $btn.prop('disabled', false).text(label);
                }).fail(function () {
                    $btn.siblings('.aiseo-term-notice').remove();
                    $btn.after($('<span class="aiseo-term-notice" role="alert"></span>').text(' ' + text('connectionError', 'Connection error')));
                    $btn.prop('disabled', false).text(label);
                });
            }).fail(function () {
                $btn.siblings('.aiseo-term-notice').remove();
                $btn.after($('<span class="aiseo-term-notice" role="alert"></span>').text(' ' + text('connectionError', 'Connection error')));
                $btn.prop('disabled', false).text(label);
            });
        });

        $(document).on('click', '.aiseo-generate-term-seo', function () {
            var $btn = $(this);
            var field = $btn.data('field');
            var termId = parseInt($btn.data('term-id'), 10);
            if (!termId || (field !== 'title' && field !== 'description')) {
                return;
            }
            $btn.prop('disabled', true).text(text('generating', 'Generating...'));
            $.ajax({
                url: cfg.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_generate_term_seo',
                    nonce: cfg.nonce,
                    term_id: termId,
                    taxonomy: cfg.taxonomy || '',
                    field: field
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        var $field = field === 'title' ? $('#aiseo_title') : $('#aiseo_description');
                        $field.val(response.data);
                        $btn.siblings('.aiseo-term-notice').remove();
                    } else {
                        $btn.siblings('.aiseo-term-notice').remove();
                        $btn.after($('<span class="aiseo-term-notice" role="alert"></span>').text(' ' + String((response && response.data) || text('failed', 'Failed to generate'))));
                    }
                },
                error: function () {
                    $btn.siblings('.aiseo-term-notice').remove();
                    $btn.after($('<span class="aiseo-term-notice" role="alert"></span>').text(' ' + text('connectionError', 'Connection error')));
                },
                complete: function () {
                    var label = field === 'title' ? text('generateTitle', 'Generate title') : text('generateDescription', 'Generate description');
                    $btn.prop('disabled', false).text(label);
                }
            });
        });
    });
})(jQuery);

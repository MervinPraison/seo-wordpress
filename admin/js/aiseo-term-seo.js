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

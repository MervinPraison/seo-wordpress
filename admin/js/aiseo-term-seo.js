/**
 * Category, tag, and custom taxonomy SEO editor interactions.
 *
 * Handles AI generation (triggering live input updates), Desktop/Mobile SERP preview,
 * live character meters, and Open Graph image media picker.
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

    function updateMeter($input, $counter, $meter, min, max, hard) {
        if (!$input.length) {
            return;
        }
        var len = ($input.val() || '').length;
        $counter.find('.aiseo-current-count').text(String(len));

        var tone = '';
        if (len > 0) {
            if (len >= min && len <= max) {
                tone = 'is-good';
            } else if (len > hard) {
                tone = 'is-poor';
            } else {
                tone = 'is-warn';
            }
        }
        $counter.removeClass('is-good is-warn is-poor');
        if (tone) {
            $counter.addClass(tone);
        }
        if ($meter && $meter.length) {
            var pct = Math.min(100, Math.round((len / hard) * 100));
            $meter.css('width', pct + '%').removeClass('is-good is-warn is-poor');
            if (tone) {
                $meter.addClass(tone);
            }
        }
    }

    function refreshTermPreview() {
        var $box = $('.aiseo-term-seo-box');
        if (!$box.length) {
            return;
        }
        var $titleEl = $box.find('.aiseo-snippet-title');
        var $descEl = $box.find('.aiseo-snippet-description');
        var $urlEl = $box.find('.aiseo-snippet-url');

        var title = ($('#aiseo_title').val() || '').trim() || ($titleEl.attr('data-fallback') || '');
        var desc = ($('#aiseo_description').val() || '').trim() || ($descEl.attr('data-fallback') || '');
        var canonical = ($('#aiseo_canonical').val() || '').trim();

        $titleEl.text(title);
        $descEl.text(desc);
        if (canonical) {
            $urlEl.text(canonical.replace(/^https?:\/\//i, '').split('?')[0]);
        } else if ($urlEl.attr('data-default-url')) {
            $urlEl.text($urlEl.attr('data-default-url'));
        }
    }

    $(function () {
        // Desktop / Mobile SERP device toggle
        $(document).on('click', '.aiseo-term-seo-box .aiseo-device-btn', function () {
            var $btn = $(this);
            var device = $btn.data('device') === 'mobile' ? 'mobile' : 'desktop';
            $btn.addClass('is-active').attr('aria-pressed', 'true')
                .siblings('.aiseo-device-btn').removeClass('is-active').attr('aria-pressed', 'false');
            $('.aiseo-term-seo-box .aiseo-preview-content').attr('data-device', device);
        });

        // Live meters & SERP preview
        $('#aiseo_title').on('input', function () {
            updateMeter($(this), $('.aiseo-term-title-count'), $('.aiseo-term-title-meter'), 30, 60, 65);
            refreshTermPreview();
        }).trigger('input');

        $('#aiseo_description').on('input', function () {
            updateMeter($(this), $('.aiseo-term-desc-count'), $('.aiseo-term-desc-meter'), 120, 160, 170);
            refreshTermPreview();
        }).trigger('input');

        $('#aiseo_canonical').on('input', refreshTermPreview);

        // AI Generate buttons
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
                    $btn.siblings('.aiseo-term-notice').remove();
                    if (response && response.success && response.data) {
                        var $field = field === 'title' ? $('#aiseo_title') : $('#aiseo_description');
                        $field.val(response.data).trigger('input');
                        $btn.after(
                            $('<span class="aiseo-term-notice is-success" role="status"></span>')
                                .text(' ' + text('generated', 'Generated. Review and click Update to save.'))
                        );
                    } else {
                        $btn.after(
                            $('<span class="aiseo-term-notice is-error" role="alert"></span>')
                                .text(' ' + String((response && response.data) || text('failed', 'Failed to generate')))
                        );
                    }
                },
                error: function () {
                    $btn.siblings('.aiseo-term-notice').remove();
                    $btn.after(
                        $('<span class="aiseo-term-notice is-error" role="alert"></span>')
                            .text(' ' + text('connectionError', 'Connection error'))
                    );
                },
                complete: function () {
                    var label = field === 'title' ? text('generateTitle', 'Generate title') : text('generateDescription', 'Generate description');
                    $btn.prop('disabled', false).text(label);
                }
            });
        });

        // Open Graph image picker
        var termOgFrame;
        $(document).on('click', '.aiseo-term-og-select', function (e) {
            e.preventDefault();
            if (typeof wp === 'undefined' || !wp.media) {
                return;
            }
            if (termOgFrame) {
                termOgFrame.open();
                return;
            }
            termOgFrame = wp.media({
                title: text('selectImage', 'Select social image'),
                button: { text: text('useImage', 'Use this image') },
                library: { type: 'image' },
                multiple: false
            });
            termOgFrame.on('select', function () {
                var attachment = termOgFrame.state().get('selection').first().toJSON();
                var url = (attachment.sizes && attachment.sizes.medium) ? attachment.sizes.medium.url : attachment.url;
                $('#aiseo_term_og_image').val(attachment.id);
                $('.aiseo-term-og-preview').attr('src', url).show();
                $('.aiseo-term-og-remove').prop('disabled', false);
            });
            termOgFrame.open();
        });

        $(document).on('click', '.aiseo-term-og-remove', function (e) {
            e.preventDefault();
            $('#aiseo_term_og_image').val('0');
            $('.aiseo-term-og-preview').attr('src', '').hide();
            $(this).prop('disabled', true);
        });
    });
})(jQuery);

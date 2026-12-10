/**
 * AISEO Image SEO JavaScript
 *
 * @package AISEO
 * @since 1.1.0
 */

(function ($) {
    'use strict';

    if (typeof aiseoImageSeo === 'undefined' || !aiseoImageSeo.ajaxUrl || !aiseoImageSeo.nonce) {
        return;
    }

    var cancelBulk = false;

    $(document).ready(function () {
        // Select all checkbox
        $('#select-all-images').on('change', function () {
            $('.image-checkbox').prop('checked', $(this).prop('checked'));
            updateBulkButton();
        });

        // Individual checkbox
        $('.image-checkbox').on('change', function () {
            updateBulkButton();
            var total = $('.image-checkbox').length;
            var checked = $('.image-checkbox:checked').length;
            $('#select-all-images').prop('checked', total > 0 && total === checked);
        });

        // Generate single alt text
        $('.aiseo-generate-single-alt').on('click', function () {
            var button = $(this);
            var imageId = parseInt(button.data('image-id'), 10) || 0;
            var spinner = button.siblings('.spinner');
            var result = button.siblings('.alt-text-result');

            if (!imageId) {
                return;
            }

            button.prop('disabled', true);
            spinner.addClass('is-active');
            result.text('').removeClass('success error');

            $.ajax({
                url: aiseoImageSeo.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_image_generate_alt',
                    nonce: aiseoImageSeo.nonce,
                    image_id: imageId,
                    overwrite: false
                },
                success: function (response) {
                    if (response && response.success && response.data) {
                        result.text(String(response.data.alt_text || '')).addClass('success');
                        window.setTimeout(function () {
                            button.closest('tr').fadeOut(function () {
                                $(this).remove();
                                updateStats();
                                updateBulkButton();
                            });
                        }, 2000);
                    } else {
                        var errMsg = (response && response.data && response.data.message)
                            ? response.data.message
                            : ((aiseoImageSeo.strings && aiseoImageSeo.strings.error) || 'Error');
                        result.text(String(errMsg)).addClass('error');
                    }
                },
                error: function () {
                    result.text((aiseoImageSeo.strings && aiseoImageSeo.strings.error) || 'Error').addClass('error');
                },
                complete: function () {
                    button.prop('disabled', false);
                    spinner.removeClass('is-active');
                }
            });
        });

        // Bulk generate alt text
        $('#bulk-generate-alt').on('click', function () {
            var selectedIds = $('.image-checkbox:checked').map(function () {
                return parseInt($(this).val(), 10) || 0;
            }).get().filter(function (id) {
                return id > 0;
            });

            if (selectedIds.length === 0) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify('Please select images to process.', 'warning');
                }
                return;
            }

            cancelBulk = false;
            processBulkGeneration(selectedIds);
        });

        // Cancel bulk operation
        $('#cancel-bulk').on('click', function () {
            cancelBulk = true;
            $(this).prop('disabled', true).text('Cancelling...');
        });
    });

    function updateBulkButton() {
        var checked = $('.image-checkbox:checked').length;
        $('#bulk-generate-alt').prop('disabled', checked === 0);
        $('.selected-count').text(checked + ' selected');
    }

    function setProgress(pct) {
        var rounded = Math.max(0, Math.min(100, Math.round(pct)));
        $('.aiseo-progress-bar, .progress-bar').attr('aria-valuenow', String(rounded));
        $('.aiseo-progress-fill, .progress-fill').css('width', rounded + '%');
    }

    function processBulkGeneration(imageIds) {
        var total = imageIds.length;
        var processed = 0;
        var success = 0;
        var errors = 0;

        $('.aiseo-progress').removeAttr('hidden').show();
        $('.progress-text .total').text(total);
        $('.progress-text .current').text(0);
        setProgress(0);
        $('#cancel-bulk').prop('disabled', false).text('Cancel');

        $('.aiseo-missing-alt-section table').fadeTo(300, 0.3);
        $('.aiseo-inline-actions').fadeTo(300, 0.3);

        function processNext() {
            if (cancelBulk || processed >= total) {
                finishBulk(success, errors);
                return;
            }

            var safeId = parseInt(imageIds[processed], 10) || 0;
            if (!safeId) {
                processed += 1;
                processNext();
                return;
            }

            $.ajax({
                url: aiseoImageSeo.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_image_generate_alt',
                    nonce: aiseoImageSeo.nonce,
                    image_id: safeId,
                    overwrite: false
                },
                success: function (response) {
                    if (response && response.success) {
                        success += 1;
                        $('tr[data-image-id]').filter(function () {
                            return parseInt($(this).attr('data-image-id'), 10) === safeId;
                        }).fadeOut();
                    } else {
                        errors += 1;
                    }
                },
                error: function () {
                    errors += 1;
                },
                complete: function () {
                    processed += 1;
                    var percentage = (processed / total) * 100;
                    setProgress(percentage);
                    $('.progress-text .current').text(processed);
                    window.setTimeout(processNext, 2000);
                }
            });
        }

        processNext();
    }

    function finishBulk(success, errors) {
        $('.aiseo-progress').attr('hidden', 'hidden').hide();
        $('.aiseo-missing-alt-section table').fadeTo(300, 1);
        $('.aiseo-inline-actions').fadeTo(300, 1);

        var message = 'Completed: ' + success + ' successful';
        if (errors > 0) {
            message += ', ' + errors + ' errors';
        }

        if (typeof window.aiseoNotify === 'function') {
            window.aiseoNotify(message, errors > 0 ? 'warning' : 'success');
        }

        window.setTimeout(function () {
            window.location.reload();
        }, 1200);
    }

    function updateStats() {
        var $missingEl = $('[data-aiseo-missing-alt-count]').first();
        var nextMissing = 0;

        if ($missingEl.length) {
            var rawMissing = $missingEl.attr('data-aiseo-missing-alt-count');
            var curMissing = parseInt(rawMissing, 10);
            if (isNaN(curMissing)) {
                curMissing = parseInt(String($missingEl.text() || '0').replace(/[^0-9]/g, ''), 10) || 0;
            }
            nextMissing = Math.max(0, curMissing - 1);
            $missingEl
                .attr('data-aiseo-missing-alt-count', String(nextMissing))
                .text(nextMissing.toLocaleString());
            if (nextMissing === 0) {
                $missingEl.closest('.aiseo-kpi-card').removeClass('is-warn').addClass('is-good');
            }
        } else {
            nextMissing = $('.image-checkbox').length;
            $('.aiseo-kpi-card.is-warn .aiseo-kpi-value').text(String(nextMissing));
        }

        var $kpiCards = $('.aiseo-kpi-grid .aiseo-kpi-card');
        if ($kpiCards.length >= 3) {
            var $aiValueEl = $kpiCards.eq(2).find('.aiseo-kpi-value');
            if ($aiValueEl.length) {
                var curAi = parseInt(String($aiValueEl.text() || '0').replace(/[^0-9]/g, ''), 10) || 0;
                $aiValueEl.text((curAi + 1).toLocaleString());
            }

            var $totalValueEl = $kpiCards.eq(0).find('.aiseo-kpi-value');
            var $coverageBadge = $('.aiseo-page-intro-stat .aiseo-badge').first();
            if ($totalValueEl.length && $coverageBadge.length) {
                var totalImages = parseInt(String($totalValueEl.text() || '0').replace(/[^0-9]/g, ''), 10) || 0;
                var covered = Math.max(0, totalImages - nextMissing);
                var pct = totalImages > 0 ? Math.round((covered / totalImages) * 100) : 100;
                var badgeText = String($coverageBadge.text() || '');
                if (/\d+%/.test(badgeText)) {
                    $coverageBadge.text(badgeText.replace(/\d+%/, pct + '%'));
                }
                $coverageBadge
                    .removeClass('aiseo-badge-success aiseo-badge-warning aiseo-badge-error')
                    .addClass(pct >= 90 ? 'aiseo-badge-success' : (pct >= 60 ? 'aiseo-badge-warning' : 'aiseo-badge-error'));
            }
        }
    }
})(jQuery);

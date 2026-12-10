/**
 * AISEO Image SEO JavaScript
 * 
 * @package AISEO
 * @since 1.1.0
 */

(function($) {
    'use strict';
    
    // Check if required variables are defined
    if (typeof aiseoImageSeo === 'undefined') {
        console.error('AISEO Image SEO: aiseoImageSeo is not defined! Script localization failed.');
        return;
    }
    
    if (!aiseoImageSeo.ajaxUrl) {
        console.error('AISEO Image SEO: ajaxUrl is not defined!');
        return;
    }
    
    if (!aiseoImageSeo.nonce) {
        console.error('AISEO Image SEO: nonce is not defined!');
        return;
    }
    
    
    let cancelBulk = false;
    
    $(document).ready(function() {
        
        // Select all checkbox
        $('#select-all-images').on('change', function() {
            $('.image-checkbox').prop('checked', $(this).prop('checked'));
            updateBulkButton();
        });
        
        // Individual checkbox
        $('.image-checkbox').on('change', function() {
            updateBulkButton();
            
            // Update select all checkbox
            const total = $('.image-checkbox').length;
            const checked = $('.image-checkbox:checked').length;
            $('#select-all-images').prop('checked', total === checked);
        });
        
        // Generate single alt text
        $('.aiseo-generate-single-alt').on('click', function() {
            const button = $(this);
            const imageId = button.data('image-id');
            const spinner = button.siblings('.spinner');
            const result = button.siblings('.alt-text-result');
            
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
                success: function(response) {
                    if (response.success) {
                        result.text(response.data.alt_text).addClass('success');
                        
                        // Remove row after 2 seconds
                        setTimeout(function() {
                            button.closest('tr').fadeOut(function() {
                                $(this).remove();
                                updateStats();
                            });
                        }, 2000);
                    } else {
                        result.text(response.data.message).addClass('error');
                    }
                },
                error: function() {
                    result.text(aiseoImageSeo.strings.error).addClass('error');
                },
                complete: function() {
                    button.prop('disabled', false);
                    spinner.removeClass('is-active');
                }
            });
        });
        
        // Bulk generate alt text
        $('#aiseo-fill-alt-from-name').on('click', function () {
            var $button = $(this);
            var label = $button.text();
            var anyFilled = false;
            $button.prop('disabled', true).text(aiseoImageSeo.strings.saving || 'Saving...');
            function run() {
                $.ajax({
                    url: aiseoImageSeo.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_fill_alt_from_name',
                        nonce: aiseoImageSeo.nonce
                    },
                    success: function (response) {
                        if (!response.success || !response.data) {
                            $button.prop('disabled', false).text(label);
                            return;
                        }
                        if (response.data.filled > 0) {
                            anyFilled = true;
                        }
                        if (response.data.more) {
                            run();
                            return;
                        }
                        if (anyFilled) {
                            window.location.reload();
                            return;
                        }
                        $button.text(aiseoImageSeo.strings.names || 'These image names cannot be used.');
                    },
                    error: function () {
                        $button.prop('disabled', false).text(label);
                    }
                });
            }
            run();
        });

        $('#aiseo-fill-missing-alt').on('click', function () {
            var $button = $(this);
            $button.prop('disabled', true);
            cancelBulk = false;
            var grandSuccess = 0;
            var grandErrors = 0;
            var seen = 0;
            var overall = parseInt($button.attr('data-missing'), 10) || 0;

            function nextBatch() {
                $.ajax({
                    url: aiseoImageSeo.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_get_missing_alt',
                        nonce: aiseoImageSeo.nonce,
                        per_page: 20,
                        ids_only: 1
                    },
                    success: function (response) {
                        var images = response && response.success && response.data ? response.data.images : [];
                        var ids = [];
                        if (images && images.length) {
                            for (var i = 0; i < images.length; i++) {
                                if (images[i] && images[i].ID) {
                                    ids.push(images[i].ID);
                                }
                            }
                        }
                        if (!ids.length || cancelBulk) {
                            finishBulk(grandSuccess, grandErrors, grandSuccess + grandErrors);
                            return;
                        }
                        processBulkGeneration(ids, function (success, errors) {
                            grandSuccess += success;
                            grandErrors += errors;
                            seen += ids.length;
                            if (cancelBulk || success === 0 || ids.length < 20) {
                                finishBulk(grandSuccess, grandErrors, grandSuccess + grandErrors);
                                return;
                            }
                            nextBatch();
                        }, seen, overall);
                    },
                    error: function () {
                        finishBulk(grandSuccess, grandErrors, grandSuccess + grandErrors);
                    }
                });
            }

            nextBatch();
        });

        $('#bulk-generate-alt').on('click', function() {
            const selectedIds = $('.image-checkbox:checked').map(function() {
                return $(this).val();
            }).get();
            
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
        $('#cancel-bulk').on('click', function() {
            cancelBulk = true;
            $(this).prop('disabled', true).text('Cancelling...');
        });
    });
    
    /**
     * Update bulk action button state
     */
    function updateBulkButton() {
        const checked = $('.image-checkbox:checked').length;
        $('#bulk-generate-alt').prop('disabled', checked === 0);
        $('.selected-count').text(checked + ' selected');
    }
    
    /**
     * Process bulk alt text generation
     */
    function processBulkGeneration(imageIds, done, already, overall) {
        const batch = imageIds.length;
        const start = already || 0;
        const total = overall || batch;
        let processed = 0;
        let success = 0;
        let errors = 0;
        
        // Show progress bar. Later batches keep the count already on screen.
        $('.aiseo-progress').removeAttr('hidden').show();
        if (!start) {
            $('.progress-text .total').text(total);
            $('.progress-text .current').text(0);
            $('.progress-fill').css('width', '0%');
        }
        $('#cancel-bulk').prop('disabled', false).text('Cancel');
        
        // Hide table
        $('.aiseo-missing-alt-section table').fadeTo(300, 0.3);
        $('.bulk-actions-bar').fadeTo(300, 0.3);
        
        function processNext() {
            if (cancelBulk || processed >= batch) {
                if (typeof done === 'function') {
                    done(success, errors, total);
                } else {
                    finishBulk(success, errors, total);
                }
                return;
            }
            
            const imageId = imageIds[processed];
            
            $.ajax({
                url: aiseoImageSeo.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_image_generate_alt',
                    nonce: aiseoImageSeo.nonce,
                    image_id: imageId,
                    overwrite: false
                },
                success: function(response) {
                    if (response.success) {
                        success++;
                        // Remove row
                        $('tr[data-image-id="' + imageId + '"]').fadeOut();
                    } else {
                        errors++;
                    }
                },
                error: function() {
                    errors++;
                },
                complete: function() {
                    processed++;
                    
                    // Update progress
                    const soFar = start + processed;
                    const percentage = total ? (soFar / total) * 100 : 0;
                    $('.progress-fill').css('width', percentage + '%');
                    $('.progress-text .current').text(soFar);
                    
                    processNext();
                }
            });
        }
        
        processNext();
    }
    
    /**
     * Finish bulk operation
     */
    function finishBulk(success, errors, total) {
        $('.aiseo-progress').attr('hidden', 'hidden').hide();
        $('.aiseo-missing-alt-section table').fadeTo(300, 1);
        $('.bulk-actions-bar').fadeTo(300, 1);
        
        let message = `Completed: ${success} successful`;
        if (errors > 0) {
            message += `, ${errors} errors`;
        }
        
        if (typeof window.aiseoNotify === 'function') {
            window.aiseoNotify(message, errors > 0 ? 'warning' : 'success');
        }
        
        // Reload page to update stats
        setTimeout(function() { location.reload(); }, 1200);
    }
    
    /**
     * Update statistics
     */
    function updateStats() {
        const remaining = $('.image-checkbox').length;
        $('.stat-number.warning').text(remaining);
    }
    
})(jQuery);

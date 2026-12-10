/**
 * Populate Quick Edit fields from list-table data and update live char counters.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    if (typeof inlineEditPost === 'undefined') {
        return;
    }

    function updateCounter($counter, len, min, max, hard) {
        if (!$counter.length) {
            return;
        }
        $counter.text(len + ' / ' + max);
        $counter.removeClass('is-good is-warn is-poor');
        if (len > 0) {
            if (len >= min && len <= max) {
                $counter.addClass('is-good');
            } else if (len > hard) {
                $counter.addClass('is-poor');
            } else {
                $counter.addClass('is-warn');
            }
        }
    }

    $(document).on('input', 'input[name="aiseo_qe_title"]', function () {
        var $field = $(this);
        var len = ($field.val() || '').length;
        updateCounter($field.siblings('.aiseo-qe-title-counter'), len, 30, 60, 65);
    });

    $(document).on('input', 'textarea[name="aiseo_qe_description"]', function () {
        var $field = $(this);
        var len = ($field.val() || '').length;
        updateCounter($field.siblings('.aiseo-qe-desc-counter'), len, 120, 160, 170);
    });

    var originalEdit = inlineEditPost.edit;

    inlineEditPost.edit = function (id) {
        originalEdit.apply(this, arguments);

        var postId = 0;
        if (typeof id === 'object') {
            postId = parseInt(this.getId(id), 10);
        } else {
            postId = parseInt(id, 10);
        }
        if (!postId) {
            return;
        }

        var $row = $('#post-' + postId);
        var $data = $row.find('.aiseo-qe-data').first();
        if (!$data.length) {
            return;
        }

        var $edit = $('#edit-' + postId);
        var $title = $edit.find('input[name="aiseo_qe_title"]');
        var $desc = $edit.find('textarea[name="aiseo_qe_description"]');

        $title.val($data.attr('data-title') || '').trigger('input');
        $desc.val($data.attr('data-description') || '').trigger('input');
        $edit.find('input[name="aiseo_qe_keyword"]').val($data.attr('data-keyword') || '');
        $edit.find('input[name="aiseo_qe_noindex"]').prop('checked', $data.attr('data-noindex') === '1');
    };
})(jQuery);

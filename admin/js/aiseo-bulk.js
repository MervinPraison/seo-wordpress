/**
 * Bulk operations & inline spreadsheet editor tab.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    if (typeof aiseoAdmin === 'undefined') {
        return;
    }

    var i18n = window.aiseoBulk && aiseoBulk.i18n ? aiseoBulk.i18n : {};
    var bulkNonce = aiseoAdmin.nonce;
    var bulkResults = [];
    var sheetState = {
        page: 1,
        perPage: 25,
        totalPages: 1,
        total: 0,
        dirtyRows: {}
    };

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

    function getProgressStatusEl() {
        var $el = $('#aiseo-bulk-progress-status');
        if ($el.length) {
            return $el;
        }
        var $legacy = $('#aiseo-bulk-status');
        if ($legacy.length && !$legacy.is('select, input')) {
            return $legacy;
        }
        return $('#aiseo-bulk-progress p').first();
    }

    function setProgressStatus(message, isWarn, isBold) {
        var $el = getProgressStatusEl();
        if (!$el.length) {
            return;
        }
        $el.empty();
        if (isWarn) {
            $el.append($('<span class="aiseo-index-warn"></span>').text(String(message || '')));
        } else if (isBold) {
            $el.append($('<strong></strong>').text(String(message || '')));
        } else {
            $el.text(String(message || ''));
        }
    }

    function setProgressBar(percent) {
        var pct = Math.max(0, Math.min(100, Math.round(percent)));
        $('.aiseo-progress-bar').attr('aria-valuenow', String(pct));
        $('.aiseo-progress-fill').css('width', pct + '%').text(pct + '%');
    }

    function buildNotice(type, message) {
        var safeType = (type === 'success' || type === 'warning' || type === 'info') ? type : 'error';
        return $('<div class="notice"></div>')
            .addClass('notice-' + safeType)
            .append($('<p></p>').text(String(message || '')));
    }

    function refreshNonce(callback) {
        $.ajax({
            url: aiseoAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: aiseoAdmin.nonceRefreshAction,
                nonce: aiseoAdmin.refreshNonce
            },
            success: function (response) {
                if (response && response.success && response.data && response.data.nonce) {
                    bulkNonce = response.data.nonce;
                    aiseoAdmin.nonce = response.data.nonce;
                    if (callback) {
                        callback(true);
                    }
                } else if (callback) {
                    callback(false);
                }
            },
            error: function () {
                if (callback) {
                    callback(false);
                }
            }
        });
    }

    function updateSelectedCount() {
        var n = $('.aiseo-bulk-post:checked').length;
        var $counter = $('#aiseo-bulk-selected-count');
        if ($counter.length) {
            $counter.text(n + ' ' + text('selected', 'selected'));
        }
    }

    function renderSaveAllButton(saving) {
        var $btn = $('#aiseo-bulk-save-all');
        if (!$btn.length) {
            return;
        }
        var count = Object.keys(sheetState.dirtyRows).length;
        var el = $btn[0];
        el.textContent = '';

        var icon = document.createElement('span');
        icon.className = saving ? 'dashicons dashicons-update dashicons-spin' : 'dashicons dashicons-saved';
        icon.setAttribute('aria-hidden', 'true');
        el.appendChild(icon);
        el.appendChild(document.createTextNode(' '));

        if (saving) {
            el.appendChild(document.createTextNode(text('saving', 'Saving...')));
            $btn.prop('disabled', true);
            return;
        }

        el.appendChild(document.createTextNode(text('saveAllModified', 'Save All Modified') + ' ('));
        var countSpan = document.createElement('span');
        countSpan.id = 'aiseo-bulk-dirty-count';
        countSpan.textContent = String(count);
        el.appendChild(countSpan);
        el.appendChild(document.createTextNode(')'));
        $btn.prop('disabled', count === 0);
    }

    function updateDirtyUI() {
        var count = Object.keys(sheetState.dirtyRows).length;
        var $dirtyEl = $('#aiseo-bulk-dirty-count');
        if ($dirtyEl.length) {
            $dirtyEl.text(String(count));
            $('#aiseo-bulk-save-all').prop('disabled', count === 0);
        } else {
            renderSaveAllButton(false);
        }
    }

    function updateRowMeter($input) {
        var val = String($input.val() || '');
        var $meter = $input.siblings('.aiseo-bulk-char-count, .aiseo-sheet-meter');
        if (!$meter.length) {
            return;
        }
        var max = parseInt($meter.attr('data-max') || $input.data('max'), 10) ||
            ($input.hasClass('aiseo-bulk-field-title') ? 60 : 160);
        var minGood = max <= 70 ? 45 : 120;
        var len = val.length;
        $meter.text(len + '/' + max).removeClass('is-good is-warn is-poor is-over');
        if (len === 0) {
            return;
        }
        if (len > max) {
            $meter.addClass('is-poor is-over');
        } else if (len >= minGood) {
            $meter.addClass('is-good');
        } else {
            $meter.addClass('is-warn');
        }
    }

    function syncRowDirty($row) {
        var postId = String($row.attr('data-post-id') || '');
        if (!postId) {
            return;
        }
        var $title = $row.find('.aiseo-bulk-field-title');
        var $desc = $row.find('.aiseo-bulk-field-description');
        var $kw = $row.find('.aiseo-bulk-field-keyword');
        var origTitle = String($title.attr('data-original') || '');
        var origDesc = String($desc.attr('data-original') || '');
        var origKw = String($kw.attr('data-original') || '');

        var curTitle = String($title.val() || '');
        var curDesc = String($desc.val() || '');
        var curKw = String($kw.val() || '');

        var dirty = (curTitle !== origTitle) || (curDesc !== origDesc) || (curKw !== origKw);
        $row.toggleClass('is-dirty', dirty);

        var $statusCell = $row.find('.aiseo-bulk-row-status');
        if (dirty) {
            sheetState.dirtyRows[postId] = {
                post_id: parseInt(postId, 10),
                meta_title: curTitle,
                meta_description: curDesc,
                focus_keyword: curKw
            };
            if ($statusCell.length) {
                $statusCell.empty().append(
                    $('<span class="aiseo-badge aiseo-badge-warning"></span>').text(text('modified', 'Modified'))
                );
            }
        } else {
            delete sheetState.dirtyRows[postId];
            if ($statusCell.length) {
                $statusCell.empty().append(
                    $('<span class="aiseo-muted"></span>').text(text('saved', 'Saved'))
                );
            }
        }
        updateDirtyUI();
    }

    function buildSheetRow(item) {
        var postId = parseInt(item.ID || item.id || item.post_id, 10) || 0;
        var postTitle = String(item.post_title || item.title || text('untitled', '(no title)'));
        var postType = String(item.post_type || 'post');
        var postStatus = String(item.post_status || item.status || 'publish');
        var editLink = String(item.edit_link || item.edit_url || '');
        var origTitle = String(item.meta_title == null ? '' : item.meta_title);
        var origDesc = String(item.meta_description == null ? '' : item.meta_description);
        var origKw = String(item.focus_keyword == null ? '' : item.focus_keyword);
        var score = item.seo_score;

        var dirtyEntry = sheetState.dirtyRows[String(postId)];
        var curTitle = dirtyEntry ? dirtyEntry.meta_title : origTitle;
        var curDesc = dirtyEntry ? dirtyEntry.meta_description : origDesc;
        var curKw = dirtyEntry ? dirtyEntry.focus_keyword : origKw;

        var $tr = $('<tr></tr>').attr('data-post-id', String(postId));
        if (dirtyEntry) {
            $tr.addClass('is-dirty');
        }

        // Checkbox column
        $tr.append(
            $('<td></td>').append(
                $('<input type="checkbox" class="aiseo-bulk-post" />')
                    .attr('value', String(postId))
                    .attr('aria-label', postTitle)
            )
        );

        // Post title & meta column
        var $postTd = $('<td></td>');
        var $titleStrong = $('<strong class="aiseo-bulk-post-title"></strong>');
        if (editLink && isSafeUrl(editLink)) {
            $titleStrong.append($('<a></a>').attr('href', editLink).text(postTitle));
        } else {
            $titleStrong.text(postTitle);
        }
        $postTd.append($titleStrong);
        var statusLabel = postStatus.charAt(0).toUpperCase() + postStatus.slice(1);
        $postTd.append(
            $('<div class="aiseo-bulk-post-meta"></div>')
                .append($('<span class="aiseo-badge aiseo-badge-info"></span>').text(postType))
                .append(document.createTextNode(' '))
                .append($('<span class="aiseo-muted"></span>').text(statusLabel))
        );
        $tr.append($postTd);

        // SEO Title column
        var $titleTd = $('<td></td>');
        var $titleInput = $('<input type="text" class="aiseo-bulk-input aiseo-bulk-field-title" />')
            .attr({
                'data-post-id': String(postId),
                'data-field': 'meta_title',
                'data-original': origTitle,
                placeholder: postTitle,
                'aria-label': text('title', 'SEO Title') + ' — ' + postTitle
            })
            .val(curTitle);
        var $titleMeter = $('<span class="aiseo-meter-count aiseo-bulk-char-count" data-max="60"></span>');
        $titleTd.append($titleInput).append($titleMeter);
        $tr.append($titleTd);

        // Meta Description column
        var $descTd = $('<td></td>');
        var $descInput = $('<textarea rows="2" class="aiseo-bulk-input aiseo-bulk-field-description"></textarea>')
            .attr({
                'data-post-id': String(postId),
                'data-field': 'meta_description',
                'data-original': origDesc,
                placeholder: text('enterDesc', 'Enter meta description...'),
                'aria-label': text('description', 'Meta Description') + ' — ' + postTitle
            })
            .val(curDesc);
        var $descMeter = $('<span class="aiseo-meter-count aiseo-bulk-char-count" data-max="160"></span>');
        $descTd.append($descInput).append($descMeter);
        $tr.append($descTd);

        // Focus Keyword column
        var $kwTd = $('<td></td>');
        var $kwInput = $('<input type="text" class="aiseo-bulk-input aiseo-bulk-field-keyword" />')
            .attr({
                'data-post-id': String(postId),
                'data-field': 'focus_keyword',
                'data-original': origKw,
                placeholder: text('enterKeyword', 'Focus keyword...'),
                'aria-label': text('keyword', 'Focus Keyword') + ' — ' + postTitle
            })
            .val(curKw);
        $kwTd.append($kwInput);
        $tr.append($kwTd);

        // Status / AI Actions column
        var $actTd = $('<td class="aiseo-bulk-row-actions"></td>');
        var $statusSpan = $('<span class="aiseo-bulk-row-status"></span>');
        if (dirtyEntry) {
            $statusSpan.append($('<span class="aiseo-badge aiseo-badge-warning"></span>').text(text('modified', 'Modified')));
        } else if (score !== null && typeof score !== 'undefined' && !isNaN(Number(score))) {
            var numScore = parseInt(score, 10);
            var badgeClass = numScore >= 80 ? 'aiseo-badge-success' : (numScore >= 50 ? 'aiseo-badge-warning' : 'aiseo-badge-error');
            $statusSpan.append($('<span class="aiseo-badge"></span>').addClass(badgeClass).text(numScore + '/100'));
        } else {
            $statusSpan.append($('<span class="aiseo-muted"></span>').text(text('saved', 'Saved')));
        }
        $actTd.append($statusSpan);

        var $aiBtn = $('<button type="button" class="button button-small aiseo-bulk-row-ai"></button>')
            .attr('data-post-id', String(postId))
            .attr('title', text('generateRowAi', 'Generate SEO title and description with AI'));
        setBtn($aiBtn, 'dashicons-superhero-alt', text('aiFill', 'AI Fill'), false);
        $actTd.append($aiBtn);
        $tr.append($actTd);

        updateRowMeter($titleInput);
        updateRowMeter($descInput);

        return $tr;
    }

    function renderSheetPagination() {
        var $pag = $('#aiseo-bulk-pagination');
        if (!$pag.length) {
            return;
        }
        $pag.attr({
            'data-total': String(sheetState.total),
            'data-total-pages': String(sheetState.totalPages),
            'data-paged': String(sheetState.page)
        });
        $pag.empty();

        $pag.append(
            $('<span class="aiseo-muted aiseo-num"></span>').text(
                'Page ' + sheetState.page + ' ' + text('of', 'of') + ' ' + sheetState.totalPages + ' (' + sheetState.total + ' ' + text('items', 'items') + ')'
            )
        );

        if (sheetState.totalPages > 1) {
            var $actions = $('<div class="aiseo-inline-actions"></div>');
            var $prev = $('<button type="button" class="button button-small aiseo-bulk-page-btn"></button>')
                .attr('data-page', String(Math.max(1, sheetState.page - 1)))
                .prop('disabled', sheetState.page <= 1)
                .text('\u2039 ' + text('previous', 'Previous'));
            var $next = $('<button type="button" class="button button-small aiseo-bulk-page-btn"></button>')
                .attr('data-page', String(Math.min(sheetState.totalPages, sheetState.page + 1)))
                .prop('disabled', sheetState.page >= sheetState.totalPages)
                .text(text('next', 'Next') + ' \u203a');
            $actions.append($prev).append($next);
            $pag.append($actions);
        }
    }

    function loadBulkSheet(page) {
        var $tbody = $('#aiseo-bulk-table-body');
        if (!$tbody.length) {
            return;
        }
        sheetState.page = Math.max(1, parseInt(page, 10) || 1);

        $tbody.empty().append(
            $('<tr></tr>').append(
                $('<td colspan="6" class="aiseo-muted"></td>').text(text('loading', 'Loading posts...'))
            )
        );

        var searchVal = ($('#aiseo-bulk-search').val() || '').toString().trim();
        var postTypeVal = ($('#aiseo-bulk-post-type').val() || 'all').toString();
        var statusVal = $('#aiseo-bulk-status').is('select') ? String($('#aiseo-bulk-status').val() || 'any') : 'any';
        var filterVal = $('#aiseo-bulk-filter').is('select') ? String($('#aiseo-bulk-filter').val() || 'all') : 'all';

        $.ajax({
            url: aiseoAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aiseo_bulk_list_posts',
                nonce: bulkNonce,
                paged: sheetState.page,
                page: sheetState.page,
                per_page: sheetState.perPage,
                s: searchVal,
                search: searchVal,
                post_type: postTypeVal,
                post_status: statusVal,
                filter: filterVal
            },
            success: function (response) {
                $tbody.empty();
                if (!response || !response.success || !response.data) {
                    $tbody.append(
                        $('<tr></tr>').append(
                            $('<td colspan="6" class="aiseo-index-warn"></td>').text(
                                String((response && response.data) || text('loadError', 'Could not load posts.'))
                            )
                        )
                    );
                    return;
                }
                var data = response.data;
                var items = Array.isArray(data.items) ? data.items : (Array.isArray(data.posts) ? data.posts : []);
                sheetState.total = parseInt(data.total, 10) || items.length;
                sheetState.totalPages = Math.max(1, parseInt(data.total_pages || data.pages, 10) || 1);
                sheetState.page = parseInt(data.paged || data.page, 10) || sheetState.page;

                if (!items.length) {
                    $tbody.append(
                        $('<tr></tr>').append(
                            $('<td colspan="6" class="aiseo-muted"></td>').text(text('noPostsFound', 'No posts match the current filter.'))
                        )
                    );
                } else {
                    $.each(items, function (i, item) {
                        $tbody.append(buildSheetRow(item));
                    });
                }
                $('#aiseo-select-all-posts').prop('checked', false);
                updateSelectedCount();
                renderSheetPagination();
            },
            error: function () {
                $tbody.empty().append(
                    $('<tr></tr>').append(
                        $('<td colspan="6" class="aiseo-index-warn"></td>').text(text('connectionError', 'Connection error'))
                    )
                );
            }
        });
    }

    function bulkOperation(action, fieldType) {
        var selectedPosts = [];
        $('.aiseo-bulk-post:checked').each(function () {
            var $cb = $(this);
            var $tr = $cb.closest('tr');
            var title = $tr.length ? $tr.find('.aiseo-bulk-post-title').text().trim() : '';
            if (!title) {
                title = $cb.attr('aria-label') || $cb.parent().text().trim();
            }
            selectedPosts.push({
                id: $cb.val(),
                title: title
            });
        });

        if (selectedPosts.length === 0) {
            setProgressStatus(text('selectPosts', 'Please select at least one post'), true, false);
            $('#aiseo-bulk-progress').removeAttr('hidden').show();
            return;
        }

        $('#aiseo-bulk-generate-titles, #aiseo-bulk-generate-descriptions, #aiseo-bulk-analyze').prop('disabled', true).addClass('disabled');
        bulkResults = [];
        var currentIndex = 0;
        $('#aiseo-bulk-progress').removeAttr('hidden').show();
        $('#aiseo-bulk-results').attr('hidden', 'hidden').hide();
        setProgressBar(0);

        function processNext() {
            if (currentIndex >= selectedPosts.length) {
                displayResults(fieldType);
                return;
            }
            var post = selectedPosts[currentIndex];
            var progress = Math.round(((currentIndex + 1) / selectedPosts.length) * 100);
            setProgressBar(progress);
            setProgressStatus(
                text('processing', 'Processing') + ' ' + (currentIndex + 1) + ' ' + text('of', 'of') + ' ' + selectedPosts.length + ': ' + post.title,
                false,
                false
            );

            var retrying = false;

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: action,
                    post_id: post.id,
                    nonce: bulkNonce
                },
                success: function (response) {
                    sessionStorage.removeItem('aiseo_nonce_refresh_attempted');
                    if (response && response.success) {
                        bulkResults.push({
                            postId: post.id,
                            postTitle: post.title,
                            success: true,
                            generated: response.data,
                            fieldType: fieldType
                        });
                    } else {
                        bulkResults.push({
                            postId: post.id,
                            postTitle: post.title,
                            success: false,
                            error: (response && response.data) || text('unknownError', 'Unknown error')
                        });
                    }
                },
                error: function (xhr, status, error) {
                    if (xhr && xhr.status === 403 && xhr.responseText === '-1') {
                        if (!sessionStorage.getItem('aiseo_nonce_refresh_attempted')) {
                            sessionStorage.setItem('aiseo_nonce_refresh_attempted', '1');
                            retrying = true;
                            refreshNonce(function (ok) {
                                if (ok) {
                                    processNext();
                                } else {
                                    sessionStorage.removeItem('aiseo_nonce_refresh_attempted');
                                    bulkResults.push({
                                        postId: post.id,
                                        postTitle: post.title,
                                        success: false,
                                        error: text('sessionError', 'Session Error: Please log out and log back in to WordPress')
                                    });
                                    currentIndex += 1;
                                    processNext();
                                }
                            });
                            return;
                        }
                        sessionStorage.removeItem('aiseo_nonce_refresh_attempted');
                        bulkResults.push({
                            postId: post.id,
                            postTitle: post.title,
                            success: false,
                            error: text('sessionError', 'Session Error: Please log out and log back in to WordPress')
                        });
                    } else {
                        bulkResults.push({
                            postId: post.id,
                            postTitle: post.title,
                            success: false,
                            error: text('connectionError', 'Connection error') + ': ' + String(error || status || '')
                        });
                    }
                },
                complete: function () {
                    if (retrying) {
                        return;
                    }
                    currentIndex += 1;
                    processNext();
                }
            });
        }

        processNext();
    }

    function displayResults(fieldType) {
        var $list = $('#aiseo-results-list').empty();
        var isAnalysis = fieldType === 'analysis';
        var fieldLabel = fieldType === 'title'
            ? text('title', 'Title')
            : (fieldType === 'description'
                ? text('description', 'Description')
                : (fieldType === 'keyword' ? text('keyword', 'Keyword') : text('analysis', 'Analysis')));

        var $saveToolbar = $('#aiseo-bulk-results-actions');
        if (!$saveToolbar.length) {
            $saveToolbar = $('#aiseo-save-approved').closest('.aiseo-button-group');
        }
        if (isAnalysis) {
            $saveToolbar.attr('hidden', 'hidden').hide();
        } else {
            $saveToolbar.removeAttr('hidden').show();
        }

        if (!bulkResults.length) {
            $list.append(buildNotice('warning', text('noResults', 'No results to display.')));
        } else {
            $.each(bulkResults, function (i, result) {
                if (!result.success) {
                    var $errItem = $('<div class="aiseo-result-item is-error"></div>');
                    $errItem.append($('<strong></strong>').text(result.postTitle));
                    $errItem.append(document.createElement('br'));
                    $errItem.append(
                        $('<span class="aiseo-index-warn"></span>').text(
                            text('error', 'Error') + ': ' + String(result.error || text('unknownError', 'Unknown error'))
                        )
                    );
                    $list.append($errItem);
                    return;
                }

                if (isAnalysis) {
                    var $card = $('<div class="aiseo-result-item aiseo-analysis-card"></div>');
                    var data = result.generated && typeof result.generated === 'object' ? result.generated : {};
                    var score = parseInt(data.overall_score, 10) || 0;
                    var badgeClass = score >= 80 ? 'aiseo-badge-success' : (score >= 50 ? 'aiseo-badge-warning' : 'aiseo-badge-error');
                    var $head = $('<div class="aiseo-flex-between"></div>');
                    $head.append($('<strong></strong>').text(result.postTitle));
                    $head.append($('<span class="aiseo-badge"></span>').addClass(badgeClass).text(score + '/100'));
                    $card.append($head);

                    var metricsSource = (data.analyses && typeof data.analyses === 'object') ? data.analyses : data;
                    var $chips = $('<div class="aiseo-analysis-chips"></div>');
                    $.each(metricsSource, function (k, v) {
                        if (k !== 'overall_score' && v && typeof v === 'object' && typeof v.score !== 'undefined') {
                            $chips.append(
                                $('<span class="aiseo-badge"></span>').text(
                                    String(k).replace(/_/g, ' ') + ': ' + String(v.score)
                                )
                            );
                        }
                    });
                    if ($chips.children().length) {
                        $card.append($chips);
                    }
                    $list.append($card);
                    return;
                }

                var generatedText = '';
                if (typeof result.generated === 'string') {
                    generatedText = result.generated;
                } else if (result.generated && result.generated.title) {
                    generatedText = String(result.generated.title);
                } else if (result.generated && result.generated.description) {
                    generatedText = String(result.generated.description);
                } else if (result.generated && result.generated.keyword) {
                    generatedText = String(result.generated.keyword);
                } else if (result.generated && result.generated.content) {
                    generatedText = String(result.generated.content);
                } else if (result.generated && result.generated.text) {
                    generatedText = String(result.generated.text);
                }

                var $item = $('<div class="aiseo-result-item"></div>');
                var $label = $('<label class="aiseo-result-label"></label>');
                var $cb = $('<input type="checkbox" class="aiseo-approve-checkbox" checked />')
                    .data('post-id', result.postId)
                    .data('field', result.fieldType)
                    .data('value', generatedText);
                var $body = $('<div></div>');
                $body.append($('<strong></strong>').text(result.postTitle));
                $body.append(document.createElement('br'));
                $body.append($('<span class="aiseo-muted"></span>').text(text('newField', 'New') + ' ' + fieldLabel + ':'));
                $body.append(document.createElement('br'));
                $body.append($('<span class="aiseo-result-value"></span>').text(generatedText));
                $label.append($cb).append($body);
                $item.append($label);
                $list.append($item);
            });
        }

        $('#aiseo-bulk-results').removeAttr('hidden').show();
        setProgressStatus(
            isAnalysis
                ? text('analysisComplete', 'Analysis complete! Review scores below.')
                : text('complete', 'Complete! Review and approve changes below.'),
            false,
            true
        );
        $('#aiseo-bulk-generate-titles, #aiseo-bulk-generate-descriptions, #aiseo-bulk-analyze').prop('disabled', false).removeClass('disabled');
        var offset = $('#aiseo-bulk-results').offset();
        if (offset) {
            $('html, body').animate({ scrollTop: offset.top - 100 }, 400);
        }
    }

    $(function () {
        sessionStorage.removeItem('aiseo_nonce_refresh_attempted');

        // Inline Spreadsheet Bulk Editor wiring
        var $tbody = $('#aiseo-bulk-table-body');
        if ($tbody.length) {
            var $pag = $('#aiseo-bulk-pagination');
            if ($pag.length) {
                sheetState.total = parseInt($pag.attr('data-total'), 10) || 0;
                sheetState.totalPages = Math.max(1, parseInt($pag.attr('data-total-pages'), 10) || 1);
                sheetState.page = Math.max(1, parseInt($pag.attr('data-paged'), 10) || 1);
                sheetState.perPage = parseInt($pag.attr('data-per-page'), 10) || 25;
            }
            // Hydrate live meter colors on server-rendered rows
            $tbody.find('.aiseo-bulk-input').each(function () {
                updateRowMeter($(this));
            });

            var searchDebounce = null;
            $('#aiseo-bulk-search').on('input', function () {
                if (searchDebounce) {
                    window.clearTimeout(searchDebounce);
                }
                searchDebounce = window.setTimeout(function () {
                    loadBulkSheet(1);
                }, 280);
            });

            $('#aiseo-bulk-post-type').on('change', function () {
                loadBulkSheet(1);
            });

            if ($('#aiseo-bulk-status').is('select')) {
                $('#aiseo-bulk-status').on('change', function () {
                    loadBulkSheet(1);
                });
            }

            if ($('#aiseo-bulk-filter').is('select')) {
                $('#aiseo-bulk-filter').on('change', function () {
                    loadBulkSheet(1);
                });
            }

            $(document).on('click', '.aiseo-bulk-page-btn, .aiseo-sheet-page', function () {
                var targetPage = parseInt($(this).attr('data-page'), 10) || 1;
                loadBulkSheet(targetPage);
            });

            $(document).on('input change', '.aiseo-bulk-input', function () {
                var $input = $(this);
                updateRowMeter($input);
                syncRowDirty($input.closest('tr'));
            });

            // Per-row AI Fill (generates title + description into the inline inputs)
            $(document).on('click', '.aiseo-bulk-row-ai', function () {
                var $btn = $(this);
                var $row = $btn.closest('tr');
                var postId = parseInt($btn.attr('data-post-id') || $row.attr('data-post-id'), 10) || 0;
                if (!postId) {
                    return;
                }
                setBtn($btn, 'dashicons-update dashicons-spin', text('generating', 'Generating...'), true);

                var reqTitle = $.ajax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_generate_title',
                        post_id: postId,
                        nonce: bulkNonce
                    }
                });
                var reqDesc = $.ajax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_generate_description',
                        post_id: postId,
                        nonce: bulkNonce
                    }
                });

                $.when(reqTitle, reqDesc).done(function (titleRes, descRes) {
                    var tResp = titleRes && titleRes[0];
                    var dResp = descRes && descRes[0];
                    var updatedAny = false;

                    if (tResp && tResp.success && tResp.data) {
                        var newTitle = typeof tResp.data === 'string' ? tResp.data : (tResp.data.title || '');
                        if (newTitle) {
                            var $tInput = $row.find('.aiseo-bulk-field-title');
                            $tInput.val(newTitle);
                            updateRowMeter($tInput);
                            updatedAny = true;
                        }
                    }
                    if (dResp && dResp.success && dResp.data) {
                        var newDesc = typeof dResp.data === 'string' ? dResp.data : (dResp.data.description || '');
                        if (newDesc) {
                            var $dInput = $row.find('.aiseo-bulk-field-description');
                            $dInput.val(newDesc);
                            updateRowMeter($dInput);
                            updatedAny = true;
                        }
                    }

                    if (updatedAny) {
                        syncRowDirty($row);
                        if (typeof window.aiseoNotify === 'function') {
                            window.aiseoNotify(text('rowGenerated', 'AI draft filled — click Save All Modified to apply.'), 'success');
                        }
                    } else if (typeof window.aiseoNotify === 'function') {
                        var errText = (tResp && !tResp.success && tResp.data) ? String(tResp.data) : text('error', 'Could not generate metadata.');
                        window.aiseoNotify(errText, 'error');
                    }
                }).fail(function () {
                    if (typeof window.aiseoNotify === 'function') {
                        window.aiseoNotify(text('connectionError', 'Connection error'), 'error');
                    }
                }).always(function () {
                    setBtn($btn, 'dashicons-superhero-alt', text('aiFill', 'AI Fill'), false);
                });
            });

            // Save All Modified rows
            $('#aiseo-bulk-save-all').on('click', function () {
                var rows = [];
                $.each(sheetState.dirtyRows, function (id, rowData) {
                    rows.push(rowData);
                });
                if (!rows.length) {
                    return;
                }
                renderSaveAllButton(true);
                $.ajax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_bulk_save_rows',
                        nonce: bulkNonce,
                        updates: JSON.stringify(rows)
                    },
                    success: function (response) {
                        if (response && response.success) {
                            var respData = response.data || {};
                            var savedCount = typeof respData.updated === 'number'
                                ? respData.updated
                                : (typeof respData.success === 'number' ? respData.success : rows.length);
                            var returnedScores = (respData.scores && typeof respData.scores === 'object')
                                ? respData.scores
                                : {};
                            $('#aiseo-bulk-table-body tr.is-dirty').each(function () {
                                var $tr = $(this);
                                var pid = String($tr.attr('data-post-id') || '');
                                $tr.find('.aiseo-bulk-input').each(function () {
                                    $(this).attr('data-original', String($(this).val() || ''));
                                });
                                $tr.removeClass('is-dirty');
                                var $statusCell = $tr.find('.aiseo-bulk-row-status').empty();
                                var rawScore = Object.prototype.hasOwnProperty.call(returnedScores, pid) ? returnedScores[pid] : null;
                                if (rawScore !== null && typeof rawScore !== 'undefined' && !isNaN(Number(rawScore))) {
                                    var numScore = parseInt(rawScore, 10);
                                    var badgeClass = numScore >= 80 ? 'aiseo-badge-success' : (numScore >= 50 ? 'aiseo-badge-warning' : 'aiseo-badge-error');
                                    $statusCell.append($('<span class="aiseo-badge"></span>').addClass(badgeClass).text(numScore + '/100'));
                                } else {
                                    $statusCell.append($('<span class="aiseo-badge aiseo-badge-success"></span>').text(text('saved', 'Saved')));
                                }
                            });
                            sheetState.dirtyRows = {};
                            if (typeof window.aiseoNotify === 'function') {
                                window.aiseoNotify(text('saved', 'Saved') + ' ' + savedCount + ' ' + text('changes', 'changes successfully!'), 'success');
                            }
                        } else if (typeof window.aiseoNotify === 'function') {
                            window.aiseoNotify(String((response && response.data) || text('error', 'Save failed')), 'error');
                        }
                    },
                    error: function () {
                        if (typeof window.aiseoNotify === 'function') {
                            window.aiseoNotify(text('connectionError', 'Connection error'), 'error');
                        }
                    },
                    complete: function () {
                        renderSaveAllButton(false);
                    }
                });
            });
        }

        $('#aiseo-select-all-posts').on('change', function () {
            $('.aiseo-bulk-post').prop('checked', $(this).is(':checked'));
            updateSelectedCount();
        });

        $(document).on('change', '.aiseo-bulk-post', updateSelectedCount);

        $('#aiseo-bulk-generate-titles').on('click', function () {
            bulkOperation('aiseo_generate_title', 'title');
        });
        $('#aiseo-bulk-generate-descriptions').on('click', function () {
            bulkOperation('aiseo_generate_description', 'description');
        });
        $('#aiseo-bulk-analyze').on('click', function () {
            bulkOperation('aiseo_analyze_content', 'analysis');
        });
        $('#aiseo-select-all-results').on('click', function () {
            $('.aiseo-approve-checkbox').prop('checked', true);
        });
        $('#aiseo-clear-all-results').on('click', function () {
            $('.aiseo-approve-checkbox').prop('checked', false);
        });

        // Strict field allowlist when saving approved AI generations
        var SAVE_ACTIONS = {
            title: 'aiseo_save_title',
            description: 'aiseo_save_description',
            keyword: 'aiseo_save_keyword'
        };

        $('#aiseo-save-approved').on('click', function () {
            var $btn = $(this);
            var approved = [];
            $('.aiseo-approve-checkbox:checked').each(function () {
                var field = String($(this).data('field') || '');
                if (!Object.prototype.hasOwnProperty.call(SAVE_ACTIONS, field)) {
                    return;
                }
                approved.push({
                    post_id: $(this).data('post-id'),
                    field: field,
                    value: $(this).data('value')
                });
            });
            if (approved.length === 0) {
                setProgressStatus(text('selectSave', 'Please select at least one item to save'), true, false);
                return;
            }
            setBtn($btn, 'dashicons-update dashicons-spin', text('saving', 'Saving...'), true);
            var saved = 0;
            var total = approved.length;

            function saveNext(index) {
                if (index >= total) {
                    setBtn($btn, 'dashicons-yes', text('saveApproved', 'Save Approved Changes'), false);
                    setProgressStatus(text('saved', 'Saved') + ' ' + saved + ' ' + text('changes', 'changes successfully!'), false, true);
                    $('#aiseo-bulk-results').fadeOut(400);
                    if ($('#aiseo-bulk-table-body').length) {
                        loadBulkSheet(sheetState.page);
                    }
                    return;
                }
                var item = approved[index];
                var saveAction = SAVE_ACTIONS[item.field];
                $.ajax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: saveAction,
                        post_id: item.post_id,
                        value: item.value,
                        nonce: bulkNonce
                    },
                    success: function (response) {
                        if (response && response.success) {
                            saved += 1;
                        }
                    },
                    complete: function () {
                        var savingBase = text('saving', 'Saving...').replace(/\.+$/, '');
                        $btn.text(savingBase + ' ' + (index + 1) + '/' + total + '...');
                        saveNext(index + 1);
                    }
                });
            }
            saveNext(0);
        });

        var $importControls = $('.aiseo-import-btn, #aiseo-import-overwrite, #aiseo-import-terms, #aiseo-import-templates, #aiseo-import-authors, #aiseo-import-settings, #aiseo-import-post-type, #aiseo-import-published');
        var $importResult = $('#aiseo-import-result');

        $importControls.filter('input, select').on('change', function () {
            $importResult.find('.aiseo-apply-import, .aiseo-resume-import').remove();
        });

        function migrationReport(data, label, apply) {
            var counts = {
                posts: text('importPostCount', 'Posts'),
                terms: text('importTermCount', 'Taxonomy terms'),
                templates: text('importTemplateCount', 'Default templates'),
                authors: text('importAuthorCount', 'Authors'),
                settings: text('importSettingCount', 'Site settings')
            };
            var outcomes = {
                changed: data.dry_run ? text('importPlanned', 'Will change') : text('importChanged', 'Changed'),
                preserved: text('importPreserved', 'Preserved'),
                unchanged: text('importUnchanged', 'Already matches'),
                review: text('importReview', 'Needs manual review'),
                failed: text('importFailedFields', 'Failed')
            };
            var fieldLabel = function (field) {
                return String(field).replace(/[._]/g, ' ');
            };
            var $report = $('<div></div>');
            $report.append($('<p></p>').text(label + ' — ' + (data.dry_run
                ? text('importPreviewReady', 'Preview ready. No data was written.')
                : text('importComplete', 'Import finished.'))));
            var $counts = $('<ul></ul>');
            Object.keys(counts).forEach(function (kind) {
                var count = kind === 'posts' ? data.count : data[kind];
                $counts.append($('<li></li>').text(counts[kind] + ': ' + count));
            });
            $report.append($counts);
            if (data.unsupported && data.unsupported.length) {
                $report.append($('<p></p>').text(text('importUnsupported', 'This source does not support the following selected data:') + ' ' +
                    data.unsupported.map(function (kind) { return counts[kind]; }).join(', ')));
            }
            var fields = data.fields || {};
            if (Object.keys(fields).length) {
                var $details = $('<details></details>').append($('<summary></summary>').text(text('importFieldReport', 'Field report')));
                var $fields = $('<ul></ul>');
                var totals = {};
                Object.keys(fields).forEach(function (field) {
                    var fieldCounts = [];
                    Object.keys(outcomes).forEach(function (outcome) {
                        if (fields[field][outcome]) {
                            fieldCounts.push(outcomes[outcome] + ' ' + fields[field][outcome]);
                            totals[outcome] = (totals[outcome] || 0) + fields[field][outcome];
                        }
                    });
                    $fields.append($('<li></li>').text(fieldLabel(field) + ' — ' + fieldCounts.join(', ')));
                });
                var summary = Object.keys(outcomes).filter(function (outcome) {
                    return totals[outcome];
                }).map(function (outcome) {
                    return outcomes[outcome] + ': ' + totals[outcome];
                });
                $report.append($('<p></p>').text(summary.join(' · ')));
                $details.append($fields);
                var examples = data.examples || {};
                if (Object.keys(examples).length) {
                    var $examples = $('<ul></ul>');
                    Object.keys(examples).forEach(function (outcome) {
                        examples[outcome].forEach(function (example) {
                            var kind = counts[example.kind + 's'] || counts.settings;
                            var name = kind + (example.id ? ' #' + example.id : '') + ' — ' + fieldLabel(example.field);
                            $examples.append($('<li></li>').text(outcomes[outcome] + ': ' + name));
                        });
                    });
                    $details.append($('<p></p>').text(text('importExamples', 'Example records')), $examples);
                }
                $report.append($details);
            }
            if (data.interruptedApply) {
                $report.append($('<p></p>').text(text('importInterruptedApply',
                    'A request can save fields before its response is interrupted. Those fields may appear as already matching after you resume.')));
            }
            if (data.earlierReviewRows) {
                $report.append($('<p></p>').text(text('importEarlierReviewRows',
                    'The results include totals from before the reload. The CSV and example records cover the batches completed since the reload.')));
            }
            if (data.reviewChunks.length) {
                $report.append($('<button type="button" class="button"></button>')
                    .text(text('importReviewDownload', 'Download post review CSV'))
                    .on('click', function () {
                        var blob = new Blob(['kind,id,field,outcome\r\n'].concat(data.reviewChunks), {type: 'text/csv;charset=utf-8'});
                        var url = window.URL.createObjectURL(blob);
                        var link = document.createElement('a');
                        link.href = url;
                        link.download = 'aiseo-migration-review.csv';
                        document.body.appendChild(link);
                        link.click();
                        link.remove();
                        window.setTimeout(function () { window.URL.revokeObjectURL(url); }, 1000);
                    }));
            }
            if (apply && (data.count || data.terms || data.templates || data.authors || data.settings)) {
                $report.append($('<button type="button" class="button button-primary aiseo-apply-import"></button>')
                    .text(text('importApply', 'Apply this import')).on('click', apply));
            }
            $importResult.removeAttr('hidden').show().find('.aiseo-result-content').empty().append($report);
            $importResult.trigger('focus');
        }

        function mergeMigrationReport(total, batch) {
            ['count', 'terms', 'templates', 'authors', 'settings'].forEach(function (key) {
                total[key] += Number(batch[key]) || 0;
            });
            total.unsupported = total.unsupported.concat(batch.unsupported || []).filter(function (kind, index, all) {
                return all.indexOf(kind) === index;
            });
            Object.keys(batch.fields || {}).forEach(function (field) {
                var outcomes = total.fields[field] || (total.fields[field] = Object.create(null));
                Object.keys(batch.fields[field]).forEach(function (outcome) {
                    outcomes[outcome] = (outcomes[outcome] || 0) + (Number(batch.fields[field][outcome]) || 0);
                });
            });
            Object.keys(batch.examples || {}).forEach(function (outcome) {
                var records = total.examples[outcome] || [];
                total.examples[outcome] = records.concat(batch.examples[outcome]).slice(0, 10);
            });
            if (batch.review_items && batch.review_items.length) {
                total.reviewChunks.push(batch.review_items.map(function (item) {
                    var id = String(Number(item.id) || 0);
                    return [item.kind, id, item.field, item.outcome].map(function (value) {
                        value = String(value);
                        if (/^[=+@\-\t\r\n]/.test(value)) {
                            value = "'" + value;
                        }
                        return '"' + value.replace(/"/g, '""') + '"';
                    }).join(',');
                }).join('\r\n') + '\r\n');
            }
        }

        var migrationKey = window.aiseoBulk && aiseoBulk.migrationScope
            ? 'aiseo:migration:v1:' + aiseoAdmin.ajaxUrl + ':' + aiseoBulk.migrationScope
            : '';
        var migrationMaxAge = 24 * 60 * 60 * 1000;

        function clearMigrationCheckpoint() {
            if (!migrationKey) {
                return;
            }
            try {
                window.sessionStorage.removeItem(migrationKey);
            } catch (error) {
                // The current page can still retry a batch without browser storage.
            }
        }

        function saveMigrationCheckpoint(state, report) {
            if (!migrationKey || state.stage === 'legacy') {
                return;
            }
            // Keep only progress and aggregate counts. Per-post review rows and nonces stay in memory.
            var checkpoint = $.extend({}, state, {
                updated_at: Date.now(),
                earlierReviewRows: report.earlierReviewRows || report.reviewChunks.length > 0 || Object.keys(report.examples).length > 0,
                summary: {
                    count: report.count,
                    terms: report.terms,
                    templates: report.templates,
                    authors: report.authors,
                    settings: report.settings,
                    fields: report.fields,
                    unsupported: report.unsupported
                }
            });
            try {
                window.sessionStorage.setItem(migrationKey, JSON.stringify(checkpoint));
            } catch (error) {
                // An older checkpoint would retain a previous stage or report.
                clearMigrationCheckpoint();
            }
        }

        function loadMigrationCheckpoint() {
            if (!migrationKey) {
                return null;
            }
            try {
                var state = JSON.parse(window.sessionStorage.getItem(migrationKey));
                if (!state) {
                    return null;
                }
                var age = Date.now() - state.updated_at;
                if (!Number.isFinite(age) || age < 0 || age >= migrationMaxAge
                    || typeof state.preview !== 'boolean' || !state.scope || !state.extras
                    || typeof state.scope.post_type !== 'string' || !/^[a-z0-9_-]{1,20}$/.test(state.scope.post_type)
                    || !state.summary || typeof state.summary !== 'object'
                    || (state.stage !== 'posts' && state.stage !== 'settings')
                    || !Number.isSafeInteger(state.cursor) || state.cursor < 0
                    || !Number.isSafeInteger(state.batches) || state.batches < 0) {
                    clearMigrationCheckpoint();
                    return null;
                }
                return state;
            } catch (error) {
                clearMigrationCheckpoint();
                return null;
            }
        }

        var extraControls = {
            include_terms: '#aiseo-import-terms',
            include_templates: '#aiseo-import-templates',
            include_authors: '#aiseo-import-authors',
            include_settings: '#aiseo-import-settings'
        };

        function runMigration($btn, state, restored) {
            var label = $btn.closest('.aiseo-import-card').find('.aiseo-import-card-head strong').text();
            var origLabel = $btn.text().trim();
            var preview = state.preview;
            var legacy = state.stage === 'legacy';
            var report = {
                dry_run: preview,
                count: 0,
                terms: 0,
                templates: 0,
                authors: 0,
                settings: 0,
                reviewChunks: [],
                earlierReviewRows: Boolean(state.earlierReviewRows),
                interruptedApply: !preview && restored,
                unsupported: [],
                fields: Object.create(null),
                examples: Object.create(null)
            };
            if (restored) {
                mergeMigrationReport(report, state.summary);
                delete state.summary;
                delete state.earlierReviewRows;
                delete state.updated_at;
            }
            var pause = false;
            var $message = $('<p></p>');
            var $source = $('<p></p>').text(label + ' — ' + (preview
                ? text('importModePreview', 'Preview')
                : text('importModeApply', 'Apply')));
            var $pause = $('<button type="button" class="button"></button>')
                .text(text('importPause', 'Pause after this batch'))
                .on('click', function () {
                    pause = true;
                    $pause.prop('disabled', true);
                });
            var $content = $importResult.removeAttr('hidden').show().find('.aiseo-result-content').empty();

            function setRunning(running, pending) {
                $importControls.prop('disabled', running || pending);
                var status = preview ? text('importPreview', 'Previewing import…') : text('importing', 'Importing…');
                setBtn($btn, running ? 'dashicons-update dashicons-spin' : 'dashicons-download',
                    running ? status : origLabel, running || pending);
            }

            function stop(message, paused) {
                setRunning(false, !legacy);
                if (!preview && !paused) {
                    report.interruptedApply = true;
                }
                $pause.detach();
                $message.text(message);
                if (legacy) {
                    return;
                }
                var $resume = $('<button type="button" class="button button-primary aiseo-resume-import"></button>');
                var $discard = $('<button type="button" class="button aiseo-discard-import"></button>');
                var $actions = $('<div class="aiseo-inline-actions"></div>').append($resume, $discard);
                $resume.text(paused ? text('importResumePaused', 'Resume migration') : text('importResume', 'Retry current batch'))
                    .one('click', function () {
                        $actions.remove();
                        pause = false;
                        setRunning(true, false);
                        $content.append($pause.prop('disabled', false));
                        next();
                    });
                $discard.text(text('importDiscard', 'Discard saved progress')).one('click', function () {
                    clearMigrationCheckpoint();
                    setRunning(false, false);
                    $actions.remove();
                    $message.text(text('importDiscarded', 'Saved progress was discarded. Changes already applied are kept.'));
                });
                $content.append($actions);
            }

            function finish(data) {
                if (!legacy) {
                    clearMigrationCheckpoint();
                }
                setRunning(false, false);
                if (legacy) {
                    $message.text(text('imported', 'Imported') + ' ' + (data.imported || 0) + ' ' + text('itemsFrom', 'items from') + ' ' + label);
                } else {
                    migrationReport(report, label, preview ? function () {
                        runMigration($btn, {
                            source: state.source,
                            preview: false,
                            overwrite: state.overwrite,
                            scope: state.scope,
                            extras: state.extras,
                            cursor: 0,
                            batches: 0,
                            stage: 'posts'
                        }, false);
                    } : null);
                }
                if (!preview && $('#aiseo-bulk-table-body').length) {
                    loadBulkSheet(1);
                }
            }

            function next() {
                if (pause) {
                    stop(text('importPaused', 'Paused. Resume from the last completed batch.'), true);
                    return;
                }
                var request = {
                    action: 'aiseo_import_seo',
                    source: state.source,
                    overwrite: state.overwrite === 1 ? 1 : 0,
                    nonce: bulkNonce,
                    dry_run: preview ? 1 : 0
                };
                if (state.stage === 'posts') {
                    request.post_type = state.scope.post_type;
                    request.published_only = state.scope.published_only === 1 ? 1 : 0;
                    request.batch_size = 100;
                    request.after_id = state.cursor;
                    $message.text(text('importBatch', 'Post batches completed:') + ' ' + state.batches);
                } else if (state.stage === 'settings') {
                    request.skip_posts = 1;
                    Object.keys(extraControls).forEach(function (key) {
                        request[key] = state.extras[key] === 1 ? 1 : 0;
                    });
                    $message.text(text('importSettingsStage', 'Processing author, taxonomy, template and site settings selections…'));
                }
                var failure = text('importInterrupted', 'This step did not finish. Completed batches are kept.');
                $.ajax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: request
                }).done(function (response) {
                    if (!response || !response.success || !response.data) {
                        stop(failure + ' ' + String((response && response.data) || ''), false);
                        return;
                    }
                    var batch = response.data;
                    if (state.stage === 'posts' && batch.has_more && !(Number(batch.next_after_id) > state.cursor)) {
                        stop(failure, false);
                        return;
                    }
                    mergeMigrationReport(report, batch);
                    if (state.stage === 'posts') {
                        state.batches++;
                        if (batch.has_more) {
                            state.cursor = Number(batch.next_after_id);
                            saveMigrationCheckpoint(state, report);
                            next();
                            return;
                        }
                        if (Object.keys(extraControls).some(function (key) { return state.extras[key] === 1; })) {
                            state.stage = 'settings';
                            saveMigrationCheckpoint(state, report);
                            next();
                            return;
                        }
                    }
                    finish(batch);
                }).fail(function (xhr) {
                    var response = xhr.responseJSON;
                    stop(failure + ' ' + String((response && response.data) || ''), false);
                });
            }

            $content.append($source, $message);
            $importResult.trigger('focus');
            if (restored) {
                stop(text('importRecovered', 'Saved progress was found for this tab. Resume from the last completed batch.')
                    + ' ' + text('importBatch', 'Post batches completed:') + ' ' + state.batches, true);
                return;
            }
            if (!legacy) {
                $content.append($pause);
            }
            saveMigrationCheckpoint(state, report);
            setRunning(true, false);
            next();
        }

        var $sourceButtons = $('.aiseo-import-btn');
        $sourceButtons.on('click', function () {
            var $btn = $(this);
            var source = String($btn.data('source') || '');
            var legacy = source === 'praison';
            var state = {
                source: source,
                preview: !legacy,
                overwrite: $('#aiseo-import-overwrite').is(':checked') ? 1 : 0,
                scope: {
                    post_type: $('#aiseo-import-post-type').val() || 'any',
                    published_only: $('#aiseo-import-published').is(':checked') ? 1 : 0
                },
                extras: {},
                cursor: 0,
                batches: 0,
                stage: legacy ? 'legacy' : 'posts'
            };
            Object.keys(extraControls).forEach(function (key) {
                state.extras[key] = $(extraControls[key]).is(':checked') ? 1 : 0;
            });
            if (legacy && typeof window.aiseoConfirmButton === 'function') {
                window.aiseoConfirmButton($btn, text('confirmImport', 'Click again to import'), function () {
                    runMigration($btn, state, false);
                });
            } else {
                runMigration($btn, state, false);
            }
        });

        if ($sourceButtons.length) {
            var checkpoint = loadMigrationCheckpoint();
            if (checkpoint) {
                var $checkpointSource = $sourceButtons.filter(function () {
                    return checkpoint.source !== 'praison' && checkpoint.source === $(this).data('source');
                }).first();
                if ($checkpointSource.length) {
                    $('#aiseo-import-overwrite').prop('checked', checkpoint.overwrite === 1);
                    $('#aiseo-import-published').prop('checked', checkpoint.scope.published_only === 1);
                    $('#aiseo-import-post-type').val(checkpoint.scope.post_type);
                    Object.keys(extraControls).forEach(function (key) {
                        $(extraControls[key]).prop('checked', checkpoint.extras[key] === 1);
                    });
                    runMigration($checkpointSource, checkpoint, true);
                } else {
                    clearMigrationCheckpoint();
                }
            }
        }

        function backupRequest(data, upload) {
            return new Promise(function (resolve, reject) {
                function send(retried) {
                    if (upload) {
                        data.set('nonce', bulkNonce);
                    } else {
                        data.nonce = bulkNonce;
                    }

                    $.ajax({
                        url: aiseoAdmin.ajaxUrl,
                        type: 'POST',
                        data: data,
                        processData: !upload,
                        contentType: upload ? false : 'application/x-www-form-urlencoded; charset=UTF-8'
                    }).done(function (response) {
                        if (response && response.success && response.data) {
                            resolve(response.data);
                        } else {
                            reject(new Error(response && typeof response.data === 'string'
                                ? response.data : text('backupRequestFailed', 'Could not finish this backup step.')));
                        }
                    }).fail(function (xhr) {
                        if (!retried && xhr.status === 403 && xhr.responseText === '-1') {
                            refreshNonce(function (refreshed) {
                                if (refreshed) {
                                    send(true);
                                } else {
                                    reject(new Error(text('sessionError', 'Session expired. Sign in to WordPress again.')));
                                }
                            });
                            return;
                        }
                        var response = xhr.responseJSON;
                        reject(new Error(response && typeof response.data === 'string'
                            ? response.data : text('connectionError', 'Connection error')));
                    });
                }
                send(false);
            });
        }

        function backupButton(label) {
            return $('<button type="button" class="button"></button>').text(label);
        }

        function showBackupBatches($result, step, finish, discard) {
            var paused = false;
            var completed = false;
            var $status = $('<p></p>').attr('role', 'status').text(text('preparing', 'Preparing…'));
            var $error = $('<p></p>').attr('role', 'alert').prop('hidden', true);
            var $actions = $('<div class="aiseo-inline-actions"></div>');
            var $pause = backupButton(text('importPause', 'Pause after this batch')).on('click', function () {
                paused = true;
                $pause.prop('disabled', true);
            });
            $result.empty().append($status, $error, $actions);

            function showResume(message, isError) {
                $error.text(isError ? message : '').prop('hidden', !isError);
                if (!isError) {
                    $status.text(message);
                }
                $pause.detach();
                $actions.empty().append(
                    backupButton(isError ? text('importResume', 'Retry current batch') : text('backupResume', 'Resume'))
                        .addClass('button-primary').on('click', run),
                    backupButton(text('backupStop', 'Stop')).on('click', async function () {
                        $actions.empty();
                        $error.prop('hidden', true);
                        $status.text(await discard());
                    })
                );
            }

            async function run() {
                paused = false;
                $error.prop('hidden', true);
                $actions.empty().append($pause.prop('disabled', false));
                $pause.trigger('focus');
                try {
                    while (!paused && !completed) {
                        var next = await step();
                        $status.text(next.message);
                        completed = next.done;
                    }
                    if (completed) {
                        await finish();
                        $actions.empty();
                    } else {
                        showResume(text('backupPaused', 'Paused. You can resume while this page stays open.'), false);
                    }
                } catch (error) {
                    if (error.name === 'AISEOBackupFileError') {
                        await discard();
                        $actions.empty();
                        $status.empty();
                        $error.text(error.message).prop('hidden', false);
                    } else {
                        showResume(error.message || text('backupRequestFailed', 'Could not finish this backup step.'), true);
                    }
                }
            }

            run();
        }

        $('#aiseo-import-json-form').on('submit', async function (event) {
            event.preventDefault();
            var $form = $(this);
            var $controls = $form.find('input, button');
            var $result = $('#aiseo-restore-result');
            var file = $('#aiseo-import-json-file')[0].files[0];
            if (!file) {
                $result.empty().append(buildNotice('warning', text('selectJsonFile', 'Please choose a JSON backup file to import.')));
                return;
            }

            $controls.prop('disabled', true);
            var overwrite = $('#aiseo-restore-overwrite').is(':checked');
            var total = 0;
            var reader = window.aiseoBackupReader;
            $result.empty().append($('<p role="status"></p>').text(text('backupChecking', 'Checking backup file…')));
            try {
                for await (const batch of reader.readBatches(file)) {
                    total += batch.count;
                }
            } catch (error) {
                var message = error instanceof RangeError
                    ? text('backupPostTooLarge', 'A single backup record exceeds the browser restore limit. Restore the file with WP-CLI.')
                    : text('backupInvalid', 'This file is not a complete AISEO JSON backup.');
                $result.empty().append(buildNotice('error', message));
                $controls.prop('disabled', false);
                return;
            }
            if (!total) {
                $result.empty().append(buildNotice('warning', text('backupNoRows', 'The backup contains no post records.')));
                $controls.prop('disabled', false);
                return;
            }

            var detail = overwrite
                ? text('backupOverwriteReview', 'Fields in the backup can replace existing values. Keep a current backup before restoring.')
                : text('backupPreserveReview', 'Existing populated fields will be preserved.');
            $result.empty().append(
                $('<p></p>').text(total + ' ' + text('backupFileReady', 'post records checked. Nothing has been written.')),
                $('<p></p>').text(detail),
                $('<div class="aiseo-inline-actions"></div>').append(
                    backupButton(text('backupApply', 'Restore checked file')).addClass('button-primary').one('click', restore),
                    backupButton(text('backupCancel', 'Cancel')).one('click', function () {
                        $result.empty();
                        $controls.prop('disabled', false);
                    })
                )
            );
            $result.find('button').first().trigger('focus');

            function restore() {
                var batches = reader.readBatches(file);
                var pending = null;
                var counts = { processed: 0, success: 0, skipped: 0, failed: 0 };
                var errors = [];

                showBackupBatches($result, async function () {
                    if (!pending) {
                        var next = await batches.next();
                        if (next.done) {
                            if (counts.processed !== total) {
                                throw new Error(text('backupInvalid', 'This file is not a complete AISEO JSON backup.'));
                            }
                            return { done: true, message: text('backupRestoreDone', 'Restore finished.') };
                        }
                        pending = next.value;
                    }

                    var data = new FormData();
                    data.set('action', 'aiseo_import_json');
                    data.set('batch', '1');
                    data.set('json_data', pending.json);
                    data.set('overwrite', overwrite ? '1' : '0');
                    var result = await backupRequest(data, true);
                    var batchCounts = [result.success, result.skipped, result.failed];
                    if (batchCounts.some(function (count) { return !Number.isSafeInteger(count) || count < 0; })
                        || result.success + result.skipped + result.failed !== pending.count) {
                        throw new Error(text('backupRequestFailed', 'Could not finish this backup step.'));
                    }
                    counts.processed += pending.count;
                    counts.success += result.success;
                    counts.skipped += result.skipped;
                    counts.failed += result.failed;
                    if (Array.isArray(result.errors)) {
                        errors = errors.concat(result.errors.slice(0, 10)).slice(0, 10);
                    }
                    pending = null;
                    return { done: false, message: counts.processed + ' / ' + total + ' ' + text('backupProcessed', 'records processed') };
                }, function () {
                    var summary = [
                        counts.success + ' ' + text('backupUpdated', 'updated'),
                        counts.skipped + ' ' + text('backupSkipped', 'skipped'),
                        counts.failed + ' ' + text('backupFailed', 'failed')
                    ].join(' · ');
                    $result.append(buildNotice(counts.failed ? 'warning' : 'success', summary));
                    if (errors.length) {
                        var $errors = $('<ul></ul>');
                        errors.forEach(function (message) {
                            $errors.append($('<li></li>').text(message));
                        });
                        $result.append($errors);
                    }
                    $form[0].reset();
                    $controls.prop('disabled', false);
                    if ($('#aiseo-bulk-table-body').length) {
                        loadBulkSheet(1);
                    }
                }, function () {
                    batches.return();
                    $controls.prop('disabled', false);
                    return text('backupRestoreStopped', 'Restore stopped. Changes already applied are kept.');
                });
            }
        });

        var paginatedBackup = window.aiseoBulk && aiseoBulk.canPageBackup;
        if (paginatedBackup && typeof window.showSaveFilePicker === 'function') {
            $('#aiseo-export-stream').prop('hidden', false);
        }

        $('.aiseo-export-btn').on('click', async function () {
            var format = $(this).data('format');
            var $buttons = $('.aiseo-export-btn').prop('disabled', true);
            var $result = $('#aiseo-export-result');
            var filename = 'aiseo-export-' + Date.now() + '.' + format;
            var stream = null;
            var fileError = text('backupFileError', 'Could not save to the chosen file. Try again or use Export to JSON.');
            if (this.id === 'aiseo-export-stream') {
                try {
                    var handle = await window.showSaveFilePicker({
                        suggestedName: filename,
                        types: [{ description: 'JSON', accept: { 'application/json': ['.json'] } }]
                    });
                    stream = await handle.createWritable();
                } catch (error) {
                    if (error.name !== 'AbortError') {
                        $result.empty().append(buildNotice('error', fileError));
                    }
                    $buttons.prop('disabled', false);
                    return;
                }
            }

            async function writeToBackupFile(value, finalize) {
                try {
                    await stream.write(value);
                    if (finalize) {
                        await stream.close();
                    }
                } catch (error) {
                    var failure = new Error(fileError);
                    failure.name = 'AISEOBackupFileError';
                    throw failure;
                }
            }

            async function abortBackupFile() {
                if (stream) {
                    try {
                        await stream.abort();
                    } catch (error) {
                        // A failed or closed stream can already have discarded its pending changes.
                    }
                }
            }

            var afterId = 0;
            var throughId = null;
            var count = 0;
            var version;
            var exportedAt;
            var parts = [];

            showBackupBatches($result, async function () {
                var request = { action: 'aiseo_export_seo', format: format };
                if (paginatedBackup) {
                    request.batch = '1';
                    request.after_id = afterId;
                    if (throughId !== null) {
                        request.through_id = throughId;
                    }
                }
                var data = await backupRequest(request, false);
                if (paginatedBackup) {
                    if (!Number.isSafeInteger(data.through_id) || !Number.isSafeInteger(data.next_after_id)
                        || typeof data.has_more !== 'boolean' || data.next_after_id > data.through_id
                        || (throughId !== null && data.through_id !== throughId) || data.next_after_id < afterId
                        || (data.has_more && data.next_after_id === afterId)) {
                        throw new Error(text('exportFailed', 'Export failed'));
                    }
                }
                if (!Number.isSafeInteger(data.post_count) || data.post_count < 0
                    || (format === 'csv' && typeof data.csv !== 'string')
                    || (format === 'json' && (!Array.isArray(data.posts) || data.posts.length !== data.post_count))) {
                    throw new Error(text('exportFailed', 'Export failed'));
                }
                if (format === 'json' && version !== undefined && data.version !== version) {
                    throw new Error(text('backupFormatChanged', 'The backup format changed during export. Stop and start a new export.'));
                }
                if (format === 'csv') {
                    parts.push(parts.length ? data.csv.slice(data.csv.indexOf('\n') + 1) : data.csv);
                } else if (data.posts.length) {
                    var rows = data.posts.map(function (post) { return JSON.stringify(post); }).join(',\n');
                    if (stream) {
                        await writeToBackupFile((count ? ',\n' : '{"posts":[\n') + rows, false);
                    } else {
                        if (parts.length) {
                            parts.push(',\n');
                        }
                        parts.push(rows);
                    }
                }
                if (paginatedBackup) {
                    throughId = data.through_id;
                    afterId = data.next_after_id;
                }
                version = version || data.version;
                exportedAt = exportedAt || data.exported_at;
                count += data.post_count;
                return {
                    done: !paginatedBackup || !data.has_more,
                    message: count + ' ' + text('backupPrepared', 'post records prepared')
                };
            }, async function () {
                var envelope = JSON.stringify({ version: version, exported_at: exportedAt, post_count: count });
                if (stream && count) {
                    await writeToBackupFile('\n],' + envelope.slice(1) + '\n', true);
                    $result.append(buildNotice('success', text('backupFileSaved', 'Backup saved to the chosen file.')));
                } else if (count) {
                    var downloadParts = format === 'json'
                        ? [envelope.slice(0, -1) + ',"posts":[\n'].concat(parts, ['\n]}\n'])
                        : parts;
                    var blob = new Blob(downloadParts, { type: format === 'csv' ? 'text/csv;charset=utf-8' : 'application/json' });
                    var url = window.URL.createObjectURL(blob);
                    var link = document.createElement('a');
                    link.href = url;
                    link.download = filename;
                    document.body.appendChild(link);
                    link.click();
                    link.remove();
                    window.setTimeout(function () { window.URL.revokeObjectURL(url); }, 60000);
                    $result.append(buildNotice('success', text('backupDownloadReady', 'Backup download started.')));
                } else {
                    await abortBackupFile();
                    $result.append(buildNotice('warning', text('noExport', 'No data to export.')));
                }
                parts = [];
                $buttons.prop('disabled', false);
            }, async function () {
                await abortBackupFile();
                parts = [];
                $buttons.prop('disabled', false);
                return text('backupExportStopped', 'Export stopped. No incomplete backup was saved.');
            });
        });
    });
})(jQuery);

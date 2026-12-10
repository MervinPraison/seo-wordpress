/**
 * Monitoring Workbench (404 Monitor, Backlinks, Competitors).
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    if (typeof window.aiseoMonitoring === 'undefined') {
        return;
    }

    var cfg = window.aiseoMonitoring;
    var i18n = cfg.i18n || {};
    var restBase = String(cfg.restUrl || '').replace(/\/+$/, '') + '/';

    function text(key, fallback) {
        return i18n[key] || fallback;
    }

    function isSafeUrl(url) {
        if (typeof window.aiseoIsSafeUrl === 'function') {
            return window.aiseoIsSafeUrl(url);
        }
        return typeof url === 'string' && /^(https?:\/\/|\/(?!\/))/i.test(url.trim());
    }

    function notify(message, type) {
        if (typeof window.aiseoNotify === 'function') {
            window.aiseoNotify(message, type);
        }
    }

    function setBtn($btn, icon, label, disabled) {
        $btn.prop('disabled', Boolean(disabled));
        if (typeof window.aiseoSetButtonLabel === 'function') {
            window.aiseoSetButtonLabel($btn, icon, label);
        } else {
            $btn.text(label);
        }
    }

    function restRequest(path, method, payload) {
        var opts = {
            method: method || 'GET',
            credentials: 'same-origin',
            headers: {
                'X-WP-Nonce': cfg.restNonce || ''
            }
        };
        if (payload !== undefined && payload !== null && method !== 'GET') {
            opts.headers['Content-Type'] = 'application/json';
            opts.body = JSON.stringify(payload);
        }
        return window.fetch(restBase + path.replace(/^\/+/, ''), opts).then(function (res) {
            return res.json().catch(function () {
                return { success: false, error: text('error', 'Request failed.') };
            }).then(function (data) {
                if (!res.ok) {
                    var msg = (data && (data.error || data.message)) || text('error', 'Request failed.');
                    var err = new Error(String(msg));
                    err.data = data;
                    throw err;
                }
                return data;
            });
        });
    }

    function statusBadgeClass(status) {
        var s = String(status || '').toLowerCase();
        if (s === 'active') {
            return 'aiseo-badge-success';
        }
        if (s === 'lost') {
            return 'aiseo-badge-warning';
        }
        return 'aiseo-badge-error';
    }

    function recalcBacklinkStats() {
        var total = 0;
        var active = 0;
        var lost = 0;
        var broken = 0;
        $('#aiseo-backlinks-tbody tr[data-backlink-id]').each(function () {
            total += 1;
            var st = ($(this).find('.aiseo-bl-status').text() || '').trim().toLowerCase();
            if (st === 'active') {
                active += 1;
            } else if (st === 'lost') {
                lost += 1;
            } else if (st === 'broken') {
                broken += 1;
            }
        });
        $('[data-bl-stat="total"]').text(String(total));
        $('[data-bl-stat="active"]').text(String(active));
        $('[data-bl-stat="lost"]').text(String(lost));
        $('[data-bl-stat="broken"]').text(String(broken));
    }

    function buildBacklinkRow(bl) {
        var id = String(bl.id || '');
        var source = String(bl.source_url || '');
        var target = String(bl.target_url || '');
        var anchor = String(bl.anchor_text || '');
        var follow = Boolean(bl.follow !== false && bl.follow !== 0 && bl.follow !== '0');
        var status = String(bl.status || 'active');
        var checked = String(bl.last_checked || '');

        var $tr = $('<tr></tr>').attr('data-backlink-id', id);

        var $srcTd = $('<td></td>');
        if (isSafeUrl(source)) {
            $srcTd.append($('<a></a>').attr({ href: source, target: '_blank', rel: 'noopener noreferrer' }).text(source));
        } else {
            $srcTd.text(source);
        }
        $tr.append($srcTd);

        var $tgtTd = $('<td></td>');
        if (isSafeUrl(target)) {
            $tgtTd.append($('<a></a>').attr({ href: target, target: '_blank', rel: 'noopener noreferrer' }).text(target));
        } else {
            $tgtTd.text(target);
        }
        $tr.append($tgtTd);

        $tr.append($('<td></td>').text(anchor || '\u2014'));
        $tr.append(
            $('<td></td>').append(
                $('<span class="aiseo-badge aiseo-badge-info"></span>').text(follow ? text('dofollow', 'Dofollow') : text('nofollow', 'Nofollow'))
            )
        );
        $tr.append(
            $('<td></td>').append(
                $('<span></span>')
                    .addClass('aiseo-badge ' + statusBadgeClass(status) + ' aiseo-bl-status')
                    .text(status.charAt(0).toUpperCase() + status.slice(1))
            )
        );
        $tr.append($('<td class="aiseo-num aiseo-bl-checked"></td>').text(checked || '\u2014'));

        var $actions = $('<td class="aiseo-inline-actions"></td>');
        $actions.append(
            $('<button type="button" class="button button-small aiseo-backlink-check"></button>')
                .attr('data-id', id)
                .text(text('check', 'Check'))
        );
        $actions.append(
            $('<button type="button" class="button button-small aiseo-backlink-remove"></button>')
                .attr('data-id', id)
                .text(text('remove', 'Remove'))
        );
        $tr.append($actions);
        return $tr;
    }

    function ensureBacklinksEmptyRow() {
        var $tbody = $('#aiseo-backlinks-tbody');
        if ($tbody.length && !$tbody.find('tr[data-backlink-id]').length) {
            $tbody.empty().append(
                $('<tr class="aiseo-empty-row"></tr>').append(
                    $('<td colspan="7" class="aiseo-muted"></td>').text(text('noBacklinks', 'No backlinks tracked yet.'))
                )
            );
        }
    }

    function buildCompetitorRow(comp) {
        var id = String(comp.id || '');
        var name = String(comp.name || comp.domain || comp.url || '');
        var url = String(comp.url || '');
        var analyzed = String(comp.last_analyzed || '');

        var $tr = $('<tr></tr>').attr('data-competitor-id', id);
        $tr.append($('<td></td>').append($('<strong></strong>').text(name)));

        var $urlTd = $('<td></td>');
        if (isSafeUrl(url)) {
            $urlTd.append($('<a></a>').attr({ href: url, target: '_blank', rel: 'noopener noreferrer' }).text(url));
        } else {
            $urlTd.text(url);
        }
        $tr.append($urlTd);

        $tr.append($('<td class="aiseo-num aiseo-comp-analyzed"></td>').text(analyzed || text('notAnalyzed', 'Not analyzed yet')));

        var $actions = $('<td class="aiseo-inline-actions"></td>');
        $actions.append(
            $('<button type="button" class="button button-small button-primary aiseo-competitor-analyze"></button>')
                .attr('data-id', id)
                .text(text('analyze', 'Analyze'))
        );
        $actions.append(
            $('<button type="button" class="button button-small aiseo-competitor-compare"></button>')
                .attr('data-id', id)
                .text(text('compare', 'Compare'))
        );
        $actions.append(
            $('<button type="button" class="button button-small aiseo-competitor-remove"></button>')
                .attr('data-id', id)
                .text(text('remove', 'Remove'))
        );
        $tr.append($actions);
        return $tr;
    }

    function ensureCompetitorsEmptyRow() {
        var $tbody = $('#aiseo-competitors-tbody');
        if ($tbody.length && !$tbody.find('tr[data-competitor-id]').length) {
            $tbody.empty().append(
                $('<tr class="aiseo-empty-row"></tr>').append(
                    $('<td colspan="4" class="aiseo-muted"></td>').text(text('noCompetitors', 'No competitors tracked yet.'))
                )
            );
        }
    }

    function renderComparisonDrawer($drawer, competitorName, comparison) {
        $drawer.empty();

        var $header = $('<div class="aiseo-card-header aiseo-card-header-flex"></div>');
        $header.append($('<h4 class="aiseo-card-title"></h4>').text(text('comparisonTitle', 'Side-by-Side Comparison:') + ' ' + competitorName));
        var $closeBtn = $('<button type="button" class="button button-small aiseo-compare-close"></button>').text(text('close', 'Close'));
        $closeBtn.on('click', function () {
            $drawer.attr('hidden', 'hidden').empty();
        });
        $header.append($closeBtn);
        $drawer.append($header);

        var diffs = (comparison && comparison.differences && typeof comparison.differences === 'object') ? comparison.differences : {};
        var metricLabels = {
            title_length: text('titleLength', 'Title Length (chars)'),
            description_length: text('descriptionLength', 'Meta Description Length (chars)'),
            word_count: text('wordCount', 'Word Count'),
            h1_count: text('h1Count', 'H1 Headings'),
            image_count: text('imageCount', 'Images'),
            link_count: text('linkCount', 'Links')
        };

        var $tableWrap = $('<div class="aiseo-table-wrap"></div>');
        var $table = $('<table class="wp-list-table widefat fixed striped"></table>');
        $table.append(
            $('<thead></thead>').append(
                $('<tr></tr>')
                    .append($('<th scope="col"></th>').text(text('metric', 'Metric')))
                    .append($('<th scope="col"></th>').text(text('yourPage', 'Your Page')))
                    .append($('<th scope="col"></th>').text(text('competitor', 'Competitor')))
                    .append($('<th scope="col"></th>').text(text('difference', 'Difference')))
            )
        );
        var $tbody = $('<tbody></tbody>');
        $.each(diffs, function (key, row) {
            if (!row || typeof row !== 'object') {
                return;
            }
            var label = metricLabels[key] || String(key).replace(/_/g, ' ');
            var diffNum = Number(row.diff || 0);
            var diffStr = (diffNum > 0 ? '+' : '') + String(diffNum);
            var badgeClass = diffNum >= 0 ? 'aiseo-badge-success' : 'aiseo-badge-warning';
            $tbody.append(
                $('<tr></tr>')
                    .append($('<td></td>').text(label))
                    .append($('<td class="aiseo-num"></td>').text(String(row.own == null ? 0 : row.own)))
                    .append($('<td class="aiseo-num"></td>').text(String(row.competitor == null ? 0 : row.competitor)))
                    .append(
                        $('<td></td>').append(
                            $('<span class="aiseo-badge aiseo-num"></span>').addClass(badgeClass).text(diffStr)
                        )
                    )
            );
        });
        $table.append($tbody);
        $tableWrap.append($table);
        $drawer.append($tableWrap);

        var compData = comparison && comparison.competitor ? comparison.competitor : null;
        if (compData && (compData.title || compData.meta_description)) {
            var $metaBox = $('<div class="aiseo-compare-meta aiseo-mt-10"></div>');
            if (compData.title) {
                $metaBox.append(
                    $('<p></p>')
                        .append($('<strong></strong>').text(text('competitorTitle', 'Competitor Title:') + ' '))
                        .append(document.createTextNode(String(compData.title)))
                );
            }
            if (compData.meta_description) {
                $metaBox.append(
                    $('<p></p>')
                        .append($('<strong></strong>').text(text('competitorDescription', 'Competitor Description:') + ' '))
                        .append(document.createTextNode(String(compData.meta_description)))
                );
            }
            $drawer.append($metaBox);
        }

        var recs = (comparison && Array.isArray(comparison.recommendations)) ? comparison.recommendations : [];
        if (recs.length) {
            $drawer.append($('<h4 class="aiseo-subhead"></h4>').text(text('recommendations', 'Recommendations')));
            var $ul = $('<ul class="aiseo-list-compact"></ul>');
            $.each(recs, function (i, rec) {
                $ul.append($('<li></li>').text(String(rec)));
            });
            $drawer.append($ul);
        }

        $drawer.removeAttr('hidden').show();
    }

    $(function () {
        // =====================================================================
        // 404 Monitor: live search filter & Clear 404 Log
        // =====================================================================
        $('#aiseo-404-search').on('input', function () {
            var q = ($(this).val() || '').toString().trim().toLowerCase();
            $('#aiseo-404-tbody tr').each(function () {
                var $tr = $(this);
                var urlAttr = String($tr.attr('data-url') || '').toLowerCase();
                var txt = ($tr.text() || '').toLowerCase();
                var hit = !q || urlAttr.indexOf(q) !== -1 || txt.indexOf(q) !== -1;
                if (hit) {
                    $tr.removeAttr('hidden');
                } else {
                    $tr.attr('hidden', 'hidden');
                }
            });
        });

        $('#aiseo-clear-404-log').on('click', function () {
            var $btn = $(this);
            var confirmLabel = text('confirmClear404', 'Click again to confirm');
            var runClear = function () {
                setBtn($btn, 'dashicons-update dashicons-spin', text('clearing', 'Clearing...'), true);
                $.ajax({
                    url: cfg.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_clear_404_log',
                        nonce: cfg.nonce
                    },
                    success: function (response) {
                        if (response && response.success) {
                            notify(text('logCleared', '404 log cleared.'), 'success');
                            $('#aiseo-404-total-count').text('0').closest('.aiseo-kpi-card').removeClass('is-warn');
                            $('#aiseo-mon-tab-404 .aiseo-badge').remove();
                            var $tableWrap = $('#aiseo-404-table').closest('.aiseo-table-wrap');
                            if ($tableWrap.length) {
                                var $empty = $('<div class="aiseo-empty-state" id="aiseo-404-empty"></div>');
                                $empty.append($('<span class="dashicons dashicons-yes-alt" aria-hidden="true"></span>'));
                                $empty.append($('<h3></h3>').text(text('no404s', 'No 404 errors logged.')));
                                $tableWrap.replaceWith($empty);
                            } else {
                                $('#aiseo-404-tbody').empty();
                            }
                        } else {
                            notify(String((response && response.data) || text('error', 'Request failed.')), 'error');
                        }
                    },
                    error: function () {
                        notify(text('error', 'Request failed.'), 'error');
                    },
                    complete: function () {
                        setBtn($btn, 'dashicons-trash', text('clear404Log', 'Clear 404 Log'), false);
                    }
                });
            };

            if (typeof window.aiseoConfirmButton === 'function') {
                window.aiseoConfirmButton($btn, confirmLabel, runClear);
            } else {
                runClear();
            }
        });

        // =====================================================================
        // Backlinks: Add, Check, Check All (client sequential), Remove, Disavow
        // =====================================================================
        $('#aiseo-backlink-form').on('submit', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('button[type="submit"]');
            var sourceUrl = ($form.find('[name="source_url"]').val() || '').toString().trim();
            var targetUrl = ($form.find('[name="target_url"]').val() || '').toString().trim();
            var anchorText = ($form.find('[name="anchor_text"]').val() || '').toString().trim();
            var followVal = String($form.find('[name="follow"]').val() || '1');

            if (!/^https?:\/\//i.test(sourceUrl) || !/^https?:\/\//i.test(targetUrl)) {
                notify(text('enterUrl', 'Please enter a valid http(s) URL.'), 'warning');
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('adding', 'Adding...'), true);
            restRequest('backlink/add', 'POST', {
                source_url: sourceUrl,
                target_url: targetUrl,
                anchor_text: anchorText,
                follow: followVal !== '0'
            }).then(function (data) {
                var bl = (data && data.backlink) ? data.backlink : {
                    id: (data && data.id) || '',
                    source_url: sourceUrl,
                    target_url: targetUrl,
                    anchor_text: anchorText,
                    follow: followVal !== '0',
                    status: 'active',
                    last_checked: ''
                };
                var $tbody = $('#aiseo-backlinks-tbody');
                $tbody.find('.aiseo-empty-row').remove();
                $tbody.prepend(buildBacklinkRow(bl));
                recalcBacklinkStats();
                $form.find('[name="source_url"], [name="anchor_text"]').val('');
                notify(text('backlinkAdded', 'Backlink added.'), 'success');
            }).catch(function (err) {
                notify(err.message || text('error', 'Request failed.'), 'error');
            }).finally(function () {
                setBtn($btn, 'dashicons-plus', text('addBacklink', 'Add Backlink'), false);
            });
        });

        function checkSingleBacklink($row, $btn) {
            var id = String($row.attr('data-backlink-id') || ($btn && $btn.attr('data-id')) || '');
            if (!id) {
                return Promise.resolve();
            }
            if ($btn && $btn.length) {
                $btn.prop('disabled', true).text(text('checking', 'Checking...'));
            }
            return restRequest('backlink/check/' + encodeURIComponent(id), 'POST', {}).then(function (data) {
                var st = (data && data.status && data.status.status) ? String(data.status.status) : 'active';
                var checkedAt = (data && data.status && data.status.checked_at) ? String(data.status.checked_at) : '';
                var $badge = $row.find('.aiseo-bl-status');
                $badge
                    .removeClass('aiseo-badge-success aiseo-badge-warning aiseo-badge-error')
                    .addClass(statusBadgeClass(st))
                    .text(st.charAt(0).toUpperCase() + st.slice(1));
                if (checkedAt) {
                    $row.find('.aiseo-bl-checked').text(checkedAt);
                }
                recalcBacklinkStats();
                return data;
            }).finally(function () {
                if ($btn && $btn.length) {
                    $btn.prop('disabled', false).text(text('check', 'Check'));
                }
            });
        }

        $(document).on('click', '.aiseo-backlink-check', function () {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            checkSingleBacklink($row, $btn).then(function () {
                notify(text('backlinkChecked', 'Backlink status updated.'), 'success');
            }).catch(function (err) {
                notify(err.message || text('error', 'Request failed.'), 'error');
            });
        });

        $('#aiseo-backlinks-check-all').on('click', function () {
            var $btn = $(this);
            var rows = $('#aiseo-backlinks-tbody tr[data-backlink-id]').toArray();
            if (!rows.length) {
                notify(text('noBacklinks', 'No backlinks tracked yet.'), 'warning');
                return;
            }
            setBtn($btn, 'dashicons-update dashicons-spin', text('checking', 'Checking...'), true);
            var idx = 0;
            var checkedCount = 0;

            function nextCheck() {
                if (idx >= rows.length) {
                    setBtn($btn, 'dashicons-update', text('checkAll', 'Check All'), false);
                    notify(text('backlinkChecked', 'Backlink status updated.') + ' (' + checkedCount + '/' + rows.length + ')', 'success');
                    return;
                }
                var $row = $(rows[idx]);
                var $rowBtn = $row.find('.aiseo-backlink-check');
                idx += 1;
                checkSingleBacklink($row, $rowBtn).then(function () {
                    checkedCount += 1;
                }).catch(function () {
                    // Continue remaining rows even if one external host fails
                }).finally(nextCheck);
            }
            nextCheck();
        });

        $(document).on('click', '.aiseo-backlink-remove', function () {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var id = String($btn.attr('data-id') || $row.attr('data-backlink-id') || '');
            if (!id) {
                return;
            }
            var runRemove = function () {
                $btn.prop('disabled', true).text(text('removing', 'Removing...'));
                restRequest('backlink/remove/' + encodeURIComponent(id), 'DELETE').then(function () {
                    $row.remove();
                    ensureBacklinksEmptyRow();
                    recalcBacklinkStats();
                    notify(text('backlinkRemoved', 'Backlink removed.'), 'success');
                }).catch(function (err) {
                    notify(err.message || text('error', 'Request failed.'), 'error');
                    $btn.prop('disabled', false).text(text('remove', 'Remove'));
                });
            };

            if (typeof window.aiseoConfirmButton === 'function') {
                window.aiseoConfirmButton($btn, text('confirmRemove', 'Click again to remove'), runRemove);
            } else {
                runRemove();
            }
        });

        $('#aiseo-backlinks-disavow').on('click', function () {
            var $btn = $(this);
            var ids = [];
            $('#aiseo-backlinks-tbody tr[data-backlink-id]').each(function () {
                var id = String($(this).attr('data-backlink-id') || '');
                if (id) {
                    ids.push(id);
                }
            });
            if (!ids.length) {
                notify(text('noBacklinks', 'No backlinks tracked yet.'), 'warning');
                return;
            }
            setBtn($btn, 'dashicons-update dashicons-spin', text('loading', 'Loading...'), true);
            restRequest('backlink/disavow', 'POST', { backlink_ids: ids }).then(function (data) {
                var content = (data && typeof data.disavow_file === 'string') ? data.disavow_file : '';
                if (!content) {
                    throw new Error(text('error', 'Could not generate disavow file.'));
                }
                var blob = new Blob([content], { type: 'text/plain;charset=utf-8' });
                var url = window.URL.createObjectURL(blob);
                var a = document.createElement('a');
                a.href = url;
                a.download = 'disavow.txt';
                document.body.appendChild(a);
                a.click();
                window.URL.revokeObjectURL(url);
                document.body.removeChild(a);
                notify(text('disavowExported', 'Disavow file downloaded.'), 'success');
            }).catch(function (err) {
                notify(err.message || text('error', 'Request failed.'), 'error');
            }).finally(function () {
                setBtn($btn, 'dashicons-download', text('exportDisavow', 'Export Disavow'), false);
            });
        });

        // =====================================================================
        // Competitors: Add, Analyze, Compare (drawer), Remove
        // =====================================================================
        $('#aiseo-competitor-form').on('submit', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('button[type="submit"]');
            var url = ($form.find('[name="url"]').val() || '').toString().trim();
            var name = ($form.find('[name="name"]').val() || '').toString().trim();

            if (!/^https?:\/\//i.test(url)) {
                notify(text('enterUrl', 'Please enter a valid http(s) URL.'), 'warning');
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('adding', 'Adding...'), true);
            restRequest('competitor/add', 'POST', {
                url: url,
                name: name
            }).then(function (data) {
                var compId = (data && (data.competitor_id || data.id)) || '';
                var displayName = name;
                if (!displayName) {
                    try {
                        displayName = new URL(url).hostname;
                    } catch (err) {
                        displayName = url;
                    }
                }
                var $tbody = $('#aiseo-competitors-tbody');
                $tbody.find('.aiseo-empty-row').remove();
                $tbody.prepend(buildCompetitorRow({
                    id: compId,
                    name: displayName,
                    url: url,
                    last_analyzed: ''
                }));
                $form[0].reset();
                notify(text('competitorAdded', 'Competitor added.'), 'success');
            }).catch(function (err) {
                notify(err.message || text('error', 'Request failed.'), 'error');
            }).finally(function () {
                setBtn($btn, 'dashicons-plus', text('addCompetitor', 'Add Competitor'), false);
            });
        });

        $(document).on('click', '.aiseo-competitor-analyze', function () {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var id = String($btn.attr('data-id') || $row.attr('data-competitor-id') || '');
            if (!id) {
                return;
            }
            $btn.prop('disabled', true).text(text('analyzing', 'Analyzing...'));
            restRequest('competitor/analyze/' + encodeURIComponent(id), 'POST', {}).then(function (data) {
                var analyzedAt = (data && data.analysis && data.analysis.analyzed_at)
                    ? String(data.analysis.analyzed_at)
                    : new Date().toISOString().slice(0, 19).replace('T', ' ');
                $row.find('.aiseo-comp-analyzed').text(analyzedAt);
                notify(text('competitorAnalyzed', 'Competitor analysis complete.'), 'success');
            }).catch(function (err) {
                notify(err.message || text('error', 'Request failed.'), 'error');
            }).finally(function () {
                $btn.prop('disabled', false).text(text('analyze', 'Analyze'));
            });
        });

        $(document).on('click', '.aiseo-competitor-compare', function () {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var id = String($btn.attr('data-id') || $row.attr('data-competitor-id') || '');
            var compName = $row.find('td').first().text().trim() || id;
            var postId = ($('#aiseo-competitor-compare-post').val() || '').toString().trim();
            var $drawer = $('#aiseo-competitor-compare-drawer');
            if (!id) {
                return;
            }

            $btn.prop('disabled', true).text(text('comparing', 'Comparing...'));
            var querySep = restBase.indexOf('?') !== -1 ? '&' : '?';
            var query = postId ? (querySep + 'post_id=' + encodeURIComponent(postId)) : '';
            restRequest('competitor/compare/' + encodeURIComponent(id) + query, 'GET').then(function (data) {
                var comparison = (data && data.comparison) ? data.comparison : data;
                renderComparisonDrawer($drawer, compName, comparison);
            }).catch(function (err) {
                notify(err.message || text('runAnalyzeFirst', 'Run Analyze first before comparing.'), 'warning');
            }).finally(function () {
                $btn.prop('disabled', false).text(text('compare', 'Compare'));
            });
        });

        $(document).on('click', '.aiseo-competitor-remove', function () {
            var $btn = $(this);
            var $row = $btn.closest('tr');
            var id = String($btn.attr('data-id') || $row.attr('data-competitor-id') || '');
            if (!id) {
                return;
            }
            var runRemove = function () {
                $btn.prop('disabled', true).text(text('removing', 'Removing...'));
                restRequest('competitor/remove/' + encodeURIComponent(id), 'DELETE').then(function () {
                    $row.remove();
                    ensureCompetitorsEmptyRow();
                    notify(text('competitorRemoved', 'Competitor removed.'), 'success');
                }).catch(function (err) {
                    notify(err.message || text('error', 'Request failed.'), 'error');
                    $btn.prop('disabled', false).text(text('remove', 'Remove'));
                });
            };

            if (typeof window.aiseoConfirmButton === 'function') {
                window.aiseoConfirmButton($btn, text('confirmRemove', 'Click again to remove'), runRemove);
            } else {
                runRemove();
            }
        });
    });
})(jQuery);

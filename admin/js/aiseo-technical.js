/**
 * Technical SEO tab.
 *
 * @package AISEO
 */
(function ($) {
    'use strict';

    if (typeof aiseoAdmin === 'undefined') {
        return;
    }

    var i18n = window.aiseoTechnical && aiseoTechnical.i18n ? aiseoTechnical.i18n : {};
    var currentPage = 1;
    var perPage = 10;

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
        return $('<div class="notice is-dismissible"></div>')
            .addClass('notice-' + safeType)
            .append($('<p></p>').text(String(message || '')));
    }

    function loadRedirects(page) {
        page = Math.max(1, parseInt(page, 10) || 1);
        currentPage = page;
        var $container = $('#aiseo-redirects-list');
        if (!$container.length) {
            return;
        }
        $container.empty().append($('<p class="aiseo-muted"></p>').text(text('loading', 'Loading redirects...')));

        $.ajax({
            url: aiseoAdmin.ajaxUrl,
            type: 'POST',
            data: {
                action: 'aiseo_list_redirects',
                nonce: aiseoAdmin.nonce
            },
            success: function (response) {
                $container.empty();
                if (response && response.success && Array.isArray(response.data) && response.data.length > 0) {
                    var redirects = response.data;
                    var totalPages = Math.max(1, Math.ceil(redirects.length / perPage));
                    if (page > totalPages) {
                        page = totalPages;
                        currentPage = page;
                    }
                    var start = (page - 1) * perPage;
                    var pageRedirects = redirects.slice(start, start + perPage);

                    var $wrap = $('<div class="aiseo-table-wrap"></div>');
                    var $table = $('<table class="wp-list-table widefat fixed striped"></table>');
                    var $thead = $('<thead></thead>').append(
                        $('<tr></tr>')
                            .append($('<th scope="col"></th>').text(text('from', 'From URL')))
                            .append($('<th scope="col"></th>').text(text('to', 'To URL')))
                            .append($('<th scope="col"></th>').text(text('type', 'Type')))
                            .append($('<th scope="col"></th>').text(text('regex', 'Regex')))
                            .append($('<th scope="col"></th>').text(text('hits', 'Hits')))
                            .append($('<th scope="col"></th>').text(text('actions', 'Actions')))
                    );
                    var $tbody = $('<tbody></tbody>');

                    $.each(pageRedirects, function (i, redirect) {
                        var fromUrl = String(redirect.from_url || redirect.from || '');
                        var toUrl = String(redirect.to_url || redirect.to || '');
                        var rType = String(redirect.type || '');
                        var isRegex = Boolean(redirect.is_regex);
                        var hits = parseInt(redirect.hits, 10) || 0;
                        var id = String(redirect.id == null ? '' : redirect.id);

                        var $tr = $('<tr></tr>');
                        $tr.append($('<td></td>').append($('<code></code>').text(fromUrl)));

                        var $toTd = $('<td></td>');
                        if (toUrl && isSafeUrl(toUrl) && !isRegex) {
                            $toTd.append(
                                $('<a></a>')
                                    .attr({ href: toUrl, target: '_blank', rel: 'noopener noreferrer' })
                                    .append($('<code></code>').text(toUrl))
                            );
                        } else {
                            $toTd.append($('<code></code>').text(toUrl));
                        }
                        $tr.append($toTd);

                        $tr.append($('<td></td>').append($('<span class="aiseo-badge"></span>').text(rType)));
                        $tr.append($('<td></td>').text(isRegex ? text('yes', 'Yes') : text('no', 'No')));
                        $tr.append($('<td class="aiseo-num"></td>').text(String(hits)));

                        var $delBtn = $('<button type="button" class="button button-small aiseo-delete-redirect"></button>')
                            .attr('data-id', id);
                        setBtn($delBtn, 'dashicons-trash', text('delete', 'Delete'), false);
                        $tr.append($('<td></td>').append($delBtn));

                        $tbody.append($tr);
                    });

                    $table.append($thead).append($tbody);
                    $wrap.append($table);
                    $container.append($wrap);

                    if (totalPages > 1) {
                        var $nav = $('<div class="tablenav aiseo-redirect-nav"></div>');
                        var $pages = $('<div class="tablenav-pages"></div>');
                        $pages.append(
                            $('<span class="displaying-num aiseo-num"></span>').text(redirects.length + ' ' + text('items', 'items'))
                        );
                        var $links = $('<span class="pagination-links"></span>');
                        if (page > 1) {
                            $links.append(
                                $('<button type="button" class="button button-small aiseo-redirect-page"></button>')
                                    .attr('data-page', String(page - 1))
                                    .text('\u2039 ' + text('previous', 'Previous'))
                            );
                            $links.append(document.createTextNode(' '));
                        }
                        $links.append(
                            $('<span class="paging-input"></span>').append(
                                $('<span class="tablenav-paging-text aiseo-num"></span>')
                                    .text(page + ' ' + text('of', 'of') + ' ')
                                    .append($('<span class="total-pages"></span>').text(String(totalPages)))
                            )
                        );
                        if (page < totalPages) {
                            $links.append(document.createTextNode(' '));
                            $links.append(
                                $('<button type="button" class="button button-small aiseo-redirect-page"></button>')
                                    .attr('data-page', String(page + 1))
                                    .text(text('next', 'Next') + ' \u203a')
                            );
                        }
                        $pages.append($links);
                        $nav.append($pages);
                        $container.append($nav);
                    }
                } else {
                    $container.append(
                        $('<p class="aiseo-muted"></p>').text(text('none', 'No redirects found. Create one above to get started.'))
                    );
                }
            },
            error: function () {
                $container.empty().append(
                    $('<p class="aiseo-index-warn"></p>').text(text('loadError', 'Error loading redirects.'))
                );
            }
        });
    }

    $(function () {
        sessionStorage.removeItem('aiseo_nonce_refresh_attempted');

        $('#aiseo-redirect-form').on('submit', function (e) {
            e.preventDefault();
            var $form = $(this);
            var $btn = $form.find('button[type="submit"]');
            var fromUrl = ($form.find('[name="from_url"]').val() || '').toString().trim();
            var toUrl = ($form.find('[name="to_url"]').val() || '').toString().trim();
            var redirectType = String($form.find('[name="redirect_type"]').val() || '301');
            var isRegex = $form.find('[name="is_regex"]').is(':checked') ? 1 : 0;

            if (redirectType !== '410' && toUrl && !isSafeUrl(toUrl)) {
                if (typeof window.aiseoNotify === 'function') {
                    window.aiseoNotify(text('invalidUrl', 'Destination URL must start with /, http://, or https://.'), 'warning');
                }
                return;
            }

            setBtn($btn, 'dashicons-update dashicons-spin', text('adding', 'Adding...'), true);
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_add_redirect',
                    nonce: aiseoAdmin.nonce,
                    from_url: fromUrl,
                    to_url: toUrl,
                    redirect_type: redirectType,
                    is_regex: isRegex
                },
                success: function (response) {
                    $form.prevAll('.notice').first().remove();
                    if (response && response.success) {
                        $form.before(noticeNode('success', text('added', 'Redirect added.')));
                        $form[0].reset();
                        loadRedirects(1);
                    } else {
                        $form.before(noticeNode('error', String((response && response.data) || text('error', 'Error'))));
                    }
                },
                error: function () {
                    $form.before(noticeNode('error', text('loadError', 'Request failed.')));
                },
                complete: function () {
                    setBtn($btn, 'dashicons-plus', text('addRedirect', 'Add Redirect'), false);
                }
            });
        });

        $(document).on('click', '.aiseo-redirect-page', function (e) {
            e.preventDefault();
            loadRedirects(parseInt($(this).attr('data-page'), 10) || 1);
        });

        $('#aiseo-refresh-redirects').on('click', function () {
            loadRedirects(currentPage);
        });

        $(document).on('click', '.aiseo-delete-redirect', function () {
            var $btn = $(this);
            var confirmLabel = text('deleteConfirmShort', 'Click again to delete');
            var runDelete = function () {
                setBtn($btn, 'dashicons-update dashicons-spin', text('deleting', 'Deleting...'), true);
                $.ajax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_delete_redirect',
                        nonce: aiseoAdmin.nonce,
                        redirect_id: $btn.attr('data-id')
                    },
                    success: function (response) {
                        if (response && response.success) {
                            loadRedirects(currentPage);
                        } else {
                            if (typeof window.aiseoNotify === 'function') {
                                window.aiseoNotify(text('error', 'Error') + ': ' + String((response && response.data) || ''), 'error');
                            }
                            setBtn($btn, 'dashicons-trash', text('delete', 'Delete'), false);
                        }
                    },
                    error: function () {
                        if (typeof window.aiseoNotify === 'function') {
                            window.aiseoNotify(text('error', 'Error'), 'error');
                        }
                        setBtn($btn, 'dashicons-trash', text('delete', 'Delete'), false);
                    }
                });
            };

            if (typeof window.aiseoConfirmButton === 'function') {
                window.aiseoConfirmButton($btn, confirmLabel, runDelete);
            } else {
                runDelete();
            }
        });

        loadRedirects(1);

        $('#aiseo-regenerate-sitemap').on('click', function () {
            var $btn = $(this);
            setBtn($btn, 'dashicons-update dashicons-spin', text('regenerating', 'Regenerating...'), true);
            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_regenerate_sitemap',
                    nonce: aiseoAdmin.nonce
                },
                success: function (response) {
                    if (typeof window.aiseoNotify === 'function') {
                        window.aiseoNotify(
                            response && response.success
                                ? text('sitemapOk', 'Sitemap regenerated successfully!')
                                : (text('error', 'Error') + ': ' + String((response && response.data) || '')),
                            response && response.success ? 'success' : 'error'
                        );
                    }
                },
                error: function () {
                    if (typeof window.aiseoNotify === 'function') {
                        window.aiseoNotify(text('error', 'Error'), 'error');
                    }
                },
                complete: function () {
                    setBtn($btn, 'dashicons-update', text('regenerate', 'Regenerate Sitemap'), false);
                }
            });
        });
    });
})(jQuery);

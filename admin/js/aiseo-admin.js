/**
 * AISEO Admin JavaScript
 *
 * @package AISEO
 * @since 1.0.0
 */

(function ($) {
    'use strict';

    /**
     * Validate URL scheme before assigning to href/src attributes.
     * Allows http(s) URLs and site-relative paths starting with '/'.
     *
     * @param {string} url
     * @return {boolean}
     */
    window.aiseoIsSafeUrl = function (url) {
        return typeof url === 'string' && /^(https?:\/\/|\/(?!\/))/i.test(url.trim());
    };

    /**
     * Safely set a button's icon + text label using DOM nodes.
     *
     * @param {jQuery|HTMLElement} $btn
     * @param {string} iconClass Dashicon class (e.g. 'dashicons-edit') or empty string.
     * @param {string} label Plain text label.
     */
    window.aiseoSetButtonLabel = function ($btn, iconClass, label) {
        var el = $btn && $btn.jquery ? $btn[0] : $btn;
        if (!el) {
            return;
        }
        el.textContent = '';
        if (iconClass) {
            var span = document.createElement('span');
            span.className = 'dashicons ' + String(iconClass).replace(/[^a-zA-Z0-9_\-\s]/g, '');
            span.setAttribute('aria-hidden', 'true');
            el.appendChild(span);
            el.appendChild(document.createTextNode(' '));
        }
        el.appendChild(document.createTextNode(String(label == null ? '' : label)));
    };

    /**
     * Accessible, non-blocking toast notifications.
     *
     * @param {string} message
     * @param {string} [type] 'success' | 'error' | 'warning' | 'info'
     */
    window.aiseoNotify = function (message, type) {
        var region = document.getElementById('aiseo-toast-region');
        if (!region) {
            region = document.createElement('div');
            region.id = 'aiseo-toast-region';
            region.className = 'aiseo-toast-region';
            region.setAttribute('aria-live', 'polite');
            document.body.appendChild(region);
        }
        var toast = document.createElement('div');
        var tone = (type === 'error' || type === 'warning' || type === 'success') ? type : 'info';
        toast.className = 'aiseo-toast aiseo-toast-' + tone;
        toast.setAttribute('role', tone === 'error' ? 'alert' : 'status');

        var textSpan = document.createElement('span');
        textSpan.textContent = String(message || '');
        toast.appendChild(textSpan);

        var closeBtn = document.createElement('button');
        closeBtn.type = 'button';
        closeBtn.className = 'aiseo-toast-close';
        closeBtn.setAttribute('aria-label', 'Dismiss');
        closeBtn.textContent = '\u00d7';
        closeBtn.addEventListener('click', function () {
            toast.remove();
        });
        toast.appendChild(closeBtn);
        region.appendChild(toast);

        window.setTimeout(function () {
            toast.classList.add('is-leaving');
            window.setTimeout(function () {
                toast.remove();
            }, 220);
        }, 4200);
    };

    /**
     * Accessible non-blocking inline two-step confirm button.
     * First click enters confirming state for 4 seconds; second click invokes onConfirm().
     *
     * @param {jQuery|HTMLElement} btn
     * @param {string} confirmLabel
     * @param {Function} onConfirm
     */
    window.aiseoConfirmButton = function (btn, confirmLabel, onConfirm) {
        var $btn = btn && btn.jquery ? btn : $(btn);
        if (!$btn.length) {
            return;
        }
        var existingTimer = $btn.data('aiseo-confirm-timer');
        if ($btn.data('aiseo-confirming')) {
            if (existingTimer) {
                window.clearTimeout(existingTimer);
            }
            $btn.removeData('aiseo-confirming').removeData('aiseo-confirm-timer').removeClass('is-confirming');
            var savedNodes = $btn.data('aiseo-confirm-orig');
            if (savedNodes) {
                $btn.empty().append(savedNodes);
                $btn.removeData('aiseo-confirm-orig');
            }
            if (typeof onConfirm === 'function') {
                onConfirm();
            }
            return;
        }

        $btn.data('aiseo-confirm-orig', $btn.contents().clone());
        $btn.data('aiseo-confirming', true).addClass('is-confirming');
        window.aiseoSetButtonLabel($btn, 'dashicons-warning', confirmLabel || 'Click again to confirm');

        var timer = window.setTimeout(function () {
            if ($btn.data('aiseo-confirming')) {
                $btn.removeData('aiseo-confirming').removeData('aiseo-confirm-timer').removeClass('is-confirming');
                var orig = $btn.data('aiseo-confirm-orig');
                if (orig) {
                    $btn.empty().append(orig);
                    $btn.removeData('aiseo-confirm-orig');
                }
            }
        }, 4000);
        $btn.data('aiseo-confirm-timer', timer);
    };

    if (typeof aiseoAdmin === 'undefined') {
        return;
    }

    // Global nonce management
    window.aiseoNonce = {
        current: aiseoAdmin.nonce,
        refreshing: false,

        get: function () {
            return this.current;
        },

        refresh: function (callback) {
            var self = this;
            if (this.refreshing) {
                window.setTimeout(function () {
                    if (callback) {
                        callback(self.current);
                    }
                }, 100);
                return;
            }

            this.refreshing = true;

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: aiseoAdmin.nonceRefreshAction,
                    nonce: aiseoAdmin.refreshNonce
                },
                success: function (response) {
                    self.refreshing = false;
                    if (response && response.success && response.data && response.data.nonce) {
                        self.current = response.data.nonce;
                        aiseoAdmin.nonce = response.data.nonce;
                        if (callback) {
                            callback(self.current);
                        }
                    } else if (callback) {
                        callback(null);
                    }
                },
                error: function () {
                    self.refreshing = false;
                    if (callback) {
                        callback(null);
                    }
                }
            });
        }
    };

    /**
     * Enhanced AJAX wrapper with automatic nonce refresh (retries at most once).
     */
    window.aiseoAjax = function (options) {
        if (!options.data) {
            options.data = {};
        }
        if (typeof options.data === 'object' && !(options.data instanceof FormData)) {
            options.data.nonce = window.aiseoNonce.get();
        }

        var originalError = options.error;
        var originalSuccess = options.success;
        var retried = false;

        function isNonceFailureMessage(val) {
            if (typeof val !== 'string') {
                return false;
            }
            var trimmed = val.trim();
            return trimmed === '-1' || /nonce|expired|security check/i.test(trimmed);
        }

        options.success = function (response) {
            var errPayload = response && !response.success
                ? (typeof response.data === 'string'
                    ? response.data
                    : (response.data && typeof response.data.message === 'string' ? response.data.message : ''))
                : '';

            if (!retried && response && !response.success && isNonceFailureMessage(errPayload)) {
                retried = true;
                window.aiseoNonce.refresh(function (newNonce) {
                    if (newNonce) {
                        if (options.data instanceof FormData) {
                            options.data.set('nonce', newNonce);
                        } else {
                            options.data.nonce = newNonce;
                        }
                        $.ajax(options);
                    } else {
                        window.aiseoNotify(
                            (aiseoAdmin.strings && aiseoAdmin.strings.sessionExpired) || 'Session expired. Please refresh the page.',
                            'error'
                        );
                        if (originalError) {
                            originalError(null, 'error', 'Nonce refresh failed');
                        }
                    }
                });
                return;
            }

            if (originalSuccess) {
                originalSuccess(response);
            }
        };

        options.error = function (xhr, status, error) {
            var respText = xhr && typeof xhr.responseText === 'string' ? xhr.responseText : '';
            if (!retried && xhr && xhr.status === 403 && isNonceFailureMessage(respText)) {
                retried = true;
                window.aiseoNonce.refresh(function (newNonce) {
                    if (newNonce) {
                        if (options.data instanceof FormData) {
                            options.data.set('nonce', newNonce);
                        } else {
                            options.data.nonce = newNonce;
                        }
                        $.ajax(options);
                    } else {
                        window.aiseoNotify(
                            (aiseoAdmin.strings && aiseoAdmin.strings.sessionExpired) || 'Session expired. Please refresh the page.',
                            'error'
                        );
                        if (originalError) {
                            originalError(xhr, status, error);
                        }
                    }
                });
                return;
            }

            if (originalError) {
                originalError(xhr, status, error);
            }
        };

        return $.ajax(options);
    };

    var AISEO_Admin = {

        init: function () {
            this.bindEvents();
            this.initTooltips();
            this.setupNonceRefresh();
        },

        setupNonceRefresh: function () {
            window.setInterval(function () {
                window.aiseoNonce.refresh();
            }, 10 * 60 * 1000);
        },

        bindEvents: function () {
            $(document).on('click', '.aiseo-load-stats', this.loadStats);
            $(document).on('submit', '.aiseo-ajax-form', this.handleFormSubmit);
        },

        initTooltips: function () {
            if (typeof $.fn.tooltip !== 'undefined') {
                $('[data-tooltip]').tooltip();
            }
        },

        loadStats: function (e) {
            e.preventDefault();

            var $btn = $(this);
            var statType = $btn.data('stat-type');
            var $container = $btn.closest('.aiseo-card, .aiseo-widget').find('.aiseo-stat-container');

            AISEO_Admin.setLoading($btn, true);

            window.aiseoAjax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_admin_action',
                    action_type: 'get_stats',
                    stat_type: statType
                },
                success: function (response) {
                    if (response && response.success) {
                        AISEO_Admin.displayStats($container, response.data);
                    } else {
                        var msg = response && response.data && response.data.message ? response.data.message : String((response && response.data) || 'Error');
                        AISEO_Admin.showNotice('error', aiseoAdmin.strings.error, msg);
                    }
                },
                error: function () {
                    AISEO_Admin.showNotice('error', aiseoAdmin.strings.error, 'AJAX request failed');
                },
                complete: function () {
                    AISEO_Admin.setLoading($btn, false);
                }
            });
        },

        handleFormSubmit: function (e) {
            e.preventDefault();

            var $form = $(this);
            var $submitBtn = $form.find('[type="submit"]');
            var formData = $form.serialize();

            AISEO_Admin.setLoading($submitBtn, true);

            $.ajax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: formData + '&nonce=' + encodeURIComponent(window.aiseoNonce.get()),
                success: function (response) {
                    if (response && response.success) {
                        var msg = response.data && response.data.message ? response.data.message : String(response.data || '');
                        AISEO_Admin.showNotice('success', aiseoAdmin.strings.success, msg);
                        if (response.data && response.data.reload) {
                            window.setTimeout(function () {
                                window.location.reload();
                            }, 1500);
                        }
                    } else {
                        var errMsg = response && response.data && response.data.message ? response.data.message : String((response && response.data) || 'Error');
                        AISEO_Admin.showNotice('error', aiseoAdmin.strings.error, errMsg);
                    }
                },
                error: function () {
                    AISEO_Admin.showNotice('error', aiseoAdmin.strings.error, 'AJAX request failed');
                },
                complete: function () {
                    AISEO_Admin.setLoading($submitBtn, false);
                }
            });
        },

        displayAnalysisResults: function (data) {
            var $container = $('.aiseo-analysis-results');
            if (!$container.length || !data || typeof data !== 'object') {
                return;
            }

            var $card = $('<div class="aiseo-card"></div>');
            var $header = $('<div class="aiseo-card-header"></div>');
            $header.append($('<h3 class="aiseo-card-title"></h3>').text('Analysis Results'));

            var score = parseInt(data.overall_score, 10) || 0;
            $header.append(
                $('<span></span>')
                    .addClass('aiseo-badge aiseo-badge-' + AISEO_Admin.getScoreBadge(score))
                    .text('Score: ' + score + '/100')
            );
            $card.append($header);

            var $body = $('<div class="aiseo-card-body"></div>');
            $.each(data, function (key, value) {
                if (key !== 'overall_score' && value && typeof value === 'object') {
                    var $metric = $('<div class="aiseo-metric"></div>');
                    $metric.append($('<strong></strong>').text(AISEO_Admin.formatKey(key) + ': '));
                    var displayVal = typeof value.score !== 'undefined'
                        ? String(value.score) + (value.message ? ' — ' + String(value.message) : '')
                        : JSON.stringify(value);
                    $metric.append($('<span></span>').text(displayVal));
                    $body.append($metric);
                }
            });
            $card.append($body);

            $container.empty().append($card).removeAttr('hidden').show();
        },

        displayStats: function ($container, data) {
            if (!$container || !$container.length || !data || typeof data !== 'object') {
                return;
            }
            var $grid = $('<div class="aiseo-stat-grid"></div>');
            $.each(data, function (key, value) {
                var $item = $('<div class="aiseo-stat-item"></div>');
                $item.append($('<div class="aiseo-stat-value"></div>').text(String(value == null ? '' : value)));
                $item.append($('<div class="aiseo-stat-label"></div>').text(AISEO_Admin.formatKey(key)));
                $grid.append($item);
            });
            $container.empty().append($grid);
        },

        setLoading: function ($element, loading) {
            if (!$element || !$element.length) {
                return;
            }
            if (loading) {
                $element.data('aiseo-original-nodes', $element.contents().clone());
                $element.prop('disabled', true).addClass('aiseo-loading');
                var el = $element[0];
                el.textContent = '';
                var spinner = document.createElement('span');
                spinner.className = 'aiseo-spinner';
                spinner.setAttribute('aria-hidden', 'true');
                el.appendChild(spinner);
                el.appendChild(document.createTextNode(' ' + ((aiseoAdmin.strings && aiseoAdmin.strings.generating) || 'Loading...')));
            } else {
                $element.prop('disabled', false).removeClass('aiseo-loading');
                var saved = $element.data('aiseo-original-nodes');
                if (saved) {
                    $element.empty().append(saved);
                    $element.removeData('aiseo-original-nodes');
                }
            }
        },

        showNotice: function (type, title, message) {
            var text = '';
            if (title && message) {
                text = String(title) + ' ' + String(message);
            } else {
                text = String(message || title || '');
            }
            window.aiseoNotify(text, type);
        },

        getScoreBadge: function (score) {
            if (score >= 80) {
                return 'success';
            }
            if (score >= 60) {
                return 'warning';
            }
            return 'error';
        },

        formatKey: function (key) {
            return String(key || '').replace(/_/g, ' ').replace(/\b\w/g, function (l) {
                return l.toUpperCase();
            });
        }
    };

    /**
     * Render title/description format template preview string with realistic sample tokens.
     */
    function renderTemplatePreview(template, sep, inputId) {
        var $titlesSection = $('#aiseo-settings-titles');
        var domSiteName = $titlesSection.length ? String($titlesSection.data('sitename') || '') : '';
        var domTagline = $titlesSection.length ? String($titlesSection.data('tagline') || '') : '';
        var siteName = domSiteName || ((aiseoAdmin && aiseoAdmin.siteName) ? String(aiseoAdmin.siteName) : 'My WordPress Site');
        var tagline = domTagline || ((aiseoAdmin && aiseoAdmin.siteTagline) ? String(aiseoAdmin.siteTagline) : 'Just another WordPress site');
        var separator = sep || '|';
        var replacements = {
            '%title%': 'How to Optimize Your WordPress Site',
            '%sep%': separator,
            '%sitename%': siteName,
            '%tagline%': tagline,
            '%term%': 'SEO Guides',
            '%author%': 'Alex Morgan',
            '%date%': 'May 2026',
            '%archive_type%': 'Articles',
            '%search%': 'wordpress seo',
            '%page%': 'Page 2 of 5',
            '%excerpt%': 'Practical steps to improve crawlability, schema markup, and search snippets.',
            '%content%': 'Practical steps to improve crawlability, schema markup, and search snippets.',
            '%term_description%': 'In-depth tutorials and best practices for search optimization.',
            '%author_bio%': 'WordPress engineer and technical SEO specialist.'
        };
        var fields = /^aiseo_template_(post|page|post_type_[a-z0-9_-]+)_(title|description)$/.test(inputId)
            ? ($titlesSection.data('field-samples') || {})
            : {};
        var out = String(template || '').replace(/%(?:field_[^%\s]*|[a-z_]+)%/g, function (token) {
            if (Object.prototype.hasOwnProperty.call(replacements, token)) {
                return replacements[token];
            }
            if (token.indexOf('%field_') === 0) {
                return Object.prototype.hasOwnProperty.call(fields, token) ? fields[token] : '';
            }
            return token;
        });
        return out.replace(/\s{2,}/g, ' ').trim();
    }

    /**
     * Insert text token at the cursor position of an input/textarea.
     */
    function insertAtCursor(el, token) {
        if (!el) {
            return;
        }
        var val = String(el.value || '');
        var start = typeof el.selectionStart === 'number' ? el.selectionStart : val.length;
        var end = typeof el.selectionEnd === 'number' ? el.selectionEnd : val.length;
        var before = val.slice(0, start);
        var after = val.slice(end);
        var needsLeadingSpace = before.length > 0 && !/\s$/.test(before);
        var needsTrailingSpace = after.length > 0 && !/^\s/.test(after);
        var insertion = (needsLeadingSpace ? ' ' : '') + token + (needsTrailingSpace ? ' ' : '');
        el.value = before + insertion + after;
        var newPos = before.length + insertion.length;
        el.focus();
        if (typeof el.setSelectionRange === 'function') {
            el.setSelectionRange(newPos, newPos);
        }
        $(el).trigger('input').trigger('change');
    }

    /**
     * Keyboard roving-tabindex navigation helper for WAI-ARIA tablists.
     */
    function handleTablistKeydown($tabs, e) {
        var idx = $tabs.index(e.currentTarget);
        if (idx === -1) {
            return;
        }
        var nextIdx = idx;
        if (e.key === 'ArrowRight' || e.key === 'ArrowDown') {
            nextIdx = (idx + 1) % $tabs.length;
        } else if (e.key === 'ArrowLeft' || e.key === 'ArrowUp') {
            nextIdx = (idx - 1 + $tabs.length) % $tabs.length;
        } else if (e.key === 'Home') {
            nextIdx = 0;
        } else if (e.key === 'End') {
            nextIdx = $tabs.length - 1;
        } else {
            return;
        }
        e.preventDefault();
        var $target = $tabs.eq(nextIdx);
        $target.trigger('focus').trigger('click');
    }

    $(document).ready(function () {
        AISEO_Admin.init();

        // Media Library pickers
        $(document).on('click', '.aiseo-media-select', function (e) {
            e.preventDefault();
            if (typeof wp === 'undefined' || !wp.media) {
                return;
            }
            var $button = $(this);
            var frame = wp.media({
                title: $button.text(),
                library: { type: 'image' },
                multiple: false
            });
            frame.on('select', function () {
                var attachment = frame.state().get('selection').first().toJSON();
                var target = String($button.data('target') || '');
                var preview = String($button.data('preview') || '');
                var targetEl = target ? document.getElementById(target) : null;
                var previewEl = preview ? document.getElementById(preview) : null;
                if (targetEl) {
                    $(targetEl).val(attachment.id).trigger('change');
                }
                if (previewEl) {
                    var src = (attachment.sizes && attachment.sizes.medium) ? attachment.sizes.medium.url : attachment.url;
                    if (window.aiseoIsSafeUrl(src)) {
                        $(previewEl).attr('src', src).removeAttr('hidden');
                    }
                }
            });
            frame.open();
        });

        $(document).on('click', '.aiseo-media-clear', function (e) {
            e.preventDefault();
            var $button = $(this);
            var target = String($button.data('target') || '');
            var preview = String($button.data('preview') || '');
            var targetEl = target ? document.getElementById(target) : null;
            var previewEl = preview ? document.getElementById(preview) : null;
            if (targetEl) {
                $(targetEl).val('').trigger('change');
            }
            if (previewEl) {
                $(previewEl).attr('src', '').attr('hidden', 'hidden');
            }
        });

        // 404 Monitor: Add 301 redirect and smoothly remove resolved row
        $(document).on('click', '.aiseo-404-add-redirect', function () {
            var $btn = $(this);
            var from = $btn.data('from');
            var to = ($btn.closest('td').find('.aiseo-404-target').val() || '').toString().trim();
            if (!from || !to) {
                window.aiseoNotify((aiseoAdmin.strings && aiseoAdmin.strings.enterTargetUrl) || 'Please enter a target URL.', 'warning');
                return;
            }
            $btn.prop('disabled', true);
            window.aiseoAjax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_add_redirect',
                    from_url: from,
                    to_url: to,
                    redirect_type: '301'
                },
                success: function (response) {
                    if (response && response.success) {
                        var okMsg = (aiseoAdmin.strings && aiseoAdmin.strings.redirectAdded) || 'Redirect added.';
                        window.aiseoNotify(okMsg, 'success');
                        var $row = $btn.closest('tr');
                        $row.fadeOut(250, function () {
                            $row.remove();
                        });
                        var $totalEl = $('#aiseo-404-total-count');
                        if ($totalEl.length) {
                            var curTotal = parseInt(String($totalEl.text() || '0').replace(/[^0-9]/g, ''), 10) || 0;
                            var nextTotal = Math.max(0, curTotal - 1);
                            $totalEl.text(String(nextTotal));
                            if (nextTotal === 0) {
                                $totalEl.closest('.aiseo-kpi-card').removeClass('is-warn');
                            }
                        }
                        var $tabBadge = $('#aiseo-mon-tab-404 .aiseo-badge');
                        if ($tabBadge.length) {
                            var curBadge = parseInt(String($tabBadge.text() || '0').replace(/[^0-9]/g, ''), 10) || 0;
                            var nextBadge = Math.max(0, curBadge - 1);
                            if (nextBadge > 0) {
                                $tabBadge.text(String(nextBadge));
                            } else {
                                $tabBadge.remove();
                            }
                        }
                    } else {
                        var errMsg = (response && response.data) ? String(response.data) : 'Could not add redirect.';
                        window.aiseoNotify(errMsg, 'error');
                        $btn.siblings('.aiseo-404-notice').remove();
                        $btn.after($('<span class="aiseo-404-notice aiseo-index-warn"></span>').text(' ' + errMsg));
                    }
                },
                error: function () {
                    window.aiseoNotify((aiseoAdmin.strings && aiseoAdmin.strings.error) || 'Could not add redirect.', 'error');
                },
                complete: function () {
                    $btn.prop('disabled', false);
                }
            });
        });

        // Settings: Clear All Caches (non-blocking two-step inline confirm)
        $(document).on('click', '#aiseo-clear-cache', function (e) {
            e.preventDefault();
            var $btn = $(this);
            var confirmLabel = (aiseoAdmin.strings && aiseoAdmin.strings.confirmClearCache) || 'Click again to clear caches';
            window.aiseoConfirmButton($btn, confirmLabel, function () {
                AISEO_Admin.setLoading($btn, true);
                window.aiseoAjax({
                    url: aiseoAdmin.ajaxUrl,
                    type: 'POST',
                    data: {
                        action: 'aiseo_clear_cache'
                    },
                    success: function (response) {
                        if (response && response.success) {
                            var msg = (response.data && response.data.message)
                                ? String(response.data.message)
                                : (typeof response.data === 'string' && response.data ? response.data : 'All AISEO caches cleared.');
                            window.aiseoNotify(msg, 'success');
                        } else {
                            var errMsg = (response && response.data && response.data.message)
                                ? String(response.data.message)
                                : String((response && response.data) || 'Could not clear caches.');
                            window.aiseoNotify(errMsg, 'error');
                        }
                    },
                    error: function () {
                        window.aiseoNotify((aiseoAdmin.strings && aiseoAdmin.strings.error) || 'Could not clear caches.', 'error');
                    },
                    complete: function () {
                        AISEO_Admin.setLoading($btn, false);
                    }
                });
            });
        });

        // Dashboard: Async Orphan Posts Loader
        $('[data-aiseo-async-orphans="1"]').each(function () {
            var $container = $(this);
            window.aiseoAjax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_dashboard_orphans'
                },
                success: function (response) {
                    $container.empty();
                    if (!response || !response.success) {
                        $container.append($('<p class="aiseo-muted"></p>').text('Could not check orphan posts.'));
                        return;
                    }
                    var data = response.data || {};
                    var orphans = Array.isArray(data) ? data : (Array.isArray(data.orphans) ? data.orphans : []);
                    var totalCount = typeof data.total === 'number'
                        ? data.total
                        : (typeof data.count === 'number' ? data.count : orphans.length);
                    var $countBadge = $('[data-aiseo-orphan-count], #aiseo-orphan-count');
                    if ($countBadge.length) {
                        $countBadge.text(data.complete === false ? '…' : String(totalCount));
                        if (totalCount > 0) {
                            $countBadge.closest('.aiseo-audit-chip').addClass('is-alert');
                        } else {
                            $countBadge.closest('.aiseo-audit-chip').removeClass('is-alert');
                        }
                    }
                    if (!orphans.length) {
                        $container.append($('<p class="aiseo-muted"></p>').text(data.complete === false ? 'Indexing incoming links. Check again later.' : 'No orphan posts found.'));
                        return;
                    }
                    var $list = $('<ul class="aiseo-list-compact"></ul>');
                    $.each(orphans.slice(0, 10), function (i, item) {
                        var $li = $('<li></li>');
                        var title = (item && (item.title || item.post_title)) ? String(item.title || item.post_title) : 'Untitled';
                        var url = (item && (item.repair_url || item.edit_url || item.url || item.permalink)) ? String(item.repair_url || item.edit_url || item.url || item.permalink) : '';
                        if (url && window.aiseoIsSafeUrl(url)) {
                            $li.append($('<a></a>').attr('href', url).text(title));
                        } else {
                            $li.text(title);
                        }
                        $list.append($li);
                    });
                    $container.append($list);
                },
                error: function () {
                    $container.empty().append($('<p class="aiseo-muted"></p>').text('Could not load orphan posts.'));
                }
            });
        });

        // Easy / Advanced mode toggle
        $(document).on('click', '.aiseo-mode-btn', function () {
            var $btn = $(this);
            var mode = $btn.data('mode') === 'advanced' ? 'advanced' : 'easy';
            var $wrap = $('.aiseo-admin-wrap');
            $wrap.removeClass('aiseo-mode-easy aiseo-mode-advanced').addClass('aiseo-mode-' + mode).attr('data-aiseo-mode', mode);
            $('.aiseo-mode-btn').removeClass('is-active').attr('aria-pressed', 'false');
            $btn.addClass('is-active').attr('aria-pressed', 'true');
            window.aiseoAjax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_set_ui_mode',
                    mode: mode
                },
                success: function (res) {
                    if (res && res.success) {
                        var msg = mode === 'advanced'
                            ? ((aiseoAdmin.strings && aiseoAdmin.strings.advancedModeEnabled) || 'Advanced mode active.')
                            : ((aiseoAdmin.strings && aiseoAdmin.strings.easyModeEnabled) || 'Easy mode active.');
                        window.aiseoNotify(msg, 'success');
                    }
                }
            });
        });

        // "More tools" dropdown in Easy mode (with full keyboard nav & focus return)
        function closeMoreMenu(returnFocus) {
            var $openToggle = $('.aiseo-nav-more-toggle[aria-expanded="true"]');
            $('.aiseo-nav-more-menu').attr('hidden', 'hidden');
            $('.aiseo-nav-more-toggle').attr('aria-expanded', 'false');
            if (returnFocus && $openToggle.length) {
                $openToggle.first().trigger('focus');
            }
        }

        $(document).on('click', '.aiseo-nav-more-toggle', function (e) {
            e.preventDefault();
            e.stopPropagation();
            var $btn = $(this);
            var $menu = $btn.siblings('.aiseo-nav-more-menu');
            var willOpen = $menu.is('[hidden]');
            if (willOpen) {
                $menu.removeAttr('hidden');
                $btn.attr('aria-expanded', 'true');
            } else {
                $menu.attr('hidden', 'hidden');
                $btn.attr('aria-expanded', 'false');
            }
        });

        $(document).on('keydown', '.aiseo-nav-more-toggle', function (e) {
            var $btn = $(this);
            var $menu = $btn.siblings('.aiseo-nav-more-menu');
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                if ($menu.is('[hidden]')) {
                    $menu.removeAttr('hidden');
                    $btn.attr('aria-expanded', 'true');
                }
                $menu.find('.aiseo-nav-dropdown-item, a').first().trigger('focus');
            } else if (e.key === 'Escape' && !$menu.is('[hidden]')) {
                e.preventDefault();
                closeMoreMenu(true);
            }
        });

        $(document).on('keydown', '.aiseo-nav-more-menu', function (e) {
            var $items = $(this).find('.aiseo-nav-dropdown-item, a');
            if (!$items.length) {
                return;
            }
            var idx = $items.index(document.activeElement);
            if (e.key === 'ArrowDown') {
                e.preventDefault();
                $items.eq((idx + 1) % $items.length).trigger('focus');
            } else if (e.key === 'ArrowUp') {
                e.preventDefault();
                $items.eq((idx - 1 + $items.length) % $items.length).trigger('focus');
            } else if (e.key === 'Home') {
                e.preventDefault();
                $items.first().trigger('focus');
            } else if (e.key === 'End') {
                e.preventDefault();
                $items.last().trigger('focus');
            } else if (e.key === 'Escape') {
                e.preventDefault();
                closeMoreMenu(true);
            }
        });

        $(document).on('click', function (e) {
            if (!$(e.target).closest('.aiseo-nav-more').length) {
                closeMoreMenu(false);
            }
        });

        $(document).on('keydown', function (e) {
            if (e.key === 'Escape' && $('.aiseo-nav-more-toggle[aria-expanded="true"]').length) {
                closeMoreMenu(true);
            }
        });

        // Dashboard 1-click core feature toggles
        $(document).on('change', '.aiseo-feature-toggle', function () {
            var $input = $(this);
            var option = $input.data('option');
            var enabled = $input.is(':checked');
            var $card = $input.closest('.aiseo-module-card');
            var $state = $card.find('.aiseo-module-state');
            $input.prop('disabled', true);
            window.aiseoAjax({
                url: aiseoAdmin.ajaxUrl,
                type: 'POST',
                data: {
                    action: 'aiseo_toggle_feature',
                    option: option,
                    enabled: enabled ? '1' : '0'
                },
                success: function (res) {
                    if (res && res.success) {
                        $card.toggleClass('is-active', enabled);
                        $state.text(enabled ? ((aiseoAdmin.strings && aiseoAdmin.strings.featureOn) || 'Active') : ((aiseoAdmin.strings && aiseoAdmin.strings.featureOff) || 'Off'));
                        window.aiseoNotify((aiseoAdmin.strings && aiseoAdmin.strings.saved) || 'Saved', 'success');
                    } else {
                        $input.prop('checked', !enabled);
                        window.aiseoNotify((res && res.data) || 'Could not update feature.', 'error');
                    }
                },
                error: function () {
                    $input.prop('checked', !enabled);
                    window.aiseoNotify((aiseoAdmin.strings && aiseoAdmin.strings.error) || 'Error occurred', 'error');
                },
                complete: function () {
                    $input.prop('disabled', false);
                }
            });
        });

        // Sub-tab tool switcher (AI Content, SEO Tools, Monitoring) + WAI-ARIA keyboard nav
        $('.aiseo-subtabs').each(function () {
            var $tabs = $(this).find('.aiseo-subtab');
            $tabs.each(function () {
                var active = $(this).hasClass('is-active') || $(this).attr('aria-selected') === 'true';
                $(this).attr('tabindex', active ? '0' : '-1');
            });
        });

        $(document).on('click', '.aiseo-subtab', function () {
            var $tab = $(this);
            var panelId = String($tab.data('panel') || '');
            if (!panelId) {
                return;
            }
            var $tablist = $tab.closest('.aiseo-subtabs');
            var $container = $tab.closest('.aiseo-ai-content, .aiseo-seo-tools, .aiseo-monitoring, .aiseo-tab-content');
            $tablist.find('.aiseo-subtab').removeClass('is-active').attr({ 'aria-selected': 'false', tabindex: '-1' });
            $tab.addClass('is-active').attr({ 'aria-selected': 'true', tabindex: '0' });
            $container.find('.aiseo-tool-panel').attr('hidden', 'hidden').removeClass('is-active');
            var panelEl = document.getElementById(panelId);
            if (panelEl) {
                $(panelEl).removeAttr('hidden').addClass('is-active');
            }
        });

        $(document).on('keydown', '.aiseo-subtab', function (e) {
            var $tabs = $(this).closest('.aiseo-subtabs').find('.aiseo-subtab');
            handleTablistKeydown($tabs, e, false);
        });

        if (window.location.hash === '#aiseo-mon-tab-404') {
            $('#aiseo-mon-tab-404').trigger('click');
        }

        // Settings: Character counters ([data-target])
        function updateCharCounter($counter) {
            var targetId = String($counter.data('target') || '');
            var el = targetId ? document.getElementById(targetId) : null;
            if (!el) {
                return;
            }
            var max = parseInt($counter.data('max'), 10);
            if (!max || isNaN(max)) {
                var match = String($counter.text() || '').match(/\/\s*(\d+)/);
                max = match ? parseInt(match[1], 10) : (targetId.indexOf('title') !== -1 ? 60 : 160);
            }
            var minGood = parseInt($counter.data('min'), 10) || (max <= 70 ? 45 : 120);
            var len = String(el.value || '').length;
            $counter.text(len + '/' + max);
            $counter.removeClass('is-good is-warn is-poor');
            if (len === 0) {
                return;
            }
            if (len >= minGood && len <= max) {
                $counter.addClass('is-good');
            } else if (len > max) {
                $counter.addClass('is-poor');
            } else {
                $counter.addClass('is-warn');
            }
        }

        $('.aiseo-char-count[data-target]').each(function () {
            var $counter = $(this);
            var targetId = String($counter.data('target') || '');
            var el = targetId ? document.getElementById(targetId) : null;
            if (el) {
                updateCharCounter($counter);
                $(el).on('input', function () {
                    updateCharCounter($counter);
                });
            }
        });

        // Settings: Live Homepage SERP Preview
        function formatHomePreview(value) {
            var variables = $('#aiseo-home-serp-preview').data('variables') || {};
            return value.replace(/%(sitename|tagline|currentyear|page)%/g, function (token) {
                return token === '%page%' ? '' : (variables[token] === undefined ? token : variables[token]);
            }).replace(/[ \t]+/g, ' ').trim();
        }

        function syncHomeSerpPreview() {
            var titleEl = document.getElementById('aiseo_home_title');
            var descEl = document.getElementById('aiseo_home_description');
            if (!titleEl && !descEl) {
                return;
            }
            var $previewTitle = $('#aiseo-home-preview-title, #aiseo-settings-preview-title, .aiseo-home-serp-title');
            var $previewDesc = $('#aiseo-home-preview-desc, #aiseo-settings-preview-desc, .aiseo-home-serp-desc');
            if (titleEl && $previewTitle.length) {
                var tVal = formatHomePreview(String(titleEl.value || ''));
                var tFallback = $previewTitle.attr('data-fallback') || titleEl.getAttribute('placeholder') || '';
                $previewTitle.text(tVal || tFallback);
            }
            if (descEl && $previewDesc.length) {
                var dVal = formatHomePreview(String(descEl.value || ''));
                var dFallback = $previewDesc.attr('data-fallback') || descEl.getAttribute('placeholder') || '';
                $previewDesc.text(dVal || dFallback);
            }
        }

        $('#aiseo_home_title, #aiseo_home_description').on('input', syncHomeSerpPreview);
        syncHomeSerpPreview();

        // Settings: Title Format separator pills, variable chips, and live template previews
        function refreshAllTemplatePreviews() {
            var sepEl = document.getElementById('aiseo_title_separator');
            var sep = sepEl && sepEl.value.trim() ? sepEl.value.trim() : '|';
            $('.aiseo-sep-pill').each(function () {
                var isMatch = String($(this).attr('data-sep') || '') === sep;
                $(this).toggleClass('is-active', isMatch).attr('aria-pressed', isMatch ? 'true' : 'false');
            });
            $('.aiseo-template-preview').each(function () {
                var $preview = $(this);
                var forId = String($preview.attr('data-preview-for') || '');
                var inputEl = forId ? document.getElementById(forId) : null;
                if (!inputEl) {
                    return;
                }
                var rendered = renderTemplatePreview(inputEl.value, sep, inputEl.id);
                $preview.text(rendered || '—');
            });
        }

        $(document).on('click', '.aiseo-sep-pill', function (e) {
            e.preventDefault();
            var sep = String($(this).attr('data-sep') || '');
            var sepEl = document.getElementById('aiseo_title_separator');
            if (sepEl) {
                sepEl.value = sep;
                $(sepEl).trigger('input').trigger('change');
            }
            refreshAllTemplatePreviews();
        });

        $(document).on('click', '.aiseo-var-chip', function (e) {
            e.preventDefault();
            var $chip = $(this);
            var token = String($chip.attr('data-token') || $chip.text() || '').trim();
            if (!token) {
                return;
            }
            var targetId = String($chip.attr('data-target') || '');
            var targetEl = targetId ? document.getElementById(targetId) : null;
            if (!targetEl) {
                var $nearInput = $chip.closest('.aiseo-form-group').find('input[type="text"], textarea').first();
                targetEl = $nearInput.length ? $nearInput[0] : null;
            }
            if (targetEl) {
                insertAtCursor(targetEl, token);
                refreshAllTemplatePreviews();
            }
        });

        $('#aiseo_title_separator').on('input change', refreshAllTemplatePreviews);
        $('.aiseo-template-preview').each(function () {
            var forId = String($(this).attr('data-preview-for') || '');
            var inputEl = forId ? document.getElementById(forId) : null;
            if (inputEl) {
                $(inputEl).on('input change', refreshAllTemplatePreviews);
            }
        });
        refreshAllTemplatePreviews();

        // Settings: Conditional reveal via [data-depends-on]
        function syncConditionalSections() {
            $('[data-depends-on]').each(function () {
                var el = this;
                var depKey = String(el.getAttribute('data-depends-on') || '');
                var expected = el.getAttribute('data-depends-value');
                if (!depKey) {
                    return;
                }
                var byId = document.getElementById(depKey);
                var $controllers = byId ? $(byId) : $();
                if (!$controllers.length) {
                    $controllers = $('input, select, textarea').filter(function () {
                        return this.name === depKey;
                    });
                }
                if (!$controllers.length) {
                    return;
                }
                var visible = false;
                var firstType = ($controllers.first().attr('type') || '').toLowerCase();
                if (firstType === 'radio') {
                    var checkedVal = $controllers.filter(':checked').val();
                    visible = expected !== null && expected !== '' ? String(checkedVal || '') === String(expected) : Boolean(checkedVal);
                } else if (firstType === 'checkbox') {
                    var isChecked = $controllers.first().is(':checked');
                    visible = (expected === '0' || expected === 'false') ? !isChecked : isChecked;
                } else {
                    var currentVal = String($controllers.first().val() || '');
                    visible = expected !== null && expected !== '' ? currentVal === String(expected) : currentVal !== '';
                }
                el.hidden = !visible;
            });
        }

        if ($('[data-depends-on]').length) {
            $(document).on('change input', 'input, select, textarea', syncConditionalSections);
            syncConditionalSections();
        }

        // Settings section tabs, quick search, show-all toggle, keyboard nav, and unsaved indicator
        var $settingsForm = $('#aiseo-settings-form');
        if ($settingsForm.length) {
            var $sections = $settingsForm.find('.aiseo-form-section[data-section-group]');
            var $navItems = $('.aiseo-settings-nav-item');
            var $showAllBtn = $('#aiseo-settings-show-all');
            var $searchInput = $('#aiseo-settings-search');
            var $searchEmpty = $('#aiseo-settings-search-empty');
            var showAllMode = false;

            var activateGroup = function (groupKey) {
                showAllMode = false;
                $showAllBtn.attr('aria-pressed', 'false').removeClass('is-active');
                $navItems.removeClass('is-active').attr({ 'aria-selected': 'false', tabindex: '-1' });
                $navItems.filter(function () {
                    return $(this).data('group') === groupKey;
                }).addClass('is-active').attr({ 'aria-selected': 'true', tabindex: '0' });
                $sections.each(function () {
                    var $sec = $(this);
                    if ($sec.data('section-group') === groupKey) {
                        $sec.removeAttr('hidden');
                    } else {
                        $sec.attr('hidden', 'hidden');
                    }
                });
                $sections.find('.aiseo-form-group').removeAttr('hidden');
                $searchEmpty.attr('hidden', 'hidden');
                syncConditionalSections();
            };

            // Safe URL hash lookup via document.getElementById (no selector injection)
            var initialGroup = 'general';
            if (window.location.hash) {
                var hashId = window.location.hash.slice(1);
                var targetEl = hashId ? document.getElementById(hashId) : null;
                var $target = targetEl ? $(targetEl) : $();
                if ($target.length && $target.data('section-group')) {
                    initialGroup = $target.data('section-group');
                }
            }
            activateGroup(initialGroup);

            $navItems.on('click', function (e) {
                e.preventDefault();
                $searchInput.val('');
                var groupKey = $(this).data('group');
                activateGroup(groupKey);
                var href = $(this).attr('href');
                if (href && window.history && window.history.replaceState) {
                    window.history.replaceState(null, '', href);
                }
            });

            $navItems.on('keydown', function (e) {
                handleTablistKeydown($navItems, e, true);
            });

            $showAllBtn.on('click', function () {
                showAllMode = !showAllMode;
                $searchInput.val('');
                if (showAllMode) {
                    $showAllBtn.attr('aria-pressed', 'true').addClass('is-active');
                    $navItems.removeClass('is-active').attr({ 'aria-selected': 'false', tabindex: '-1' });
                    $navItems.first().attr('tabindex', '0');
                    $sections.removeAttr('hidden');
                    $sections.find('.aiseo-form-group').removeAttr('hidden');
                    $searchEmpty.attr('hidden', 'hidden');
                    syncConditionalSections();
                } else {
                    activateGroup('general');
                }
            });

            $searchInput.on('input', function () {
                var q = ($(this).val() || '').toString().trim().toLowerCase();
                if (!q) {
                    activateGroup($navItems.filter('.is-active').data('group') || 'general');
                    return;
                }
                var matches = 0;
                $sections.each(function () {
                    var $sec = $(this);
                    var secTitle = ($sec.find('.aiseo-section-title').text() || '').toLowerCase();
                    var secHit = secTitle.indexOf(q) !== -1;
                    var groupHits = 0;
                    if (secHit) {
                        $sec.find('.aiseo-conditional-group').removeAttr('hidden');
                    } else {
                        $sec.find('.aiseo-conditional-group').attr('hidden', 'hidden');
                    }
                    $sec.find('.aiseo-form-group').each(function () {
                        var $grp = $(this);
                        var txt = ($grp.text() || '').toLowerCase();
                        if (secHit || txt.indexOf(q) !== -1) {
                            $grp.removeAttr('hidden');
                            $grp.parents('.aiseo-conditional-group').removeAttr('hidden');
                            groupHits += 1;
                        } else {
                            $grp.attr('hidden', 'hidden');
                        }
                    });
                    if (secHit || groupHits > 0) {
                        $sec.removeAttr('hidden');
                        matches += 1;
                    } else {
                        $sec.attr('hidden', 'hidden');
                    }
                });
                if (matches === 0) {
                    $searchEmpty.removeAttr('hidden');
                } else {
                    $searchEmpty.attr('hidden', 'hidden');
                }
            });

            $settingsForm.on('input change', 'input, select, textarea', function () {
                $('#aiseo-unsaved-badge').removeAttr('hidden');
            });
        }
    });
})(jQuery);

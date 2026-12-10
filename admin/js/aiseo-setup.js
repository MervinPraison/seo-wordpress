/**
 * Praison AI SEO — Setup Wizard live preview, inline migration & media picker.
 *
 * Loaded exclusively on admin.php?page=aiseo-setup. Zero external dependencies.
 *
 * @package AISEO
 */
(function () {
    'use strict';

    var cfg = window.aiseoSetup || {};
    var i18n = cfg.i18n || {};

    function text(key, fallback) {
        return i18n[key] || fallback;
    }

    function isSafeUrl(url) {
        return typeof url === 'string' && /^(https?:\/\/|\/(?!\/))/i.test(url.trim());
    }

    // Selectable visual radio cards (Step 1 mode & Step 2 site type)
    document.querySelectorAll('.aiseo-choice-card input[type="radio"]').forEach(function (radio) {
        radio.addEventListener('change', function () {
            var group = radio.closest('.aiseo-choice-grid');
            if (!group) {
                return;
            }
            group.querySelectorAll('.aiseo-choice-card').forEach(function (card) {
                var input = card.querySelector('input[type="radio"]');
                card.classList.toggle('is-selected', Boolean(input && input.checked));
            });
        });
    });

    // Step 1: Inline 1-click AJAX SEO migration without leaving the wizard
    document.querySelectorAll('.aiseo-wizard-import-btn').forEach(function (btn) {
        btn.addEventListener('click', function () {
            var source = btn.getAttribute('data-source') || '';
            if (!source || !cfg.ajaxUrl || !cfg.nonce) {
                return;
            }
            var originalLabel = btn.textContent;
            btn.disabled = true;
            btn.textContent = text('importing', 'Importing...');

            var row = btn.closest('.aiseo-wizard-import-row') || btn.parentNode;
            var existingBadge = row ? row.querySelector('.aiseo-wizard-row-status') : null;
            if (existingBadge) {
                existingBadge.remove();
            }
            var liveStatus = document.getElementById('aiseo-wizard-import-status');

            var body = new URLSearchParams();
            body.append('action', 'aiseo_import_seo');
            body.append('source', source);
            body.append('nonce', cfg.nonce);

            window.fetch(cfg.ajaxUrl, {
                method: 'POST',
                credentials: 'same-origin',
                headers: {
                    'Content-Type': 'application/x-www-form-urlencoded; charset=UTF-8'
                },
                body: body.toString()
            }).then(function (res) {
                return res.json();
            }).then(function (response) {
                var badge = document.createElement('span');
                badge.className = 'aiseo-wizard-row-status aiseo-badge';
                if (response && response.success) {
                    var data = response.data || {};
                    var count = typeof data.imported !== 'undefined'
                        ? data.imported
                        : (typeof data.count !== 'undefined' ? data.count : 0);
                    badge.classList.add('aiseo-badge-success');
                    var okText = text('imported', 'Imported') + ' ' + String(count) + ' ' + text('posts', 'posts');
                    badge.textContent = okText;
                    btn.textContent = text('imported', 'Imported');
                    if (liveStatus) {
                        liveStatus.textContent = okText;
                        liveStatus.hidden = false;
                    }
                } else {
                    badge.classList.add('aiseo-badge-error');
                    var errMsg = (response && response.data) ? String(response.data) : text('importError', 'Import failed. Please try again.');
                    badge.textContent = errMsg;
                    btn.disabled = false;
                    btn.textContent = originalLabel;
                    if (liveStatus) {
                        liveStatus.textContent = errMsg;
                        liveStatus.hidden = false;
                    }
                }
                if (btn.parentNode) {
                    btn.parentNode.insertBefore(badge, btn.nextSibling);
                }
            }).catch(function () {
                var badge = document.createElement('span');
                badge.className = 'aiseo-wizard-row-status aiseo-badge aiseo-badge-error';
                var failMsg = text('importError', 'Import failed. Please try again.');
                badge.textContent = failMsg;
                if (btn.parentNode) {
                    btn.parentNode.insertBefore(badge, btn.nextSibling);
                }
                if (liveStatus) {
                    liveStatus.textContent = failMsg;
                    liveStatus.hidden = false;
                }
                btn.disabled = false;
                btn.textContent = originalLabel;
            });
        });
    });

    // Step 2: Conditional Organization vs. Person toggle
    var orgRow = document.getElementById('aiseo-setup-org-row');
    var personRow = document.getElementById('aiseo-setup-person-row');
    var repRadios = document.querySelectorAll('input[name="aiseo_site_represents"]');

    function syncRepresentationRows() {
        if (!orgRow && !personRow) {
            return;
        }
        var selected = 'organization';
        repRadios.forEach(function (radio) {
            if (radio.checked) {
                selected = radio.value;
            }
        });
        if (orgRow) {
            orgRow.hidden = selected !== 'organization';
        }
        if (personRow) {
            personRow.hidden = selected !== 'person';
        }
    }

    if (repRadios.length) {
        repRadios.forEach(function (radio) {
            radio.addEventListener('change', syncRepresentationRows);
        });
        syncRepresentationRows();
    }

    // Step 2: WordPress Media Library picker helper
    function bindMediaPicker(selectBtn, removeBtn, inputEl, previewEl) {
        if (!selectBtn || !inputEl) {
            return;
        }

        function syncRemoveVisibility() {
            if (removeBtn) {
                removeBtn.hidden = !inputEl.value || inputEl.value === '0';
            }
        }
        syncRemoveVisibility();

        selectBtn.addEventListener('click', function (e) {
            e.preventDefault();
            if (typeof window.wp === 'undefined' || !window.wp.media) {
                return;
            }
            var frame = window.wp.media({
                title: text('chooseImage', 'Choose image'),
                button: { text: text('useImage', 'Use this image') },
                library: { type: 'image' },
                multiple: false
            });
            frame.on('select', function () {
                var selection = frame.state().get('selection').first();
                if (!selection) {
                    return;
                }
                var attachment = selection.toJSON();
                inputEl.value = String(attachment.id || '');
                if (previewEl) {
                    var src = (attachment.sizes && attachment.sizes.medium) ? attachment.sizes.medium.url : attachment.url;
                    if (isSafeUrl(src)) {
                        if (previewEl.tagName === 'IMG') {
                            previewEl.src = src;
                            previewEl.hidden = false;
                        } else {
                            previewEl.textContent = '';
                            var img = document.createElement('img');
                            img.src = src;
                            img.alt = '';
                            img.className = 'aiseo-media-preview';
                            previewEl.appendChild(img);
                            previewEl.hidden = false;
                        }
                    }
                }
                syncRemoveVisibility();
            });
            frame.open();
        });

        if (removeBtn) {
            removeBtn.addEventListener('click', function (e) {
                e.preventDefault();
                inputEl.value = '';
                if (previewEl) {
                    if (previewEl.tagName === 'IMG') {
                        previewEl.removeAttribute('src');
                        previewEl.hidden = true;
                    } else {
                        previewEl.textContent = '';
                        previewEl.hidden = true;
                    }
                }
                syncRemoveVisibility();
            });
        }
    }

    // Primary Organization Logo picker
    bindMediaPicker(
        document.getElementById('aiseo-setup-logo-btn'),
        document.getElementById('aiseo-setup-logo-remove'),
        document.getElementById('aiseo-setup-logo-id'),
        document.getElementById('aiseo-setup-logo-preview')
    );

    // Optional Default Social Image picker (if present in Step 2)
    bindMediaPicker(
        document.getElementById('aiseo-setup-og-btn'),
        document.getElementById('aiseo-setup-og-remove'),
        document.getElementById('aiseo-setup-og-id'),
        document.getElementById('aiseo-setup-og-preview')
    );

    // Generic data-target media pickers inside Setup Wizard
    document.querySelectorAll('.aiseo-setup-media-select').forEach(function (btn) {
        var targetId = btn.getAttribute('data-target') || '';
        var previewId = btn.getAttribute('data-preview') || '';
        var removeId = btn.getAttribute('data-remove') || '';
        bindMediaPicker(
            btn,
            removeId ? document.getElementById(removeId) : null,
            targetId ? document.getElementById(targetId) : null,
            previewId ? document.getElementById(previewId) : null
        );
    });

    // Step 4: Live Homepage Google Search Snippet Preview + Character Meters
    var titleInput = document.getElementById('aiseo_home_title');
    var descInput = document.getElementById('aiseo_home_description');
    var previewTitle = document.getElementById('aiseo-wizard-preview-title');
    var previewDesc = document.getElementById('aiseo-wizard-preview-desc');
    var titleCount = document.getElementById('aiseo-wizard-title-count');
    var descCount = document.getElementById('aiseo-wizard-desc-count');
    var titleBar = document.getElementById('aiseo-wizard-title-bar');
    var descBar = document.getElementById('aiseo-wizard-desc-bar');

    function updateMeter(len, idealMin, idealMax, hardMax, countEl, barEl) {
        if (countEl) {
            countEl.textContent = len + ' / ' + idealMax;
        }
        if (!barEl) {
            return;
        }
        var pct = Math.min(100, Math.round((len / hardMax) * 100));
        barEl.style.width = pct + '%';
        barEl.classList.remove('is-good', 'is-warn', 'is-poor');
        if (len === 0) {
            return;
        }
        if (len >= idealMin && len <= idealMax) {
            barEl.classList.add('is-good');
        } else if (len > hardMax) {
            barEl.classList.add('is-poor');
        } else {
            barEl.classList.add('is-warn');
        }
    }

    function syncPreview() {
        if (titleInput) {
            var t = titleInput.value.trim();
            if (previewTitle) {
                previewTitle.textContent = t || previewTitle.getAttribute('data-fallback') || '';
            }
            updateMeter(t.length, 45, 60, 65, titleCount, titleBar);
        }
        if (descInput) {
            var d = descInput.value.trim();
            if (previewDesc) {
                previewDesc.textContent = d || previewDesc.getAttribute('data-fallback') || '';
            }
            updateMeter(d.length, 120, 160, 170, descCount, descBar);
        }
    }

    if (titleInput) {
        titleInput.addEventListener('input', syncPreview);
    }
    if (descInput) {
        descInput.addEventListener('input', syncPreview);
    }
    syncPreview();
})();

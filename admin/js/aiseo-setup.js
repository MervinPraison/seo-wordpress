/**
 * Praison AI SEO — Setup Wizard live preview & card selection helper.
 *
 * Loaded exclusively on admin.php?page=aiseo-setup. Zero external dependencies.
 *
 * @package AISEO
 */
(function () {
    'use strict';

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

/* global aiseoBuilderEditor */
(function () {
    'use strict';

    if (typeof aiseoBuilderEditor === 'undefined') {
        return;
    }

    var labels = aiseoBuilderEditor;
    var titleKey = '_aiseo_meta_title';
    var descriptionKey = '_aiseo_meta_description';

    function request(panel, meta) {
        var url = new URL(panel.dataset.endpoint, window.location.href);
        if (url.origin !== window.location.origin) {
            return Promise.reject();
        }
        var options = { headers: { 'X-WP-Nonce': labels.nonce } };
        if (meta) {
            options.method = 'POST';
            options.headers['Content-Type'] = 'application/json';
            options.body = JSON.stringify({ meta: meta });
        }
        return fetch(url.href, options).then(function (response) {
            if (!response.ok) {
                throw new Error();
            }
            return response.json();
        }).then(function (result) {
            if (!result.meta) {
                throw new Error();
            }
            return result.meta;
        });
    }

    function addField(form, labelText, type) {
        var label = document.createElement('label');
        var field = document.createElement(type);
        label.textContent = labelText;
        label.className = 'aiseo-builder-field';
        field.className = 'aiseo-builder-input';
        label.appendChild(field);
        form.appendChild(label);
        return field;
    }

    function mount(panel) {
        if (panel.querySelector('form')) {
            return;
        }
        var form = document.createElement('form');
        var title = addField(form, labels.title, 'input');
        var description = addField(form, labels.description, 'textarea');
        description.rows = 3;
        var extra = {
            _aiseo_canonical_url: addField(form, labels.canonical, 'input'),
            _aiseo_focus_keyword: addField(form, labels.keyword, 'input'),
            _aiseo_og_title: addField(form, labels.social, 'input')
        };
        extra._aiseo_canonical_url.type = 'url';
        extra._aiseo_canonical_url.pattern = 'https?://.+';

        var help = document.createElement('p');
        help.textContent = labels.help;
        var save = document.createElement('button');
        save.type = 'submit';
        save.textContent = labels.save;
        save.className = 'aiseo-builder-save';
        var status = document.createElement('p');
        status.setAttribute('role', 'status');
        form.append(help, save, status);
        panel.prepend(form);

        var saved;
        function populate(meta) {
            saved = meta;
            Object.keys(extra).forEach(function (key) { extra[key].value = meta[key] || ''; });
            title.value = meta[titleKey] || '';
            description.value = meta[descriptionKey] || '';
        }
        function setBusy(busy) {
            save.disabled = busy;
            title.readOnly = busy;
            Object.keys(extra).forEach(function (key) { extra[key].readOnly = busy; });
            description.readOnly = busy;
        }
        function load() {
            setBusy(true);
            status.textContent = labels.loading;
            request(panel).then(function (meta) {
                populate(meta);
                status.textContent = '';
            }).catch(function () {
                status.textContent = labels.error;
            }).finally(function () {
                setBusy(false);
            });
        }
        form.addEventListener('submit', function (event) {
            event.preventDefault();
            event.stopPropagation();
            if (!saved) {
                load();
                return;
            }
            var changes = {};
            Object.keys(extra).forEach(function (key) {
                if (extra[key].value !== (saved[key] || '')) {
                    changes[key] = extra[key].value;
                }
            });
            if (title.value !== (saved[titleKey] || '')) {
                changes[titleKey] = title.value;
            }
            if (description.value !== (saved[descriptionKey] || '')) {
                changes[descriptionKey] = description.value;
            }
            if (Object.keys(changes).length === 0) {
                status.textContent = labels.saved;
                return;
            }
            setBusy(true);
            status.textContent = labels.saving;
            request(panel, changes).then(function (meta) {
                populate(meta);
                status.textContent = labels.saved;
            }).catch(function () {
                status.textContent = labels.error;
            }).finally(function () {
                setBusy(false);
            });
        });
        load();
    }

    function mountControls(container) {
        container.querySelectorAll('.aiseo-builder-control[data-endpoint]').forEach(mount);
    }

    function observePanels() {
        mountControls(document);
        new MutationObserver(function (mutations) {
            mutations.forEach(function (mutation) {
                mutation.addedNodes.forEach(function (node) {
                    if (node.nodeType === 1) {
                        if (node.matches('.aiseo-builder-control[data-endpoint]')) {
                            mount(node);
                        }
                        mountControls(node);
                    }
                });
            });
        }).observe(document.body, { childList: true, subtree: true });
    }

    if (document.readyState === 'loading') {
        document.addEventListener('DOMContentLoaded', observePanels, { once: true });
    } else {
        observePanels();
    }
})();

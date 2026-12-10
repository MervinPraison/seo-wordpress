/**
 * Praison AI SEO — WordPress Command Palette integration (Cmd+K / Ctrl+K).
 *
 * Registers quick navigation commands when WordPress core's @wordpress/commands
 * package is available (WordPress 6.3+ / 7.x).
 *
 * @package AISEO
 */
(function (wp, config) {
    'use strict';

    if (!wp || !wp.data || !wp.commands || !config || !Array.isArray(config.commands)) {
        return;
    }

    var dispatch = wp.data.dispatch('core/commands');
    if (!dispatch || typeof dispatch.registerCommand !== 'function') {
        return;
    }

    function isSafeUrl(url) {
        return typeof url === 'string' && /^(https?:\/\/|\/(?!\/))/i.test(url.trim());
    }

    function createIconElement(iconSlug) {
        if (!iconSlug || !wp.element || typeof wp.element.createElement !== 'function') {
            return undefined;
        }
        var clean = String(iconSlug).replace(/^dashicons-/, '').replace(/[^a-zA-Z0-9_-]/g, '');
        if (!clean) {
            return undefined;
        }
        return wp.element.createElement('span', {
            className: 'dashicons dashicons-' + clean,
            'aria-hidden': 'true'
        });
    }

    config.commands.forEach(function (item) {
        if (!item || !item.name || !item.label || !item.url || !isSafeUrl(item.url)) {
            return;
        }
        try {
            var commandConfig = {
                name: item.name,
                label: item.label,
                searchLabel: item.searchLabel || item.label,
                callback: function (ctx) {
                    if (ctx && typeof ctx.close === 'function') {
                        ctx.close();
                    }
                    window.location.href = item.url;
                }
            };
            var iconEl = createIconElement(item.icon || 'chart-line');
            if (iconEl) {
                commandConfig.icon = iconEl;
            }
            dispatch.registerCommand(commandConfig);
        } catch (err) {
            // Ignore duplicate registration across editor/admin transitions.
        }
    });
})(window.wp, window.aiseoCommands);

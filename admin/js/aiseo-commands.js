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

    config.commands.forEach(function (item) {
        if (!item || !item.name || !item.label || !item.url) {
            return;
        }
        try {
            dispatch.registerCommand({
                name: item.name,
                label: item.label,
                searchLabel: item.searchLabel || item.label,
                callback: function (ctx) {
                    if (ctx && typeof ctx.close === 'function') {
                        ctx.close();
                    }
                    window.location.href = item.url;
                }
            });
        } catch (err) {
            // Ignore duplicate registration across editor/admin transitions.
        }
    });
})(window.wp, window.aiseoCommands);

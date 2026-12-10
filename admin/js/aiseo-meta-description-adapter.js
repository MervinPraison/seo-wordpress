(function (wp) {
	if (!wp || !wp.hooks || !wp.data) {
		return;
	}

	wp.hooks.addFilter('ai.metaDescription.seoAdapters', 'aiseo/meta-description', function (adapters) {
		var list = adapters && typeof adapters === 'object' ? adapters : {};
		list.aiseo = {
			apply: function (text, context) {
				var metaKey = context && context.metaKey ? context.metaKey : '_aiseo_meta_description';
				var meta = Object.assign({}, (context && context.meta) || {});
				meta[metaKey] = text;
				if (context && typeof context.editPost === 'function') {
					context.editPost({ meta: meta });
				}
			},
			read: function (context) {
				var metaKey = context && context.metaKey ? context.metaKey : '_aiseo_meta_description';
				var editor = wp.data.select('core/editor');
				var meta = editor && editor.getEditedPostAttribute ? editor.getEditedPostAttribute('meta') : {};
				return meta && meta[metaKey] ? meta[metaKey] : '';
			}
		};
		return list;
	});
})(window.wp);

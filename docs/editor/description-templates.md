# Meta description templates

Use description templates to supply a fallback for posts, pages, category archives, tag archives, or custom taxonomy archives with no saved description.

1. Open **AISEO → Settings → Search Appearance → Meta description formats**.
2. Choose the format for the content type. For a post with a written excerpt, try `%excerpt%`. For a category with its own description, use `%term_description%`. The variable chips show which fields each template supports.
3. Save the settings. Open a published post or archive that has no custom SEO description. Inspect its HTML source for `<meta name="description">` and confirm the text comes from the intended fields.

For an individual landing page, save a [custom meta description](../features/meta-description.md). To write the format into the post's stored SEO metadata when it is saved, enable [fill-on-save](metadata-on-save.md).

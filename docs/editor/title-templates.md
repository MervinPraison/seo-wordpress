---
title: "Title and description templates"
description: "Use a common format for a post type or archive, then override individual pages where a different title or description reads better."
---

# Title and description templates

Use a common format for a post type or archive, then override individual pages where a different title or description reads better.

Open **AISEO → Settings → Search Appearance**. Under **Title formats**, choose a separator and edit the appropriate format. To build a post title, try `%title% %sep% %sitename%`. With a vertical bar separator, a site called Field Notes can produce “Spring wildflowers | Field Notes”.

| Context | Useful variables |
| --- | --- |
| Posts and pages | `%title%`, `%sitename%`, `%sep%` |
| Category and tag archives | `%term%`, `%sitename%` |
| Descriptions | `%excerpt%` or `%content%` where offered |
| Search or author archives | `%search%` or `%author%` respectively |

Click a variable chip offered for the field, review the sample preview and choose **Save Settings**. Test a public URL with **no saved custom value** so you can see the template take effect. Under **AISEO → Settings → General & AI → Features**, the separate **Fill empty SEO titles** and **Fill empty meta descriptions** switches allow the plugin to store the formatted value when a post is saved. Existing custom text is preserved. To check, enable one switch, save a test post with that field empty, then reopen the post and inspect the field. A stored value can continue to override later format changes.

To change just one exception, edit its [SEO title](/docs/features/title-optimization) or [meta description](/docs/features/meta-description).

[Set description formats](description-templates.md) · [Fill metadata when saving](metadata-on-save.md)

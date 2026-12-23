---
title: "Title and description templates"
description: "Use a common format for a post type or archive, then override individual pages where a different title or description reads better."
---

# Title and description templates

Use a common format for a post type or archive, then override individual pages where a different title or description reads better.

## Choose a title or description source

```diagram
type: graph
label: "Title and description templates. Choose a title or description source"
direction: LR
nodes:
  - id: topic
    title: Choose a title or description source
    description: Why does the sample preview change while one article stays the same? Open that article and check for a saved SEO title or description.
  - id: choice1
    title: Site format
    description: Format chips expand values such as the post title, site name and separator.
  - id: choice2
    title: Saved override
    description: A custom value on one article takes precedence for that page.
  - id: choice3
    title: Fill on save
    description: Optional switches can write the formatted value into an empty custom field.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Build and test a format

Open **AISEO → Settings → Search Appearance → Title formats**. Choose a separator and the format for your content type. Registered public custom post types, their archives, and public custom taxonomies have their own fields. A blank title format on an individual custom post type keeps its WordPress title. Blank description, taxonomy, and archive formats fall back to their general formats.

For a site called Field Notes, `%title% %sep% %sitename%` with a vertical bar produces “Spring wildflowers | Field Notes”.

| Context | Useful variables |
| --- | --- |
| Posts and pages | `%title%`, `%sitename%`, `%sep%` |
| Category and tag archives | `%term%`, `%sitename%` |
| Descriptions | `%excerpt%` or `%content%` where offered |
| Search or author archives | `%search%` or `%author%` respectively |

Choose a variable chip offered for the field, review the preview and select **Save Settings**. Test a public URL with **no saved custom value** to see the format take effect.

<Accordion title="How can I store the formatted text when a post is saved?">

Open **AISEO → Settings → General & AI → Features**. Enable **Fill empty SEO titles**, **Fill empty meta descriptions**, or both. Existing custom text is preserved.

Save a test post with the corresponding field empty. Reopen it to see the stored wording. That value can override later format changes.

</Accordion>

For an exception on one post, edit its [SEO title](/docs/features/title-optimization) or [meta description](/docs/features/meta-description).

- [Set description formats](description-templates.md) for excerpts and other description fallbacks.
- [Use approved public custom fields](custom-field-formats.md) in post or page metadata.
- [Fill metadata when saving](metadata-on-save.md) to store a formatted value on the post.

<Accordion title="Why does the sample preview change while one article stays the same?">

Open that article and check for a saved SEO title or description. Test the template on another matching article with the custom field empty.

</Accordion>

---
title: "Media Library alt text"
description: "Write a short description of an image's purpose directly in the WordPress Media Library."
---

# Media Library alt text

Write a short description of an image's purpose directly in the WordPress Media Library.

## Check the image in context

```diagram
type: flow
label: "Media Library alt text. Check the image in context"
steps:
  - title: Find an empty field
    description: In Media Library list view, select Missing alt text to find candidate images.
  - title: Describe its purpose
    description: Save the detail that matters for the article rather than repeating the attachment filename.
  - title: Inspect the public image
    description: An existing block can store its own alternative text, so check its final alt attribute.
```

## Write an attachment description

<Steps>
<Step title="Filter the library">

Open **Media → Library** and switch to **list view**. Select **Missing alt text** to find images with an empty attachment alt field.

</Step>
<Step title="Describe the image">

For an image that conveys information, enter its description in the row and choose **Save alt text**. On a small screen, expand **Show more details** to reach the field.

</Step>
<Step title="Check the attachment and post">

Reload the filter. Open the attachment to confirm the saved text. Check the actual image on a published page as well, because an existing image block can carry its own alt text.

</Step>
</Steps>

For a flower identification guide, “A yellow buttercup with five open petals” explains more than a file name. If an image is purely decorative in its context, an empty alt attribute can be appropriate. You can also [generate descriptions for selected images](/docs/content/bulk-image-alt-text).

For the attachment's other checks, see [image analysis](/docs/reference/image-analysis).

![WordPress Media Library list with the editable Alt text column.](https://ps.w.org/seo-wordpress/assets/screenshot-9.png)

<Accordion title="Why does a published image still show the previous wording?">

An existing image block may have its own alt value. Inspect that block in the post editor, correct it for this context, and update the post.

</Accordion>

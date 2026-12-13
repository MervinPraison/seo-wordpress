---
title: "AI alt text for selected images"
description: "Generate attachment descriptions for selected images from a single Image SEO screen."
---

# AI alt text for selected images

Generate attachment descriptions for selected images from a single Image SEO screen.

## From missing text to saved descriptions

```diagram
type: flow
label: "AI alt text for selected images. From missing text to saved descriptions"
steps:
  - title: Select images
    description: Choose a small group of informative images you have permission to edit.
  - title: Generate descriptions
    description: The provider uses attachment context and the plugin saves generated alt text.
  - title: Check each use
    description: Review attachment values and inspect an embedded image on a public article.
```

## Generate a selected batch

With an AI provider configured, open **AISEO → Image SEO** and find the images missing alt text.

- **Several attachments:** Select a small batch and choose **Generate Alt Text for Selected**.
- **One attachment:** Choose **Generate Alt Text** on its row.

Generation saves a description on each attachment. Compare the wording to the image and correct details such as the species or number of objects.

Check how the image is used in the article. The provider may only have attachment-level context.

Recheck a published image's `alt` attribute, especially if an older image block has its own copy. [Media Library alt text](/docs/content/image-alt-text) explains the manual route.

<Accordion title="What if an image is decorative in one article?">

Review the image block on that article. An attachment description can suit another context, while that particular block may need empty alt text.

</Accordion>

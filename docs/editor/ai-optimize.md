---
title: "AI Optimize in the editor"
description: "Review proposed changes to a post's search metadata and supported text blocks together before applying them."
---

# AI Optimize in the editor

Review proposed changes to a post's search metadata and supported text blocks together before applying them.

## Review proposals before changing a draft

```diagram
type: flow
label: "AI Optimize in the editor. Review proposals before changing a draft"
steps:
  - title: Analyze the draft
    description: Open the optimizer on the article you intend to revise.
  - title: Select changes
    description: Compare each proposed metadata or block edit and select only useful revisions.
  - title: Apply and save
    description: Apply the selected items, inspect the result in context and update the post.
```

## Use AI Optimize

Open a draft in Gutenberg, then choose **Praison AI SEO → General → AI Optimize**. A configured AI provider is required for generated proposals. Choose **Generate Suggestions** and review the proposals against the article's purpose. A short search title can be useful even when you want the longer headline to stay at the top of the article.

Select just the proposals you want to keep and click **Apply Selected**. Re-read any changed block in context, inspect the search preview, then update the post to persist those edits. Reopen it to confirm the final title and description.

For a focused change to a single passage, use the [block rewrite tool](/docs/content/content-rewriter). To generate a single field at a time, use [AI metadata generation](/docs/content/ai-metadata).

<Accordion title="Can I accept a metadata change while keeping the article text?">

Leave the text-block proposals unselected, choose the proposed title or description you want, and apply the selection. Save the article afterward.

</Accordion>

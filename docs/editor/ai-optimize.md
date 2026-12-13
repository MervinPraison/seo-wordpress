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

With a provider configured, open a Gutenberg draft and choose **Praison AI SEO → General → AI Optimize → Generate Suggestions**.

Review proposals against the article’s purpose. You can keep a long article headline while accepting a shorter search title.

Select the proposals you want and choose **Apply Selected**. Read changed blocks in context and inspect the search preview.

Update the post, then reopen it to confirm the saved title and description.

- To edit one passage, use the [block rewrite tool](/docs/content/content-rewriter).
- To request a single field, use [AI metadata generation](/docs/content/ai-metadata).

<Accordion title="Can I accept a metadata change while keeping the article text?">

Leave the text-block proposals unselected, choose the proposed title or description you want, and apply the selection. Save the article afterward.

</Accordion>

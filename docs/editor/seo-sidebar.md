---
title: "SEO sidebar and metabox"
description: "Edit a page's search metadata, social cards and structured data from within the WordPress editor."
---

# SEO sidebar and metabox

Edit a page's search metadata, social cards and structured data from within the WordPress editor.

## Choose the controls for this edit

```diagram
type: graph
label: "SEO sidebar and metabox. Choose the controls for this edit"
direction: LR
nodes:
  - id: topic
    title: Choose the controls for this edit
    description: Where can I find the same fields in Classic Editor? Open the Praison AI SEO metabox beneath the post editor.
  - id: choice1
    title: General and Readability
    description: Review the search snippet, focus phrase and writing checks as you draft.
  - id: choice2
    title: Social and Schema
    description: Set share-card details and describe the content in structured data.
  - id: choice3
    title: Advanced
    description: Inspect indexing, canonical or other page-specific controls when they are relevant.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Open the SEO controls

<Tabs>
<Tab title="Block editor">

Open a post and click the Praison AI SEO score icon in the top toolbar. If the panel is closed, open **Praison AI SEO** from the editor's options menu. Start under **General** with a focus keyword and a search title. The toolbar score updates as you work.

</Tab>
<Tab title="Classic Editor">

Edit the post and scroll to the **Praison AI SEO** metabox. Enter a focus keyword, title and description in the SEO fields. Use the metabox tabs to reach readability, social, schema and advanced controls.

</Tab>
</Tabs>

Use [AI Optimize](/docs/editor/ai-optimize) to review a group of proposed edits. **Readability** gives writing feedback. **Social** previews shared links. **Schema** sets the page's structured data. **Advanced** includes canonical and indexing controls. After updating the post, reopen the panel to confirm the fields persisted. Use the [search preview](/docs/editor/search-preview) to review the visitor-facing text.

![The Gutenberg SEO sidebar open beside the article being edited.](https://ps.w.org/seo-wordpress/assets/screenshot-2.png)

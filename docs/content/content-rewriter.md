---
title: "AI content rewriting"
description: "Rewrite one Gutenberg block or a passage in Content Studio using your configured AI provider."
---

# AI content rewriting

Rewrite one Gutenberg block or a passage in Content Studio using your configured AI provider.

## Choose a rewrite surface

```diagram
type: graph
label: "AI content rewriting. Choose a rewrite surface"
direction: LR
nodes:
  - id: topic
    title: Choose a rewrite surface
    description: Which surface lets me keep both versions? In the block toolbar, Insert below retains the original and adds the proposed text below it.
  - id: choice1
    title: Gutenberg block
    description: Compare an edited version with the selected text inside the article.
  - id: choice2
    title: Studio passage
    description: Paste a passage and choose a rewrite mode before copying the result or creating a draft.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
```

## Rewrite and compare

<Tabs>
<Tab title="Rewrite a block">

Select a supported text block in Gutenberg. Choose **AI rewrite** from the toolbar, pick an instruction and compare the proposal with the original.

- **Replace** changes the selected block.
- **Insert below** keeps both versions.
- **Discard** closes the preview.

Save the post to keep an accepted edit.

</Tab>
<Tab title="Rewrite a passage">

Open **AISEO → AI Content → Rewriter** and paste the passage. Under **Rewrite Mode**, choose simplify, improve, expand, shorten, professional or casual.

Select **Rewrite Content**. Copy the result into an existing post or create a draft.

</Tab>
</Tabs>

Compare names, measurements, quotations and links with the source. Read the surrounding paragraphs to check that the new wording fits.

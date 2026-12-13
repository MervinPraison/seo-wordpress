---
title: "AI content rewriting"
description: "Revise a single block in context or use the Content Studio to produce a different version of a passage."
---

# AI content rewriting

Revise a single block in context or use the Content Studio to produce a different version of a passage.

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

Select a supported text block in Gutenberg and choose **AI rewrite** from its block toolbar. Pick the editing instruction and review the original alongside the proposal. Choose **Replace** to change the block, **Insert below** to keep both versions, or **Discard** to close the preview. Save the post to keep accepted edits.

</Tab>
<Tab title="Rewrite a passage">

Open **AISEO → AI Content → Rewriter**, paste the source text and choose **Rewrite Mode**. The options include simplify, improve, expand, shorten, professional and casual. Select **Rewrite Content**. You can copy the result into an existing post or create a draft from it.

</Tab>
</Tabs>

Both routes use your configured AI provider. After rewriting, compare proper names, measurements, quotations and links against the source. Read the surrounding paragraphs to check that the revised passage still fits the article.

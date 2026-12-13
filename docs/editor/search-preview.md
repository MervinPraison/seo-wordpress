---
title: "Desktop and mobile search previews"
description: "Compare how much of a proposed title and description fits on two screen sizes before saving a post."
---

# Desktop and mobile search previews

Compare how much of a proposed title and description fits on two screen sizes before saving a post.

## Check how the snippet reads

```diagram
type: graph
label: "Desktop and mobile search previews. Check how the snippet reads"
direction: LR
nodes:
  - id: topic
    title: Check how the snippet reads
    description: Why can a search result differ from the preview? The preview uses your proposed metadata.
  - id: choice1
    title: Desktop layout
    description: Review the search title and description in the wider preview.
  - id: choice2
    title: Mobile layout
    description: Check whether the distinctive part of the title is still visible on a smaller display.
  - id: choice3
    title: Public metadata
    description: Inspect the saved title and description in the article's HTML.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Compare the two previews

Open **Praison AI SEO → General** in the block editor. Edit **SEO title** and **Meta description** and watch the **Search preview**. Switch between **Desktop** and **Mobile**. If the distinctive part of the title disappears on mobile, move it closer to the beginning.

For example, change “Field Notes | A practical illustrated guide to early-flowering plants” to “Early-flowering plants | Illustrated field guide”. The pixel meter helps when two titles have similar character counts but use letters of different widths.

Save the post and inspect its public HTML to confirm the underlying metadata. A search engine generates its own display for each query. To choose the image and text shown when a link is shared, use [social previews](/docs/editor/social-previews).

<Accordion title="Why can a search result differ from the preview?">

The preview uses your proposed metadata. A search engine can select a different title or passage for a particular query.

</Accordion>

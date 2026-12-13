---
title: "Title and description variations"
description: "Compare several candidate snippets for the same article before you settle on wording."
---

# Title and description variations

Compare several candidate snippets for the same article before you settle on wording.

## Compare candidate metadata

```diagram
type: graph
label: "Title and description variations. Compare candidate metadata"
direction: LR
nodes:
  - id: topic
    title: Compare candidate metadata
    description: Does generating several options change the live search title? Open the post and save the option you want in its SEO title field.
  - id: choice1
    title: Title options
    description: The tool derives titles from the post title, focus phrase and site name.
  - id: choice2
    title: Description options
    description: A configured AI provider proposes summaries based on saved content.
  - id: choice3
    title: Saved choice
    description: Copy a suitable candidate into the post's SEO field and save the post.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Generate and choose an option

Open **AISEO → SEO Tools → Meta Variations**, search for the saved post, then choose **Generate Title Variations** or **Generate Description Variations**. The results list presents alternatives and their character lengths. The plugin builds title options from the post title, focus keyword and site name. Description generation uses the site's AI provider.

For an article about an April wildflower walk, compare a location-led title with one that names the plants. Choose the one that fits the article and makes sense to a reader seeing it in isolation. Copy your preferred candidate into the [SEO sidebar](/docs/editor/seo-sidebar), edit it and save the post.

Reload the article's public page to confirm which title or description is in use. The list presents writing options. It does not run a search traffic experiment.

<Accordion title="Does generating several options change the live search title?">

Open the post and save the option you want in its SEO title field. The candidates list helps you compare wording before choosing it.

</Accordion>

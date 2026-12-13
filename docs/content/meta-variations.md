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

Open **AISEO → SEO Tools → Meta Variations** and find the saved post. Choose the field you want to compare.

- **Generate Title Variations** uses the post title, focus keyword and site name.
- **Generate Description Variations** uses the site’s AI provider.

The results show each candidate and its character length.

For an April wildflower walk, compare a location-led title with one naming the plants. Which one best describes the article to a first-time visitor?

Copy the candidate into the [SEO sidebar](/docs/editor/seo-sidebar), edit it and save.

Reload the public page to verify its title or description. Comparing candidates here gives you wording options without running a search traffic experiment.

<Accordion title="Does generating several options change the live search title?">

Open the post and save the option you want in its SEO title field. The candidates list helps you compare wording before choosing it.

</Accordion>

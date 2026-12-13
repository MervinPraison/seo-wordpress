---
title: "Content analysis and live SEO score"
description: "Use individual checks to find a specific revision in a post, then repeat the analysis after making the change."
---

# Content analysis and live SEO score

Use individual checks to find a specific revision in a post, then repeat the analysis after making the change.

## Choose the right analysis surface

```diagram
type: graph
label: "Content analysis and live SEO score. Choose the right analysis surface"
direction: LR
nodes:
  - id: topic
    title: Choose the right analysis surface
    description: Why do live and saved analyses show different results? The live editor can include unsaved changes, while the dashboard reads the saved post.
  - id: choice1
    title: Live draft
    description: Use the sidebar to watch the writing checks while revising the article.
  - id: choice2
    title: Saved post
    description: Choose the dashboard analysis to assess the version currently stored in WordPress.
  - id: choice3
    title: Public performance
    description: Use Search Console when the question concerns actual clicks or impressions.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Analyze a specific revision

The editor's live score responds to changes in the current draft. To analyze a saved post from the dashboard, open **AISEO → SEO Tools → Content Analysis**, select the post, and choose **Analyze Content**. Review the overall result and the individual checks.

For a page with a low links score, inspect whether readers can reach the next useful article. Add a descriptive internal link if it fits, save the post, and analyze the saved version again. Other checks cover focus phrase placement, the length of search metadata, headings and readability. A high score measures those checks, while Search Console reports actual search performance.

See [focus keywords](/docs/editor/focus-keywords), [readability](/docs/editor/readability), and [internal link suggestions](/docs/content/internal-links).

For a more detailed review of one published post, see [advanced content analysis](/docs/reference/advanced-content-analysis).

<Accordion title="Why do live and saved analyses show different results?">

The live editor can include unsaved changes, while the dashboard reads the saved post. Update the article, rerun the saved analysis and compare an individual check.

</Accordion>

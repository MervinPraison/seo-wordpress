---
title: "Posts list SEO filters"
description: "Find a manageable set of articles to review from the WordPress posts table."
---

# Posts list SEO filters

Find a manageable set of articles to review from the WordPress posts table.

## Choose a queue of posts to review

```diagram
type: graph
label: "Posts list SEO filters. Choose a queue of posts to review"
direction: LR
nodes:
  - id: topic
    title: Choose a queue of posts to review
    description: Can a post without a saved description still show one publicly? Yes.
  - id: choice1
    title: Missing metadata
    description: Find posts whose custom title, description or focus keyword needs attention.
  - id: choice2
    title: Indexing status
    description: Use the filter to review pages marked noindex.
  - id: choice3
    title: Cornerstone articles
    description: Narrow the table to the resources your team has marked for regular review.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Filter the posts table

Open **Posts → All Posts**. Look at the SEO column beside each title, then use the SEO filter to narrow the table to posts with an issue you can act on. For example, filter for a missing description to identify articles that still need a saved summary. Other filters include focus keyword, score, noindex and cornerstone status.

Open a result to read the article before editing it. Use [Quick Edit](/docs/editor/quick-edit) for one small change or [the bulk editor](/docs/editor/bulk-editor) when each row needs different wording. Apply the filter again after saving. A post can have an automatically generated public description even while its custom field is empty.

<Accordion title="Can a post without a saved description still show one publicly?">

Yes. A format or excerpt may supply the public tag. Check the public HTML to decide whether the post also needs custom wording.

</Accordion>

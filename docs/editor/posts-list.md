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

Open **Posts → All Posts**. The SEO column shows each post’s status. Apply a filter such as missing description to find a manageable group.

Other filters include focus keyword, score, noindex and cornerstone status.

Site administrators who connect Search Console can add the [Google index column](../monitoring/google-index-column.md) to see saved inspections alongside the local **Index** setting.

Read the article before choosing what to change.

- **One small correction:** Use [Quick Edit](/docs/editor/quick-edit).
- **Different wording on several rows:** Use [the bulk editor](/docs/editor/bulk-editor).

Save and reapply the filter. An empty custom field can still produce an automatic public description.

<Accordion title="Can a post without a saved description still show one publicly?">

Yes. A format or excerpt may supply the public tag. Check the public HTML to decide whether the post also needs custom wording.

</Accordion>

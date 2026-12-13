---
title: "Bulk edit indexing and cornerstone flags"
description: "Apply the same indexing, sitemap or cornerstone setting to a selected group of posts from the WordPress posts list."
---

# Bulk edit indexing and cornerstone flags

Apply the same indexing, sitemap or cornerstone setting to a selected group of posts from the WordPress posts list.

## Choose a shared post setting

```diagram
type: graph
label: "Bulk edit indexing and cornerstone flags. Choose a shared post setting"
direction: LR
nodes:
  - id: topic
    title: Choose a shared post setting
    description: How do I avoid changing unrelated settings? Leave the other controls at No Change and inspect the selection before applying the update.
  - id: choice1
    title: Noindex
    description: Use this to change the search indexing request for all selected posts.
  - id: choice2
    title: Sitemap
    description: Change inclusion in the plugin sitemap independently of the indexing request.
  - id: choice3
    title: Cornerstone
    description: Flag the selected posts as editorial resources for later filtering.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Apply one setting to several posts

In **Posts → All Posts**, select the rows you intend to change. Choose **Edit** under **Bulk actions**, then **Apply** to open the form. Choose the desired AISEO value for **Noindex**, **Sitemap** or **Cornerstone**. Keep **No Change** selected for the other fields and click **Update**.

For example, mark an editorial series as cornerstone content, then use the cornerstone filter to check the result. The sitemap control changes inclusion in the plugin's sitemap. Noindex separately asks search engines to omit a URL from search results.

For different titles or descriptions on each row, use the [inline bulk editor](/docs/editor/bulk-editor). A separate [fill empty descriptions](/docs/editor/bulk-fill-descriptions) action works from the same posts table.

<Accordion title="How do I avoid changing unrelated settings?">

Leave the other controls at No Change and inspect the selection before applying the update. Verify one representative post after saving.

</Accordion>

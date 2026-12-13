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

1. In **Posts → All Posts**, select the rows to change.
2. Choose **Bulk actions → Edit → Apply**.
3. Set **Noindex**, **Sitemap** or **Cornerstone**. Leave other fields at **No Change**.
4. Click **Update**.

For an editorial series, mark the posts as cornerstone content and verify them with the cornerstone filter.

**Sitemap** controls inclusion in the plugin’s sitemap. **Noindex** separately asks search engines to omit the URL from results.

- To enter different text on each row, use the [inline bulk editor](/docs/editor/bulk-editor).
- To populate missing descriptions from the posts table, use [fill empty descriptions](/docs/editor/bulk-fill-descriptions).

<Accordion title="How do I avoid changing unrelated settings?">

Leave the other controls at No Change and inspect the selection before applying the update. Verify one representative post after saving.

</Accordion>

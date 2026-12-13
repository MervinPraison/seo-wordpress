---
title: "Breadcrumbs block"
description: "Place the current page's navigation trail in a particular spot in your block layout."
---

# Breadcrumbs block

Place the current page's navigation trail in a particular spot in your block layout.

## Place a trail in the layout

```diagram
type: flow
label: "Breadcrumbs block. Place a trail in the layout"
steps:
  - title: Insert the block
    description: Add AISEO Breadcrumbs where readers need to navigate up the hierarchy.
  - title: Adjust labels
    description: Choose the home label and separator in the block settings.
  - title: Test the route
    description: Visit the published page and follow the parent links to check the hierarchy.
```

## Configure the block

<Note title="Enable breadcrumbs first">

In **AISEO → Settings → Search Appearance**, enable breadcrumbs for the public trail to display.

</Note>

Insert **AISEO Breadcrumbs** above the main text. Adjust **Separator** and **Home label** in the block settings. A field guide might show “Home › Plants › Yellow wildflowers”.

On the published page, follow each parent link and check the final label. If the post belongs to several categories, select its [primary category](/docs/editor/primary-category). The editor shows an example trail.

For site-wide breadcrumb settings and other ways to display the trail, see [Breadcrumbs](/docs/features/breadcrumbs).

<Accordion title="What if the editor shows a trail but the published post does not?">

Check that breadcrumbs are enabled in Search Appearance, then visit the public post with the block saved in its content.

</Accordion>

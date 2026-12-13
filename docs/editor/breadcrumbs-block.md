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

Insert **AISEO Breadcrumbs** above the main text, where readers can easily find their way back to a broader section. In the block settings, adjust **Separator** and **Home label**. Breadcrumbs must be enabled under **AISEO → Settings → Search Appearance** for the public trail to display. A field guide might show “Home › Plants › Yellow wildflowers”.

Preview the published page rather than relying solely on the editor's example trail. Follow each parent link and check that the final item describes the current page. If a post belongs to several categories, select its [primary category](/docs/editor/primary-category).

For site-wide breadcrumb settings and other ways to display the trail, see [Breadcrumbs](/docs/features/breadcrumbs).

<Accordion title="What if the editor shows a trail but the published post does not?">

Check that breadcrumbs are enabled in Search Appearance, then visit the public post with the block saved in its content.

</Accordion>

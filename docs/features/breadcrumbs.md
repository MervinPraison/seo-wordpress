# Breadcrumb navigation

Breadcrumbs give visitors a route back from a post, product or nested page. A field guide assigned to the primary category “Wildflowers” might show **Home » Wildflowers » Identifying bluebells**.

```diagram
type: graph
label: How a breadcrumb trail is placed
direction: LR
nodes:
  - id: choose-placement
    title: Choose placement
    description: Check how your post template displays navigation before adding a second trail.
  - id: automatic
    title: Automatic
    description: The Search Appearance switch places the trail at the beginning of posts and pages.
  - id: block-or-shortcode
    title: Block or shortcode
    description: Place the Breadcrumbs block or shortcode at a specific point in an individual layout.
  - id: theme-template
    title: Theme template
    description: A shortcode block in a supported template can provide the same placement across posts.
edges:
  - from: choose-placement
    to: automatic
  - from: choose-placement
    to: block-or-shortcode
  - from: choose-placement
    to: theme-template
```

## Choose where the trail appears

<Tabs>
<Tab title="At the beginning of posts and pages">

Open **AISEO → Settings → Search Appearance → Breadcrumbs**, enable **Show the breadcrumb trail at the start of each post and page**, then save.

</Tab>
<Tab title="At a specific spot">

Insert the plugin's Breadcrumbs block or add the shortcode below to a WordPress Shortcode block.

</Tab>
<Tab title="In an existing theme layout">

Place a Shortcode block in the template where supported. Preview a single post and check whether the theme already prints a trail.

If your theme calls `yoast_breadcrumb()` or uses `[wpseo_breadcrumb]`, enable **Keep Yoast breadcrumb placements after switching** in **Search Appearance → Breadcrumbs**. After the source plugin is inactive, the existing placement renders the Praison trail. Preview the template before enabling automatic placement.

</Tab>
</Tabs>

```text
[aiseo_breadcrumbs separator="/" home_text="Start"]
```

| Breadcrumb option | Behavior |
| --- | --- |
| Automatic placement | Off by default. The homepage normally has no trail. |
| **Separator** and **Home label** | Change these in the site-wide Breadcrumbs settings. |
| **Include structured breadcrumb data** | Share the same hierarchy and labels with search engines. Pages with a single breadcrumb, such as a static homepage, skip breadcrumb markup. |
| Posts in multiple categories | Choose a primary category in the post’s SEO controls. |

<AccordionGroup>
<Accordion title="How do I check a category in the trail?">

Follow the category or parent-page link from a published post while signed out. Check that it opens the intended archive.

If two trails appear, check the template and post content. Keep one placement method.

</Accordion>
</AccordionGroup>

[Customize the breadcrumb title of a single post](../editor/breadcrumb-title.md).

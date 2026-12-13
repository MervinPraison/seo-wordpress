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

</Tab>
</Tabs>

```text
[aiseo_breadcrumbs separator="/" home_text="Start"]
```

Automatic placement is off by default. The homepage normally has no trail. Change the site-wide **Separator** and **Home label** in the Breadcrumbs settings. For a post assigned to several categories, choose its primary category in the post's SEO controls.

<AccordionGroup>
<Accordion title="How do I check a category in the trail?">

Open a published post signed out. Follow the category or parent-page link and confirm it leads to the intended archive. If the page shows two trails, choose one placement method and check the theme template as well as the post content.

</Accordion>
</AccordionGroup>

[Customize the breadcrumb title of a single post](../editor/breadcrumb-title.md).

# SEO for custom post types

If a plugin registers a public post type such as a portfolio or recipe, choose whether its entries receive SEO controls and appear in Praison AI SEO's XML sitemap.

```diagram
type: graph
label: Choose what a public content type exposes
direction: LR
nodes:
  - id: public-post-type
    title: Public post type
    description: Select a type registered by WordPress or a plugin, such as books or portfolio entries.
  - id: individual-items
    title: Individual items
    description: Inspect the SEO editor and the type's XML child sitemap for eligible published items.
  - id: term-archives
    title: Term archives
    description: Taxonomies have their own sitemap inclusion controls on the same screen.
edges:
  - from: public-post-type
    to: individual-items
  - from: public-post-type
    to: term-archives
```

<Steps>
<Step title="Select the content type">

Open **AISEO → Advanced → Custom Post Types**. Check the public type you want. Attachments are handled separately.

</Step>
<Step title="Review its taxonomies">

Review **Taxonomies in the XML sitemap** on the same screen. A post type and its category-like archives have separate inclusion settings.

</Step>
<Step title="Save and inspect an item">

Select **Save sitemap inclusion**. Open a published item in that type and inspect its editor SEO controls.

</Step>
<Step title="Open the child sitemap">

Open the [sitemap index](../features/sitemap.md) and look for the type’s child sitemap.

For example, a book’s canonical URL can appear when the item is published, public and eligible for indexing.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Which description appears on a post type archive?">

A saved archive SEO description takes priority over the description registered by the post type. If both are empty, the plugin uses the public type label and site name. Check the archive itself and its second page to verify the page number appears once.

</Accordion>
<Accordion title="Will removing a post type stop its pages appearing in search?">

Removing a type changes which URLs the plugin advertises to crawlers. Set the item’s [robots directive](robots-meta.md) to request its exclusion from search results.

</Accordion>
</AccordionGroup>

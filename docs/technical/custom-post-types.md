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

Visit the [sitemap index](../features/sitemap.md) and look for the type's child sitemap. It needs published eligible items. For example, a book entry must be public and indexable for its canonical URL to appear.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Will removing a post type stop its pages appearing in search?">

Removing a type from the XML index changes what the plugin advertises to crawlers. If a particular item should stay out of search results, set its [robots directive](robots-meta.md) as well.

</Accordion>
</AccordionGroup>

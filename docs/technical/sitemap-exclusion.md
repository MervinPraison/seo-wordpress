# Exclude a post from the XML sitemap

Use this setting when an otherwise public post should stay out of the plugin's XML sitemap. Sitemap inclusion and search indexing are separate controls.

```diagram
type: graph
label: What should change for this post?
direction: LR
nodes:
  - id: public-post
    title: Public post
    description: Decide whether you want to change sitemap discovery or search indexing.
  - id: sitemap-listing
    title: Sitemap listing
    description: The per-post exclusion switch removes this entry from the plugin's XML inventory.
  - id: search-indexing
    title: Search indexing
    description: Use the robots noindex directive when the page itself should be excluded from search.
edges:
  - from: public-post
    to: sitemap-listing
  - from: public-post
    to: search-indexing
```

<Steps>
<Step title="Open the post settings">

Edit the post and open **Praison AI SEO → Advanced → Exclude from XML sitemap**.

</Step>
<Step title="Save the exclusion">

Turn the switch on and update the post.

</Step>
<Step title="Check the child sitemap">

Open `/sitemap_index.xml` and check that the post is absent from its child sitemap.

- For a large post type, inspect the relevant paginated child file.
- If a page cache or CDN serves the sitemap, check the refreshed response.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Can visitors and search engines still find the URL?">

The URL stays public and can still be indexed. Set its [robots meta directive](robots-meta.md) to request exclusion from search.

The [XML sitemap guide](../features/sitemap.md) covers other reasons for missing entries.

</Accordion>
</AccordionGroup>

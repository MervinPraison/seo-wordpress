# Archive sitemaps

Archive URLs lead to collections. A category sitemap can point to the “Field guides” category page, while the posts sitemap lists the individual guides.

```diagram
type: graph
label: Which archives qualify for a child sitemap?
direction: LR
nodes:
  - id: archive-type
    title: Archive type
    description: Start from the sitemap index and identify the collection you expect to find.
  - id: posts-archive
    title: Posts and custom post type archives
    description: Open the archives XML file for the latest-posts homepage and eligible custom post type archives.
  - id: taxonomy-archive
    title: Taxonomy archive
    description: Select a public queryable taxonomy and assign eligible content to an indexable term.
  - id: author-archive
    title: Author archive
    description: Check both site-wide and individual author indexing and look for eligible published content.
edges:
  - from: archive-type
    to: posts-archive
  - from: archive-type
    to: taxonomy-archive
  - from: archive-type
    to: author-archive
```

## Include an archive

<Steps>
<Step title="Select the taxonomy">

Open **AISEO → Advanced → Custom Post Types**. Under **Taxonomies in the XML sitemap**, select the category, tag or public taxonomy you want and save.

</Step>
<Step title="Publish eligible content">

Publish an eligible post assigned to the term. Public, queryable taxonomies are supported. Empty terms and archives marked `noindex` are skipped.

</Step>
<Step title="Find the archive URL">

Open `/sitemap_index.xml`, copy the taxonomy file URL, and look for the archive’s own address. An archive can appear when it points to itself and has eligible content from a selected post type.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Where do I find the latest-posts homepage or a custom post type archive?">

Open `wp-sitemap-archives-1.xml` from the sitemap index. WordPress includes the homepage here when **Settings → Reading → Your homepage displays** is set to **Your latest posts**.

For a custom post type archive, select the public post type for the XML sitemap in **AISEO → Advanced → Custom Post Types**. Its archive URL is included when the post type has a public archive that permits indexing.

</Accordion>
<Accordion title="How do I include an author archive?">

Enable indexable author archives in **Settings → Search Appearance**.

- Open `author-sitemap.xml` from the index.
- Look for an author with an eligible published post or WooCommerce product.
- If the author is missing, check the individual profile’s noindex setting.

</Accordion>
</AccordionGroup>

- Change the archive itself in the [term editor](taxonomy-seo.md) or [author profile](author-seo.md).
- Find the child file in the [XML sitemap index](../features/sitemap.md).

# Indexing for archives and site search

Configure whether whole classes of collection pages can be indexed.

```diagram
type: graph
label: Choose which collection pages a crawler may index
direction: LR
nodes:
  - id: archive-scope
    title: Archive scope
    description: Find the URL class before changing the site-wide indexing policy.
  - id: site-search-or-date
    title: Site search or date
    description: The site search and date archive switches govern these collection pages.
  - id: author-or-term
    title: Author or term
    description: Check the relevant author, category or tag policy and any individual archive directive.
  - id: later-archive-pages
    title: Later archive pages
    description: Use the pagination setting when the desired policy applies to later archive pages.
edges:
  - from: archive-scope
    to: site-search-or-date
  - from: archive-scope
    to: author-or-term
  - from: archive-scope
    to: later-archive-pages
```

Open **AISEO → Settings → Search Appearance**. Choose the noindex switch for the collection you want to keep out of search results.

- Internal search results and date archives.
- Author archives.
- Category, tag, and custom taxonomy archives, including a separate setting for empty taxonomy archives.
- Whole post types under **Content types and their archives to noindex**. This applies to individual items and their post type archive.
- **Individual items to noindex by content type** applies to single pages within the selected content types and leaves each archive under its own policy. Both content type settings omit affected items from XML sitemaps and public agent discovery.
- Paginated archives, such as the second page of a category.

Save the settings and inspect the public robots tag of an affected URL. Compare it with an eligible page outside that group.

<AccordionGroup>
<Accordion title="Why do search URLs still show noindex with the switch off?">

Check **Settings → Reading → Search engine visibility**. WordPress still applies its site-wide directive when **Discourage search engines from indexing this site** is checked. Independent rules, such as your paginated archive setting, can also apply.

</Accordion>
<Accordion title="How do I test a change to paginated archives?">

Open the first page of the archive and then page two. Inspect the robots tag on both URLs to see where the paginated-archive rule applies.

</Accordion>
</AccordionGroup>

Individual [term archives](taxonomy-seo.md) and [author archives](author-seo.md) also have SEO settings. Review the [XML archive sitemap guide](archive-sitemaps.md) to check which collection URLs are listed.

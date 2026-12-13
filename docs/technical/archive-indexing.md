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

Open **AISEO → Settings → Search Appearance** and review the separate noindex switches:

- Internal search results and date archives.
- Author archives.
- Category and tag archives, including a separate setting for empty categories and tags.
- Paginated archives, such as the second page of a category.

<AccordionGroup>
<Accordion title="How do I test a change to paginated archives?">

Turn on the option for the group you want to keep out of search results. After saving, inspect the public HTML of an affected archive and compare it with an eligible page. For a paginated group, inspect page two as well as page one.

</Accordion>
</AccordionGroup>

Individual [term archives](taxonomy-seo.md) and [author archives](author-seo.md) also have SEO settings. Review the [XML archive sitemap guide](archive-sitemaps.md) to check which collection URLs are listed.

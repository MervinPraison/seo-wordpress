# Indexing and search preview controls

A robots meta tag tells a crawler what it may do with a fetched page. Use it to keep a public archive out of search or limit how its result can be previewed.

```diagram
type: graph
label: Where should the robots directive apply?
direction: LR
nodes:
  - id: indexing-scope
    title: Indexing scope
    description: Choose the narrowest setting that covers the public URLs you intend to change.
  - id: one-page
    title: One page
    description: Use the post's Advanced tab to set indexing, link-following and preview directives.
  - id: one-archive
    title: One archive
    description: Use the term editor or author profile for a specific archive's noindex setting.
  - id: archive-class
    title: Archive class
    description: Use Search Appearance for a whole class such as internal search results or paginated archives.
edges:
  - from: indexing-scope
    to: one-page
  - from: indexing-scope
    to: one-archive
  - from: indexing-scope
    to: archive-class
```

## Set the appropriate scope

| Scope | Where to set it |
|---|---|
| A single post or page | Open its SEO controls and select **Advanced**. Set indexing, link following or limits for text, image and video previews. Update the post. |
| A single category, tag or author | Edit the [taxonomy](taxonomy-seo.md) or [author profile](author-seo.md) and select its noindex option. |
| A whole class of pages | Open **AISEO → Settings → Search Appearance** and review author, date, category, tag, search and paginated archive switches. Save the settings. |

The plugin defaults to noindex on internal search results, date archives and empty categories or tags. An ordinary populated category can still be indexable. WordPress also has a site-wide search visibility setting under **Settings → Reading**.

In the editor, **No follow** adds the page-level `nofollow` value. **No archive** emits `noarchive`, whose treatment depends on the crawler. Use the separate preview controls for limits on displayed content.

<AccordionGroup>
<Accordion title="How do I verify the directive a crawler can see?">

Open the affected URL signed out and search its page source for `name="robots"`. Compare a page you changed and one you expect to stay indexable. A crawler must be allowed to fetch the page to read the directive. See [robots.txt](robots-txt.md) for crawl access.

</Accordion>
</AccordionGroup>

[Choose archive and site search defaults](archive-indexing.md) · [Set search result preview limits](search-preview-limits.md)

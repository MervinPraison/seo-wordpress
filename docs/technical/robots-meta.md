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

Default noindex applies to internal search results, date archives and empty categories or tags. A populated category can still be indexable.

Check WordPress’s site-wide search visibility separately in **Settings → Reading**.

| Editor control | What the crawler receives |
| --- | --- |
| **No follow** | The page-level `nofollow` value. |
| **No archive** | `noarchive`. Each crawler determines its treatment. |
| Preview limits | Directives that limit displayed content. |

<AccordionGroup>
<Accordion title="How do I verify the directive a crawler can see?">

Open the affected URL signed out and find `name="robots"` in its source. Compare it with a page expected to stay indexable.

Check [robots.txt](robots-txt.md) for crawl access. The crawler must fetch the page to read its directive.

</Accordion>
</AccordionGroup>

[Choose archive and site search defaults](archive-indexing.md) · [Set search result preview limits](search-preview-limits.md)

# Indexing and search preview controls

A robots meta tag tells a crawler what it may do with a fetched page. Use it to keep a public archive out of search or limit how its result can be previewed.

## Set the appropriate scope

| Scope | Where to set it |
|---|---|
| A single post or page | Open its SEO controls and select **Advanced**. Set indexing, link following or limits for text, image and video previews. Update the post. |
| A single category, tag or author | Edit the [taxonomy](taxonomy-seo.md) or [author profile](author-seo.md) and select its noindex option. |
| A whole class of pages | Open **AISEO → Settings → Search Appearance** and review author, date, category, tag, search and paginated archive switches. Save the settings. |

The plugin defaults to noindex on internal search results, date archives and empty categories or tags. An ordinary populated category can still be indexable. WordPress also has a site-wide search visibility setting under **Settings → Reading**.

Open the affected URL signed out and search its page source for `name="robots"`. Compare a page you changed and one you expect to stay indexable. A crawler must be allowed to fetch the page to read the directive. See [robots.txt](robots-txt.md) for crawl access.

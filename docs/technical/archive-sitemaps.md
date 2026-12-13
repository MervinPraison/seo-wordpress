# Archive sitemaps

Archive URLs lead to collections. A category sitemap can point to the “Field guides” category page, while the posts sitemap lists the individual guides.

## Include an archive

1. Open **AISEO → Advanced → Custom Post Types**. Under **Taxonomies in the XML sitemap**, select the category, tag or public taxonomy you want and save.
2. Publish an eligible post assigned to the term. Public, queryable taxonomies are supported. Empty terms and archives marked `noindex` are skipped.
3. Open `/sitemap_index.xml`, follow the taxonomy file, and look for the archive's canonical URL. Each term must have eligible content from a selected post type.

For authors, enable indexable author archives in **Settings → Search Appearance**. Follow `author-sitemap.xml` from the index and check for an author with an eligible published post or WooCommerce product. An individual author's noindex setting can still exclude that profile.

[Edit a term archive](taxonomy-seo.md) · [Author SEO](author-seo.md) · [XML sitemap index](../features/sitemap.md)

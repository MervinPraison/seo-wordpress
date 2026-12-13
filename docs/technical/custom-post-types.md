# SEO for custom post types

If a plugin registers a public post type such as a portfolio or recipe, choose whether its entries receive SEO controls and appear in Praison AI SEO's XML sitemap.

1. Open **AISEO → Advanced → Custom Post Types**. Check the public type you want. Attachments are handled separately.
2. Review **Taxonomies in the XML sitemap** on the same screen. A post type and its category-like archives have separate inclusion settings.
3. Select **Save sitemap inclusion**. Open a published item in that type and inspect its editor SEO controls.
4. Visit the [sitemap index](../features/sitemap.md) and look for the type's child sitemap. It needs published eligible items. For example, a book entry must be public and indexable for its canonical URL to appear.

Removing a type from the XML index changes what the plugin advertises to crawlers. If a particular item should stay out of search results, set its [robots directive](robots-meta.md) as well.

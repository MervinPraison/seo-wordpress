# Exclude a post from the XML sitemap

Use this setting when an otherwise public post should stay out of the plugin's XML sitemap. Sitemap inclusion and search indexing are separate controls.

1. Edit the post and open **Praison AI SEO → Advanced → Exclude from XML sitemap**.
2. Turn the switch on and update the post.
3. Open `/sitemap_index.xml`, follow the relevant child sitemap, and confirm the URL is absent. On a large site, check the correct paginated child file. If you use a page cache or CDN, check the refreshed response.

The URL can remain publicly accessible and eligible for search indexing. To request exclusion from a search index, set the post's [robots meta directive](robots-meta.md). See the [XML sitemap guide](../features/sitemap.md) for other reasons a URL can be missing.

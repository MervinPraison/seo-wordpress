# Canonical URLs

A canonical link identifies the preferred address for a piece of content. By default a post points to its permalink. You can override that address for a syndicated article or another version of a page.

1. Edit a post and open **SEO → Advanced → Canonical URL**.
2. Enter the full preferred URL, or clear the field to use the WordPress permalink. Update the post.
3. Open the public source and find `rel="canonical"`. Follow its `href` and confirm it resolves to the intended page.

For example, a duplicate landing page can point to the main guide on the same site. The [sitemap](../features/sitemap.md) uses an eligible local canonical. A post whose canonical points to another site is omitted. Visitors can still reach the original address. To send them directly to a replacement, create a [redirect](redirects.md).

Category, tag and author archives have their own canonical fields. Test a paginated URL directly when verifying archive output.

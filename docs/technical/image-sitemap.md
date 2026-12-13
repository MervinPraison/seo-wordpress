# Image sitemap

The image sitemap associates each eligible page with its images. For a product, the page URL can contain several image entries from its WooCommerce gallery.

1. Enable the [XML sitemap](../features/sitemap.md). Pick a published post in an included post type and set a featured image, add an inline image, or populate a product gallery.
2. Open `/image-sitemap.xml` from the site's sitemap index. Find the post's canonical URL and the corresponding `image:loc` entries in the XML source.
3. Follow one image URL as a signed-out visitor and confirm it opens.

The collector reads the featured image, product gallery and image tags in stored post content. It deduplicates image URLs and limits each page to 1,000 images. A page-level `noimageindex` directive removes its image entries. If a photo only appears after a theme script runs, check the stored post content or set the photo as a featured image.

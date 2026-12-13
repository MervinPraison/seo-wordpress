# Default social sharing image

Choose a site-wide image for posts that have no suitable picture of their own. For example, a publication can give text-only announcements a recognizable share card while photo essays keep their own photography.

1. Open **AISEO → Settings → Social & Schema**. Find **Default social image** in the organisation profile settings.
2. Use **Choose image** to select a public Media Library image and save the settings.
3. Open a published post without images. View the public page source and find `og:image`. Check that its URL opens the intended image.

## Which image wins?

For an individual post, the plugin checks its custom social image, then its featured image. On a WooCommerce product it also checks the product gallery. It next tries an image in the post content, the default social image, and finally the site logo. A post marked to suppress image indexing skips this image selection.

Use the [post's social card settings](social-previews.md) to override the image for one story. Review the [site identity](../getting-started/site-identity.md) separately when changing the publisher logo.

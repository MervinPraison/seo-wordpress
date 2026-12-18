# Image sitemap

The image sitemap associates each eligible page with its images. For a product, the page URL can contain several image entries from its WooCommerce gallery.

```diagram
type: flow
label: How an image enters the image sitemap
numbered: true
steps:
  - title: Eligible page
    description: Choose a public, indexable post or product included in the site sitemap.
  - title: Stored images
    description: Featured images, stored inline images and product gallery images provide candidates.
  - title: Image entries
    description: The collector deduplicates the candidates and publishes image URLs under the page's canonical address.
```

<Steps>
<Step title="Choose a page and image">

Enable the [XML sitemap](../features/sitemap.md). Pick a published post in an included post type and set a featured image, add an inline image, or populate a product gallery.

</Step>
<Step title="Inspect the image entries">

Open `/image-sitemap.xml` from the site's sitemap index. Find the post's canonical URL and the corresponding `image:loc` entries in the XML source.

</Step>
<Step title="Open the image URL">

Follow one image URL as a signed-out visitor and confirm it opens.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What if this page points to a different canonical URL?">

The page stays out of the XML sitemap. Check the preferred page separately for its own entries.

</Accordion>
<Accordion title="Why is an image visible on the page but absent from the sitemap?">

- Check the featured image, WooCommerce gallery or an image tag in stored post content. A photo added only by a theme script can be absent.
- Check the page’s `noimageindex` directive. It removes the page’s image entries.
- Check for duplicate URLs. The collector lists unique images, up to 1,000 per page.

To expose a theme-only image to the collector, set it as the featured image or include it in stored post content.

</Accordion>
</AccordionGroup>

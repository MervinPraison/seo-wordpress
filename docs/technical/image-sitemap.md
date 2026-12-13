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
<Accordion title="Why is an image visible on the page but absent from the sitemap?">

The collector reads the featured image, product gallery and image tags in stored post content. It deduplicates image URLs and limits each page to 1,000 images. A page-level `noimageindex` directive removes its image entries. If a photo only appears after a theme script runs, check the stored post content or set the photo as a featured image.

</Accordion>
</AccordionGroup>

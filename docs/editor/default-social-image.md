# Default social sharing image

Choose a site-wide image for posts that have no suitable picture of their own. For example, a publication can give text-only announcements a recognizable share card while photo essays keep their own photography.

## Which image is selected first?

```diagram
type: flow
label: "Default social sharing image. Which image is selected first?"
steps:
  - title: Post override
    description: A saved custom social image takes priority for this post.
  - title: Featured image
    description: The plugin next checks the post's featured image.
  - title: Product gallery
    description: For a WooCommerce product, an available product gallery image can supply the picture.
  - title: Post content
    description: An image in the post body is considered before the site-wide fallback.
  - title: Default image
    description: The site-wide social image can cover an article without a suitable image.
  - title: Publisher logo
    description: The site logo is the last fallback when the other sources are empty.
```

## Set the site-wide fallback

<Steps>
<Step title="Open social settings">

Open **AISEO → Settings → Social & Schema**. Find **Default social image** in the organisation profile settings.

</Step>
<Step title="Choose the fallback image">

Use **Choose image** to select a public Media Library image and save the settings.

</Step>
<Step title="Inspect a text-only post">

Open a published post without images. View the public page source and find `og:image`. Check that its URL opens the intended image.

</Step>
</Steps>

<Note>
A post marked to suppress image indexing skips this image selection.
</Note>

Use the [post's social card settings](social-previews.md) to override the image for one story. Review the [site identity](../getting-started/site-identity.md) separately when changing the publisher logo.

<Accordion title="How can I test the fallback if my featured image always appears?">

Use a post without a custom social image, featured image or usable content image. Check the saved default and the public og:image value for that post.

</Accordion>

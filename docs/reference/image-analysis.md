# Image SEO analysis

Inspect the WordPress images embedded in a specific post with [WP-CLI](../integrations/wp-cli.md). Use this when you want to investigate one article's images before working through the full Media Library.

## Trace an image back to an attachment

```diagram
type: flow
label: "Image SEO analysis. Trace an image back to an attachment"
steps:
  - title: Read saved post HTML
    description: The command searches the stored article for embedded image tags.
  - title: Resolve attachment IDs
    description: A wp-image-ID class identifies a WordPress attachment for the report.
  - title: Check the image in place
    description: Review the attachment's alt text and then the actual alt attribute in the public article.
```

## Run the image analysis

```bash
wp aiseo image analyze 123 --format=json
```

Replace `123` with the post ID. The command reads image tags in saved content and matches attachments using their `wp-image-ID` class.

A template-only image or one from an external URL may be absent.

Open the reported attachment IDs and check what each image conveys in this post. Use [Media Library alt text](../content/image-alt-text.md) to edit descriptions. Decorative images can have an empty alternative.

Inspect the published image as well. An existing Image block can keep its own alt text.

<Accordion title="Why is a visible image missing from the report?">

An external image or one supplied by a theme template may have no matching attachment ID in the saved body. Inspect the public markup separately for those images.

</Accordion>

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

Replace `123` with the post ID. The command scans image tags in the saved post content and looks up attachments by their `wp-image-ID` class. An image rendered only by a template or inserted from an external URL can therefore be absent from the report.

Use the attachment IDs to inspect the actual images. Check that alt text conveys their purpose in context. Leave decorative images with an appropriate empty alternative. See [Media Library alt text](../content/image-alt-text.md) to edit an attachment. Verify the final visible post markup as well, since an existing Image block can retain its own alt text.

<Accordion title="Why is a visible image missing from the report?">

An external image or one supplied by a theme template may have no matching attachment ID in the saved body. Inspect the public markup separately for those images.

</Accordion>

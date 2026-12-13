# Image SEO analysis

Inspect the WordPress images embedded in a specific post with [WP-CLI](../integrations/wp-cli.md). Use this when you want to investigate one article's images before working through the full Media Library.

```bash
wp aiseo image analyze 123 --format=json
```

Replace `123` with the post ID. The command scans image tags in the saved post content and looks up attachments by their `wp-image-ID` class. An image rendered only by a template or inserted from an external URL can therefore be absent from the report.

Use the attachment IDs to inspect the actual images. Check that alt text conveys their purpose in context. Leave decorative images with an appropriate empty alternative. See [Media Library alt text](../content/image-alt-text.md) to edit an attachment. Verify the final visible post markup as well, since an existing Image block can retain its own alt text.

# Per-post unified SEO report

Generate one report for a post's content, readability, technical metadata, images, links, and permalink. This helps an editor choose concrete revisions to one article.

1. Find the post ID in WordPress. In the command below, substitute that ID for 123.
2. Review section scores and the prioritized recommendations. For example, inspect which inline images have meaningful alt text before acting on an image-coverage score.
3. Save your article changes and run the report again with `--force-refresh` to bypass a cached result.

```sh
wp aiseo report unified 123 --format=json
wp aiseo report unified 123 --force-refresh --format=json
```

An authenticated integration can request `GET /wp-json/aiseo/v1/report/unified/123` with permission to edit the post. The report reads saved metadata and post content. Theme output, global schema, and dynamically rendered blocks can change what appears to visitors, so confirm important findings in the live page source.

To share a snapshot of metadata coverage across posts, use the [site HTML report](/docs/monitoring/site-report).

[Retrieve the saved report](report-history.md) before generating a fresh assessment.

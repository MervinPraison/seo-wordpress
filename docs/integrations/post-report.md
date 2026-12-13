# Per-post unified SEO report

Generate one report for a post's content, readability, technical metadata, images, links, and permalink. This helps an editor choose concrete revisions to one article.

```diagram
type: flow
label: Review one post
steps:
  - title: Generate the report
    description: Use a known post ID to read content, readability, metadata, image, link and permalink findings.
  - title: Inspect one finding
    description: Compare a recommendation with the post itself. An image coverage score is a cue to inspect actual alt text.
  - title: Measure an edit
    description: After saving the revision, use --force-refresh to regenerate results from the current post.
```

## Generate and compare reports

<Steps>
<Step title="Identify the article">

Find the post ID in WordPress and substitute it for `123`.

```sh
wp aiseo report unified 123 --format=json
```

</Step>

<Step title="Choose a recommendation">

Review section scores and the prioritized recommendations. For example, inspect which inline images have meaningful alt text before acting on an image-coverage score.

</Step>

<Step title="Refresh after editing">

Save your changes, then bypass the cached result for the same post.

```sh
wp aiseo report unified 123 --force-refresh --format=json
```

</Step>
</Steps>

An authenticated integration can request `GET /wp-json/aiseo/v1/report/unified/123` with permission to edit the post.

<Accordion title="Why might a finding differ from the live page?">

The report reads saved metadata and post content. Theme output, global schema, and dynamically rendered blocks can change what appears to visitors, so confirm important findings in the live page source.

</Accordion>

- [Site HTML report](/docs/monitoring/site-report) for a shareable snapshot across posts.
- [Saved post reports](report-history.md) for a baseline before recalculating.

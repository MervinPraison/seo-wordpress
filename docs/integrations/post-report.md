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

Find the post ID in WordPress. In the command below, substitute that ID for 123.

</Step>

<Step title="Choose a recommendation">

Review section scores and the prioritized recommendations. For example, inspect which inline images have meaningful alt text before acting on an image-coverage score.

</Step>

<Step title="Refresh after editing">

Save your article changes and run the report again with `--force-refresh` to bypass a cached result.

</Step>
</Steps>

```sh
wp aiseo report unified 123 --format=json
wp aiseo report unified 123 --force-refresh --format=json
```

An authenticated integration can request `GET /wp-json/aiseo/v1/report/unified/123` with permission to edit the post.

<Accordion title="Why might a finding differ from the live page?">

The report reads saved metadata and post content. Theme output, global schema, and dynamically rendered blocks can change what appears to visitors, so confirm important findings in the live page source.

</Accordion>

To share a snapshot of metadata coverage across posts, use the [site HTML report](/docs/monitoring/site-report).

[Retrieve the saved report](report-history.md) before generating a fresh assessment.

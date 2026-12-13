# Advanced content analysis

Analyze a saved post's structure, keyword use, readability, links, and technical signals. The analyzer reads its content and metadata.

Use the [editor analysis](../editor/content-analysis.md) for feedback while writing.

## Investigate one saved article

```diagram
type: flow
label: "Advanced content analysis. Investigate one saved article"
steps:
  - title: Select the post
    description: Use the saved post ID and the focus phrase appropriate for this article.
  - title: Inspect one finding
    description: Check the actual title, passage, image or link behind the score.
  - title: Rerun the same analysis
    description: Update the post and compare the individual result with the earlier output.
```

## Run and interpret the analyzer

```bash
wp aiseo advanced analyze 123 --keyword="coastal walks" --format=json
```

Replace the example ID and phrase. Choose one finding, such as missing alt text or a long opening paragraph, and inspect the passage.

Consider what the page does. A call-to-action check can matter more for a landing page than for a reference article.

Update the post and run the same command to compare that finding.

- Check actual clicks and impressions in [Search Console](../monitoring/search-console.md).
- Read the [per-post report](../integrations/post-report.md) for a saved assessment across several sections.

- [Analyze several posts at once](bulk-content-analysis.md) to find other pages needing attention.

<Accordion title="What if my draft revision is missing from the analysis?">

The command reads the saved content. Update the post or use the live sidebar to review a revision that still exists only in the editor.

</Accordion>

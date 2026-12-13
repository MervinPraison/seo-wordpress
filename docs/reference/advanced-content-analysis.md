# Advanced content analysis

Use the advanced analyzer to examine an existing post's structure, keyword use, readability, links, and technical signals together. It reads the saved content and metadata. The [editor analysis](../editor/content-analysis.md) gives feedback during writing.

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

Replace the example ID and phrase. Start with one specific finding, such as missing alt text or an overly long first paragraph. Inspect the actual post before editing. Some signals, such as a call-to-action phrase, are more relevant to a landing page than to a reference article.

Update the post and run the same command to compare the individual finding. The score is a set of plugin checks. For actual clicks and impressions use [Search Console](../monitoring/search-console.md). For a saved multi-section assessment use the [per-post report](../integrations/post-report.md).

[Analyze several posts at once](bulk-content-analysis.md).

<Accordion title="What if my draft revision is missing from the analysis?">

The command reads the saved content. Update the post or use the live sidebar to review a revision that still exists only in the editor.

</Accordion>

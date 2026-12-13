# Advanced content analysis

Use the advanced analyzer to examine an existing post's structure, keyword use, readability, links, and technical signals together. It reads the saved content and metadata. The [editor analysis](../editor/content-analysis.md) gives feedback during writing.

```bash
wp aiseo advanced analyze 123 --keyword="coastal walks" --format=json
```

Replace the example ID and phrase. Start with one specific finding, such as missing alt text or an overly long first paragraph. Inspect the actual post before editing. Some signals, such as a call-to-action phrase, are more relevant to a landing page than to a reference article.

Update the post and run the same command to compare the individual finding. The score is a set of plugin checks. For actual clicks and impressions use [Search Console](../monitoring/search-console.md). For a saved multi-section assessment use the [per-post report](../integrations/post-report.md).

[Analyze several posts at once](bulk-content-analysis.md).

# AI optimization tips for an existing post

Use this report when a post already has a draft and you want a prioritized list of possible revisions. The plugin sends the post title, focus keyword, word count, and findings from its content analysis to the configured [AI provider](../integrations/ai-providers.md).

```bash
wp aiseo content optimize 123 --format=json
```

Replace 123 with the post ID. Read the proposed changes alongside the article. For instance, if a tip recommends a more specific heading, check that the paragraph below it actually answers the question. Apply the changes you agree with in the editor. Generating the report leaves the article available for your review.

Use [live content analysis](../editor/content-analysis.md) to check the revised draft. If you want a candidate rewrite of a particular block, use the [content rewriter](../content/content-rewriter.md).

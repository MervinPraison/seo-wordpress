# Content gap analysis

Ask your [AI provider](../integrations/ai-providers.md) for ideas that your recent published titles may have missed. This is useful when planning the next few articles in an established series.

## Test a proposed gap in coverage

```diagram
type: flow
label: "Content gap analysis. Test a proposed gap in coverage"
steps:
  - title: Sample published titles
    description: The command sends titles from the chosen recent posts alongside the niche.
  - title: Examine each idea
    description: Compare the suggested topic with the full article text and older coverage.
  - title: Choose a next step
    description: Improve or link to an existing page, or brief a genuinely new article.
```

## Review gaps in a sample

```bash
wp aiseo content gaps "Coastal walking guides" --limit=30 --format=json
```

The command collects titles from the selected published posts and supplies them with the niche. Inspect each suggested topic and its reasoning. A title can omit a subject that the article already covers, and sites with larger archives may have relevant older posts outside the sample.

Search your site for each suggestion. When an existing page already answers the question, update it or link to it. For a genuinely new subject, turn the idea into a [content brief](../content/content-briefs.md). Treat AI estimates as planning input and use [Search Console](../monitoring/search-console.md) for measured search performance.

<Accordion title="Why did it suggest something we already cover?">

The input uses a bounded set of published titles. A title may omit a subject discussed in the body, and an older post may fall outside the sample.

</Accordion>

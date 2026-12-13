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

The command supplies the niche and titles from the selected published posts to your provider. Read each proposed topic and its reasoning.

A title can omit something the article already covers. Older posts can also fall outside the sample.

Search your site for each suggestion.

- **Already covered:** Update the existing page or link to it.
- **New subject:** Turn the idea into a [content brief](../content/content-briefs.md).

Use AI estimates for planning. Check measured search performance in [Search Console](../monitoring/search-console.md).

<Accordion title="Why did it suggest something we already cover?">

The input uses a bounded set of published titles. A title may omit a subject discussed in the body, and an older post may fall outside the sample.

</Accordion>

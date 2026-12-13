# AI optimization tips for an existing post

Use this report when a post already has a draft and you want a prioritized list of possible revisions. The plugin sends the post title, focus keyword, word count, and findings from its content analysis to the configured [AI provider](../integrations/ai-providers.md).

## Turn a suggestion into a checked edit

```diagram
type: flow
label: "AI optimization tips for an existing post. Turn a suggestion into a checked edit"
steps:
  - title: Gather inputs
    description: Send the saved title, keyword, word count and content-analysis findings to the provider.
  - title: Review recommendations
    description: Compare each proposed change with the actual article and its audience.
  - title: Edit and recheck
    description: Apply the revisions you choose, save and inspect the related content checks.
```

## Request useful revision ideas

```bash
wp aiseo content optimize 123 --format=json
```

Replace 123 with the post ID. Read the proposed changes alongside the article. For instance, if a tip recommends a more specific heading, check that the paragraph below it actually answers the question. Apply the changes you agree with in the editor. Generating the report leaves the article available for your review.

Use [live content analysis](../editor/content-analysis.md) to check the revised draft. If you want a candidate rewrite of a particular block, use the [content rewriter](../content/content-rewriter.md).

<Accordion title="Does running the command rewrite my post?">

It produces proposed changes. Use the editor to apply a revision after checking that the suggested wording accurately describes your content.

</Accordion>

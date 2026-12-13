# AI optimization tips for an existing post

Use this report to prioritize revisions to an existing draft. The plugin sends the title, focus keyword, word count and content analysis findings to the configured [AI provider](../integrations/ai-providers.md).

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

Replace `123` with the post ID. Read each proposed change alongside the article.

If a tip recommends a more specific heading, check whether the paragraph below answers that question. Apply the changes you accept in the editor.

- Check the revised draft with [live content analysis](../editor/content-analysis.md).
- Request new wording for one block with the [content rewriter](../content/content-rewriter.md).

<Accordion title="Does running the command rewrite my post?">

It produces proposed changes. Use the editor to apply a revision after checking that the suggested wording accurately describes your content.

</Accordion>

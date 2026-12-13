# Generate and review metadata in bulk

Use a configured [AI provider](../integrations/ai-providers.md) to draft several SEO titles or descriptions, then approve the ones you intend to save.

## Review a batch before saving

```diagram
type: flow
label: "Generate and review metadata in bulk. Review a batch before saving"
steps:
  - title: Select posts
    description: Filter to posts that belong in the same editorial review.
  - title: Generate candidates
    description: Request titles or descriptions and inspect each proposed value.
  - title: Approve specific rows
    description: Save approved changes and reopen a sample edited post to verify its stored value.
```

## Generate metadata in a batch

<Steps>
<Step title="Choose the posts">

Open **AISEO → Bulk Editor**. Filter to a manageable set of posts, then select them.

</Step>
<Step title="Review the generated rows">

Choose **Generate Titles for Selected** or **Generate Descriptions for Selected**. Review the original and generated text in the results.

</Step>
<Step title="Save approved changes">

Select the changes you want to apply and choose **Save Approved Changes**. Open one updated post to confirm its saved metadata. Check its title or description in the [search preview](search-preview.md).

</Step>
</Steps>

- To enter wording for individual rows, use [manual bulk editing](bulk-editor.md).
- To fill missing descriptions from existing post text, use [bulk description filling](bulk-fill-descriptions.md).

<Accordion title="What if the generated wording only suits some posts?">

Select the rows that pass review before saving approved changes. You can edit the other posts individually in the inline editor.

</Accordion>

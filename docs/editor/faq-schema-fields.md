# FAQ schema fields in the SEO sidebar

Use the sidebar's FAQ fields to describe questions and answers that readers can already see on a page.

## Choose the source of your FAQ markup

```diagram
type: graph
label: "FAQ schema fields in the SEO sidebar. Choose the source of your FAQ markup"
direction: LR
nodes:
  - id: topic
    title: Choose the source of your FAQ markup
    description: Will filling these fields create an FAQ section for visitors? The sidebar stores structured fields.
  - id: choice1
    title: Visible FAQ block
    description: The plugin can read questions and answers from supported FAQ blocks in the post.
  - id: choice2
    title: Sidebar fields
    description: Enter pairs that are already visible elsewhere in the article.
  - id: choice3
    title: Published graph
    description: Check the final FAQPage and its answers against the reader-facing page.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Enter and verify a pair

<Steps>
<Step title="Open FAQ schema">

Open the post's SEO sidebar and select **Schema → FAQ Schema → Add Question**.

</Step>
<Step title="Enter visible questions and answers">

Enter the complete question and answer exactly as the page presents them. Use **Preview JSON-LD** to inspect the proposed markup.

</Step>
<Step title="Check the public graph">

Update the post and look for a `FAQPage` node in the public JSON-LD when schema output is enabled.

</Step>
</Steps>

The sidebar fields store structured data. Use the [FAQ block](faq-block.md) to display new questions and answers in the article itself. The schema output can also read supported Yoast and Rank Math FAQ blocks already in the article. If the same question appears in the sidebar and a supported block, review the resulting answer in the rendered schema.

<Accordion title="Will filling these fields create an FAQ section for visitors?">

The sidebar stores structured fields. If the questions and answers need a visible section, add the FAQ block or publish the text in the article itself.

</Accordion>

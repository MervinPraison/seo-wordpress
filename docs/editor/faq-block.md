---
title: "FAQ block"
description: "Publish a set of questions and answers that readers can see and the plugin can use in FAQ structured data."
---

# FAQ block

Publish a set of questions and answers that readers can see and the plugin can use in FAQ structured data.

## From visible questions to structured data

```diagram
type: flow
label: "FAQ block. From visible questions to structured data"
steps:
  - title: Insert AISEO FAQ
    description: Place the block where the reader should see its questions and answers.
  - title: Complete each pair
    description: Write the exact question and a factual answer in the block.
  - title: Inspect the output
    description: Verify the visible pairs and look for their text in the published JSON-LD.
```

## Publish a question and answer

<Steps>
<Step title="Insert the FAQ block">

Open the block inserter in the WordPress block editor and search for **AISEO FAQ**.

</Step>
<Step title="Complete the pairs">

Enter one question and its complete answer. Add more pairs as needed. “Where does the walk begin?” might be answered with the meeting place already listed on your event page.

</Step>
<Step title="Check the published output">

Save and inspect the published page. Read each question beside its answer, then look for the question text in the page's JSON-LD when schema output is enabled.

</Step>
</Steps>

Use this block when you already know the answers. For suggested questions based on existing source material, see the [FAQ generator](/docs/content/faq-generator). Review generated answers before publishing them in the block.

[Describe questions already on the page using the SEO sidebar](faq-schema-fields.md).

<Accordion title="Should I enter every block question again in the schema sidebar?">

The plugin can read questions from its FAQ block. After saving, inspect the visible answer and the public structured data before adding another copy.

</Accordion>

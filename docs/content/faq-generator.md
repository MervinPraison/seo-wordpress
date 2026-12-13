---
title: "AI FAQ generator"
description: "Draft questions and answers from source text that you supply, then review each answer against that text."
---

# AI FAQ generator

Draft questions and answers from source text that you supply, then review each answer against that text.

## From source passage to verified answers

```diagram
type: flow
label: "AI FAQ generator. From source passage to verified answers"
steps:
  - title: Provide the source
    description: Paste only the passage that should support the proposed answers.
  - title: Request questions
    description: Choose the number of candidates and run the generator.
  - title: Verify every answer
    description: Check each response against the passage before moving the approved pairs to the editor.
```

## Generate questions from source text

<Steps>
<Step title="Open the FAQ generator">

With an [AI provider connected](../integrations/ai-providers.md), open **AISEO → AI Content → FAQ Generator**.

</Step>
<Step title="Supply the source text">

Paste the passage that should support the answers.

**Example.** For a venue, use the policy that gives guests the meeting point and cancellation window.

</Step>
<Step title="Generate the questions">

Under **Number of FAQs**, choose **3**, **5** or **10**. Select **Generate FAQs**.

</Step>
<Step title="Verify each answer">

- Find the sentence that supports the answer.
- Check dates, prices, exceptions, and who “you” refers to.
- Remove any answer you cannot verify.

</Step>
</Steps>

## Use the reviewed answers

<Tabs>
<Tab title="Add to an existing post">

Choose **Copy to Clipboard**. Open the post and paste the reviewed text. To show each question beside its answer, use the [AISEO FAQ block](/docs/editor/faq-block).

</Tab>
<Tab title="Create a new post">

Choose a post type and select **Create Post**. Open the new entry in the editor to review the questions and answers in context.

</Tab>
</Tabs>

<Accordion title="What if the generator gives a plausible but unsupported answer?">

Find the sentence that supports it. If the information is absent, confirm it independently or leave that answer out before publishing.

</Accordion>

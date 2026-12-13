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

Open **AISEO → AI Content → FAQ Generator** with an AI provider connected. Paste the passage that should support the answers, choose **3**, **5** or **10** under **Number of FAQs**, and select **Generate FAQs**. A venue policy that explicitly lists the meeting point and cancellation window is a useful input.

Check each suggested answer, especially dates, prices, exceptions and the meaning of “you”. Remove any answer the source does not support. Use **Copy to Clipboard** or choose a post type and **Create Post** to review the result in the editor.

To publish hand-reviewed question-and-answer pairs as a visible component, use the [AISEO FAQ block](/docs/editor/faq-block).

<Accordion title="What if the generator gives a plausible but unsupported answer?">

Find the sentence that supports it. If the information is absent, confirm it independently or leave that answer out before publishing.

</Accordion>

---
title: "Readability checks"
description: "Find sentences and passages that might slow readers down while they follow a guide."
---

# Readability checks

Find sentences and passages that might slow readers down while they follow a guide.

## Investigate a difficult passage

```diagram
type: graph
label: "Readability checks. Investigate a difficult passage"
direction: LR
nodes:
  - id: topic
    title: Investigate a difficult passage
    description: What if a necessary technical term lowers the score? Keep the accurate term and explain it in context.
  - id: choice1
    title: Sentence length
    description: Split an instruction when one sentence contains several distinct actions.
  - id: choice2
    title: Paragraph structure
    description: Separate changes of subject so the reader can find the next step.
  - id: choice3
    title: Voice and transitions
    description: Read the passage aloud to check who performs the action and how ideas connect.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Review a passage

Open **Praison AI SEO → Readability** in the block editor. The live analyzer examines reading ease, long sentences, paragraph length, passive voice, transitions and subheading distribution. A technical term can be necessary even when it makes a reading score lower.

Try breaking a long instruction into an action and a separate explanation. For example, “After selecting the correct settings and reviewing the preview, you may proceed to save” becomes “Review the preview. Then save the settings.” Recheck the live feedback and read both versions aloud before keeping the edit.

For feedback about particular English words or phrases, see [inclusive-language suggestions](/docs/editor/inclusive-language).

<Accordion title="What if a necessary technical term lowers the score?">

Keep the accurate term and explain it in context. Rework the surrounding structure when that makes the passage easier to follow.

</Accordion>

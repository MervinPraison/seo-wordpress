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

Open **Praison AI SEO → Readability** in the block editor. The live checks cover reading ease, sentence and paragraph length, passive voice, transitions and subheading distribution.

Try separating an action from its explanation.

| Original instruction | Simpler version |
| --- | --- |
| After selecting the correct settings and reviewing the preview, you may proceed to save. | Review the preview. Then save the settings. |

Read both versions aloud and recheck the live feedback before keeping the edit. Keep technical terms when the passage needs them.

For feedback about particular English words or phrases, see [inclusive-language suggestions](/docs/editor/inclusive-language).

<Accordion title="What if a necessary technical term lowers the score?">

Keep the accurate term and explain it in context. Rework the surrounding structure when that makes the passage easier to follow.

</Accordion>

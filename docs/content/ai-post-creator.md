---
title: "AI post and page drafts"
description: "Turn a topic into a draft you can edit in WordPress with your site's configured AI provider."
---

# AI post and page drafts

Turn a topic into a draft you can edit in WordPress with your site's configured AI provider.

## From topic to editable draft

```diagram
type: flow
label: "AI post and page drafts. From topic to editable draft"
steps:
  - title: Define the topic
    description: Give the provider a narrow subject, post type and approximate length.
  - title: Generate the text
    description: Inspect the proposed article before creating a WordPress entry.
  - title: Create a draft
    description: Open the new item under Posts or Pages and verify every factual claim.
```

## Create your first draft

<Steps>
<Step title="Set up the provider">

Open **AISEO → AI Content → Post Creator**. If generation is disabled, ask an administrator to configure a provider.

- **WordPress 7.0 or later:** Configure a supported provider under **Settings → Connectors**.
- **OpenAI key:** Enter the key in **AISEO → Settings**.

</Step>
<Step title="Describe the assignment">

Enter a focused topic, post type and content length. Add a focus keyword if you have one.

**Example topic:** “How to distinguish three UK spring wildflowers by their leaves” gives the writer a clearer assignment than “wildflowers”.

</Step>
<Step title="Review the generated article">

Choose **Generate Post** and read the generated content. Use **Create Post** to create the WordPress entry from the result. Review it in the normal editor before publishing.

</Step>
</Steps>

Find the draft under **Posts** or **Pages**, depending on your selected type. Verify names, dates and sources before you edit its [title and description](/docs/features/meta-optimization).

For a batch of topics, see [bulk drafts](/docs/reference/bulk-drafts).

<Accordion title="Where should I look if the new entry is missing?">

Check the post type you selected. A generated page appears under Pages, while a generated post appears under Posts. Generating text and creating the entry are separate actions.

</Accordion>

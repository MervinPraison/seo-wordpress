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

Open **AISEO → AI Content → Post Creator**. If generation is disabled, an administrator can configure a supported provider under **Settings → Connectors** on WordPress 7.0 or later, or an OpenAI key in **AISEO → Settings**.

</Step>
<Step title="Describe the assignment">

Enter a focused topic, choose the post type and content length, and optionally provide a focus keyword. “How to distinguish three UK spring wildflowers by their leaves” is easier to check than “wildflowers”.

</Step>
<Step title="Review the generated article">

Choose **Generate Post** and read the generated content. Use **Create Post** to create the WordPress entry from the result. Review it in the normal editor before publishing.

</Step>
</Steps>

Check the draft under **Posts** or **Pages**, according to the type you chose. Verify names, dates and sources, and edit the [title and description](/docs/features/meta-optimization) for the article you actually intend to publish.

For a batch of topics, see [bulk drafts](/docs/reference/bulk-drafts).

<Accordion title="Where should I look if the new entry is missing?">

Check the post type you selected. A generated page appears under Pages, while a generated post appears under Posts. Generating text and creating the entry are separate actions.

</Accordion>

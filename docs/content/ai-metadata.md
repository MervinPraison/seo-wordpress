---
title: "AI metadata generation"
description: "Generate a suggested title, description or focus keyword from the content of an existing post."
---

# AI metadata generation

Generate a suggested title, description or focus keyword from the content of an existing post.

## Which field needs a suggestion?

```diagram
type: graph
label: "AI metadata generation. Which field needs a suggestion?"
direction: LR
nodes:
  - id: topic
    title: Which field needs a suggestion?
    description: Will the suggestion change the heading readers see? The saved SEO title controls search metadata.
  - id: choice1
    title: SEO title
    description: Choose a headline for the search result that matches the article's subject.
  - id: choice2
    title: Description
    description: Summarize the benefit the reader will get from visiting.
  - id: choice3
    title: Focus keyword
    description: Choose the phrase you want the editor to analyze against the article.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Generate and review a field

<Tabs>
<Tab title="Block editor">

Open **Praison AI SEO → General**. With a provider connected, choose **Generate with AI** beside the field you want to fill.

Edit the suggestion and update the post. WordPress keeps the visible article heading in its own post title field.

</Tab>

<Tab title="Dashboard">

Open **AISEO → SEO Tools → Meta Generator**, select a saved post and request a title, description or keyword.

Confirm your final choice in the editor. For several headline options, try [Meta Variations](/docs/content/meta-variations).

</Tab>
</Tabs>

After saving, compare the [search preview](/docs/editor/search-preview) with the public page's HTML source.

<Accordion title="Will the suggestion change the heading readers see?">

The saved SEO title controls search metadata. To change the visible article heading, edit the WordPress post title itself.

</Accordion>

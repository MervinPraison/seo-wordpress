---
title: "Search metadata"
description: "Use the title and description together to help a reader decide whether a page answers their question."
---

# Search metadata

Use the title and description together to help a reader decide whether a page answers their question.

For a guide about early spring flowers, the title might name the plants and region. The description can explain that the guide includes photographs and flowering times. Repeating the title in the description uses up space without helping the reader.

```diagram
type: flow
steps:
  - title: Choose the page
    note: What question does it answer?
    description: Pick one published post or page and identify the reader you wrote it for.
  - title: Write the snippet
    note: Title and description
    description: Put the topic in the title and the practical benefit in the description.
  - title: Check the output
    note: Save and view source
    description: Inspect the document title and meta description on the public URL.
```

## Choose the right editing surface

<Tabs>
<Tab title="One page">

Open the [SEO sidebar](/docs/editor/seo-sidebar), write the [SEO title](/docs/features/title-optimization) and [description](/docs/features/meta-description), and check both device previews. Update the post.

</Tab>
<Tab title="Many pages">

Use [metadata templates](/docs/editor/title-templates) for recurring formats. To give each page different text in one session, open the [bulk editor](/docs/editor/bulk-editor).

</Tab>
</Tabs>

Visit the public page and open its HTML source. Search for `<title>` and `name="description"`. These are the values a crawler can read. The wording a search engine displays can vary by query.

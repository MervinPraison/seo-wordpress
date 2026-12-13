---
title: "Fill empty descriptions from page text"
description: "Populate missing saved meta descriptions using existing excerpts or page text. This batch action works without an AI account."
---

# Fill empty descriptions from page text

Populate missing saved meta descriptions using existing excerpts or page text. This batch action works without an AI account.

## How a post gets its first saved description

```diagram
type: flow
label: "Fill empty descriptions from page text. How a post gets its first saved description"
steps:
  - title: Check eligibility
    description: Skip protected posts, existing descriptions and posts the current user cannot edit.
  - title: Extract a passage
    description: Use the excerpt when available or shorten text from the post body.
  - title: Count saved changes
    description: Review the number actually filled and inspect the results in Quick Edit.
```

## Fill selected posts

In **Posts → All Posts**, select a few posts and choose **Fill empty SEO descriptions from page text** under **Bulk actions**. Click **Apply**. WordPress reports the number of descriptions filled.

The action prefers the excerpt and otherwise uses the post body. It removes shortcodes and markup and shortens the result. It skips password-protected posts, existing saved descriptions, empty results and posts you cannot edit. If a batch of five reports two changes, check those conditions before retrying it.

Use [Quick Edit](/docs/editor/quick-edit) to review the saved descriptions. Replace an extract that starts with formatting boilerplate or an unrelated introduction with a more useful sentence.

<Accordion title="Which source should I edit when the filled description reads poorly?">

The batch writes a stored description from the excerpt or body. Edit that stored field in Quick Edit to give this page a better summary.

</Accordion>

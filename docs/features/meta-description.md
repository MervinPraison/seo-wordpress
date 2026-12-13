---
title: "Meta descriptions"
description: "Describe what readers will find on a page in one or two specific sentences."
---

# Meta descriptions

Describe what readers will find on a page in one or two specific sentences.

## Where a description comes from

```diagram
type: flow
label: "Meta descriptions. Where a description comes from"
steps:
  - title: Saved description
    description: A public post can use the custom wording saved in its SEO field.
  - title: Description format
    description: When the field is empty, the configured format can expand an excerpt or content.
  - title: Fallback text
    description: The plugin can shorten an excerpt or page text when needed.
  - title: Public tag
    description: Inspect the meta description in the HTML presented to the visitor.
```

## Write a useful summary

<Steps>
<Step title="Open the description field">

Open the post and enter **Praison AI SEO → General → Meta description**, or use the description field in the Classic Editor SEO metabox.

</Step>
<Step title="Write a specific summary">

For a wildflower guide, try “Identify ten April wildflowers on the North Downs using close-up photos, flowering dates and leaf shapes.”

</Step>
<Step title="Save and verify">

Check the [search preview](/docs/editor/search-preview), update the post and look for `name="description"` in the source of its public URL. The preview meters are editing guides. A search engine may use another passage.

</Step>
</Steps>

## What happens when the field is empty?

A public post can show a description even when its stored editing field is empty. Its fallback starts with the [description format](/docs/editor/title-templates) and can use an excerpt or shortened page text.

**Password-protected posts** omit their description.

<Accordion title="What happens on a Bricks-built page with no excerpt or body text?">

A format using `%excerpt%` can read saved text from Bricks text, basic text and section elements. The plugin strips dynamic tags.

Inspect the public source on a builder page. If the extract misses the page’s main point, write a custom description.

</Accordion>

To populate empty saved fields on existing posts, use [Fill empty SEO descriptions](/docs/editor/bulk-fill-descriptions).

<Accordion title="Why might the editing field be empty when the page has a description?">

The plugin can generate the public tag at render time. If you want a stored value for this page, save your own description or use the bulk fill action.

</Accordion>

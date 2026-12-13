# Meta description templates

Use description templates to supply a fallback for posts, pages, category archives, tag archives, or custom taxonomy archives with no saved description.

## Choose the source for the description

```diagram
type: graph
label: "Meta description templates. Choose the source for the description"
direction: LR
nodes:
  - id: topic
    title: Choose the source for the description
    description: Which page should I use to test a changed format? Open a published page or archive of the corresponding type with no saved custom description.
  - id: choice1
    title: Post or page
    description: Use an offered variable such as the excerpt to summarize this piece of content.
  - id: choice2
    title: Term archive
    description: Use the archive's own description to introduce a category or tag.
  - id: choice3
    title: Individual override
    description: Save a custom description when a particular landing page needs different wording.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Configure and test a format

<Steps>
<Step title="Open description formats">

Open **AISEO → Settings → Search Appearance → Meta description formats**.

</Step>
<Step title="Choose the right variables">

Choose the format for the content type. For a post with a written excerpt, try `%excerpt%`. For a category with its own description, use `%term_description%`. The variable chips show which fields each template supports.

</Step>
<Step title="Verify a matching URL">

Save the settings. Open a published post or archive that has no custom SEO description. Inspect its HTML source for `<meta name="description">` and confirm the text comes from the intended fields.

</Step>
</Steps>

For an individual landing page, save a [custom meta description](../features/meta-description.md). To write the format into the post's stored SEO metadata when it is saved, enable [fill-on-save](metadata-on-save.md).

<Accordion title="Which page should I use to test a changed format?">

Open a published page or archive of the corresponding type with no saved custom description. Its public HTML lets you inspect the fallback without the override.

</Accordion>

# Fill empty SEO metadata when saving a post

The fill-on-save switches store a title or description made from the site's templates when a post is saved and its corresponding SEO field is empty. Existing custom values are preserved. The formatting step can run without an AI provider.

## When does a template become a stored value?

```diagram
type: graph
label: "Fill empty SEO metadata when saving a post. When does a template become a stored value?"
direction: LR
nodes:
  - id: topic
    title: When does a template become a stored value?
    description: Why did a later template change have no effect on this post? A previous save may have stored the earlier formatted text.
  - id: choice1
    title: Empty field and switch on
    description: Saving the post can store the formatted title or description in this field.
  - id: choice2
    title: Existing custom value
    description: The saved wording stays in place when the plugin checks for empty fields.
  - id: choice3
    title: Empty field and switch off
    description: The public page can still use its fallback format without a stored custom value.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Enable and test the switches

<Steps>
<Step title="Open feature switches">

Open **AISEO → Settings → General & AI → Features**.

</Step>
<Step title="Select the fields to fill">

Enable **Fill empty SEO titles from the title format when a post is saved**, **Fill empty meta descriptions from the description format when a post is saved**, or both.

</Step>
<Step title="Compare blank and custom values">

Save a test post with those SEO fields empty, reopen it, and check its stored values. Confirm that a different post with custom text keeps its values.

</Step>
</Steps>

A stored value can continue to take precedence after you change the template. Use the live [title format](title-templates.md) and [description format](description-templates.md) when you want to update fallback wording centrally. Use [bulk description filling](bulk-fill-descriptions.md) to act on existing posts in one batch.

<Accordion title="Why did a later template change have no effect on this post?">

A previous save may have stored the earlier formatted text. Inspect the SEO field on the individual post before changing the site-wide template again.

</Accordion>

---
title: "Custom fields in metadata templates"
description: "Reuse explicitly approved public text and numbers in SEO titles and descriptions."
---

# Custom fields in metadata templates

Reuse a book title, model number, or other public field in the search snippet for a group of posts.

```diagram
type: graph
direction: LR
label: From a public field to a search snippet
nodes:
  - id: approve
    title: Approve a field
    description: An administrator enters the exact WordPress field name.
  - id: add
    title: Insert its variable
    description: Add the chip to a post or page title or description format.
  - id: view
    title: Verify a published page
    description: View the generated title or description with the per-post override empty.
edges:
  - from: approve
    to: add
  - from: add
    to: view
```

<Steps>
<Step title="Approve a public field">

Open **AISEO → Settings → Search Appearance → Title formats**. Add `book_title` to **Custom fields approved for public metadata** and save. You can approve up to 30 exact field names. Use only values suitable for anyone to see.

</Step>
<Step title="Add the variable">

Select the new `%field_book_title%` chip in a post or page format. For example, `%field_book_title% %sep% %sitename%` shows the book title followed by your site name when both values are available.

</Step>
<Step title="Check a public page">

Open a published page with the custom field populated and its SEO override empty. View the page source to check its title or description. Remove the field from the approved list and save if it should no longer appear.

</Step>
</Steps>

| Field or page state | Result |
| --- | --- |
| One approved text or numeric value | Uses the value, including `0`. |
| Missing value, list, multiple values or protected field | Omits the variable. |
| Draft, private or password-protected page | Omits the variable. |
| A custom SEO title or description is saved on the page | Uses the saved wording for that field. |

<Accordion title="Does Fill on save store the custom field in my SEO metadata?">

Formats containing these variables stay dynamic. Removing a field from the allowlist stops future generation from using it. A manually saved override takes precedence, and a full-page cache may need purging.

</Accordion>

[Review other available template variables](title-templates.md).

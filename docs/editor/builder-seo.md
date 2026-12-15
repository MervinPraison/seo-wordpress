---
title: "SEO metadata in page builders"
description: "Edit a search title and description while working in Elementor or open the shared WordPress SEO editor from Bricks."
---

# SEO metadata in page builders

Set the search title and meta description for the page you’re designing. Both values are shared with the WordPress SEO sidebar and metabox.

```diagram
type: graph
direction: LR
label: Edit a search snippet while designing a page
nodes:
  - id: builder
    title: Open Page Settings
    description: Look for Praison AI SEO in the current page’s settings.
  - id: editor
    title: Save SEO metadata
    description: Enter a title, a description, or both. The SEO fields save independently of layout.
  - id: verify
    title: Check the live page
    description: View the page source to confirm the title and description. Search engines can choose different snippet wording.
edges:
  - from: builder
    to: editor
  - from: editor
    to: verify
```

<Tabs>
<Tab title="Elementor">

<Steps>
<Step title="Open the SEO panel">

In Elementor, open **Page Settings → Praison AI SEO**.

</Step>
<Step title="Save the search snippet">

Enter the **SEO title** and **Meta description**, then select **Save SEO metadata**. Leave either blank to use its default format.

</Step>
<Step title="Save the page layout">

Use Elementor’s own save or publish control for the layout. Reopen the panel to confirm the SEO values.

</Step>
</Steps>

</Tab>
<Tab title="Bricks">

Open **Page Settings** and locate **Praison AI SEO**. Use the shared WordPress SEO editor to update the title and description. You can also open the same page from **Pages → Edit** and use its [SEO sidebar or metabox](seo-sidebar.md).

Check the page source once after switching SEO plugins or themes. Give one plugin responsibility for each type of metadata.

</Tab>
</Tabs>

<Accordion title="My post type only shows a WordPress editor link">

Inline editing requires a public post type that exposes custom fields through WordPress REST. Follow **Open the WordPress SEO editor** to edit the fields where available.

</Accordion>

[Configure a reusable title or description format](title-templates.md).

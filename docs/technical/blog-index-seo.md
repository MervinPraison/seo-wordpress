# SEO for a separate posts page

If your homepage is a static page and WordPress displays recent articles at a separate address, such as `/journal/`, you can set metadata for that posts index.

```diagram
type: flow
label: How the separate posts page gets its metadata
numbered: true
steps:
  - title: Reading settings
    description: Find the WordPress page assigned to display recent posts.
  - title: Page override
    description: Inspect any title or description saved on that page before editing the shared blog settings.
  - title: Blog settings
    description: Use Blog Page Settings for the index fields and inspect the published posts-page URL.
```

<Steps>
<Step title="Find the posts page">

Check **WordPress Settings → Reading → Posts page** to find the assigned page.

</Step>
<Step title="Set the blog fields">

Open **AISEO → Settings → Search Appearance → Homepage SEO → Blog Page Settings**. Enter **Blog Page Title** and **Blog Page Meta Description**, then save.

</Step>
<Step title="Verify the index">

Open the public posts page signed out. Inspect its document title and `description` meta tag.

</Step>
</Steps>

A title or description saved in the designated page’s own SEO fields can take precedence over **Blog Page Settings**. Check the page editor if the published wording differs.

<AccordionGroup>
<Accordion title="Where do I edit a blog that opens at the site root?">

If recent posts are displayed at your site's root URL, use the [homepage settings](homepage-seo.md).

</Accordion>
</AccordionGroup>

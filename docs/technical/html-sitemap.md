# HTML sitemap for visitors

Publish a browsable site directory in a normal WordPress page. The shortcode groups links by content type and provides navigation when a group spans several pages.

```diagram
type: flow
label: From a WordPress shortcode to a browsable directory
numbered: true
steps:
  - title: Shortcode
    description: Add the shortcode to a public page and choose content type and taxonomy slugs.
  - title: Link groups
    description: The plugin assembles eligible links by content type using your chosen limits.
  - title: More links
    description: A Next page link appears when a group has more entries than the per-page limit.
```

<Steps>
<Step title="Create the directory page">

Create a page called **Site directory** and insert a **Shortcode** block.

</Step>
<Step title="Set the shortcode options">

Add the shortcode below and publish. This example lists posts and pages, adds categories and limits each group to 25 items per page.

```text
[aiseo_html_sitemap post_types="post,page" taxonomies="category" limit="25"]
```

</Step>
<Step title="Try the navigation">

Open the page signed out, follow a link, and use **Next page** if it appears. The next address includes `aiseo_map_page=2`.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="How many links will an unconfigured shortcode show?">

With no attributes, the shortcode lists public viewable post types, excluding attachments, with a default limit of 100 per group. The maximum is 1,000. Add `authors="1"` to request author archives. Taxonomy names are their WordPress slugs. Password protection, canonical URLs and indexing exclusions affect which links are displayed.

</Accordion>
</AccordionGroup>

For a URL to submit in Search Console, use the [XML sitemap index](../features/sitemap.md).

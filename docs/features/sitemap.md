# XML sitemap index

The sitemap index is the entry point for crawlers. It links to smaller XML files for posts, pages, archives and media. Submit the index once so search engines can discover additional files as your site grows.

```diagram
type: flow
label: "Follow a published post into the sitemap index."
numbered: true
steps:
  - title: Publish
    note: Public post
    description: Save a public post in a selected post type.
  - title: Check eligibility
    note: Visibility and canonical
    description: Passwords, indexing directives, sitemap exclusions and canonical choices affect inclusion.
  - title: Find the URL
    note: Child sitemap
    description: Follow the sitemap index to the child file containing the canonical URL.
```

<Steps>
<Step title="Enable the XML index">

In **AISEO → Settings → General & AI**, enable **Enable XML Sitemap** and save.

</Step>
<Step title="Open the index URL">

Open **AISEO → Technical SEO → XML Sitemap** and follow the link to `/sitemap_index.xml` on your site. `/sitemap.xml` is an alias. These are generated URLs.

</Step>
<Step title="Inspect a child file">

Open the posts sitemap and look for the address of a published, public post. Larger collections have numbered files with up to 1,000 candidate entries per page.

</Step>
<Step title="Submit the index">

In your site's **Google Search Console → Sitemaps**, submit the index URL. The directory also appears in the public site's virtual robots.txt when the feature is enabled.

</Step>
</Steps>



<AccordionGroup>
<Accordion title="Why is my public page missing?">

Check **AISEO → Advanced → Custom Post Types** for the selected types. In the post's SEO controls, check **Exclude from XML sitemap**, the index setting and the canonical URL. A canonical pointing off-site leaves the post out of the sitemap. After changing a setting, reopen the XML and clear any page or CDN cache that still serves the old response.

</Accordion>
</AccordionGroup>

| Looking for | Where to go |
|---|---|
| Categories, tags and author archives | [Archive sitemaps](../technical/archive-sitemaps.md) |
| Featured, inline or product gallery images | [Image sitemap](../technical/image-sitemap.md) |
| Video landing pages or recent journalism | [Video sitemap](../technical/video-sitemap.md) · [News sitemap](../technical/news-sitemap.md) |
| A browsable directory to put on your site | [HTML sitemap](../technical/html-sitemap.md) |

[Exclude a post from the XML sitemap](../technical/sitemap-exclusion.md).

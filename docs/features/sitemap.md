# XML sitemap index

Submit the sitemap index once to help crawlers find your posts, pages, archives and media. It points to the individual XML files and updates as your site grows.

```diagram
type: flow
label: "Follow a published post into the sitemap index."
numbered: true
steps:
  - title: Publish
    note: Public post
    description: Save a public post in a selected post type.
  - title: Check eligibility
    note: Visibility, canonical and redirects
    description: Check public access, indexing directives, sitemap exclusions, canonical choices and redirects set in the editor.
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

Copy the posts sitemap URL from the index and open it in a new tab. Look for the address of a published, public post. Larger collections have numbered files with up to 1,000 candidate entries per page.

</Step>
<Step title="Submit the index">

In your site's **Google Search Console → Sitemaps**, submit the index URL. The directory also appears in the public site's virtual robots.txt when the feature is enabled.

</Step>
</Steps>



<AccordionGroup>
<Accordion title="What if the browser displays raw XML?">

Find the `loc` values in the source. The sitemap index lists child files. Each child file lists the URLs in that collection.

If the source is valid and you expected the styled view, open **AISEO → Technical SEO → XML Sitemap** and use **Regenerate Sitemap**. Refresh the browser and purge any CDN cache serving older XML.

</Accordion>
<Accordion title="Why is my public page missing?">

Start in **AISEO → Advanced → Custom Post Types** and confirm the post type is selected. Then check the post itself.

- Turn off **Exclude from XML sitemap** for a post you want listed.
- Check that the post permits indexing.
- Inspect the canonical URL. A post that points to another page stays out of XML. The destination can appear from its own record if it meets the sitemap rules. If a theme or site plugin sets canonicals in code, open [SEO output filters](../integrations/seo-output-hooks.md) and follow **Verify a canonical change**.
- Check the [redirect in the post editor](../technical/post-redirect.md) and any rule in [Redirects Manager](../technical/redirects.md). A route that returns a permanent redirect or HTTP 410 is excluded. A temporary redirect preserves eligibility.

Reopen the XML. Clear any page or CDN cache that still serves the previous response.

</Accordion>
<Accordion title="Why does a numbered file have fewer entries than expected?">

Each file covers up to 1,000 candidates. The index skips a post type with up to 50 candidates when it verifies that no URLs are eligible and no integration supplies extra URLs. Larger batches can still appear in the index and return HTTP 404 if their candidates are excluded. Later files keep their own entries.

</Accordion>
<Accordion title="Which sitemap should I submit if I use Jetpack?">

Submit `/sitemap_index.xml` while Praison AI SEO XML sitemaps are enabled. Praison also serves the shared `/sitemap.xml` address and lists its own index in WordPress’s robots.txt. If you use Jetpack for News, its separate News sitemap remains available.

</Accordion>
<Accordion title="What happens to numbered sitemaps after switching SEO plugins?">

Existing addresses such as `post-sitemap2.xml` resolve when the requested batch has eligible URLs. Use `sitemap_index.xml` when submitting the plugin's sitemap in Search Console. Each provider paginates the eligible URLs it finds, so compare the complete set when validating a migration.

</Accordion>
<Accordion title="Where does a sitemap modification date come from?">

The posts sitemap uses the UTC modification time recorded in WordPress. Open the XML source and find `lastmod` beneath the page URL. Older imports may lack a UTC modification time. Their URLs can still be listed without a date.

</Accordion>
<Accordion title="Can a post hidden from the blog still appear in XML?">

Yes. A category filter can hide posts from the blog or an archive while leaving their direct URLs public. Open the posts sitemap and check the canonical URL.

- To omit a post from the directory, use [Exclude from XML sitemap](../technical/sitemap-exclusion.md).
- To ask search engines to leave the page out of search results, choose **noindex** on the post.
- To restrict access, use WordPress visibility or access controls. Removing a URL from XML still allows visitors to open it.

</Accordion>
</AccordionGroup>

| Looking for | Where to go |
|---|---|
| Latest-posts homepage, custom post type, taxonomy and author archives | [Archive sitemaps](../technical/archive-sitemaps.md) |
| Featured, inline or product gallery images | [Image sitemap](../technical/image-sitemap.md) |
| Pages containing supported videos | [Video sitemap](../technical/video-sitemap.md) |
| Recently published news stories | [News sitemap](../technical/news-sitemap.md) |
| A browsable directory to put on your site | [HTML sitemap](../technical/html-sitemap.md) |

[Exclude a post from the XML sitemap](../technical/sitemap-exclusion.md).

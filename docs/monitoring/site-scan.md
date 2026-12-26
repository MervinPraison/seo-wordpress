---
title: "Site scan"
description: "Check public pages, sitemap entries and link destinations from WordPress."
---

# Site scan

Open **AISEO → Link repairs → Site scan** with permission to manage AISEO settings.

```diagram
type: flow
label: "Check a missing destination"
steps:
  - title: Collect URLs
    description: Gather published pages, their content links, sitemap entries and tracked backlink destinations.
  - title: Inspect responses
    description: Look for unexpected indexing directives, broken destinations, redirect chains and duplicate titles.
  - title: Review the source
    description: Edit the linking article or approve a permanent replacement when a page has moved.
  - title: Check again
    description: Confirm the public result and run a fresh scan after changing the link structure.
```

## Check your first group of URLs

<Steps>
<Step title="Start a new scan">

Choose **Start a new scan**. This replaces the previous results. The scan needs PHP DOM, a publicly reachable site and working WordPress scheduled tasks.

</Step>
<Step title="Review the queues">

Use **Refresh results** to see progress. Choose **Pause scan** to stop between batches. **Resume scan** continues from the saved position.

</Step>
<Step title="Open an issue">

A result shows the affected URL and its content type or assigned template. Follow **Edit source** to update an article linking to that URL.

</Step>
<Step title="Verify the fix">

Use **Recheck issues** after restoring a page. Start a new scan after changing the set of published URLs, sitemap settings or links.

</Step>
</Steps>

## Decide what to do

| Finding | Check first |
| --- | --- |
| 404 or 410 | Was the page removed on purpose? Update the referring link or restore the page. |
| Redirect chain | Replace the old link with the final relevant URL. |
| Missing from sitemap | Check saved exclusions and refresh the sitemap. |
| Unexpected canonical | Compare the public canonical with the preferred URL in the editor. |
| Duplicate title | Give each page a distinct title that describes its content. |
| Conflicting indexing directives | Compare the page settings, robots tag and HTTP headers. |
| Unavailable | Check server logs, firewall rules and response size. |

<Accordion title="When should I approve a 301 redirect?">

Use a permanent redirect when an equivalent page has moved. Check the replacement content yourself. The suggestion is based on the old URL. Approval checks that the original still returns 404 or 410 and that the replacement is publicly available in WordPress.

</Accordion>

<Accordion title="Why did the scan pause?">

The scan pauses on HTTP 429 or server errors. Wait for the server to recover before resuming. A slow or failed fetch does not establish that a page is gone.

</Accordion>

<Accordion title="What should I check when Site Scan flags conflicting indexing directives?">

1. Open the affected URL and check the `robots` and `googlebot` meta tags in the page source.
2. Check the document response for `X-Robots-Tag`. Look for a general `noindex` or `none` rule, or a rule addressed to `googlebot`. The `max-image-preview:none` directive limits image previews. It can coexist with an indexable page.
3. Match the public response to the indexing choice in the editor and the URL's presence in the XML sitemap. Start a fresh scan after changes or when checking findings saved by an older plugin version.

</Accordion>

<Accordion title="What does this scan cover?">

It checks this site's URLs from published content, saved links, XML sitemaps and [tracked backlinks](backlinks.md). It reads the public HTML response without running JavaScript. Menus, scripts, off-site destinations and links stored only by page builders can require manual checks.

</Accordion>

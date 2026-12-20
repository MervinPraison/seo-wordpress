# Redirect an individual post from the editor

Create a redirect directly on a WordPress post that still exists. Use the [redirect manager](redirects.md) for an old path that no longer resolves to a post.

```diagram
type: flow
label: How an editor redirect changes a post request
numbered: true
steps:
  - title: Existing post
    description: Open the SEO Advanced tab on the post that currently owns the address.
  - title: Response choice
    description: Select a temporary or permanent redirect and a safe same-site replacement, or use 410 for retired content.
  - title: Original URL
    description: Inspect the first response at the old address and verify that its replacement loads when applicable.
  - title: XML sitemap
    description: Check that a permanently moved or deleted URL has left the sitemap. A temporary redirect preserves eligibility.
```

<Steps>
<Step title="Choose the response">

Open the post's SEO **Advanced** tab. Under **Redirect type**, select 301 or 308 for a permanent move, or 302 or 307 for a temporary move.

</Step>
<Step title="Enter the destination">

Enter the replacement in **Redirect target URL**. Use a same-site path such as `/field-guides/` or a full URL on the same site. The editor redirect uses WordPress's safe redirect handling.

</Step>
<Step title="Verify the original URL">

Update the post. Load its original URL while signed out and check the first response status and `Location` header. Verify the replacement loads directly.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What happens in the XML sitemaps?">

| Editor response | Sitemap eligibility |
| --- | --- |
| **301** or **308** permanent move | The original URL leaves the post and media XML sitemaps. The replacement can appear through its own eligible post. |
| **410** deleted | The original URL and its media entries leave the XML sitemaps. |
| **302** or **307** temporary move | The original URL remains eligible. |
| **None** | The regular visibility and canonical rules apply. |

After saving, open the relevant child file from the [XML sitemap index](../features/sitemap.md). Clear any CDN cache still serving the previous response.

</Accordion>
<Accordion title="How do I retire the page or remove its redirect?">

| What you want | Editor setting |
| --- | --- |
| Retire the page with no replacement | Select **410 (Deleted)**. |
| Serve the original page again | Select **None** and update. |

Request the original URL again after saving the change.

</Accordion>
<Accordion title="Where does a 410 post stop appearing?">

| Surface | After saving **410 (Deleted)** |
| --- | --- |
| Original permalink | Returns HTTP 410. |
| Markdown twin | The separate `.md` address becomes unavailable. |
| `llms.txt`, public posts API and schema map | Omit the retired post. |
| IndexNow | A queued change notification for an eligible URL can still be delivered. |

To restore an eligible post, select **None**, save, and reopen its [Markdown twin](../integrations/markdown-twins.md) or [llms.txt entry](../integrations/llms-txt.md).

</Accordion>
</AccordionGroup>

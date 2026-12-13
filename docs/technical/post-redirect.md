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
<Accordion title="How do I retire the page or remove its redirect?">

Select **410 (Deleted)** to serve that status when there is no replacement. Select **None** and update to remove the per-post redirect. Test the original URL again after any change.

</Accordion>
</AccordionGroup>

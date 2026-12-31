# Short taxonomy archive URLs

Turn `/category/guides/fieldwork/` into `/guides/fieldwork/` when the shorter path is available.

Praison AI SEO preserves the term hierarchy and checks WordPress rewrite rules for conflicts.

```diagram
type: flow
label: How a category gets a shorter archive path
numbered: true
steps:
  - title: Requested path
    description: Select a public hierarchical taxonomy with pretty permalinks enabled.
  - title: Collision check
    description: Reserved routes, existing pages and two selected taxonomies can conflict with a shortened path.
  - title: Generated link
    description: WordPress uses the shorter path when available and retains the original base on a conflict.
  - title: Check a page number
    description: A numbered archive page keeps its original address whenever another route already uses the shorter one.
```

<Steps>
<Step title="Check permalinks">

Use WordPress pretty permalinks. Open **AISEO → Settings → Search Appearance → Crawl cleanup**.

</Step>
<Step title="Select the taxonomy">

Under **Remove the URL base for these taxonomies**, select a public hierarchical taxonomy, then save. Each selected taxonomy is evaluated separately.

</Step>
<Step title="Test a parent and child">

Open **Posts → Categories**, choose **View** on the term, and inspect the resulting archive and canonical. Test a child archive too.

</Step>
</Steps>

Use the link WordPress generates when updating menus. Requests to the original archive redirect to the shorter address when WordPress can serve the same term at that address. Check a bookmarked URL and a paginated archive after changing this setting.

<AccordionGroup>
<Accordion title="Why does my archive keep its original base?">

The original base stays in place when any of these conditions apply.

- A page already owns the shorter path.
- The path matches a reserved route.
- Two selected taxonomies request the same path.

</Accordion>

<Accordion title="Will an archive reclaim its short URL after a conflict is removed?">

Yes. When you permanently delete a page that occupied the short path, WordPress rebuilds the rules on demand. If the path is free, the term link switches back to the shorter URL and the original archive redirects there.

An automatic removal rule for the old page yields to the archive or feed. If you set up a redirect for the short URL yourself, review it in **AISEO → Technical SEO → Redirects Manager**.

<Steps>
<Step title="Open the archive">

In **Posts → Categories**, choose **View** for the affected term. Confirm the short URL displays the correct archive.

</Step>
<Step title="Check the URLs people already use">

Open the original archive URL and any shared feed URLs. Each redirects only when its matching short route is available.

</Step>
</Steps>

</Accordion>

<Accordion title="Why does one numbered archive page keep the original URL?">

If a plugin or custom route already handles `/guides/page/2/`, that address continues to serve the existing page. The archive uses `/category/guides/page/2/` for page two and can still use shorter URLs for other page numbers.

<Steps>
<Step title="Follow the archive pagination">

Open the category archive and choose the affected page number. The link should display more posts from that category.

</Step>
<Step title="Check the original and shorter addresses">

The archive page should declare its working URL as canonical. Open the shorter address separately to verify it still serves the existing route.

</Step>
</Steps>

</Accordion>

<Accordion title="What happens to an existing archive feed?">

The original feed URL redirects when the corresponding short feed route is available. Check both a standard `/feed/` URL and any named feed format you share. Keep using the original URL for an endpoint whose short path belongs to another page or route.

</Accordion>
</AccordionGroup>

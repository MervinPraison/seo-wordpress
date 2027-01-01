# Content Health Audit

Open **AISEO → Dashboard → Content Health Audit** to find published content that needs a clearer search title or description.

```diagram
type: graph
direction: LR
label: Find a Content Health Audit issue and verify the published fix
nodes:
  - {id: audit, title: Review the audit, description: "Start with the recently updated published pages in the audit sample."}
  - {id: matching, title: Compare matching descriptions, description: "Open a matching group and check what each page helps readers do."}
  - {id: missing, title: Fill a blank description, description: "Describe what readers will find on the page."}
  - {id: titles, title: Compare matching titles, description: "Give pages with different purposes distinct search titles."}
  - {id: verify, title: Verify the published page, description: "Check the page source after saving and allow the audit cache to refresh."}
edges:
  - {from: audit, to: matching}
  - {from: audit, to: missing}
  - {from: audit, to: titles}
  - {from: matching, to: verify}
  - {from: missing, to: verify}
  - {from: titles, to: verify}
```

## Act on a finding

<Tabs>
<Tab title="Duplicate descriptions">

<Steps>
<Step title="Expand a matching group">

Under **Duplicate descriptions**, expand a group to see the pages that share its text. Compare the purpose of each page.

</Step>
<Step title="Edit pages you can update">

Follow an edit link to open the page's SEO controls. Write a [meta description](../features/meta-description.md) that reflects what makes that page useful, then update the page.

</Step>
<Step title="Check the published result">

Open each changed page and check the description in its source. Return to the dashboard after the audit cache refreshes.

</Step>
</Steps>

</Tab>
<Tab title="Missing descriptions">

1. Choose a post from **Posts without descriptions** in the audit.
2. Write a [meta description](../features/meta-description.md) that describes the content.
3. Check the preview and update the post.

An item appears here when the description stays blank after AISEO checks the saved value, the description template, and the excerpt or content fallback.

</Tab>
<Tab title="Duplicate titles">

1. Compare the articles listed in **Duplicate titles to resolve**.
2. Give articles with different purposes distinct SEO titles.
3. Update and inspect each affected page.

The audit uses the saved SEO title, then the configured title template, then the WordPress title with the site name.

</Tab>
</Tabs>

## Understand the audit scope

<Accordion title="Which pages count toward duplicate descriptions?">

- **Sample.** The audit checks up to 200 recently updated, published items and skips password-protected content.
- **Matching.** AISEO compares nonempty descriptions across distinct local URLs that are eligible for indexing under the site's settings. A saved description, template, excerpt, or content can supply the text.
- **Eligibility.** The duplicate check skips the blog posts archive, noindex pages, pages with a canonical pointing elsewhere, and permanently redirected or removed URLs. The check uses WordPress metadata. Frontend-only filters can change what appears in a page's source.

</Accordion>

<Accordion title="Why hasn’t the audit count changed?">

Results can stay cached for up to five minutes. Confirm the edit on the published page, then reload the dashboard after the cache has had time to refresh.

</Accordion>

<CardGroup cols={2}>
<Card title="Edit metadata in bulk" href="../editor/bulk-editor.md">
Work through a backlog from one screen.
</Card>
<Card title="Find posts that need links" href="../content/orphan-posts.md">
See which published posts the content scan flagged for missing incoming links.
</Card>
</CardGroup>

# Content Health Audit

Go to **AISEO → Dashboard → Content Health Audit** and choose an article to improve.

```diagram
type: graph
direction: LR
label: An audit finding leads to a targeted edit and a public check.
nodes:
  - {id: audits, title: Review the audit, description: "Check recently modified, eligible published content."}
  - {id: desc, title: Missing description, description: "Write a custom description that states what the article helps readers do."}
  - {id: titles, title: Duplicate title, description: "Compare the articles and distinguish their titles if they answer different questions."}
  - {id: verify, title: Verify the page, description: "Confirm the title or description in the public source and allow the audit cache to refresh."}
edges:
  - {from: audits, to: desc}
  - {from: audits, to: titles}
  - {from: desc, to: verify}
  - {from: titles, to: verify}
```

## Act on a finding

<Tabs>
<Tab title="Missing descriptions">

1. Select an article in **Quick wins — add meta descriptions**.
2. Write a custom [meta description](../features/meta-description.md).
3. Check the preview and update the post.

The audit flags a missing saved description even when a template supplies a fallback.

</Tab>
<Tab title="Duplicate titles">

1. Compare the articles listed in **Duplicate titles to resolve**.
2. Give articles with different purposes distinct SEO titles.
3. Update and inspect each affected page.

The audit compares the custom SEO title when saved and uses the WordPress title as a fallback.

</Tab>
</Tabs>

<Accordion title="Why hasn’t the audit count changed?">

- **Coverage.** The audit checks up to 200 recently updated, published items in the selected post types, skipping password-protected items.
- **Timing.** Results can be cached for five minutes. Check the published edit before refreshing the count.

</Accordion>

<CardGroup cols={2}>
<Card title="Edit metadata in bulk" href="../editor/bulk-editor.md">
Work through a backlog from one screen.
</Card>
<Card title="Find posts that need links" href="../content/orphan-posts.md">
See which published posts the content scan flagged for missing incoming links.
</Card>
</CardGroup>

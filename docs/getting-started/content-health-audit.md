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

In **Quick wins — add meta descriptions**, select an article. A flag means the post has no saved custom description. A template may already supply a fallback. Write a [meta description](../features/meta-description.md), check the preview, then update the post.

</Tab>
<Tab title="Duplicate titles">

In **Duplicate titles to resolve**, compare the articles. The audit compares a custom SEO title where present and uses the WordPress title otherwise. Give articles with different purposes distinct titles, then inspect each affected page.

</Tab>
</Tabs>

<Accordion title="Why hasn’t the audit count changed?">

The audit checks up to 200 recently modified, published, non-password-protected items in the selected post types. Results can be cached for five minutes. Confirm that the edit appears in the public page before rechecking the count.

</Accordion>

For a large backlog, open the [bulk editor](../editor/bulk-editor.md). To improve internal linking, use the [orphan post guide](../content/orphan-posts.md).

# Backlink monitoring

Track a link you already know about, such as a partner's article linking to your guide. Each record stores the referring page as its **Source URL** and the linked destination as its **Target URL**.

```diagram
type: graph
label: Interpret a check
direction: LR
nodes:
  - title: Last checked
    description: Read Status alongside Last Checked to see what the most recent fetch actually found.
    id: n0
  - title: Active
    description: The fetched HTML contains a link to the target. Open the referring page to inspect the link's context.
    id: n1
  - title: Lost
    description: The source responded but the expected link was absent. Check for links added by scripts.
    id: n2
  - title: Broken
    description: The source returned HTTP 404 or 410. Reopen the source itself before changing the destination.
    id: n3
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
  - from: n0
    to: n3
```

## Track a referring page

<Steps>
<Step title="Open Backlinks">

Open **AISEO → Monitoring → Backlinks** with permission to manage AISEO settings.

</Step>

<Step title="Enter both URLs">

Add the two public addresses. Use the exact target spelling that appears in the referring page, including any trailing slash.

</Step>

<Step title="Refresh the status">

Choose **Check** beside the record. Use **Check All** to refresh the listed links, then inspect **Status** and **Last Checked**.

</Step>
</Steps>

| Status | What the check observed |
| --- | --- |
| Unverified | The link was added and awaits a check. |
| Active | The fetched HTML contains an anchor pointing to the target. |
| Lost | The source responded, but the expected link was absent. Open the page to check whether the link changed. |
| Broken | The referring page returned HTTP 404 or 410. |
| Unavailable | The source could not be checked reliably. Retry after server issues clear. |

<Accordion title="Why does a visible link show as lost?">

View the referring page’s source and compare the target with the exact URL you entered. Check for a different query string or a link inserted by JavaScript.

</Accordion>

## Import several links

Open **AISEO → Link repairs → Tracked backlinks**. Paste up to 100 CSV rows without a header. Put the external page first and your destination second.

```csv
https://partner.example/article,https://your-site.example/guide/
```

Choose **Import rows**, then **Verify source** to contact a referring site. Run a new [site scan](site-scan.md) to check the destinations on your own site.

**Export Disavow** creates a local text file. Review it before deciding whether to submit it to a search engine.

- [Compare two pages](/docs/monitoring/competitor-analysis) by their headings, links, and content.
- [Assess a backlink](backlink-quality.md) using its saved details.
- [Export selected source domains](disavow-export.md) for disavow review.

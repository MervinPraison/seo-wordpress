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
    description: The fetched response contains the exact target URL text. Open the referring page to inspect the link's context.
    id: n1
  - title: Lost
    description: The page responded but the expected target text was absent. Compare trailing slashes and relative or scripted links.
    id: n2
  - title: Broken
    description: The source returned HTTP 400 or higher. Reopen the source itself before changing the destination.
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
| Active | The fetched source response contained the target URL text. |
| Lost | The source responded, but the exact target text was absent. Open the page to check whether the link changed. |
| Broken | The source returned an HTTP error status of 400 or higher. |

<Accordion title="Why does a visible link show as lost?">

View the referring page’s source and look for the target URL exactly as you entered it. A relative path, a different trailing slash, or a link inserted by JavaScript can explain why an otherwise visible link was marked lost.

</Accordion>

**Export Disavow** creates a text file for review. Exporting it does not submit it to a search engine.

For a comparison of two pages' headings, links, and content, use [competitor analysis](/docs/monitoring/competitor-analysis).

For a closer review, use the [AI backlink assessment](backlink-quality.md) or [export selected source domains](disavow-export.md).

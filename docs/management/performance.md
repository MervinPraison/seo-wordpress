# Caches and AI request limits

Use the plugin's cache controls after correcting data that still appears stale in the dashboard or public discovery files. Use the rate control to bound requests through the plugin's direct AI API path.

```diagram
type: graph
label: Choose a control
direction: LR
nodes:
  - title: Identify the symptom
    description: Check whether a generation job is limited or the problem is a saved response that looks stale.
    id: n0
  - title: AI requests
    description: Rate Limit accepts 1–60 direct AI requests per minute. A connector or external provider may impose independent limits.
    id: n1
  - title: Plugin cache
    description: Clear All Caches rebuilds selected plugin summaries. Fetch the affected resource again and check any external cache separately.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Adjust the performance settings

<Steps>
<Step title="Locate performance settings">

Select **Advanced** mode, then open **AISEO → Settings → General & AI → Performance**.

</Step>

<Step title="Set the AI request limit">

Set **Rate Limit (requests/minute)** to a value from 1–60 before a batch generation job, then save. Your provider or WordPress connector can apply its own limits.

</Step>

<Step title="Refresh cached summaries">

To rebuild plugin summaries, select **Clear All Caches**. Reload the affected screen or request the affected resource again.

</Step>
</Steps>

| Cached data | After clearing |
| --- | --- |
| Selected dashboard, image, redirect, sitemap, llms.txt, schema, and internal-link entries | Reload the affected screen or public resource. A host or CDN may still serve its own copy. |
| Search Console data | Re-fetch the report from **Monitoring**. |

<Accordion title="Does Cache TTL change every feature’s expiration?">

**Cache TTL (seconds)** saves a preference. Individual features also have their own lifetimes. For example, a successful [Search Console summary](/docs/monitoring/search-console) is cached for six hours.

</Accordion>

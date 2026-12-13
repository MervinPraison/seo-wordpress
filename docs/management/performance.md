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

Review **Rate Limit (requests/minute)** before a batch generation job. The setting accepts 1–60 requests per minute. Save the setting. A provider or WordPress connector can also apply its own limits.

</Step>

<Step title="Refresh cached summaries">

To rebuild plugin summaries, select **Clear All Caches**. Reload the affected screen or request the affected resource again.

</Step>
</Steps>

The plugin clears selected stored dashboard, image, redirect, sitemap, llms.txt, schema, internal-link, and Search Console cache entries. Re-fetch Search Console data from **Monitoring** after clearing. A host or CDN may still serve its own copy of a page.

<Accordion title="Does Cache TTL change every feature’s expiration?">

The **Cache TTL (seconds)** field saves a preference. Individual features also have their own lifetimes, including the six-hour successful [Search Console summary](/docs/monitoring/search-console). Changing that field alone does not set every feature's expiration.

</Accordion>

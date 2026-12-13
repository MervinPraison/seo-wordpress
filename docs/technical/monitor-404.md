# Find and resolve 404 errors

The 404 monitor records requests that reach WordPress and end with a missing page. Use it to prioritize addresses visitors still request after a move.

```diagram
type: graph
direction: LR
label: "Use a missing page report to decide whether to restore content, redirect, or return Gone."
nodes:
  - {id: missing, title: Repeated 404, note: Inspect the old URL, description: Review the requested path and identify whether the missing content moved or was removed.}
  - {id: existing, title: Page still belongs here, description: Restore the missing content or correct the link pointing to it.}
  - {id: moved, title: Page moved, description: Add a 301 to the published replacement and check the response.}
  - {id: gone, title: Page retired, description: Consider a 410 when the resource is permanently gone.}
edges:
  - {from: missing, to: existing, label: Existing resource}
  - {from: missing, to: moved, label: Replacement}
  - {from: missing, to: gone, label: Removed}
```

<Steps>
<Step title="Enable logging">

Check **AISEO → Settings → General & AI → Log 404 errors for monitoring and redirect suggestions**.

</Step>
<Step title="Find the missing path">

Open **AISEO → Monitoring → 404 Monitor**. Filter by part of the path and look at the repeated requests.

</Step>
<Step title="Test a replacement">

For a page with a relevant replacement, enter the replacement's path in **Redirect to** and choose **Add 301**. Retest the original URL signed out.

</Step>
</Steps>





<AccordionGroup>
<Accordion title="Why is a missing URL absent from the monitor?">

For a genuinely removed article with no suitable destination, consider a [410 rule](redirects.md). A request already answered by your CDN or web server never reaches this monitor. Common probes and static-file misses are filtered, so test the feature on staging with an unused article-style path such as `/unpublished-field-guide/`.

</Accordion>
</AccordionGroup>

The monitor includes **Clear 404 Log**. Capture any observations you need before clearing its history.

[Find possible redirect destinations](redirect-suggestions.md).

# Search positions and keyword rank history

Use [Google Search Console](/docs/monitoring/search-console) for measured search performance in 5.2.0. Its average position reflects impressions across the selected property and report window.

```diagram
type: graph
label: Understand position data
direction: LR
nodes:
  - title: Choose a data source
    description: Decide whether you want a measured property-wide average or previously stored records for one keyword.
    id: n0
  - title: Search Console
    description: Use the connected property's average position across impressions in the report window for measured search performance.
    id: n1
  - title: Local history
    description: The rank commands read stored keyword records. In 5.2.0 the live lookup returns unavailable and cannot fill a new position.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Read existing history

**Data availability.** The built-in live lookup in 5.2.0 returns an unavailable result. The tracking command cannot populate today’s position.

The separate WP-CLI rank commands can inspect stored records where they exist. From the WordPress installation, run:

```sh
wp aiseo rank list
wp aiseo rank history "summer wildflowers"
```

<Accordion title="Why is my rank history empty?">

An empty result means the installation has no matching stored records.

Search Console reports aggregate performance separately. Connecting it does not populate the rank-history table, and a search on one device can show a different position.

</Accordion>

For changes you can make on the page itself, compare [on-page SEO](/docs/monitoring/competitor-analysis) or inspect a [per-post report](/docs/integrations/post-report).

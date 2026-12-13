# Search positions and keyword rank history

For measured search performance in 5.2.0, connect [Google Search Console](/docs/monitoring/search-console). Its average position reflects the selected property's impressions across the report window. This number can change even when a single search on your own device looks the same.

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

The separate WP-CLI rank commands can inspect stored records where they exist. From the WordPress installation, run:

```sh
wp aiseo rank list
wp aiseo rank history "summer wildflowers"
```

<Accordion title="Why is my rank history empty?">

An empty list means this installation has no matching stored records. The built-in live position lookup in 5.2.0 returns an unavailable result, so running a tracking command cannot populate today's position. Connecting Search Console provides its own aggregate reports and does not populate the rank-history table.

</Accordion>

For changes you can make on the page itself, compare [on-page SEO](/docs/monitoring/competitor-analysis) or inspect a [per-post report](/docs/integrations/post-report).

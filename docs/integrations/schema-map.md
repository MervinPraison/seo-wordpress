# Site-wide schema map

Publish JSON-LD at `/aiseo-schema.json` for consumers that need one document describing your site and recent public content.

```diagram
type: flow
label: Build the schema graph
steps:
  - title: Select public content
    description: The builder considers up to 50 recently modified published items from public post types and checks their eligibility.
  - title: Merge identities
    description: Nodes sharing an @id are merged. Inspect references from articles to check that they resolve to the expected publisher.
  - title: Read the graph
    description: Open /aiseo-schema.json and inspect @graph. Use the refresh option when signed in with settings access if data is stale.
```

## Publish the map

**Before enabling the map**, check that your site is indexable. The map is off by default.

<Steps>
<Step title="Enable schema output">

In **AISEO → Settings → General & AI → Features**, enable **Schema Markup (JSON-LD)**.

</Step>

<Step title="Publish the site map">

Enable **Publish a site-wide schema map at /aiseo-schema.json for AI systems** and save.

</Step>

<Step title="Inspect entity identifiers">

Open `/aiseo-schema.json` on the site. Look for `@context`, the `@graph` array, and the publisher with its expected identity. The [per-page schema guide](../editor/schema.md) covers markup on an individual article.

</Step>
</Steps>

| What to inspect | What the map contains |
| --- | --- |
| Content selection | Up to 50 recently modified published items from public post types, subject to public-content checks. Coverage can differ from the [XML sitemap](../features/sitemap.md). |
| Shared identifiers | Nodes with the same `@id` merge. Several article publishers can resolve to one organization. |
| Discovery | WordPress’s virtual robots.txt can advertise the URL. The JSON endpoint sends `X-Robots-Tag: noindex`. |

<Accordion title="How do I refresh a cached map?">

The map may be cached for an hour. To rebuild it, sign in as a settings manager and open `/aiseo-schema.json?refresh=1`.

When enabled, the map is also available through the [REST API](rest-api.md) at `GET /wp-json/aiseo/v1/schema-aggregation`.

</Accordion>

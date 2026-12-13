# Site-wide schema map

The optional schema map publishes JSON-LD at `/aiseo-schema.json`. Use it when a consumer needs one document describing the site and its recent public content. For example, a catalog tool can resolve several article publishers to the same organization node by its `@id`.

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

<Steps>
<Step title="Enable schema output">

In **AISEO → Settings → General & AI → Features**, enable **Schema Markup (JSON-LD)**.

</Step>

<Step title="Publish the site map">

Enable **Publish a site-wide schema map at /aiseo-schema.json for AI systems** and save. This map is off by default and requires an indexable site.

</Step>

<Step title="Inspect entity identifiers">

Open `/aiseo-schema.json` on the site. Look for `@context`, the `@graph` array, and the publisher with its expected identity. The [per-page schema guide](../editor/schema.md) covers markup on an individual article.

</Step>
</Steps>

The builder considers up to 50 recently modified, published items from public post types, applies public-content checks, and merges nodes that share an identifier. This bounded map can contain fewer items than the [XML sitemap](../features/sitemap.md). The JSON endpoint sends an `X-Robots-Tag: noindex` header. WordPress's virtual robots.txt can advertise its URL.

<Accordion title="How do I refresh a cached map?">

The [REST API](rest-api.md) also serves `GET /wp-json/aiseo/v1/schema-aggregation` when the feature is enabled. The map can be cached for an hour. When signed in as a settings manager, open `/aiseo-schema.json?refresh=1` to rebuild it.

</Accordion>

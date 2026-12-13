# Site-wide schema map

The optional schema map publishes JSON-LD at `/aiseo-schema.json`. Use it when a consumer needs one document describing the site and its recent public content. For example, a catalog tool can resolve several article publishers to the same organization node by its `@id`.

## Publish the map

1. In **AISEO → Settings → General & AI → Features**, enable **Schema Markup (JSON-LD)**.
2. Enable **Publish a site-wide schema map at /aiseo-schema.json for AI systems** and save. This map is off by default and requires an indexable site.
3. Open `/aiseo-schema.json` on the site. Look for `@context`, the `@graph` array, and the publisher with its expected identity. The [per-page schema guide](../editor/schema.md) covers markup on an individual article.

The builder considers up to 50 recently modified, published items from public post types, applies public-content checks, and merges nodes that share an identifier. This bounded map can contain fewer items than the [XML sitemap](../features/sitemap.md). The JSON endpoint sends an `X-Robots-Tag: noindex` header. WordPress's virtual robots.txt can advertise its URL.

The [REST API](rest-api.md) also serves `GET /wp-json/aiseo/v1/schema-aggregation` when the feature is enabled. The map can be cached for an hour. When signed in as a settings manager, open `/aiseo-schema.json?refresh=1` to rebuild it.

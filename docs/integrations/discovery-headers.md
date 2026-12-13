# Discover resources through HTTP Link headers

The plugin can advertise related resources in a public page's HTTP response. This lets a client discover an available representation without guessing its address.

```diagram
type: graph
label: Discovery links
direction: LR
nodes:
  - title: Inspect a response
    description: Look at the Link response header for a signed-out request to an eligible public article.
    id: n0
  - title: Alternate format
    description: An alternate link can identify a Markdown twin for this article. Follow the link and confirm the article title.
    id: n1
  - title: Site resources
    description: A describedby link can point to the short index, MCP card, or schema map when the relevant resource is available.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Inspect the response headers

| Enabled resource | Link relationship |
| --- | --- |
| Short llms.txt index | `describedby`, Markdown |
| Eligible current post's Markdown twin | `alternate`, Markdown |
| MCP card with a configured endpoint | `describedby`, JSON |
| Aggregated schema with schema output and aggregation enabled | `describedby`, JSON-LD |

1. In **Advanced** mode, open **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**.
2. Check **HTTP Link: discovery headers** (on by default) and enable the resources you want to advertise.
3. Request the headers for a public post. Substitute its URL in the command below.

```sh
curl -sS -D - -o /dev/null https://example.com/guides/flowers/
```

Read the `Link` header and follow a listed address.

<Accordion title="Why is a resource missing from the header?">

- **Page eligibility.** Try a signed-out visit to a public post. Previews, errors, and transactional pages are skipped.
- **Resource availability.** Open the resource URL directly.
- **Header size.** The combined discovery entries are limited to 1 KiB.

</Accordion>

For article-level discovery, see [Markdown twins](/docs/integrations/markdown-twins). For an assistant endpoint, see the [MCP server card](/docs/integrations/mcp-server-card).

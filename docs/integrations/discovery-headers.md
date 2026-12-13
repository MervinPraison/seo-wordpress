# Discover resources through HTTP Link headers

The plugin can advertise related resources in a public page's HTTP response. This lets a client discover an available representation without guessing its address.

| Enabled resource | Link relationship |
| --- | --- |
| Short llms.txt index | `describedby`, Markdown |
| Eligible current post's Markdown twin | `alternate`, Markdown |
| MCP card with a configured endpoint | `describedby`, JSON |
| Aggregated schema with schema output and aggregation enabled | `describedby`, JSON-LD |

**HTTP Link: discovery headers** is on by default. Find it in **Advanced** mode under **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**. Enable the resources you want to advertise, then inspect a public post's response:

```sh
curl -sS -D - -o /dev/null https://example.com/guides/flowers/
```

Read the `Link` header and follow a listed address. The plugin limits the combined discovery entries to 1 KiB and skips previews, errors, and transactional pages. If a resource is absent, verify that it serves directly and test a signed-out visit to an eligible post. [Markdown twins](/docs/integrations/markdown-twins) · [MCP server card](/docs/integrations/mcp-server-card)

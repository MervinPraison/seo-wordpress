# Public API and MCP tools

Give readers a keyless way to find recent articles. Test the same two operations in a browser, a script or an MCP client.

```diagram
type: flow
label: From a public request to a source
steps:
  - title: Choose a tool
    description: Open the API guide or connect a client over Streamable HTTP.
  - title: Check visibility
    description: WordPress filters the newest posts using the site's public content rules.
  - title: Read the source
    description: Follow a canonical link to read the article and verify its content.
```

## Set up a public site

<Steps>
<Step title="Review the audience">

Only enable this on a public site. Anonymous callers can read site resource links and recent post titles and URLs. The tools run independently of WordPress REST authentication. They cannot edit content, run AI generation or read private SEO settings.

</Step>
<Step title="Enable the service">

As an administrator, use **Advanced** mode in **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**. Turn on **Public read-only API and MCP tools** and save.

</Step>
<Step title="Verify discovery">

Visit `/api/praison-seo/` while signed out. Open the specification and try the recent posts link. Check that an existing page or proxy does not already own one of these paths.

</Step>
</Steps>

## Try a request

<Tabs>
<Tab title="Browser">

Open `/api/praison-seo/v1/` for site links. Open `/api/praison-seo/v1/posts?limit=3` for up to three recent articles.

</Tab>
<Tab title="Terminal">

Replace the example domain with your site. The first command retrieves the OpenAPI contract. The second reads two posts.

```sh
curl -fsS https://example.com/openapi.json
curl -fsS 'https://example.com/api/praison-seo/v1/posts?limit=2'
```

</Tab>
<Tab title="MCP client">

Add `https://example.com/.well-known/mcp` as a Streamable HTTP server with no credentials. List tools, run `getSiteResources`, then call `listRecentPosts` with `{"limit": 2}`. You can also enable the [MCP server card](/docs/integrations/mcp-server-card).

</Tab>
</Tabs>

## Help assistants find the API

The public API includes a [read-only Agent Skills guide](/docs/integrations/agent-skills). Open its index while signed out to check what an assistant can discover.

## Requests and compatibility

<Accordion title="Should I enable the /api shortcut?">

Leave **Use unclaimed /api paths** off if another service uses that path. On a site with no existing API root, the switch sends visitors from `/api` to the guide. Missing API links return a structured JSON 404. The public API must also be enabled.

</Accordion>

<Accordion title="What happens if several clients share a network?">

The public JSON endpoints and MCP calls share a 60-request budget per minute. A network proxy, IPv6 prefix or shared counter can group multiple clients. Short-lived counters use a rotating bucket and store no raw IP address. When you receive HTTP 429, wait the seconds in `Retry-After`.

</Accordion>

<Accordion title="How are breaking changes handled?">

Clients should use the versioned `/v1/` paths and tolerate new fields. Breaking changes use a new major path. Check the on-site guide for retirement notices and migration instructions.

</Accordion>

## Check the response

| Result | What to check |
| --- | --- |
| Fewer posts than requested | The service checks the newest 30 candidates and skips ineligible posts, including [posts marked 410](../technical/post-redirect.md). |
| HTTP 400 | Choose a whole number from 1 to 10. The default is 5. |
| HTTP 404 | Check the route, site visibility and switch. A JSON error includes a correction hint. |
| HTTP 405 at the MCP URL | Use a Streamable HTTP client. This server accepts JSON-RPC POST requests and offers no persistent event stream. |

<Accordion title="How do I disable the public API?">

Switch off **Public read-only API and MCP tools**, save, then clear any proxy cache. Verify that the specification and tools are gone. A separately configured WordPress MCP Adapter keeps its own authentication and endpoint.

</Accordion>

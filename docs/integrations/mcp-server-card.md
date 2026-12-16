# MCP server discovery card

A public JSON card tells compatible clients where to find your MCP endpoint.

```diagram
type: flow
label: Discover an MCP endpoint
steps:
  - title: Resolve the endpoint
    description: Use a detected WordPress MCP Adapter endpoint or provide the HTTPS URL of the service you operate.
  - title: Read the card
    description: Check the endpoint address advertised by /.well-known/mcp/server-card.json on your public site.
  - title: Connect the client
    description: Use the advertised authentication method to list the tools available at that server.
```

## Publish and verify the card

**Before you start**, configure a working HTTPS endpoint on a public site, such as the [official WordPress MCP Adapter](/docs/integrations/abilities). The card is off by default.

<Steps>
<Step title="Find the discovery panel">

In **Advanced** mode, open **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**.

</Step>

<Step title="Set the endpoint">

As a site administrator, turn on **MCP Server Card**. The URL is public. Never include credentials in the path. Only the WordPress `rest_route` query is supported. A custom HTTPS URL takes priority, followed by the WordPress adapter. When neither is configured, the card can advertise the enabled [public API and MCP tools](/docs/integrations/public-api).

</Step>

<Step title="Read the public JSON">

Save and open `/.well-known/mcp/server-card.json` under the site's home URL. Check that the JSON advertises the expected server address.

</Step>
</Steps>

Check that the JSON response supplies a JSON content type and a noindex header.

<Accordion title="What does publishing the card expose?">

The public card identifies the server endpoint. The built-in public tools require no key. The WordPress adapter requires authentication for account-specific abilities.

</Accordion>

With [discovery headers](/docs/integrations/discovery-headers) on, ordinary eligible page responses can point clients to the card.

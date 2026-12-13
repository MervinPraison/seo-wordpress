# MCP server discovery card

A public JSON card tells compatible clients where to find your MCP endpoint. First configure an actual service, such as the [official WordPress MCP Adapter](/docs/integrations/abilities). The card describes that service.

```diagram
type: flow
label: Discover an MCP endpoint
steps:
  - title: Resolve the endpoint
    description: Use a detected WordPress MCP Adapter endpoint or provide the HTTPS URL of the service you operate.
  - title: Read the card
    description: Check the endpoint address advertised by /.well-known/mcp/server-card.json on your public site.
  - title: Connect the client
    description: Authenticate at the advertised service to list and invoke the abilities available to your account.
```

## Publish and verify the card

<Steps>
<Step title="Find the discovery panel">

In **Advanced** mode, open **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**.

</Step>

<Step title="Set the endpoint">

Turn on **MCP Server Card**. Leave the custom endpoint empty to use the auto-detected adapter, or enter the HTTPS URL of your own endpoint.

</Step>

<Step title="Read the public JSON">

Save and open `/.well-known/mcp/server-card.json` under the site's home URL. Check that the JSON advertises the expected server address.

</Step>
</Steps>

The card is off by default and requires both a public site and a resolved endpoint. A request for the JSON should return a JSON content type and a noindex header.

<Accordion title="What does publishing the card expose?">

The public card identifies the server endpoint. A client authenticates at that endpoint to discover and invoke the tools available to its WordPress account.

</Accordion>

With [discovery headers](/docs/integrations/discovery-headers) on, ordinary eligible page responses can point clients to the card.

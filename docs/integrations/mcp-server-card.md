# MCP server discovery card

A public JSON card tells compatible clients where to find your MCP endpoint. First configure an actual service, such as the [official WordPress MCP Adapter](/docs/integrations/abilities). The card describes that service.

1. In **Advanced** mode, open **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**.
2. Turn on **MCP Server Card**. Leave the custom endpoint empty to use the auto-detected adapter, or enter the HTTPS URL of your own endpoint.
3. Save and open `/.well-known/mcp/server-card.json` under the site's home URL. Check that the JSON advertises the expected server address.

The card is off by default and requires both a public site and a resolved endpoint. A request for the JSON should return a JSON content type and a noindex header. Authenticating and invoking tools is a separate step performed at the advertised endpoint. With [discovery headers](/docs/integrations/discovery-headers) on, ordinary eligible page responses can point clients to the card.

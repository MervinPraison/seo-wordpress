# Set up agent discovery and caches

Choose what assistants can read, then check the public responses through the same hostname visitors use.

```diagram
type: flow
label: Set up public agent discovery
numbered: true
steps:
  - title: Choose content
    description: Enable the public resources you want and select the types that belong in llms.txt.
  - title: Check anonymously
    description: Compare a public article, a password-protected page and a members-only page while signed out.
  - title: Test through the cache
    description: Fetch Markdown and HTML through the public hostname to confirm that each request receives its intended format.
```

## Pick the formats you need

<Tabs>
<Tab title="Site index">

In **AISEO → Settings → General & AI → Features**, enable [llms.txt](/docs/integrations/llms-txt) and choose content types. Before you save a selection, the index inherits your configured sitemap post types, if any. Enable [llms-full.txt](/docs/integrations/llms-full) when you want to publish longer excerpts.

</Tab>
<Tab title="Markdown by page">

Enable [Markdown twins](/docs/integrations/markdown-twins) for dedicated Markdown URLs. The separate URL works with regular HTML caches. On sites with plain permalinks, check the full URL including its Markdown query parameter.

</Tab>
<Tab title="Agent tools">

Enable the [Public API](/docs/integrations/public-api) only when you want anonymous SEO queries against your site. Then check its [Server Card](/docs/integrations/mcp-server-card) and [Agent Skills](/docs/integrations/agent-skills). WordPress-authenticated [abilities](/docs/integrations/abilities) use the signed-in user's capabilities.

In **AISEO → AI visibility & results → URL access**, run an anonymous check for a published page. The results include HTTP status and the expected JSON shape for the MCP Server Card and Agent Skills index.

</Tab>
</Tabs>

## Verify the cache and server

<Steps>
<Step title="Check path ownership">

Request `/llms.txt`, `/robots.txt` and any enabled `/.well-known/` resources from the public hostname. Compare the response with AISEO's enabled features. A physical file or an Nginx dotfile rule can handle the request before WordPress sees it. Check the site's document root and allow only the specific well-known routes you enabled.

</Step>
<Step title="Keep the representations separate">

With [same-URL negotiation](/docs/integrations/markdown-negotiation), fetch a public post with `Accept: text/html` and `Accept: text/markdown`. Check `Content-Type`, `Vary` and the cache status header on repeated requests in both orders. The Markdown response should carry private, no-store caching instructions.

</Step>
<Step title="Set bypass rules where needed">

In Cloudflare, use a cache bypass rule for requests accepting Markdown and for enabled machine-readable endpoints. Apply equivalent exclusions in your WordPress page cache or host cache. For LiteSpeed Cache, WP Rocket and W3 Total Cache, confirm the URI or query-string exclusions with your installed version. In Nginx FastCGI cache, have your host apply both lookup bypass and no-store conditions. Purge old variants after changing the rules.

</Step>
</Steps>

<Accordion title="What happens when a membership plugin is active?">

Praison AI SEO checks supported membership rules before exposing a post. For detected membership systems without a verified integration, it omits post content from public discovery outputs. A developer can implement `aiseo_agent_membership_allows_public_post` for that site using its anonymous access rules. Password, status, noindex and other restrictions still apply. Verify representative content while signed out before enabling these endpoints.

</Accordion>

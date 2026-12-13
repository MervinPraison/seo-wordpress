# WordPress abilities and MCP tools

On WordPress 6.9 or later, the plugin registers eight SEO abilities when the WordPress Abilities API is available. The official WordPress MCP Adapter can expose them to an authenticated client.

```diagram
type: flow
label: Connect an SEO assistant
steps:
  - title: Configure WordPress
    description: WordPress 6.9 or later supplies the Abilities API. Review the eight registered tools in the AI assistants panel.
  - title: Connect the adapter
    description: The adapter exposes the registered abilities at the endpoint shown in settings. Use an authenticated client.
  - title: Try a read
    description: Compare the returned site SEO flags with the dashboard before requesting any changes.
```

| Task | Ability |
| --- | --- |
| Read site configuration | `aiseo/get-site-seo` |
| List posts or read one post's SEO fields | `aiseo/list-posts-seo`, `aiseo/get-post-seo` |
| Draft or update SEO fields | `aiseo/generate-post-seo`, `aiseo/update-post-seo` |
| Discover sitemap and AI index resources | `aiseo/sitemap`, `aiseo/llms-txt` |
| Notify IndexNow | `aiseo/ping-indexnow` |

## Connect an assistant

<Steps>
<Step title="Check the registered abilities">

Check **AISEO → Settings → General & AI → Features → AI assistants (MCP)**. The panel reports whether the Abilities API is available and displays the ability list URL.

</Step>

<Step title="Connect your client">

To use MCP, activate the official adapter and configure your client's authenticated connection to the endpoint printed in the panel. The default path is `/wp-json/mcp/mcp-adapter-default-server`.

</Step>

<Step title="Verify a read">

Ask the client to read the site SEO status and compare its sitemap and llms.txt flags with the dashboard. Use an account with permission to edit the target post before trying an update.

</Step>
</Steps>

<Accordion title="Does generating a draft update the post?">

Generation returns candidate text and requires a working [AI provider](/docs/integrations/ai-providers). Updating a post is a separate ability. The client's authenticated WordPress user determines what it may read or change. For automatic endpoint discovery, publish a [server card](/docs/integrations/mcp-server-card).

</Accordion>

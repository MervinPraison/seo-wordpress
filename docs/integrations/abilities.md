# WordPress abilities and MCP tools

On WordPress 6.9 or later, the plugin registers eight SEO abilities when the WordPress Abilities API is available. The official WordPress MCP Adapter can expose them to an authenticated client.

| Task | Ability |
| --- | --- |
| Read site configuration | `aiseo/get-site-seo` |
| List posts or read one post's SEO fields | `aiseo/list-posts-seo`, `aiseo/get-post-seo` |
| Draft or update SEO fields | `aiseo/generate-post-seo`, `aiseo/update-post-seo` |
| Discover sitemap and AI index resources | `aiseo/sitemap`, `aiseo/llms-txt` |
| Notify IndexNow | `aiseo/ping-indexnow` |

## Connect an assistant

1. Check **AISEO → Settings → General & AI → Features → AI assistants (MCP)**. The panel reports whether the Abilities API is available and displays the ability list URL.
2. To use MCP, activate the official adapter and configure your client's authenticated connection to the endpoint printed in the panel. The default path is `/wp-json/mcp/mcp-adapter-default-server`.
3. Ask the client to read the site SEO status and compare its sitemap and llms.txt flags with the dashboard. Use an account with permission to edit the target post before trying an update.

Generation returns candidate text and requires a working [AI provider](/docs/integrations/ai-providers). Updating a post is a separate ability. The client's authenticated WordPress user determines what it may read or change. For automatic endpoint discovery, publish a [server card](/docs/integrations/mcp-server-card).

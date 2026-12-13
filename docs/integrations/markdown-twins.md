# Per-post Markdown twins

Publish a Markdown representation of an eligible article at its own address. An assistant can read the text while readers continue using the regular WordPress permalink.

1. Switch to **Advanced** mode. In **AISEO → Settings → General & AI → Features**, expand **AI Agent Discovery & Dual-Surface Markdown**.
2. Turn on **Per-post Markdown twins** and save. Test a public post that you can already read while signed out.
3. With pretty permalinks, a post at `/guides/flowers/` has its twin at `/guides/flowers.md`. A configured static front page can use `/index.md`. With plain permalinks, append `aiseo_format=markdown` to the post query, as in `/?p=123&aiseo_format=markdown`.

## Verify the representation

Open the twin and check the title, frontmatter, and article text. The response supplies `Content-Type: text/markdown`, `X-Robots-Tag: noindex`, and a canonical link back to the article. Test a password-protected or noindexed post as a signed-out reader as well. Its Markdown body should be unavailable.

The plugin also checks supported membership restrictions and WooCommerce transactional pages. Sites with custom visibility rules can further restrict eligibility with the `aiseo_markdown_can_expose_post` filter. For clients that inspect HTML response metadata, see [discovery headers](/docs/integrations/discovery-headers).

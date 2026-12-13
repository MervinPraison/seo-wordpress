# Per-post Markdown twins

Publish a Markdown representation of an eligible article at its own address. An assistant can read the text while readers continue using the regular WordPress permalink.

```diagram
type: graph
label: Find a Markdown twin
direction: LR
nodes:
  - title: Choose a permalink
    description: Start with an article that a signed-out visitor can already read.
    id: n0
  - title: Pretty permalinks
    description: For an article at /guides/flowers/, request /guides/flowers.md. A configured static front page can use /index.md.
    id: n1
  - title: Plain permalinks
    description: Retain the post ID and add the aiseo_format=markdown query parameter, for example /?p=123&aiseo_format=markdown.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Enable a Markdown twin

<Steps>
<Step title="Find the discovery panel">

Switch to **Advanced** mode. In **AISEO → Settings → General & AI → Features**, expand **AI Agent Discovery & Dual-Surface Markdown**.

</Step>

<Step title="Enable twins">

Turn on **Per-post Markdown twins** and save. Test a public post that you can already read while signed out.

</Step>

<Step title="Choose the matching URL">

With pretty permalinks, a post at `/guides/flowers/` has its twin at `/guides/flowers.md`. A configured static front page can use `/index.md`. With plain permalinks, append `aiseo_format=markdown` to the post query, as in `/?p=123&aiseo_format=markdown`.

</Step>
</Steps>

## Verify the representation

Open the twin and check the title, frontmatter, and article text. The response supplies `Content-Type: text/markdown`, `X-Robots-Tag: noindex`, and a canonical link back to the article. Test a password-protected or noindexed post as a signed-out reader as well. Its Markdown body should be unavailable.

<Accordion title="How can I restrict custom member content?">

The plugin also checks supported membership restrictions and WooCommerce transactional pages. Sites with custom visibility rules can further restrict eligibility with the `aiseo_markdown_can_expose_post` filter.

</Accordion>

For clients that inspect HTML response metadata, see [discovery headers](/docs/integrations/discovery-headers).

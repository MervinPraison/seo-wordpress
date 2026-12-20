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

| WordPress URL format | Markdown address |
| --- | --- |
| Pretty permalink `/guides/flowers/` | `/guides/flowers.md` |
| Configured static front page | `/index.md` |
| Plain permalink `/?p=123` | `/?p=123&aiseo_format=markdown` |

</Step>
</Steps>

## Verify the representation

- **Article.** Open the twin and compare its title, frontmatter, and text with the published article.
- **Format.** Look for `Content-Type: text/markdown`.
- **Indexing.** Look for `X-Robots-Tag: noindex`.
- **Canonical.** Check that the link points to the original article.
- **Access.** While signed out, request the twin of a password-protected or noindexed post, or one marked `nosnippet`. Its Markdown body should be unavailable.

<Accordion title="How can I restrict custom member content?">

The plugin checks supported membership restrictions and WooCommerce transactional pages.

For custom visibility rules, use the `aiseo_markdown_can_expose_post` filter to restrict eligibility.

</Accordion>

<Accordion title="What happens when I retire a post?">

Set [410 (Deleted)](../technical/post-redirect.md) in the SEO editor. The permalink returns 410 in HTML or when requested with `?aiseo_format=markdown`. Separate `.md` addresses return 404, including `/index.md` for a retired static front page.

</Accordion>

For clients that inspect HTML response metadata, see [discovery headers](/docs/integrations/discovery-headers).

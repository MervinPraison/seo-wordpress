# Publish llms.txt

Give assistants a Markdown index of eligible public pages. A short description and a link give a client enough information to decide which page to read.

1. In **AISEO → Settings → General & AI → Features**, enable **Publish llms.txt for AI assistants**.
2. Select the post types to include. Set **Maximum items per type** and optionally add introductory text. The default limit is 100, and the maximum is 500 per type.
3. Save and open `/llms.txt` relative to your site's home URL. Look for a published article and follow its link.

```diagram
type: flow
steps:
  - title: Select post types
    note: Features
    description: Choose the content included in the index.
  - title: Check visibility
    note: WordPress
    description: Only eligible published items pass the visibility checks.
  - title: Read the index
    note: llms.txt
    description: Follow a listed URL to the article.
```

Drafts, password-protected pages, noindexed posts, sitemap exclusions, and WooCommerce transactional pages are filtered out. The query applies the per-type limit before filtering for eligibility, so a section can contain fewer entries than the configured maximum. A site that discourages indexing under WordPress **Settings → Reading** does not serve the plugin's public index.

To include a sample of each article's body, enable [longer excerpts](/docs/integrations/llms-full).

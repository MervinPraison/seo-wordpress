# Publish llms.txt

Give assistants a Markdown index of eligible public pages. A short description and a link give a client enough information to decide which page to read.

```diagram
type: flow
label: Build the AI index
steps:
  - title: Choose post types
    description: Select the kinds of content to expose and a per-type limit. The default is 100 and the maximum is 500.
  - title: Check eligibility
    description: The query limit applies first. Private, excluded or noindexed results can reduce a section below that limit.
  - title: Follow a listing
    description: Read the short description at /llms.txt and follow the listed URL as a signed-out visitor.
```

## Publish and check your index

<Steps>
<Step title="Enable the public index">

In **AISEO → Settings → General & AI → Features**, enable **Publish llms.txt for AI assistants**.

</Step>

<Step title="Set the selection">

Select the post types to include. Set **Maximum items per type** and optionally add introductory text. The default limit is 100, and the maximum is 500 per type.

</Step>

<Step title="Verify a listing">

Save and open `/llms.txt` relative to your site's home URL. Look for a published article and follow its link.

</Step>
</Steps>

<Accordion title="Why are some published posts missing?">

Drafts, password-protected pages, noindexed posts, sitemap exclusions, and WooCommerce transactional pages are filtered out. The query applies the per-type limit before filtering for eligibility, so a section can contain fewer entries than the configured maximum. A site that discourages indexing under WordPress **Settings → Reading** does not serve the plugin's public index.

</Accordion>

To include a sample of each article's body, enable [longer excerpts](/docs/integrations/llms-full).

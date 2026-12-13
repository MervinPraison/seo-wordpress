# Configure your site

Open **AISEO → Settings** to change an individual setting after the [setup wizard](setup-wizard.md).

```diagram
type: graph
direction: LR
label: From AISEO Settings, choose the output you want to configure.
nodes:
  - id: start
    title: AISEO Settings
    description: From AISEO Settings, choose the output you want to configure.
  - id: choice-1
    title: Search appearance
    description: Set homepage metadata, title formats and rules for archives. Inspect the public HTML after saving.
    href: /docs/technical/homepage-seo
  - id: choice-2
    title: Social and schema
    description: Set the publisher identity and a fallback sharing image. Check JSON-LD or Open Graph tags.
    href: /docs/getting-started/site-identity
  - id: choice-3
    title: General and AI
    description: Enable XML sitemaps or connect an AI provider for optional drafting.
    href: /docs/features/sitemap
  - id: choice-4
    title: Connections
    description: Connect your verified Search Console property and check the report window.
    href: /docs/monitoring/search-console
edges:
  - from: start
    to: choice-1
  - from: start
    to: choice-2
  - from: start
    to: choice-3
  - from: start
    to: choice-4
```

## Find the right setting

<CardGroup cols={2}>
<Card title="Search output" icon="file-text" href="../technical/homepage-seo.md">
Set the homepage title and description, then view its public source.
</Card>
<Card title="Templates" icon="panels-top-left" href="../editor/title-templates.md">
Set a title format and preview a post with no manual override.
</Card>
<Card title="Social cards" icon="image" href="../editor/social-previews.md">
Check your Open Graph title, description, and image.
</Card>
<Card title="AI provider" icon="bot" href="../integrations/ai-providers.md">
Connect a provider and try generating text on a draft you can review.
</Card>
</CardGroup>

<Accordion title="Where is the setting I need?">

Use [settings search](settings-search.md) to find it by name. The [dashboard](dashboard.md) shows enabled modules. If you are verifying a public change and still see the old value, follow the [troubleshooting guide](../guides/troubleshooting.md).

</Accordion>

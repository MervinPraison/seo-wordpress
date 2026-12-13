# Troubleshooting

Choose the symptom you can reproduce and check one setting at a time.

```diagram
type: graph
direction: LR
label: Route a repeatable symptom to the public output, account permissions, or data connection that controls it.
nodes:
  - {id: symptom, title: Reproduce the issue, description: "Save the affected URL, screen, or error before changing a setting."}
  - {id: html, title: Wrong public output, description: "Check HTML metadata or the sitemap in a signed-out browser, then review visibility and cache settings."}
  - {id: access, title: Missing control, description: "Check Advanced mode, account permissions, and WordPress compatibility."}
  - {id: services, title: No data or AI result, description: "Verify the relevant Google property, time window, or AI provider capabilities."}
edges:
  - {from: symptom, to: html}
  - {from: symptom, to: access}
  - {from: symptom, to: services}
```

## Choose your symptom

<AccordionGroup>
<Accordion title="The public title or description is missing, stale, or duplicated">

1. Update the post and open the affected URL signed out.
2. In the public HTML, compare `<title>` and `name="description"` with the saved [SEO title](../features/title-optimization.md) and [description](../features/meta-description.md).

- **Old values.** Purge the page from your site or CDN cache and check again.
- **Duplicate tags.** Find the theme or plugin that emits each tag.
- **Correct HTML, different snippet.** Search engines can choose their own wording for results.

</Accordion>
<Accordion title="A sitemap is missing or a post is absent">

Open the public [sitemap index](../features/sitemap.md) and follow the relevant child map.

- **Missing post.** Check that the sitemap module includes the post type and the post is public and published.
- **Published post still missing.** Review its canonical URL and indexing settings.
- **Index returns an error.** Confirm requests reach WordPress. Check whether another plugin or a static XML file serves that URL.

</Accordion>
<Accordion title="A setting or tool is missing from my account">

- **Hidden setting.** Switch to [Advanced mode](../getting-started/interface-modes.md) in the AISEO top bar.
- **Missing tool.** Ask a settings manager to check your [role](../management/roles.md).
- **Unavailable Command Palette.** Use the AISEO menu, including on older WordPress installations.

</Accordion>
<Accordion title="AI generation is unavailable">

1. In [AI provider settings](../integrations/ai-providers.md), check that the provider supports your task. Text generation and image descriptions can require different capabilities.
2. Try a small draft. Copy the error before retrying and remove any API keys before sharing it.

</Accordion>
<Accordion title="Search Console or Analytics has no data">

- **[Search Console](../monitoring/search-console.md).** Verify the property, account access, and reporting period.
- **[Google Analytics](../features/analytics.md).** Check the measurement ID, consent settings, and whether tracking excludes your logged-in admin session.

</Accordion>
</AccordionGroup>

## Get more help

Record your plugin, WordPress, and PHP versions. Include the steps to reproduce, the expected result, and a copy of the unexpected output.

<CardGroup cols={2}>
<Card title="Ask a setup question" href="https://wordpress.org/support/plugin/seo-wordpress/">
Use the WordPress.org support forum.
</Card>
<Card title="Report a reproducible defect" href="https://github.com/MervinPraison/seo-wordpress/issues">
Open an issue with the details you collected.
</Card>
</CardGroup>

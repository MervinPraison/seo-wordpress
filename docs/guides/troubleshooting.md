# Troubleshooting

Start with the symptom you can reproduce. Check the affected URL signed out, keep a copy of the unexpected output, and change one setting at a time.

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

Update the post, then inspect its HTML source for `<title>` and `name="description"`. Compare the values with the saved [SEO title](../features/title-optimization.md) and [description](../features/meta-description.md). If the values are stale, purge the affected page from your site or CDN cache. If there are two tags, identify which theme or plugin emits each one. A search engine may still choose a different snippet after the HTML is correct.

</Accordion>
<Accordion title="A sitemap is missing or a post is absent">

Open the [sitemap index](../features/sitemap.md) from the public site and follow the relevant child map. Check that the module and post type are enabled, that the post is published and publicly viewable, and that its canonical and indexing settings are intentional. If the entire index returns an error, confirm that requests reach WordPress and another plugin or a static XML file has not taken over that URL.

</Accordion>
<Accordion title="A setting or tool is missing from my account">

Switch to [Advanced Mode](../getting-started/interface-modes.md) in the AISEO top bar. Ask a settings manager to check your [role](../management/roles.md) if a tool is still missing. On an older WordPress installation, navigate using the AISEO menu if the Command Palette is unavailable.

</Accordion>
<Accordion title="AI generation is unavailable">

Open [AI provider settings](../integrations/ai-providers.md). Confirm that the configured provider supports the requested operation. Text generation and image descriptions can require different capabilities. Try a small draft, and review the returned error before retrying. Never include API keys in a support request.

</Accordion>
<Accordion title="Search Console or Analytics has no data">

For [Search Console](../monitoring/search-console.md), verify the connected property, account access, and reporting period. For [Google Analytics](../features/analytics.md), check the measurement ID, consent configuration, and whether tracking excludes your logged-in admin session. The two services collect different data.

</Accordion>
</AccordionGroup>

If the issue persists, record the plugin, WordPress, and PHP versions, the steps to reproduce, and what you expected to see. Use the [support forum](https://wordpress.org/support/plugin/seo-wordpress/) for setup questions or the [issue tracker](https://github.com/MervinPraison/seo-wordpress/issues) for a reproducible defect.

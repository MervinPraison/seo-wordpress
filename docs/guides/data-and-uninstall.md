# Data, deactivation, and uninstall

Metadata, options, and report caches live in your WordPress installation. Know what to save before moving sites or deleting the plugin.

```diagram
type: graph
direction: LR
label: Keep a backup first, then choose whether to pause plugin output or remove stored data.
nodes:
  - {id: backup, title: Back up WordPress, description: "Keep a database copy and export the metadata and redirects you need."}
  - {id: deactivate, title: Deactivate, description: "Stops the plugin from publishing output while leaving its stored data in WordPress."}
  - {id: delete, title: Delete, description: "Runs uninstall cleanup for plugin options, metadata, tables and scheduled tasks on the site."}
edges:
  - {from: backup, to: deactivate}
  - {from: deactivate, to: delete, label: Proceed only if removing}
```

## Decide what to retain

| When you use this feature | Where data goes |
|---|---|
| [AI generation](../integrations/ai-providers.md) | The provider receives the content required for the action, such as a topic, post text, or image information. |
| [Search Console](../monitoring/search-console.md) and [Analytics](../features/analytics.md) | The Search Console connection reads reports from Google. Enabling Analytics loads its tracking tag for eligible visits. |
| [IndexNow](../technical/indexnow.md) | When enabled, eligible URL changes can be submitted to the participating service. |
| [Backlinks](../monitoring/backlinks.md) and [competitor analysis](../monitoring/competitor-analysis.md) | The plugin requests the URLs you configure for those tools. |
| Public sitemaps, [llms.txt](../integrations/llms-txt.md), and [schema maps](../integrations/schema-map.md) | Enabled public endpoints are available to visitors and automated clients. |

## Before removal

<Steps>
<Step title="Back up WordPress">

Back up the database. Export any [SEO metadata](../management/backup-restore.md) and [redirect rules](../technical/redirect-csv.md) you want to retain.

</Step>
<Step title="Verify a replacement on staging">

If you are switching plugins, check a representative title, description, canonical, redirect, and sitemap on a staging copy.

</Step>
<Step title="Choose what to remove">

- **Deactivate** stops the plugin's output and keeps its data in WordPress.
- **Delete** removes plugin options, plugin-prefixed metadata, and scheduled jobs.

Uninstall also removes plugin tables, including redirects and 404 logs. On multisite it processes each site.

</Step>
</Steps>

<Accordion title="What does a post metadata export leave out?">

Keep a database backup to recover site settings, term metadata, or historical data. Use the guide for [exporting and restoring post metadata](../management/backup-restore.md) to check which fields are included in that file.

</Accordion>

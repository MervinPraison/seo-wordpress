# Data, deactivation, and uninstall

Metadata, options, and report caches live in your WordPress installation. Know what to save before moving sites or deleting the plugin.

| When you use this feature | Where data goes |
|---|---|
| [AI generation](../integrations/ai-providers.md) | The provider receives the content required for the action, such as a topic, post text, or image information. |
| [Search Console](../monitoring/search-console.md) and [Analytics](../features/analytics.md) | The Search Console connection reads reports from Google. Enabling Analytics loads its tracking tag for eligible visits. |
| [IndexNow](../technical/indexnow.md) | When enabled, eligible URL changes can be submitted to the participating service. |
| [Backlinks](../monitoring/backlinks.md) and [competitor analysis](../monitoring/competitor-analysis.md) | The plugin requests the URLs you configure for those tools. |
| Public sitemaps, [llms.txt](../integrations/llms-txt.md), and [schema maps](../integrations/schema-map.md) | Enabled public endpoints are available to visitors and automated clients. |

## Before removal

1. Back up your WordPress database. Export the [SEO metadata](../management/backup-restore.md) and [redirect rules](../technical/redirect-csv.md) you want to retain.
2. If replacing the plugin, verify a representative title, description, canonical, redirect, and sitemap with the replacement on a staging copy.
3. **Deactivate** stops the plugin's output. **Delete** runs the uninstaller, removing its options, plugin-prefixed metadata, tables including redirects and 404 logs, and scheduled jobs. On multisite the uninstaller processes each site.

A post metadata export has a narrower scope than a database backup. Keep the database backup if you need to recover settings, term metadata, or historical data.

# Caches and AI request limits

Use the plugin's cache controls after correcting data that still appears stale in the dashboard or public discovery files. Use the rate control to bound requests through the plugin's direct AI API path.

1. Select **Advanced** mode, then open **AISEO → Settings → General & AI → Performance**.
2. Review **Rate Limit (requests/minute)** before a batch generation job. The setting accepts 1–60 requests per minute. Save the setting. A provider or WordPress connector can also apply its own limits.
3. To rebuild plugin summaries, select **Clear All Caches**. Reload the affected screen or request the affected resource again.

The plugin clears selected stored dashboard, image, redirect, sitemap, llms.txt, schema, internal-link, and Search Console cache entries. Re-fetch Search Console data from **Monitoring** after clearing. A host or CDN may still serve its own copy of a page.

The **Cache TTL (seconds)** field saves a preference. Individual features also have their own lifetimes, including the six-hour successful [Search Console summary](/docs/monitoring/search-console). Changing that field alone does not set every feature's expiration.

# IndexNow notifications

IndexNow tells participating search engines that a public URL changed. XML sitemaps provide an inventory while IndexNow sends individual change notifications.

1. In **AISEO → Settings → General & AI**, enable **Notify IndexNow when a post or page is published** and save.
2. Publish or update an eligible, public post. The plugin queues its local canonical URL in WordPress cron. Changes to public terms and redirect rules can also queue URLs.
3. On a site with WP-CLI, inspect pending events with the read-only command below soon after an update.

```sh
wp cron event list --fields=hook,next_run_gmt
```

Look for the hook named `aiseo_indexnow_submit`. A job can disappear after it runs. For delivery troubleshooting, verify that WordPress cron runs, the site is public, and outbound requests to `api.indexnow.org` are permitted. The request includes the site's host, a verification key and URL, and the changed URL. The plugin serves the public key file for ownership verification. Search engines determine when they crawl or index a submitted page.

# IndexNow notifications

IndexNow tells participating search engines that a public URL changed. XML sitemaps provide an inventory while IndexNow sends individual change notifications.

```diagram
type: flow
label: How a changed URL reaches IndexNow
numbered: true
steps:
  - title: Content change
    description: Publish or update an eligible public post while IndexNow notifications are enabled.
  - title: Cron queue
    description: WordPress schedules the local canonical URL for submission.
  - title: Ownership key
    description: The plugin serves a public key file that the receiving service can use to verify ownership.
  - title: Submission
    description: A participating search engine receives the change notification and decides when to crawl.
```

<Steps>
<Step title="Enable notifications">

In **AISEO → Settings → General & AI**, enable **Notify IndexNow when a post or page is published** and save.

</Step>
<Step title="Trigger an eligible update">

Publish or update an eligible, public post. The plugin queues its local canonical URL in WordPress cron. Changes to public terms and redirect rules can also queue URLs.

</Step>
<Step title="Inspect scheduled jobs">

On a site with WP-CLI, inspect pending events with the read-only command below soon after an update.

```sh
wp cron event list --fields=hook,next_run_gmt
```

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why did the scheduled event disappear?">

Look for the hook named `aiseo_indexnow_submit`. A job can disappear after it runs. For delivery troubleshooting, verify that WordPress cron runs, the site is public, and outbound requests to `api.indexnow.org` are permitted. The request includes the site's host, a verification key and URL, and the changed URL. The plugin serves the public key file for ownership verification. Search engines determine when they crawl or index a submitted page.

</Accordion>
</AccordionGroup>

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

Look for the `aiseo_indexnow_submit` hook soon after an update.

</Step>
</Steps>

Each request identifies the site host, verification key, public key-file URL and changed URL. Participating search engines decide when to crawl or index the page.

<AccordionGroup>
<Accordion title="Why did the scheduled event disappear?">

A completed job can disappear from the queue. If delivery is uncertain, check each dependency.

- WordPress cron runs on the site.
- The site and its verification key file are publicly accessible.
- The server permits outbound requests to `api.indexnow.org`.

</Accordion>
</AccordionGroup>

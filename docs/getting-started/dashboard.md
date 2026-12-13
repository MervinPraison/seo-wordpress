# SEO dashboard

Open **AISEO → Dashboard** to see setup progress, metadata counts, and the next action flagged for your site.

```diagram
type: graph
direction: LR
label: Match the dashboard signal to the tool that can help.
nodes:
  - id: start
    title: Site SEO Overview
    description: Match the dashboard signal to the tool that can help.
  - id: choice-1
    title: Search visibility
    description: If search engines are discouraged, check WordPress Settings → Reading against the site's intended visibility.
  - id: choice-2
    title: Metadata gaps
    description: Pick a missing description or duplicate title in the Content Health Audit.
    href: /docs/getting-started/content-health-audit
  - id: choice-3
    title: Feature switches
    description: Turn on a module you intend to use and check its output. Settings permissions determine who can change these switches.
  - id: choice-4
    title: Search data
    description: Connect a verified property and check the reporting period if you want measured search performance.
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

## Find your next action

<Tabs>
<Tab title="Site setup">

**Site SEO Overview** shows enabled checks such as XML sitemaps, schema, search visibility, and the Search Console connection. Open a setting from the dashboard when you intend to use it. Leave optional services off if they do not fit the site.

</Tab>
<Tab title="Fix older posts">

Open the [Content Health Audit](content-health-audit.md). Choose a missing description or duplicate title, open that post, and verify the edit on its public page.

</Tab>
<Tab title="Share progress">

Use the [site report](../monitoring/site-report.md) for a shareable snapshot of metadata coverage. The score in an individual editor measures that post's content checks.

</Tab>
</Tabs>

<Frame caption="Site SEO Overview, metadata counts, and module switches">
![Praison AI SEO dashboard](https://ps.w.org/seo-wordpress/assets/screenshot-1.png?rev=3864325)
</Frame>

[Open SEO shortcuts from the WordPress toolbar](admin-toolbar.md).

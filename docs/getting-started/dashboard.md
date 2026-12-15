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

Start with **Next actions**. The dashboard shows up to three links based on your permissions and the data available. It can point you to site visibility, repeated 404 errors, or a specific post whose search snippet is worth reviewing.

<Tabs>
<Tab title="Site setup">

- **Check readiness.** Look under **Site SEO Overview** for sitemaps, schema, search visibility, and Search Console.
- **Change a setting.** Open it from the dashboard if you plan to use the feature. Optional services can stay off.

</Tab>
<Tab title="Fix older posts">

1. Select a post from **Next actions** to open its SEO controls. Find more posts in the [Content Health Audit](content-health-audit.md).
2. Edit the SEO title or description, save the post, and check the updated search preview.

</Tab>
<Tab title="Share progress">

- **Entire site.** Use the [site report](../monitoring/site-report.md) to share metadata coverage.
- **One post.** Use the score in its editor to see the content checks for that post.

</Tab>
</Tabs>

<Frame caption="Site SEO Overview, metadata counts, and module switches">
![Praison AI SEO dashboard](https://ps.w.org/seo-wordpress/assets/screenshot-1.png?rev=3864325)
</Frame>

[Open SEO shortcuts from the WordPress toolbar](admin-toolbar.md).

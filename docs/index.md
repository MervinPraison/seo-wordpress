---
layout: home
title: Praison AI SEO documentation
nav_title: Home
description: Practical guides for editing search snippets, fixing older posts, managing a WooCommerce catalog, and connecting search tools in WordPress.
hero:
  name: Praison AI SEO for WordPress
  text: Find your next SEO fix.
  tagline: Follow a post from draft to search preview, give crawlers the right URLs, or find the older pages that deserve another edit.
  actions:
    - text: Set up the plugin
      link: getting-started/installation.md
    - text: Browse every feature
      link: feature-directory.md
      theme: alt
features:
  - title: Improve a published post
    icon: layout-dashboard
    details: Find missing descriptions or duplicate titles in your recent posts and open one to edit.
    link: getting-started/content-health-audit.md
    linkText: Open the audit guide
  - title: Write with AI
    icon: bot
    details: Start with a topic and create a WordPress draft you can review before publishing.
    link: content/ai-post-creator.md
    linkText: Create a draft
  - title: Control crawling and indexing
    icon: panels-top-left
    details: Check which URLs appear in your XML sitemap and which pages are eligible.
    link: features/sitemap.md
    linkText: Inspect your sitemap
  - title: Describe a product
    icon: book-open
    details: Turn the price, availability, and identifiers in WooCommerce into structured product data.
    link: commerce/product-schema.md
    linkText: Review product schema
  - title: Measure search traffic
    icon: plug
    details: Connect Google Search Console to see which pages and queries attract impressions and clicks.
    link: monitoring/search-console.md
    linkText: Connect Search Console
  - title: Help AI tools discover content
    icon: code
    details: Publish a machine-readable guide to the public content you choose to share.
    link: integrations/llms-txt.md
    linkText: Configure llms.txt
---

## Choose a task

```diagram
type: mindmap
label: Start from the task you need to complete in WordPress.
root:
  title: WordPress SEO
  children:
    - title: Set up a site
      children:
        - title: Install and activate
        - title: Set your site identity
    - title: Improve a page
      children:
        - title: Edit the search snippet
        - title: Check indexing
    - title: Maintain a site
      children:
        - title: Import SEO settings
        - title: Fix broken URLs
```

<Tabs>
<Tab title="New installation">

1. [Install Praison AI SEO](getting-started/installation.md) in WordPress.
2. Use the [setup wizard](getting-started/setup-wizard.md) to set the publisher and choose which outputs to enable.

</Tab>
<Tab title="Existing WordPress site">

- [Import SEO metadata](management/migration.md) from a supported plugin.
- [Repair an old URL](technical/redirects.md) with a redirect.
- [Edit metadata in bulk](editor/bulk-editor.md) to work through a backlog.

</Tab>
<Tab title="Check a published page">

- [Review the search snippet](editor/search-preview.md) on desktop and mobile.
- [Inspect the canonical URL](technical/canonical-urls.md) to check which page it points to.
- [Check the XML sitemap](features/sitemap.md) for the page you expect to see.

</Tab>
</Tabs>

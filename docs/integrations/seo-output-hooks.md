---
title: "SEO output filters"
description: "Adapt public metadata, share cards, structured data, and sitemaps from a WordPress theme or site plugin."
---

# SEO output filters

Use these WordPress filters to carry custom SEO behavior over from a theme or plugin during a migration. Each receives the existing value so you can keep it outside the routes your code manages.

```diagram
type: flow
label: Verify an output filter
direction: LR
nodes:
  - id: match
    title: Match the request
    description: Inspect the queried post, term, author, or post type before changing its metadata.
  - id: return
    title: Return the new value
    description: Use the value type shown under each filter. Keep the input for other routes.
  - id: verify
    title: Inspect the public response
    description: Check the HTML or XML as a signed-out visitor after the change.
edges:
  - from: match
    to: return
  - from: return
    to: verify
```

<Tabs>
<Tab title="Page metadata">

| Filter | Return value |
| --- | --- |
| `aiseo_title` | Document title as plain text |
| `aiseo_metadesc` | Description as plain text |
| `aiseo_canonical` | Canonical URL |
| `aiseo_robots` | WordPress robots directive array or a comma-separated string such as `noindex, follow` |

These filters receive the WordPress queried object as a second argument. A custom public route can supply a description and canonical when its initial value is empty.

</Tab>
<Tab title="Share cards">

| Platform | Filters |
| --- | --- |
| Open Graph | `aiseo_opengraph_title`, `aiseo_opengraph_desc`, `aiseo_opengraph_url`, `aiseo_opengraph_image` |
| X and Twitter | `aiseo_twitter_title`, `aiseo_twitter_description`, `aiseo_twitter_image` |

Each filter receives a string and the queried object. Return an empty string for an optional image or description you want to omit.

</Tab>
<Tab title="Schema and sitemaps">

| Filter | Return value |
| --- | --- |
| `aiseo_schema_graph` | Array of JSON-LD nodes |
| `aiseo_schema_webpage` | One WebPage, CollectionPage, or ProfilePage node |
| `aiseo_schema_breadcrumb` | One BreadcrumbList node |
| `aiseo_sitemap_index_links` | Array of records with `loc` and optional `lastmod` |
| `aiseo_sitemap_post_types` | Array of public post type names |
| `aiseo_sitemap_exclude_post_ids` | Array of post IDs to omit. The second argument is a post type name or list. |
| `aiseo_sitemap_post_type_urls` | List of local URLs on the map page. The second and third arguments are the post type and page number. |

Schema filters also receive the queried object. When WordPress has no matching post or archive, the graph filter can supply nodes for a custom public route. Sitemap URLs must be on your site. The XML index and individual files cache generated results, so allow their cache to refresh before comparing changes.

</Tab>
</Tabs>

## Keep the condition narrow

```php
add_filter('aiseo_title', function ($title, $context) {
    if ($context instanceof WP_Term && $context->taxonomy === 'book_genre') {
        return $context->name . ' books';
    }
    return $title;
}, 10, 2);
```

<Accordion title="How do I review my existing SEO callbacks?">

Search your active theme and custom plugins for the former plugin's hooks. Compare the same public routes before and after switching. For breadcrumbs, see the [Yoast compatibility option](../management/migration.md). For custom indexability, set an explicit preference in [Search Appearance](../technical/archive-indexing.md) so public discovery follows the stored setting too.

</Accordion>

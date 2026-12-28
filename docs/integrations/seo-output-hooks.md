---
title: "SEO output filters"
description: "Adapt public metadata, share cards, structured data, and sitemaps from a WordPress theme or site plugin."
---

# SEO output filters

Use these WordPress filters to carry custom SEO behavior over from a theme or plugin during a migration. Each receives the existing value so you can keep it outside the routes your code manages.

```diagram
type: flow
label: Verify an output filter
numbered: true
steps:
  - title: Match the record
    description: Check the post, term, author, or post type passed to the callback.
  - title: Return the new value
    description: Return the type shown under each filter. Keep the input for other records.
  - title: Inspect the public response
    description: Check the HTML or XML as a signed-out visitor after the change.
```

<Tabs>
<Tab title="Page metadata">

| Filter | Return value |
| --- | --- |
| `aiseo_title` | Document title as plain text |
| `aiseo_metadesc` | Description as plain text |
| `aiseo_canonical` | Canonical URL |
| `aiseo_robots` | WordPress robots directive array or a comma-separated string such as `noindex, follow` |

On HTML pages these filters receive the WordPress queried object as the second argument. A custom public route can supply a description or canonical when its initial value is empty.

For XML sitemaps, `aiseo_canonical` receives the record's default or saved canonical URL and the record being listed, such as a `WP_Post`, `WP_Term`, or `WP_User`. Use that object and URL to match a record. The main WordPress query describes the sitemap itself, so `is_singular()` and `is_tax()` describe a different context there.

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

Schema filters also receive the queried object. When WordPress has no matching post or archive, the graph filter can supply nodes for a custom public route. Sitemap URLs must be on your site. The final `aiseo_sitemap_post_type_urls` filter can supply additional virtual URLs. If you use it, make sure each added URL matches its public canonical.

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

## Verify a canonical change

<Steps>
<Step title="Check the public page">

Open the source of the post or archive and find its `rel="canonical"`. If the filter returns the address of a different page, that is the preferred URL. An empty return omits the tag and leaves the ordinary sitemap rules in effect.

</Step>
<Step title="Check the corresponding XML file">

Open the child file from `/sitemap_index.xml`. The original URL drops out when its canonical points to another URL. The destination can appear through its own eligible record.

</Step>
<Step title="Check a translated pair">

If your integration supplies [language alternates](../technical/multilingual.md), inspect both sitemap entries. When a translation's canonical points elsewhere, the original route also drops out of its siblings’ alternate links. Check later numbered files for translations outside the first file.

</Step>
</Steps>

<Accordion title="When does the change appear in XML?">

Praison builds the XML index and affected child maps on request whenever an `aiseo_canonical` callback is registered. This lets it honor changes to the callback without waiting for its plugin cache to expire. Keep callbacks fast and avoid external requests. Purge your CDN or reverse proxy if it still serves an earlier response.

</Accordion>

<Accordion title="How do I review my existing SEO callbacks?">

Search your active theme and custom plugins for the former plugin's hooks. Compare the same public routes before and after switching. For breadcrumbs, see the [Yoast compatibility option](../management/migration.md). For custom indexability, set an explicit preference in [Search Appearance](../technical/archive-indexing.md) so public discovery follows the stored setting too.

</Accordion>

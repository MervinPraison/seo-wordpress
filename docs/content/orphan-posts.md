---
title: "Orphan post detection"
description: "Identify published posts for which the plugin's content scan did not find an incoming internal link."
---

# Orphan post detection

Identify published posts for which the plugin's content scan did not find an incoming internal link.

## Give a published article a route in

```diagram
type: flow
label: "Orphan post detection. Give a published article a route in"
steps:
  - title: Find a destination
    description: The dashboard reports articles without incoming links found in the content scan.
  - title: Edit a related source
    description: Add a contextual link where another article introduces the topic.
  - title: Follow the new route
    description: Check the public source post and allow the cached report to refresh.
```

## Review the dashboard report

Open **AISEO → Dashboard → Content Health Audit**. Wait for any refresh to finish, then open **Orphan pages — add internal links**. Choose an article that would benefit from a contextual link.

The report scans a limited set of links in stored post content and caches the result. Check how readers already reach the page, including any menu or theme-generated links.

<Accordion title="Why is a page listed even though the navigation menu links to it?">

The scan looks for links in saved post bodies. A theme menu or generated widget can offer a route outside the scanned content.

</Accordion>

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

## Review an incoming link

<Steps>
<Step title="Choose a destination">

Open **AISEO → Link repairs → Incoming links**. Each group lists cornerstone pages and pages losing clicks first when comparison data is available.

</Step>
<Step title="Preview the source">

Select a page. Check the highlighted phrase, the source article and the destination URL. A shared phrase only helps if the destination answers the reader's next question.

</Step>
<Step title="Insert the link">

Select **Insert highlighted link**. Open the published source and follow the new link. Use **Undo link** on the destination screen if you change your mind before the next edit.

</Step>
</Steps>

<Accordion title="Why is the scan still running?">

The index reads published content in batches. Refresh for the next batch or let WordPress continue in the background. Pages with incomplete link coverage stay unscored until the index is ready.

</Accordion>

<Accordion title="Why is there no suggestion?">

The preview looks for the destination title or focus keyword in the 40 most recently edited matching sources. It offers up to five editable matches. Use the editor for custom layouts and page builder content.

</Accordion>

<Accordion title="Why is a page listed even though the navigation menu links to it?">

The scan looks for links in saved post bodies. A theme menu or generated widget can offer a route outside the scanned content.

</Accordion>

- Check broken destinations with the [site scan](../monitoring/site-scan.md).

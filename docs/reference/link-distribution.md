# Internal link distribution

See which destinations a particular article links to and how its anchor text describes them. This complements [orphan detection](../content/orphan-posts.md), which asks whether a page receives links.

## Review links leaving one article

```diagram
type: flow
label: "Internal link distribution. Review links leaving one article"
steps:
  - title: Scan saved links
    description: Identify the URLs and anchor text stored in the source post.
  - title: Compare destinations
    description: Use totals and unique destination counts to spot repeated targets.
  - title: Verify a revision
    description: Edit a relevant link, save the source and rerun its distribution report.
```

## Inspect destinations and anchors

```bash
wp aiseo internal-linking distribution 123 --format=json
```

Replace `123` with the article's post ID. Review the total, unique destinations, and list of URL and anchor-text pairs. For example, five links to one older guide may be useful in a long reference page. Check whether another relevant article would help in a specific paragraph.

The report reads links from the saved post body. Navigation menus and widgets rendered by the theme are outside that scope. Add a relevant link, save, and rerun the report. For new destinations to consider, see [internal linking suggestions](../content/internal-links.md).

<Accordion title="Why does the reported total differ from the links I see in the browser?">

The report reads saved post content. The page header, theme menus and widgets can add links outside that content.

</Accordion>

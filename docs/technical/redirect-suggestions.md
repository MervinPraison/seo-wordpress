# Find a redirect destination for a missing URL

Use the slug-matching tool to find possible replacements for an old post or page. It compares the old slug with recent eligible posts and pages and returns the closest local address and alternatives.

```diagram
type: flow
label: How to evaluate a suggested replacement
numbered: true
steps:
  - title: Missing slug
    description: Pass the old URL to the suggestion command to find local candidates with similar slugs.
  - title: Review candidates
    description: Read the closest page and compare the visitor's likely purpose with the old resource.
  - title: Create the rule
    description: Apply the chosen replacement in the manager or 404 Monitor, then retest the old path.
```

<Tabs>
<Tab title="WP-CLI">

From the WordPress site directory, pass the old path to the suggestion command.

```sh
wp aiseo 404 suggest "/old-field-guide"
```

</Tab>
<Tab title="REST API">

From an authenticated integration, send a `POST` request to `/wp-json/aiseo/v1/404/suggest` with the missing path in the `url` field. For example, use this JSON body.

```json
{"url": "/old-field-guide"}
```

</Tab>
</Tabs>

<AccordionGroup>
<Accordion title="How reliable is a high-confidence match?">

Read the suggested page before using it. The confidence label measures slug similarity. For example, “winter walks 2023” and “winter walks 2026” might have similar slugs while describing unrelated events.

</Accordion>
</AccordionGroup>

To apply your choice, create a rule in the [redirect manager](redirects.md) or in the [404 Monitor](monitor-404.md).

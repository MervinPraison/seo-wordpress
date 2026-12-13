# Find a redirect destination for a missing URL

Use the slug-matching tool to find possible replacements for an old post or page. It compares the old slug with recent eligible posts and pages and returns the closest local address and alternatives.

```sh
wp aiseo 404 suggest "/old-field-guide"
```

Read the suggested page before using it. The confidence label measures slug similarity. For example, “winter walks 2023” and “winter walks 2026” might have similar slugs while describing unrelated events.

The command returns a suggestion. To apply your choice, create a rule in the [redirect manager](redirects.md) or in the [404 Monitor](monitor-404.md). An authenticated integration can request the same suggestion with `POST /wp-json/aiseo/v1/404/suggest` and a `url` field.

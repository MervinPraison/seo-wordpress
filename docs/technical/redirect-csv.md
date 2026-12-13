# Redirect CSV import and export

Use CSV for a site move when you already know the old paths and their replacements. The redirect list export also gives you a record of existing paths, status codes and hits.

1. In **AISEO → Technical SEO → Redirects Manager**, find **CSV import and export** and select **Export redirects** to review existing rules.
2. Prepare a CSV with the first three columns in the order shown. Start with a few representative rows.

```csv
Source URL,Target URL,Type
/old-guide,/guides/fieldwork,301
/past-event,,410
```

3. Choose the file and click **Import redirects**. Check the imported count and find each source in **Existing Redirects**.
4. Request each old URL. A 301 should lead to the new guide. A 410 should return Gone.

A source that already has a rule is skipped. Import creates ordinary path rules. Create regular-expression rules separately in the [redirect manager](redirects.md). Exported hit counts and creation dates are informational and are not imported as traffic history.

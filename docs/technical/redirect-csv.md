# Redirect CSV import and export

Use CSV for a site move when you already know the old paths and their replacements. The redirect list export also gives you a record of existing paths, status codes and hits.

```diagram
type: flow
label: Import a small batch of redirect rules
numbered: true
steps:
  - title: Source rows
    description: Prepare the source path, destination and HTTP status in the first three CSV columns.
  - title: Import
    description: Use the redirect manager's CSV importer and review its count against the source paths.
  - title: Response test
    description: Open the original addresses and compare their first status and destination with the intended mapping.
```

<Steps>
<Step title="Export existing rules">

In **AISEO → Technical SEO → Redirects Manager**, find **CSV import and export** and select **Export redirects** to review existing rules.

</Step>
<Step title="Prepare the CSV">

Prepare a CSV with the first three columns in the order shown. Start with a few representative rows.

```csv
Source URL,Target URL,Type
/old-guide,/guides/fieldwork,301
/past-event,,410
```

</Step>
<Step title="Import the file">

Choose the file and click **Import redirects**. Check the imported count and find each source in **Existing Redirects**.

</Step>
<Step title="Test each response">

Request each old URL. A 301 should lead to the new guide. A 410 should return Gone.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why did fewer rules import than expected?">

An existing rule for the same source causes that row to be skipped.

- CSV import creates ordinary path rules. Use the [redirect manager](redirects.md) to create regular-expression rules.
- Exported hit counts and creation dates are informational. Importing the CSV does not restore traffic history.

</Accordion>
</AccordionGroup>

# Export and restore SEO metadata

Create a portable snapshot of the AISEO post metadata on your site. Choose JSON for restoring supported fields and CSV for reviewing rows in a spreadsheet. The export covers post metadata, so keep a separate database backup for site settings, users, and content.

```diagram
type: graph
label: Choose an export
direction: LR
nodes:
  - title: SEO post metadata
    description: Use a known post to check that the exported row contains its expected ID and fields.
    id: n0
  - title: JSON restore
    description: Choose JSON to restore supported fields on posts with matching IDs. The admin upload limit is 5 MiB.
    id: n1
  - title: CSV review
    description: Choose CSV to open rows in a spreadsheet and compare coverage across posts. Keep JSON for restoration.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Export

Open **AISEO → Bulk Editor → Import / Export → Export SEO Data**. Choose **Export to JSON** or **Export to CSV**. Open the file and locate one known post to check its ID and SEO fields before relying on the backup.

## Restore

<Steps>
<Step title="Match destination IDs">

Use a Praison AI SEO JSON export on a site where the target post IDs still identify the same content.

</Step>

<Step title="Upload the JSON backup">

In **Restore / Import AISEO JSON**, select the `.json` file and choose **Restore JSON Backup**. The admin upload limit is 5 MiB.

</Step>

<Step title="Check restored fields">

Review the result counts and inspect a restored post. With overwrite off, existing populated fields are skipped. Posts must exist and the importing account must be able to edit them.

</Step>
</Steps>

<Accordion title="Can I restore this file on another site?">

Duplicate or mismatched IDs on a different installation can point to unrelated posts. Compare IDs with the destination before restoring.

</Accordion>

For other plugins' native fields use [migration](/docs/management/migration).

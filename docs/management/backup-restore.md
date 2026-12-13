# Export and restore SEO metadata

Export AISEO post metadata to JSON for a later restore or to CSV for spreadsheet review. Keep a separate database backup for site settings, users, and content.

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

1. Open **AISEO → Bulk Editor → Import / Export → Export SEO Data**.
2. Choose **Export to JSON** or **Export to CSV**.
3. Open the file and verify the ID and SEO fields of one known post.

## Restore

**Before uploading**, confirm that the posts exist and you can edit them. The admin accepts Praison AI SEO JSON exports up to 5 MiB.

<Steps>
<Step title="Match destination IDs">

Use a Praison AI SEO JSON export on a site where the target post IDs still identify the same content.

</Step>

<Step title="Upload the JSON backup">

In **Restore / Import AISEO JSON**, select the `.json` file. Leave overwrite off to preserve existing populated fields, then choose **Restore JSON Backup**.

</Step>

<Step title="Check restored fields">

Review the result counts and open a restored post to check its fields.

</Step>
</Steps>

<Accordion title="Can I restore this file on another site?">

Duplicate or mismatched IDs on a different installation can point to unrelated posts. Compare IDs with the destination before restoring.

</Accordion>

For other plugins' native fields use [migration](/docs/management/migration).

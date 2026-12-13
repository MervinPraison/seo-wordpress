# Export and restore SEO metadata

Create a portable snapshot of the AISEO post metadata on your site. Choose JSON for restoring supported fields and CSV for reviewing rows in a spreadsheet. The export covers post metadata, so keep a separate database backup for site settings, users, and content.

## Export

Open **AISEO → Bulk Editor → Import / Export → Export SEO Data**. Choose **Export to JSON** or **Export to CSV**. Open the file and locate one known post to check its ID and SEO fields before relying on the backup.

## Restore

1. Use a Praison AI SEO JSON export on a site where the target post IDs still identify the same content.
2. In **Restore / Import AISEO JSON**, select the `.json` file and choose **Restore JSON Backup**. The admin upload limit is 5 MiB.
3. Review the result counts and inspect a restored post. With overwrite off, existing populated fields are skipped. Posts must exist and the importing account must be able to edit them.

Duplicate or mismatched IDs on a different installation can point to unrelated posts. Compare IDs with the destination before restoring. For other plugins' native fields use [migration](/docs/management/migration).

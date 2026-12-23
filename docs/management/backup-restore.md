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
    description: Choose JSON to check and restore supported fields on posts with matching IDs. The browser reads the file in batches.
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
3. Keep the page open until the download starts. You can pause or retry the export between batches.
4. Open the file and verify the ID and SEO fields of one known post.

### Large sites

The admin export reads up to 100 posts at a time as a site administrator and produces one file. If your browser shows **Save Large JSON Backup**, use it to write each batch directly to a file. The file is finalized after the last batch. Posts created after the export starts are excluded. Existing posts can still change while the export runs. For an export you can build in separate sessions, save individual parts with WP-CLI.

```sh
wp aiseo export json --user=admin --post-type=any --batch-size=200 --output=aiseo-part-001.json
```

When `has_more` is true, repeat with the same post type and batch size. Pass the `next_after_id` in that JSON as `--after-id` and choose a new output filename. The cursor follows post IDs. For a consistent site-wide snapshot, take a database backup before editing or moving posts.

## Take a database snapshot before migration

Use the migration command's snapshot option when you need a database recovery point before applying changes. Prepare a private directory outside the web root with permissions set to `0700`, then choose a new SQL filename. The command stops before importing if the snapshot cannot be written.

```sh
wp aiseo migrate run yoast --apply --snapshot=/srv/private/aiseo-before.sql --user=admin
```

WP-CLI needs a MySQL or MariaDB dump client. The SQL file contains the whole database configured in WordPress, including other sites that share it. Store it privately and pause writes when you need a consistent recovery point for tables that do not support transactions.

<Accordion title="How do I restore the database snapshot?">

Restore the trusted SQL file into a staging clone first and compare the original metadata, redirects, and site settings. A database import replaces the tables listed in the dump and can revert changes made after the snapshot.

```sh
wp --path=/srv/staging-wordpress db import /srv/private/aiseo-before.sql
wp --path=/srv/staging-wordpress cache flush
```

</Accordion>

## Restore

**Before restoring**, confirm that the posts exist and you can edit them. The browser validates the entire JSON file locally before sending post metadata to WordPress in batches. Each restore request contains up to 50 records and 1 MiB of JSON.

If a single post exceeds the browser batch size, use `wp aiseo import json aiseo-backup.json --user=admin`. If you exported several CLI parts, restore each one separately. The command preserves existing populated fields unless you pass `--overwrite`.

<Steps>
<Step title="Match destination IDs">

Use a Praison AI SEO JSON export on a site where the target post IDs still identify the same content.

</Step>

<Step title="Check the JSON backup">

In **Restore / Import AISEO JSON**, select the `.json` file and choose **Check JSON Backup**. To restore older values over current ones, select **Replace existing values with backup values** before checking the file.

</Step>
<Step title="Restore the checked file">

Review the record count, then choose **Restore checked file**. You can pause or retry between batches while the page stays open. Stopping keeps completed changes.

</Step>

<Step title="Check restored fields">

Review the result counts and open a restored post to check its fields.

</Step>
</Steps>

<Accordion title="Can I restore this file on another site?">

Duplicate or mismatched IDs on a different installation can point to unrelated posts. Compare IDs with the destination before restoring.

</Accordion>

Deleting Praison AI SEO removes its saved data. Deactivate it if you want to pause it and keep the data. A full database backup covers configuration, history and plugin tables as well as post metadata.

For other plugins' native fields use [migration](/docs/management/migration).

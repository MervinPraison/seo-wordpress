# Automate SEO with WP-CLI

Use WP-CLI to inspect your WordPress installation, preview changes to a post, and generate reports.

```diagram
type: graph
label: Choose a command
direction: LR
nodes:
  - title: Select the site
    description: Run WP-CLI from the right installation. On multisite supply --url to target the intended site.
    id: n0
  - title: Preview a slug
    description: Use permalink optimize with a post ID to see a proposal before applying a change.
    id: n1
  - title: Review one post
    description: Use report unified with a post ID for section-level findings. This command stores analysis metadata.
    id: n2
  - title: Read rank records
    description: Use rank list to inspect any stored history available on this installation.
    id: n3
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
  - from: n0
    to: n3
```

## Inspect before changing anything

Run commands from the WordPress directory or specify it with `--path`. On multisite, select the target site with `--url`. For custom post type listings, exports and legacy imports, supply `--user` with a WordPress account allowed to edit the affected content. Legacy cleanup also requires an administrator.

```sh
wp plugin get seo-wordpress --field=version
wp help aiseo
wp help aiseo permalink optimize
```

The first command confirms which version is installed. The help commands list the groups and flags registered in that installation.

<Accordion title="Why is the aiseo namespace missing?">

If the namespace is missing, confirm the plugin is active for the selected site and that WP-CLI is loading plugins.

</Accordion>

## List and export editable posts

Replace `editor` with a WordPress login that can edit the requested post type. Replace `product` with the type you use.

<Tabs>
<Tab title="Preview the rows">

```sh
wp --user=editor aiseo cpt posts product --limit=10 --format=json
```

The JSON output contains only editable posts from the requested batch.

</Tab>
<Tab title="Export the records">

```sh
wp --user=editor aiseo cpt export product --format=csv --output=product-seo.csv
```

The export includes all published posts of that type the user can edit. Choose a new filename to keep an earlier export.

</Tab>
</Tabs>

<Accordion title="Why does the command ask for a user?">

WordPress CLI commands can run without a signed-in user. Listings, exports and bulk generation require an account with editing permissions for the post type. If the account lacks those permissions, the command stops before opening the export file.

</Accordion>

## Migrate SEO data

```sh
wp aiseo migrate preflight --user=admin
wp aiseo migrate run yoast --user=admin
wp aiseo migrate verify yoast --user=admin
wp aiseo migrate run rankmath --batch-size=200 --after-id=0 --format=json --user=admin
wp aiseo export json --output=aiseo-backup.json --user=admin
wp aiseo export csv --output=aiseo-review.csv --user=admin
wp help aiseo redirects
```

Run the commands with the account that can edit the destination posts. Preflight, preview and verify inspect stored metadata without saving SEO data. To resume a batch, pass the returned `next_after_id` with the same source and scope. Add `--apply` to `migrate run` only after you have reviewed the preview. Use `--skip-posts` with the available term, template, author and verification options to apply those scopes independently. With `--apply`, use `--snapshot=<file>` to save a private database backup before migration. Batch JSON includes review records for that page. See [field coverage and switch verification](/docs/management/migration) and [database snapshots](/docs/management/backup-restore).

## Start with a small task

| Goal | Example |
| --- | --- |
| Preview a shorter post slug | `wp aiseo permalink optimize 123` |
| Generate a detailed post report | `wp aiseo report unified 123 --format=json --user=admin` |
| Read available rank records | `wp aiseo rank list` |

Use a post ID from the target site for `123`.

- [Permalink optimization](/docs/integrations/permalink-optimization) explains the preview and apply options.
- A unified report stores analysis metadata.
- [Rank data limits](/docs/monitoring/rank-data) explains when saved records are available.

Before scheduling repeat runs, inspect the command with `wp help`. AI content generation can call an external provider.

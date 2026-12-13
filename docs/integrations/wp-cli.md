# Automate SEO with WP-CLI

WP-CLI exposes plugin commands for editors and developers who work from a terminal. Run commands from the site's WordPress directory, or pass the installation path with `--path`. On multisite, select the intended site with `--url`.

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

```sh
wp plugin get seo-wordpress --field=version
wp help aiseo
wp help aiseo permalink optimize
```

The first command confirms which version is installed. The help commands list the groups and flags registered in that installation.

<Accordion title="Why is the aiseo namespace missing?">

If the namespace is missing, confirm the plugin is active for the selected site and that WP-CLI is loading plugins.

</Accordion>

## Start with a small task

| Goal | Example |
| --- | --- |
| Preview a shorter post slug | `wp aiseo permalink optimize 123` |
| Generate a detailed post report | `wp aiseo report unified 123 --format=json` |
| Read available rank records | `wp aiseo rank list` |

Replace 123 with a post ID from the target site. The report command stores analysis metadata. Generating AI content can call an external provider. Use `wp help` for the individual command before scheduling repeat runs. [Permalink optimization](/docs/integrations/permalink-optimization) · [Rank data limits](/docs/monitoring/rank-data)

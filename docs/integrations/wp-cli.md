# Automate SEO with WP-CLI

WP-CLI exposes plugin commands for editors and developers who work from a terminal. Run commands from the site's WordPress directory, or pass the installation path with `--path`. On multisite, select the intended site with `--url`.

## Inspect before changing anything

```sh
wp plugin get seo-wordpress --field=version
wp help aiseo
wp help aiseo permalink optimize
```

The first command confirms which version is installed. The help commands list the groups and flags registered in that installation. If the namespace is missing, confirm the plugin is active for the selected site and that WP-CLI is loading plugins.

## Start with a small task

| Goal | Example |
| --- | --- |
| Preview a shorter post slug | `wp aiseo permalink optimize 123` |
| Generate a detailed post report | `wp aiseo report unified 123 --format=json` |
| Read available rank records | `wp aiseo rank list` |

Replace 123 with a post ID from the target site. The report command stores analysis metadata. Generating AI content can call an external provider. Use `wp help` for the individual command before scheduling repeat runs. [Permalink optimization](/docs/integrations/permalink-optimization) · [Rank data limits](/docs/monitoring/rank-data)

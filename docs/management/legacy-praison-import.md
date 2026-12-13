# Import legacy Praison SEO data

If the site used an older Praison SEO plugin, use **AISEO → Bulk Editor → Import / Export** and choose its legacy Praison source. Back up WordPress first, keep overwrite off for the first run, and check a sample of the imported posts.

## Inspect legacy data through the REST API

An account with AISEO settings access can request `GET /wp-json/aiseo/v1/import/check` to see if old data exists and `GET /wp-json/aiseo/v1/import/preview` to review the mapped options and the counts of posts and terms with legacy metadata. Review any output privately because it includes option values.

The dedicated legacy import route is `POST /wp-json/aiseo/v1/import/run`. It also processes eligible legacy options and taxonomy metadata. Its `overwrite` argument defaults to false. Compare the saved result and public tags before considering cleanup. The separate `POST /wp-json/aiseo/v1/import/cleanup` route removes legacy data. Keep the backup until you have verified the new values and confirmed the old plugin is retired.

See [REST authentication](../integrations/rest-api.md) and the [third-party plugin import guide](migration.md).

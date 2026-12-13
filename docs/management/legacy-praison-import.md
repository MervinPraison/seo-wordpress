# Import legacy Praison SEO data

Move post fields, taxonomy metadata, and eligible settings from an older Praison SEO installation. Start by identifying which legacy records still exist on your site.

```diagram
type: flow
label: Migrate legacy fields
steps:
  - title: Check the source
    description: Inspect the check and preview endpoints using an account with settings access. The preview can include option values.
  - title: Import mapped values
    description: Start with overwrite disabled. The dedicated import also processes eligible legacy options and taxonomy metadata.
  - title: Validate the result
    description: Compare stored values and the public tags on a few posts and terms before deciding what to do with the old data.
```

## Import from the WordPress dashboard

If the site used an older Praison SEO plugin, use **AISEO → Bulk Editor → Import / Export** and choose its legacy Praison source. Back up WordPress first, keep overwrite off for the first run, and check a sample of the imported posts.

## Inspect legacy data through the REST API

An account with AISEO settings access can request `GET /wp-json/aiseo/v1/import/check` to see if old data exists and `GET /wp-json/aiseo/v1/import/preview` to review the mapped options and the counts of posts and terms with legacy metadata. Review any output privately because it includes option values.

The dedicated legacy import route is `POST /wp-json/aiseo/v1/import/run`. It also processes eligible legacy options and taxonomy metadata. Its `overwrite` argument defaults to false. Compare the saved result and public tags before considering cleanup.

<Accordion title="When should I use the cleanup route?">

The separate `POST /wp-json/aiseo/v1/import/cleanup` route removes legacy data. Keep the backup until you have verified the new values and confirmed the old plugin is retired.

</Accordion>

See [REST authentication](../integrations/rest-api.md) and the [third-party plugin import guide](migration.md).

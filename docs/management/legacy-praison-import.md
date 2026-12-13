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

1. Back up your WordPress database.
2. In **AISEO → Bulk Editor → Import / Export**, choose the legacy Praison source.
3. Keep overwrite off for the first import.
4. Compare a sample of the imported fields with the public tags.

## Inspect legacy data through the REST API

Use an account with AISEO settings access. Keep preview output private because it includes option values.

| Request | What to check |
| --- | --- |
| `GET /wp-json/aiseo/v1/import/check` | Whether legacy data exists. |
| `GET /wp-json/aiseo/v1/import/preview` | Mapped options and counts of posts and terms with legacy metadata. |

When the preview matches your expectations, use `POST /wp-json/aiseo/v1/import/run` to process eligible legacy settings and post and taxonomy metadata. The `overwrite` argument defaults to false.

**Before cleanup**, verify the saved values and public tags. Keep the backup until the old plugin is retired.

<Accordion title="When should I use the cleanup route?">

After verifying the migration and retiring the old plugin, use `POST /wp-json/aiseo/v1/import/cleanup` only if you intend to remove the legacy data.

</Accordion>

See [REST authentication](../integrations/rest-api.md) and the [third-party plugin import guide](migration.md).

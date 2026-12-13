# Import from another SEO plugin

Move supported post metadata from Yoast SEO, Rank Math, All in One SEO, or SEOPress into Praison AI SEO. The import screen also supports legacy Praison metadata. Field coverage varies by source and by which values were actually saved.

```diagram
type: flow
label: Move existing SEO fields
steps:
  - title: Capture examples
    description: Back up the database and record a title, description, canonical and indexing settings for representative pages.
  - title: Import the source
    description: Choose the detected source in the import screen or wizard. Keep existing destination values unless you intend to overwrite them.
  - title: Check public HTML
    description: Compare the imported fields and live tags on posts, pages and any migrated custom types before retiring the old output.
```

## Transfer and verify metadata

<Steps>
<Step title="Record a baseline">

Back up your WordPress database while the old plugin's data is still available. Record a few important pages' titles, descriptions, canonicals, and indexing settings.

</Step>

<Step title="Locate detected metadata">

Open **AISEO → Bulk Editor → Import / Export**, or use the detected-source import in the setup wizard. The import screen shows the public post types with detectable source metadata.

</Step>

<Step title="Choose overwrite behavior">

Pick the source. Leave **Overwrite existing AISEO data** off to preserve existing destination values. Use overwrite only when the source should replace the relevant fields.

</Step>

<Step title="Check representative pages">

Review the import results and compare representative posts, pages, and custom post types. Check the saved fields in the editor and the tags in the public HTML after switching which plugin supplies them.

</Step>
</Steps>

<Accordion title="Why does my source have zero matching posts?">

If a source count is zero, confirm the old plugin saved metadata on the relevant posts. A title calculated from its global template might never have existed as a post-level field.

</Accordion>

For a file already exported by Praison AI SEO, use [JSON restore](/docs/management/backup-restore).

[Inspect and import legacy Praison SEO data](legacy-praison-import.md).

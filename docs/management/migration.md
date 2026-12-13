# Import from another SEO plugin

Move supported post metadata from Yoast SEO, Rank Math, All in One SEO, or SEOPress into Praison AI SEO. The import screen also supports legacy Praison metadata. Field coverage varies by source and by which values were actually saved.

1. Back up your WordPress database while the old plugin's data is still available. Record a few important pages' titles, descriptions, canonicals, and indexing settings.
2. Open **AISEO → Bulk Editor → Import / Export**, or use the detected-source import in the setup wizard. The import screen shows the public post types with detectable source metadata.
3. Pick the source. Leave **Overwrite existing AISEO data** off to preserve existing destination values. Use overwrite only when the source should replace the relevant fields.
4. Review the import results and compare representative posts, pages, and custom post types. Check the saved fields in the editor and the tags in the public HTML after switching which plugin supplies them.

If a source count is zero, confirm the old plugin saved metadata on the relevant posts. A title calculated from its global template might never have existed as a post-level field. For a file already exported by Praison AI SEO, use [JSON restore](/docs/management/backup-restore).

[Inspect and import legacy Praison SEO data](legacy-praison-import.md).

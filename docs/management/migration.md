# Import from another SEO plugin

Move saved search titles, descriptions and other SEO fields into Praison AI SEO. Review the preview first, then apply the same selections.

```diagram
type: flow
label: Preview and verify an SEO migration
numbered: true
steps:
  - title: Back up and sample
    description: Save the database and capture the search snippet and indexing settings for a few representative URLs.
  - title: Preview a source
    description: Select what to include and see the fields that will change, stay protected or need manual review.
  - title: Apply and check
    description: Apply the migration, inspect representative public URLs and resolve any fields marked for review.
```

## Preview and apply

<Steps>
<Step title="Open Bulk Editor">

Go to **AISEO → Bulk Editor → Import / Export**. Each source card shows a detected post count. A site that relies on default templates may have few saved post fields to detect.

</Step>
<Step title="Choose what to transfer">

Keep **Overwrite existing AISEO data** off to protect saved destination fields. The optional taxonomy and default template controls show which sources support each.

</Step>
<Step title="Review the report">

Choose **Preview import** for the source. Expand **Field report** to see which fields will change, which already match, and which need manual review. Example records show field names and IDs. Preview leaves stored data intact.

</Step>
<Step title="Apply and check the output">

Choose **Apply this import**. Compare the finished report with the preview, then check key search snippets, canonicals, indexing directives, and social previews after switching which plugin serves them.

</Step>
</Steps>

## Check what transfers

<Tabs>
<Tab title="Posts and pages">

Each source can transfer its saved titles and descriptions. Public custom post types are included when the source has saved fields on them.

| Source | Other post fields to verify |
| --- | --- |
| Yoast SEO | Assigned primary categories and topics, canonical, focus keyword, indexing controls and social text |
| Rank Math, SEOPress | Canonical, primary focus keyword, supported indexing controls, and saved Facebook and X titles and descriptions |
| All in One SEO | Canonical, primary focus keyword, explicit indexing restrictions, and Facebook and X titles and descriptions |
| The SEO Framework | Canonical, indexing restrictions, and Facebook and X titles and descriptions |
| Slim SEO | Canonical and noindex |
| SmartCrawl | Canonical, primary focus keyword, indexing restrictions, and Facebook and X titles and descriptions |
| SureRank | Canonical, explicit robots directives, and saved Facebook and X titles and descriptions |

</Tab>
<Tab title="Terms and templates">

- **Taxonomy metadata** includes supported search titles, descriptions, canonicals, robots directives, social text and locally attached social images. Check important category, tag and public custom taxonomy pages.
- **Default templates** cover posts, pages, categories and tags. The preview reports template variables that need manual review.
- Both choices require a WordPress administrator. Yoast SEO, Rank Math, All in One SEO, and SEOPress support both. SureRank supports saved taxonomy metadata.
- All in One SEO term titles, descriptions, canonicals, Open Graph text and explicit robots flags require saved Pro term records. Its templates can come from Lite or Pro. Check any category, tag, post or page visibility restrictions flagged in the report before switching.
- For SureRank, review inherited templates, global robots settings and custom schema separately. Variables that require rendered content, such as the post content and excerpt, are flagged for review. Check representative URLs before switching plugins.

</Tab>
<Tab title="Redirects and other settings">

Use the [Redirects Manager file import](/docs/technical/redirect-csv) for Praison CSV, Redirection JSON, and supported Yoast, Rank Math and SEOPress CSV files. Verify paths before retiring your old redirect manager.

Recreate custom schema, unsupported variables, post social images, scripts and service connections where needed. Keep copies of credentials in their original services and connect them again from AISEO Settings.

</Tab>
</Tabs>

## Preview from the command line

```bash
wp aiseo import metadata yoast --dry-run --include-terms --include-templates --user=admin
wp aiseo import metadata yoast --only-fields=primary_category --published-only --dry-run --user=admin
wp aiseo import metadata yoast --only-fields=primary_topic --published-only --dry-run --user=admin
wp aiseo import metadata rankmath --post-type=page --dry-run --format=json --user=admin
wp aiseo import metadata surerank --dry-run --include-terms --user=admin
```

Remove `--dry-run` to apply with the same options. Use `--overwrite` when you intend to replace a saved destination field.

<AccordionGroup>
<Accordion title="Why does a field need manual review?">

A source may use a template variable that has no equivalent, an external image without a local attachment, or a canonical that cannot be imported safely. Open the report and use its post or term ID to find the record. If another plugin changed the source or destination after the preview, apply evaluates the latest values.

</Accordion>
<Accordion title="Can I recover only Yoast primary categories?">

The second example checks published posts only, including categories hidden from the blog feed. It skips drafts, private posts and scheduled posts. Run term and template imports separately. Remove **--dry-run** when ready. A category must still be assigned to the post. The command preserves existing primary choices and skips unrelated metadata. Run the preview again to confirm zero further changes. Use [SEO change history](/docs/editor/seo-history) to review individual changes.

</Accordion>
<Accordion title="How do I migrate Yoast primary topics?">

1. Preview the **primary_topic** command above. Add `--post-type=lesson` to limit it to a registered content type named `lesson`.
2. Check **post.primary_topic** in the report. The public `topic` taxonomy must be registered for that content type. Missing or unassigned topics need review.
3. Remove `--dry-run` to apply. Run the preview again to confirm zero changes.

Custom post breadcrumbs and their JSON-LD include the topic and its ancestors. Existing categories and permalinks stay intact. If you remove a topic assignment later, the trail stops displaying it.

</Accordion>
<Accordion title="How do I use the setup wizard or import a Praison backup?">

Setup offers post-level import from detected plugins. Use Bulk Editor for the preview and the taxonomy or template choices. To restore an existing Praison AI SEO backup, use [JSON restore](/docs/management/backup-restore). Earlier Praison plugin data has a separate [legacy import workflow](legacy-praison-import.md).

</Accordion>
</AccordionGroup>

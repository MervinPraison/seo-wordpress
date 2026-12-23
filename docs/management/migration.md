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
<Step title="Open Migration">

Go to **AISEO → Migration**, or follow **Open migration preview** from setup. Each source card shows a detected post count. A site that relies on default templates may have few saved post fields to detect.

</Step>
<Step title="Choose what to transfer">

Choose a content type or select **Published content only** to skip drafts, scheduled posts and private posts. Keep **Overwrite existing AISEO data** off to protect saved destination fields. The optional taxonomy and default template controls show which sources support each.

</Step>
<Step title="Review the report">

Choose **Preview import** for the source. Expand **Field report** to see which fields will change, which already match, and which need manual review. Example records show field names and IDs. Preview leaves stored data intact.

</Step>
<Step title="Apply and check the output">

Choose **Apply this import**. Pause between post batches or retry a failed step. Optional author, taxonomy, template and site settings run in a separate step.

If you reload the page, select **Resume migration** within 24 hours in the same tab and with the same WordPress account. The browser keeps progress and counts when session storage is available. **Discard saved progress** drops that checkpoint and keeps changes already applied.

Download the post review CSV for batches completed on the current page. To collect a fresh list of flagged records after a reload or interrupted response, run another preview. Compare the finished report with the preview before switching.

</Step>
</Steps>

## Check what transfers

<Tabs>
<Tab title="Posts and pages">

Each source can transfer its saved titles and descriptions. Public custom post types are included when the source has saved fields on them.

| Source | Other post fields to verify |
| --- | --- |
| Yoast SEO | Assigned primary categories and topics, canonical, focus keyword, indexing controls and social text |
| Rank Math, SEOPress | Canonical, focus keywords, supported indexing controls, and supported Facebook and X fields |
| All in One SEO | Canonical, primary focus keyword, explicit indexing restrictions, and Facebook and X titles and descriptions |
| The SEO Framework | Canonical, indexing restrictions, and Facebook and X titles and descriptions |
| Slim SEO | Canonical and noindex |
| SmartCrawl | Canonical, primary focus keyword, indexing restrictions, and Facebook and X titles and descriptions |
| SureRank | Canonical, explicit robots directives, and saved Facebook and X titles and descriptions |

</Tab>
<Tab title="Terms and templates">

- **Taxonomy metadata** includes supported search titles, descriptions, canonicals, robots directives, social text and locally attached social images. Check important category, tag and public custom taxonomy pages.
- **Default templates** cover posts, pages, categories and tags. The preview reports template variables that need manual review.
- Optional scopes require a WordPress administrator. Yoast SEO, Rank Math, All in One SEO, and SEOPress support term metadata and templates. SureRank supports saved taxonomy metadata. On single-site installs, Yoast and Rank Math can also transfer supported author titles, descriptions and indexing preferences. **Verification and indexing settings** transfers recognized public webmaster tokens and supported explicit noindex rules from the four main sources. Review the separate rules for individual items, their archives, and taxonomy archives in the preview.
- If the preview flags an indexing exception, review that source scope before switching. Praison leaves the destination scope unchanged when a detected source exception would lose its indexing eligibility under the scope’s noindex rule.
- All in One SEO term titles, descriptions, canonicals, Open Graph text and explicit robots flags require saved Pro term records. Its templates can come from Lite or Pro. Check any category, tag, post or page visibility restrictions flagged in the report before switching.
- For SureRank, review inherited templates, global robots settings and custom schema separately. Variables that require rendered content, such as the post content and excerpt, are flagged for review. Check representative URLs before switching plugins.

</Tab>
<Tab title="Redirects and other settings">

In the [Redirect Manager](/docs/technical/redirect-csv), preview saved Yoast SEO Premium or Redirection rules directly from the current site's database. Review rules marked for manual attention, apply each confirmed batch and check the old URLs before deactivating the source. The file importer also accepts Praison CSV, Redirection JSON, and supported vendor CSV files.

Review source social image references without matching local attachments, custom schema, unsupported variables, scripts and service connections. Keep copies of credentials in their original services and connect them again from AISEO Settings.

</Tab>
</Tabs>

### Yoast site settings

Include **Verification and indexing settings** to preview compatible homepage metadata, organization or person settings, public profiles, local social images and the attachment redirect preference. A static homepage uses the SEO fields on that page. Review images that do not match a local attachment and verify all URLs after the switch. WordPress can disable attachment pages independently of the plugin. Praison follows WordPress's allowed-host policy for media redirects.

A Yoast format can use an approved public custom field with `%%cf_FIELD_NAME%%`. Approve the field in **AISEO → Settings → Search appearance** before previewing the format. The supported WooCommerce SKU field is `_sku`. Other protected field keys require manual review.

## Switch and compare

<Steps>
<Step title="Check dependencies">

Compare the home page, a post, a category, a custom post type and an author page on staging. Save the page source, status, canonical and robots directives. Check theme and plugin customizations that use old SEO hooks or a source plugin's breadcrumb function.

</Step>
<Step title="Switch plugins">

On new installations, migration standby keeps a detected source plugin in charge of overlapping public SEO output. If you are upgrading an existing installation with both plugins active, enable standby from **AISEO → Migration** before switching. When you are ready, deactivate the source in **Plugins** or use the single-site WP-CLI cutover below. Open the representative URLs again and check their titles, canonical URLs, indexing rules, social previews and structured data. On Bedrock and sites in a subdirectory, use the front-end home URL when comparing paths.

</Step>
<Step title="Check search tools and redirects">

Open `/robots.txt`, the sitemap index and a sample sitemap page. In Search Console, submit the current sitemap index if the address changed. Verify redirects and check important pages for changes you did not intend.

</Step>
<Step title="Keep a recovery point">

Keep your source settings and a database backup while you monitor the switch. To restore the old frontend output, reactivate the source plugin with migration standby enabled, or use `migrate rollback` if you switched with WP-CLI. Use the database backup for full recovery. Review flagged fields and saved data before deciding what to remove.

</Step>
</Steps>

## Preview from the command line

```bash
wp aiseo migrate preflight --user=admin
wp aiseo migrate run yoast --batch-size=200 --format=json --user=admin
wp aiseo migrate run aioseo --skip-posts --include-terms --include-templates --include-settings --user=admin
wp aiseo migrate run yoast --skip-posts --include-authors --user=admin
wp aiseo migrate run yoast --published-only --include-terms --include-settings --user=admin
wp aiseo migrate verify yoast --published-only --user=admin
wp aiseo migrate redirects yoast --user=admin
wp aiseo migrate redirects redirection --user=admin
wp aiseo import metadata seopress --dry-run --user=admin
wp aiseo import metadata yoast --only-fields=primary_category --published-only --dry-run --user=admin
wp aiseo import metadata yoast --only-fields=primary_topic --published-only --dry-run --user=admin
wp aiseo import metadata rankmath --post-type=page --dry-run --format=json --user=admin
wp aiseo import metadata surerank --dry-run --include-terms --user=admin
```

Preflight lists hooks registered in the CLI process that may need a replacement. `migrate verify` compares saved source and destination metadata. Use the public URL checks above to verify what browsers and search engines see.

For `migrate run`, add `--apply` after reviewing the preview. The older `import metadata` commands apply when you remove `--dry-run`. Use `--overwrite` when you intend to replace saved destination fields. For batch commands, repeat the same scope with `--after-id` set to `next_after_id` until `has_more` is false.

### Switch and roll back from WP-CLI

On a single site with one recognized SEO source active, preview the switch before applying it. The command records which source was deactivated. On multisite or when a source uses more than one active plugin, use WordPress's Plugins screen and verify their dependencies before switching.

```bash
wp aiseo migrate switch wordpress-seo/wp-seo.php --user=admin
wp aiseo migrate switch wordpress-seo/wp-seo.php --apply --user=admin
wp aiseo migrate rollback --user=admin
wp aiseo migrate rollback --apply --user=admin
```

Rollback reactivates the source and returns Praison AI SEO to standby. It preserves imported metadata and later edits. Recover earlier database values only from a tested recovery point. After checking the restored output, `wp aiseo migrate cleanup --apply --user=admin` clears the cutover record. It leaves both plugins' stored data intact.

<AccordionGroup>
<Accordion title="Why does a field need manual review?">

A source may use a template variable that has no equivalent, an external image without a local attachment, or a canonical that cannot be imported safely. Open the report and use its post or term ID to find the record. If another plugin changed the source or destination after the preview, apply evaluates the latest values.

</Accordion>
<Accordion title="Can I recover only Yoast primary categories?">

The `primary_category` example checks published posts only, including categories hidden from the blog feed. It skips drafts, private posts and scheduled posts. Run term and template imports separately. Remove **--dry-run** when ready. A category must still be assigned to the post. The command preserves existing primary choices and skips unrelated metadata. Run the preview again to confirm zero further changes. Use [SEO change history](/docs/editor/seo-history) to review individual changes.

</Accordion>
<Accordion title="How do I migrate Yoast primary topics?">

1. Preview the **primary_topic** command above. Add `--post-type=lesson` to limit it to a registered content type named `lesson`.
2. Check **post.primary_topic** in the report. The public `topic` taxonomy must be registered for that content type. Missing or unassigned topics need review.
3. Remove `--dry-run` to apply. Run the preview again to confirm zero changes.

Custom post breadcrumbs and their JSON-LD include the topic and its ancestors. Existing categories and permalinks stay intact. If you remove a topic assignment later, the trail stops displaying it.

</Accordion>
<Accordion title="How do I use the setup wizard or import a Praison backup?">

Setup links detected plugin data to the migration preview, where you can choose the post scope, taxonomy metadata and templates. To restore an existing Praison AI SEO backup, use [JSON restore](/docs/management/backup-restore). Earlier Praison plugin data has a separate [legacy import workflow](legacy-praison-import.md).

</Accordion>
</AccordionGroup>

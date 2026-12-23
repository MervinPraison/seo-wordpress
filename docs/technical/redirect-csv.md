# Redirect file import and export

Move redirect rules from a previous plugin or bring a small list of URLs into Redirects Manager.

```diagram
type: flow
label: Move and verify redirect rules
numbered: true
steps:
  - title: Choose a file format
    description: Use a supported plugin export or enter source paths, destinations and status codes in a Praison CSV.
  - title: Import and review
    description: Read the imported count and skipped records. Keep existing rules available while you resolve collisions or advanced conditions.
  - title: Test each response
    description: Request representative paths with and without their original case, trailing slash and query string.
```

## Choose your source

<Tabs>
<Tab title="Praison CSV">

Export from **AISEO → Technical SEO → Redirects Manager** or prepare the first three columns in the order shown.

```csv
Source URL,Target URL,Type
/old-guide,/guides/fieldwork,301
/past-event,,410
```

An exported Praison file also carries stored source matching constraints and regex flags. Hits and creation dates describe the exporting site.

</Tab>
<Tab title="Redirection JSON">

In Redirection, export **Redirections** and **Groups** as JSON. Import the file with **Automatic** format selected.

Praison accepts active WordPress path rules and supported 410 Gone actions. For simple paths it preserves case and trailing-slash options, supported exact source parameters, and ignore-query matching.

</Tab>
<Tab title="Yoast, Rank Math and SEOPress">

| Export | Format choice | Rules supported |
| --- | --- | --- |
| Yoast redirect CSV | **Automatic** | Plain paths, supported exact source queries, and supported anchored literal expressions |
| Rank Math redirect CSV | **Automatic** | Active exact paths with case settings and query forwarding |
| SEOPress nine-column CSV | **SEOPress CSV** | Enabled plain paths for all login states, with queryless exact, ignore, or forward modes |

See the vendor formats for [Yoast](https://yoast.com/help/import-redirects/), [Rank Math](https://rankmath.com/kb/how-to-manage-redirects-via-csv/) and [SEOPress](https://www.seopress.org/support/guides/import-redirects-from-a-csv-file/).

</Tab>
</Tabs>

## Import and verify

<Steps>
<Step title="Back up the old rules">

Keep the original export until the new rules pass your checks. When importing into a site with existing Praison rules, also download **Export redirects** to record their current destinations and match settings.

</Step>
<Step title="Import a sample">

Under **Import and export redirects**, select the file and its format. Choose **Import redirects** and review both the total and any skipped records.

</Step>
<Step title="Test actual URL responses">

Check the HTTP status and the **Location** header. For a queryless exact rule, test the original path with and without a query string. For a forwarding rule, check that a source query reaches the destination.

</Step>
</Steps>

```bash
wp aiseo redirects import redirection.json
wp aiseo redirects import seopress.csv --format=seopress
curl -I 'https://example.org/old-guide?source=sample'
```

<AccordionGroup>
<Accordion title="Why was a rule skipped?">

Praison stores one rule per indexed source path. Keep-or-replace decisions for duplicate paths must happen in the [Redirects Manager](redirects.md). Review vendor regex, login or other conditional rules manually. Exact UTF-8 paths, including percent-encoded multilingual slugs, can import. Review source paths with stored query parameters or encoded URL separators before switching. Use the case option only with a case-insensitive WordPress database collation.

</Accordion>
<Accordion title="What should I check when a query is forwarded?">

Check the destination when both URLs use the same parameter name. Rank Math and SEOPress forwarding formats append the incoming values after any existing destination query, so both values can reach the destination. Behavior then depends on how that destination uses repeated parameters.

</Accordion>
</AccordionGroup>

## Preview redirects from the site's database

Open **AISEO → Technical SEO → Migrate redirects from a plugin**. Select Yoast SEO Premium or Redirection and preview the first batch. Inspect the destination, status code and review message for each rule before choosing **Apply this batch**. Use **Preview next batch** to continue. Existing Praison redirects are preserved. Source rules and plugin activation are unchanged.

For administrators using WP-CLI, the preview is the default and each batch reports its next cursor.

```bash
wp aiseo migrate redirects yoast --user=admin
wp aiseo migrate redirects redirection --apply --user=admin --format=json
wp aiseo migrate redirects redirection --apply --cursor=items:50 --user=admin
```

Native import handles supported 301, 302, 307, 308 and 410 rules. Yoast's saved PHP redirects and supported legacy post redirects can be read without running Yoast. If Yoast uses web-server redirects, review that configuration and use its export before switching. Redirection can import URL-only rules from active WordPress groups, including supported exact or ignored query parameters. Simple anchored literal expressions can migrate as exact paths where their behavior is preserved. Check the report for rules with capture groups, conditional actions, unsupported query policies, overlapping sources or web-server modules. Keep the source export and test representative old URLs before deactivating the source plugin.

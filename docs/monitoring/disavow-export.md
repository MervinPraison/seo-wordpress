# Export a backlink disavow file

Export tracked source domains to a text file for disavowal review. A lost link or a low score alone is insufficient reason to include a domain.

```diagram
type: flow
label: Review a domain export
steps:
  - title: Choose source records
    description: The monitoring screen exports the displayed rows. Use the CLI with explicit record IDs to select a narrower group.
  - title: Inspect each domain
    description: Each domain line affects the whole source domain. Review active sources as well as links flagged lost.
  - title: Keep the reviewed file
    description: Open the downloaded text file and remove domains you intend to retain. A separate decision is needed to submit it.
```

## Choose which sources to export

The monitoring screen exports all displayed rows, including active links. Use selected record IDs to produce a narrower file.

<Tabs>
<Tab title="From the monitoring screen">

1. Open **AISEO → Monitoring → Backlinks** and review the source URLs in the table.
2. Choose **Export Disavow** to download `disavow.txt`.

</Tab>
<Tab title="From selected records">

Run `wp aiseo backlink list` to find the saved record IDs. Replace the example IDs below with the records you want to include.

```sh
wp aiseo backlink disavow bl_abc123 bl_def456 --output=review-domains.txt
```

</Tab>
</Tabs>

1. Open the local export and inspect each `domain:` line. Each line names an entire source domain.
2. Remove domains you intend to keep, even if one page on the domain looks questionable.

Submitting the reviewed file to a search engine is a separate decision.

See [backlink monitoring](backlinks.md) for how to check the original referring pages.

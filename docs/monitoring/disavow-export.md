# Export a backlink disavow file

The Backlinks screen can turn tracked source domains into a text file. Use this when you already have links you intend to review for disavowal. A lost link or a low score alone is insufficient reason to include a domain.

<Tabs>
<Tab title="From the monitoring screen">

Open **AISEO → Monitoring → Backlinks** and review the sources in the table. Choose **Export Disavow** to download `disavow.txt`. The export includes the displayed rows, including active links. Open the file before using it.

</Tab>
<Tab title="From selected records">

Run `wp aiseo backlink list` to find your saved record IDs. Substitute the IDs you want to include in the following command.

```sh
wp aiseo backlink disavow bl_abc123 bl_def456 --output=review-domains.txt
```

</Tab>
</Tabs>

Check each `domain:` line. It names the source domain as a whole, even when you originally tracked a single page. Remove domains you intend to keep. Exporting ends with the local file. Any submission to a search engine is a separate decision.

See [backlink monitoring](backlinks.md) for how to check the original referring pages.

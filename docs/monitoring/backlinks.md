# Backlink monitoring

Track a link you already know about, such as a partner's article linking to your guide. Each record stores the referring page as its **Source URL** and the linked destination as its **Target URL**.

1. Open **AISEO → Monitoring → Backlinks** with permission to manage AISEO settings.
2. Add the two public addresses. Use the exact target spelling that appears in the referring page, including any trailing slash.
3. Choose **Check** beside the record. Use **Check All** to refresh the listed links, then inspect **Status** and **Last Checked**.

| Status | What the check observed |
| --- | --- |
| Active | The fetched source response contained the target URL text. |
| Lost | The source responded, but the exact target text was absent. Open the page to check whether the link changed. |
| Broken | The source returned an HTTP error status of 400 or higher. |

A link added by JavaScript or written as a relative path may require manual inspection. **Export Disavow** creates a text file for review. Exporting it does not submit it to a search engine.

For a comparison of two pages' headings, links, and content, use [competitor analysis](/docs/monitoring/competitor-analysis).

For a closer review, use the [AI backlink assessment](backlink-quality.md) or [export selected source domains](disavow-export.md).

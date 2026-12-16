# Download Search Console reports

Save a filtered Search Console report to a spreadsheet to compare pages or share the queries behind a page's traffic.

```diagram
type: flow
label: Download the report you are viewing
steps:
  - title: Run a detailed report
    description: Choose the date range and any device, country, or page filters.
  - title: Choose a table
    description: Download page gains and losses, or save the top queries for the current selection.
  - title: Open the CSV
    description: Use dates and filter columns to identify the report when comparing files.
```

## Choose a download

<Tabs>
<Tab title="Page changes">

1. Open **AISEO → Monitoring → Search Performance (GSC)**.
2. Run a **Detailed performance report** with **Page URL** empty.
3. Sort **Page gains and losses**, then select **Download page changes CSV**. The file includes all pages in the comparison in that order.

</Tab>
<Tab title="Queries">

1. Run a detailed report with your filters, or select **View queries** on a page in the comparison.
2. Open **Query gains and losses** and select **Download query changes CSV** to compare both periods. The file keeps the page filter when you started from a single page.
3. Use **Download queries CSV** in **Top Queries** for the current period's visible rows.

</Tab>
<Tab title="Daily, device and country results">

1. Expand the current period's daily, device or country table and select **Download CSV**.
2. Format **CTR (fraction)** as a percentage in your spreadsheet.
3. Check the segment before combining files. [Google AI performance](google-ai-search.md) is already counted in web traffic.

</Tab>
</Tabs>

<Accordion title="What does an empty metric mean?">

Google may omit a page from one of the comparison periods. An empty cell records a missing sample. The file uses `0` when Google reported zero.

</Accordion>

<Accordion title="Why is the download unavailable?">

Run the detailed report again if the saved report expired or changed. Downloads use the report saved for your administrator account and the current Search Console connection.

</Accordion>

[Connect a property and run a detailed report](search-console.md).

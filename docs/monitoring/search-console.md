# Google Search Console

See how Google Search users found your site. The dashboard shows clicks, impressions, average click-through rate, and average position.

[Check selected URLs once](one-time-inspection.md) or [monitor them over time](inspection-watchlist.md).

```diagram
type: flow
label: Read search performance
steps:
  - title: Match the property
    description: A URL-prefix property and a domain property have different identifiers. Copy the exact one from the account with access.
  - title: Authorize WordPress
    description: Register the displayed Redirect URI with the OAuth client and connect using the Google account for the property.
  - title: Choose a page to review
    description: Find pages with impressions and few clicks. Open the page in WordPress to review its SEO title and description.
```

## Connect a property

<Steps>
<Step title="Confirm property access">

Get access to the Google Search Console property. If ownership verification is required, start with [webmaster verification](/docs/features/webmaster-verification).

</Step>

<Step title="Register the callback">

1. Enable the Search Console API in your Google Cloud project and configure an OAuth web application.
2. In **AISEO → Settings → Connections → Google Search Console**, copy the **Redirect URI** into the client’s authorized redirect URIs.

</Step>

<Step title="Connect the property">

Enter the OAuth client ID and secret in AISEO. Match the property identifier to the one in Search Console.

| Property type | Example identifier |
| --- | --- |
| URL-prefix property | `https://example.com/` |
| Domain property | `sc-domain:example.com` |

Save, select **Connect Search Console**, and authorize the Google account that has property access.

</Step>

<Step title="Refresh the dashboard">

Open **AISEO → Monitoring → Search Performance (GSC)** and refresh the data.

</Step>
</Steps>

## Interpret the numbers

| Dashboard detail | How to compare it with Google |
| --- | --- |
| Reporting period | The site overview uses 28 days, ending two days before today in Google's Pacific time zone. |
| Freshness | A successful response is cached for six hours. |
| Top results | The top ten queries and top ten pages are ranked independently. Search Console can omit some rows. |

## Compare periods and filter traffic

<Steps>
<Step title="Choose a date range">

Open **Detailed performance report** and select **28 days** or **90 days**. Each compares with the immediately preceding period of the same length.

</Step>
<Step title="Filter the report">

Pick a device, enter a three-letter country code, or paste a published page's permalink. You can combine all three filters. Choose **Run report** to see totals and the queries for that selection.

</Step>
<Step title="Find what changed">

Compare clicks, impressions, CTR, and average position with the previous period. Open the device or country breakdown to see where that change came from. Submitted sitemaps show the whole property's last read dates, errors, and warnings.

</Step>
</Steps>

## Choose a search segment

<Tabs>
<Tab title="Web search">

Use **Web search (all)** to compare queries and pages. [Find lost clicks, overlapping queries and draft a source-backed edit](search-opportunities.md).

</Tab>
<Tab title="Google AI">

[Measure clicks and impressions from Google AI features](google-ai-search.md). These already contribute to web search totals.

</Tab>
<Tab title="Brand">

Choose **Branded searches** or **Non-branded searches** to compare demand for your name with other discovery traffic. Google requires an eligible top-level property with enough activity. Switch back to **Web search (all)** for individual queries.

</Tab>
</Tabs>

## See when traffic changed

<Tabs>
<Tab title="Clicks">

Open **Daily search trends** to compare clicks by day for the selected site or page. A change after a URL move or metadata edit gives you a date range to investigate.

</Tab>
<Tab title="Impressions">

Expand **Impressions** to see whether visibility changed over the same days. Both charts align Day 1 of each period and use the report's country and device filters. A gap marks a date Google omitted.

</Tab>
<Tab title="Exact values">

Open **Daily figures for the current period** or **Daily figures for the previous period** to read the dates, clicks, impressions, CTR and average position.

</Tab>
</Tabs>

<Accordion title="Why is part of the report unavailable?">

Google may return a partial report or omit rows for a small audience. The detailed report runs on demand and is stored for six hours for the administrator who requested it. The main dashboard keeps its own unfiltered overview.

</Accordion>

## Find pages that gained or lost traffic

<Steps>
<Step title="Run a site comparison">

Open **Detailed performance report**. Leave **Page URL** empty, choose a date range and any device or country filters, then select **Run report**.

</Step>
<Step title="Sort by the change you want to investigate">

In **Page gains and losses**, sort by click or impression gains and losses. Each period compares up to 500 page rows by default and 1,000 with the expanded sample. A dash means the page was missing from one or both samples. A reported zero is shown as `0`.

</Step>
<Step title="See a page's queries">

Select **View queries** on a published page you can edit. The query report uses the same dates, device, and country. Choose **Back to page changes** to return to the saved comparison.

<Accordion title="Which search terms changed?">

Open **Query gains and losses** on the site or page report. Start with the largest click changes, then check impressions to see whether visibility moved as well. The comparison includes up to 25 queries by default and 200 with the expanded sample. A dash marks a missing sample.

</Accordion>

</Step>
</Steps>

<Accordion title="What can I learn from a page losing clicks?">

- **Impressions also fell.** Check whether demand changed, whether the page moved, or whether Google still has the intended URL indexed.
- **Impressions stayed steady.** Review the queries for that page and see whether its title and description still match them.

</Accordion>

[Download the page comparison or query table as CSV](search-console-csv.md).

## Inspect a published URL

1. Open **URL Inspection**, paste a published page's permalink, and select **Inspect URL**.
2. Check Google's recorded index status, last crawl, and selected canonical where available.
3. Follow the Google Search Console link for the full inspection. Use Google Search Console for live testing or an indexing request.

## Schedule checks for priority pages

```diagram
type: flow
label: Check important URLs over time
steps:
  - title: Add a published permalink
    description: Choose a page inside the connected property that you have permission to edit.
  - title: Let WordPress run the check
    description: WordPress checks up to three eligible URLs per run. Each URL is checked at most daily.
  - title: Review the latest result
    description: Open Scheduled URL inspections in Monitoring for the most recent successful status and check time.
```

<Steps>
<Step title="Select the pages to watch">

In **Monitoring → Search Performance (GSC)**, open **Scheduled URL checks**. Paste a published permalink and select **Schedule check**. Watch up to 100 pages. Priority pages become eligible daily and other pages every two days. WordPress processes up to three due pages per hour, so long lists can take several days.

</Step>
<Step title="Check the result or remove a URL">

Open **Inspection details** or **Status changes and details** after WordPress Cron runs. Compare the declared and Google-selected canonical, crawl access and fetch status. A warning marks results older than three days. A failed check preserves the last successful result while it is available. Select **Remove** to stop checks for a page.

</Step>
</Steps>

<Accordion title="Why is a scheduled check pending or paused?">

WordPress Cron depends on site traffic unless your host runs it on a timer. Manual and scheduled checks share a limit of 16 requests per property per hour. Google can apply additional limits and AISEO pauses requests when Google signals a quota error. A page must stay published and editable by the administrator who added it. Changing the property or connection clears the list.

</Accordion>

## Review search snippets

<Steps>
<Step title="Choose a page">

Open **Pages to review**. The report checks pages with at least 50 impressions. Within the first 20 positions, it compares the page with at least five others in the same two-position range when they have 500 combined impressions. A page appears when its CTR is below 75% of the other pages’ combined rate. If there is too little comparable data, the report uses a 2% threshold.

</Step>

<Step title="Check what people searched for">

Run a detailed report with the page permalink. Compare the queries with the page's purpose and the title and description people may see.

</Step>

<Step title="Edit and track">

Select the page title to open its WordPress editor. Preview any wording changes and check the same page's performance in a later reporting window.

</Step>
</Steps>

<Accordion title="Why is the table empty after connecting?">

- **Authorization failed.** Compare the callback URLs character for character and check which Google account granted access.
- **Connected with no rows.** A property with little search activity can return an empty table.

</Accordion>

<Accordion title="Why didn't the report change after a refresh?">

If Google cannot return a complete report, AISEO keeps the last successful one until its cache expires. Verify the property identifier and the connected account, then select **Refresh Data** again.

</Accordion>

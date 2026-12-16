# Recover lost clicks and review competing pages

Find pages that lost clicks, see which searches they share, and use a real search phrase to improve an answer.

```diagram
type: flow
label: Investigate a traffic change
steps:
  - title: Find the loss
    description: Compare equal periods with the same country and device filters.
  - title: Check the cause
    description: Compare visibility, average position and click-through rate. Inspect related pages for different audiences.
  - title: Verify an edit
    description: Check the revised answer against a first-hand source and measure the page again after publication.
```

## Start a comparison

1. [Connect Search Console](search-console.md) and open **AISEO → Monitoring → Search Performance (GSC)**.
2. Choose **Detailed performance report → Web search (all)**. Leave the page blank.
3. Enable **Expand the sample** and select **Run report**.

The expanded report requests up to 1,000 pages and 200 queries per period. It can make up to six additional requests. Missing rows stay unknown.

## Choose the next check

<Tabs>
<Tab title="Fewer clicks">

Open **Recover lost clicks**. Each row compares impressions, click-through rate and average position. Start with a page that lost clicks while its position stayed steady. Review its search snippet.

</Tab>
<Tab title="Fewer impressions">

Check the [index status](search-console.md) and seasonality before changing the content. A holiday event page can lose visibility once the event is over.

</Tab>
<Tab title="Shared searches">

Open **Searches shared by multiple pages**. Expand a phrase to compare impressions for each URL. A change of leading URL can be useful when one page explains a product and another sells it.

</Tab>
</Tabs>

<Accordion title="What does the report leave out?">

The decline list requires three lost clicks, at least 50 previous impressions and at least 10 current impressions. For a sudden disappearance, check **Page gains and losses** and URL Inspection directly.

The overlap check examines up to 1,000 returned search and page pairs per period. Each pair needs ten impressions. Google can withhold low-volume queries. The plugin never combines or redirects pages automatically.

</Accordion>

## Draft a source-backed answer

<Steps>
<Step title="Pick a real search">

Select **View queries** next to a published page. Open **Improve an answer using a measured search** and choose a phrase that fits its purpose.

</Step>
<Step title="Choose what to share">

Review the passage. Add verified evidence and the source URL. Remove any sensitive text before approving the request. The configured AI provider receives those three fields and the selected phrase. Charges may apply.

</Step>
<Step title="Compare and edit">

Select **Draft changes for review**. Read the suggested changes next to the original. Verify claims against the source and edit the draft before copying it into the WordPress editor.

</Step>
</Steps>

<Accordion title="How can I tell whether the edit helped?">

Save the original dates and filters using the [CSV export](search-console-csv.md). Compare another full period and inspect **Recent SEO changes on this page** alongside the trend. A timing match alone cannot prove an edit caused a change.

</Accordion>

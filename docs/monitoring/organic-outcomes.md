# Compare organic conversions and page speed

Open **AISEO → AI visibility & results → Conversions & speed**. Use these optional read-only checks to find landing pages that deserve a closer look.

```diagram
type: flow
label: Investigate a page losing sales or leads
steps:
  - title: Compare organic visits
    description: Look at sessions, key events and revenue for the same landing path over two periods.
  - title: Check field data
    description: Test the page and other URLs using the same template for real mobile experience data.
  - title: Review changes
    description: Compare Search Console trends and site edits before deciding what to fix.
```

## Choose a report

<Tabs>
<Tab title="GA4 landing pages">

<Steps>
<Step title="Authorize one report">

Use the numeric GA4 property ID and a short-lived OAuth access token with the [analytics.readonly scope](https://developers.google.com/analytics/devguides/reporting/data/v1/rest/v1beta/properties/runReport). A tracking ID beginning with G- cannot authorize this report.

</Step>
<Step title="Read both periods">

Confirm the two Google Analytics requests and select **Read GA4 results**. The report compares the last 28 complete days with the preceding 28 in the property’s timezone. Changes appear in parentheses.

</Step>
<Step title="Check the landing page">

If sessions held steady but purchases fell, check the checkout flow and analytics configuration. If organic sessions also fell, review the page in [Search Console](search-console.md).

</Step>
</Steps>

</Tab>
<Tab title="Mobile Core Web Vitals">

1. Enter an eligible public URL and a [Chrome UX Report API key](https://developer.chrome.com/docs/crux/api).
2. Confirm sending the URL to Google and select **Check field data**.
3. Repeat for other pages using the same template. Compare the collection dates before drawing conclusions.

| Mobile metric | Good at the 75th percentile |
| --- | --- |
| Largest Contentful Paint | Up to 2,500 ms |
| Interaction to Next Paint | Up to 200 ms |
| Cumulative Layout Shift | Up to 0.1 |

These are [field measurements](https://developers.google.com/search/docs/appearance/core-web-vitals) from real mobile visits. Each row covers one URL. A single result cannot represent every page in the template.

</Tab>
</Tabs>

<Accordion title="Why are some values missing?">

GA4 returns the top 100 organic landing paths for each period. Thresholds, permissions and sampling may limit the data. A missing row does not establish zero visits or sales.

Google may have too few observations for a URL or metric. Try another established page. The plugin keeps absent field data separate from measured zeros.

</Accordion>

<Accordion title="Will this add tracking or save my credentials?">

These reports add no tracking script. Credentials are used for the request and excluded from saved reports. Use an HTTPS admin connection.

Your GA4 report expires after one day. The latest 30 field results are shared with other SEO settings administrators. **Manage saved data** deletes those results and other shared visibility reports.

</Accordion>

[Review AI referrals and citations](ai-visibility.md).

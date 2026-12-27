---
title: "Google index column"
description: "See saved Google Search Console inspections in the WordPress posts and pages lists."
---

# Google index column

See the latest saved background inspection while reviewing posts and pages. Opening the list uses the local cache and spends no Google API quota.

```diagram
type: flow
label: From selected pages to a saved Google index status
numbered: true
steps:
  - title: Choose public pages
    description: Connect the right Search Console property and select published content you can edit.
  - title: Run a background check
    description: Use the one-time bulk action or add pages to the recurring watchlist.
  - title: Review the last result
    description: Open Screen Options to show the Google index column and check the result date.
```

<Steps>
<Step title="Enable the column">

As a WordPress administrator, [connect Search Console](search-console.md). Open **Posts → All Posts** or **Pages → All Pages**, then choose **Screen Options → Google index**.

</Step>
<Step title="Check selected pages">

Choose [Check Search Console index status once](one-time-inspection.md) from **Bulk actions**, or use the [watchlist](inspection-watchlist.md) for recurring checks.

</Step>
<Step title="Read the checked date">

After the background job runs, reload the list to see Google's saved coverage and the **Checked** date. Open **AISEO → Monitoring → Search Performance (GSC)**, then **Scheduled URL checks**, for crawl and canonical details.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What do Index and Google index show?">

**Index** shows the site's own indexing directive. **Google index** shows the coverage state Google returned on the checked date. Use the [Google URL Inspection API guide](https://developers.google.com/webmaster-tools/v1/urlInspection.index/inspect) for the distinction between Google's recorded result and a live test.

</Accordion>
<Accordion title="Why is there no saved result?">

The column shows completed background checks for the current property and permalink. A result can be absent while a check is queued, after a URL or property changes, or after a one-time result expires. Manual inspections remain in **Monitoring**.

</Accordion>
<Accordion title="What if the result is stale or the last attempt failed?">

After three days, the column marks the saved check as stale. If a later attempt failed, the column keeps the last successful result and date. Queue another one-time check or wait for the next recurring check.

</Accordion>
</AccordionGroup>

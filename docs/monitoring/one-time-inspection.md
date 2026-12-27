# One-time Search Console URL checks

Check how Google reports the index status of several URLs after an update or migration. Each selection runs once in the background and appears under **Scheduled URL checks**.

```diagram
type: flow
label: Check selected URLs once
numbered: true
steps:
  - title: Select published content
    description: Choose posts or pages covered by your connected Search Console property.
  - title: Queue a one-time check
    description: WordPress runs a few checks per hour using the shared inspection quota.
  - title: Review the status
    description: Open each result to compare coverage, crawl access, and canonical URLs.
```

<Steps>
<Step title="Connect the site property">

As a WordPress administrator, [connect Search Console](search-console.md) to a property that covers the URLs you want to inspect.

</Step>
<Step title="Queue the selection">

Open **Posts** or **Pages**, select your published entries, and choose **Check Search Console index status once** under **Bulk actions**. Click **Apply**.

</Step>
<Step title="Open the results">

Click **View scheduled checks** in the confirmation. Wait for WordPress to run the batch, then expand **Inspection details** on a row to see the returned values.

To see the saved status while editing your posts or pages, enable the [Google index column](google-index-column.md).

</Step>
</Steps>

<Tabs>
<Tab title="One-time check">

Use this for a snapshot across a set of pages. Results stay on the list for up to a week. Select the pages again when you want another snapshot.

</Tab>
<Tab title="Recurring watchlist">

Use the [inspection watchlist](inspection-watchlist.md) to follow pages over time. A one-time selection skips pages that already have an active schedule.

</Tab>
</Tabs>

<AccordionGroup>
<Accordion title="Why was a page skipped?">

Drafts, password-protected pages, pages outside the property, and pages you cannot edit are ineligible. WordPress also skips already queued pages and stops adding new entries when the shared list reaches 100.

</Accordion>
<Accordion title="Why is a check still queued?">

WordPress runs up to three due checks per hour across the shared list. Cron delays or a quota pause can postpone a check. If a request already reached Google and failed, select the page again when you are ready to retry.

If a page becomes private or the person who scheduled it loses access, WordPress skips the request. Remove an obsolete entry from **Scheduled URL checks**.

</Accordion>
<Accordion title="Does this submit the URL for indexing?">

The [URL Inspection API](https://developers.google.com/webmaster-tools/v1/urlInspection.index/inspect) returns Google's recorded index status. Use the **Last successful result** to see when the plugin retrieved it. Check the live URL or request indexing in Search Console itself.

</Accordion>
</AccordionGroup>

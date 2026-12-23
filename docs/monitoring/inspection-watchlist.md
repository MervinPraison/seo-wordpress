# Search Console inspection watchlist

Schedule Google URL Inspection checks for several published posts at once. See how Google reports their index status and canonical URL after a site migration or a large edit.

For a single pass across your selection, use [one-time URL Inspection checks](one-time-inspection.md).

```diagram
type: flow
label: Inspect selected pages in the background
numbered: true
steps:
  - title: Select your pages
    description: Choose published posts or pages on a connected Search Console property.
  - title: Add to the watchlist
    description: Save the selection in WordPress. The existing inspection queue handles Google's requests.
  - title: Review the results
    description: Open Scheduled URL checks to see the latest status and changes.
```

<Steps>
<Step title="Connect Search Console">

[Connect the property](search-console.md) as a WordPress administrator. The property must cover the selected permalinks.

</Step>
<Step title="Add several posts">

Open the WordPress **Posts** or **Pages** list and select the published entries you want to monitor. Choose **Add to Search Console inspection watchlist** under **Bulk actions**, then click **Apply**.

</Step>
<Step title="Review the watchlist">

Click **View the watchlist** in the confirmation or open **AISEO → Monitoring → Search Performance (GSC)** and find **Scheduled URL checks**. Wait for WordPress to run the first check.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why were some selections skipped?">

| Selection | What to check |
| --- | --- |
| Already watched | The existing schedule is kept. |
| Draft, protected URL, or outside the property | Choose a public published URL within the connected property that you can edit. |
| The list has 100 watched URLs | Remove entries before adding more. |

</Accordion>
<Accordion title="When do inspections run?">

WordPress processes a small batch at a time and follows the same quota as manual inspections. Bulk additions use the standard interval of about two days after their first check. Use the single-URL form to prioritize a page for daily checks.

</Accordion>
<Accordion title="What happens after a page or its permissions change?">

WordPress checks the page and the administrator's access again before each request. If the page becomes private or protected, the check is skipped. If the permalink changes during a batch, the next run can pick up the new URL.

</Accordion>
</AccordionGroup>

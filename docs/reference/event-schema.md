# Event schema

Use Event for a page about a scheduled, in-person event. The plugin emits a scheduled event and an offline attendance mode, so check that these accurately describe the listing.

## Verify an in-person event

```diagram
type: flow
label: "Event schema. Verify an in-person event"
steps:
  - title: Set the event type
    description: Use a listing for a scheduled event at a physical venue.
  - title: Enter the event details
    description: Set the actual start and location to match the attendee-facing text.
  - title: Check the graph
    description: Inspect the timezone offset in startDate and the location name after updating.
```

## Publish the event details

<Steps>
<Step title="Select Event">

Edit the page, open the SEO **Schema** panel, and select **Event**.

</Step>
<Step title="Enter the date and venue">

Enter **Event start** in the timezone shown in **Settings → General**. Set **Event location** and check that the visible listing agrees with both fields.

</Step>
<Step title="Check the public listing">

Save and inspect the rendered JSON-LD. Compare the full `startDate`, including the timezone offset, and `location.name` with the attendee-facing details.

</Step>
</Steps>

Check both fallback values before sharing the event.

- A missing start can fall back to the publication time.
- A missing location can fall back to the organization name.

Enter the actual date and venue, even for events hosted at your own premises. To inspect the output, see [schema previews](../editor/schema.md).

<Accordion title="How do daylight saving changes affect my event?">

Choose a city in **Settings → General** to apply the correct offset for the event date. For example, 18:00 in London is 18:00 UTC in January and 17:00 UTC in July.

Imported dates without a time stay date-only. An explicit offset takes precedence over the site timezone. Invalid dates and skipped spring-forward hours omit Event markup until you correct them.

</Accordion>

<Accordion title="Why does the date match the article publication time?">

An empty event start can fall back to the publication time. Enter the real start, save, and compare the public JSON-LD with the visible listing.

</Accordion>

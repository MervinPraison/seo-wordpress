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

Set **Event start** and **Event location**. Write the same date and venue in the visible listing. Add the event name, description, and featured image.

</Step>
<Step title="Check the public listing">

Save and inspect the rendered JSON-LD. Compare the full `startDate`, including the timezone offset, and `location.name` with the attendee-facing details.

</Step>
</Steps>

An empty start can fall back to the publication time and an empty location can fall back to the organization name. Enter the event's actual details even when it takes place at your own venue. See [schema previews](../editor/schema.md).

<Accordion title="Why does the date match the article publication time?">

An empty event start can fall back to the publication time. Enter the real start, save, and compare the public JSON-LD with the visible listing.

</Accordion>

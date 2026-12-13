# Event schema

Use Event for a page about a scheduled, in-person event. The plugin emits a scheduled event and an offline attendance mode, so check that these accurately describe the listing.

1. Edit the page, open the SEO **Schema** panel, and select **Event**.
2. Set **Event start** and **Event location**. Write the same date and venue in the visible listing. Add the event name, description, and featured image.
3. Save and inspect the rendered JSON-LD. Compare the full `startDate`, including the timezone offset, and `location.name` with the attendee-facing details.

An empty start can fall back to the publication time and an empty location can fall back to the organization name. Enter the event's actual details even when it takes place at your own venue. See [schema previews](../editor/schema.md).

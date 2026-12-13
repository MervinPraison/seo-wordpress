# Google Search Console

See how Google Search users found your site. The dashboard shows clicks, impressions, average click-through rate, and average position.

```diagram
type: flow
label: Read search performance
steps:
  - title: Match the property
    description: A URL-prefix property and a domain property have different identifiers. Copy the exact one from the account with access.
  - title: Authorize WordPress
    description: Register the displayed Redirect URI with the OAuth client and connect using the Google account for the property.
  - title: Review the two tables
    description: Top pages and top queries are ranked independently over the report period. Open Search Console to filter a query by page.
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
| Reporting period | Use the same property and 28-day window, ending two days before today. |
| Freshness | A successful response is cached for six hours. |
| Top results | The top ten queries and top ten pages are ranked independently. To filter queries for one page, open Search Console. |

<Accordion title="Why is the table empty after connecting?">

- **Authorization failed.** Compare the callback URLs character for character and check which Google account granted access.
- **Connected with no rows.** A property with little search activity can return an empty table.

</Accordion>

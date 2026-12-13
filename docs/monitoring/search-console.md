# Google Search Console

See how Google Search users found your site. The dashboard reports clicks, impressions, average click-through rate, and average position from Search Analytics. Two separate tables show up to ten top queries and ten top pages.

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

Enable the Search Console API in your Google Cloud project and configure an OAuth web application. In **AISEO → Settings → Connections → Google Search Console**, copy the displayed **Redirect URI** into the client's authorized redirect URIs.

</Step>

<Step title="Connect the property">

Enter your OAuth client ID, secret, and property in AISEO. Match Google's identifier exactly, such as `https://example.com/` for a URL-prefix property or `sc-domain:example.com` for a domain property. Save, select **Connect Search Console**, and authorize the account with property access.

</Step>

<Step title="Refresh the dashboard">

Open **AISEO → Monitoring → Search Performance (GSC)** and refresh the data.

</Step>
</Steps>

## Interpret the numbers

The report requests a 28-day period ending two days before today and caches a successful response for six hours. Match the property and dates when comparing with Google's interface. Pages and queries are ranked independently. Use Search Console itself to filter queries for one specific page.

<Accordion title="Why is the table empty after connecting?">

If authorization fails, compare the callback URL character for character and check which Google account granted access. A connected property with little search activity can legitimately return an empty table.

</Accordion>

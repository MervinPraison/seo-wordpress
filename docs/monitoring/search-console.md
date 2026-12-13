# Google Search Console

See how Google Search users found your site. The dashboard reports clicks, impressions, average click-through rate, and average position from Search Analytics. Two separate tables show up to ten top queries and ten top pages.

```diagram
type: flow
steps:
  - title: Verify the property
    note: Google Search Console
    description: Use an account with access to the property.
  - title: Authorize the site
    note: WordPress settings
    description: Connect your OAuth client with read-only access.
  - title: Review performance
    note: Monitoring
    description: Refresh the summary and inspect top queries and pages.
```

## Connect a property

1. Get access to the Google Search Console property. If ownership verification is required, start with [webmaster verification](/docs/features/webmaster-verification).
2. Enable the Search Console API in your Google Cloud project and configure an OAuth web application. In **AISEO → Settings → Connections → Google Search Console**, copy the displayed **Redirect URI** into the client's authorized redirect URIs.
3. Enter your OAuth client ID, secret, and property in AISEO. Match Google's identifier exactly, such as `https://example.com/` for a URL-prefix property or `sc-domain:example.com` for a domain property. Save, select **Connect Search Console**, and authorize the account with property access.
4. Open **AISEO → Monitoring → Search Performance (GSC)** and refresh the data.

## Interpret the numbers

The report requests a 28-day period ending two days before today and caches a successful response for six hours. Match the property and dates when comparing with Google's interface. Pages and queries are ranked independently. Use Search Console itself to filter queries for one specific page.

If authorization fails, compare the callback URL character for character and check which Google account granted access. A connected property with little search activity can legitimately return an empty table.

# Search positions and keyword rank history

Use [Google Search Console](/docs/monitoring/search-console) for average position across recorded impressions. Use an optional DataForSEO connection for a single Google organic rank lookup in a specific market.

```diagram
type: graph
label: Understand position data
direction: LR
nodes:
  - title: Choose a data source
    description: Choose average position over a reporting period or a snapshot for one phrase and country.
    id: n0
  - title: Search Console
    description: Use the connected property's average position across impressions in the report window for measured search performance.
    id: n1
  - title: Organic rank snapshot
    description: A confirmed DataForSEO lookup measures the position in the returned organic results and stores it in local rank history.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Measure a keyword

<Steps>
<Step title="Connect the provider">

In **AISEO → Settings → Connections → Keyword rank provider**, enter your DataForSEO login email and API password and save. The plugin stores the credentials encrypted. Remove them from the same screen when you want to disconnect.

</Step>
<Step title="Confirm a lookup">

Run the command with a WordPress administrator account. Each confirmed lookup can incur a DataForSEO charge. The request sends the search phrase and selected country for English desktop results with a requested depth of 10. Available locations are `AU`, `CA`, `UK` and `US`.

```sh
wp aiseo rank track "summer wildflowers" --location=UK --confirm-cost --user=admin
```

For a specific published page, add `--post-id=123`. The site-wide check picks the highest matching organic rank from the public site. The post-specific check matches the post's local canonical URL.

</Step>
<Step title="Read local history">

```sh
wp aiseo rank list
wp aiseo rank history "summer wildflowers" --location=UK
```

</Step>
</Steps>

<Accordion title="Why is there no new rank record?">

History contains successful organic matches. A lookup can return no match in its search depth, or the provider request can fail. Check the provider's task history before repeating an unsuccessful call. Existing history remains available after disconnecting.

Search Console reports aggregate performance separately. Connecting it does not populate the rank-history table, and a search on one device can show a different position.

</Accordion>

<Accordion title="How do I run this through REST?">

Authenticate as a WordPress administrator and send a `POST` to `/wp-json/aiseo/v1/rank/track` with `keyword`, an optional `post_id` and `location`, and `confirm_cost` set to `true`. Read history with `GET /wp-json/aiseo/v1/rank/history/<keyword>` and optionally filter it with `?location=UK`.

</Accordion>

For changes you can make on the page itself, compare [on-page SEO](/docs/monitoring/competitor-analysis) or inspect a [per-post report](/docs/integrations/post-report).

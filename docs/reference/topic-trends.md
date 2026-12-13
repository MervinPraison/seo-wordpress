# Topic trends and seasonal ideas

A publisher preparing a seasonal calendar can ask the configured AI provider for possible angles in a niche or for a seasonal interpretation of one phrase. These tools generate editorial hypotheses from prompts. They have no live search-volume feed.

<Tabs>
<Tab title="Explore a niche">

```bash
wp aiseo content trending "UK garden wildlife" --timeframe=month --count=5 --format=json
```

Review the suggested topics, audiences, and reasons. Check dates and local relevance before assigning an article.

</Tab>
<Tab title="Explore a phrase">

```bash
wp aiseo keyword trends "winter bird count" --format=json
```

Inspect the suggested seasonality and peak months. Compare them with your own past coverage or observed demand.

</Tab>
</Tabs>

Once you have a supported idea, create a [content brief](../content/content-briefs.md). Use [Google Search Console](../monitoring/search-console.md) to see the queries that actually received impressions for your property.

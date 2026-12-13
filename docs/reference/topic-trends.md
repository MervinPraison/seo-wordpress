# Topic trends and seasonal ideas

A publisher preparing a seasonal calendar can ask the configured AI provider for possible angles in a niche or for a seasonal interpretation of one phrase. These tools generate editorial hypotheses from prompts. They have no live search-volume feed.

## Choose a seasonal research angle

```diagram
type: graph
label: "Topic trends and seasonal ideas. Choose a seasonal research angle"
direction: LR
nodes:
  - id: topic
    title: Choose a seasonal research angle
    description: How should I interpret a proposed peak month? Treat the month as an AI-generated hypothesis.
  - id: choice1
    title: Explore a niche
    description: Request possible timely topics for a niche and a timeframe.
  - id: choice2
    title: Explore a phrase
    description: Ask for a seasonal interpretation of a specific keyword.
  - id: choice3
    title: Check the hypothesis
    description: Compare proposed timing with actual coverage, local context and observed demand.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Run a seasonal query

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

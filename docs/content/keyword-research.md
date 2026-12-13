---
title: "AI keyword research"
description: "Start with one phrase and ask your provider for related topics to explore."
---

# AI keyword research

Start with one phrase and ask your provider for related topics to explore.

## Evaluate a suggested keyword

```diagram
type: graph
label: "AI keyword research. Evaluate a suggested keyword"
direction: LR
nodes:
  - id: topic
    title: Evaluate a suggested keyword
    description: Does a suggested keyword have measured search volume? The dashboard generates related phrases using your provider.
  - id: choice1
    title: One clear intent
    description: Choose a phrase you can answer fully with the available article.
  - id: choice2
    title: Related wording
    description: Keep closely related variants together when they express the same need.
  - id: choice3
    title: Measured demand
    description: Look at Search Console for queries that received impressions for your property.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Start with a seed phrase

Open **AISEO → Advanced → Keyword Research** with settings access and an AI provider configured. Enter a seed phrase and choose **Research Keyword**. For example, from “urban wildflowers” you might look for phrases about pavement plants or seasonal identification.

Read the suggestions in context. Select one you can answer with your own article, then add it as the [focus keyword](/docs/editor/focus-keywords). If your provider is unavailable, manual keyword entry and the editor's checks continue to work.

The suggestions come from your provider. To evaluate actual impressions and clicks, use a connected Google Search Console property and review queries that already bring traffic to your site.

<Accordion title="Does a suggested keyword have measured search volume?">

The dashboard generates related phrases using your provider. For evidence from your site, inspect impressions and clicks for actual queries in Search Console.

</Accordion>

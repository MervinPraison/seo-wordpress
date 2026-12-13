# Keyword intent and difficulty estimates

Explore whether a phrase suggests a question, a buying decision, or a narrower article. These [WP-CLI](../integrations/wp-cli.md) tools require a working [AI provider](../integrations/ai-providers.md).

## Choose a research question

```diagram
type: graph
label: "Keyword intent and difficulty estimates. Choose a research question"
direction: LR
nodes:
  - id: topic
    title: Choose a research question
    description: Where do I find a measured search volume or cost per click? These commands return provider-generated ideas and estimates.
  - id: choice1
    title: Related phrases
    description: Ask which variants and audience needs could fit the seed phrase.
  - id: choice2
    title: Reader questions
    description: Explore what readers might ask before choosing the focus of a guide.
  - id: choice3
    title: Editorial difficulty
    description: Inspect the provider's estimate and weigh it against your own expertise and material.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Run the matching command

| Question to explore | Command |
|---|---|
| What related phrases and intents might fit? | `wp aiseo keyword suggestions "coastal walks" --format=json` |
| What would readers ask about that topic? | `wp aiseo keyword questions "coastal walks" --format=json` |
| Why might this phrase be hard to cover well? | `wp aiseo keyword difficulty "coastal walks" --format=json` |

The difficulty response identifies its source as `ai_estimate`. A difficulty label is an editorial opinion based on the phrase. Search volume and cost per click are unavailable from this tool. Review the actual page, audience, and coverage you can provide before choosing a [focus keyword](../editor/focus-keywords.md).

<Accordion title="Where do I find a measured search volume or cost per click?">

These commands return provider-generated ideas and estimates. The difficulty result identifies its source as ai_estimate, and it supplies neither measured search volume nor cost per click.

</Accordion>

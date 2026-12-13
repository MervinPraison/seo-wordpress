# Keyword intent and difficulty estimates

Explore whether a phrase suggests a question, a buying decision, or a narrower article. These [WP-CLI](../integrations/wp-cli.md) tools require a working [AI provider](../integrations/ai-providers.md).

| Question to explore | Command |
|---|---|
| What related phrases and intents might fit? | `wp aiseo keyword suggestions "coastal walks" --format=json` |
| What would readers ask about that topic? | `wp aiseo keyword questions "coastal walks" --format=json` |
| Why might this phrase be hard to cover well? | `wp aiseo keyword difficulty "coastal walks" --format=json` |

The difficulty response identifies its source as `ai_estimate`. A difficulty label is an editorial opinion based on the phrase. Search volume and cost per click are unavailable from this tool. Review the actual page, audience, and coverage you can provide before choosing a [focus keyword](../editor/focus-keywords.md).

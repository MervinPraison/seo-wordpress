# Rules for individual AI crawlers

Publish `robots.txt` rules for specific AI user agents. Select a crawler according to its purpose. A provider can operate separate agents for search discovery and model training.

```diagram
type: graph
label: Crawler policy
direction: LR
nodes:
  - title: Choose a rule
    description: Decide which named user agents should be asked to stay off the site.
    id: n0
  - title: Training crawler
    description: Select GPTBot if your policy restricts this crawler. Inspect its own User-agent block after saving.
    id: n1
  - title: Search crawler
    description: Choose separately whether OAI-SearchBot may visit for search discovery. Review the exact agent name before saving.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Publish your crawler rules

<Steps>
<Step title="Find search appearance">

Open **AISEO → Settings → Search Appearance → Search appearance**.

</Step>

<Step title="Select named crawlers">

Enable **Block known AI training crawlers in robots.txt**. Under **AI crawlers to block**, tick the user agents to which your policy applies and save.

</Step>

<Step title="Check the public rules">

Visit the public `/robots.txt` and search for each selected name. Each blocked user agent gets a `Disallow: /` rule.

</Step>
</Steps>

For example, review GPTBot and OAI-SearchBot independently when deciding how OpenAI crawlers may use the site. These rules communicate instructions to crawlers that honor robots.txt. Continue using WordPress access controls for private material.

<Accordion title="Why does the public robots.txt look unchanged?">

If the live file fails to reflect saved choices, check whether the web server serves a physical robots.txt ahead of WordPress and whether an edge cache retains the old response.

</Accordion>

To express preferences by purpose, see [Content-Signal](/docs/integrations/content-signal).

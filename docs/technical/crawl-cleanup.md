# Crawl cleanup

Choose which optional WordPress discovery tags, headers and scripts your site publishes. The switches start off, so you can change a single behavior and check the result.

```diagram
type: graph
label: Choose a WordPress discovery feature to clean up
direction: LR
nodes:
  - id: rendered-output
    title: Rendered output
    description: Enable one cleanup switch at a time and test the part of the site that uses it.
  - id: shortlinks
    title: Shortlinks
    description: Inspect both page source and response headers for the short version of the post link.
  - id: rest-discovery
    title: REST discovery
    description: The switch removes discovery links. A client that knows the API address can still use it.
  - id: oembed
    title: oEmbed
    description: Check embedded content on a representative page after changing oEmbed discovery.
edges:
  - from: rendered-output
    to: shortlinks
  - from: rendered-output
    to: rest-discovery
  - from: rendered-output
    to: oembed
```

<Steps>
<Step title="Find crawl cleanup">

Open **AISEO → Settings → Search Appearance → Crawl cleanup**.

</Step>
<Step title="Test shortlink removal">

For example, enable **Remove shortlink tags and headers** and save. Open a published post's source and look for the `rel="shortlink"` entry. Check the response headers as well if your theme or host has supplied one.

</Step>
<Step title="Check related output">

Compare the same post's canonical and ordinary links. Other independent switches cover RSD, Windows Live Writer, generator tags, emoji, oEmbed and REST discovery.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Will removing REST discovery disable the API?">

The REST setting removes **discovery links**. Applications that already know the API address can still use it. Check embedded content before enabling oEmbed cleanup. The comment-reply switch redirects `replytocom` parameters when threaded comments are off, preserving normal threaded replies when enabled.

</Accordion>
</AccordionGroup>

[Short taxonomy URLs](taxonomy-urls.md) uses a separate control in this section.

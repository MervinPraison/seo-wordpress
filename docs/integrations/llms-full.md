# Extended excerpts at llms-full.txt

Publish a single Markdown document with longer excerpts from eligible articles. Each excerpt draws roughly 120 words or fewer from the converted article body.

```diagram
type: flow
label: Build extended excerpts
steps:
  - title: Select articles
    description: Start with the short index. The extended document shares its enabled post types and item limits.
  - title: Convert the body
    description: The plugin converts each eligible article body and includes a sample of roughly 120 words.
  - title: Check an excerpt
    description: Find a familiar article under Full excerpts and compare the sample against the published body.
```

## Publish and check excerpts

<Steps>
<Step title="Enable the index">

Enable [llms.txt](/docs/integrations/llms-txt) in **AISEO → Settings → General & AI → Features**.

</Step>

<Step title="Choose longer excerpts">

Select **Also publish llms-full.txt with longer excerpts**, then save.

</Step>

<Step title="Compare a sample">

Open `/llms-full.txt` below the site's home URL. Search for **Full excerpts**, find a familiar article, and compare the sample with its published text.

</Step>
</Steps>

<Accordion title="Why does the file contain so little text?">

The extended document is off by default. It uses the short index’s post types, item limits, and visibility checks, including the exclusion of [retired posts](../technical/post-redirect.md) set to 410.

If a sample is unexpectedly short, compare the article body with its excerpt and check its indexing settings.

</Accordion>

Use a [Markdown twin](/docs/integrations/markdown-twins) when a client needs an individual article's body.

# Extended excerpts at llms-full.txt

Offer assistants more context than the short index by publishing a single Markdown document with excerpts from eligible articles. An excerpt is drawn from the converted article body and is limited to roughly 120 words per item.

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

This option is off by default and depends on the short index. Both documents use the same post-type selection, item limits, and visibility checks. If the public file is unexpectedly short, check the body of the selected article and its indexing settings.

</Accordion>

Use a [Markdown twin](/docs/integrations/markdown-twins) when a client needs an individual article's body.

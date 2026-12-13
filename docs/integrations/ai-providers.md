# Connect an AI provider

You can edit metadata, publish sitemaps, and manage redirects without a provider. Connect one to draft titles, descriptions, articles, and image descriptions. The selected provider receives the content needed for the task and may charge for usage.

```diagram
type: graph
label: AI connection
direction: LR
nodes:
  - title: Choose a provider
    description: Check which connection WordPress already has before entering credentials in AISEO.
    id: n0
  - title: WordPress connector
    description: On WordPress 7.0 or later, a ready supported connector takes priority. Test the selected model on a post.
    id: n1
  - title: Direct API key
    description: Configure a direct OpenAI connection in API Settings. Use an existing post to test a description before saving.
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Choose a connection

<Tabs>
<Tab title="WordPress connector">

On WordPress 7.0 or later with a supported AI Connector, configure your provider under **Settings → Connectors**. In **AISEO → Settings → General & AI → API Settings**, check the connector status.

</Tab>
<Tab title="Direct OpenAI access">

Enter your OpenAI API key in **API Settings**, choose the available model and save. The saved key is stored encrypted on the site.

</Tab>
</Tabs>

A ready WordPress connector takes priority.

<Accordion title="What does a successful text draft verify?">

The model must support the operation you request. A successful text draft establishes that text generation works. Image understanding requires file or vision support for the image itself to be analyzed. Review generated alt text against the actual image.

</Accordion>

## Check the connection

Open an existing post and generate a description. Read the draft before saving it. If the action is unavailable, check whether WordPress site policy permits AI, the provider has credentials, and the model supports the request. For rate limits and repeated failures, see [Performance controls](/docs/management/performance).

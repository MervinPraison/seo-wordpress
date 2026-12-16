# Connect an AI provider

Connect a provider to draft titles, descriptions, articles, and image descriptions. Editing metadata, publishing sitemaps, and managing redirects work independently.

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

The selected provider receives the content needed for generation and may charge for usage. A ready WordPress connector takes priority.

<Tabs>
<Tab title="WordPress connector">

On WordPress 7.0 or later with a supported AI Connector, configure your provider under **Settings → Connectors**. In **AISEO → Settings → General & AI → API Settings**, check the connector status.

</Tab>
<Tab title="Direct OpenAI access">

Enter your OpenAI API key in **API Settings**, choose the available model and save. The saved key is stored encrypted on the site.

</Tab>
</Tabs>

<Accordion title="What does a successful text draft verify?">

A description draft verifies text generation.

Image analysis requires a model with file or vision support. Compare generated alt text with the actual image.

</Accordion>

<Accordion title="Why did a credential fail to save?">

New OpenAI, Search Console and DataForSEO credentials use authenticated encryption. Check that PHP supports AES-256-GCM and that WordPress can save options. A failed encryption attempt preserves the previous credential.

Older saved values remain readable with their original key. Re-enter a credential to upgrade its storage. Back up the encryption key securely before moving the site. If configured, keep the same `AISEO_ENCRYPTION_KEY` across servers. Otherwise the key lives in the WordPress database, so anyone with a database backup may also have the key.

</Accordion>

## Check the connection

1. Open an existing post and generate a description.
2. Read the draft before saving it.

If generation is unavailable, check the WordPress AI policy, provider credentials, and model capabilities. For repeated failures, see [Performance controls](/docs/management/performance).

# Connect an AI provider

You can edit metadata, publish sitemaps, and manage redirects without a provider. Connect one to draft titles, descriptions, articles, and image descriptions. The selected provider receives the content needed for the task and may charge for usage.

## Choose a connection

| Installation | Where to configure generation |
| --- | --- |
| WordPress 7.0+ with a supported AI Connector | Configure your provider under **Settings → Connectors**. In **AISEO → Settings → General & AI → API Settings**, check the connector status. |
| Direct OpenAI access | Enter your OpenAI API key in **API Settings**, choose the available model and save. The saved key is stored encrypted on the site. |

A ready WordPress connector takes priority. The model must support the operation you request. A successful text draft establishes that text generation works. Image understanding requires file or vision support for the image itself to be analyzed. Review generated alt text against the actual image.

## Check the connection

Open an existing post and generate a description. Read the draft before saving it. If the action is unavailable, check whether WordPress site policy permits AI, the provider has credentials, and the model supports the request. For rate limits and repeated failures, see [Performance controls](/docs/management/performance).

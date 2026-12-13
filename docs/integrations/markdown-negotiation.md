# Request Markdown at the article URL

Experimental content negotiation lets a client ask for Markdown at the original article permalink using the HTTP `Accept` header. Use this on an origin whose hosting and cache rules distinguish representations. Sites sharing one cached HTML response across visitors can use [separate Markdown URLs](/docs/integrations/markdown-twins).

```diagram
type: graph
label: One URL, two formats
direction: LR
nodes:
  - title: Article URL
    description: Request the same eligible published article through your normal public hostname to include any CDN.
    id: n0
  - title: Markdown request
    description: 'Send Accept: text/markdown. Check the Markdown content type, Vary: Accept and private/no-store policy.'
    id: n1
  - title: HTML request
    description: 'Send Accept: text/html to the same address. Repeat in reverse order to check whether a cache mixed the representations.'
    id: n2
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
```

## Test negotiation on a published article

<Steps>
<Step title="Find the advanced setting">

In **Advanced** mode, open **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**.

</Step>

<Step title="Enable negotiation">

Enable **Same-URL Accept: text/markdown negotiation (Experimental)** and save.

</Step>

<Step title="Try each representation">

Request the same eligible published article twice. Substitute your actual permalink.

</Step>
</Steps>

```sh
curl -sS -D - -o /dev/null -H 'Accept: text/markdown' https://example.com/guides/flowers/
curl -sS -D - -o /dev/null -H 'Accept: text/html' https://example.com/guides/flowers/
```

The Markdown response should have a Markdown content type, `Vary: Accept`, and a private/no-store cache policy. The HTML request should return HTML. Test both orders through your normal public hostname to include any CDN.

<Accordion title="What if the CDN returns the wrong format?">

If either request returns the other representation, disable negotiation, purge that URL from the shared cache, and use twins.

</Accordion>

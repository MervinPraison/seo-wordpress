# Request Markdown at the article URL

Let a client request Markdown at the regular article permalink by sending the HTTP `Accept` header.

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

**Hosting requirement.** Your origin and any shared cache must distinguish HTML from Markdown. If visitors share one cached HTML response, use [separate Markdown URLs](/docs/integrations/markdown-twins).

<Steps>
<Step title="Find the advanced setting">

In **Advanced** mode, open **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**.

</Step>

<Step title="Enable negotiation">

Enable **Same-URL Accept: text/markdown negotiation (Experimental)** and save.

</Step>

<Step title="Try each representation">

Request the same eligible public article with each header. Substitute its permalink.

```sh
curl -sS -D - -o /dev/null -H 'Accept: text/markdown' https://example.com/guides/flowers/
curl -sS -D - -o /dev/null -H 'Accept: text/html' https://example.com/guides/flowers/
```

</Step>
</Steps>

| Request | Expected response |
| --- | --- |
| `Accept: text/markdown` | Markdown content type, `Vary: Accept`, and a private/no-store cache policy. |
| `Accept: text/html` | HTML for the same article. |

Repeat in reverse order using your normal public hostname to include the CDN. Check the homepage in both formats while signed out.

<Accordion title="How do missing pages behave?">

Request a nonexistent article with `Accept: text/markdown`. Check for HTTP 404, a Markdown explanation and a recovery link. A regular HTML request keeps your theme’s 404 page.

</Accordion>

<Accordion title="What if the CDN returns the wrong format?">

If either request returns the other representation, disable negotiation, purge that URL from the shared cache, and use twins.

</Accordion>

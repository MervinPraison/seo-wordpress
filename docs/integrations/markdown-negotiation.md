# Request Markdown at the article URL

Experimental content negotiation lets a client ask for Markdown at the original article permalink using the HTTP `Accept` header. Use this on an origin whose hosting and cache rules distinguish representations. Sites sharing one cached HTML response across visitors can use [separate Markdown URLs](/docs/integrations/markdown-twins).

1. In **Advanced** mode, open **AISEO → Settings → General & AI → Features → AI Agent Discovery & Dual-Surface Markdown**.
2. Enable **Same-URL Accept: text/markdown negotiation (Experimental)** and save.
3. Request the same eligible published article twice. Substitute your actual permalink.

```sh
curl -sS -D - -o /dev/null -H 'Accept: text/markdown' https://example.com/guides/flowers/
curl -sS -D - -o /dev/null -H 'Accept: text/html' https://example.com/guides/flowers/
```

The Markdown response should have a Markdown content type, `Vary: Accept`, and a private/no-store cache policy. The HTML request should return HTML. Test both orders through your normal public hostname to include any CDN. If either request returns the other representation, disable negotiation, purge that URL from the shared cache, and use twins.

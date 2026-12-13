# Rules for individual AI crawlers

Publish `robots.txt` rules for specific AI user agents. Select a crawler according to its purpose. A provider can operate separate agents for search discovery and model training.

1. Open **AISEO → Settings → Search Appearance → Search appearance**.
2. Enable **Block known AI training crawlers in robots.txt**. Under **AI crawlers to block**, tick the user agents to which your policy applies and save.
3. Visit the public `/robots.txt` and search for each selected name. Each blocked user agent gets a `Disallow: /` rule.

For example, review GPTBot and OAI-SearchBot independently when deciding how OpenAI crawlers may use the site. These rules communicate instructions to crawlers that honor robots.txt. Continue using WordPress access controls for private material.

If the live file fails to reflect saved choices, check whether the web server serves a physical robots.txt ahead of WordPress and whether an edge cache retains the old response. To express preferences by purpose, see [Content-Signal](/docs/integrations/content-signal).

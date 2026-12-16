# Check AI visibility

Open **AISEO → AI visibility & results** with permission to manage SEO settings. Start with a public page you want people to find.

```diagram
type: flow
label: Follow a page from access to evidence
steps:
  - title: Check the public URL
    description: Compare crawler settings with the rules and preview instructions visitors receive.
  - title: Identify the signal
    description: Separate visits, crawler requests, Bing citations and links inside sampled answers.
  - title: Repeat the check
    description: Compare the same URL, date range or question after a change.
```

## Check public access

<Steps>
<Step title="Enter a permalink">

In **URL access**, enter a full URL on this site. Select **Check public access**. The check accepts the homepage and published, unprotected WordPress posts or pages.

</Step>
<Step title="Compare the rules">

Look for **Rules differ**. A manual robots.txt rule, a wildcard or a CDN can change what crawlers receive. Review HTML preview directives and the X-Robots-Tag header together.

</Step>
<Step title="Retest after a change">

Check the Markdown and discovery file rows for content you meant to exclude. Clear relevant server and CDN caches after correcting a rule. The latest check is private to your administrator account for one hour.

</Step>
</Steps>

<Accordion title="Does an allowed crawler guarantee visibility?">

No. A public rule cannot confirm access from every crawler network. Some user-triggered requests may ignore it. An unavailable file, redirect or response above 500 KB can leave the check incomplete.

Googlebot handles Search. Google-Extended covers separate training and grounding uses. Review [Google’s controls](https://developers.google.com/search/docs/fundamentals/gen-ai-controls) and [OpenAI’s bot guide](https://developers.openai.com/api/docs/bots) before changing rules.

</Accordion>

## Choose the evidence

<Tabs>
<Tab title="Referral or bot">

1. In **Referrals & crawlers**, opt in and save.
2. Optionally download the OpenAI IP lists. The plugin checks direct connections locally against published ranges for 24 hours.
3. Read recognized referrals separately from verified network matches and unverified bot claims. A request alone cannot establish a citation.

Daily counts use page IDs and recognized sources. They exclude logged-in visitors and requests with Do Not Track or Global Privacy Control. Proxies, missing referrers, cached pages and simultaneous requests can reduce coverage.

</Tab>
<Tab title="Bing citations">

1. In [Bing Webmaster Tools](https://www.bing.com/webmasters/), open **AI Performance** and select this site.
2. Copy the period and one metric into **Bing citations**. Choose a site total, a page citation count or a sample grounding phrase.
3. Record the preceding period of the same length to see a change in counts. Use adjacent, non-overlapping dates.

Entries are manual. Grounding phrases represent sampled retrieval terms. Keep them separate from exact user prompts and page-level counts.

</Tab>
<Tab title="Brand samples">

1. Add up to ten comparison domains under **Monitoring → Competitors**.
2. In **Brand samples**, enter a question, locale and brand names. Paste a public answer and identify its engine and model. Select **Record sample**.
3. Repeat with the same inputs. Open a saved answer to check mentions, links and the number of comparable samples.

A generated link can be wrong. Verify the source before acting. A small set of answers cannot establish market share or ranking.

</Tab>
</Tabs>

<Accordion title="Can I run a provider sample?">

Yes. Set the monthly sample limit from zero to twenty. Leave the answer blank and confirm the request. The configured provider receives the question and locale. Keep sensitive information out of prompts.

Attempts count even if the provider fails. A request can incur charges and retries. Set financial limits with your provider. The sample limit renews each UTC month.

</Accordion>

<Accordion title="What is saved and how can I delete it?">

Counting is off by default. Turning it off erases the daily counts and downloaded IP lists. Counts cover up to 14 days. The plugin does not retain raw visitor IP addresses, user agents or referring URLs in those counts.

Administrators with SEO settings access share up to 100 Bing observations and 40 sampled answers. **Manage saved data** clears shared reports, disables counting and provider sampling, and removes your own URL and GA4 reports. Monthly usage reservations remain.

</Accordion>

[Compare organic conversions and page speed](organic-outcomes.md).

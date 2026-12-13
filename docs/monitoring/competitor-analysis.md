# Competitor page comparison

Compare one public page with a page on your own site. Use pages with a similar purpose, such as two installation guides, so differences in headings or article length have useful context.

```diagram
type: flow
label: Compare two public pages
steps:
  - title: Match the intent
    description: Choose two pages addressing the same reader's question. Avoid comparing an installation guide with a homepage by accident.
  - title: Analyze the source
    description: Save and analyze the competitor page. The timestamp tells you when its HTML was last fetched.
  - title: Inspect a difference
    description: Use the side-by-side heading, link and image counts to choose one concrete difference to inspect in the rendered pages.
```

## Run a page comparison

<Steps>
<Step title="Open Competitors">

Open **AISEO → Monitoring → Competitors** with permission to manage AISEO settings.

</Step>

<Step title="Save the source page">

Under **Add Competitor Page**, enter the public page URL and a recognizable label.

</Step>

<Step title="Fetch its HTML">

Select **Analyze** on the saved row and check the **Last Analyzed** time.

</Step>

<Step title="Compare the local page">

Choose the local post for the comparison, or leave the selection at the homepage. Click **Compare** to open the side-by-side results.

</Step>
</Steps>

Use title and description lengths, H1 counts, word counts, images, and links to identify a detail to inspect yourself. For example, if the comparison flags a missing H1, check whether the public theme renders the page title.

<Accordion title="Why do the numbers differ from what I see?">

The plugin reads the remote page's HTML, so client-rendered elements can differ from what appears in a browser.

</Accordion>

Re-run **Analyze** after the competitor updates the page. For measured Google impressions and average position, open [Search Console](/docs/monitoring/search-console).

# Review a published page

Use one important page as a test case before applying changes across your site. A product, service page, or article that already attracts search impressions is a good starting point.

```diagram
type: flow
label: Choose a published page, improve it for readers, verify the public output, then compare search data.
steps:
  - title: Choose a page
    description: Use the Content Health Audit for metadata gaps or Search Console for a page receiving impressions.
  - title: Improve the result
    description: Match the proposed title and description to the reader's question, then check the mobile preview.
  - title: Check the public page
    description: Verify the HTML tags, canonical, and crawl eligibility once the post is updated.
  - title: Compare search data
    description: Allow time for a recrawl and compare impressions and clicks over comparable periods.
```

## Work through one page

<Steps>
<Step title="Pick a page and a reader's question">

- **Find a metadata gap.** Open the [Content Health Audit](../getting-started/content-health-audit.md).
- **Find a page with impressions.** Open [Search Console](../monitoring/search-console.md).

Read the page and identify what a visitor should learn or do.

</Step>
<Step title="Improve how the page is presented">

- Write a distinct [SEO title](../features/title-optimization.md) and [meta description](../features/meta-description.md). For coastal walks, name the place and mention distances or access if the guide covers them.
- Read the opening in the [mobile search preview](../editor/search-preview.md).

</Step>
<Step title="Make the next step easy">

- Add a [relevant internal link](../content/internal-links.md) to help the reader continue.
- Check [alt text](../content/image-alt-text.md) for informative images.
- Choose [structured data](../editor/schema.md) that matches the visible content.

</Step>
<Step title="Verify the public output">

- **Page source.** Update the post and inspect the public title, description, and [canonical](../technical/canonical-urls.md).
- **Sitemap.** Confirm that an eligible URL appears in its [sitemap](../features/sitemap.md).

</Step>
</Steps>

<Accordion title="How do I know whether the change helped?">

1. Record the date of the change. Use the editor score to decide which revisions to try first.
2. After search engines revisit the page, compare impressions and clicks over a similar period in Search Console.
3. Check whether the queries changed before interpreting click-through rate. Search engines may show different wording in results.

</Accordion>

# Google News sitemap

The news sitemap lists qualifying news stories published in the last 48 hours. An older article can still appear in the ordinary posts sitemap after it leaves the news feed.

```diagram
type: flow
label: When an article enters and leaves the news sitemap
numbered: true
steps:
  - title: Qualifying story
    description: Use the public news type or News article schema on an eligible post.
  - title: Publication window
    description: Check the original publication date. The news file covers the last 48 hours.
  - title: News entry
    description: The entry identifies the story, publication and language. Older stories can remain in an ordinary sitemap.
```

<Steps>
<Step title="Publish an eligible story">

Publish a story in the public `news` post type, or choose **News article** as the post's SEO **Schema type**. Include its post type in the sitemap.

</Step>
<Step title="Check publication details">

In **AISEO → Settings → General & AI**, review the news publication and language fields beside the XML sitemap control. Empty values use the WordPress site name and language.

</Step>
<Step title="Inspect the news file">

Open `/google-news-sitemap.xml`. Locate the article's canonical URL and verify the publication name, language, original publication date and news title.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why is a new blog post missing from the news file?">

An ordinary blog post with Article schema does not qualify solely because it was published today. For a missing story, check its publication time, schema type, password, indexing status and sitemap exclusion setting. Inclusion in this file is separate from eligibility for a news search result.

</Accordion>
</AccordionGroup>

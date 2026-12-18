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

In **AISEO → Settings → General & AI**, review the news publication and language fields beside the XML sitemap control. Empty values use the WordPress site name and language. The sitemap uses the base language code for most locales.

</Step>
<Step title="Inspect the news file">

Open `/google-news-sitemap.xml`. Locate the article's canonical URL and verify the publication name, language, original publication date and news title.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What if this page points to a different canonical URL?">

The page stays out of the XML sitemap. Check the preferred page separately for its own entries.

</Accordion>
<Accordion title="Which language code should I use?">

- **English (United Kingdom)** uses `en`.
- **Portuguese (Brazil)** uses `pt`.
- **Simplified Chinese** uses `zh-cn`.
- **Traditional Chinese** uses `zh-tw`.

Check the `news:language` value in the sitemap. If your publication uses a different language from the WordPress site, enter its code in the Google News language field.

</Accordion>
<Accordion title="Why is a new blog post missing from the news file?">

Check the story against these conditions.

- Published within the last 48 hours.
- Public `news` post type or **News article** schema. Ordinary Article schema alone does not qualify.
- Eligible post type, no password, indexing allowed and no sitemap exclusion.

Inclusion in this file does not guarantee a news search result.

</Accordion>
</AccordionGroup>

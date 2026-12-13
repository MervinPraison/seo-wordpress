# Video sitemap

Use the video sitemap to identify pages with a supported YouTube or Vimeo video. Each entry pairs the page URL with its video player, title, description and thumbnail.

```diagram
type: flow
label: How an embedded video becomes a sitemap entry
numbered: true
steps:
  - title: Landing page
    description: Use a supported YouTube or Vimeo link in a public post's stored content.
  - title: Video details
    description: Check for the title, description, player and thumbnail needed for the entry.
  - title: Video sitemap
    description: The XML pairs the page's canonical address with a distinct video player URL.
```

<Steps>
<Step title="Insert the video">

On a public post included in the [XML sitemap](../features/sitemap.md), insert a supported YouTube or Vimeo URL in the post content.

</Step>
<Step title="Add the video details">

Give the post a meaningful title and description, and set a featured image. A supported YouTube embed can supply a thumbnail fallback.

</Step>
<Step title="Check both XML addresses">

Open `/video-sitemap.xml` and inspect the XML. Check that `loc` leads to the landing page and `video:player_loc` leads to the intended player.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why is a playable video missing from the XML?">

If a video is missing, check the thumbnail, description, page indexing settings and any `noimageindex` directive. A video injected solely by a theme or player script may be absent from the stored content that the collector scans.

</Accordion>
</AccordionGroup>

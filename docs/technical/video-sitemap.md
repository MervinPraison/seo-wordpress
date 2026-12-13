# Video sitemap

Use the video sitemap to identify pages with a supported YouTube or Vimeo video. Each entry pairs the page URL with its video player, title, description and thumbnail.

1. On a public post included in the [XML sitemap](../features/sitemap.md), insert a supported YouTube or Vimeo URL in the post content.
2. Give the post a meaningful title and description, and set a featured image. A supported YouTube embed can supply a thumbnail fallback.
3. Open `/video-sitemap.xml` and inspect the XML. Check that `loc` leads to the landing page and `video:player_loc` leads to the intended player.

If a video is missing, check the thumbnail, description, page indexing settings and any `noimageindex` directive. A video injected solely by a theme or player script may be absent from the stored content that the collector scans.

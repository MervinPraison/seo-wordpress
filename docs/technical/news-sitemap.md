# Google News sitemap

The news sitemap lists qualifying news stories published in the last 48 hours. An older article can still appear in the ordinary posts sitemap after it leaves the news feed.

1. Publish a story in the public `news` post type, or choose **News article** as the post's SEO **Schema type**. Include its post type in the sitemap.
2. In **AISEO → Settings → General & AI**, review the news publication and language fields beside the XML sitemap control. Empty values use the WordPress site name and language.
3. Open `/google-news-sitemap.xml`. Locate the article's canonical URL and verify the publication name, language, original publication date and news title.

An ordinary blog post with Article schema does not qualify solely because it was published today. For a missing story, check its publication time, schema type, password, indexing status and sitemap exclusion setting. Inclusion in this file is separate from eligibility for a news search result.

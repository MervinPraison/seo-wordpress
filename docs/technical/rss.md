# RSS feed customization

Add attribution, a link to the original post or a featured image for people who read your posts in a feed reader.

1. Switch AISEO to **Advanced Mode**. Open **Settings → Search Appearance → RSS feed**.
2. Enable **Add text before or after each post in the RSS feed**. In the after-content field try `First published on %site_name%: %post_url%`. Save.
3. Open the site's posts feed, usually `/feed/`, and locate a recent item. Check its content in the raw feed or a feed reader. The placeholders should expand to your site name and post URL.

The featured-image switch works independently. To test it, assign a featured image to a published post, enable **Include featured images in RSS items and Media RSS**, and look for its image URL in the feed. The plugin can also use a post's SEO title, description and canonical link in feed output. Test against the posts feed when checking an article.

# Crawl cleanup

Choose which optional WordPress discovery tags, headers and scripts your site publishes. The switches start off, so you can change a single behavior and check the result.

1. Open **AISEO → Settings → Search Appearance → Crawl cleanup**.
2. For example, enable **Remove shortlink tags and headers** and save. Open a published post's source and look for the `rel="shortlink"` entry. Check the response headers as well if your theme or host has supplied one.
3. Compare the same post's canonical and ordinary links. Other independent switches cover RSD, Windows Live Writer, generator tags, emoji, oEmbed and REST discovery.

The REST setting removes **discovery links**. Applications that already know the API address can still use it. Check embedded content before enabling oEmbed cleanup. The comment-reply switch redirects `replytocom` parameters when threaded comments are off, preserving normal threaded replies when enabled.

[Short taxonomy URLs](taxonomy-urls.md) uses a separate control in this section.

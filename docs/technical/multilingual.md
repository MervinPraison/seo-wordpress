# Multilingual SEO and hreflang

Praison AI SEO uses language and translation relationships supplied by WPML, Polylang or TranslatePress. These become language alternate links for supported public pages and archives. The plugin does not translate your articles.

1. Configure languages in your translation plugin and link the translations of a published post.
2. Open **AISEO → Advanced → Multilingual SEO** to check the integration. Publish the translated versions and review their own titles, descriptions and canonicals.
3. Open each translation's public page source. Look for `rel="alternate"` with a `hreflang` value and the URL of its counterpart. Check that each address opens the correct language. Inspect the post or term XML sitemap for alternate entries where supported.

To inspect a site from its WordPress directory without making changes, use:

```sh
wp aiseo multilingual plugin
wp aiseo multilingual languages
```

If a counterpart is missing, check that the translation plugin returns a distinct public URL and that the translations are linked. Translating an article's body alone does not establish the relationship.

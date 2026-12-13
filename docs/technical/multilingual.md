# Multilingual SEO and hreflang

Praison AI SEO uses language and translation relationships supplied by WPML, Polylang or TranslatePress. These become language alternate links for supported public pages and archives. The plugin does not translate your articles.

```diagram
type: flow
label: How two translated pages identify each other
numbered: true
steps:
  - title: Translation pair
    description: Link the posts in the supported translation plugin and publish both versions.
  - title: Language alternates
    description: Praison AI SEO reads the translation relationships and emits hreflang links for supported URLs.
  - title: Reciprocal check
    description: Inspect each page's alternate links and follow the matching URL in the other language.
```

<Steps>
<Step title="Link the translations">

Configure languages in your translation plugin and link the translations of a published post.

</Step>
<Step title="Check the integration">

Open **AISEO → Advanced → Multilingual SEO** to check the integration. Publish the translated versions and review their own titles, descriptions and canonicals.

</Step>
<Step title="Verify both language URLs">

Open each translation's public page source. Look for `rel="alternate"` with a `hreflang` value and the URL of its counterpart. Check that each address opens the correct language. Inspect the post or term XML sitemap for alternate entries where supported.

</Step>
</Steps>

To inspect a site from its WordPress directory without making changes, use:

```sh
wp aiseo multilingual plugin
wp aiseo multilingual languages
```

<AccordionGroup>
<Accordion title="What can cause a missing language alternate?">

If a counterpart is missing, check that the translation plugin returns a distinct public URL and that the translations are linked. Translating an article's body alone does not establish the relationship.

</Accordion>
</AccordionGroup>

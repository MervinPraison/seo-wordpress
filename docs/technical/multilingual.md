# Multilingual SEO and hreflang

Add language alternate links to supported public pages and archives. Praison AI SEO reads translation relationships from WPML, Polylang, or TranslatePress.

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

By default, metadata sync leaves canonical URLs and indexing choices specific to each translation. Overwriting can replace those values. Review them in [SEO change history](/docs/editor/seo-history).

Check the published translations in both places.

| Output | Expected result |
| --- | --- |
| Page source | Each `rel="alternate"` link has a `hreflang` value and opens the counterpart in the correct language. |
| Post or term XML sitemap | Look for language alternate entries where supported. |

</Step>
</Steps>

To inspect a site from its WordPress directory without making changes, use:

```sh
wp aiseo multilingual plugin
wp aiseo multilingual languages
```

<AccordionGroup>
<Accordion title="What can cause a missing language alternate?">

Confirm that the translation plugin links the two versions and returns distinct public URLs. Translating the body alone does not establish that relationship.

</Accordion>
</AccordionGroup>

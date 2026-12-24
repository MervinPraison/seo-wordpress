# Multilingual SEO and hreflang

Keep translated archives canonical in their own language. Praison AI SEO works with WPML, Polylang, and TranslatePress.

```diagram
type: flow
label: How two translated pages identify each other
numbered: true
steps:
  - title: Translation pair
    description: Link the posts in the supported translation plugin and publish both versions.
  - title: Language alternates
    description: Your translation plugin publishes HTML hreflang. Praison AI SEO adds XML annotations when both linked URLs are eligible entries.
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
| Page source | The translation plugin publishes `hreflang` links according to its own archive and pagination rules. Check that the canonical uses the current language and page number. |
| Post or term XML sitemap | Polylang and WPML alternate links appear when each language has an eligible URL entry in the submitted maps. |

</Step>
</Steps>

To inspect a site from its WordPress directory without making changes, use:

```sh
wp aiseo multilingual plugin
wp aiseo multilingual languages
```

<AccordionGroup>
<Accordion title="What can cause a missing language alternate?">

Check that both versions are published, indexable, and self-canonical, and that the sitemap lists both URLs. Redirected URLs, empty terms, and URLs served from a different sitemap origin are omitted from the XML alternate group.

</Accordion>
<Accordion title="Where does TranslatePress publish hreflang?">

Use the source of each translated page. TranslatePress serves multiple languages from a single WordPress record, so the AISEO sitemap lists the original record URL while TranslatePress supplies the HTML language links.

</Accordion>
</AccordionGroup>

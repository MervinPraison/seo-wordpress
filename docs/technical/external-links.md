# External link attributes

Apply site-wide link policies as WordPress renders content. Use this when external links across a publication should share an attribute or behavior.

```diagram
type: graph
label: What happens when WordPress renders a link?
direction: LR
nodes:
  - id: link-host
    title: Link host
    description: Compare the destination hostname with the current site and the excluded-domain list.
  - id: internal-link
    title: Internal link
    description: An internal destination stays outside the external link policy.
  - id: excluded-domain
    title: Excluded domain
    description: An excluded host and its subdomains are exempt from these site-wide attributes.
  - id: other-external-link
    title: Other external link
    description: Inspect the resulting target and relation tokens on the rendered anchor.
edges:
  - from: link-host
    to: internal-link
  - from: link-host
    to: excluded-domain
  - from: link-host
    to: other-external-link
```

Open **AISEO → Settings → Search Appearance**. Set the relevant switches, then save.

| Setting | Effect |
|---|---|
| Add nofollow | Adds `nofollow` to qualifying external links. |
| Mark as sponsored | Adds `sponsored` broadly. Use this where that classification genuinely applies to the site's external links. |
| Open in a new tab | Adds `target="_blank"` when a qualifying link has no target already. |
| Mark external comment links as user-generated | Adds `ugc` on external links in comment output. |

<AccordionGroup>
<Accordion title="How do I exempt a partner website?">

Enter **Domains excluded from external link settings** one per line, such as `partner.example`. A matching host and its subdomains are exempt. The plugin preserves existing relation tokens and includes `noopener` when applying these changes.

</Accordion>
</AccordionGroup>

View a post with an external link and inspect the rendered anchor. Compare it with an internal link and a link to an excluded domain.

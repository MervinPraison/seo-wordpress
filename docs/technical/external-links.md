# External link attributes

Apply site-wide link policies as WordPress renders content. Use this when external links across a publication should share an attribute or behavior.

Open **AISEO → Settings → Search Appearance**. Set the relevant switches, then save.

| Setting | Effect |
|---|---|
| Add nofollow | Adds `nofollow` to qualifying external links. |
| Mark as sponsored | Adds `sponsored` broadly. Use this where that classification genuinely applies to the site's external links. |
| Open in a new tab | Adds `target="_blank"` when a qualifying link has no target already. |
| Mark external comment links as user-generated | Adds `ugc` on external links in comment output. |

Enter **Domains excluded from external link settings** one per line, such as `partner.example`. A matching host and its subdomains are exempt. The plugin preserves existing relation tokens and includes `noopener` when applying these changes.

View a post with an external link and inspect the rendered anchor. Compare it with an internal link and a link to an excluded domain.

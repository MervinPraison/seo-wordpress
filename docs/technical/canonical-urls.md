# Canonical URLs

A canonical link identifies the preferred address for a piece of content. By default a post points to its permalink. You can override that address for a syndicated article or another version of a page.

```diagram
type: graph
label: Where does this post's canonical point?
direction: LR
nodes:
  - id: preferred-url
    title: Preferred URL
    description: Choose the address that should represent this content and inspect the emitted canonical link.
  - id: its-own-permalink
    title: Its own permalink
    description: Clearing the override lets the ordinary WordPress permalink identify the post.
  - id: another-local-url
    title: Another local URL
    description: An eligible local canonical can be used in this plugin's sitemap.
  - id: another-website
    title: Another website
    description: The post is omitted from this plugin's sitemap when its selected canonical is off-site.
edges:
  - from: preferred-url
    to: its-own-permalink
  - from: preferred-url
    to: another-local-url
  - from: preferred-url
    to: another-website
```

<Steps>
<Step title="Open the canonical field">

Edit a post and open **SEO → Advanced → Canonical URL**.

</Step>
<Step title="Choose the preferred URL">

Enter the full preferred URL, or clear the field to use the WordPress permalink. Update the post.

</Step>
<Step title="Check the published link">

Open the public source and find `rel="canonical"`. Follow its `href` and confirm it resolves to the intended page.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Will the canonical send visitors to the other URL?">

A visitor can still open the duplicate URL. To send visitors directly to the main guide, create a [redirect](redirects.md).

| Canonical points to | Effect on the [sitemap](../features/sitemap.md) |
| --- | --- |
| Another page on this site | The sitemap can use the eligible local canonical. |
| Another website | The post is omitted. |

</Accordion>
</AccordionGroup>

Category, tag and author archives have their own canonical fields. Test a paginated URL directly when verifying archive output.

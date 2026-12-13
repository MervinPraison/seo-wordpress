# Redirect manager

A redirect sends a request for an old address to a replacement. Create rules under **AISEO → Technical SEO → Redirects Manager** with an account that can manage redirects.

```diagram
type: graph
label: Choose a response for the old URL
direction: LR
nodes:
  - id: old-address
    title: Old address
    description: Decide whether there is a suitable replacement and whether the move will last.
  - id: permanent-move
    title: Permanent move
    description: Use 301 for a permanent replacement or 308 when its request method must be preserved.
  - id: temporary-move
    title: Temporary move
    description: Use 302 for a temporary destination or 307 to preserve the request method.
  - id: retired-resource
    title: Retired resource
    description: Choose 410 and leave the target empty when the resource is gone without a replacement.
edges:
  - from: old-address
    to: permanent-move
  - from: old-address
    to: temporary-move
  - from: old-address
    to: retired-resource
```

<Steps>
<Step title="Enter the old and new paths">

Enter `/old-field-guide/` as **From URL** and the published replacement, such as `/field-guides/`, as **To URL**.

</Step>
<Step title="Save the rule">

Select a status below and choose **Add Redirect**. For **410 Gone**, leave the destination empty.

</Step>
<Step title="Inspect the first response">

Open the old path in a private browser window. In the Network tab inspect the **first** response, its status and its Location header. Follow the final address to check the content.

</Step>
</Steps>

| Situation | Status |
|---|---|
| The move is permanent | 301, or 308 to preserve the request method |
| The move is temporary | 302, or 307 to preserve the request method |
| The resource was removed with no replacement | 410, with no Location header |

<AccordionGroup>
<Accordion title="When should I use a regular expression?">

Exact rules match paths. The optional **From URL is a regular expression** setting matches a group of paths to one fixed target. For example, `^/old-guides/[0-9]+$` can send numbered guides to an overview. Test both a matching and an unrelated path. Exact rules are checked before regular expressions.

</Accordion>
</AccordionGroup>

[Automatic URL changes](automatic-redirects.md) · [Import redirect rules](redirect-csv.md) · [Find broken links](monitor-404.md)

[Set a redirect on an existing post](post-redirect.md) · [Create a regex rule](regex-redirects.md)

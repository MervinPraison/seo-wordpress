# AISEO shortcuts in the WordPress toolbar

Use the **AISEO** toolbar menu to inspect or edit SEO while looking at the published page.

```diagram
type: graph
direction: LR
label: The AISEO toolbar opens the editor, shows the current indexing state, and links to site tools.
nodes:
  - id: start
    title: AISEO toolbar
    description: The AISEO toolbar opens the editor, shows the current indexing state, and links to site tools.
  - id: choice-1
    title: Edit SEO
    description: Open the editor for the current page if your account can edit it. A saved SEO score may also appear.
  - id: choice-2
    title: AISEO noindex
    description: Check the public robots meta tag when the menu flags a single page as noindex.
    href: /docs/technical/robots-meta
  - id: choice-3
    title: Site tools
    description: Settings managers can open AISEO settings, restart setup, or visit enabled sitemap, llms.txt, and schema outputs.
edges:
  - from: start
    to: choice-1
  - from: start
    to: choice-2
  - from: start
    to: choice-3
```

## Open the right control

<Tabs>
<Tab title="On a published page">

Sign in with permission to edit the page. Open **AISEO → Edit SEO** in the toolbar. The shortcut opens the WordPress editor for the page you are viewing.

</Tab>
<Tab title="In WordPress admin">

Use **AISEO → Settings** or **Setup wizard** in the toolbar if you manage SEO settings. From supported admin screens, the [Command Palette](command-palette.md) also offers keyboard shortcuts to AISEO tools.

</Tab>
</Tabs>

<Accordion title="Why is the toolbar or Edit SEO missing?">

Check that the front-end toolbar is enabled in your WordPress profile. **Edit SEO** depends on whether you can edit the current page. Ask a site manager to check [the account's permissions](../management/roles.md) if a control is unavailable.

</Accordion>

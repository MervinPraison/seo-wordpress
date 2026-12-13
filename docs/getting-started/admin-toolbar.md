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

1. Sign in with permission to edit the page and open it on the public site.
2. Choose **AISEO → Edit SEO** to open that page in the WordPress editor.

</Tab>
<Tab title="In WordPress admin">

- **Settings or setup.** Open **AISEO → Settings** or **Setup wizard** if you manage SEO settings.
- **Keyboard shortcuts.** Use the [Command Palette](command-palette.md) from a supported admin screen.

</Tab>
</Tabs>

<Accordion title="Why is the toolbar or Edit SEO missing?">

- **Toolbar missing.** Enable the front-end toolbar in your WordPress profile.
- **Edit SEO missing.** Ask a site manager to check that [your role](../management/roles.md) can edit this page.

</Accordion>

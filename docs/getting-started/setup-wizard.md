# Setup wizard

Open **AISEO → Setup wizard** as an administrator or a user with permission to manage SEO settings. Have the site name and a public-facing description ready. For an organization, also have a logo in the Media Library. You can return to setup later.

```diagram
type: flow
eyebrow: First installation
steps:
  - title: Choose a mode
    note: Easy or Advanced
    description: Start with Easy for the editor and core settings. Use Advanced to see more technical controls.
  - title: Set the identity
    note: Person or organization
    description: Select a WordPress user for a personal site or enter the organization name and choose its logo.
  - title: Choose features
    note: Review each switch
    description: Enable the features you want this plugin to handle, such as XML sitemaps and social metadata.
  - title: Preview the homepage
    note: Save and check
    description: Enter a search title and description, save the step, and open the public homepage to check the result.
```

1. On the welcome screen, choose your [interface mode](interface-modes.md) and select **Start Setup**. If the wizard detects SEO data from another plugin, follow the [import guide](../management/migration.md).
2. Choose **Organization or Brand** or **Person**, enter the matching identity, and save.
3. Review the switches for schema, sitemaps, AI discovery, IndexNow, and social metadata. Decide which service owns each output if your site already has SEO tools.
4. Enter your homepage SEO title and description. The live preview lets you inspect the wording before saving.
5. On the summary, check the indexing status and open the dashboard. A staging site may deliberately discourage search engines. Review **Settings → Reading** before a public launch.

Open the homepage in a signed-out window and inspect its page source for the saved title and description. If you enabled sitemaps, open [the sitemap index](../features/sitemap.md) as a second check.

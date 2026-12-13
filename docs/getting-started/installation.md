# Install Praison AI SEO

Install Praison AI SEO from the WordPress plugin directory or from a downloaded ZIP.

<Note title="Before you install">

- Check **Tools → Site Health → Info** for WordPress 5.4 or later and PHP 7.4 or later.
- Sign in with permission to install and activate plugins. On multisite, ask your network administrator if installation is unavailable.

An AI provider is optional for the SEO editor, schema, redirects, and sitemaps.

</Note>

```diagram
type: graph
direction: LR
label: Install Praison AI SEO from the WordPress directory or from its downloaded ZIP, then activate the same plugin.
nodes:
  - {id: site, title: WordPress admin, description: "Check WordPress 5.4 or later, PHP 7.4 or later, and permission to install plugins."}
  - {id: directory, title: Find the plugin, description: "In Add New Plugin, search for Praison AI SEO by Mervin Praison."}
  - {id: zip, title: Upload the ZIP, description: "Download the plugin from WordPress.org and choose Upload Plugin."}
  - {id: active, title: Activate AISEO, description: "Find the AISEO menu and open the setup wizard.", href: /docs/getting-started/setup-wizard}
edges:
  - {from: site, to: directory}
  - {from: site, to: zip}
  - {from: directory, to: active}
  - {from: zip, to: active}
```

## Choose an installation method

<Tabs>
<Tab title="WordPress directory">

1. Go to **Plugins → Add New Plugin** and search for **Praison AI SEO** by Mervin Praison.
2. Select **Install Now**, then **Activate**.
3. Open **AISEO → Setup wizard** if the welcome screen does not open automatically.

</Tab>
<Tab title="Downloaded ZIP">

1. Download the ZIP from the [WordPress.org listing](https://wordpress.org/plugins/seo-wordpress/).
2. Open **Plugins → Add New Plugin → Upload Plugin**, choose the ZIP, and select **Install Now**.
3. Activate the plugin and open **AISEO** in the admin menu.

</Tab>
</Tabs>

## Check the installation

- In **Plugins → Installed Plugins**, confirm that the action next to **Praison AI SEO** reads **Deactivate**.
- In the WordPress sidebar, open **AISEO → Dashboard**.

<CardGroup cols={2}>
<Card title="Set up a new site" href="setup-wizard.md">
Configure the publisher identity, search appearance, and modules.
</Card>
<Card title="Switch from another SEO plugin" href="../management/migration.md">
Back up the site and review the import before switching the public metadata output.
</Card>
</CardGroup>

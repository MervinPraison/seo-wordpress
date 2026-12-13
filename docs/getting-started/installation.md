# Install Praison AI SEO

You need a WordPress site running WordPress 5.4 or later and PHP 7.4 or later, and an account allowed to install and activate plugins. Check the versions under **Tools → Site Health → Info**. You can use the editor, schema, redirects, and sitemaps before connecting an AI provider.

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

In **Plugins → Installed Plugins**, find **Praison AI SEO** and confirm the action reads **Deactivate**. Open its dashboard from the WordPress sidebar. On a multisite network, ask the network administrator if your account cannot install plugins.

If your site already uses another SEO plugin, back up the site and review the [migration guide](../management/migration.md) before changing which plugin produces public metadata. For a new site, continue with the [setup wizard](setup-wizard.md).

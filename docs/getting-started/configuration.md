# Configure your site

Once you've [installed the plugin](installation.md), go to **AISEO → Settings**. The [setup wizard](setup-wizard.md) covers the first decisions. Use Settings when you want to revisit one choice, such as who your site represents or which plugin owns your social tags.

| What you want to change | Where to start | How to check the result |
|---|---|---|
| Site name or identity in structured data | [Site identity](site-identity.md) | Inspect the organization or person in the homepage JSON-LD. |
| Homepage search title and description | [Homepage SEO](../technical/homepage-seo.md) | View the public homepage source after saving. |
| Titles across a post type | [Title templates](../editor/title-templates.md) | Preview a post that has no manual override. |
| Public URL discovery | [XML sitemap](../features/sitemap.md) | Follow a child sitemap to a published post. |
| Social cards | [Social previews](../editor/social-previews.md) | Inspect the Open Graph tags for a published article. |
| AI writing | [AI providers](../integrations/ai-providers.md) | Try generation on a draft you can review. |
| Google search performance | [Search Console](../monitoring/search-console.md) | Check the connected property and its reporting period. |

## Save and verify one change

For example, update the homepage description, save settings, and open the homepage signed out. Search the HTML source for `name="description"`. If the old value appears, check the [troubleshooting guide](../guides/troubleshooting.md). The [dashboard](dashboard.md) shows which modules are enabled.

[Find controls with settings search](settings-search.md).

# Easy and Advanced modes

Use the **Easy** and **Advanced** buttons in the AISEO top bar to choose how much of the admin interface you see. You can change modes while the site is running.

```diagram
type: graph
direction: LR
label: A user can switch between Easy and Advanced without changing which features are active.
nodes:
  - id: start
    title: Choose your AISEO view
    description: A user can switch between Easy and Advanced without changing which features are active.
  - id: choice-1
    title: Easy
    description: Start with core settings and everyday tasks such as reviewing SEO metadata in the editor.
  - id: choice-2
    title: Advanced
    description: View deeper technical, monitoring, and AI request controls. Your permissions still apply.
  - id: choice-3
    title: Feature switches
    description: Use Settings or the dashboard to change whether a module runs or publishes output.
    href: /docs/getting-started/dashboard
edges:
  - from: start
    to: choice-1
  - from: start
    to: choice-2
  - from: start
    to: choice-3
```

## Compare the modes

<Tabs>
<Tab title="Easy">

Use Easy for day-to-day editing. Start on the dashboard, open a post that needs a description, and use the editor preview. The setup wizard also offers this mode when you first activate the plugin.

</Tab>
<Tab title="Advanced">

Switch to Advanced when you need settings such as AI request limits, additional technical controls, or detailed monitoring. Open **AISEO → Settings** after switching. Access to individual tools still depends on your [role](../management/roles.md).

</Tab>
</Tabs>

The wizard sets a site default and a preference for the user running setup. Later switches in the top bar are saved for the current user. Two editors can therefore see different layouts. Reload an AISEO page to confirm your selection persists.

To change an actual output, such as XML sitemaps, use its feature switch in Settings or on the [dashboard](dashboard.md).

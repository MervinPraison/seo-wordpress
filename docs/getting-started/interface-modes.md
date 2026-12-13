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

Choose **Easy** in the setup wizard or in the AISEO top bar for day-to-day editing.

Try it from the [dashboard](dashboard.md). Open a post that needs a description and use the editor preview to check your draft.

</Tab>
<Tab title="Advanced">

Choose **Advanced** and open **AISEO → Settings** for controls such as AI request limits, technical settings, and detailed monitoring.

Access to individual tools depends on your [role](../management/roles.md).

</Tab>
</Tabs>

<Accordion title="Why does another editor see a different mode?">

The wizard saves a site default and a preference for the person running setup. Later changes in the top bar apply to the current user. Reload an AISEO page to verify your preference.

</Accordion>

<Note title="Feature switches control site output">
To change what the plugin publishes, use the module switch in **Settings** or on the [dashboard](dashboard.md).
</Note>

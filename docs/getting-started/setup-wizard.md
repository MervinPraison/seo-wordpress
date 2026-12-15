# Setup wizard

Open **AISEO → Setup wizard** with an administrator account or permission to manage SEO settings. You can return to the wizard later.

<Note title="What to have ready">

- The site name and a public-facing description.
- A logo in the Media Library if you publish as an organization.

</Note>

```diagram
type: flow
label: Choose the interface mode, identify the publisher, review features, and preview the homepage.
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

## Set up the site

<Steps>
<Step title="Choose the view">

Select [Easy or Advanced](interface-modes.md), then choose **Start Setup**.

</Step>
<Step title="Identify the publisher">

Select **Organization or Brand** or **Person** and save the details. For an organization, select its logo from the Media Library.

</Step>
<Step title="Review what the plugin will publish">

Choose which switches to enable for schema, sitemaps, AI discovery, IndexNow, and social metadata. Give each output one owner if another tool can also produce it.

</Step>
<Step title="Save and verify the homepage">

- **Preview.** Enter the homepage SEO title and description and check the live preview.
- **Finish setup.** Review search visibility on the summary screen and select **See next actions** to open your dashboard recommendations.
- **Verify the homepage.** Open it signed out and inspect the title and description.
- **Check sitemaps if enabled.** Open [the sitemap index](../features/sitemap.md).

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What if the wizard detects another SEO plugin?">

Follow the [import guide](../management/migration.md) and compare a few important public pages after the switch.

</Accordion>
<Accordion title="Should search visibility be enabled on staging?">

A staging site may deliberately discourage search engines. Review **Settings → Reading** against the intended visibility before you launch the public copy.

</Accordion>
</AccordionGroup>

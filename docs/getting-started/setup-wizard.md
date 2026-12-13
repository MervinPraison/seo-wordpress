# Setup wizard

Open **AISEO → Setup wizard** as an administrator or a user with permission to manage SEO settings. Have the site name and a public-facing description ready. For an organization, also have a logo in the Media Library. You can return to setup later.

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
<Step title="Choose the view and publisher">

Select [Easy or Advanced](interface-modes.md) and choose **Start Setup**. Then select **Organization or Brand** or **Person** and save the details. The organization form can use a logo from the Media Library.

</Step>
<Step title="Review what the plugin will publish">

Review the schema, sitemaps, AI discovery, IndexNow, and social metadata switches. If another tool supplies one of these outputs, choose which tool should own it.

</Step>
<Step title="Save and verify the homepage">

Enter the homepage SEO title and description and review the live preview. On the summary, check search visibility and open the dashboard. Open the homepage signed out and inspect the title and description. If you enabled sitemaps, open [the sitemap index](../features/sitemap.md).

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

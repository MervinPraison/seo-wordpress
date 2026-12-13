# Category, tag and taxonomy archive SEO

A category or tag archive can have its own search title, description, canonical and social preview. Use these controls when the archive serves as a landing page, such as a category collecting all your gardening tutorials.

```diagram
type: graph
label: Which fields describe a term's archive?
direction: LR
nodes:
  - id: term-archive
    title: Term archive
    description: Edit the term itself to change how its public collection page is described.
  - id: search-preview
    title: Search preview
    description: Enter a search title and description for the category, tag or public taxonomy.
  - id: social-preview
    title: Social preview
    description: Set the archive's social overrides when the shared link needs different wording or imagery.
  - id: indexing
    title: Indexing
    description: Select the term's canonical and noindex policy, then inspect the public archive.
edges:
  - from: term-archive
    to: search-preview
  - from: term-archive
    to: social-preview
  - from: term-archive
    to: indexing
```

<Steps>
<Step title="Find the term">

Choose **Posts → Categories** or **Posts → Tags** and edit an existing term. For a public custom taxonomy, open its own terms screen.

</Step>
<Step title="Write archive metadata">

In the term's SEO fields, enter a search title and description. Review the preview. Use a focus keyword if you want help generating copy.

</Step>
<Step title="Set archive overrides">

Optionally enter a canonical, set social overrides, or select **Noindex this term archive**. Save the term.

</Step>
<Step title="Verify the public archive">

View the archive signed out. Inspect the page source for its description and canonical, and check that its links still lead to the right posts.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why is an indexable term absent from its archive sitemap?">

Check the archive's site-wide indexing setting under **AISEO → Settings → Search Appearance** as well. The [archive sitemap](archive-sitemaps.md) considers the site's taxonomy policy, the individual term's noindex flag and the eligible posts assigned to it.

</Accordion>
</AccordionGroup>

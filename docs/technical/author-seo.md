# Author profile SEO

An author archive collects posts by one writer. Set its search and social metadata independently from an individual article's byline.

```diagram
type: flow
label: How profile settings appear on an author archive
numbered: true
steps:
  - title: Author profile
    description: Edit the writer's profile under Users to set that archive's metadata.
  - title: Archive metadata
    description: The title, description, canonical and social fields describe the collection of the author's posts.
  - title: Public archive
    description: Follow the author link from a published byline and inspect the archive's source.
```

<Steps>
<Step title="Find the author profile">

Open **Users → Profile**, or edit a user whose profile you can manage, and find **AISEO author archive**.

</Step>
<Step title="Write archive metadata">

Write an SEO title and description explaining who the author is and what they cover.

Optional fields include a canonical URL, social title, social description and social image URL.

</Step>
<Step title="Inspect the public archive">

Save the profile. Open the public archive using the author link on one of their posts. Check the title, description and canonical in the source.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What happens if the SEO description is blank?">

The author description template can combine `%author%`, `%author_bio%` and `%sitename%`. The default uses the public biography. If no copy is available, the archive uses the public display name and site name.

</Accordion>
<Accordion title="Why is this author absent from the sitemap?">

Select **Noindex this author archive** to keep this public profile out of search. Check the site-wide author noindex setting as well.

For an indexable author with eligible published posts, look for the profile in the [archive sitemap](archive-sitemaps.md).

</Accordion>
</AccordionGroup>

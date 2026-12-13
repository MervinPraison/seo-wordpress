# Job posting schema

Use the JobPosting type for a page that describes an open role. The plugin takes the employer name from your [site identity](../getting-started/site-identity.md) and uses the post content for the job description.

## Publish an open role

```diagram
type: flow
label: "Job posting schema. Publish an open role"
steps:
  - title: Describe the vacancy
    description: Make the role, responsibilities, location and application instructions visible to applicants.
  - title: Set job fields
    description: Choose JobPosting and supply the actual employment type, location and closing date.
  - title: Verify the offer
    description: Inspect the employer, employment type, location and applicable validThrough value.
```

## Configure the opening

<Steps>
<Step title="Write the applicant information">

Put the role, responsibilities, location, and application instructions in the visible page.

</Step>
<Step title="Fill the job fields">

In the SEO **Schema** panel, choose the job posting type. Fill **Job location**, **Employment type**, and **Application closes** where applicable. Full time is the fallback employment type.

</Step>
<Step title="Inspect the published offer">

Update the post. Inspect `hiringOrganization`, `jobLocation`, `employmentType`, and the optional `validThrough` in the public JSON-LD.

</Step>
</Steps>

When the role closes, review the visible page and its markup together. The closing date describes the offer; it does not remove the WordPress post. See [schema previews](../editor/schema.md).

<Accordion title="What happens to the article after the closing date?">

The structured closing date describes the vacancy. Review the visible post and its markup when the role closes to decide how it should appear on the site.

</Accordion>

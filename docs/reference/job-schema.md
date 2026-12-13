# Job posting schema

Use the JobPosting type for a page that describes an open role. The plugin takes the employer name from your [site identity](../getting-started/site-identity.md) and uses the post content for the job description.

1. Put the role, responsibilities, location, and application instructions in the visible page.
2. In the SEO **Schema** panel, choose the job posting type. Fill **Job location**, **Employment type**, and **Application closes** where applicable. Full time is the fallback employment type.
3. Update the post. Inspect `hiringOrganization`, `jobLocation`, `employmentType`, and the optional `validThrough` in the public JSON-LD.

When the role closes, review the visible page and its markup together. The closing date describes the offer; it does not remove the WordPress post. See [schema previews](../editor/schema.md).

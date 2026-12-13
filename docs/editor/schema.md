---
title: "Page schema and JSON-LD"
description: "Describe what a page represents so consumers of structured data can interpret it."
---

# Page schema and JSON-LD

Describe what a page represents so consumers of structured data can interpret it.

## Connect visible facts to JSON-LD

```diagram
type: flow
label: "Page schema and JSON-LD. Connect visible facts to JSON-LD"
steps:
  - title: Choose the content type
    description: Match the schema type to the page that visitors can read.
  - title: Enter its facts
    description: Use the same dates, names and other details as the visible content.
  - title: Inspect public JSON-LD
    description: Update the post and check the final graph on its public URL.
```

## Set the page type

In **Praison AI SEO → Schema**, choose a type that fits what visitors see.

- **Workshop:** Select the event type and enter the actual start date and location.
- **Job listing:** Choose the job type and fill its role-specific fields.

Check names, dates and other facts against the visible page.

Choose **Preview JSON-LD** to inspect the proposed structure. After saving, look for `application/ld+json` in the public page source.

Use the editor’s link to Google’s Rich Results Test to check the published URL. Eligibility depends on the selected type and data present.

- To display questions and answers, use the [FAQ block](/docs/editor/faq-block).
- To display the page’s navigation trail, use the [breadcrumbs block](/docs/editor/breadcrumbs-block).

## Fields by schema type

| What does the page describe? | Field guide |
| --- | --- |
| A blog post or news story | [articles](/docs/reference/article-schema) |
| A scheduled event | [events](/docs/reference/event-schema) |
| An open role | [job postings](/docs/reference/job-schema) |
| A procedure | [how-to guides](/docs/reference/howto-schema) |
| Ingredients and instructions | [recipes](/docs/reference/recipe-schema) |
| A course | [courses](/docs/reference/course-schema) |

Configure the [site-wide schema map](/docs/integrations/schema-map) for a browsable index of eligible pages.

<Accordion title="Which preview should I use for a published page?">

The editor preview helps while making changes. After updating, use the public URL and check its page source or the Rich Results Test for the rendered markup.

</Accordion>

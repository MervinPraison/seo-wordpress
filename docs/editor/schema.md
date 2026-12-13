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

In the post editor, open **Praison AI SEO → Schema**. Choose a type that matches the visible content. For example, use an event type for a workshop page and enter its actual start date and location. For a job listing, use the job-specific fields. Keep names, dates and other facts consistent with what readers see.

Use **Preview JSON-LD** to inspect the proposed structure. Save and view the public source for `application/ld+json`. The editor also links to Google's Rich Results Test for the published URL. Its eligibility checks depend on the selected type and data present.

For visible questions and answers, use the [FAQ block](/docs/editor/faq-block). To add a navigable trail, use the [breadcrumbs block](/docs/editor/breadcrumbs-block).

## Fields by schema type

Use the detailed examples for [articles](/docs/reference/article-schema), [events](/docs/reference/event-schema), [job postings](/docs/reference/job-schema), [how-to guides](/docs/reference/howto-schema), [recipes](/docs/reference/recipe-schema) and [courses](/docs/reference/course-schema). To publish a browsable index of structured data for eligible pages, configure the [site-wide schema map](/docs/integrations/schema-map).

<Accordion title="Which preview should I use for a published page?">

The editor preview helps while making changes. After updating, use the public URL and check its page source or the Rich Results Test for the rendered markup.

</Accordion>

---
title: "Primary category"
description: "Choose which of a post's assigned categories represents its main place in the site hierarchy."
---

# Primary category

Choose which of a post's assigned categories represents its main place in the site hierarchy.

## Choose the main category route

```diagram
type: flow
label: "Primary category. Choose the main category route"
steps:
  - title: Assign categories
    description: Add the relevant WordPress categories to this post first.
  - title: Select the primary one
    description: Choose an already assigned category to represent the hierarchy.
  - title: Verify the path
    description: Review breadcrumbs and any post permalink that includes the category.
```

## Choose a representative category

Assign categories to the post first. Under **Praison AI SEO → General → Primary category**, choose an assigned category and update.

A guide filed under “Field guides” and “Spring” could use “Field guides” as its main route.

Check the published [breadcrumb trail](/docs/features/breadcrumbs). If your permalinks include the category, check the post URL too.

Removing a category from the post also makes it ineligible as that post’s primary category.

<Accordion title="Why is the category I want missing from the selector?">

Assign the category to the post and check the selector again. The primary option must belong to that post's assigned categories.

</Accordion>

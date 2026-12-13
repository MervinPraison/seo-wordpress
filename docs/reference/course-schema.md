# Course schema

Use Course for a page that describes an educational course. A single listing can identify the course, summarize what students learn, and identify the provider.

## Describe a course accurately

```diagram
type: flow
label: "Course schema. Describe a course accurately"
steps:
  - title: Describe the curriculum
    description: Use the visible course page to establish the name and subject.
  - title: Choose Course
    description: Set the page type and confirm the provider configured in site identity.
  - title: Verify the public node
    description: Check the course name, description, provider and URL after saving.
```

## Set the course fields

<Steps>
<Step title="Prepare the visible course page">

Enter the course name and a description of the curriculum in the page's SEO fields. Make sure the visible course page supports both.

</Step>
<Step title="Choose the course type">

In **Schema**, choose **Course** and update. The provider name comes from the [site identity](../getting-started/site-identity.md).

</Step>
<Step title="Verify the published fields">

Inspect the published JSON-LD and check the `Course` node's name, description, provider, and URL. If the provider is wrong across multiple courses, review the site identity before editing them individually.

</Step>
</Steps>

This type describes the course page. Lesson enrollment, schedules, and payment processing belong to your course platform.

<Accordion title="Where should I correct a provider name shared by several courses?">

Review the site identity settings first. The course markup takes the provider name from those settings.

</Accordion>

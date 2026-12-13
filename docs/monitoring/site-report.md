# Site SEO report and HTML export

Create a shareable snapshot of SEO metadata coverage. Use it to show an editor how much published content has SEO fields and which recent posts to review.

```diagram
type: flow
label: Share an SEO snapshot
steps:
  - title: Generate the report
    description: Use Unified Reports to capture the current timestamp, published content totals and SEO metadata coverage.
  - title: Read the sample
    description: Recent scores cover up to ten posts. Select a particular article for deeper per-post analysis.
  - title: Export the snapshot
    description: Download the HTML after the report is generated, then verify its timestamp and totals before sharing it.
```

## Generate a shareable report

<Steps>
<Step title="Open Unified Reports">

Open **AISEO → Advanced → Unified Reports** with permission to manage AISEO settings.

</Step>

<Step title="Review the coverage">

Select **Generate Full Report**. Review the timestamp, published-post counts, posts with SEO metadata, and recent post scores.

</Step>

<Step title="Export and verify">

Select **Export Report (HTML)** after the report loads. Open the downloaded HTML file and compare its timestamp and totals with the screen.

</Step>
</Steps>

<Accordion title="What counts toward coverage and recent scores?">

| Report figure | Scope |
| --- | --- |
| Published content | Public post types, excluding attachments. |
| Recent scores | Up to ten posts. |
| Analyzed posts | A saved focus keyword contributes to this dashboard count. |

</Accordion>

For a detailed breakdown of one post's readability, links, images, and technical factors, generate a [per-post report](/docs/integrations/post-report).

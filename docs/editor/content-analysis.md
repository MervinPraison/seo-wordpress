---
title: "Content analysis and live SEO score"
description: "Use individual checks to find a specific revision in a post, then repeat the analysis after making the change."
---

# Content analysis and live SEO score

Use individual checks to find a specific revision in a post, then repeat the analysis after making the change.

## Choose the right analysis surface

```diagram
type: graph
label: "Content analysis and live SEO score. Choose the right analysis surface"
direction: LR
nodes:
  - id: topic
    title: Choose the right analysis surface
    description: Why do live and saved analyses show different results? The live editor can include unsaved changes, while the dashboard reads the saved post.
  - id: choice1
    title: Live draft
    description: Use the sidebar to watch the writing checks while revising the article.
  - id: choice2
    title: Saved post
    description: Choose the dashboard analysis to assess the version currently stored in WordPress.
  - id: choice3
    title: Public performance
    description: Use Search Console when the question concerns actual clicks or impressions.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Analyze a specific revision

<Tabs>
<Tab title="Current draft">

The editor’s live score includes your unsaved changes. Watch the individual checks as you revise.

</Tab>
<Tab title="Saved post">

Open **AISEO → SEO Tools → Content Analysis**, select the post and choose **Analyze Content**. Review the overall score and the individual checks.

</Tab>
</Tabs>

If a page scores poorly on links, look for a passage where another article would help the reader. Add a descriptive link, save, and analyze the post again.

Other checks cover focus phrase placement, metadata length, headings and readability. Search Console reports the page’s actual search performance.

- Choose phrases with [focus keywords](/docs/editor/focus-keywords).
- Review sentence and paragraph structure with [readability](/docs/editor/readability).
- Find a useful destination with [internal link suggestions](/docs/content/internal-links).

- Inspect a published post in detail with [advanced content analysis](/docs/reference/advanced-content-analysis).

<Accordion title="Why do live and saved analyses show different results?">

The live editor can include unsaved changes, while the dashboard reads the saved post. Update the article, rerun the saved analysis and compare an individual check.

</Accordion>

<Accordion title="Why did my link count change?">

The saved-post analysis counts distinct link destinations. Links to two sections of the same URL count once. It reads relative links, HTML anchors and Divi button or module link URLs without running shortcodes.

A link marked `sponsored`, `ugc` or `nofollow` still counts as a link. Keep those labels when appropriate. A link to a different website stays external even if its query mentions your domain.

</Accordion>

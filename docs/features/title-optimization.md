---
title: "SEO titles"
description: "Give a post a search title that explains its subject even when the reader sees it out of context."
---

# SEO titles

Give a post a search title that explains its subject even when the reader sees it out of context.

## Choose where to change the wording

```diagram
type: graph
label: "SEO titles. Choose where to change the wording"
direction: LR
nodes:
  - id: topic
    title: Choose where to change the wording
    description: How can I test the effect of a brand suffix? Review the page with its complete title in both desktop and mobile previews.
  - id: choice1
    title: Article heading
    description: Edit the WordPress title when the heading on the article itself should change.
  - id: choice2
    title: Custom search title
    description: Write an SEO title in the post editor to give one page different search wording.
  - id: choice3
    title: Reusable suffix
    description: Use a title template for a consistent site name or brand suffix across a post type.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Write a search title

<Steps>
<Step title="Open the post controls">

Edit a post and open **Praison AI SEO → General** in the block editor, or the SEO metabox in the Classic Editor.

</Step>
<Step title="Name the subject first">

In **SEO title**, put the subject first. For a post headed “What we saw in April”, try “April wildflowers on the North Downs”.

</Step>
<Step title="Compare preview sizes">

Check the character and pixel-width meters and compare the [mobile and desktop previews](/docs/editor/search-preview). Save or update the post.

</Step>
</Steps>

## Check the result

Open the public URL. The browser tab and the page source's `<title>` should reflect your saved SEO title. The heading in the article is controlled by the WordPress post title. If many pages need the same brand suffix, configure a [title template](/docs/editor/title-templates). A saved custom title takes precedence over that site's format.

<Accordion title="How can I test the effect of a brand suffix?">

Review the page with its complete title in both desktop and mobile previews. Place the identifying subject early enough to survive a narrower display.

</Accordion>

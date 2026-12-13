---
title: "Social cards and previews"
description: "Choose the headline, description and image that social platforms can read when someone shares a link."
---

# Social cards and previews

Choose the headline, description and image that social platforms can read when someone shares a link.

## Build the share card

```diagram
type: graph
label: "Social cards and previews. Build the share card"
direction: LR
nodes:
  - id: topic
    title: Build the share card
    description: What if a platform still shows the old picture? Inspect og:image in the public page source and open that image URL.
  - id: choice1
    title: Headline and summary
    description: Choose social wording that makes the destination clear to someone following a shared link.
  - id: choice2
    title: Image
    description: Select an image that still shows its subject when cropped for a card.
  - id: choice3
    title: X card layout
    description: Compare the summary and large-image options on the same post.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Edit and verify the card

Open the post's **Praison AI SEO → Social** tab. Enter the Open Graph details and check the Facebook preview. Switch to the X preview to see the same share headline, description and image in its card layout. Choose the summary or large-image card type as appropriate. Use an image that communicates the subject even when cropped.

For an article about plant identification, try an informative close-up for the share image and a headline such as “Tell these two yellow flowers apart”. You can keep a more descriptive [search title](/docs/features/title-optimization) for the same page.

Save, then inspect the public source for `og:title`, `og:image` and `twitter:card`. A platform may cache the first preview it fetched, so check the actual tags before changing the post again.

Set the [default sharing image](default-social-image.md) for posts without their own picture.

[Set the default X card and account](default-x-card.md).

<Accordion title="What if a platform still shows the old picture?">

Inspect og:image in the public page source and open that image URL. If the correct URL is present, the platform may still be using its cached share preview.

</Accordion>

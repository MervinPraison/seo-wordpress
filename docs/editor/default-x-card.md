# Default X card type and account

Set the fallback card layout and publisher account for posts that use automatic X card settings.

## Choose the X card layout

```diagram
type: graph
label: "Default X card type and account. Choose the X card layout"
direction: LR
nodes:
  - id: topic
    title: Choose the X card layout
    description: How do I give an individual post a different layout? Set the card type in that post's Social panel, save and check twitter:card in the source.
  - id: choice1
    title: Site default
    description: Set the preferred summary or large-image card for posts using automatic settings.
  - id: choice2
    title: Post override
    description: Select a different X card type for one article in its Social panel.
  - id: choice3
    title: Rendered card
    description: Inspect the published twitter:card value to see the result of that choice.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Set the fallback card

<Steps>
<Step title="Open social settings">

Open **AISEO → Settings → Social & Schema**.

</Step>
<Step title="Set account and card type">

Enter the site’s **X username** and choose its **Default X card type**.

- **Summary** gives the post a compact card.
- **Summary with large image** emphasizes the picture.

</Step>
<Step title="Verify the published tags">

Save and inspect a public post that uses the automatic card type. Look for `twitter:card` and, if a username was configured, `twitter:site` in the source.

</Step>
</Steps>

Choose an explicit card type in the [post's Social tab](social-previews.md) to override the fallback. Add a [default sharing image](default-social-image.md) for posts without suitable images.

<Accordion title="How do I give an individual post a different layout?">

Set the card type in that post's Social panel, save and check twitter:card in the source. Other posts can keep the site default.

</Accordion>

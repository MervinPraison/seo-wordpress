# Set a custom breadcrumb title

Give a long article title a shorter label in the breadcrumb trail. A post titled “Identifying bluebells in spring in the British Isles” could appear as “Identifying bluebells” in the trail.

## Three labels on one article

```diagram
type: graph
label: "Set a custom breadcrumb title. Three labels on one article"
direction: LR
nodes:
  - id: topic
    title: Three labels on one article
    description: Why does the browser tab still show the longer title? The breadcrumb field controls the trail label.
  - id: choice1
    title: Article heading
    description: The WordPress post title names the article in its content.
  - id: choice2
    title: Search title
    description: The SEO title supplies the document title shown to crawlers.
  - id: choice3
    title: Breadcrumb label
    description: A custom breadcrumb title shortens the final trail item independently.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Set and check the trail label

<Steps>
<Step title="Open the advanced controls">

Open the post's SEO sidebar and select **Advanced → Breadcrumb title**.

</Step>
<Step title="Enter the trail label">

Enter the short label and update the post. Leave the field empty to use the post title.

</Step>
<Step title="Check the published trail">

Open the published post with [breadcrumbs](../features/breadcrumbs.md) enabled and check the last label. The page heading and search title have their own fields.

</Step>
</Steps>

Choose the [primary category](primary-category.md) to control the category that precedes the post label.

<Accordion title="Why does the browser tab still show the longer title?">

The breadcrumb field controls the trail label. Edit the SEO title if you also want different wording in the browser tab.

</Accordion>

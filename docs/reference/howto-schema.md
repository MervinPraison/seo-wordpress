# How-to schema

Use HowTo for an article that teaches a sequence of actions. For example, a guide to repotting a fern could have a numbered list for preparing the pot, moving the root ball, and watering.

## Convert a visible procedure into steps

```diagram
type: flow
label: "How-to schema. Convert a visible procedure into steps"
steps:
  - title: Write an ordered list
    description: Use a numbered list containing at least two non-empty actions.
  - title: Select HowTo
    description: Save the post with the how-to schema type.
  - title: Compare the step order
    description: Inspect the public step entries against the visible procedure.
```

## Prepare the procedure

<Steps>
<Step title="Write a numbered procedure">

Write the actual instructions in a WordPress numbered List block or an HTML ordered list. Include at least two non-empty items.

</Step>
<Step title="Select the schema type">

Open the editor's **Schema** tab, choose the how-to type, and update the post.

</Step>
<Step title="Verify the steps">

Inspect the published JSON-LD for `HowTo` and its `step` entries. Compare their text and order with the visible instructions.

</Step>
</Steps>

The generator uses the first ordered list with at least two usable steps. Put the procedure ahead of any unrelated numbered list. If no qualifying list exists, the plugin falls back to Article markup. See [schema previews](../editor/schema.md) for how to inspect the graph.

<Accordion title="Why does the output show Article markup after I selected HowTo?">

Check that the saved article contains an ordered list with at least two usable items. Keep unrelated numbered lists after the actual procedure.

</Accordion>

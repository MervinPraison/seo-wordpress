# How-to schema

Use HowTo for an article that teaches a sequence of actions. For example, a guide to repotting a fern could have a numbered list for preparing the pot, moving the root ball, and watering.

1. Write the actual instructions in a WordPress numbered List block or an HTML ordered list. Include at least two non-empty items.
2. Open the editor's **Schema** tab, choose the how-to type, and update the post.
3. Inspect the published JSON-LD for `HowTo` and its `step` entries. Compare their text and order with the visible instructions.

The generator uses the first ordered list with at least two usable steps. Put the procedure ahead of any unrelated numbered list. If no qualifying list exists, the plugin falls back to Article markup. See [schema previews](../editor/schema.md) for how to inspect the graph.

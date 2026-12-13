# Recipe schema

For a recipe, the plugin derives ingredients and cooking instructions from the lists in your post. Use actual WordPress List blocks so the saved content contains list elements.

## Turn two visible lists into recipe markup

```diagram
type: flow
label: "Recipe schema. Turn two visible lists into recipe markup"
steps:
  - title: List ingredients
    description: Write at least two non-empty ingredients in a bulleted list.
  - title: Number the instructions
    description: Use an ordered preparation list with at least two usable steps.
  - title: Validate the recipe
    description: Select Recipe and compare recipeIngredient and recipeInstructions with the visible lists.
```

## Prepare ingredients and steps

<Steps>
<Step title="Write the two lists">

Write the ingredients and preparation as separate lists. Keep unrelated lists after these.

- **Ingredients:** At least two non-empty bulleted items.
- **Preparation:** At least two non-empty numbered steps.

</Step>
<Step title="Choose Recipe">

Set the post's **Schema type** to **Recipe**, add a meaningful SEO title and description, and update. Add a featured image if available.

</Step>
<Step title="Check ingredients and order">

Check the published JSON-LD for `Recipe`, `recipeIngredient`, and `recipeInstructions`. Compare quantities and step order against the visible recipe.

</Step>
</Steps>

If either list lacks the required items, the plugin produces Article markup instead. A bold heading followed by separate paragraphs does not create a list. See [schema previews](../editor/schema.md).

<Accordion title="Why did the plugin emit Article rather than Recipe?">

Check both list types in the saved article. A heading followed by plain paragraphs supplies neither the ingredient list nor the numbered instructions the generator needs.

</Accordion>

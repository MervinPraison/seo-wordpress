# Recipe schema

For a recipe, the plugin derives ingredients and cooking instructions from the lists in your post. Use actual WordPress List blocks so the saved content contains list elements.

1. Put ingredients in a bulleted list and preparation steps in a numbered list. Each needs at least two non-empty items. Keep unrelated lists after these.
2. Set the post's **Schema type** to **Recipe**, add a meaningful SEO title and description, and update. Add a featured image if available.
3. Check the published JSON-LD for `Recipe`, `recipeIngredient`, and `recipeInstructions`. Compare quantities and step order against the visible recipe.

If either list lacks the required items, the plugin produces Article markup instead. A bold heading followed by separate paragraphs does not create a list. See [schema previews](../editor/schema.md).

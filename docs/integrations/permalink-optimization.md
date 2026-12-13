# Preview shorter permalinks

The permalink optimizer suggests changes to a post's slug using its current words and saved focus keyword. Use it when a long address obscures the page topic or carries unnecessary words.

```diagram
type: flow
label: Review a new slug
steps:
  - title: Capture the old URL
    description: Record the current published URL and the post's focus keyword before changing a slug.
  - title: Preview the proposal
    description: Run the optimizer without --apply and inspect the words it removes. Keep terms that matter to your reader.
  - title: Test both addresses
    description: After applying a change, open the new address and follow the old address to verify its destination.
```

## Preview a slug change

<Steps>
<Step title="Identify the post">

Find the post ID and review its saved focus keyword.

</Step>

<Step title="Inspect the proposed slug">

Replace `123` with the post ID and run either preview command. Compare the original slug, proposed slug, removed words, and suggestions.

```sh
wp aiseo permalink optimize 123
wp aiseo permalink optimize 123 --format=json
```

</Step>

<Step title="Apply a reviewed change">

Record the old permalink. If the new address suits the article, run the same command with `--apply`.

</Step>
</Steps>

<Accordion title="Can I preview more than one post?">

For a site overview, run `wp aiseo permalink analyze`. For a bounded preview across posts, use `wp aiseo permalink bulk --post-type=post --limit=10`.

</Accordion>

1. Open the new URL and confirm that the intended page loads.
2. Visit the old URL and check its destination. If it no longer resolves, check the redirect manager.

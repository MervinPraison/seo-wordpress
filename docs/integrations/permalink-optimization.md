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

Run the preview below, replacing 123 with the actual ID. Compare the original and proposed slug, removed words, and suggestions.

</Step>

<Step title="Apply a reviewed change">

If the new address is appropriate, run the same command with `--apply`. Record the old permalink first so you can check it after the update.

</Step>
</Steps>

```sh
wp aiseo permalink optimize 123
wp aiseo permalink optimize 123 --format=json
```

<Accordion title="Can I preview more than one post?">

For a site overview, run `wp aiseo permalink analyze`. For a bounded preview across posts, use `wp aiseo permalink bulk --post-type=post --limit=10`.

</Accordion>

After applying a change, open both the new URL and the previous URL. Verify that the new page loads and that visitors following the old link reach the intended page. Check the redirect manager if the old address no longer resolves.

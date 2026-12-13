# Preview shorter permalinks

The permalink optimizer suggests changes to a post's slug using its current words and saved focus keyword. Use it when a long address obscures the page topic or carries unnecessary words.

1. Find the post ID and review its saved focus keyword.
2. Run the preview below, replacing 123 with the actual ID. Compare the original and proposed slug, removed words, and suggestions.
3. If the new address is appropriate, run the same command with `--apply`. Record the old permalink first so you can check it after the update.

```sh
wp aiseo permalink optimize 123
wp aiseo permalink optimize 123 --format=json
```

For a site overview, run `wp aiseo permalink analyze`. For a bounded preview across posts, use `wp aiseo permalink bulk --post-type=post --limit=10`.

After applying a change, open both the new URL and the previous URL. Verify that the new page loads and that visitors following the old link reach the intended page. Check the redirect manager if the old address no longer resolves.

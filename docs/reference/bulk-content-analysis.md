# Analyze a batch of published posts

Run the advanced analyzer across a small group to find pages to review. For example, inspect ten published pages and show ones with scores below 70.

```sh
wp aiseo advanced bulk --post-type=page --limit=10 --min-score=70
```

The result shows the scores for the matching pages. Select one post and run [its individual analysis](advanced-content-analysis.md) to see the details behind the score. If you only need readability results, use `wp aiseo readability bulk` and consult [readability](../editor/readability.md) for interpreting those checks. The results describe the plugin's content checks. Search Console provides observed performance.

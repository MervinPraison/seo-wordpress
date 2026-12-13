# Analyze a batch of published posts

Run the advanced analyzer across a small group to find pages to review. For example, inspect ten published pages and show ones with scores below 70.

## Narrow a batch to one revision

```diagram
type: flow
label: "Analyze a batch of published posts. Narrow a batch to one revision"
steps:
  - title: Select the sample
    description: Choose a post type and an intentional limit for the bulk run.
  - title: Inspect lower scores
    description: Use the score threshold to focus the review on a smaller set of saved posts.
  - title: Open one result
    description: Run its individual analysis to find the specific issue behind the number.
```

## Run a bounded analysis

```sh
wp aiseo advanced bulk --post-type=page --limit=10 --min-score=70
```

The result shows the scores for the matching pages. Select one post and run [its individual analysis](advanced-content-analysis.md) to see the details behind the score. If you only need readability results, use `wp aiseo readability bulk` and consult [readability](../editor/readability.md) for interpreting those checks. The results describe the plugin's content checks. Search Console provides observed performance.

<Accordion title="Why can two posts with the same score need different work?">

The score summarizes several checks. Review the individual results for each post before deciding whether to change metadata, content or links.

</Accordion>

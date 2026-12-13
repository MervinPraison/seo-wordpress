# Retrieve saved post SEO reports

Read any report records stored for a post. This is useful when an editor wants to inspect a report again without recalculating it.

```sh
wp aiseo report history 123 --limit=5
```

Substitute your post ID. A REST client with permission to edit that post can also request `GET /wp-json/aiseo/v1/report/history/123`. Review the generated date and the section scores in the returned records.

The normal report generator updates the saved report for a post. An installation may return just one record, even after several runs. For a before-and-after comparison, save the first [unified report](post-report.md) output before generating the next.

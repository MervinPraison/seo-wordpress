# Retrieve saved post SEO reports

Read any report records stored for a post. This is useful when an editor wants to inspect a report again without recalculating it.

```diagram
type: flow
label: Compare saved reports
steps:
  - title: Read the saved result
    description: Read report history for the target post and check its generated date before using it as a baseline.
  - title: Save a baseline
    description: Keep a copy of the first unified report output before changing the post or recalculating.
  - title: Compare the results
    description: Generate the updated report and compare the same sections against your saved baseline.
```

## Read a stored report

<Tabs>
<Tab title="WP-CLI">

Replace `123` with the post ID.

```sh
wp aiseo report history 123 --limit=5
```

</Tab>
<Tab title="REST API">

With permission to edit the target post, request `GET /wp-json/aiseo/v1/report/history/123` using its ID.

</Tab>
</Tabs>

Check the generated date and section scores in the returned records.

<Accordion title="Why do I only see one stored record?">

The generator updates the saved report for a post, so the installation can return a single record after several runs.

For a before-and-after comparison, save the first [unified report](post-report.md) output before generating the next.

</Accordion>

# Short taxonomy archive URLs

Turn `/category/guides/fieldwork/` into `/guides/fieldwork/` when the shorter path is available.

Praison AI SEO preserves the term hierarchy and checks WordPress rewrite rules for conflicts.

```diagram
type: flow
label: How a category gets a shorter archive path
numbered: true
steps:
  - title: Requested path
    description: Select a public hierarchical taxonomy with pretty permalinks enabled.
  - title: Collision check
    description: Reserved routes, existing pages and two selected taxonomies can conflict with a shortened path.
  - title: Generated link
    description: WordPress uses the shorter path when available and retains the original base on a conflict.
```

<Steps>
<Step title="Check permalinks">

Use WordPress pretty permalinks. Open **AISEO → Settings → Search Appearance → Crawl cleanup**.

</Step>
<Step title="Select the taxonomy">

Under **Remove the URL base for these taxonomies**, select a public hierarchical taxonomy, then save. Each selected taxonomy is evaluated separately.

</Step>
<Step title="Test a parent and child">

Open **Posts → Categories**, choose **View** on the term, and inspect the resulting archive and canonical. Test a child archive too.

</Step>
</Steps>

Use the link WordPress generates when updating menus. Test existing inbound links separately and [add a redirect](redirects.md) if needed.

<AccordionGroup>
<Accordion title="Why does my archive keep its original base?">

The original base stays in place when any of these conditions apply.

- A page already owns the shorter path.
- The path matches a reserved route.
- Two selected taxonomies request the same path.

</Accordion>
</AccordionGroup>

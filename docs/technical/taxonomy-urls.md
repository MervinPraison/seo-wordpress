# Short taxonomy archive URLs

Turn a category path such as `/category/guides/fieldwork/` into `/guides/fieldwork/` when the shorter path is available. The plugin preserves the term hierarchy and checks the site's rewrite rules for conflicts.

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

<AccordionGroup>
<Accordion title="Why does my archive keep its original base?">

If a page already owns the shorter path, a reserved route matches it, or two selected taxonomies request the same path, the plugin keeps the original base. Use the link WordPress generates when updating menus. Inspect existing inbound URLs separately when planning a migration and [add a redirect](redirects.md) if needed.

</Accordion>
</AccordionGroup>

# SEO change history

Restore an earlier search title without losing changes to the rest of the page.

```diagram
type: flow
label: Restore a single field
steps:
  - title: Open the post
    description: Look below the editor for SEO change history.
  - title: Compare two values
    description: Expand a change to see what the editor or import replaced.
  - title: Restore and reload
    description: Confirm in a new tab, reload other editors and check the public result.
```

<Steps>
<Step title="Pick a field">

Open **SEO change history**. The last 30 field changes include saved titles, descriptions, primary categories, social text, canonical URLs and indexing choices. Tracking starts after the upgrade.

</Step>
<Step title="Preview the previous value">

Select **Review and restore this field** on its latest change. Check both values. Restoring **Default** removes the override so the site template can apply.

</Step>
<Step title="Check the result">

Confirm the restore, reload any open editor and view the page source. If someone has changed that field, reload the history before trying again.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="How do I check whether a change helped?">

Open the page’s [Search Console report](/docs/monitoring/search-console) and compare search trends around the recorded date. Allow time for recrawling. Seasonality, other edits and demand can also affect clicks.

</Accordion>
<Accordion title="Can I roll back an entire migration?">

Use a database backup for a complete restore. Field history covers individual post fields. Global templates, taxonomy settings, redirect rules and page content need their own backup.

</Accordion>
</AccordionGroup>

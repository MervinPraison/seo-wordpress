# Metadata variation test records

Praison AI SEO 5.2.0 can store candidate descriptions and initialize a test record. A successful WP-CLI response means it saved the candidates, start time and zeroed counters.

Version 5.2.0 includes no automatic traffic split or click collection for those counters.

## Trace a variation test record

```diagram
type: flow
label: "Metadata variation test records. Trace a variation test record"
steps:
  - title: Save candidate descriptions
    description: Create and save the set of alternatives for the intended post.
  - title: Inspect the candidate set
    description: Check the saved candidates before initializing a fresh record.
  - title: Track real outcomes separately
    description: Choose the public description and follow observed traffic for the page in Search Console.
```

## Inspect and initialize a record

<Steps>
<Step title="Save the alternatives">

Generate and save [metadata variations](../content/meta-variations.md) for the post.

</Step>
<Step title="Inspect the stored set">

Inspect the saved candidates with `wp aiseo meta-variations-get 123`, substituting your post ID.

</Step>
<Step title="Initialize a fresh record">

If you need a fresh test record, run `wp aiseo meta-variations-test 123`. Running it again replaces that post's record and resets its counters.

</Step>
</Steps>

For a manual trial, save the chosen description and record the change date. Follow that page’s later clicks and impressions in [Search Console](../monitoring/search-console.md). Query mix and position changes can affect the comparison.

<Accordion title="What does a successful test initialization measure?">

It stores the candidates, start time and zeroed counters. The plugin does not split visitors or collect clicks for that record in version 5.2.0.

</Accordion>

# AI backlink quality assessment

When you track a link from another site, you can ask your configured [AI provider](../integrations/ai-providers.md) to assess its recorded source URL, target URL, anchor text, and follow status. These fields are sent to the provider. Its assessment can suggest questions for a manual review.

```diagram
type: flow
label: Review a tracked backlink
steps:
  - title: Find the record
    description: List saved backlinks and copy the ID for the referring page you intend to review.
  - title: Request an assessment
    description: The configured provider receives the recorded source URL, target URL, anchor text and follow status.
  - title: Inspect the source
    description: Read the factors alongside the score. Open the referring page to evaluate its placement and usefulness to a reader.
```

## Assess an existing record

<Steps>
<Step title="Track the link">

Add the referring page through [backlink monitoring](backlinks.md).

</Step>

<Step title="Find its record ID">

Run `wp aiseo backlink list` from the WordPress installation and copy the record ID.

</Step>

<Step title="Run the analysis">

Run `wp aiseo backlink analyze bl_abc123 --format=json`, substituting that ID.

</Step>

<Step title="Review the source">

Read the factors and recommendations alongside the score. Open the actual source page to see where the link appears, what surrounds it, and whether it helps readers.

</Step>
</Steps>

<Accordion title="Does the quality score prove the link still exists?">

Use **Check** to see whether the source still contains the target URL. The AI assessment saves a score, quality level, and analysis time for your own review. Google’s valuation of the link is unavailable here.

</Accordion>

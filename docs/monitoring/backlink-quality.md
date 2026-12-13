# AI backlink quality assessment

Use your configured [AI provider](../integrations/ai-providers.md) to identify questions worth asking about a tracked backlink.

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

**What the provider receives.** The request includes the recorded source URL, target URL, anchor text, and follow status.

<Steps>
<Step title="Track the link">

Add the referring page through [backlink monitoring](backlinks.md).

</Step>

<Step title="Find its record ID">

From the WordPress installation, list the records and copy the ID for the referring page.

```sh
wp aiseo backlink list
```

</Step>

<Step title="Run the analysis">

Replace `bl_abc123` with the saved record ID.

```sh
wp aiseo backlink analyze bl_abc123 --format=json
```

</Step>

<Step title="Review the source">

Read the factors and recommendations alongside the score. Open the actual source page to see where the link appears, what surrounds it, and whether it helps readers.

</Step>
</Steps>

<Accordion title="Does the quality score prove the link still exists?">

Use **Check** to see whether the source still contains the target URL.

AI assessment stores a score, quality level, and analysis time for your review. Google’s valuation of the link is unavailable here.

</Accordion>

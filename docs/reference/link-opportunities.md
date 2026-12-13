# Find places to add an internal link

Find places to link where an existing post mentions a related article's title.

The command searches saved content and uses [internal link suggestions](../content/internal-links.md) to find destinations.

## Interpret a suggested placement

```diagram
type: graph
label: "Find places to add an internal link. Interpret a suggested placement"
direction: LR
nodes:
  - id: topic
    title: Interpret a suggested placement
    description: Does an exact match prove the link belongs there? Read the complete sentence and visit the destination.
  - id: choice1
    title: Exact title match
    description: The saved source already contains the title of a suggested destination.
  - id: choice2
    title: Contextual suggestion
    description: The pages appear related and a suitable anchor may be proposed.
  - id: choice3
    title: No useful match
    description: Keep the original passage when no destination adds information for the reader.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Check the suggested placement

```bash
wp aiseo internal-linking opportunities 123 --format=json
```

Replace `123` with the source post ID. Read the result by match type:

| Result | Meaning |
| --- | --- |
| `exact_match` | The suggested destination’s title appears in the source post. |
| `contextual` | A related destination was found. The result may include proposed anchor text. |
| Empty result | The plugin may have found no suitable related post. |

Open both articles and choose a placement that helps the reader.

Insert the link in the source article, save, and follow it from the public page. The [link distribution report](link-distribution.md) shows which destinations are now linked from that post.

<Accordion title="Does an exact match prove the link belongs there?">

Read the complete sentence and visit the destination. A shared title is a helpful starting point only when the link actually supports the reader's next step.

</Accordion>

# Declare Content-Signal preferences

Content-Signal adds a site-wide declaration to the WordPress-generated robots.txt. It lets you express distinct preferences for search, use as AI input, and AI training.

```diagram
type: graph
label: Content preferences
direction: LR
nodes:
  - title: Choose a purpose
    description: The three declarations are independent. An unspecified preference is omitted from the robots.txt line.
    id: n0
  - title: Search
    description: Set search to declare your preference for search use. Inspect its value in the public file.
    id: n1
  - title: AI input
    description: Set ai-input to declare a preference for using site content to ground responses.
    id: n2
  - title: AI training
    description: Set ai-train to declare a preference for model training, independently of search and grounding.
    id: n3
edges:
  - from: n0
    to: n1
  - from: n0
    to: n2
  - from: n0
    to: n3
```

## Set your preferences

| Field | Meaning in the plugin |
| --- | --- |
| `search` | Use for search. |
| `ai-input` | Use as input or grounding for AI responses. |
| `ai-train` | Use for training AI models. |

Switch to **Advanced** mode and open **AISEO → Settings → Search Appearance**. Enable **Content-Signal (robots.txt)**, choose the values for the three activities, and save. Entries set to an unspecified value are omitted.

Open your public `/robots.txt` and look for a block like the following if these are the preferences you selected:

```text
User-agent: *
Content-Signal: search=yes, ai-input=yes, ai-train=no
```

<Accordion title="How does this relate to named crawler rules?">

Publication is opt-in and depends on the site being public. This line communicates a preference. Individual crawlers decide how to interpret it. To publish access rules for named bots, configure [AI crawler rules](/docs/integrations/ai-crawler-rules).

</Accordion>

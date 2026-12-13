# Declare Content-Signal preferences

Content-Signal adds a site-wide declaration to the WordPress-generated robots.txt. It lets you express distinct preferences for search, use as AI input, and AI training.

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

Publication is opt-in and depends on the site being public. This line communicates a preference. Individual crawlers decide how to interpret it. To publish access rules for named bots, configure [AI crawler rules](/docs/integrations/ai-crawler-rules).

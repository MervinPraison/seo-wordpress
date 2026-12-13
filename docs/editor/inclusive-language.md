---
title: "Inclusive-language suggestions"
description: "Content analysis can flag a small set of English phrases and offer alternative wording."
---

# Inclusive-language suggestions

Content analysis can flag a small set of English phrases and offer alternative wording.

## Investigate a wording suggestion

```diagram
type: flow
label: "Inclusive-language suggestions. Investigate a wording suggestion"
steps:
  - title: Analyze saved text
    description: Run content analysis on a saved article and review its inclusive-language result.
  - title: Locate the phrase
    description: Inspect the matched phrase and suggested wording in the analysis data.
  - title: Decide in context
    description: Keep quotations accurate and choose a suitable alternative for your own prose.
```

## Review the wording in context

Run **AISEO → SEO Tools → Content Analysis** on a saved article and look for the **inclusive language** score in the results. For the exact matches and alternatives, the authenticated `POST /wp-json/aiseo/v1/analyze` endpoint accepts a `post_id` you can edit and returns them under `analyses.inclusive_language.issues`. Review each phrase with the surrounding sentence in mind. For example, an article about staffing might replace “additional manpower” with “additional staff”. A quotation or official title may need its original wording.

Edit the passage yourself, save the post and run the analysis again. A matched phrase disappears from the suggestions when the stored wording changes. These checks offer editorial feedback independently of the overall SEO score. The phrase list covers selected English terms and does not assess every accessibility or language issue.

<Accordion title="Will accepting a suggested phrase change the overall SEO score?">

The inclusive-language check offers editorial feedback separately from the score calculation. Save and rerun analysis to see whether the phrase still matches.

</Accordion>

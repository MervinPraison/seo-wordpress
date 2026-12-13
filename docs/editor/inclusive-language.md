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

Run **AISEO → SEO Tools → Content Analysis** on a saved article. Look for the **inclusive language** score in the results.

Read each flagged phrase in its sentence. For example, “additional staff” may fit a staffing article better than “additional manpower”. A quotation or official title may need its original wording.

<Accordion title="How do I retrieve the matched phrases and alternatives?">

Send an authenticated `POST /wp-json/aiseo/v1/analyze` request with a `post_id` you can edit. Read the matches in `analyses.inclusive_language.issues`.

</Accordion>

Edit the passage, save the post and run the analysis again. When the saved wording changes, the phrase should disappear from the matches.

The check covers selected English terms. It provides feedback independently of the overall SEO score and reviews only part of a page’s language and accessibility.

<Accordion title="Will accepting a suggested phrase change the overall SEO score?">

The inclusive-language check offers editorial feedback separately from the score calculation. Save and rerun analysis to see whether the phrase still matches.

</Accordion>

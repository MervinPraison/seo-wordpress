---
title: "Focus and secondary keywords"
description: "Give the content analyzer the main phrase you want a page to answer and any closely related phrases."
---

# Focus and secondary keywords

Give the content analyzer the main phrase you want a page to answer and any closely related phrases.

## Build a keyword set for one post

```diagram
type: graph
label: "Focus and secondary keywords. Build a keyword set for one post"
direction: LR
nodes:
  - id: topic
    title: Build a keyword set for one post
    description: What if two existing posts use the same focus keyword? Read both pages and compare their intended readers.
  - id: choice1
    title: Focus phrase
    description: Choose the single question or subject at the center of the article.
  - id: choice2
    title: Secondary phrases
    description: Add up to four related expressions that fit the same page.
  - id: choice3
    title: Repeated focus phrase
    description: Review the other post before deciding whether two pages answer different questions.
edges:
  - from: topic
    to: choice1
  - from: topic
    to: choice2
  - from: topic
    to: choice3
```

## Choose and save the phrases

In **Praison AI SEO → General**, enter one **Focus keyword**. Use a phrase a reader might actually type, such as “identify yellow wildflowers”. Add up to four related phrases in **Secondary keywords**, separated by commas. The checks examine placement in the title, URL, description, opening text and headings, among other signals.

If the analyzer flags another published post using that focus phrase, open it to compare the questions the two pages answer. A beginner’s identification guide and a seasonal flowering calendar can target different phrases.

Update the post and reopen its sidebar to check the saved keywords. The focus phrase guides analysis. For new topics to consider, see [keyword research](/docs/content/keyword-research).

<Accordion title="What if two existing posts use the same focus keyword?">

Read both pages and compare their intended readers. Keep separate targets when their purposes differ, such as identification advice and a seasonal calendar.

</Accordion>

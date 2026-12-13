# FAQ schema fields in the SEO sidebar

Use the sidebar's FAQ fields to describe questions and answers that readers can already see on a page.

1. Open the post's SEO sidebar and select **Schema → FAQ Schema → Add Question**.
2. Enter the complete question and answer exactly as the page presents them. Use **Preview JSON-LD** to inspect the proposed markup.
3. Update the post and look for a `FAQPage` node in the public JSON-LD when schema output is enabled.

The sidebar fields store structured data. Use the [FAQ block](faq-block.md) to display new questions and answers in the article itself. The schema output can also read supported Yoast and Rank Math FAQ blocks already in the article. If the same question appears in the sidebar and a supported block, review the resulting answer in the rendered schema.

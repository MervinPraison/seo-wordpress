# Metadata variation test records

Praison AI SEO 5.2.0 can store candidate descriptions and initialize a test record for a post. If you see an A/B test success message in WP-CLI, it means the candidate set, start time, and zeroed counters were saved. Version 5.2.0 has no built-in traffic split or click collector for those counters.

1. Generate and save [metadata variations](../content/meta-variations.md) for the post.
2. Inspect the saved candidates with `wp aiseo meta-variations-get 123`, substituting your post ID.
3. If you need a fresh test record, run `wp aiseo meta-variations-test 123`. Running it again replaces that post's record and resets its counters.

For a manual trial, save the selected description in the editor, record the change date, and follow the page's later impressions and clicks in [Search Console](../monitoring/search-console.md). Query mix and changes in position can also affect that comparison.

# Find places to add an internal link

When editing an established post, check whether a related article's title is already mentioned in its text. The opportunities command combines [internal link suggestions](../content/internal-links.md) with a search of the source post's saved content.

```bash
wp aiseo internal-linking opportunities 123 --format=json
```

Replace 123 with the source post ID. An `exact_match` means a suggested destination's title appears in the source. A `contextual` result identifies a related destination and can include proposed anchor text. Open both articles and choose a placement that helps the reader. An empty result can simply mean there was no suitable related post.

Insert the link in the source article, save, and follow it from the public page. The [link distribution report](link-distribution.md) shows which destinations are now linked from that post.

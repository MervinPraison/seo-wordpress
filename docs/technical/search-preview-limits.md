# Limit text, image, and video previews

Control the snippet, image or video a supporting search engine may show for a published post. The [editor’s search preview](../editor/search-preview.md) shows how your metadata may look.

```diagram
type: graph
label: Choose the part of a search preview to limit
direction: LR
nodes:
  - id: preview-policy
    title: Preview policy
    description: Set page-specific preferences in the post's SEO Advanced tab.
  - id: text
    title: Text
    description: Use a character limit for snippets, or request no snippet where appropriate.
  - id: image
    title: Image
    description: Set the preview size or apply the separate directive for indexing the page's images.
  - id: video
    title: Video
    description: Set a maximum preview length in seconds and check the robots tag after saving.
edges:
  - from: preview-policy
    to: text
  - from: preview-policy
    to: image
  - from: preview-policy
    to: video
```

| Control | What to expect in the robots meta tag |
| --- | --- |
| **No snippet** | `nosnippet` requests suppression of the text snippet and video preview. |
| **Max snippet (chars)** | `max-snippet:120`, for example, requests at most 120 characters. |
| **Max image preview** | `max-image-preview:none`, `standard`, or `large` sets an image preview size. |
| **Max video preview (sec)** | `max-video-preview:5`, for example, requests at most five seconds. |
| **Do not index images** | `noimageindex` requests exclusion of the page's images from image indexing. |

Open the post’s SEO **Advanced** tab and set the preview limit. Update the post and inspect the directives in its public `meta name="robots"` tag.

<AccordionGroup>
<Accordion title="Will the search result display my exact preview?">

Search engines choose what to show from the directives and page content they process. To control indexing of the page itself, use [robots meta indexing controls](robots-meta.md).

</Accordion>
</AccordionGroup>

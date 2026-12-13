# Limit text, image, and video previews

Use the post's SEO **Advanced** tab to ask supporting search engines to limit what they display from a published page. These directives differ from the [editor's search preview](../editor/search-preview.md), which shows how your own metadata may look.

| Control | What to expect in the robots meta tag |
| --- | --- |
| **No snippet** | `nosnippet` requests suppression of the text snippet and video preview. |
| **Max snippet (chars)** | `max-snippet:120`, for example, requests at most 120 characters. |
| **Max image preview** | `max-image-preview:none`, `standard`, or `large` sets an image preview size. |
| **Max video preview (sec)** | `max-video-preview:5`, for example, requests at most five seconds. |
| **Do not index images** | `noimageindex` requests exclusion of the page's images from image indexing. |

Update the post, view the public page source, and check the exact directives in `meta name="robots"`. Search engines choose what to display from the directives and page content they process. Use [robots meta indexing controls](robots-meta.md) for the page itself.

# Attachment page redirects

WordPress can give an uploaded image both a media file URL and an attachment page. Praison AI SEO can send visitors who land on the attachment page to its associated post.

```diagram
type: graph
label: Where an attachment page sends a visitor
direction: LR
nodes:
  - id: attachment-page
    title: Attachment page
    description: Request the attachment permalink in Media Library. A request to the media file itself takes a different route.
  - id: public-parent
    title: Public parent
    description: A published public parent without a password can receive the 301 redirect.
  - id: file-fallback
    title: File fallback
    description: A missing or ineligible parent can send the visitor to the file URL when one is available.
edges:
  - from: attachment-page
    to: public-parent
  - from: attachment-page
    to: file-fallback
```

<Steps>
<Step title="Choose the redirect behavior">

Open **AISEO → Settings → Search Appearance**. Find **Redirect attachment pages to the parent post, or to the file**, which is enabled by default.

</Step>
<Step title="Test the attachment page">

Save the setting. Open an attachment page permalink from **Media → Library** and compare its destination with the table below.

</Step>
</Steps>

| Attachment state | Expected destination |
|---|---|
| Parent is a published, public, password-free post | The parent's permalink |
| Parent is missing, unpublished or password-protected | The attachment file URL when available |

<AccordionGroup>
<Accordion title="How do I confirm the attachment redirect?">

Inspect the attachment-page request in the browser’s Network tab. Look for status 301 and the destination in its `Location` header.

A direct image-file request bypasses this test. If the page behaves differently, check whether WordPress or the host handles attachment pages first.

</Accordion>
</AccordionGroup>

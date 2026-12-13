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

Open **AISEO → Settings → Search Appearance** and find **Redirect attachment pages to the parent post, or to the file**. This switch is enabled by default in the plugin. Save the setting, then test an attachment page permalink from **Media → Library**.

| Attachment state | Expected destination |
|---|---|
| Parent is a published, public, password-free post | The parent's permalink |
| Parent is missing, unpublished or password-protected | The attachment file URL when available |

<AccordionGroup>
<Accordion title="How do I confirm the attachment redirect?">

The redirect uses status 301. Inspect the attachment-page request in your browser's Network tab and check its Location header. Visiting the image file directly tests a different URL. If WordPress or your host handles attachment pages before the plugin runs, check its attachment-page settings too.

</Accordion>
</AccordionGroup>

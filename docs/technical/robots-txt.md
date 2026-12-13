# Edit robots.txt

WordPress can serve a virtual `/robots.txt` with crawl instructions for the site. Praison AI SEO can append rules to that response and advertise the [sitemap index](../features/sitemap.md).

```diagram
type: graph
label: Which robots.txt reaches a crawler?
direction: LR
nodes:
  - id: request-robots-txt
    title: Request robots.txt
    description: Open the file on the exact host that serves the site's public pages.
  - id: virtual-response
    title: Virtual response
    description: WordPress can append the plugin's crawl rules and its sitemap address to this response.
  - id: static-or-cached-file
    title: Static or cached file
    description: A host-served file or cached response can take precedence. Compare the public text after saving.
edges:
  - from: request-robots-txt
    to: virtual-response
  - from: request-robots-txt
    to: static-or-cached-file
```

<Steps>
<Step title="Find extra rules">

Open **AISEO → Settings → Search Appearance** and find **Extra robots.txt rules**.

</Step>
<Step title="Enter crawl directives">

Enter one directive per line. Supported names include `User-agent`, `Allow`, `Disallow`, `Crawl-delay`, `Sitemap`, and `Host`. For example, on a site with a public print-view path:

```text
User-agent: *
Disallow: /print/
```

</Step>
<Step title="Inspect the public file">

Save and open `/robots.txt` on your own domain. Check the group, the literal path and any sitemap entry. Use the site's existing crawler preferences when choosing which group a rule belongs to.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Why do saved rules fail to appear?">

A static robots.txt served by your host can take precedence over the virtual response. If the saved lines do not appear, check for that file and any cached response. A disallow rule is guidance for crawlers and provides no access control. To ask for removal from search results, see [indexing controls](robots-meta.md).

</Accordion>
</AccordionGroup>

# Edit robots.txt

WordPress can serve a virtual `/robots.txt` with crawl instructions for the site. Praison AI SEO can append rules to that response and advertise the [sitemap index](../features/sitemap.md).

1. Open **AISEO → Settings → Search Appearance** and find **Extra robots.txt rules**.
2. Enter one directive per line. Supported names include `User-agent`, `Allow`, `Disallow`, `Crawl-delay`, `Sitemap`, and `Host`. For example, on a site with a public print-view path:

```text
User-agent: *
Disallow: /print/
```

3. Save and open `/robots.txt` on your own domain. Check the group, the literal path and any sitemap entry. Use the site's existing crawler preferences when choosing which group a rule belongs to.

A static robots.txt served by your host can take precedence over the virtual response. If the saved lines do not appear, check for that file and any cached response. A disallow rule is guidance for crawlers and provides no access control. To ask for removal from search results, see [indexing controls](robots-meta.md).

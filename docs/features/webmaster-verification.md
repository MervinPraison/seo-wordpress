# Webmaster verification

A verification tag lets a webmaster service check that you control a site's public homepage. Use this when the service offers HTML tag verification for your property.

| Provider | Tag name to look for in the homepage source |
| --- | --- |
| Google Search Console | `google-site-verification` |
| Bing Webmaster Tools | `msvalidate.01` |
| Yandex Webmaster | `yandex-verification` |
| Pinterest | `p:domain_verify` |
| Baidu | `baidu-site-verification` |

## Verify the homepage

1. Select the correct site property in the provider's account and choose the HTML tag method. For a Google domain property, complete DNS verification with your DNS host.
2. Open **AISEO → Settings → Connections → Webmaster Verification**. Paste the provider's tag or its `content` value into the matching field and save.
3. Load the public homepage while signed out. Search the page source for the tag name and compare the content value with the one in the provider's account.
4. Return to the provider and finish verification. Keep the tag in place for future ownership checks.

If verification fails, clear any cached homepage HTML and check the exact hostname and protocol registered with the provider. For Google reporting in WordPress, also [connect Search Console](/docs/monitoring/search-console).

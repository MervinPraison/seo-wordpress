# Webmaster verification

A verification tag lets a webmaster service check that you control a site's public homepage. Use this when the service offers HTML tag verification for your property.

```diagram
type: flow
label: How a webmaster service verifies the homepage
numbered: true
steps:
  - title: Get the token
    description: Select the registered site property and copy its HTML verification token.
  - title: Publish the tag
    description: Save the token in the matching provider field and check the public homepage source.
  - title: Verify ownership
    description: Return to the provider account and run its ownership check against the same hostname.
```

<Tabs>
<Tab title="Google Search Console">

In the public homepage source, look for `google-site-verification`. Compare its content with the token from Google Search Console.

</Tab>
<Tab title="Bing Webmaster Tools">

In the public homepage source, look for `msvalidate.01`. Compare its content with the token from Bing Webmaster Tools.

</Tab>
<Tab title="Yandex Webmaster">

In the public homepage source, look for `yandex-verification`. Compare its content with the token from Yandex Webmaster.

</Tab>
<Tab title="Pinterest">

In the public homepage source, look for `p:domain_verify`. Compare its content with the token from Pinterest.

</Tab>
<Tab title="Baidu">

In the public homepage source, look for `baidu-site-verification`. Compare its content with the token from Baidu.

</Tab>
</Tabs>

## Verify the homepage

<Steps>
<Step title="Choose the property">

Select the correct site property in the provider's account and choose the HTML tag method. For a Google domain property, complete DNS verification with your DNS host.

</Step>
<Step title="Save the token">

Open **AISEO → Settings → Connections → Webmaster Verification**. Paste the provider's tag or its `content` value into the matching field and save.

</Step>
<Step title="Check the public tag">

Load the public homepage while signed out. Search the page source for the tag name and compare the content value with the one in the provider's account.

</Step>
<Step title="Confirm ownership">

Return to the provider and finish verification. Keep the tag in place for future ownership checks.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What if the homepage tag is present but verification fails?">

If verification fails, clear any cached homepage HTML and check the exact hostname and protocol registered with the provider.

</Accordion>
</AccordionGroup>

For Google reporting in WordPress, also [connect Search Console](/docs/monitoring/search-console).

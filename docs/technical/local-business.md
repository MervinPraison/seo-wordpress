# Local business schema

Publish a local business address, contact details and opening hours in the structured data for your organization. Set your [site identity](../getting-started/site-identity.md) first.

```diagram
type: flow
label: How an organization qualifies for LocalBusiness markup
numbered: true
steps:
  - title: Publisher identity
    description: Enable schema and choose the organization identity for the business.
  - title: Street and city
    description: Supply both parts of the address to add the LocalBusiness type.
  - title: Public details
    description: Compare the structured address, opening hours, telephone and logo with the contact page.
```

<Steps>
<Step title="Enable publisher schema">

Enable schema in **AISEO → Settings → General & AI**. Open **Social & Schema**, then choose **An organisation** or **A person**.

</Step>
<Step title="Enter the address">

For a business, enter its public name and logo. Supplying both a street address and city adds the `LocalBusiness` type. Complete the relevant country, region, telephone and opening hours fields with details visitors can verify.

</Step>
<Step title="Save business details">

Save the organization details. Compare them with the address and opening hours on your public contact page.

</Step>
<Step title="Check the public markup">

Inspect the homepage source for the JSON-LD node with your business name. Compare the address, business hours and logo with your contact page.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="Where else is the business country used?">

The country here can also supply the country for [WooCommerce offer policies](../commerce/shipping-and-returns.md).

</Accordion>
</AccordionGroup>

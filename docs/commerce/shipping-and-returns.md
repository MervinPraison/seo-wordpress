# Shipping, returns and item condition

Describe your shipping and return policies to search engines in WooCommerce offer markup.

Use WooCommerce settings to set checkout prices, tax, and fulfillment rules.

```diagram
type: graph
label: What belongs in a merchant offer?
direction: LR
nodes:
  - id: offer-policies
    title: Offer policies
    description: Choose shop-wide values that apply to the products carrying this markup.
  - id: delivery
    title: Delivery
    description: Use the shop currency, destination, flat price and timing that match your published delivery terms.
  - id: returns
    title: Returns
    description: Use the return window and postage responsibility shown in the shop's returns policy.
  - id: condition
    title: Condition
    description: Select the item condition only where it consistently describes the goods on offer.
edges:
  - from: offer-policies
    to: delivery
  - from: offer-policies
    to: returns
  - from: offer-policies
    to: condition
```

<Steps>
<Step title="Open product offers">

With WooCommerce active, open **AISEO → Settings → Social & Schema → Product offers**.

</Step>
<Step title="Enter delivery terms">

Set **Flat shipping price** in your WooCommerce currency.

- Enter `0` for free delivery.
- Leave the field empty to omit shipping details.
- Add maximum handling and transit times in days if they apply.

</Step>
<Step title="Save the return policy">

Enter the return window in days and choose who pays return postage.

Select an item condition only if it describes the products carrying these offers. Save the settings.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="How can I verify the published policy details?">

Use a public product with a price. Compare its JSON-LD with your published delivery and returns policies.

| Offer detail | Compare with the shop policy |
| --- | --- |
| `shippingDetails` | Destination country, charge, handling time and transit time. |
| `hasMerchantReturnPolicy` | Return window and responsibility for postage. |

The country comes from local business details or WooCommerce shop settings. Leave a shared policy field empty if its value varies across the products.

</Accordion>
</AccordionGroup>

# Multiple business locations

Give each branch its own address, contact details and opening times on a dedicated WordPress page.

```diagram
type: flow
label: Publish a store directory
steps:
  - title: Create a branch page
    description: Use the real trading name and address.
  - title: Add hours
    description: Enter regular opening times and dated exceptions.
  - title: Link locations
    description: Add the directory shortcode on your contact page.
```

<Steps>
<Step title="Enable the branch">

In **Pages → Edit → Business location**, expand the panel and enable publishing. Add the name, street, city and two-letter country code. Add a phone number and service area where appropriate.

</Step>
<Step title="Set local hours">

Enter a full English day name and 24-hour times on separate lines. Use the separate special dates field for one-off closures.

<Tabs>
<Tab title="Weekly hours">

```text
Monday 09:00-17:00
Tuesday 10:00-18:00
```

</Tab>
<Tab title="Special dates">

```text
2027-01-01 closed
2027-01-02 10:00-15:00
```

</Tab>
</Tabs>
</Step>
<Step title="Build the directory">

Publish the branch. Add a Shortcode block to the directory page.

```text
[aiseo_locations]
```

Only published, unprotected locations eligible for indexing appear in the directory.

</Step>
</Steps>

<Accordion title="Why isn't the branch in the structured data?">

Check the address and hours in the editor. Verify that schema is enabled and the theme displays the page content. Inspect the published page and compare the LocalBusiness entry with the contact details visitors see.

</Accordion>

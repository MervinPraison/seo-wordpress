# Google AI search performance

Find which pages get clicks and impressions from Google's generative AI features in web search.

```diagram
type: flow
label: Measure AI search visibility
steps:
  - title: Select Google AI
    description: Use the same Search Console account and property as your web search report.
  - title: Compare periods
    description: Compare clicks and impressions over equal periods on the same device and in the same market.
  - title: Review a page
    description: Open a page report and check its daily trend against the dates of your edits.
```

## Run a report

<Steps>
<Step title="Connect Search Console">

[Connect a verified property](search-console.md) and open **AISEO → Monitoring → Search Performance (GSC)**.

</Step>
<Step title="Choose the search segment">

Open **Detailed performance report** and choose **Google AI search features**. Start with 28 days and leave the page blank to compare the whole property.

</Step>
<Step title="Check a particular URL">

Copy a URL from **Page gains and losses**. Paste it in **Page permalink**, keep the same filters and select **Run report**.

</Step>
</Steps>

## Read the results

<Tabs>
<Tab title="Clicks">

Compare visits from AI search features across both periods. These clicks already contribute to the web search totals. Adding the two would count them twice.

</Tab>
<Tab title="Impressions">

Open **Daily search trends → Impressions** to check when visibility changed. A missing day leaves a gap in the graph.

</Tab>
<Tab title="CTR">

Divide clicks by impressions for the selected dates. The [CSV download](search-console-csv.md) for a daily, device or country table reports the fraction, so format that column as a percentage.

</Tab>
</Tabs>

<Accordion title="Why are search terms and rankings missing?">

Google does not expose individual queries or average position for this segment. The general web report can help with editorial research, but cannot identify the prompts behind AI impressions.

</Accordion>

<Accordion title="Why is the report unavailable?">

Google's [Search Analytics API](https://developers.google.com/webmaster-tools/v1/searchanalytics/query) provides this scope from 18 May 2026. Both periods must fit within the available dates. Try 28 days, remove filters and check the report label before interpreting a previous result.

</Accordion>

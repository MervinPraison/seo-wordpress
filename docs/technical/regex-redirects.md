# Redirect a group of URLs with one rule

Use a regular expression when a family of old URLs shares a predictable pattern and all matches should go to the same destination.

```diagram
type: flow
label: Test a group of old paths against one rule
numbered: true
steps:
  - title: Path pattern
    description: Limit the expression to the family of paths that should move.
  - title: Fixed target
    description: Matched URLs share one chosen destination. Check for existing exact rules first.
  - title: Control request
    description: Test one path that should match and one nearby path that should keep its ordinary response.
```

<Steps>
<Step title="Open the redirect manager">

Open **AISEO → Technical SEO → Redirects Manager**.

</Step>
<Step title="Enter a pattern">

Enter a pattern such as `^/old-guides/[0-9]+/?$` in **From URL**. Turn on **From URL is a regular expression**.

</Step>
<Step title="Set one destination">

Enter one fixed **To URL**, select the status, and save.

</Step>
<Step title="Test both kinds of path">

| Test path | Expected result |
| --- | --- |
| `/old-guides/42/` | The rule matches and sends the request to the fixed target. |
| `/old-guides/about/` | The path keeps its usual response. |

Inspect the first status and destination before broadening the pattern.

</Step>
</Steps>

<AccordionGroup>
<Accordion title="What if every old URL needs a different destination?">

Exact manager rules take precedence over regex rules. Use [CSV import](redirect-csv.md) when the old URLs each need their own destination.

</Accordion>
</AccordionGroup>

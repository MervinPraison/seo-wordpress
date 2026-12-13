# Diagnostic logging

When generation or a background operation fails, capture the request's timing and error message to trace the relevant PHP log entry. Start on a staging site where a short diagnostic session is appropriate.

```diagram
type: flow
label: Trace a plugin event
steps:
  - title: Confirm logging
    description: Check the saved log preference and whether the required debug constants permit helper entries.
  - title: Reproduce once
    description: Note the operation and time so the site administrator can locate the matching request in the host's PHP log.
  - title: Find the entry
    description: Search for the AISEO prefix and inspect its category, level and message before sharing a relevant excerpt.
```

## Trace one request

<Steps>
<Step title="Review the preference">

In **AISEO → Settings → Security & Access → Security & Logging**, review the saved logging preference and level.

</Step>

<Step title="Locate the log">

Confirm the host’s PHP error-log destination.

| Entry | Required logging constant in 5.2.0 |
| --- | --- |
| Helper entries | `WP_DEBUG_LOG` or `AISEO_DEBUG` |
| Debug-level helper entries | `AISEO_DEBUG` |

</Step>

<Step title="Find the matching event">

1. Reproduce the problem once and record the time.
2. Search the configured log for `[AISEO` near that time.
3. Record the log level, category, and message.

</Step>
</Steps>

<Accordion title="What should I include in a support request?">

- **Include** the time, operation, log level, category, and relevant error text.
- **Remove** credentials, account identifiers, and unrelated site details.

Restore temporary debugging settings after the session.

</Accordion>

For repeated throttling or stale results, check [request limits and caches](/docs/management/performance).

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

Confirm the host's PHP error-log destination. In version 5.2.0 the plugin's logging helper also checks the WordPress `WP_DEBUG_LOG` or plugin `AISEO_DEBUG` constant. Debug-level helper entries specifically require `AISEO_DEBUG`.

</Step>

<Step title="Find the matching event">

Reproduce the problem once. In the configured error log, search for `[AISEO` and the timestamp of the attempt. Record the level, category, and relevant message.

</Step>
</Steps>

<Accordion title="What should I include in a support request?">

Include the time, operation, log level, category, and relevant error text. Remove credentials, account identifiers, and unrelated site details from the excerpt. Return any temporary debugging settings to their previous values after the session.

</Accordion>

For repeated throttling or stale results, check [request limits and caches](/docs/management/performance).

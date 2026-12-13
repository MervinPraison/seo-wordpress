# Diagnostic logging

When generation or a background operation fails, capture the request's timing and error message to trace the relevant PHP log entry. Start on a staging site where a short diagnostic session is appropriate.

1. In **AISEO → Settings → Security & Access → Security & Logging**, review the saved logging preference and level.
2. Confirm the host's PHP error-log destination. In version 5.2.0 the plugin's logging helper also checks the WordPress `WP_DEBUG_LOG` or plugin `AISEO_DEBUG` constant. Debug-level helper entries specifically require `AISEO_DEBUG`.
3. Reproduce the problem once. In the configured error log, search for `[AISEO` and the timestamp of the attempt. Record the level, category, and relevant message.

A saved logging preference alone does not configure the PHP log destination. When sharing a diagnostic excerpt, remove credentials, account identifiers, and unrelated site details. Return any temporary debugging settings to their previous values after the session.

For repeated throttling or stale results, check [request limits and caches](/docs/management/performance).

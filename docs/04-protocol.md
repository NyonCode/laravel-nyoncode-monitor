---
title: Protocol
weight: 40
description: What a monitoring server has to accept to receive reports of this package.
key: protocol
---

# Protocol

Any server that accepts this request can receive the reports.

`POST {NYON_MONITOR_URL}/api/monitor/v1/batch` with `Authorization: Bearer {key}` and a JSON body of up to 1 MB:

```json
{
  "batch_id": "5b0c0d0e-6f0a-4a57-9a63-0a5d5f0f7f11",
  "sent_at": "2026-12-24T12:00:05.120Z",
  "checks": [
    {"key": "backup", "name": "Backup", "cron": "0 3 * * *", "timezone": "Europe/Prague", "grace_seconds": 600},
    {"key": "scheduler", "name": "Scheduler", "period_seconds": 60, "grace_seconds": 300}
  ],
  "retired": ["removed-task"],
  "signals": [
    {"check": "backup", "kind": "fail", "at": "2026-12-24T03:00:05.300Z", "run_id": "0d5f…", "exit_code": 1, "duration_ms": 5300, "message": "…"}
  ],
  "exceptions": [
    {"type": "RuntimeException", "message": "…", "location": "app/Foo.php:12", "level": "error", "at": "2026-12-24T11:59:40.000Z",
     "count": 3, "release": "v1.2.0", "trace": ["#0 …"], "context": {"route": "shop.home"}}
  ]
}
```

Only `batch_id` and `sent_at` are always present. Ignore unknown fields.

| Field | Meaning |
|---|---|
| `batch_id` | UUID; a repeated batch has the same one and must not count twice |
| `sent_at` | Time of sending by the client's clock, to correct the other times |
| `checks` | Schedules: `cron` with `timezone`, or `period_seconds`. After the deadline plus `grace_seconds` the check is late |
| `retired` | Checks that no longer exist |
| `signals` | `start`, `success`, `fail`, `log`, or `skip` (was not meant to run now, the deadline is met) |
| `exceptions` | Errors grouped by type and place; `count` is the occurrences in this batch |

A batch has at most 200 checks, 200 retired checks, 500 signals and 100 exceptions.

| Response | What the package does |
|---|---|
| 2xx | The batch is done |
| 413, 422 | The batch is dropped and a warning logged |
| Anything else, no answer | The same batch is repeated in the next minute |

Redirects are not followed. The field `message` of a JSON response with an error is shown by `nyon-monitor:test`.

---
title: Configuration and privacy
weight: 30
description: Every option, what is sent to the server and what to do when reports do not arrive.
key: configuration
---

# Configuration and privacy

```bash
php artisan vendor:publish --tag=nyon-monitor::config
```

| Option | Default | Meaning |
|---|---|---|
| `key` | `NYON_MONITOR_KEY` | Key of the source; empty switches the package off |
| `url` | `NYON_MONITOR_URL` | Address of the server, `https://` only; empty switches the package off |
| `enabled` | `true` | `NYON_MONITOR_ENABLED=false` switches it off |
| `except_environments` | `testing` | Environments that never report |
| `release` | `REVISION`, then the commit | Version shown with an exception |
| `spool.path` | `storage/nyon-monitor` | Where records wait |
| `spool.max_kilobytes` | `5120` | New records are dropped above this size |
| `exceptions.enabled`, `exceptions.ignore` | `true`, `[]` | Classes to ignore, including their children |
| `schedule.enabled` | `true` | Watch scheduled tasks |
| `queues.enabled`, `queues.names`, `queues.grace_minutes` | `true`, `null`, `10` | Watched queues and tolerance |
| `scrub` | `[]` | More regular expressions whose matches are hidden |
| `timeout` | `10` | Seconds for one request to the server |

## What is sent

- **Exception:** class, message, place, stack trace without arguments, release, environment, versions of PHP and Laravel, host name, and the route, command or job.
- **Check:** name, schedule, result, duration, exit code and the message of a failure.

The URL is only the pattern of the route (`/orders/{order}`). Request data, headers, cookies, users and SQL bindings are not sent. In messages, passwords, tokens, query strings and e-mail addresses are hidden.

> **Messages are written by your application.** If yours contain other personal data, hide it with `scrub`.

## Outages

When the server does not answer, records wait and the same batch is repeated until it is accepted. Batches older than 7 days are dropped.

## When reports do not arrive

`php artisan nyon-monitor:test` says why.

| Message | What to do |
|---|---|
| Monitoring is switched off | The message says what is missing; after a change run `config:clear` |
| The server answered 401 | The key was replaced; set the new one |
| The server answered 403 | The server does not accept reports of this source |
| Cannot write to … | Give the web server and the scheduler write access to `storage/nyon-monitor` |

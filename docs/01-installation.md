---
title: Installation
weight: 10
description: Install nyoncode/laravel-nyoncode-monitor, set the address and the key and verify that reports arrive.
key: installation
---

# Installing the monitor

## Requirements

| What | Version |
|---|---|
| PHP | 8.2 or newer |
| Laravel | 12 or 13 |
| Scheduler | `schedule:run` started every minute |

## Install the package

```bash
composer require nyoncode/laravel-nyoncode-monitor
```

## Set the address and the key

The package has no server of its own. Enter the address of a monitoring server that speaks [the protocol](04-protocol.md) and the key it issued for this application. The address has to start with `https://`.

```ini title=".env"
NYON_MONITOR_URL=https://monitoring.example.com
NYON_MONITOR_KEY=your_key
```

Without both the package does nothing, so leave them out on development machines.

## Verify it

```bash
php artisan nyon-monitor:test --exception
```

The command lists what is watched, sends a report and says whether the server accepted it. With `--exception` a test exception is sent too.

## More servers

Records wait on the disk of the server where they were created. The scheduler sends them, so it has to run on every server. Where it does not, for example on a server with workers only, start this every minute instead:

```bash
php artisan nyon-monitor:send
```

## Deployment

Records are kept in `storage/nyon-monitor`. With deployments into separate folders keep `storage` shared between releases, as is usual. Put the version into a `REVISION` file or `NYON_MONITOR_RELEASE` to see in which release an exception first appeared.

---
title: Installation
weight: 10
description: Install nyoncode/laravel-nyoncode-monitor, set the key and verify that reports arrive.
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

## Set the key

Create a source in the NyonCode administration under **Monitoring → Weby a servery**. Its key is shown only once.

```ini title=".env"
NYON_MONITOR_KEY=nyon_mon_your_key
```

Without a key the package does nothing, so leave it out on development machines.

## Verify it

```bash
php artisan nyon-monitor:test --exception
```

The command lists what is watched, sends a report and says whether the server accepted it. The test exception appears in the detail of the source under **Exceptions**.

## More servers

Records wait on the disk of the server where they were created. The scheduler sends them, so it has to run on every server. Where it does not, for example on a server with workers only, start this every minute instead:

```bash
php artisan nyon-monitor:send
```

## Deployment

Records are kept in `storage/nyon-monitor`. With deployments into separate folders keep `storage` shared between releases, as is usual. Put the version into a `REVISION` file or `NYON_MONITOR_RELEASE` to see in which release an exception first appeared.

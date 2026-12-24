---
title: What is watched
weight: 20
description: Scheduled tasks, queues, Horizon, exceptions and your own checks.
key: what-is-watched
---

# What is watched

## Scheduled tasks

Every task of the scheduler becomes a check with the same schedule. You are notified when a run does not come, fails or does not finish in time. A task left out by `when()` or by maintenance mode is not a problem. A task removed from the code disappears from the server as well.

The tolerance is half of the interval, at least 10 minutes and at most an hour. It is also the longest time a task may run, so raise it for long ones:

```php title="routes/console.php"
Schedule::command('backup:run')->dailyAt('3:00')->monitor(graceMinutes: 180, name: 'Backup');

Schedule::command('telescope:prune')->daily()->doNotMonitor();
```

Give closures a `name()`; otherwise they are all called "Callback".

The scheduler itself is the check **Scheduler**. When it stops, the server hears nothing and reports that.

## Queues

A small job goes through the queue every 5 minutes. When it does not come out within the tolerance, the worker is down or cannot keep up. The duration of the check is the time the job waited.

The default queue is watched, or all queues of Horizon when it is installed. List others in the configuration as `connection:queue`. The connections `sync`, `null`, `deferred` and `background` have no worker, so they are skipped.

The job is unique and uses the lock of the default cache, so it does not pile up while a worker is down.

## Horizon

With Horizon installed, the check **Horizon** says whether it is running or paused.

## Exceptions

Everything the application reports is sent, so `dontReport()` and similar settings apply. The same error at the same place is one record with a count.

## Your own checks

```php
use NyonCode\Monitor\Facades\Monitor;

// It is fine, and it is expected again within an hour plus 10 minutes.
Monitor::ping('import', everyMinutes: 60, graceMinutes: 10);

// It is not fine.
Monitor::fail('import', 'The supplier returned an empty file.');

// Reports the result and the duration, passes the return value and exceptions on.
$rows = Monitor::run('export', fn () => $exporter->run(), cron: '0 5 * * *');
```

A schedule changed in the administration takes precedence over the one in the code.

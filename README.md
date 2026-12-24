# laravel-nyoncode-monitor

Laravel client for NyonCode monitoring. It tells the server that your scheduled tasks, queues and
workers are alive, and sends the exceptions your application reports. When something goes silent or
fails, the server notifies you.

## Features

- Exceptions with the place in your code, the release and the route, command or job they came from
- Every scheduled task is watched automatically: missed, failed and stuck runs
- Queues are checked by a small job that has to come out of the worker in time
- Horizon status when Horizon is installed
- Your own checks through the `Monitor` facade
- Requests never wait for the network: records are written to a local file and sent by the scheduler
- Nothing is lost during an outage and nothing is counted twice
- No request data, SQL bindings or credentials leave the application

## Requirements

- PHP 8.2+
- Laravel 12 or 13
- The Laravel scheduler running every minute
- A key issued in the NyonCode admin (Monitoring → Weby a servery)

## Installation

```bash
composer require nyoncode/laravel-nyoncode-monitor
```

```ini
NYON_MONITOR_KEY=nyon_mon_your_key
```

```bash
php artisan nyon-monitor:test
```

## Documentation

| Page | What it covers |
| --- | --- |
| [Installation](docs/01-installation.md) | Key, verification, more servers |
| [What is watched](docs/02-what-is-watched.md) | Schedule, queues, exceptions, your own checks |
| [Configuration and privacy](docs/03-configuration.md) | Every option, what is sent and what is not, troubleshooting |

A Czech translation is in [`docs/cs/`](docs/cs/01-instalace.md).

## License

MIT, see [LICENSE](LICENSE).

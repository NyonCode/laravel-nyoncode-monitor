# CLAUDE.md

`nyoncode/laravel-nyoncode-monitor` is a monitoring client for any server; it must not depend on
nyoncode.cz, `docs/04-protocol.md` is its public contract. The server half we run is in
`../NyonCode.cz` (`app/Domain/Monitoring`, `routes/monitor.php`); **the protocol is described in
`docs/MONITORING.md` there**. A change to it needs a change on both sides.

## Rules

- Monitoring must never break or slow down the application. Everything called from it goes through
  `Monitor::quietly()`, which swallows errors. Only the scheduler talks to the network.
- A stored batch never changes; the server recognises a repeated one by `batch_id`.
- Send no function arguments, request data, real URLs (only the route pattern) or SQL bindings.
- Support Laravel 12 and 13. Some properties of scheduler events exist only in newer versions, so
  run the tests on both.
- `docs/` (English) and `docs/cs/` (Czech) are published and have to stay in sync.

```bash
composer test
composer analyse
vendor/bin/pint
```

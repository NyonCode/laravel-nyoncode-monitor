---
title: Protokol
weight: 40
description: Co musí monitorovací server přijmout, aby uměl zpracovat hlášení tohoto balíčku.
key: protocol
---

# Protokol

Hlášení může přijímat každý server, který umí tenhle požadavek.

`POST {NYON_MONITOR_URL}/api/monitor/v1/batch` s hlavičkou `Authorization: Bearer {klíč}` a tělem JSON do 1 MB:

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

Vždy jsou uvedené jen `batch_id` a `sent_at`. Neznámá pole ignoruj.

| Pole | Význam |
|---|---|
| `batch_id` | UUID; opakovaná dávka má stejné a nesmí se započítat podruhé |
| `sent_at` | Čas odeslání podle hodin klienta, pro opravu ostatních časů |
| `checks` | Rozvrhy: `cron` s `timezone`, nebo `period_seconds`. Po termínu a `grace_seconds` má kontrola zpoždění |
| `retired` | Kontroly, které už neexistují |
| `signals` | `start`, `success`, `fail`, `log`, nebo `skip` (teď běžet neměla, termín je splněný) |
| `exceptions` | Chyby seskupené podle typu a místa; `count` je počet výskytů v dávce |

V dávce je nejvýš 200 kontrol, 200 zrušených kontrol, 500 signálů a 100 výjimek.

| Odpověď | Co udělá balíček |
|---|---|
| 2xx | Dávka je vyřízená |
| 413, 422 | Dávku zahodí a zapíše varování do logu |
| Cokoli jiného, žádná odpověď | Tutéž dávku zopakuje v další minutě |

Přesměrování se nenásledují. Pole `message` v JSON odpovědi s chybou ukáže `nyon-monitor:test`.

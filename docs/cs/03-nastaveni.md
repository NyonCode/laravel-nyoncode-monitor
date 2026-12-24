---
title: Nastavení a soukromí
weight: 30
description: Všechny volby, co se posílá na server a co dělat, když hlášení nedorazí.
key: configuration
---

# Nastavení a soukromí

```bash
php artisan vendor:publish --tag=nyon-monitor::config
```

| Volba | Výchozí | Význam |
|---|---|---|
| `key` | `NYON_MONITOR_KEY` | Klíč zdroje; prázdný balíček vypne |
| `url` | `NYON_MONITOR_URL` | Adresa serveru, jen `https://`; prázdná balíček vypne |
| `enabled` | `true` | `NYON_MONITOR_ENABLED=false` balíček vypne |
| `except_environments` | `testing` | Prostředí, která nikdy nic nehlásí |
| `release` | `REVISION`, pak commit | Verze u výjimky |
| `spool.path` | `storage/nyon-monitor` | Kde záznamy čekají |
| `spool.max_kilobytes` | `5120` | Nad tuto velikost se nové záznamy zahazují |
| `exceptions.enabled`, `exceptions.ignore` | `true`, `[]` | Ignorované třídy včetně potomků |
| `schedule.enabled` | `true` | Sledovat naplánované úlohy |
| `queues.enabled`, `queues.names`, `queues.grace_minutes` | `true`, `null`, `10` | Sledované fronty a tolerance |
| `scrub` | `[]` | Další regulární výrazy, jejichž shody se skryjí |
| `timeout` | `10` | Sekundy na jeden požadavek na server |

## Co se posílá

- **Výjimka:** třída, zpráva, místo, zásobník volání bez argumentů, verze, prostředí, verze PHP a Laravelu, jméno stroje a routa, příkaz nebo úloha.
- **Kontrola:** název, rozvrh, výsledek, délka, návratový kód a zpráva o selhání.

Adresa je jen vzor routy (`/orders/{order}`). Data požadavku, hlavičky, cookies, uživatelé ani hodnoty v SQL se neposílají. Ve zprávách se skryjí hesla, tokeny, parametry adres a e-maily.

> **Zprávy píše tvoje aplikace.** Pokud v nich jsou jiné osobní údaje, skryj je přes `scrub`.

## Výpadky

Když server neodpovídá, záznamy čekají a tatáž dávka se opakuje, dokud ji nepřijme. Dávky starší než 7 dní se zahodí.

## Když hlášení nedorazí

Důvod řekne `php artisan nyon-monitor:test`.

| Hláška | Co s tím |
|---|---|
| Monitoring is switched off | Hláška řekne, co chybí; po změně spusť `config:clear` |
| The server answered 401 | Klíč byl vyměněn, nastav nový |
| The server answered 403 | Server hlášení tohoto zdroje nepřijímá |
| Cannot write to … | Dej webovému serveru i plánovači právo zápisu do `storage/nyon-monitor` |

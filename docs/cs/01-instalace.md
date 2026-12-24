---
title: Instalace
weight: 10
description: Instalace balíčku nyoncode/laravel-nyoncode-monitor, nastavení adresy a klíče a ověření, že hlášení dorazí.
key: installation
---

# Instalace monitoringu

## Požadavky

| Co | Verze |
|---|---|
| PHP | 8.2 nebo novější |
| Laravel | 12 nebo 13 |
| Plánovač | `schedule:run` spouštěný každou minutu |

## Instalace balíčku

```bash
composer require nyoncode/laravel-nyoncode-monitor
```

## Nastavení adresy a klíče

Balíček žádný vlastní server nemá. Zadej adresu monitorovacího serveru, který umí [protokol](04-protokol.md), a klíč, který pro tuto aplikaci vydal. Adresa musí začínat `https://`.

```ini title=".env"
NYON_MONITOR_URL=https://monitoring.example.com
NYON_MONITOR_KEY=tvuj_klic
```

Bez obojího balíček nic nedělá, na vývojových počítačích je proto nenastavuj.

## Ověření

```bash
php artisan nyon-monitor:test --exception
```

Příkaz vypíše, co se sleduje, pošle hlášení a řekne, jestli ho server přijal. S `--exception` pošle i zkušební výjimku.

## Více serverů

Záznamy čekají na disku serveru, kde vznikly. Odesílá je plánovač, takže musí běžet na každém z nich. Kde neběží, třeba na serveru jen s workery, spouštěj každou minutu místo něj:

```bash
php artisan nyon-monitor:send
```

## Nasazení

Záznamy jsou v `storage/nyon-monitor`. Při nasazování do samostatných složek nech `storage` společné pro všechna vydání, jak je obvyklé. Verzi dej do souboru `REVISION` nebo do `NYON_MONITOR_RELEASE` a uvidíš, ve kterém vydání se výjimka objevila poprvé.

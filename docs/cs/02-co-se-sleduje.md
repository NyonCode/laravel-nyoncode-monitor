---
title: Co se sleduje
weight: 20
description: Naplánované úlohy, fronty, Horizon, výjimky a vlastní kontroly.
key: what-is-watched
---

# Co se sleduje

## Naplánované úlohy

Každá úloha plánovače je kontrola se stejným rozvrhem. Upozornění přijde, když běh nenastane, selže nebo nedoběhne včas. Úloha vynechaná přes `when()` nebo kvůli údržbě problém není. Úloha odebraná z kódu zmizí i ze serveru.

Tolerance je polovina intervalu, nejméně 10 minut a nejvýš hodina. Určuje i to, jak dlouho smí úloha běžet, u dlouhých ji proto zvyš:

```php title="routes/console.php"
Schedule::command('backup:run')->dailyAt('3:00')->monitor(graceMinutes: 180, name: 'Záloha');

Schedule::command('telescope:prune')->daily()->doNotMonitor();
```

Funkcím v plánovači dej `name()`, jinak se všechny jmenují „Callback“.

Samotný plánovač je kontrola **Scheduler**. Když se zastaví, server neslyší nic a ohlásí to.

## Fronty

Každých 5 minut projde frontou malá úloha. Když z ní nevyjde v toleranci, worker neběží nebo nestíhá. Délka u kontroly je doba, po kterou úloha čekala.

Sleduje se výchozí fronta, s Horizonem všechny jeho fronty. Další vypiš v nastavení jako `spojení:fronta`. Spojení `sync`, `null`, `deferred` a `background` nemají workera, takže se přeskočí.

Úloha je unikátní a používá zámek výchozí cache, takže se při nefunkčním workeru nehromadí.

## Horizon

S nainstalovaným Horizonem říká kontrola **Horizon**, jestli běží, nebo je pozastavený.

## Výjimky

Odesílá se vše, co aplikace hlásí, takže `dontReport()` a podobná nastavení platí. Stejná chyba na stejném místě je jeden záznam s počtem.

## Vlastní kontroly

```php
use NyonCode\Monitor\Facades\Monitor;

// Je to v pořádku a znovu se to čeká do hodiny a 10 minut.
Monitor::ping('import', everyMinutes: 60, graceMinutes: 10);

// Není to v pořádku.
Monitor::fail('import', 'Dodavatel vrátil prázdný soubor.');

// Ohlásí výsledek a délku, návratovou hodnotu i výjimku pustí dál.
$rows = Monitor::run('export', fn () => $exporter->run(), cron: '0 5 * * *');
```

Rozvrh změněný v administraci má přednost před tím v kódu.

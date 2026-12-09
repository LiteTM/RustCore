<div align="center">

# - RustCore for RustCL -







[![PHP](https://img.shields.io/badge/PHP-8-ff8700?logo=php&logoColor=white)](https://www.php.net/)
[![PocketMine-MP](https://img.shields.io/badge/PocketMine--MP-5-ff8700)](https://github.com/pmmp/PocketMine-MP)
[![Works with](https://img.shields.io/badge/works%20with-RustBridge-ff8700)](#rustcl)
[![RustCL](https://img.shields.io/badge/RustCL-1.0.4-3fb950)](https://github.com/LiteTM/RustCL)
[![Version](https://img.shields.io/badge/version-1.0.0-555)](plugin.yml)

</div>

RustCore is a **practice core for [RustCL](https://github.com/LiteTM/RustCL)** networks: FFA, duels and cosmetics.
It is the RustCL port of **LiteCore**, the free and open source practice core by LiteTM (LiteTeam), author
PhrqndyDevs. Everything LiteCore does is still here; RustCore adds what a server needs when RustCL starts it.

- **FFA**: Nodebuff, Sumo, Build and Midfight arenas with a combat tag, kill coins and a lightning kill effect
- **Duels**: Sumo, Nodebuff, Midfight, Boxing and Bedfight, from the unranked queue or `/duel <player> <mode>`
- **Cosmetics**: a particle trail shop paid with FFA coins
- **Sidebar**: rank, KDR, Elo, players in fights and queues
- **Extras**: CPS counter, pearl cooldown, `/nick`, `/fly`, `/ping`, RankSystem name tags, and AntiCrash, which logs
  errors to `crash-log.txt` instead of crashing the server

## RustCL

RustCore runs on any PocketMine-MP 5 server. On a server started by RustCL it uses **RustBridge** (which RustCL
installs on every server by itself) for these:

- **Shared stats.** Kills, deaths, coins, Elo and trails are saved in `<cloud>/storage/rustcore/players/` instead
  of the server folder. They survive restarts of non-static servers, and every RustCore server of the network shares
  them.
- **Network hub item.** A nether star in the lobby hotbar sends the player to the emptiest RustCL lobby server.
- **`/hub` and `/lobby` belong to RustBridge** and still move players to the network lobby. RustCore's own command
  is `/spawn` (back to this server's practice lobby). Without RustBridge, `/hub` and `/lobby` are aliases of
  `/spawn`, like in LiteCore.
- **No escaping fights.** `/hub` and `/lobby` are blocked during combat and duels.
- **Server name** on the sidebar and in the welcome message.
- Leftover duel worlds of a static server are unloaded before they are deleted, since RustBridge loads every world
  in `worlds/` at startup.

Without RustBridge, stats stay in `plugin_data/RustCore/players/` and the hub item is not given.

## Install

Put `RustCore.phar` in the template's `plugins/` folder and the worlds in its `worlds/` folder:

```
templates/pvp/plugins/RustCore.phar
templates/pvp/worlds/ffa_nodebuff/
templates/pvp/worlds/examplesumoworld/
```

Start a server once, then copy `plugin_data/RustCore/` from it into the template and edit the files there:

```
templates/pvp/plugin_data/RustCore/config.yml
templates/pvp/plugin_data/RustCore/arenas.yml
templates/pvp/plugin_data/RustCore/nicknames.txt
```

Servers that are not static start from a fresh copy of the template, so changes made inside a running server are
lost when it stops.

Don't install RustCore next to another practice core (Vexo-Core) or RustNav: both handle the same items and events.

## Build

```
php -d phar.readonly=0 -r '$p = new Phar("RustCore.phar"); $p->buildFromDirectory("."); $p->setStub("<?php __HALT_COMPILER();");'
```

Run it in a folder that holds only `plugin.yml`, `src/` and `resources/`.

## Commands

| Command | Permission | Default | What |
|---|---|---|---|
| `/spawn` | `rustcore.lobby` | everyone | Back to the practice lobby |
| `/duel <player> <mode>`, `/accept <player>` | `rustcore.duel` | everyone | Challenge a player |
| `/ping [player]` | `rustcore.ping` | everyone | Show a ping |
| `/fly <on\|off>` | `rustcore.fly` | op | Fly in the lobby |
| `/nick [reset]`, `/customnick <name\|reset>` | `rustcore.nick` | op | Play under a nickname |
| | `rustcore.staff` | op | Build in the lobby and FFA worlds (creative mode only) |

## Files

| Path | What |
|---|---|
| `config.yml` | Branding, RustCL options, FFA world names, gameplay timings, trail prices |
| `arenas.yml` | One template world, spawns, beds and void height per duel mode |
| `nicknames.txt` | Names `/nick` picks from |
| `src/rustcl/core/Cloud.php` | RustCL integration: RustBridge, hub transfer, shared stats folder |
| `src/rustcl/core/listener/CloudListener.php` | Blocks `/hub` and `/lobby` during combat and duels |
| `src/dktapps/pmforms/` | Bundled form library (dktapps/pmforms) |

## Credits

RustCore is based on LiteCore, free and open source software made by LiteTM (LiteTeam). Author: PhrqndyDevs.

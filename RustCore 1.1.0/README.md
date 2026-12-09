<div align="center">

# - RustCore for RustCL -







[![PHP](https://img.shields.io/badge/PHP-8-ff8700?logo=php&logoColor=white)](https://www.php.net/)
[![PocketMine-MP](https://img.shields.io/badge/PocketMine--MP-5-ff8700)](https://github.com/pmmp/PocketMine-MP)
[![Works with](https://img.shields.io/badge/works%20with-RustBridge-ff8700)](#rustcl)
[![RustCL](https://img.shields.io/badge/RustCL-1.0.7-3fb950)](https://github.com/LiteTM/RustCL)
[![Version](https://img.shields.io/badge/version-1.1.0-555)](plugin.yml)

</div>

RustCore is a **practice core for [RustCL](https://github.com/LiteTM/RustCL)** networks: FFA, duels, parties and
cosmetics. It is the RustCL port of **LiteCore**, the free and open source practice core by LiteTM (LiteTeam), author
PhrqndyDevs. Everything LiteCore does is still here; RustCore adds what a server needs when RustCL starts it.

- **FFA**: Nodebuff, Sumo, Build and Midfight arenas with a combat tag, kill coins and a lightning kill effect
- **Kill streaks**: every 5 FFA kills the streak is announced to the server and pays bonus coins; ending someone's
  streak pays too. Your best streak is saved.
- **Duels**: Sumo, Nodebuff, Midfight, Boxing and Bedfight, from the unranked queue or `/duel <player> <mode>`
- **Rematch**: after a 1v1 duel both players get a Rematch clock for 20 seconds. When both tap it, the same mode
  starts again.
- **Parties**: create a party, invite players, and fight as a group: a party split (your party in two teams) or a
  fight against another party, in any duel mode
- **Kit editor**: move the items of the Nodebuff, Build FFA and Bedfight kits where you want them. The layout is
  used in FFA and duels, and with shared stats it follows you to every RustCore server.
- **Cosmetics**: a particle trail shop paid with FFA coins
- **Sidebar**: rank, coins, KDR, Elo, online players, fights, queues, party and server
- **Extras**: CPS counter, pearl cooldown, `/nick`, `/fly`, `/ping`, RankSystem name tags, and AntiCrash, which logs
  errors to `crash-log.txt` instead of crashing the server

## Quick start

1. Copy `RustCore.phar` into `templates/pvp/plugins/` of your RustCL cloud.
2. Put your FFA and duel worlds in `templates/pvp/worlds/`. The lobby is the server's default world.
3. Start the cloud, let `pvp-1` start once, then copy `tmp/<id>/plugin_data/RustCore/` into
   `templates/pvp/plugin_data/RustCore/`.
4. Set your server name, world names and arena spawns in that copy (see [Config](#config) and [Arenas](#arenas)).
5. Restart the cloud. New pvp servers now start with your settings.

## RustCL

RustCore runs on any PocketMine-MP 5 server. On a server started by RustCL it uses **RustBridge** (which RustCL
installs on every server by itself) for these:

- **Shared stats.** Kills, deaths, coins, Elo, best streak, trails and kit layouts are saved in `<cloud>/storage/rustcore/players/` instead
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

## Lobby hotbar

| Slot | Item | Opens |
|---|---|---|
| 1 | Diamond sword | Free For All arenas |
| 2 | Iron sword | Duel queues |
| 3 | Name tag | Party menu |
| 5 | Nether star | Network hub (on RustCL only) |
| 7 | Book and quill | Kit editor |
| 8 | Clock | Rematch (only right after a 1v1 duel) |
| 9 | Book | Cosmetics |

## Parties

Open the party menu with the name tag or `/party`. The leader can invite players, open the party to everyone, kick
and promote members, and start fights:

- **Party split**: the party is shuffled into Team A and Team B, which fight each other.
- **Fight a party**: challenge another party in a mode of your choice. Their leader accepts in the party menu
  (**Fight requests**) or with `/party fight <leader>`.

Party fights work in every duel mode and do not change stats. Players who are knocked out watch as spectators until
the fight ends. Party members can't join the solo queue, but they can still play FFA and accept `/duel` requests.

## Kit editor

Tap the book and quill, pick a kit, and move the items around your inventory. **Sneak** to open the save menu:
save, keep editing, reset to the default layout, or cancel. Layouts are stored with the player's stats, so with
`shared-stats: true` they are the same on every RustCore server of the network.

## Commands

| Command | Permission | Default | What |
|---|---|---|---|
| `/spawn` | `rustcore.lobby` | everyone | Back to the practice lobby |
| `/duel <player> <mode>`, `/accept <player>` | `rustcore.duel` | everyone | Challenge a player |
| `/rematch` | `rustcore.duel` | everyone | Same as tapping the Rematch clock |
| `/party` (alias `/p`) | `rustcore.party` | everyone | Party menu |
| `/party create`, `invite <player>`, `accept <leader>`, `leave` | `rustcore.party` | everyone | Join and leave parties |
| `/party kick <player>`, `promote <player>`, `open`, `disband` | `rustcore.party` | everyone | Leader tools |
| `/party fight <leader>` | `rustcore.party` | everyone | Accept a fight from another party |
| `/party chat <message>` | `rustcore.party` | everyone | Talk to your party only |
| `/ping [player]` | `rustcore.ping` | everyone | Show a ping |
| `/fly [on\|off]` | `rustcore.fly` | op | Fly in the lobby (no argument toggles it) |
| `/nick [reset]`, `/customnick <name\|reset>` | `rustcore.nick` | op | Play under a nickname |
| | `rustcore.staff` | op | Build in the lobby and FFA worlds (creative mode only) |

## Game modes

| Mode | FFA | Duel | How you win |
|---|---|---|---|
| Nodebuff | yes | yes | Kill the other team (potions and pearls) |
| Sumo | yes | yes | Knock the other team below `void-y` |
| Build | yes | | Kill players; placed blocks vanish after `build-block-seconds` |
| Midfight | yes | yes | Kill the other team |
| Boxing | | yes | Land `boxing-hits-to-win` hits first (times the bigger team's size in party fights) |
| Bedfight | | yes | Break the other team's bed, then kill them; players respawn while their bed stands |

Every duel copies the mode's template world to a temporary world and deletes the copy when the duel ends.

## Config

`config.yml`. Keys you leave out use the default shown here, so an old 1.0.0 config keeps working.

| Key | Default | What |
|---|---|---|
| `server-name` | `RustCore` | Name in chat, the sidebar title and the welcome message |
| `server-ip` | | Shown at the bottom of the sidebar |
| `discord` | | Shown in the welcome message and the `/fly` no-permission message |
| `shared-stats` | `true` | Keep stats in `<cloud>/storage/rustcore/` (RustCL only) |
| `hub-item` | `true` | Give the nether star that sends players to the network lobby (RustCL only) |
| `ffa-nodebuff`, `ffa-sumo`, `ffa-build`, `ffa-midfight` | `ffa_<mode>` | FFA world folder names |
| `ffa-kill-coins` | `10` | Coins per FFA kill |
| `combat-seconds` | `10` | Combat tag length |
| `pearl-cooldown-seconds` | `15` | Ender pearl cooldown |
| `build-block-seconds` | `10` | How long placed blocks stay in Build FFA |
| `boxing-hits-to-win` | `100` | Hits to win a 1v1 Boxing duel |
| `duel-request-seconds` | `30` | How long a `/duel` request stays open |
| `starting-elo` | `1000` | Elo of new players |
| `killstreak-every` | `5` | Announce and pay a streak every N kills (`0` turns it off) |
| `killstreak-coins` | `10` | Bonus per announcement, times `streak / killstreak-every` |
| `streak-end-coins` | `15` | Paid for ending a streak of at least `killstreak-every` kills |
| `rematch-seconds` | `20` | How long the Rematch clock stays after a 1v1 duel |
| `party-max-size` | `8` | Most players in one party |
| `trail-price-default`, `trail-price-<Trail>` | `50` | Trail prices in coins |

## Arenas

`arenas.yml` has one entry per duel mode. Positions are `x:y:z`.

```yaml
bedfight:
  world: examplebedfightworld   # template world folder in worlds/
  spawn1: "100.5:65:130.5"      # team 1 (Red)
  spawn2: "100.5:65:70.5"       # team 2 (Blue)
  bed1: "100.5:65:135.5"        # bedfight only
  bed2: "100.5:65:65.5"
  void-y: 50                    # sumo and bedfight: below this you lose or respawn
```

In party fights teammates spawn side by side around their team's spawn. A missing spawn, or one outside the world,
cancels the duel with a message instead of starting it.

## Limits

- Parties live on one server and are lost when it restarts.
- Party fights don't change stats, and Elo is shown but not changed yet (there is no ranked queue).
- Kit layouts match items by type, so if you change a kit's items, players should reset their layout in the editor.

## Troubleshooting

| Problem | Fix |
|---|---|
| "This arena is not available right now" when joining FFA | The world folder name in `config.yml` doesn't match a folder in `worlds/` |
| A duel is cancelled right away | Check that mode in `arenas.yml`: the world exists and the spawns are inside it |
| Settings reset after a restart | You edited the running server; edit `templates/pvp/plugin_data/RustCore/` instead |
| Stats differ between servers | Set `shared-stats: true` and check that RustBridge is loaded (`/plugins`) |
| No nether star in the hotbar | `hub-item` is off, or the server wasn't started by RustCL |
| Errors in `crash-log.txt` | AntiCrash caught them; send the file with your bug report |

## Files

| Path | What |
|---|---|
| `config.yml` | Branding, RustCL options, FFA world names, gameplay timings, kill streaks, rematch time, party size, trail prices |
| `arenas.yml` | One template world, spawns, beds and void height per duel mode |
| `nicknames.txt` | Names `/nick` picks from |
| `src/rustcl/core/Cloud.php` | RustCL integration: RustBridge, hub transfer, shared stats folder |
| `src/rustcl/core/listener/CloudListener.php` | Blocks `/hub` and `/lobby` during combat and duels |
| `src/dktapps/pmforms/` | Bundled form library (dktapps/pmforms) |

## Credits

RustCore is based on LiteCore, free and open source software made by LiteTM (LiteTeam). Author: PhrqndyDevs.

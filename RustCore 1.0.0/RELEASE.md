# RustCore 1.0.0

The first release of RustCore, the RustCL port of LiteCore.

## Download

| File | What |
|---|---|
| `RustCore.phar` | PocketMine-MP 5 plugin |

## From LiteCore

Everything LiteCore 1.0.0 has: Nodebuff, Sumo, Build and Midfight FFA, Sumo, Nodebuff, Midfight, Boxing and
Bedfight duels, the unranked queue, `/duel`, the trail shop, the sidebar, CPS and pearl cooldown, `/nick`, `/fly`,
`/ping`, RankSystem support and AntiCrash.

## New for RustCL

- **Shared stats** in `<cloud>/storage/rustcore/players/`. They survive server restarts and are the same on every
  RustCore server of the network. Turn it off with `shared-stats: false`.
- **Network hub item**: a nether star in the lobby hotbar sends players to the emptiest RustCL lobby server. Turn
  it off with `hub-item: false`.
- **`/spawn`** is RustCore's lobby command. `/hub` and `/lobby` stay with RustBridge, so they still go to the
  network lobby, and they are blocked during combat and duels.
- The **server name** from RustCL shows on the sidebar and in the welcome message.
- Duel worlds left over on a static server are unloaded before they are deleted.
- RustCL colors: orange, white and gray.

## Changed from LiteCore

- `config.txt` and `arenas.txt` are now `config.yml` and `arenas.yml`. The keys are the same; arenas are grouped
  per mode.
- Permissions are `rustcore.*` instead of `litecore.*`.
- Without RustBridge, `/hub` and `/lobby` are aliases of `/spawn`, as in LiteCore.

## Requirements

- PocketMine-MP 5 (tested against Axolotl-PM 5.51.2)
- For the RustCL features: RustCL 1.0.4 or newer with RustBridge on the server

# RustCore 1.1.0

Parties, a kit editor, kill streaks, rematches, and a cleaner orange look.

## Download

| File | What |
|---|---|
| `RustCore.phar` | PocketMine-MP 5 plugin |

## What's new

- **Parties.** Open the party menu with the new name tag in the lobby hotbar or with `/party` (`/p`). Invite
  players, open the party to everyone, kick or promote members, and talk with `/party chat`. The leader can start a
  **party split** (the party in two teams) or **fight another party** in any duel mode. Party fights don't change
  stats. Parties can have up to 8 players (`party-max-size`).
- **Kit editor.** The book and quill in the lobby lets players rearrange the Nodebuff, Build FFA and Bedfight kits.
  Sneak to save, reset or cancel. Layouts are saved with the player's stats, so with shared stats they work on every
  RustCore server of the network.
- **Kill streaks.** Every 5 FFA kills the streak is announced to the server and pays bonus coins (10 per 5 kills).
  Ending someone's streak pays 15 coins. The sidebar shows your streak and your best one, and the best streak is
  saved. Set it up with `killstreak-every`, `killstreak-coins` and `streak-end-coins`.
- **Rematch.** After a 1v1 duel both players get a Rematch clock for 20 seconds (`rematch-seconds`). When both tap
  it, or type `/rematch`, the same mode starts again.
- **Duels support teams.** Sumo, Nodebuff, Midfight, Boxing and Bedfight all work with any number of players per
  side. Knocked-out players watch as spectators until the end. In Boxing the hits needed to win scale with team
  size, and in Bedfight each team shares one bed.

## Look and feel

- One orange, white and gray style everywhere: chat messages, menus, item names, titles and the sidebar.
- Menus show live numbers: players in each FFA arena, queued and playing per duel mode, your coins and trail.
- Match titles: a countdown with a sound, **FIGHT**, **VICTORY** or **DEFEAT**, and a short match summary in chat with
  the winner, loser and match time.
- The duel sidebar shows the mode, opponent or team counts, match time and both pings. The FFA sidebar shows kills,
  deaths, streak, combat timer and ping.
- Error messages play a short sound, and confirmations play a pickup sound.
- `/fly` with no argument toggles flight, and `/ping` accepts part of a name.

## Upgrading from 1.0.0

Replace `RustCore.phar` in the template's `plugins/` folder. Your `config.yml` keeps working: the new keys
(`killstreak-every`, `killstreak-coins`, `streak-end-coins`, `rematch-seconds`, `party-max-size`) use their defaults
until you add them. Player stats files keep their data and get the new fields (`best-streak` and the kit layouts)
the first time they are saved.

## Known limits

- Parties live on one server. They end when the server restarts, and members must be on the same server.
- Kit layouts match items by type. If a PocketMine update changes item IDs, saved layouts fall back to the default
  order until the player saves again.

## Requirements

- PocketMine-MP 5 (tested against Axolotl-PM 5.51.2)
- For the RustCL features: RustCL 1.0.4 or newer with RustBridge on the server

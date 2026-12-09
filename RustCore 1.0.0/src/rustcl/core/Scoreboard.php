<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\network\mcpe\protocol\RemoveObjectivePacket;
use pocketmine\network\mcpe\protocol\SetDisplayObjectivePacket;
use pocketmine\network\mcpe\protocol\SetScorePacket;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntry;
use pocketmine\network\mcpe\protocol\types\ScorePacketEntryAction;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

final class Scoreboard {
	private const OBJECTIVE = "rustcore";

	public static function update(Player $player) : void {
		if (!$player->isConnected()) {
			return;
		}
		$duel = RustCore::getInstance()->getDuelManager()->getDuel($player);
		$lines = $duel !== null ? $duel->getScoreLines($player) : match (PlayerData::getArena($player)) {
			RustCore::NODEBUFF_FFA, RustCore::SUMO_FFA, RustCore::BUILD_FFA, RustCore::MIDFIGHT_FFA => self::ffaLines($player),
			default => self::lobbyLines($player),
		};
		self::show($player, RustCore::THEME . TextFormat::BOLD . Settings::str("server-name", "RustCore"), $lines);
	}

	private static function lobbyLines(Player $player) : array {
		$main = RustCore::getInstance();
		$stats = $main->getStats();
		$playing = 0;
		foreach (Settings::ffaWorlds() as $world) {
			$playing += RustCore::getWorldCount($world);
		}
		$server = Cloud::serverName();
		return array_values(array_filter([
			"§r§8",
			"§rRank: " . RustCore::THEME . RankHook::rankName($player),
			"§rKDR: " . RustCore::THEME . number_format($stats->getKdr($player), 2),
			"§rElo: " . RustCore::THEME . $stats->getElo($player),
			"§r   ",
			"§rIn-Fight: " . RustCore::THEME . $playing,
			"§rIn-Queue: " . RustCore::THEME . $main->getQueueManager()->getTotal(),
			$server === "" ? null : "§rServer: " . RustCore::THEME . $server,
			"§r   ",
			"§7 " . Settings::str("server-ip", "play.yourserver.net"),
		], fn(?string $line) => $line !== null));
	}

	private static function ffaLines(Player $player) : array {
		$stats = RustCore::getInstance()->getStats();
		return [
			"§r§8",
			"§r Kills: " . RustCore::THEME . $stats->getKills($player),
			"§r Deaths: " . RustCore::THEME . $stats->getDeaths($player),
			"§r Combat: " . RustCore::THEME . PlayerData::getCombatTimer($player),
			"§r ",
			"§7 " . Settings::str("server-ip", "play.yourserver.net"),
		];
	}

	public static function show(Player $player, string $title, array $lines) : void {
		$session = $player->getNetworkSession();
		$session->sendDataPacket(RemoveObjectivePacket::create(self::OBJECTIVE));
		$session->sendDataPacket(SetDisplayObjectivePacket::create(
			SetDisplayObjectivePacket::DISPLAY_SLOT_SIDEBAR, self::OBJECTIVE, $title, "dummy",
			SetDisplayObjectivePacket::SORT_ORDER_ASCENDING
		));
		$entries = [];
		foreach (array_slice(array_values($lines), 0, 15) as $i => $text) {
			$entry = new ScorePacketEntry();
			$entry->scoreboardId = $i + 1;
			$entry->objectiveName = self::OBJECTIVE;
			$entry->score = $i + 1;
			$entry->action = ScorePacketEntryAction::CHANGE_FAKE_PLAYER;
			$entry->actorUniqueId = null;

			$entry->customName = $text . str_repeat(TextFormat::RESET, $i);
			$entries[] = $entry;
		}
		$session->sendDataPacket(SetScorePacket::create($entries));
	}
}

<?php

declare(strict_types=1);

namespace rustcl\core;

use rustcl\core\party\PartyManager;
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
		self::show($player, "§6§l" . strtoupper(Settings::str("server-name", "RustCore")), $lines);
	}

	public static function footer() : string {
		return "§6 " . Settings::str("server-ip", "play.yourserver.net");
	}

	private static function lobbyLines(Player $player) : array {
		$main = RustCore::getInstance();
		$stats = $main->getStats();
		$playing = 0;
		foreach (Settings::ffaWorlds() as $world) {
			$playing += RustCore::getWorldCount($world);
		}
		foreach (array_keys(Forms::DUEL_ICONS) as $mode) {
			$playing += $main->getDuelManager()->countPlaying($mode);
		}
		$party = $main->getParties()->get($player);
		$queued = $main->getQueueManager()->getMode($player);
		$server = Cloud::serverName();
		$lines = [
			"§r§8",
			"§f Rank " . Ui::ACCENT . RankHook::rankName($player),
			"§f Coins " . Ui::ACCENT . $stats->getCoins($player),
			"§f KDR " . Ui::ACCENT . number_format($stats->getKdr($player), 2),
			"§f Elo " . Ui::ACCENT . $stats->getElo($player),
			"§r   ",
			"§f Online " . Ui::ACCENT . count($main->getServer()->getOnlinePlayers()),
			"§f Fighting " . Ui::ACCENT . $playing,
			"§f Queued " . Ui::ACCENT . $main->getQueueManager()->getTotal(),
		];
		if ($queued !== null) {
			$lines[] = "§7  In queue: " . Ui::ACCENT . ucfirst($queued);
		}
		if ($party !== null) {
			$lines[] = "§f Party " . Ui::ACCENT . $party->size() . "§7/" . PartyManager::maxSize();
		}
		if ($server !== "") {
			$lines[] = "§f Server " . Ui::ACCENT . $server;
		}
		$lines[] = "§r    ";
		$lines[] = self::footer();
		return $lines;
	}

	private static function ffaLines(Player $player) : array {
		$stats = RustCore::getInstance()->getStats();
		$combat = PlayerData::getCombatTimer($player);
		return [
			"§r§8",
			"§f Kills " . Ui::ACCENT . $stats->getKills($player),
			"§f Deaths " . Ui::ACCENT . $stats->getDeaths($player),
			"§f Streak " . Ui::ACCENT . PlayerData::getStreak($player) . " §7(best " . $stats->getBestStreak($player) . ")",
			"§r ",
			"§f Combat " . ($combat > 0 ? "§c" . $combat . "s" : "§aSafe"),
			"§f Ping " . Ui::ACCENT . $player->getNetworkSession()->getPing() . "§7ms",
			"§r  ",
			self::footer(),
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

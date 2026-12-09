<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\AntiCrash;
use rustcl\core\Kit;
use rustcl\core\KitEditor;
use rustcl\core\PlayerData;
use rustcl\core\RustCore;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\item\ItemTypeIds;
use pocketmine\player\Player;

final class DuelManager {
	private array $duels = [];

	private array $rematch = [];

	public function __construct(private RustCore $plugin) {}

	public function start(array $team1, array $team2, string $mode, ?array $labels = null, bool $party = false) : bool {
		$players = array_merge($team1, $team2);
		$arena = $this->plugin->getArenaManager()->create($mode);
		if ($arena === null) {
			foreach ($players as $p) {
				Ui::error($p, "No arena is available for " . ucfirst($mode) . " right now.");
			}
			return false;
		}
		$labels ??= [$team1[0]->getName(), $team2[0]->getName()];
		$duel = match ($mode) {
			"sumo" => new SumoDuel($team1, $team2, $arena, $labels, $party),
			"nodebuff" => new NodebuffDuel($team1, $team2, $arena, $labels, $party),
			"midfight" => new MidfightDuel($team1, $team2, $arena, $labels, $party),
			"boxing" => new BoxingDuel($team1, $team2, $arena, $labels, $party),
			"bedfight" => new BedfightDuel($team1, $team2, $arena, $labels, $party),
			default => null,
		};
		if ($duel === null) {
			$this->plugin->getArenaManager()->delete($arena["world"]);
			return false;
		}
		foreach ($players as $p) {
			KitEditor::stop($p);
			$this->plugin->getQueueManager()->remove($p);
			unset($this->rematch[$p->getName()]);
			$this->duels[$p->getName()] = $duel;
		}
		AntiCrash::run("duel-start $mode", fn() => $duel->start(), fn() => $this->end($duel, null));
		return true;
	}

	public function isInDuel(Player $player) : bool {
		return isset($this->duels[$player->getName()]);
	}

	public function getDuel(Player $player) : ?Duel {
		return $this->duels[$player->getName()] ?? null;
	}

	public function isBusy(Player $player) : bool {
		return $this->isInDuel($player) || $this->plugin->getQueueManager()->isInQueue($player)
			|| PlayerData::inCombat($player) || KitEditor::isEditing($player);
	}

	private function unique() : array {
		$list = [];
		foreach ($this->duels as $duel) {
			$list[spl_object_id($duel)] = $duel;
		}
		return array_values($list);
	}

	public function countPlaying(string $mode) : int {
		$count = 0;
		foreach ($this->unique() as $duel) {
			if ($duel->getMode() === $mode) {
				$count += count($duel->getPlayers());
			}
		}
		return $count;
	}

	public function tick() : void {
		foreach ($this->unique() as $duel) {
			AntiCrash::run("duel-tick " . $duel->getMode(), fn() => $duel->tick(), fn() => $this->end($duel, null));
		}
		$now = time();
		foreach ($this->rematch as $name => $offer) {
			if ($offer["expires"] >= $now) {
				continue;
			}
			unset($this->rematch[$name]);
			$player = $this->plugin->getServer()->getPlayerExact($name);
			$slot = Kit::REMATCH_SLOT;
			if ($player !== null && $player->getInventory()->getItem($slot)->getTypeId() === ItemTypeIds::CLOCK) {
				$player->getInventory()->clear($slot);
			}
		}
	}

	public function end(Duel $duel, ?int $winner) : void {
		if (!$duel->markEnded()) {
			return;
		}
		foreach ($duel->getMembers() as $p) {
			if (($this->duels[$p->getName()] ?? null) === $duel) {
				unset($this->duels[$p->getName()]);
			}
		}
		$mode = ucfirst($duel->getMode());
		$result = $winner === null
			? ["§8§l» §r§7The §f$mode §7match was cancelled."]
			: [
				"§r",
				"§6§l" . strtoupper($mode) . " MATCH §r§8» §7finished in §f" . sprintf("%d:%02d", intdiv($duel->getSeconds(), 60), $duel->getSeconds() % 60),
				"§7 Winner §a" . $duel->getLabel($winner),
				"§7 Loser §c" . $duel->getLabel(1 - $winner),
				"§r",
			];
		$players = $duel->getPlayers();
		if ($winner !== null && $duel->isSolo() && count($players) === 2) {
			$expires = time() + max(5, Settings::int("rematch-seconds", 20));
			[$a, $b] = $players;
			$this->rematch[$a->getName()] = ["opponent" => $b->getName(), "mode" => $duel->getMode(), "expires" => $expires, "wants" => false];
			$this->rematch[$b->getName()] = ["opponent" => $a->getName(), "mode" => $duel->getMode(), "expires" => $expires, "wants" => false];
		}
		foreach ($players as $p) {
			AntiCrash::run("duel-end lobby", fn() => Kit::toLobby($p));
			$p->sendMessage(implode("\n", $result));
		}
		$this->plugin->getArenaManager()->delete($duel->getWorld(), !$this->plugin->isEnabled());
	}

	public function hasRematch(Player $player) : bool {
		return ($this->rematch[$player->getName()]["expires"] ?? 0) >= time();
	}

	public function requestRematch(Player $player) : void {
		$offer = $this->rematch[$player->getName()] ?? null;
		if ($offer === null || $offer["expires"] < time()) {
			unset($this->rematch[$player->getName()]);
			Ui::error($player, "The rematch offer expired.");
			Kit::sendLobbyKit($player);
			return;
		}
		$opponent = $this->plugin->getServer()->getPlayerExact($offer["opponent"]);
		if ($opponent === null) {
			unset($this->rematch[$player->getName()]);
			Ui::error($player, $offer["opponent"] . " left the server.");
			Kit::sendLobbyKit($player);
			return;
		}
		if ($this->isBusy($player) || $this->isBusy($opponent)) {
			Ui::error($player, "One of you is busy right now.");
			return;
		}
		$back = $this->rematch[$opponent->getName()] ?? null;
		if ($back !== null && $back["wants"] && $back["opponent"] === $player->getName() && $back["expires"] >= time()) {
			unset($this->rematch[$player->getName()], $this->rematch[$opponent->getName()]);
			$this->start([$opponent], [$player], $offer["mode"]);
			return;
		}
		if ($offer["wants"]) {
			Ui::info($player, "Waiting for §f" . $opponent->getName() . " §7to accept.");
			return;
		}
		$this->rematch[$player->getName()]["wants"] = true;
		Ui::ok($player, "Rematch request sent to §f" . $opponent->getName() . "§7.");
		Ui::info($opponent, "§f" . $player->getName() . " §7wants a " . Ui::hl(ucfirst($offer["mode"])) . " rematch. Use the " . Ui::hl("Rematch") . " clock or type " . Ui::hl("/rematch") . ".");
		Ui::ping($opponent);
	}

	public function forget(Player $player) : void {
		unset($this->rematch[$player->getName()]);
		$duel = $this->getDuel($player);
		if ($duel === null) {
			return;
		}
		$duel->quit($player);
		unset($this->duels[$player->getName()]);
	}

	public function endAll() : void {
		foreach ($this->unique() as $duel) {
			AntiCrash::run("duel-end-all", fn() => $this->end($duel, null));
		}
	}
}

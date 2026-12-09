<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\AntiCrash;
use rustcl\core\RustCore;
use rustcl\core\SafeTeleport;
use rustcl\core\Scoreboard;
use rustcl\core\Ui;
use pocketmine\block\Block;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\Position;
use pocketmine\world\World;

abstract class Duel {
	private const COUNTDOWN = 5;

	protected int $countdown = self::COUNTDOWN;
	protected bool $fighting = false;
	protected bool $ending = false;
	private bool $ended = false;
	private int $seconds = 0;

	protected array $teams = [[], []];
	private array $teamOf = [];
	private array $out = [];

	public function __construct(array $team1, array $team2, protected array $arena, private array $labels, private bool $party = false) {
		foreach ([$team1, $team2] as $index => $members) {
			foreach ($members as $player) {
				$this->teams[$index][$player->getName()] = $player;
				$this->teamOf[$player->getName()] = $index;
			}
		}
	}

	abstract public function getMode() : string;

	abstract protected function giveKit(Player $player) : void;

	public function getWorld() : World {
		return $this->arena["world"];
	}

	public function isParty() : bool {
		return $this->party;
	}

	public function isSolo() : bool {
		return count($this->teams[0]) === 1 && count($this->teams[1]) === 1;
	}

	public function getMembers() : array {
		return array_merge(array_values($this->teams[0]), array_values($this->teams[1]));
	}

	public function getPlayers() : array {
		return array_values(array_filter($this->getMembers(), fn(Player $p) => $p->isConnected()));
	}

	public function teamOf(Player $player) : int {
		return $this->teamOf[$player->getName()] ?? 0;
	}

	public function getLabel(int $team) : string {
		return $this->labels[$team] ?? "Team " . ($team + 1);
	}

	public function isAlive(Player $player) : bool {
		return isset($this->teamOf[$player->getName()]) && !isset($this->out[$player->getName()]) && $player->isConnected();
	}

	public function aliveCount(int $team) : int {
		return count(array_filter($this->teams[$team], fn(Player $p) => $this->isAlive($p)));
	}

	public function getOpponent(Player $player) : ?Player {
		$other = $this->teams[1 - $this->teamOf($player)];
		return $other === [] ? null : array_values($other)[0];
	}

	protected function getSpawn(Player $player) : Position {
		$team = $this->teamOf($player);
		$base = $team === 0 ? $this->arena["spawn1"] : $this->arena["spawn2"];
		$slot = array_search($player->getName(), array_keys($this->teams[$team]), true);
		$slot = $slot === false ? 0 : $slot;
		// spread team mates sideways (0, +1.2, -1.2, +2.4, ...) so they don't stand inside each other
		$shift = ($slot % 2 === 1 ? 1 : -1) * ceil($slot / 2) * 1.2;
		return new Position($base->x + $shift, $base->y, $base->z, $base->getWorld());
	}

	public function canFight() : bool {
		return $this->fighting && !$this->ending;
	}

	public function markEnded() : bool {
		if ($this->ended) {
			return false;
		}
		$this->ended = $this->ending = true;
		return true;
	}

	public function start() : void {
		$name = ucfirst($this->getMode());
		foreach ($this->getPlayers() as $p) {
			$p->setGamemode(GameMode::SURVIVAL);
			$p->getHungerManager()->setFood(20);
			$this->giveKit($p);
			$p->setNoClientPredictions(true);
			if (!SafeTeleport::to($p, $this->getSpawn($p))) {
				throw new \RuntimeException("Spawn of the $name arena is not safe");
			}
			Ui::info($p, "Match found: " . Ui::hl($name) . " against §f" . $this->getLabel(1 - $this->teamOf($p)) . "§7.");
		}
	}

	public function tick() : void {
		if ($this->ending) {
			return;
		}
		if ($this->countdown > 0) {
			foreach ($this->getPlayers() as $p) {
				$p->sendTitle("§6§l" . $this->countdown, "§7" . ucfirst($this->getMode()) . " starts soon", 0, 25, 0);
				Ui::ping($p);
			}
			$this->countdown--;
			return;
		}
		if (!$this->fighting) {
			$this->fighting = true;
			foreach ($this->getPlayers() as $p) {
				$p->setNoClientPredictions(false);
				$p->sendTitle("§6§lFIGHT", "", 0, 20, 5);
			}
			$this->onFight();
			return;
		}
		$this->seconds++;
	}

	protected function onFight() : void {}

	public function eliminate(Player $victim, ?Player $killer = null) : void {
		if ($this->ending || !isset($this->teamOf[$victim->getName()]) || isset($this->out[$victim->getName()])) {
			return;
		}
		$this->out[$victim->getName()] = true;
		$message = $killer !== null
			? "§6" . $killer->getName() . " §7eliminated §f" . $victim->getName()
			: "§f" . $victim->getName() . " §7was eliminated";
		foreach ($this->getPlayers() as $p) {
			$p->sendMessage("§8» " . $message);
		}
		if ($victim->isConnected()) {
			$victim->getInventory()->clearAll();
			$victim->getArmorInventory()->clearAll();
			$victim->getEffects()->clear();
			$victim->setHealth($victim->getMaxHealth());
			$victim->setGamemode(GameMode::SPECTATOR);
			if (!$this->isSolo()) {
				$victim->sendTitle("§c§lELIMINATED", "§7Spectating until the match ends", 5, 40, 10);
			}
		}
		$alive = array_values(array_filter([0, 1], fn(int $team) => $this->aliveCount($team) > 0));
		if (count($alive) <= 1) {
			$this->finish($alive[0] ?? null);
		}
	}

	public function finish(?int $winner, int $delayTicks = 40) : void {
		if ($this->ending) {
			return;
		}
		$this->ending = true;
		foreach ($this->getPlayers() as $p) {
			$p->setNoClientPredictions(false);
			if ($winner === null) {
				$p->sendTitle("§7§lDRAW", "", 5, 40, 10);
			} elseif ($this->teamOf($p) === $winner) {
				$p->sendTitle("§6§lVICTORY", "§7You beat §f" . $this->getLabel(1 - $winner), 5, 40, 10);
				Ui::fanfare($p);
			} else {
				$p->sendTitle("§c§lDEFEAT", "§f" . $this->getLabel($winner) . " §7won", 5, 40, 10);
			}
		}
		RustCore::getInstance()->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($winner) : void {
			AntiCrash::run("duel-finish", fn() => RustCore::getInstance()->getDuelManager()->end($this, $winner));
		}), $delayTicks);
	}

	public function quit(Player $player) : void {
		if (!$this->ending) {
			$this->eliminate($player);
		}
	}

	public function onDamage(EntityDamageEvent $event, Player $victim, ?Player $attacker) : void {
		if (!$this->canFight() || !$this->isAlive($victim)
			|| ($attacker !== null && (!$this->isAlive($attacker) || $this->teamOf($attacker) === $this->teamOf($victim)))) {
			$event->cancel();
			return;
		}
		if ($victim->getHealth() <= $event->getFinalDamage() + 1) {
			$event->cancel();
			$this->eliminate($victim, $attacker);
		}
	}

	public function onMove(Player $player) : void {}

	public function onBlockPlace(BlockPlaceEvent $event, Player $player) : void {
		$event->cancel();
	}

	public function onBlockBreak(BlockBreakEvent $event, Player $player, Block $block) : void {
		$event->cancel();
	}

	protected function extraLines(Player $viewer) : array {
		return [];
	}

	public function getScoreLines(Player $viewer) : array {
		$team = $this->teamOf($viewer);
		$lines = ["§r§8", "§f Mode " . Ui::ACCENT . ucfirst($this->getMode())];
		if ($this->isSolo()) {
			$lines[] = "§f Opponent " . Ui::ACCENT . ($this->getOpponent($viewer)?->getName() ?? "-");
		} else {
			$lines[] = "§f Your team " . Ui::ACCENT . $this->aliveCount($team) . "§7/" . count($this->teams[$team]);
			$lines[] = "§f Enemies " . Ui::ACCENT . $this->aliveCount(1 - $team) . "§7/" . count($this->teams[1 - $team]);
		}
		$lines[] = "§f Time " . Ui::ACCENT . sprintf("%d:%02d", intdiv($this->seconds, 60), $this->seconds % 60);
		array_push($lines, ...$this->extraLines($viewer));
		$lines[] = "§r ";
		$lines[] = "§f Ping " . Ui::ACCENT . $viewer->getNetworkSession()->getPing() . "§7ms";
		if ($this->isSolo()) {
			$opponent = $this->getOpponent($viewer);
			$lines[] = "§f Their ping " . Ui::ACCENT . ($opponent !== null && $opponent->isConnected() ? $opponent->getNetworkSession()->getPing() . "§7ms" : "-");
		}
		$lines[] = "§r  ";
		$lines[] = Scoreboard::footer();
		return $lines;
	}
}

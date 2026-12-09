<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;
use pocketmine\Server;

final class PlayerData {
	public static array $arena = [];

	private static array $combatOpponent = [];

	private static array $combatTimer = [];

	private static array $pearlCooldown = [];

	private static array $clicks = [];

	private static array $streak = [];

	public static function getStreak(Player $player) : int {
		return self::$streak[$player->getName()] ?? 0;
	}

	public static function addStreak(Player $player) : int {
		return self::$streak[$player->getName()] = self::getStreak($player) + 1;
	}

	public static function endStreak(Player $player) : int {
		$old = self::getStreak($player);
		unset(self::$streak[$player->getName()]);
		return $old;
	}

	public static function getArena(Player $player) : string {
		return self::$arena[$player->getName()] ?? RustCore::LOBBY;
	}

	public static function setArena(Player $player, string $arena) : void {
		self::$arena[$player->getName()] = $arena;
	}

	public static function inCombat(Player $player) : bool {
		return isset(self::$combatOpponent[$player->getName()]);
	}

	public static function getCombatOpponent(Player $player) : string {
		return self::$combatOpponent[$player->getName()] ?? "";
	}

	public static function getCombatTimer(Player $player) : int {
		return self::$combatTimer[$player->getName()] ?? 0;
	}

	public static function startCombat(Player $a, Player $b) : void {
		self::$combatOpponent[$a->getName()] = $b->getName();
		self::$combatOpponent[$b->getName()] = $a->getName();
		self::refreshCombat($a, $b);
		Ui::info($a, "In combat with §6" . $b->getDisplayName() . "§7.");
		Ui::info($b, "In combat with §6" . $a->getDisplayName() . "§7.");
		self::hideOthers($a, $b);
		self::hideOthers($b, $a);
	}

	public static function refreshCombat(Player $a, Player $b) : void {
		$seconds = Settings::int("combat-seconds", 10);
		self::$combatTimer[$a->getName()] = $seconds;
		self::$combatTimer[$b->getName()] = $seconds;
	}

	private static function hideOthers(Player $player, Player $opponent) : void {
		foreach (Server::getInstance()->getOnlinePlayers() as $other) {
			if ($other !== $player && $other !== $opponent) {
				$player->hidePlayer($other);
			}
		}
	}

	public static function endCombat(Player $player, bool $notify = true) : void {
		$opponentName = self::$combatOpponent[$player->getName()] ?? null;
		if ($opponentName === null) {
			return;
		}
		unset(self::$combatOpponent[$player->getName()], self::$combatTimer[$player->getName()]);
		unset(self::$combatOpponent[$opponentName], self::$combatTimer[$opponentName]);
		$opponent = Server::getInstance()->getPlayerExact($opponentName);
		foreach ([$player, $opponent] as $p) {
			if ($p === null || !$p->isConnected()) {
				continue;
			}
			$p->setLastDamageCause(new EntityDamageEvent($p, EntityDamageEvent::CAUSE_CUSTOM, 0));
			foreach (Server::getInstance()->getOnlinePlayers() as $other) {
				$p->showPlayer($other);
			}
			if ($notify) {
				Ui::info($p, "You are out of combat.");
			}
		}
	}

	public static function tickCombat(Player $player) : void {
		$name = $player->getName();
		if (!isset(self::$combatOpponent[$name])) {
			return;
		}
		$opponent = Server::getInstance()->getPlayerExact(self::$combatOpponent[$name]);
		$lobby = Server::getInstance()->getWorldManager()->getDefaultWorld();
		if ($opponent === null || !$opponent->isAlive() || !$player->isAlive()
			|| $player->getWorld() === $lobby || $opponent->getWorld() === $lobby
			|| !$player->hasGravity() || !$opponent->hasGravity()) {
			self::endCombat($player);
			return;
		}
		self::$combatTimer[$name] = max(0, (self::$combatTimer[$name] ?? 0) - 1);
		if (self::$combatTimer[$name] <= 0 && (self::$combatTimer[$opponent->getName()] ?? 0) <= 0) {
			self::endCombat($player);
			return;
		}
		self::hideOthers($player, $opponent);
	}

	public static function getPearlCooldown(Player $player) : int {
		return self::$pearlCooldown[$player->getName()] ?? 0;
	}

	public static function startPearlCooldown(Player $player) : void {
		$seconds = Settings::int("pearl-cooldown-seconds", 15);
		self::$pearlCooldown[$player->getName()] = $seconds;
		$player->getXpManager()->setXpLevel($seconds);
		$player->getXpManager()->setXpProgress(1.0);
	}

	public static function tickPearl(Player $player) : void {
		$name = $player->getName();
		if (!isset(self::$pearlCooldown[$name])) {
			return;
		}
		$left = --self::$pearlCooldown[$name];
		if ($left <= 0) {
			unset(self::$pearlCooldown[$name]);
			$player->getXpManager()->setXpLevel(0);
			$player->getXpManager()->setXpProgress(0.0);
			return;
		}
		$player->getXpManager()->setXpLevel($left);
		$player->getXpManager()->setXpProgress(min(1.0, $left / max(1, Settings::int("pearl-cooldown-seconds", 15))));
	}

	public static function addClick(Player $player) : void {
		$now = microtime(true);
		$name = $player->getName();
		$clicks = array_filter(self::$clicks[$name] ?? [], fn(float $t) => $now - $t <= 1.0);
		$clicks[] = $now;
		self::$clicks[$name] = array_values($clicks);
	}

	public static function getCps(Player $player) : int {
		$now = microtime(true);
		return count(array_filter(self::$clicks[$player->getName()] ?? [], fn(float $t) => $now - $t <= 1.0));
	}

	public static function clear(Player $player) : void {
		$name = $player->getName();
		unset(self::$arena[$name], self::$pearlCooldown[$name], self::$clicks[$name], self::$streak[$name]);
	}
}

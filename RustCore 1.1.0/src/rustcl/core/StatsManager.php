<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\player\Player;
use pocketmine\utils\Config;

final class StatsManager {
	private string $dir;

	private array $cache = [];

	public function __construct(string $dataFolder) {
		$this->dir = $dataFolder . "players/";
		if (!is_dir($this->dir)) {
			mkdir($this->dir, 0777, true);
		}
	}

	private function key(Player|string $player) : string {
		return strtolower($player instanceof Player ? $player->getName() : $player);
	}

	private function file(string $key) : string {
		return $this->dir . preg_replace('/[^a-z0-9_ -]/', "_", $key) . ".txt";
	}

	private function data(Player|string $player) : array {
		$key = $this->key($player);
		if (!isset($this->cache[$key])) {
			$raw = (new Config($this->file($key), Config::PROPERTIES))->getAll();
			$this->cache[$key] = [
				"kills" => (int) ($raw["kills"] ?? 0),
				"deaths" => (int) ($raw["deaths"] ?? 0),
				"coins" => (int) ($raw["coins"] ?? 0),
				"elo" => (int) ($raw["elo"] ?? Settings::int("starting-elo", 1000)),
				"owned-trails" => (string) ($raw["owned-trails"] ?? ""),
				"equipped-trail" => (string) ($raw["equipped-trail"] ?? ""),
				"best-streak" => (int) ($raw["best-streak"] ?? 0),
			];
			foreach (KitEditor::KITS as $kit => $_) {
				$this->cache[$key]["kit-" . $kit] = (string) ($raw["kit-" . $kit] ?? "");
			}
		}
		return $this->cache[$key];
	}

	public function load(Player $player) : void {
		$key = $this->key($player);
		unset($this->cache[$key]);
		$isNew = !is_file($this->file($key));
		$this->data($player);
		if ($isNew) {
			$this->save($key);
		}
	}

	public function save(string $key) : void {
		if (!isset($this->cache[$key])) {
			return;
		}
		$config = new Config($this->file($key), Config::PROPERTIES);
		$config->setAll($this->cache[$key]);
		$config->save();
	}

	public function unload(Player $player) : void {
		$key = $this->key($player);
		$this->save($key);
		unset($this->cache[$key]);
	}

	public function saveAll() : void {
		foreach (array_keys($this->cache) as $key) {
			AntiCrash::run("save-stats $key", fn() => $this->save($key));
		}
	}

	private function change(Player $player, string $field, int $delta) : void {
		$key = $this->key($player);
		$this->data($player);
		$this->cache[$key][$field] += $delta;
		$this->save($key);
	}

	public function getKills(Player $player) : int { return $this->data($player)["kills"]; }

	public function getDeaths(Player $player) : int { return $this->data($player)["deaths"]; }

	public function getCoins(Player $player) : int { return $this->data($player)["coins"]; }

	public function getElo(Player $player) : int { return $this->data($player)["elo"]; }

	public function getKdr(Player $player) : float {
		return $this->getKills($player) / max(1, $this->getDeaths($player));
	}

	public function addKill(Player $player) : void { $this->change($player, "kills", 1); }

	public function addDeath(Player $player) : void { $this->change($player, "deaths", 1); }

	public function addCoins(Player $player, int $amount) : void { $this->change($player, "coins", $amount); }

	public function takeCoins(Player $player, int $amount) : bool {
		if ($amount < 0 || $this->getCoins($player) < $amount) {
			return false;
		}
		$this->change($player, "coins", -$amount);
		return true;
	}

	public function getOwnedTrails(Player $player) : array {
		$list = $this->data($player)["owned-trails"];
		return $list === "" ? [] : explode(",", $list);
	}

	public function addOwnedTrail(Player $player, string $trail) : void {
		$owned = $this->getOwnedTrails($player);
		if (!in_array($trail, $owned, true)) {
			$owned[] = $trail;
			$key = $this->key($player);
			$this->cache[$key]["owned-trails"] = implode(",", $owned);
			$this->save($key);
		}
	}

	public function getBestStreak(Player $player) : int { return $this->data($player)["best-streak"]; }

	public function recordStreak(Player $player, int $streak) : bool {
		if ($streak <= $this->getBestStreak($player)) {
			return false;
		}
		$key = $this->key($player);
		$this->cache[$key]["best-streak"] = $streak;
		$this->save($key);
		return true;
	}

	public function getLayout(Player $player, string $kit) : array {
		$raw = (string) ($this->data($player)["kit-" . $kit] ?? "");
		return $raw === "" ? [] : explode(",", $raw);
	}

	public function setLayout(Player $player, string $kit, array $layout) : void {
		$key = $this->key($player);
		$this->data($player);
		$this->cache[$key]["kit-" . $kit] = implode(",", $layout);
		$this->save($key);
	}

	public function getEquippedTrail(Player $player) : string {
		return $this->data($player)["equipped-trail"];
	}

	public function setEquippedTrail(Player $player, string $trail) : void {
		$key = $this->key($player);
		$this->data($player);
		$this->cache[$key]["equipped-trail"] = $trail;
		$this->save($key);
	}
}

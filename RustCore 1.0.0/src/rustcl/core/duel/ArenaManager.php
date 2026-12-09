<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\AntiCrash;
use rustcl\core\Kit;
use rustcl\core\RustCore;
use rustcl\core\SafeTeleport;
use rustcl\core\Settings;
use pocketmine\scheduler\ClosureTask;
use pocketmine\world\Position;
use pocketmine\world\World;

final class ArenaManager {
	private const PREFIX = "rustcore_duel_";
	private string $worldsDir;
	private int $nextId = 0;

	public function __construct(private RustCore $plugin) {
		$this->worldsDir = $plugin->getServer()->getDataPath() . "worlds/";

		$manager = $plugin->getServer()->getWorldManager();
		foreach (glob($this->worldsDir . self::PREFIX . "*", GLOB_ONLYDIR) ?: [] as $leftover) {
			AntiCrash::run("cleanup " . basename($leftover), function() use ($manager, $leftover) : void {
				$loaded = $manager->getWorldByName(basename($leftover));
				if ($loaded !== null) {
					$manager->unloadWorld($loaded, true);
				}
				self::deleteDir($leftover);
			});
		}
	}

	public function create(string $mode) : ?array {
		$template = Settings::arenaWorld($mode);
		$spawn1 = Settings::arenaPos($mode, "spawn1");
		$spawn2 = Settings::arenaPos($mode, "spawn2");
		if ($template === null || $spawn1 === null || $spawn2 === null) {
			$this->plugin->getLogger()->warning("Arena for '$mode' is not set up correctly in arenas.txt");
			return null;
		}
		$source = $this->worldsDir . $template;
		if (!is_dir($source)) {
			$this->plugin->getLogger()->warning("Template world '$template' for '$mode' duels does not exist in worlds/");
			return null;
		}
		do {
			$name = self::PREFIX . $mode . "_" . (++$this->nextId);
		} while (is_dir($this->worldsDir . $name));

		self::copyDir($source, $this->worldsDir . $name);
		$manager = $this->plugin->getServer()->getWorldManager();
		if (!$manager->loadWorld($name)) {
			self::deleteDir($this->worldsDir . $name);
			return null;
		}
		$world = $manager->getWorldByName($name);
		if ($world === null) {
			return null;
		}
		$bed1 = Settings::arenaPos($mode, "bed1");
		$bed2 = Settings::arenaPos($mode, "bed2");
		return [
			"world" => $world,
			"spawn1" => Position::fromObject($spawn1, $world),
			"spawn2" => Position::fromObject($spawn2, $world),
			"bed1" => $bed1 === null ? null : Position::fromObject($bed1, $world),
			"bed2" => $bed2 === null ? null : Position::fromObject($bed2, $world),
		];
	}

	public function delete(World $world, bool $now = false) : void {
		if (!$world->isLoaded()) {
			return;
		}
		foreach ($world->getPlayers() as $player) {
			if (!SafeTeleport::isMoving($player)) {
				Kit::toLobby($player);
			}
		}
		if ($now) {
			$this->unloadAndDelete($world);
			return;
		}
		$this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($world) : void {
			AntiCrash::run("delete-arena", fn() => $this->unloadAndDelete($world));
		}), SafeTeleport::TRANSITION_TICKS + 20);
	}

	private function unloadAndDelete(World $world) : void {
		$path = $this->worldsDir . $world->getFolderName();
		if ($world->isLoaded()) {
			$this->plugin->getServer()->getWorldManager()->unloadWorld($world, true);
		}
		self::deleteDir($path);
	}

	private static function copyDir(string $from, string $to) : void {
		if (!is_dir($to)) {
			mkdir($to, 0777, true);
		}
		foreach (scandir($from) ?: [] as $entry) {
			if ($entry === "." || $entry === "..") {
				continue;
			}
			$src = $from . "/" . $entry;
			$dst = $to . "/" . $entry;
			if (is_dir($src)) {
				self::copyDir($src, $dst);
			} else {
				copy($src, $dst);
			}
		}
	}

	private static function deleteDir(string $dir) : void {
		if (!is_dir($dir)) {
			return;
		}
		foreach (scandir($dir) ?: [] as $entry) {
			if ($entry === "." || $entry === "..") {
				continue;
			}
			$path = $dir . "/" . $entry;
			if (is_dir($path) && !is_link($path)) {
				self::deleteDir($path);
			} else {
				unlink($path);
			}
		}
		rmdir($dir);
	}
}

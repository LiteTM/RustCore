<?php

declare(strict_types=1);

namespace rustcl\core;

use rustcl\core\commands\DuelCommand;
use rustcl\core\commands\FlyCommand;
use rustcl\core\commands\SpawnCommand;
use rustcl\core\commands\NickCommand;
use rustcl\core\commands\PartyCommand;
use rustcl\core\commands\PingCommand;
use rustcl\core\party\PartyManager;
use rustcl\core\duel\ArenaManager;
use rustcl\core\duel\DuelManager;
use rustcl\core\duel\QueueManager;
use rustcl\core\listener\CloudListener;
use rustcl\core\listener\DuelListener;
use rustcl\core\listener\PlayerListener;
use pocketmine\plugin\DisablePluginException;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\SingletonTrait;
use pocketmine\utils\TextFormat;

final class RustCore extends PluginBase {
	use SingletonTrait;

	public const THEME = TextFormat::GOLD;
	public const THEME2 = TextFormat::WHITE;
	public const DISCLAIMER = "RustCore is the RustCL port of LiteCore, free and open source software made by LiteTM (LiteTeam). Author: PhrqndyDevs.";

	public const LOBBY = "Lobby";
	public const NODEBUFF_FFA = "NodebuffFFA";
	public const SUMO_FFA = "SumoFFA";
	public const BUILD_FFA = "BuildFFA";
	public const MIDFIGHT_FFA = "MidfightFFA";

	private StatsManager $stats;
	private CosmeticManager $cosmetics;
	private ArenaManager $arenaManager;
	private DuelManager $duelManager;
	private QueueManager $queueManager;
	private PartyManager $parties;
	private PlayerListener $playerListener;

	protected function onLoad() : void {
		self::setInstance($this);
	}

	protected function onEnable() : void {
		AntiCrash::init($this);
		try {
			foreach (["config.yml", "arenas.yml", "nicknames.txt"] as $file) {
				$this->saveResource($file);
			}
			Settings::load($this->getDataFolder());

			$shared = Settings::bool("shared-stats", true) ? Cloud::sharedFolder($this->getServer()->getDataPath()) : null;
			$this->stats = new StatsManager($shared ?? $this->getDataFolder());
			$this->getLogger()->info(Cloud::connected()
				? "Connected to RustCL as " . Cloud::serverName() . ", stats are kept in " . ($shared ?? "plugin_data/RustCore/")
				: "RustBridge not found, running without RustCL.");
			$this->cosmetics = new CosmeticManager($this);
			$this->arenaManager = new ArenaManager($this);
			$this->duelManager = new DuelManager($this);
			$this->queueManager = new QueueManager($this);
			$this->parties = new PartyManager($this);

			$worlds = $this->getServer()->getWorldManager();
			if (SafeTeleport::lobbySpawn() === null) {
				$this->getLogger()->warning("The lobby (default world) has no safe spawn. Players will stay where they are instead of being teleported.");
			}
			foreach (Settings::ffaWorlds() as $world) {
				if (!$worlds->loadWorld($world)) {
					$this->getLogger()->warning("FFA world '$world' could not be loaded (missing folder?). That FFA mode will be unavailable.");
				} elseif (SafeTeleport::spawnOf($worlds->getWorldByName($world)) === null) {
					$this->getLogger()->warning("FFA world '$world' has no safe spawn. That FFA mode will be unavailable.");
				}
			}

			$this->playerListener = new PlayerListener($this);
			AntiCrash::listen($this->playerListener);
			AntiCrash::listen(new DuelListener($this));
			AntiCrash::listen(new CloudListener($this));

			$map = $this->getServer()->getCommandMap();
			$freeAliases = array_values(array_filter(["hub", "lobby"], fn(string $name) => $map->getCommand($name) === null));
			$map->registerAll("rustcore", [
				new SpawnCommand($this, $freeAliases),
				new PingCommand($this),
				new DuelCommand($this),
				new FlyCommand($this),
				new NickCommand($this),
				new PartyCommand($this),
			]);
			foreach (["kill", "ver", "me"] as $name) {
				$cmd = $map->getCommand($name);
				if ($cmd !== null) {
					$map->unregister($cmd);
				}
			}

			$this->startClock();
			RankHook::registerTags();
			$this->getLogger()->info(self::THEME . self::DISCLAIMER);
		} catch (\Throwable $e) {
			AntiCrash::report("onEnable", $e);
			throw new DisablePluginException("RustCore failed to start, see plugin_data/RustCore/crash-log.txt");
		}
	}

	private function startClock() : void {
		$scheduler = $this->getScheduler();
		$scheduler->scheduleRepeatingTask(AntiCrash::task("second-clock", function() : void {
			$this->duelManager->tick();
			foreach ($this->getServer()->getOnlinePlayers() as $player) {
				AntiCrash::run("player-tick " . $player->getName(), function() use ($player) : void {
					SafeTeleport::scan($player);
					PlayerData::tickCombat($player);
					PlayerData::tickPearl($player);
					Scoreboard::update($player);
					RankHook::updateNameTag($player);
					$player->setScoreTag("§6" . $player->getNetworkSession()->getPing() . "§7ms §8| §6" . PlayerData::getCps($player) . " §7CPS");
				});
			}
		}), 20);
		$dayCycle = AntiCrash::task("day-cycle", function() : void {
			foreach ($this->getServer()->getWorldManager()->getWorlds() as $world) {
				$world->setTime(1000);
				$world->stopTime();
			}
		});
		$scheduler->scheduleDelayedRepeatingTask($dayCycle, 20, 1200);
	}

	protected function onDisable() : void {
		if (isset($this->duelManager)) {
			AntiCrash::run("disable-duels", fn() => $this->duelManager->endAll());
		}
		if (isset($this->stats)) {
			AntiCrash::run("disable-stats", fn() => $this->stats->saveAll());
		}
	}

	public function getStats() : StatsManager { return $this->stats; }

	public function getCosmetics() : CosmeticManager { return $this->cosmetics; }

	public function getArenaManager() : ArenaManager { return $this->arenaManager; }

	public function getDuelManager() : DuelManager { return $this->duelManager; }

	public function getQueueManager() : QueueManager { return $this->queueManager; }

	public function getParties() : PartyManager { return $this->parties; }

	public static function prefix() : string {
		return Ui::prefix();
	}

	public static function getWorldCount(string $world) : int {
		$w = self::getInstance()->getServer()->getWorldManager()->getWorldByName($world);
		return $w === null ? 0 : count($w->getPlayers());
	}
}

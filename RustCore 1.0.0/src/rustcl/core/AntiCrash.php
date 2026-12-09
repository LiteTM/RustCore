<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\event\Event;
use pocketmine\event\EventPriority;
use pocketmine\event\Listener;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;

final class AntiCrash {
	private static ?RustCore $plugin = null;

	private static array $lastReport = [];

	public static function init(RustCore $plugin) : void {
		self::$plugin = $plugin;
	}

	public static function run(string $where, \Closure $fn, ?\Closure $fallback = null) : mixed {
		try {
			return $fn();
		} catch (\Throwable $e) {
			self::report($where, $e);
			if ($fallback !== null) {
				try {
					$fallback();
				} catch (\Throwable $e2) {
					self::report($where . " (fallback)", $e2);
				}
			}
			return null;
		}
	}

	public static function report(string $where, \Throwable $e) : void {
		$now = time();
		if ((self::$lastReport[$where] ?? 0) === $now) {
			return;
		}
		self::$lastReport[$where] = $now;
		if (count(self::$lastReport) > 500) {
			self::$lastReport = [];
		}

		$line = "[AntiCrash] Error in $where: " . get_class($e) . ": " . $e->getMessage() . " (" . basename($e->getFile()) . ":" . $e->getLine() . ")";
		$plugin = self::$plugin;
		if ($plugin === null) {
			error_log($line);
			return;
		}
		$plugin->getLogger()->error($line);
		try {
			file_put_contents(
				$plugin->getDataFolder() . "crash-log.txt",
				"[" . date("Y-m-d H:i:s") . "] " . $line . "\n" . $e->getTraceAsString() . "\n\n",
				FILE_APPEND | LOCK_EX
			);
		} catch (\Throwable) {
		}
	}

	public static function task(string $where, \Closure $fn) : ClosureTask {
		return new ClosureTask(function() use ($where, $fn) : void {
			self::run($where, $fn);
		});
	}

	public static function listen(Listener $listener) : void {
		$plugin = self::$plugin ?? throw new \LogicException("AntiCrash::init() was not called");
		$class = new \ReflectionClass($listener);
		foreach ($class->getMethods(\ReflectionMethod::IS_PUBLIC) as $method) {
			if ($method->isStatic() || $method->getDeclaringClass()->getName() !== $class->getName() || $method->getNumberOfParameters() !== 1) {
				continue;
			}
			$type = $method->getParameters()[0]->getType();
			if (!$type instanceof \ReflectionNamedType || !is_subclass_of($type->getName(), Event::class)) {
				continue;
			}
			$name = $method->getName();
			$where = $class->getShortName() . "::" . $name;
			$plugin->getServer()->getPluginManager()->registerEvent(
				$type->getName(),
				function(Event $event) use ($listener, $name, $where) : void {
					self::run($where, fn() => $listener->$name($event));
				},
				EventPriority::NORMAL,
				$plugin
			);
		}
	}

	public static function rescue(Player $player) : void {
		if (!$player->isConnected()) {
			return;
		}
		$player->setNoClientPredictions(false);
		$plugin = self::$plugin;
		if ($plugin !== null) {
			self::run("rescue-duel", fn() => $plugin->getDuelManager()->forget($player));
			self::run("rescue-queue", fn() => $plugin->getQueueManager()->remove($player));
		}
		self::run("rescue-lobby", fn() => Kit::toLobby($player));
		$player->sendMessage(RustCore::prefix() . "§cSomething went wrong, you were sent back to the lobby.");
	}
}

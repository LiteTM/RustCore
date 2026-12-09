<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\entity\effect\EffectInstance;
use pocketmine\entity\effect\VanillaEffects;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\TextFormat;
use pocketmine\world\Position;
use pocketmine\world\World;

final class SafeTeleport {
	public const TRANSITION_TICKS = 20;

	private static array $pending = [];
	private static int $nextId = 0;

	public static function spawnOf(?World $world) : ?Position {
		if ($world === null || !$world->isLoaded()) {
			return null;
		}
		try {
			return $world->getSafeSpawn();
		} catch (\Throwable $e) {
			AntiCrash::report("safe spawn of " . $world->getFolderName(), $e);
			return null;
		}
	}

	public static function lobbySpawn() : ?Position {
		return self::spawnOf(RustCore::getInstance()->getServer()->getWorldManager()->getDefaultWorld());
	}

	public static function isSafe(?Position $target) : bool {
		return $target !== null && $target->isValid() && $target->y > World::Y_MIN && $target->y < World::Y_MAX;
	}

	public static function isMoving(Player $player) : bool {
		return isset(self::$pending[$player->getName()]);
	}

	public static function to(Player $player, ?Position $target, ?\Closure $onArrive = null) : bool {
		if (!self::isSafe($target)) {
			$player->sendMessage(RustCore::prefix() . TextFormat::RED . "That place is not available right now, try again later.");
			return false;
		}
		$name = $player->getName();
		$plugin = RustCore::getInstance();
		$sameWorld = $player->getWorld() === $target->getWorld();
		if ($sameWorld || !$plugin->isEnabled()) {
			unset(self::$pending[$name]);
			self::arrive($player, $target, $onArrive);
			return true;
		}

		$id = ++self::$nextId;
		self::$pending[$name] = $id;
		$player->getEffects()->add(new EffectInstance(VanillaEffects::BLINDNESS(), self::TRANSITION_TICKS + 10, 0, false));
		$plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $target, $onArrive, $name, $id) : void {
			if ((self::$pending[$name] ?? null) !== $id) {
				return;
			}
			unset(self::$pending[$name]);
			if (!$player->isConnected()) {
				return;
			}

			$safeTarget = self::isSafe($target) ? $target : self::lobbySpawn();
			if ($safeTarget === null) {
				$player->sendMessage(RustCore::prefix() . TextFormat::RED . "That place is not available right now, try again later.");
				return;
			}
			AntiCrash::run("teleport $name", fn() => self::arrive($player, $safeTarget, $onArrive), fn() => AntiCrash::rescue($player));
		}), self::TRANSITION_TICKS);
		return true;
	}

	private static function arrive(Player $player, Position $target, ?\Closure $onArrive) : void {
		$player->teleport($target);
		$player->getEffects()->remove(VanillaEffects::BLINDNESS());
		if ($onArrive !== null) {
			$onArrive();
		}
	}

	public static function scan(Player $player) : void {
		if (self::isMoving($player) || RustCore::getInstance()->getDuelManager()->isInDuel($player)) {
			return;
		}
		$pos = $player->getPosition();
		if (!$pos->isValid() || $pos->y < World::Y_MIN - 5) {
			Kit::toLobby($player);
			$player->sendMessage(RustCore::prefix() . TextFormat::YELLOW . "You were moved to safety.");
		}
	}
}

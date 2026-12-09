<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use rustcl\bridge\RustBridge;

final class Cloud {
	private static function bridge() : ?RustBridge {
		$bridge = class_exists(RustBridge::class) ? RustBridge::getInstance() : null;
		return $bridge !== null && $bridge->getServerName() !== "" ? $bridge : null;
	}

	public static function connected() : bool {
		return self::bridge() !== null;
	}

	public static function serverName() : string {
		return self::bridge()?->getServerName() ?? "";
	}

	public static function sendToHub(Player $player) : void {
		$bridge = self::bridge();
		if ($bridge === null) {
			$player->sendMessage(RustCore::prefix() . TextFormat::GRAY . "This server is not part of a RustCL network.");
			return;
		}
		if (PlayerData::inCombat($player) || RustCore::getInstance()->getDuelManager()->isInDuel($player)) {
			$player->sendMessage(RustCore::prefix() . TextFormat::RED . "You can't leave during combat or a duel!");
			return;
		}
		$hub = $bridge->lobbyServer();
		if ($hub === null) {
			$player->sendMessage(RustCore::prefix() . TextFormat::GRAY . "No hub server is online right now.");
			return;
		}
		$player->sendMessage(RustCore::prefix() . TextFormat::WHITE . "Sending you to " . RustCore::THEME . $hub . TextFormat::WHITE . "...");
		$bridge->transfer($player->getName(), $hub);
	}

	public static function sharedFolder(string $serverPath) : ?string {
		$dir = rtrim(str_replace("\\", "/", $serverPath), "/");
		for ($i = 0; $i < 4 && $dir !== "" && $dir !== dirname($dir); $i++) {
			if (is_file($dir . "/storage/config.json")) {
				return $dir . "/storage/rustcore/";
			}
			$dir = dirname($dir);
		}
		return null;
	}
}

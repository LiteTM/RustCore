<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\RustCore;
use rustcl\core\Settings;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

final class FlyCommand extends CoreCommand {
	public function __construct(RustCore $plugin) {
		parent::__construct($plugin, "fly", "Fly In The Lobby", "/fly <on|off>", "rustcore.fly");
		$this->setPermissionMessage(RustCore::prefix() . TextFormat::RED . "You need [VIP] rank to use fly command!, checkout " . Settings::str("discord", "discord.gg/yourinvite"));
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!$sender instanceof Player) {
			$sender->sendMessage(RustCore::prefix() . "You can execute this command only in-game");
			return;
		}
		$mode = strtolower($args[0] ?? "");
		if ($mode !== "on" && $mode !== "off") {
			$sender->sendMessage(RustCore::prefix() . "/fly <on/off>");
			return;
		}
		if ($sender->getWorld() !== $this->plugin->getServer()->getWorldManager()->getDefaultWorld()) {
			$sender->sendMessage(RustCore::prefix() . TextFormat::RED . "You can only run this command in lobby!");
			return;
		}
		$sender->setAllowFlight($mode === "on");
		if ($mode === "off") {
			$sender->setFlying(false);
		}
		$sender->sendMessage(RustCore::prefix() . ($mode === "on" ? TextFormat::GREEN . "Fly Mode Is Enabled!" : TextFormat::RED . "Fly Mode Is Disabled!"));
	}
}

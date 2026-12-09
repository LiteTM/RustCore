<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\RustCore;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;

final class FlyCommand extends CoreCommand {
	public function __construct(RustCore $plugin) {
		parent::__construct($plugin, "fly", "Fly in the lobby", "/fly [on|off]", "rustcore.fly");
		$this->setPermissionMessage(Ui::prefix() . "§cFlying is a rank perk. Get one at §6" . Settings::str("discord", "discord.gg/yourinvite"));
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!$sender instanceof Player) {
			$sender->sendMessage("This command can only be used in-game.");
			return;
		}
		$mode = strtolower($args[0] ?? ($sender->getAllowFlight() ? "off" : "on"));
		if ($mode !== "on" && $mode !== "off") {
			Ui::error($sender, "Usage: /fly [on|off]");
			return;
		}
		if ($sender->getWorld() !== $this->plugin->getServer()->getWorldManager()->getDefaultWorld()) {
			Ui::error($sender, "You can only fly in the lobby.");
			return;
		}
		$sender->setAllowFlight($mode === "on");
		if ($mode === "off") {
			$sender->setFlying(false);
		}
		Ui::ok($sender, "Flight " . ($mode === "on" ? "§aenabled" : "§cdisabled") . "§7.");
	}
}

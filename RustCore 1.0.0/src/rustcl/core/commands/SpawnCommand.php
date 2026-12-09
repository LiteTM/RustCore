<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use rustcl\core\Kit;
use rustcl\core\PlayerData;
use rustcl\core\RustCore;

final class SpawnCommand extends CoreCommand {
	public function __construct(RustCore $plugin, array $aliases) {
		parent::__construct($plugin, "spawn", "Teleport to the practice lobby", "/spawn", "rustcore.lobby", $aliases);
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!$sender instanceof Player) {
			$sender->sendMessage("This command can only be used in-game!");
			return;
		}
		if (PlayerData::inCombat($sender)) {
			$sender->sendMessage(RustCore::prefix() . "§cYou can't go to spawn during combat!");
			return;
		}
		if ($this->plugin->getDuelManager()->isInDuel($sender)) {
			$sender->sendMessage(RustCore::prefix() . "§cYou can't go to spawn during a duel!");
			return;
		}
		Kit::toLobby($sender);
		$sender->sendMessage(RustCore::prefix() . "§fTeleported to spawn!");
	}
}

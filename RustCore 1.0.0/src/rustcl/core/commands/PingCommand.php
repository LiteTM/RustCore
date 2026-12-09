<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\RustCore;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

final class PingCommand extends CoreCommand {
	public function __construct(RustCore $plugin) {
		parent::__construct($plugin, "ping", "Check Your Or Someone Else's Ping On The Server!", "/ping [player]", "rustcore.ping");
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!isset($args[0])) {
			if (!$sender instanceof Player) {
				$sender->sendMessage("Usage: /ping <player>");
				return;
			}
			$sender->sendMessage(RustCore::prefix() . TextFormat::colorize("&cYour Ping In The Server is: &a" . $sender->getNetworkSession()->getPing()));
			return;
		}
		$player = $this->plugin->getServer()->getPlayerExact($args[0]);
		if ($player === null) {
			$sender->sendMessage(RustCore::prefix() . TextFormat::colorize("&cThe Selected Player is currently offline!"));
			return;
		}
		$sender->sendMessage(RustCore::prefix() . TextFormat::colorize("&c" . $player->getName() . "'s Ping In The Server is: &a" . $player->getNetworkSession()->getPing()));
	}
}

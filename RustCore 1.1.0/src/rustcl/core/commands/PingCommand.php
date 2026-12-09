<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\RustCore;
use rustcl\core\Ui;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;

final class PingCommand extends CoreCommand {
	public function __construct(RustCore $plugin) {
		parent::__construct($plugin, "ping", "Show your ping or another player's", "/ping [player]", "rustcore.ping");
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!isset($args[0])) {
			if (!$sender instanceof Player) {
				$sender->sendMessage("Usage: /ping <player>");
				return;
			}
			Ui::info($sender, "Your ping is " . Ui::hl($sender->getNetworkSession()->getPing() . "ms") . ".");
			return;
		}
		$player = $this->plugin->getServer()->getPlayerByPrefix($args[0]);
		if ($player === null) {
			Ui::error($sender, "That player is not online.");
			return;
		}
		Ui::info($sender, "§f" . $player->getName() . "§7's ping is " . Ui::hl($player->getNetworkSession()->getPing() . "ms") . ".");
	}
}

<?php

declare(strict_types=1);

namespace rustcl\core\listener;

use pocketmine\event\Listener;
use pocketmine\event\server\CommandEvent;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;
use rustcl\core\commands\CoreCommand;
use rustcl\core\PlayerData;
use rustcl\core\RustCore;

final class CloudListener implements Listener {
	private const LEAVE_COMMANDS = ["hub", "lobby", "rustbridge:hub", "rustbridge:lobby"];

	public function __construct(private RustCore $plugin) {}

	public function onCommand(CommandEvent $event) : void {
		$player = $event->getSender();
		if (!$player instanceof Player) {
			return;
		}
		$name = strtolower(explode(" ", ltrim(trim($event->getCommand()), "/"), 2)[0]);
		$command = $this->plugin->getServer()->getCommandMap()->getCommand($name);
		if (!in_array($name, self::LEAVE_COMMANDS, true) || $command === null || $command instanceof CoreCommand) {
			return;
		}
		if (PlayerData::inCombat($player) || $this->plugin->getDuelManager()->isInDuel($player)) {
			$event->cancel();
			$player->sendMessage(RustCore::prefix() . TextFormat::RED . "You can't leave during combat or a duel!");
		}
	}
}

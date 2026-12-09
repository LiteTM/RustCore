<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\AntiCrash;
use rustcl\core\RustCore;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;

abstract class CoreCommand extends Command {
	public function __construct(protected RustCore $plugin, string $name, string $description, string $usage, string $permission, array $aliases = []) {
		parent::__construct($name, $description, $usage, $aliases);
		$this->setPermission($permission);
	}

	abstract protected function run(CommandSender $sender, string $label, array $args) : void;

	final public function execute(CommandSender $sender, string $commandLabel, array $args) : void {
		AntiCrash::run("/" . $this->getName(), fn() => $this->run($sender, $commandLabel, array_values($args)), function() use ($sender) : void {
			$sender->sendMessage(RustCore::prefix() . "§cSomething went wrong running this command. It was logged for the staff.");
			if ($sender instanceof Player) {
				AntiCrash::rescue($sender);
			}
		});
	}
}

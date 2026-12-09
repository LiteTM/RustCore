<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\party\PartyForm;
use rustcl\core\RustCore;
use rustcl\core\Ui;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;

final class PartyCommand extends CoreCommand {
	private const USAGE = "/party [create | invite <player> | accept <leader> | leave | kick <player> | promote <player> | open | disband | fight <leader> | chat <message>]";

	public function __construct(RustCore $plugin) {
		parent::__construct($plugin, "party", "Open the party menu", self::USAGE, "rustcore.party", ["p"]);
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!$sender instanceof Player) {
			$sender->sendMessage("This command can only be used in-game.");
			return;
		}
		$parties = $this->plugin->getParties();
		$target = $args[1] ?? null;
		switch (strtolower($args[0] ?? "")) {
			case "":
				PartyForm::open($sender);
				return;
			case "create":
				$parties->create($sender);
				return;
			case "invite":
				$player = $target !== null ? $this->plugin->getServer()->getPlayerByPrefix($target) : null;
				$player === null ? Ui::error($sender, "That player is not online.") : $parties->invite($sender, $player);
				return;
			case "accept":
			case "join":
				$target === null ? Ui::error($sender, "Usage: /party accept <leader>") : $parties->joinByLeaderName($sender, $target);
				return;
			case "leave":
				$parties->leave($sender);
				return;
			case "kick":
				$target === null ? Ui::error($sender, "Usage: /party kick <player>") : $parties->kick($sender, $target);
				return;
			case "promote":
				$target === null ? Ui::error($sender, "Usage: /party promote <player>") : $parties->promote($sender, $target);
				return;
			case "open":
			case "close":
				$parties->toggleOpen($sender);
				return;
			case "disband":
				$parties->disband($sender);
				return;
			case "fight":
				$target === null ? Ui::error($sender, "Usage: /party fight <leader>") : $parties->acceptChallenge($sender, $target);
				return;
			case "chat":
			case "c":
				$message = trim(implode(" ", array_slice($args, 1)));
				$message === "" ? Ui::error($sender, "Usage: /party chat <message>") : $parties->chat($sender, $message);
				return;
			default:
				Ui::info($sender, self::USAGE);
		}
	}
}

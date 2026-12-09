<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\RustCore;
use rustcl\core\RankHook;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

final class NickCommand extends CoreCommand {
	public function __construct(RustCore $plugin) {
		parent::__construct($plugin, "nick", "Hide your name behind a nickname", "/nick [reset] | /customnick <name|reset>", "rustcore.nick", ["customnick"]);
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!$sender instanceof Player) {
			$sender->sendMessage("This command can only be used in-game!");
			return;
		}
		if (strtolower($args[0] ?? "") === "reset") {
			$this->apply($sender, $sender->getName());
			Ui::ok($sender, "Nickname reset.");
			return;
		}
		if (strtolower($label) === "customnick") {
			$nick = implode(" ", $args);
			$error = match (true) {
				$nick === "" => "Usage: /customnick <name|reset>",
				strlen($nick) < 3 => "Nicknames must be at least 3 characters.",
				strlen($nick) > 16 => "Nicknames must be at most 16 characters.",
				preg_match('/^[a-zA-Z0-9 ]+$/', $nick) !== 1 => "Nicknames must be alphanumeric.",
				$this->inUse($nick, $sender) => "That nickname is currently in use.",
				default => null,
			};
			if ($error !== null) {
				Ui::error($sender, $error);
				return;
			}
		} else {
			$names = Settings::nicknames();
			if (count($names) === 0) {
				Ui::error($sender, "No nicknames are set up in nicknames.txt.");
				return;
			}
			$nick = $names[array_rand($names)];
		}
		$this->apply($sender, $nick);
		Ui::ok($sender, "You are now playing as " . Ui::hl($nick) . ". Use " . Ui::hl("/nick reset") . " to go back.");
	}

	private function inUse(string $nick, Player $self) : bool {
		foreach ($this->plugin->getServer()->getOnlinePlayers() as $p) {
			if ($p !== $self && (strcasecmp($p->getName(), $nick) === 0 || strcasecmp($p->getDisplayName(), $nick) === 0)) {
				return true;
			}
		}
		return false;
	}

	private function apply(Player $player, string $nick) : void {
		$player->setDisplayName($nick);
		RankHook::updateNameTag($player);
	}
}

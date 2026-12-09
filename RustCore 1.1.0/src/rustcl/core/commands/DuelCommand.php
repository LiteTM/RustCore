<?php

declare(strict_types=1);

namespace rustcl\core\commands;

use rustcl\core\RustCore;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\command\CommandSender;
use pocketmine\player\Player;

final class DuelCommand extends CoreCommand {
	private array $requests = [];

	public function __construct(RustCore $plugin) {
		parent::__construct($plugin, "duel", "Challenge a player to a duel", "/duel <player> <mode> | /accept <player> | /rematch", "rustcore.duel", ["accept", "rematch"]);
	}

	protected function run(CommandSender $sender, string $label, array $args) : void {
		if (!$sender instanceof Player) {
			$sender->sendMessage("This command can only be used in-game.");
			return;
		}
		switch (strtolower($label)) {
			case "rematch":
				$this->plugin->getDuelManager()->requestRematch($sender);
				return;
			case "accept":
				count($args) === 1 ? $this->accept($sender, $args[0]) : Ui::error($sender, "Usage: /accept <player>");
				return;
		}
		if (count($args) !== 2) {
			Ui::error($sender, "Usage: /duel <player> <" . implode("|", Settings::MODES) . ">");
			return;
		}
		$this->request($sender, $args[0], strtolower($args[1]));
	}

	private function request(Player $sender, string $targetName, string $mode) : void {
		$target = $this->plugin->getServer()->getPlayerByPrefix($targetName);
		$duels = $this->plugin->getDuelManager();
		if ($target === null) {
			Ui::error($sender, "That player is not online.");
			return;
		}
		if ($target === $sender) {
			Ui::error($sender, "You can't duel yourself.");
			return;
		}
		if ($duels->isBusy($sender) || $duels->isBusy($target)) {
			Ui::error($sender, "One of you is in a match, queue or fight.");
			return;
		}
		if (!in_array($mode, Settings::MODES, true)) {
			Ui::error($sender, "Unknown mode. Pick one of: " . implode(", ", Settings::MODES));
			return;
		}
		$this->requests[$target->getName()] = ["challenger" => $sender->getName(), "mode" => $mode, "time" => time()];
		Ui::ok($sender, "Sent a " . Ui::hl(ucfirst($mode)) . " duel request to §f" . $target->getName() . "§7.");
		Ui::info($target, "§f" . $sender->getName() . " §7challenged you to " . Ui::hl(ucfirst($mode)) . ". Type " . Ui::hl("/accept " . $sender->getName()) . " within " . Settings::int("duel-request-seconds", 30) . "s.");
		Ui::ping($target);
	}

	private function accept(Player $sender, string $challengerName) : void {
		$request = $this->requests[$sender->getName()] ?? null;
		if ($request === null) {
			Ui::error($sender, "You have no duel requests.");
			return;
		}
		if (strcasecmp($request["challenger"], $challengerName) !== 0) {
			Ui::error($sender, $challengerName . " didn't challenge you.");
			return;
		}
		unset($this->requests[$sender->getName()]);
		if (time() - $request["time"] > Settings::int("duel-request-seconds", 30)) {
			Ui::error($sender, "That duel request expired.");
			return;
		}
		$challenger = $this->plugin->getServer()->getPlayerExact($request["challenger"]);
		if ($challenger === null) {
			Ui::error($sender, "That player left.");
			return;
		}
		$duels = $this->plugin->getDuelManager();
		if ($duels->isBusy($sender) || $duels->isBusy($challenger)) {
			Ui::error($sender, "One of you is busy right now.");
			return;
		}
		$duels->start([$challenger], [$sender], $request["mode"]);
	}
}

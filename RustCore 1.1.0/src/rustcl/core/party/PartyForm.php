<?php

declare(strict_types=1);

namespace rustcl\core\party;

use dktapps\pmforms\CustomForm;
use dktapps\pmforms\CustomFormResponse;
use dktapps\pmforms\element\Dropdown;
use dktapps\pmforms\FormIcon;
use dktapps\pmforms\MenuForm;
use dktapps\pmforms\MenuOption;
use dktapps\pmforms\ModalForm;
use rustcl\core\AntiCrash;
use rustcl\core\Forms;
use rustcl\core\RustCore;
use rustcl\core\Ui;
use pocketmine\player\Player;

final class PartyForm {
	private static function icon(string $path) : FormIcon {
		return new FormIcon("textures/" . $path, FormIcon::IMAGE_TYPE_PATH);
	}

	private static function manager() : PartyManager {
		return RustCore::getInstance()->getParties();
	}

	private static function menu(Player $player, string $title, string $text, array $buttons) : void {
		$options = array_map(fn(array $b) => new MenuOption($b[0], self::icon($b[1])), $buttons);
		$player->sendForm(new MenuForm(Ui::title($title), $text, $options, function(Player $player, int $selected) use ($buttons) : void {
			if (isset($buttons[$selected])) {
				AntiCrash::run("party-form", fn() => ($buttons[$selected][2])(), fn() => AntiCrash::rescue($player));
			}
		}));
	}

	public static function open(Player $player) : void {
		$party = self::manager()->get($player);
		$party === null ? self::noParty($player) : self::inParty($player, $party);
	}

	private static function noParty(Player $player) : void {
		$invites = self::manager()->invitesFor($player);
		$open = self::manager()->openParties();
		self::menu($player, "Party", "§7Play together: party fights split your group into two teams, or take on another party.", [
			[Ui::button("Create a party"), "items/name_tag", fn() => self::manager()->create($player)],
			[Ui::button("Invites", "§6" . count($invites) . " §8waiting"), "items/paper", fn() => self::partyList($player, "Invites", $invites)],
			[Ui::button("Open parties", "§6" . count($open) . " §8to join"), "items/ender_pearl", fn() => self::partyList($player, "Open Parties", $open)],
		]);
	}

	private static function partyList(Player $player, string $title, array $list) : void {
		$buttons = array_map(fn(Party $party) => [
			Ui::button($party->getName(), "§6" . $party->size() . "§8/" . PartyManager::maxSize() . " players"),
			"items/name_tag",
			fn() => self::manager()->join($player, $party),
		], $list);
		self::menu($player, $title, $list === [] ? "§7Nothing here right now." : "§7Tap a party to join it.", $buttons);
	}

	private static function inParty(Player $player, Party $party) : void {
		$manager = self::manager();
		$text = "§7Leader §6" . $party->getLeader()->getName() . "\n§7Members §6" . $party->size() . "§7/" . PartyManager::maxSize()
			. "\n§7Status §6" . ($party->isOpen() ? "Open" : "Invite only");
		$buttons = [[Ui::button("Members", "§6" . $party->size() . " §8in party"), "items/book_writable", fn() => self::members($player, $party)]];
		if ($party->isLeader($player)) {
			$requests = $manager->requestsFor($party);
			$buttons[] = [Ui::button("Invite players"), "items/name_tag", fn() => self::invite($player)];
			$buttons[] = [Ui::button("Party split", "Your party in two teams"), "items/iron_sword", fn() => Forms::pickMode($player, "Party Split",
				fn(Player $player, string $mode) => self::manager()->split($player, $mode))];
			$buttons[] = [Ui::button("Fight a party"), "items/diamond_sword", fn() => self::challenge($player, $party)];
			$buttons[] = [Ui::button("Fight requests", "§6" . count($requests) . " §8waiting"), "items/paper", fn() => self::requests($player, $party)];
			$buttons[] = [Ui::button($party->isOpen() ? "Make invite only" : "Open to everyone"), "items/comparator", fn() => $manager->toggleOpen($player)];
			$buttons[] = [Ui::button("§cDisband party"), "items/door_wood", fn() => self::confirm($player, "Disband the party?", fn() => $manager->disband($player))];
		} else {
			$buttons[] = [Ui::button("§cLeave party"), "items/door_wood", fn() => $manager->leave($player)];
		}
		self::menu($player, $party->getName(), $text, $buttons);
	}

	private static function confirm(Player $player, string $question, \Closure $then) : void {
		$player->sendForm(new ModalForm(Ui::title("Are you sure?"), "§7" . $question, function(Player $player, bool $choice) use ($then) : void {
			if ($choice) {
				AntiCrash::run("party-confirm", $then);
			}
		}, "§l§cYes", "§lNo"));
	}

	private static function members(Player $player, Party $party) : void {
		$leader = $party->isLeader($player);
		$buttons = [];
		foreach ($party->getMembers() as $name => $member) {
			$isLeader = $party->getLeader() === $member;
			$buttons[] = [
				Ui::button($name, $isLeader ? "§6Leader" : ($leader ? "Tap to manage" : "Member")),
				$isLeader ? "items/gold_helmet" : "items/iron_helmet",
				function() use ($player, $party, $name, $leader) : void {
					if (!$leader || $name === $player->getName()) {
						return;
					}
					self::menu($player, $name, "§7What do you want to do with §f$name§7?", [
						[Ui::button("Make leader"), "items/gold_helmet", fn() => self::manager()->promote($player, $name)],
						[Ui::button("§cKick"), "items/door_wood", fn() => self::confirm($player, "Kick $name from the party?", fn() => self::manager()->kick($player, $name))],
					]);
				},
			];
		}
		self::menu($player, "Members", $leader ? "§7Tap a member to promote or kick them." : "", $buttons);
	}

	private static function invite(Player $player) : void {
		$names = [];
		foreach (RustCore::getInstance()->getServer()->getOnlinePlayers() as $online) {
			if ($online !== $player && self::manager()->get($online) === null) {
				$names[] = $online->getName();
			}
		}
		if ($names === []) {
			Ui::error($player, "Nobody is free to invite right now.");
			return;
		}
		$player->sendForm(new CustomForm(Ui::title("Invite Players"), [new Dropdown("player", "§7Who do you want to invite?", $names)],
			function(Player $player, CustomFormResponse $response) use ($names) : void {
				$target = RustCore::getInstance()->getServer()->getPlayerExact($names[$response->getInt("player")] ?? "");
				if ($target === null) {
					Ui::error($player, "That player left.");
					return;
				}
				AntiCrash::run("party-invite", fn() => self::manager()->invite($player, $target));
			}));
	}

	private static function challenge(Player $player, Party $party) : void {
		$others = array_values(array_filter(self::manager()->all(), fn(Party $other) => $other !== $party));
		if ($others === []) {
			Ui::error($player, "There are no other parties online.");
			return;
		}
		$buttons = array_map(fn(Party $other) => [
			Ui::button($other->getName(), "§6" . $other->size() . " §8players"),
			"items/name_tag",
			fn() => Forms::pickMode($player, "Fight " . $other->getName(), fn(Player $player, string $mode) => self::manager()->challenge($player, $other, $mode)),
		], $others);
		self::menu($player, "Fight a Party", "§7Pick the party you want to fight.", $buttons);
	}

	private static function requests(Player $player, Party $party) : void {
		$buttons = [];
		foreach (self::manager()->requestsFor($party) as $from => $mode) {
			$buttons[] = [Ui::button($from . "'s Party", "§6" . ucfirst($mode) . " §8- tap to accept"), "items/paper", fn() => self::manager()->acceptChallenge($player, $from)];
		}
		self::menu($player, "Fight Requests", $buttons === [] ? "§7No party has challenged you." : "§7Tap a request to start the fight.", $buttons);
	}
}

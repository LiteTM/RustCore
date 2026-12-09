<?php

declare(strict_types=1);

namespace rustcl\core;

use dktapps\pmforms\FormIcon;
use dktapps\pmforms\MenuForm;
use dktapps\pmforms\MenuOption;
use pocketmine\player\GameMode;
use pocketmine\player\Player;

final class Forms {
	private const FFA_ICONS = [
		RustCore::NODEBUFF_FFA => ["Nodebuff", "textures/items/potion_bottle_splash_heal.png"],
		RustCore::SUMO_FFA => ["Sumo", "textures/items/lead.png"],
		RustCore::BUILD_FFA => ["Build", "textures/blocks/sandstone_bottom.png"],
		RustCore::MIDFIGHT_FFA => ["Midfight", "textures/items/diamond_chestplate.png"],
	];

	public const DUEL_ICONS = [
		"sumo" => ["Sumo", "textures/items/lead.png"],
		"nodebuff" => ["Nodebuff", "textures/items/potion_bottle_splash_heal.png"],
		"midfight" => ["Midfight", "textures/items/gold_sword.png"],
		"boxing" => ["Boxing", "textures/items/diamond_chestplate.png"],
		"bedfight" => ["Bedfight", "textures/items/bed_red.png"],
	];

	public static function sendFfa(Player $player) : void {
		$arenas = array_keys(self::FFA_ICONS);
		$worlds = Settings::ffaWorlds();
		$options = [];
		foreach (self::FFA_ICONS as $arena => [$label, $icon]) {
			$options[] = new MenuOption(Ui::button($label, "§6" . RustCore::getWorldCount($worlds[$arena]) . " §8playing"), new FormIcon($icon, FormIcon::IMAGE_TYPE_PATH));
		}
		$player->sendForm(new MenuForm(
			Ui::title("Free For All"),
			"§7Jump into an arena. Every kill pays §6" . Settings::int("ffa-kill-coins", 10) . " coins§7, and kill streaks pay extra.",
			$options,
			function(Player $player, int $selected) use ($arenas) : void {
				AntiCrash::run("ffa-form", fn() => isset($arenas[$selected]) ? self::joinFfa($player, $arenas[$selected]) : null, fn() => AntiCrash::rescue($player));
			}
		));
	}

	public static function joinFfa(Player $player, string $arena) : void {
		$main = RustCore::getInstance();
		if ($main->getDuelManager()->isBusy($player)) {
			Ui::error($player, "Leave your match or queue first.");
			return;
		}
		$world = $main->getServer()->getWorldManager()->getWorldByName(Settings::ffaWorlds()[$arena]);
		$spawn = SafeTeleport::spawnOf($world);
		if ($spawn === null) {
			Ui::error($player, "This arena is not available right now.");
			return;
		}
		SafeTeleport::to($player, $spawn, function() use ($player, $arena) : void {
			PlayerData::setArena($player, $arena);
			Kit::sendFfaKit($player, $arena);
			$player->setGamemode(GameMode::SURVIVAL);
			$player->sendTitle("§6§l" . strtoupper(self::FFA_ICONS[$arena][0] ?? "FFA"), "§7Free For All", 5, 30, 10);
		});
	}

	public static function sendDuels(Player $player) : void {
		$main = RustCore::getInstance();
		if ($main->getParties()->get($player) !== null) {
			Ui::info($player, "You are in a party. Party fights are in the " . Ui::hl("Party") . " menu.");
		}
		$queue = $main->getQueueManager();
		$duels = $main->getDuelManager();
		$modes = array_keys(self::DUEL_ICONS);
		$options = [];
		foreach (self::DUEL_ICONS as $mode => [$label, $icon]) {
			$options[] = new MenuOption(Ui::button($label, "§6" . $queue->getCount($mode) . " §8queued  §6" . $duels->countPlaying($mode) . " §8playing"), new FormIcon($icon, FormIcon::IMAGE_TYPE_PATH));
		}
		$player->sendForm(new MenuForm(
			Ui::title("Duels"),
			"§7Pick a mode to join its queue. You can also challenge someone with §6/duel <player> <mode>§7.",
			$options,
			function(Player $player, int $selected) use ($modes) : void {
				AntiCrash::run("duel-form", fn() => isset($modes[$selected]) ? RustCore::getInstance()->getQueueManager()->join($player, $modes[$selected]) : null, fn() => AntiCrash::rescue($player));
			}
		));
	}

	public static function pickMode(Player $player, string $title, \Closure $then) : void {
		$modes = array_keys(self::DUEL_ICONS);
		$options = [];
		foreach (self::DUEL_ICONS as [$label, $icon]) {
			$options[] = new MenuOption(Ui::button($label), new FormIcon($icon, FormIcon::IMAGE_TYPE_PATH));
		}
		$player->sendForm(new MenuForm(Ui::title($title), "§7Pick a mode.", $options, function(Player $player, int $selected) use ($modes, $then) : void {
			AntiCrash::run("pick-mode", fn() => isset($modes[$selected]) ? $then($player, $modes[$selected]) : null, fn() => AntiCrash::rescue($player));
		}));
	}
}

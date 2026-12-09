<?php

declare(strict_types=1);

namespace rustcl\core;

use dktapps\pmforms\FormIcon;
use dktapps\pmforms\MenuForm;
use dktapps\pmforms\MenuOption;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

final class Forms {
	private const FFA_ICONS = [
		RustCore::NODEBUFF_FFA => [TextFormat::WHITE . "Nodebuff", "textures/items/potion_bottle_splash_heal.png"],
		RustCore::SUMO_FFA => [TextFormat::WHITE . "Sumo", "textures/items/lead.png"],
		RustCore::BUILD_FFA => [TextFormat::WHITE . "Build", "textures/blocks/sandstone_bottom.png"],
		RustCore::MIDFIGHT_FFA => [TextFormat::WHITE . "Midfight", "textures/items/diamond_chestplate.png"],
	];

	private const DUEL_ICONS = [
		"sumo" => [TextFormat::WHITE . "Sumo", "textures/items/lead.png"],
		"nodebuff" => [TextFormat::WHITE . "Nodebuff", "textures/items/potion_bottle_splash_heal.png"],
		"midfight" => [TextFormat::WHITE . "Midfight", "textures/items/gold_sword.png"],
		"boxing" => [TextFormat::WHITE . "Boxing", "textures/items/diamond_chestplate.png"],
		"bedfight" => [TextFormat::WHITE . "Bedfight", "textures/items/bed_red.png"],
	];

	public static function sendFfa(Player $player) : void {
		$arenas = array_keys(self::FFA_ICONS);
		$worlds = Settings::ffaWorlds();
		$options = [];
		foreach (self::FFA_ICONS as $arena => [$label, $icon]) {
			$options[] = new MenuOption($label . "\n" . TextFormat::WHITE . RustCore::getWorldCount($worlds[$arena]) . " playing", new FormIcon($icon, FormIcon::IMAGE_TYPE_PATH));
		}
		$player->sendForm(new MenuForm(
			RustCore::THEME . "Free for All",
			TextFormat::WHITE . "Choose an arena and jump into a practice match.",
			$options,
			function(Player $player, int $selected) use ($arenas) : void {
				AntiCrash::run("ffa-form", fn() => isset($arenas[$selected]) ? self::joinFfa($player, $arenas[$selected]) : null, fn() => AntiCrash::rescue($player));
			}
		));
	}

	public static function joinFfa(Player $player, string $arena) : void {
		$main = RustCore::getInstance();
		if ($main->getDuelManager()->isInDuel($player) || $main->getQueueManager()->isInQueue($player)) {
			$player->sendMessage(RustCore::prefix() . TextFormat::YELLOW . "Leave your duel or queue first!");
			return;
		}
		$world = $main->getServer()->getWorldManager()->getWorldByName(Settings::ffaWorlds()[$arena]);
		$spawn = SafeTeleport::spawnOf($world);
		if ($spawn === null) {
			$player->sendMessage(RustCore::prefix() . TextFormat::RED . "This FFA arena is not available right now.");
			return;
		}
		SafeTeleport::to($player, $spawn, function() use ($player, $arena) : void {
			PlayerData::setArena($player, $arena);
			Kit::sendFfaKit($player, $arena);
			$player->setGamemode(GameMode::SURVIVAL);
		});
	}

	public static function sendDuels(Player $player) : void {
		$queue = RustCore::getInstance()->getQueueManager();
		$modes = array_keys(self::DUEL_ICONS);
		$options = [];
		foreach (self::DUEL_ICONS as $mode => [$label, $icon]) {
			$options[] = new MenuOption($label . "\n" . TextFormat::WHITE . "Queued: " . $queue->getCount($mode), new FormIcon($icon, FormIcon::IMAGE_TYPE_PATH));
		}
		$player->sendForm(new MenuForm(
			RustCore::THEME . "Unranked Duels",
			TextFormat::WHITE . "Choose a mode to join its matchmaking queue.",
			$options,
			function(Player $player, int $selected) use ($modes) : void {
				AntiCrash::run("duel-form", fn() => isset($modes[$selected]) ? RustCore::getInstance()->getQueueManager()->join($player, $modes[$selected]) : null, fn() => AntiCrash::rescue($player));
			}
		));
	}
}

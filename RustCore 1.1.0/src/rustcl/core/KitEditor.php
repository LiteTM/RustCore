<?php

declare(strict_types=1);

namespace rustcl\core;

use dktapps\pmforms\FormIcon;
use dktapps\pmforms\MenuForm;
use dktapps\pmforms\MenuOption;
use pocketmine\color\Color;
use pocketmine\inventory\Inventory;
use pocketmine\player\GameMode;
use pocketmine\player\Player;

final class KitEditor {
	public const KITS = [
		"nodebuff" => ["Nodebuff", "textures/items/potion_bottle_splash_heal.png"],
		"build" => ["Build FFA", "textures/blocks/sandstone_bottom.png"],
		"bedfight" => ["Bedfight", "textures/items/bed_red.png"],
	];

	private const SLOTS = 36;

	private static array $editing = [];

	public static function isEditing(Player $player) : bool {
		return isset(self::$editing[$player->getName()]);
	}

	public static function stop(Player $player) : void {
		unset(self::$editing[$player->getName()]);
	}

	public static function sendMenu(Player $player) : void {
		$stats = RustCore::getInstance()->getStats();
		$kits = array_keys(self::KITS);
		$options = [];
		foreach (self::KITS as $kit => [$label, $icon]) {
			$custom = $stats->getLayout($player, $kit) !== [];
			$options[] = new MenuOption(Ui::button($label, $custom ? "§6Custom layout" : "Default layout"), new FormIcon($icon, FormIcon::IMAGE_TYPE_PATH));
		}
		$player->sendForm(new MenuForm(
			Ui::title("Kit Editor"),
			"§7Pick a kit, move the items where you want them, then §6sneak §7to save.\n\n§7Your layout is used in FFA and duels on every RustCore server.",
			$options,
			function(Player $player, int $selected) use ($kits) : void {
				AntiCrash::run("kit-editor-menu", fn() => isset($kits[$selected]) ? self::start($player, $kits[$selected]) : null, fn() => AntiCrash::rescue($player));
			}
		));
	}

	public static function start(Player $player, string $kit) : void {
		$main = RustCore::getInstance();
		if ($main->getDuelManager()->isBusy($player) || PlayerData::getArena($player) !== RustCore::LOBBY) {
			Ui::error($player, "You can only edit kits in the lobby.");
			return;
		}
		self::giveKit($player, $kit);
		$player->setGamemode(GameMode::ADVENTURE);
		self::$editing[$player->getName()] = $kit;
		$player->sendTitle("§6§lKIT EDITOR", "§7Sneak when you are done", 5, 50, 10);
		Ui::info($player, "Editing " . Ui::hl(self::KITS[$kit][0]) . ". Move your items, then §6sneak §7to save or cancel.");
	}

	private static function giveKit(Player $player, string $kit) : void {
		match ($kit) {
			"nodebuff" => Kit::sendNodebuffKit($player),
			"build" => Kit::sendBuildFfaKit($player),
			"bedfight" => Kit::sendBedfightKit($player, new Color(255, 140, 0)),
			default => null,
		};
	}

	public static function sendSaveMenu(Player $player) : void {
		$kit = self::$editing[$player->getName()] ?? null;
		if ($kit === null) {
			return;
		}
		$actions = [
			fn() => self::save($player, $kit),
			fn() => null,
			fn() => self::reset($player, $kit),
			fn() => self::finish($player, "Edit cancelled. Your layout was not changed."),
		];
		$player->sendForm(new MenuForm(
			Ui::title(self::KITS[$kit][0]),
			"§7Save this layout?",
			[
				new MenuOption(Ui::button("Save layout", "Use it from now on"), new FormIcon("textures/ui/confirm", FormIcon::IMAGE_TYPE_PATH)),
				new MenuOption(Ui::button("Keep editing"), new FormIcon("textures/ui/refresh_light", FormIcon::IMAGE_TYPE_PATH)),
				new MenuOption(Ui::button("Reset to default"), new FormIcon("textures/ui/icon_trash", FormIcon::IMAGE_TYPE_PATH)),
				new MenuOption(Ui::button("Cancel"), new FormIcon("textures/ui/cancel", FormIcon::IMAGE_TYPE_PATH)),
			],
			function(Player $player, int $selected) use ($actions, $kit) : void {
				if ((self::$editing[$player->getName()] ?? null) !== $kit) {
					return;
				}
				AntiCrash::run("kit-editor-save", fn() => isset($actions[$selected]) ? ($actions[$selected])() : null, fn() => AntiCrash::rescue($player));
			}
		));
	}

	private static function save(Player $player, string $kit) : void {
		RustCore::getInstance()->getStats()->setLayout($player, $kit, self::layoutOf($player->getInventory()));
		self::finish($player, "Saved your " . Ui::hl(self::KITS[$kit][0]) . " layout.");
	}

	public static function layoutOf(Inventory $inventory) : array {
		$layout = [];
		for ($slot = 0; $slot < min(self::SLOTS, $inventory->getSize()); $slot++) {
			$item = $inventory->getItem($slot);
			$layout[] = $item->isNull() ? "" : (string) $item->getStateId();
		}
		while ($layout !== [] && end($layout) === "") {
			array_pop($layout);
		}
		return $layout;
	}

	private static function reset(Player $player, string $kit) : void {
		RustCore::getInstance()->getStats()->setLayout($player, $kit, []);
		self::finish($player, "Your " . Ui::hl(self::KITS[$kit][0]) . " layout is back to the default.");
	}

	private static function finish(Player $player, string $message) : void {
		self::stop($player);
		Kit::sendLobbyKit($player);
		Ui::ok($player, $message);
	}

	public static function apply(Player $player, string $kit) : void {
		if (!isset(self::KITS[$kit]) || self::isEditing($player)) {
			return;
		}
		$layout = RustCore::getInstance()->getStats()->getLayout($player, $kit);
		if ($layout !== []) {
			self::arrange($player->getInventory(), $layout);
		}
	}

	public static function arrange(Inventory $inventory, array $layout) : void {
		$pool = $inventory->getContents();
		$inventory->clearAll();
		$used = [];
		foreach ($layout as $slot => $stateId) {
			if ($stateId === "" || $slot >= self::SLOTS) {
				continue;
			}
			foreach ($pool as $key => $item) {
				if ((string) $item->getStateId() === $stateId) {
					$inventory->setItem($slot, $item);
					$used[$slot] = true;
					unset($pool[$key]);
					break;
				}
			}
		}
		foreach ($pool as $slot => $item) {
			if (!isset($used[$slot]) && $inventory->getItem($slot)->isNull()) {
				$inventory->setItem($slot, $item);
				$used[$slot] = true;
			} else {
				$inventory->addItem($item);
			}
		}
	}
}

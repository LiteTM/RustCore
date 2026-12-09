<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\command\CommandSender;
use pocketmine\player\Player;
use pocketmine\world\sound\NoteSound;
use pocketmine\world\sound\XpCollectSound;
use pocketmine\world\sound\XpLevelUpSound;
use pocketmine\world\sound\NoteInstrument;

final class Ui {
	public const ACCENT = "§6";
	public const TEXT = "§f";
	public const MUTED = "§7";
	public const DARK = "§8";

	public static function prefix() : string {
		return "§6§l" . Settings::str("server-name", "RustCore") . "§r §8» §7";
	}

	public static function info(CommandSender $to, string $text) : void {
		$to->sendMessage(self::prefix() . $text);
	}

	public static function ok(CommandSender $to, string $text) : void {
		$to->sendMessage(self::prefix() . $text);
		if ($to instanceof Player) {
			$to->broadcastSound(new XpCollectSound(), [$to]);
		}
	}

	public static function error(CommandSender $to, string $text) : void {
		$to->sendMessage(self::prefix() . "§c" . $text);
		if ($to instanceof Player) {
			$to->broadcastSound(new NoteSound(NoteInstrument::BASS_DRUM, 0), [$to]);
		}
	}

	public static function ping(Player $player) : void {
		$player->broadcastSound(new XpCollectSound(), [$player]);
	}

	public static function fanfare(Player $player) : void {
		$player->broadcastSound(new XpLevelUpSound(10), [$player]);
	}

	public static function title(string $text) : string {
		return "§l§6" . $text;
	}

	public static function button(string $label, string $sub = "") : string {
		return "§l§8" . $label . ($sub === "" ? "" : "\n§r§8" . $sub);
	}

	public static function item(string $name) : string {
		return "§r§l§6" . $name . "§r§7 » Use";
	}

	public static function hl(string|int $value) : string {
		return "§6" . $value . "§7";
	}
}

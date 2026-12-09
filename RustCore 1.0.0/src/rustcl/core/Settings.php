<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\math\Vector3;
use pocketmine\utils\Config;

final class Settings {
	private static array $config = [];

	private static array $arenas = [];

	private static array $nicknames = [];

	public const MODES = ["sumo", "nodebuff", "midfight", "boxing", "bedfight"];

	public static function load(string $dir) : void {
		self::$config = (new Config($dir . "config.yml", Config::YAML))->getAll();
		self::$arenas = (new Config($dir . "arenas.yml", Config::YAML))->getAll();
		$file = $dir . "nicknames.txt";
		$lines = is_file($file) ? file($file, FILE_IGNORE_NEW_LINES | FILE_SKIP_EMPTY_LINES) : false;
		self::$nicknames = array_values(array_filter(
			array_map("trim", $lines === false ? [] : $lines),
			fn(string $n) => $n !== "" && !str_starts_with($n, "#")
		));
	}

	public static function str(string $key, string $default) : string {
		$v = self::$config[$key] ?? null;
		return is_scalar($v) && (string) $v !== "" ? (string) $v : $default;
	}

	public static function int(string $key, int $default) : int {
		$v = self::$config[$key] ?? null;
		return is_int($v) ? $v : (is_numeric($v) ? (int) $v : $default);
	}

	public static function bool(string $key, bool $default) : bool {
		$v = self::$config[$key] ?? null;
		return is_bool($v) ? $v : $default;
	}

	public static function ffaWorlds() : array {
		return [
			RustCore::NODEBUFF_FFA => self::str("ffa-nodebuff", "ffa_nodebuff"),
			RustCore::SUMO_FFA => self::str("ffa-sumo", "ffa_sumo"),
			RustCore::BUILD_FFA => self::str("ffa-build", "ffa_build"),
			RustCore::MIDFIGHT_FFA => self::str("ffa-midfight", "ffa_midfight"),
		];
	}

	public static function ffaArenaOf(string $worldFolder) : ?string {
		$key = array_search($worldFolder, self::ffaWorlds(), true);
		return $key === false ? null : $key;
	}

	public static function nicknames() : array {
		return self::$nicknames;
	}

	private static function arena(string $mode, string $key) : mixed {
		$arena = self::$arenas[$mode] ?? null;
		return is_array($arena) ? ($arena[$key] ?? null) : null;
	}

	public static function arenaWorld(string $mode) : ?string {
		$v = self::arena($mode, "world");
		return is_string($v) && $v !== "" ? $v : null;
	}

	public static function arenaPos(string $mode, string $key) : ?Vector3 {
		$v = self::arena($mode, $key);
		return self::parseVector(is_scalar($v) ? (string) $v : "");
	}

	public static function arenaVoidY(string $mode, int $default) : int {
		$v = self::arena($mode, "void-y");
		return is_numeric($v) ? (int) $v : $default;
	}

	public static function parseVector(string $text) : ?Vector3 {
		$parts = explode(":", $text);
		if (count($parts) !== 3 || !is_numeric($parts[0]) || !is_numeric($parts[1]) || !is_numeric($parts[2])) {
			return null;
		}
		return new Vector3((float) $parts[0], (float) $parts[1], (float) $parts[2]);
	}
}

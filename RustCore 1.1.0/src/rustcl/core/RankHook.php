<?php

declare(strict_types=1);

namespace rustcl\core;

use pocketmine\player\Player;
use pocketmine\Server;

final class RankHook {
	private const RS = "\\IvanCraft623\\RankSystem\\RankSystem";

	public static function available() : bool {
		$plugin = Server::getInstance()->getPluginManager()->getPlugin("RankSystem");
		return $plugin !== null && $plugin->isEnabled() && class_exists(self::RS);
	}

	private static function session(Player $player) : ?object {
		if (!self::available()) {
			return null;
		}
		$rs = self::RS;
		return $rs::getInstance()->getSessionManager()->get($player);
	}

	public static function rankName(Player $player) : string {
		$name = AntiCrash::run("RankSystem rank", fn() => self::session($player)?->getHighestRank()->getName());
		return is_string($name) ? $name : "Player";
	}

	public static function updateNameTag(Player $player) : void {
		$tag = AntiCrash::run("RankSystem nametag", fn() => self::session($player)?->getNameTagFormat());
		$player->setNameTag(is_string($tag) ? $tag : $player->getDisplayName());
	}

	public static function registerTags() : void {
		if (!self::available()) {
			return;
		}
		AntiCrash::run("RankSystem tags", function() : void {
			$tagManager = "\\IvanCraft623\\RankSystem\\tag\\TagManager";
			$tagClass = "\\IvanCraft623\\RankSystem\\tag\\Tag";
			$rs = self::RS;
			$nicked = fn($s) : bool => $s->getPlayer() !== null && $s->getPlayer()->getName() !== $s->getPlayer()->getDisplayName();
			$rank = fn($s) => $nicked($s) ? $rs::getInstance()->getRankManager()->getDefault() : $s->getHighestRank();
			$tags = [
				"nick_nametag_ranks_prefix" => fn($s) : string => (string) $rank($s)->getNameTagFormat()["prefix"],
				"nick_nametag_name-color" => fn($s) : string => (string) $rank($s)->getNameTagFormat()["nameColor"],
				"nick_chat_ranks_prefix" => fn($s) : string => (string) $rank($s)->getChatFormat()["prefix"],
				"nick_chat_name-color" => fn($s) : string => (string) $rank($s)->getChatFormat()["nameColor"],
				"nick_chat_format" => fn($s) : string => (string) $rank($s)->getChatFormat()["chatFormat"],
				"nickname" => fn($s) : string => $s->getPlayer()?->getDisplayName() ?? "",
			];
			foreach ($tags as $name => $fn) {
				$tagManager::getInstance()->registerTag(new $tagClass($name, $fn));
			}
		});
	}
}

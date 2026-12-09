<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\Kit;
use rustcl\core\RustCore;
use rustcl\core\Settings;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat;

final class BoxingDuel extends Duel {
	private array $hits = [];

	public function getMode() : string {
		return "boxing";
	}

	protected function giveKit(Player $player) : void {
		$this->hits[$player->getName()] = 0;
		Kit::sendBoxingKit($player);
	}

	protected function onFight() : void {
		foreach ($this->getPlayers() as $p) {
			Kit::sendBoxingEffects($p);
		}
	}

	public function onDamage(EntityDamageEvent $event, Player $victim, ?Player $attacker) : void {
		if ($this->canFight() && $attacker === $this->getOpponent($victim)) {
			$name = $attacker->getName();
			$this->hits[$name] = ($this->hits[$name] ?? 0) + 1;
			if ($this->hits[$name] >= Settings::int("boxing-hits-to-win", 100)) {
				$event->cancel();
				$this->lose($victim);
				return;
			}
		}
		parent::onDamage($event, $victim, $attacker);
	}

	public function getScoreLines(Player $viewer) : array {
		$opponent = $this->getOpponent($viewer);
		$mine = $this->hits[$viewer->getName()] ?? 0;
		$theirs = $this->hits[$opponent->getName()] ?? 0;
		$diff = $mine - $theirs;
		$diffText = $diff > 0 ? TextFormat::GREEN . "(+$diff)" : ($diff < 0 ? TextFormat::RED . "($diff)" : TextFormat::GRAY . "(+0)");
		return [
			"§r§8",
			TextFormat::WHITE . "Hits: " . $diffText,
			TextFormat::GRAY . "  You: " . TextFormat::WHITE . $mine,
			TextFormat::GRAY . "  Them: " . TextFormat::WHITE . $theirs,
			"§r ",
			TextFormat::WHITE . "Your Ping: " . RustCore::THEME . $viewer->getNetworkSession()->getPing(),
			TextFormat::WHITE . "Their Ping: " . RustCore::THEME . ($opponent->isConnected() ? $opponent->getNetworkSession()->getPing() : "N/A"),
			"§r ",
			"§7 " . Settings::str("server-ip", "play.yourserver.net"),
		];
	}
}

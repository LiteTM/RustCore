<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\Kit;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\player\Player;

final class BoxingDuel extends Duel {
	private array $hits = [0, 0];

	public function getMode() : string {
		return "boxing";
	}

	protected function giveKit(Player $player) : void {
		Kit::sendBoxingKit($player);
	}

	protected function onFight() : void {
		foreach ($this->getPlayers() as $p) {
			Kit::sendBoxingEffects($p);
		}
	}

	private function hitsToWin() : int {
		return Settings::int("boxing-hits-to-win", 100) * max(1, count($this->teams[0]), count($this->teams[1]));
	}

	public function onDamage(EntityDamageEvent $event, Player $victim, ?Player $attacker) : void {
		if ($this->canFight() && $attacker !== null && $this->isAlive($attacker) && $this->isAlive($victim)
			&& $this->teamOf($attacker) !== $this->teamOf($victim)) {
			$team = $this->teamOf($attacker);
			if (++$this->hits[$team] >= $this->hitsToWin()) {
				$event->cancel();
				$this->finish($team);
				return;
			}
		}
		parent::onDamage($event, $victim, $attacker);
	}

	protected function extraLines(Player $viewer) : array {
		$mine = $this->hits[$this->teamOf($viewer)];
		$theirs = $this->hits[1 - $this->teamOf($viewer)];
		$diff = $mine - $theirs;
		return [
			"§r   ",
			"§f Hits " . ($diff > 0 ? "§a+$diff" : ($diff < 0 ? "§c$diff" : "§7+0")),
			"§7  You " . Ui::ACCENT . $mine . "§7 / " . $this->hitsToWin(),
			"§7  Them " . Ui::ACCENT . $theirs,
		];
	}
}

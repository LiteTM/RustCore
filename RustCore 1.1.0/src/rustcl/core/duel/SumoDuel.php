<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\Kit;
use rustcl\core\Settings;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\player\Player;

final class SumoDuel extends Duel {
	public function getMode() : string {
		return "sumo";
	}

	protected function giveKit(Player $player) : void {
		Kit::sendSumoKit($player);
	}

	public function onMove(Player $player) : void {
		if ($this->canFight() && $this->isAlive($player) && $player->getPosition()->getY() < Settings::arenaVoidY("sumo", 60)) {
			$last = $player->getLastDamageCause();
			$this->eliminate($player, $last instanceof EntityDamageByEntityEvent && $last->getDamager() instanceof Player ? $last->getDamager() : null);
		}
	}
}

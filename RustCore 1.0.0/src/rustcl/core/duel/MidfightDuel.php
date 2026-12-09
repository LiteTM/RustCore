<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\Kit;
use pocketmine\player\Player;

final class MidfightDuel extends Duel {
	public function getMode() : string {
		return "midfight";
	}

	protected function giveKit(Player $player) : void {
		Kit::sendMidfightKit($player);
	}
}

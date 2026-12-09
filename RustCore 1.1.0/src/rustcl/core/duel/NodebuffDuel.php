<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\Kit;
use pocketmine\player\Player;

final class NodebuffDuel extends Duel {
	public function getMode() : string {
		return "nodebuff";
	}

	protected function giveKit(Player $player) : void {
		Kit::sendNodebuffKit($player);
	}
}

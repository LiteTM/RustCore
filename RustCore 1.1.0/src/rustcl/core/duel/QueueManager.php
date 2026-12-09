<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\Kit;
use rustcl\core\RustCore;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\player\Player;

final class QueueManager {
	private array $queued = [];

	public function __construct(private RustCore $plugin) {}

	public function join(Player $player, string $mode) : void {
		if ($this->plugin->getDuelManager()->isBusy($player)) {
			Ui::error($player, "You are already in a match, queue or fight.");
			return;
		}
		if ($this->plugin->getParties()->get($player) !== null) {
			Ui::error($player, "Leave your party to queue alone, or start a party fight from the party menu.");
			return;
		}
		if (!in_array($mode, Settings::MODES, true)) {
			Ui::error($player, "That mode does not exist.");
			return;
		}
		$this->queued[$player->getName()] = $mode;
		Kit::sendQueueKit($player);
		Ui::ok($player, "Queued for " . Ui::hl(ucfirst($mode)) . ". Looking for an opponent...");
		$this->match($player, $mode);
	}

	private function match(Player $player, string $mode) : void {
		foreach ($this->queued as $name => $queuedMode) {
			if ($queuedMode !== $mode || $name === $player->getName()) {
				continue;
			}
			$other = $this->plugin->getServer()->getPlayerExact($name);
			if ($other === null) {
				unset($this->queued[$name]);
				continue;
			}
			unset($this->queued[$name], $this->queued[$player->getName()]);
			$this->plugin->getDuelManager()->start([$other], [$player], $mode);
			return;
		}
	}

	public function leave(Player $player) : void {
		if ($this->remove($player)) {
			Ui::info($player, "You left the queue.");
			Kit::sendLobbyKit($player);
		}
	}

	public function remove(Player $player) : bool {
		if (!$this->isInQueue($player)) {
			return false;
		}
		unset($this->queued[$player->getName()]);
		return true;
	}

	public function isInQueue(Player $player) : bool {
		return isset($this->queued[$player->getName()]);
	}

	public function getMode(Player $player) : ?string {
		return $this->queued[$player->getName()] ?? null;
	}

	public function getTotal() : int {
		return count($this->queued);
	}

	public function getCount(string $mode) : int {
		return count(array_keys($this->queued, $mode, true));
	}
}

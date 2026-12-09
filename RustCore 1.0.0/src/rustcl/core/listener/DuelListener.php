<?php

declare(strict_types=1);

namespace rustcl\core\listener;

use rustcl\core\RustCore;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;

final class DuelListener implements Listener {
	public function __construct(private RustCore $plugin) {}

	public function onDamage(EntityDamageEvent $event) : void {
		$victim = $event->getEntity();
		if (!$victim instanceof Player) {
			return;
		}
		$duel = $this->plugin->getDuelManager()->getDuel($victim);
		if ($duel === null) {
			return;
		}
		$damager = $event instanceof EntityDamageByEntityEvent ? $event->getDamager() : null;
		$duel->onDamage($event, $victim, $damager instanceof Player ? $damager : null);
	}

	public function onMove(PlayerMoveEvent $event) : void {
		$player = $event->getPlayer();
		$this->plugin->getDuelManager()->getDuel($player)?->onMove($player);
	}

	public function onBlockPlace(BlockPlaceEvent $event) : void {
		$player = $event->getPlayer();
		$this->plugin->getDuelManager()->getDuel($player)?->onBlockPlace($event, $player);
	}

	public function onBlockBreak(BlockBreakEvent $event) : void {
		$player = $event->getPlayer();
		$this->plugin->getDuelManager()->getDuel($player)?->onBlockBreak($event, $player, $event->getBlock());
	}

	public function onQuit(PlayerQuitEvent $event) : void {
		$player = $event->getPlayer();
		$this->plugin->getDuelManager()->forget($player);
		$this->plugin->getQueueManager()->remove($player);
	}
}

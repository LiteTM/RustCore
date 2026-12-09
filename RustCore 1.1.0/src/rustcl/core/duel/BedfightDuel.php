<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\AntiCrash;
use rustcl\core\Kit;
use rustcl\core\RustCore;
use rustcl\core\SafeTeleport;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\color\Color;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkBroadcastUtils;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;

final class BedfightDuel extends Duel {
	private const BREAKABLE = [BlockTypeIds::BED, BlockTypeIds::END_STONE, BlockTypeIds::OAK_PLANKS, BlockTypeIds::WOOL];

	private array $bedAlive = [true, true];

	private array $respawning = [];

	public function getMode() : string {
		return "bedfight";
	}

	private static function teamName(int $team) : string {
		return $team === 0 ? "§cRed" : "§9Blue";
	}

	private function bedOf(int $team) : ?Vector3 {
		return $team === 0 ? $this->arena["bed1"] : $this->arena["bed2"];
	}

	protected function giveKit(Player $player) : void {
		Kit::sendBedfightKit($player, $this->teamOf($player) === 0 ? new Color(255, 0, 0) : new Color(0, 0, 255));
	}

	public function onDamage(EntityDamageEvent $event, Player $victim, ?Player $attacker) : void {
		if (isset($this->respawning[$victim->getName()])) {
			$event->cancel();
			return;
		}
		if (!$this->canFight() || !$this->isAlive($victim)
			|| ($attacker !== null && (!$this->isAlive($attacker) || $this->teamOf($attacker) === $this->teamOf($victim)))) {
			$event->cancel();
			return;
		}
		if ($victim->getHealth() <= $event->getFinalDamage() + 1) {
			$event->cancel();
			$this->die($victim, $attacker);
		}
	}

	public function onMove(Player $player) : void {
		if ($this->canFight() && $this->isAlive($player) && !isset($this->respawning[$player->getName()])
			&& $player->getPosition()->getY() < Settings::arenaVoidY("bedfight", 50)) {
			$last = $player->getLastDamageCause();
			$this->die($player, $last instanceof EntityDamageByEntityEvent && $last->getDamager() instanceof Player ? $last->getDamager() : null);
		}
	}

	private function die(Player $player, ?Player $killer) : void {
		if (!$this->bedAlive[$this->teamOf($player)]) {
			$this->eliminate($player, $killer);
			return;
		}
		$name = $player->getName();
		$this->respawning[$name] = true;
		$player->setGamemode(GameMode::SPECTATOR);
		SafeTeleport::to($player, $this->getSpawn($player));
		$player->sendTitle("§c§lYOU DIED", "§7Respawning in 3 seconds", 0, 60, 10);
		foreach ($this->getPlayers() as $p) {
			$p->sendMessage("§8» " . ($killer !== null ? "§6" . $killer->getName() . " §7killed §f" . $name : "§f" . $name . " §7died"));
		}
		RustCore::getInstance()->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $name) : void {
			AntiCrash::run("bedfight-respawn", function() use ($player, $name) : void {
				unset($this->respawning[$name]);
				if ($this->ending || !$this->isAlive($player)) {
					return;
				}
				SafeTeleport::to($player, $this->getSpawn($player));
				$player->setGamemode(GameMode::SURVIVAL);
				$player->getHungerManager()->setFood(20);
				$this->giveKit($player);
				$player->sendTitle("§6§lRESPAWNED", "§7Your bed is still standing", 0, 30, 10);
			});
		}), 60);
	}

	public function onBlockPlace(BlockPlaceEvent $event, Player $player) : void {
		if (!$this->canFight()) {
			$event->cancel();
			$player->sendTip("§cBuilding unlocks when the match starts");
		}
	}

	public function onBlockBreak(BlockBreakEvent $event, Player $player, Block $block) : void {
		if (!$this->canFight()) {
			$event->cancel();
			$player->sendTip("§cBreaking unlocks when the match starts");
			return;
		}
		if (!in_array($block->getTypeId(), self::BREAKABLE, true)) {
			$event->cancel();
			return;
		}
		if ($block->getTypeId() !== BlockTypeIds::BED) {
			return;
		}
		$pos = $block->getPosition();
		$team = $this->teamOf($player);
		$own = $this->bedOf($team);
		if ($own !== null && self::nearBed($pos, $own)) {
			$event->cancel();
			Ui::error($player, "You can't break your own bed.");
			return;
		}
		$enemy = 1 - $team;
		$theirs = $this->bedOf($enemy);
		if ($theirs === null || !self::nearBed($pos, $theirs) || !$this->bedAlive[$enemy]) {
			return;
		}
		$event->setDrops([]);
		$this->bedAlive[$enemy] = false;
		$this->playBedBreakSound();
		foreach ($this->getPlayers() as $p) {
			if ($this->teamOf($p) === $enemy) {
				$p->sendTitle("§c§lBED DESTROYED", "§7You will no longer respawn", 5, 40, 10);
			}
			$p->sendMessage("§8» " . self::teamName($enemy) . " bed §7was destroyed by §6" . $player->getName());
		}
	}

	private static function nearBed(Vector3 $a, Vector3 $bed) : bool {
		return abs(floor($a->x) - floor($bed->x)) <= 1 && floor($a->y) === floor($bed->y) && abs(floor($a->z) - floor($bed->z)) <= 1;
	}

	private function playBedBreakSound() : void {
		$packets = [];
		foreach ($this->getPlayers() as $p) {
			$pos = $p->getPosition();
			$packets[] = PlaySoundPacket::create("mob.wither.death", $pos->x, $pos->y, $pos->z, 1.0, 1.0, 0, false, null, null);
		}
		NetworkBroadcastUtils::broadcastPackets($this->getWorld()->getPlayers(), $packets);
	}

	protected function extraLines(Player $viewer) : array {
		$bed = fn(int $team) => $this->bedAlive[$team] ? "§aStanding" : "§cBroken";
		$team = $this->teamOf($viewer);
		return [
			"§r   ",
			"§f Your bed " . $bed($team),
			"§f Their bed " . $bed(1 - $team),
		];
	}
}

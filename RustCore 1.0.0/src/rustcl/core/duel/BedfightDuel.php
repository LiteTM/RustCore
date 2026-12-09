<?php

declare(strict_types=1);

namespace rustcl\core\duel;

use rustcl\core\AntiCrash;
use rustcl\core\Kit;
use rustcl\core\RustCore;
use rustcl\core\SafeTeleport;
use rustcl\core\Settings;
use pocketmine\block\Block;
use pocketmine\block\BlockTypeIds;
use pocketmine\color\Color;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkBroadcastUtils;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\TextFormat;

final class BedfightDuel extends Duel {
	private const BREAKABLE = [BlockTypeIds::BED, BlockTypeIds::END_STONE, BlockTypeIds::OAK_PLANKS, BlockTypeIds::WOOL];

	private array $bedAlive = [];

	private array $respawning = [];

	public function getMode() : string {
		return "bedfight";
	}

	private function team(Player $player) : string {
		return $player === $this->player1 ? "red" : "blue";
	}

	private function bedOf(Player $player) : ?Vector3 {
		return $player === $this->player1 ? $this->arena["bed1"] : $this->arena["bed2"];
	}

	protected function giveKit(Player $player) : void {
		$this->bedAlive[$player->getName()] ??= true;
		Kit::sendBedfightKit($player, $this->team($player) === "red" ? new Color(255, 0, 0) : new Color(0, 0, 255));
	}

	public function onDamage(EntityDamageEvent $event, Player $victim, ?Player $attacker) : void {
		if (!$this->canFight() || isset($this->respawning[$victim->getName()])) {
			$event->cancel();
			return;
		}
		if ($victim->getHealth() <= $event->getFinalDamage() + 1) {
			$event->cancel();
			$this->die($victim);
		}
	}

	public function onMove(Player $player) : void {
		if ($this->canFight() && !isset($this->respawning[$player->getName()])
			&& $player->getPosition()->getY() < Settings::arenaVoidY("bedfight", 50)) {
			$this->die($player);
		}
	}

	private function die(Player $player) : void {
		if (!($this->bedAlive[$player->getName()] ?? false)) {
			$player->sendMessage(TextFormat::RED . "You were eliminated and your bed was destroyed!");
			$this->getOpponent($player)->sendMessage(TextFormat::GREEN . "You won by eliminating your opponent!");
			$this->lose($player, "Victory!", "Defeat!", 40);
			return;
		}
		$name = $player->getName();
		$this->respawning[$name] = true;
		$player->setGamemode(GameMode::SPECTATOR);
		SafeTeleport::to($player, $this->getSpawn($player));
		$player->sendTitle(TextFormat::RED . "Respawning...", TextFormat::YELLOW . "Please wait 3 seconds", 0, 60, 20);
		RustCore::getInstance()->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($player, $name) : void {
			AntiCrash::run("bedfight-respawn", function() use ($player, $name) : void {
				unset($this->respawning[$name]);
				if ($this->ending || !$player->isConnected()) {
					return;
				}
				SafeTeleport::to($player, $this->getSpawn($player));
				$player->setGamemode(GameMode::SURVIVAL);
				$player->getHungerManager()->setFood(20);
				$this->giveKit($player);
				$player->sendMessage(TextFormat::GREEN . "You were respawned. Your bed is still intact!");
			});
		}), 60);
	}

	public function onBlockPlace(BlockPlaceEvent $event, Player $player) : void {
		if (!$this->canFight()) {
			$event->cancel();
			$player->sendTip(TextFormat::RED . "Building will be enabled after countdown!");
		}
	}

	public function onBlockBreak(BlockBreakEvent $event, Player $player, Block $block) : void {
		if (!$this->canFight()) {
			$event->cancel();
			$player->sendTip(TextFormat::RED . "Breaking will be enabled after countdown!");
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
		$own = $this->bedOf($player);
		if ($own !== null && self::nearBed($pos, $own)) {
			$event->cancel();
			$player->sendMessage(TextFormat::RED . "You cannot break your own bed!");
			return;
		}
		$target = $this->getOpponent($player);
		$theirs = $this->bedOf($target);
		if ($theirs === null || !self::nearBed($pos, $theirs)) {
			return;
		}
		$event->setDrops([]);
		$this->bedAlive[$target->getName()] = false;
		$this->playBedBreakSound();
		$targetTeam = strtoupper($this->team($target));
		$breakerTeam = strtoupper($this->team($player));
		$target->sendTitle(TextFormat::RED . "BED DESTROYED!", TextFormat::YELLOW . "You will no longer respawn!");
		$player->sendTitle(TextFormat::GREEN . "BED DESTROYED!", TextFormat::YELLOW . $targetTeam . " bed was destroyed!");
		$target->sendMessage(TextFormat::RED . "Your bed was destroyed by " . $player->getName() . " (" . $breakerTeam . " TEAM)!");
		$player->sendMessage(TextFormat::GREEN . "You destroyed " . $target->getName() . "'s bed (" . $targetTeam . " TEAM)!");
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

	public function getScoreLines(Player $viewer) : array {
		$opponent = $this->getOpponent($viewer);
		$bed = fn(Player $p) => ($this->bedAlive[$p->getName()] ?? true) ? TextFormat::GREEN . "Alive" : TextFormat::RED . "Broken";
		return [
			"§f§8",
			"§r" . TextFormat::WHITE . "Your Bed: " . $bed($viewer),
			TextFormat::WHITE . "Their Bed: " . $bed($opponent),
			"§r ",
			TextFormat::WHITE . "Your Ping: " . TextFormat::GREEN . $viewer->getNetworkSession()->getPing(),
			TextFormat::WHITE . "Their Ping: " . TextFormat::GREEN . ($opponent->isConnected() ? $opponent->getNetworkSession()->getPing() : "N/A"),
			"§r ",
			"§7 " . Settings::str("server-ip", "play.yourserver.net"),
		];
	}
}

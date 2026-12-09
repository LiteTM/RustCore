<?php

declare(strict_types=1);

namespace rustcl\core\listener;

use rustcl\core\AntiCrash;
use rustcl\core\Cloud;
use rustcl\core\Forms;
use rustcl\core\Kit;
use rustcl\core\KitEditor;
use rustcl\core\party\PartyForm;
use rustcl\core\RustCore;
use rustcl\core\PlayerData;
use rustcl\core\SafeTeleport;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\block\Air;
use pocketmine\block\VanillaBlocks;
use pocketmine\color\Color;
use pocketmine\entity\effect\InstantEffect;
use pocketmine\entity\Entity;
use pocketmine\entity\Living;
use pocketmine\entity\projectile\EnderPearl as EnderPearlEntity;
use pocketmine\entity\projectile\SplashPotion;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\entity\EntityDamageEvent;
use pocketmine\event\entity\EntityRegainHealthEvent;
use pocketmine\event\entity\ProjectileHitEntityEvent;
use pocketmine\event\entity\ProjectileHitEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerExhaustEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerJoinEvent;
use pocketmine\event\player\PlayerLoginEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\event\player\PlayerToggleSneakEvent;
use pocketmine\event\server\DataPacketReceiveEvent;
use pocketmine\item\EnderPearl;
use pocketmine\item\ItemTypeIds;
use pocketmine\math\Vector3;
use pocketmine\network\mcpe\NetworkBroadcastUtils;
use pocketmine\network\mcpe\protocol\AddActorPacket;
use pocketmine\network\mcpe\protocol\InventoryTransactionPacket;
use pocketmine\network\mcpe\protocol\LevelSoundEventPacket;
use pocketmine\network\mcpe\protocol\PlaySoundPacket;
use pocketmine\network\mcpe\protocol\types\entity\PropertySyncData;
use pocketmine\network\mcpe\protocol\types\inventory\UseItemOnEntityTransactionData;
use pocketmine\network\mcpe\protocol\types\LevelSoundEvent;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\scheduler\ClosureTask;
use pocketmine\utils\TextFormat;
use pocketmine\world\particle\BlockBreakParticle;
use pocketmine\world\particle\PotionSplashParticle;
use pocketmine\world\sound\PotionSplashSound;
use pocketmine\world\World;

final class PlayerListener implements Listener {
	private array $buildBlocks = [];

	public function __construct(private RustCore $plugin) {}

	private function isLobby(World $world) : bool {
		return $world === $this->plugin->getServer()->getWorldManager()->getDefaultWorld();
	}

	private static function canBuild(Player $player) : bool {
		return $player->hasPermission("rustcore.staff") && $player->getGamemode() === GameMode::CREATIVE;
	}

	public function onLogin(PlayerLoginEvent $event) : void {
		$this->plugin->getStats()->load($event->getPlayer());
	}

	public function onJoin(PlayerJoinEvent $event) : void {
		$player = $event->getPlayer();
		$event->setJoinMessage("§8[§6+§8] §7" . $player->getName());
		Kit::toLobby($player);
		$player->sendMessage(implode("\n", array_filter([
			"§r",
			"§6§l" . strtoupper(Settings::str("server-name", "RustCore")) . " §r§8» §7Welcome, §f" . $player->getName() . "§7!",
			Cloud::connected() ? "§7 Server §6" . Cloud::serverName() : null,
			"§7 Discord §6" . Settings::str("discord", "discord.gg/yourinvite"),
			"§7 Practice core for RustCL, based on LiteCore by §6LiteTM",
			"§r",
		], fn(?string $line) => $line !== null)));
		$player->sendTitle("§6§l" . strtoupper(Settings::str("server-name", "RustCore")), "§7Welcome back, §f" . $player->getName(), 10, 50, 15);
	}

	public function onQuit(PlayerQuitEvent $event) : void {
		$player = $event->getPlayer();
		$event->setQuitMessage("§8[§c-§8] §7" . $player->getName());
		KitEditor::stop($player);
		$this->plugin->getParties()->onQuit($player);
		if (PlayerData::inCombat($player)) {
			$opponent = $this->plugin->getServer()->getPlayerExact(PlayerData::getCombatOpponent($player));
			if ($opponent !== null) {
				Ui::info($opponent, "§f" . $player->getName() . " §7logged out in combat. The kill counts for you.");
				$this->plugin->getStats()->addKill($opponent);
			}
			$this->plugin->getStats()->addDeath($player);
			PlayerData::endCombat($player, false);
		}
		PlayerData::clear($player);
		$this->plugin->getCosmetics()->forget($player);
		$this->plugin->getStats()->unload($player);
	}

	public function onItemUse(PlayerItemUseEvent $event) : void {
		$player = $event->getPlayer();
		$item = $event->getItem();
		if (KitEditor::isEditing($player)) {
			$event->cancel();
			$player->sendTip("§7Sneak to save your layout");
			return;
		}
		$duel = $this->plugin->getDuelManager()->getDuel($player);
		if ($duel !== null && !$duel->canFight()) {
			$event->cancel();
			return;
		}
		if ($item instanceof EnderPearl) {
			$left = PlayerData::getPearlCooldown($player);
			if ($left > 0) {
				$event->cancel();
				$player->sendTip("§cPearl cooldown: §6" . $left . "s");
			} else {
				PlayerData::startPearlCooldown($player);
			}
			return;
		}
		if ($duel !== null || !$this->isLobby($player->getWorld())) {
			return;
		}
		match ($item->getTypeId()) {
			ItemTypeIds::DIAMOND_SWORD => Forms::sendFfa($player),
			ItemTypeIds::IRON_SWORD => Forms::sendDuels($player),
			ItemTypeIds::NAME_TAG => PartyForm::open($player),
			ItemTypeIds::WRITABLE_BOOK => KitEditor::sendMenu($player),
			ItemTypeIds::CLOCK => $this->plugin->getDuelManager()->requestRematch($player),
			ItemTypeIds::BOOK => $this->plugin->getCosmetics()->sendMenu($player),
			ItemTypeIds::DYE => $this->plugin->getQueueManager()->leave($player),
			ItemTypeIds::NETHER_STAR => Cloud::sendToHub($player),
			default => null,
		};
	}

	public function onSneak(PlayerToggleSneakEvent $event) : void {
		if ($event->isSneaking() && KitEditor::isEditing($event->getPlayer())) {
			KitEditor::sendSaveMenu($event->getPlayer());
		}
	}

	public function onLaunch(ProjectileLaunchEvent $event) : void {
		$entity = $event->getEntity();
		if ($entity instanceof EnderPearlEntity) {
			$entity->setMotion($entity->getMotion()->multiply(1.5));
		}
	}

	public function onBreak(BlockBreakEvent $event) : void {
		$player = $event->getPlayer();
		$world = $player->getWorld();
		$arena = Settings::ffaArenaOf($world->getFolderName());
		if (!$this->isLobby($world) && $arena === null) {
			return;
		}
		$key = self::blockKey($world, $event->getBlock()->getPosition());
		if ($arena === RustCore::BUILD_FFA && isset($this->buildBlocks[$key])) {
			unset($this->buildBlocks[$key]);
			$event->setDrops([]);
			return;
		}
		if (!self::canBuild($player)) {
			$event->cancel();
		}
	}

	public function onPlace(BlockPlaceEvent $event) : void {
		$player = $event->getPlayer();
		$world = $player->getWorld();
		if ($this->isLobby($world)) {
			if (!self::canBuild($player)) {
				$event->cancel();
			}
			return;
		}
		if (Settings::ffaArenaOf($world->getFolderName()) !== RustCore::BUILD_FFA) {
			return;
		}
		$delay = max(1, Settings::int("build-block-seconds", 10)) * 20;
		foreach ($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]) {
			$pos = new Vector3($x, $y, $z);
			$key = self::blockKey($world, $pos);
			$this->buildBlocks[$key] = true;
			$this->plugin->getScheduler()->scheduleDelayedTask(new ClosureTask(function() use ($world, $pos, $key) : void {
				AntiCrash::run("buildffa-reset", function() use ($world, $pos, $key) : void {
					if (!isset($this->buildBlocks[$key])) {
						return;
					}
					unset($this->buildBlocks[$key]);
					if ($world->isLoaded()) {
						$world->setBlock($pos, VanillaBlocks::AIR());
						$world->addParticle($pos, new BlockBreakParticle(VanillaBlocks::SANDSTONE()));
					}
				});
			}), $delay);
		}
	}

	private static function blockKey(World $world, Vector3 $pos) : string {
		return $world->getFolderName() . ":" . $pos->getFloorX() . ":" . $pos->getFloorY() . ":" . $pos->getFloorZ();
	}

	public function onInteract(PlayerInteractEvent $event) : void {
		if ($event->getAction() === PlayerInteractEvent::RIGHT_CLICK_BLOCK && $this->isLobby($event->getPlayer()->getWorld()) && !self::canBuild($event->getPlayer())) {
			$event->cancel();
		}
	}

	public function onDrop(PlayerDropItemEvent $event) : void {
		$event->cancel();
	}

	public function onRegen(EntityRegainHealthEvent $event) : void {
		if ($event->getEntity() instanceof Player && $event->getRegainReason() === EntityRegainHealthEvent::CAUSE_SATURATION) {
			$event->cancel();
		}
	}

	public function onExhaust(PlayerExhaustEvent $event) : void {
		$event->cancel();
	}

	public function onDamage(EntityDamageEvent $event) : void {
		$cause = $event->getCause();
		if ($cause === EntityDamageEvent::CAUSE_FALL || $cause === EntityDamageEvent::CAUSE_DROWNING) {
			$event->cancel();
			return;
		}
		$player = $event->getEntity();
		if (!$player instanceof Player) {
			return;
		}
		if (SafeTeleport::isMoving($player)) {
			$event->cancel();
			return;
		}

		if (($event instanceof EntityDamageByEntityEvent && $event->getDamager() instanceof Player)
			|| $this->plugin->getDuelManager()->isInDuel($player)
			|| $player->getHealth() > $event->getFinalDamage()) {
			return;
		}

		$event->cancel();
		$last = $player->getLastDamageCause();
		$killer = $last instanceof EntityDamageByEntityEvent ? $last->getDamager() : null;
		if ($killer instanceof Player && $killer !== $player && $killer->isConnected()
			&& Settings::ffaArenaOf($player->getWorld()->getFolderName()) !== null) {
			$this->ffaKill($player, $killer);
		}
		PlayerData::endCombat($player, false);
		Kit::toLobby($player);
	}

	public function onMove(PlayerMoveEvent $event) : void {
		$player = $event->getPlayer();
		if (SafeTeleport::isMoving($player)) {
			return;
		}
		if ($event->getFrom()->distanceSquared($event->getTo()) > 0.0001) {
			$this->plugin->getCosmetics()->playTrail($player);
		}
		$world = $player->getWorld();
		$y = $event->getTo()->getY();
		if ($this->isLobby($world)) {
			if ($y < -5) {
				Kit::toLobby($player);
			}
			return;
		}
		$arena = Settings::ffaArenaOf($world->getFolderName());
		if ($arena === null || $y >= -8) {
			return;
		}
		$last = $player->getLastDamageCause();
		$killer = $last instanceof EntityDamageByEntityEvent ? $last->getDamager() : null;
		if ($killer instanceof Player && $killer->isConnected() && $killer !== $player) {
			$this->ffaKill($player, $killer);
		} else {
			PlayerData::endStreak($player);
		}
		PlayerData::endCombat($player, false);
		$player->setLastDamageCause(new EntityDamageEvent($player, EntityDamageEvent::CAUSE_CUSTOM, 0));
		$respawned = SafeTeleport::to($player, SafeTeleport::spawnOf($world), function() use ($player, $arena) : void {
			PlayerData::setArena($player, $arena);
			Kit::sendFfaKit($player, $arena);
		});
		if (!$respawned) {
			Kit::toLobby($player);
		}
	}

	public function onHit(EntityDamageByEntityEvent $event) : void {
		$damager = $event->getDamager();
		$entity = $event->getEntity();
		if (!$damager instanceof Player || !$entity instanceof Player) {
			return;
		}
		if ($this->isLobby($damager->getWorld()) || $this->isLobby($entity->getWorld())) {
			$event->cancel();
			return;
		}
		if (Settings::ffaArenaOf($entity->getWorld()->getFolderName()) === null) {
			if (!$this->plugin->getDuelManager()->isInDuel($entity) && $entity->getHealth() <= $event->getFinalDamage()) {
				$event->cancel();
				Kit::toLobby($entity);
			}
			return;
		}
		$victimEnemy = PlayerData::getCombatOpponent($entity);
		$damagerEnemy = PlayerData::getCombatOpponent($damager);
		if ($victimEnemy === "" && $damagerEnemy === "") {
			PlayerData::startCombat($entity, $damager);
		} elseif ($victimEnemy !== $damager->getName()) {
			$event->cancel();
			$damager->sendTip($victimEnemy !== "" || $damagerEnemy === "" ? "§cNo interrupting" : "§cYour opponent is §6" . $damagerEnemy);
			return;
		} else {
			PlayerData::refreshCombat($entity, $damager);
		}

		if ($entity->getHealth() <= $event->getFinalDamage() + 1) {
			$event->cancel();
			$this->ffaKill($entity, $damager);
			PlayerData::endCombat($entity, false);
			Kit::toLobby($entity);
		}
	}

	private function ffaKill(Player $victim, Player $killer) : void {
		$this->spawnLightning($victim);
		$stats = $this->plugin->getStats();
		$coins = Settings::int("ffa-kill-coins", 10);
		$ended = PlayerData::endStreak($victim);
		$streak = PlayerData::addStreak($killer);
		$every = Settings::int("killstreak-every", 5);
		$msg = "§8» §6" . $killer->getName() . " §7killed §f" . $victim->getName();
		$victim->sendMessage($msg);
		$killer->sendMessage($msg . " §8(§6+" . $coins . " coins§8)");
		$killer->sendTip("§6+" . $coins . " coins §8| §7Streak §6" . $streak);
		$stats->addKill($killer);
		$stats->addDeath($victim);
		if ($stats->recordStreak($killer, $streak) && $streak >= max(2, $every)) {
			Ui::info($killer, "New best kill streak: " . Ui::hl($streak) . "!");
		}
		$server = $this->plugin->getServer();
		if ($every > 0 && $streak % $every === 0) {
			$bonus = Settings::int("killstreak-coins", 10) * intdiv($streak, $every);
			$coins += $bonus;
			$server->broadcastMessage("§6§lSTREAK §r§8» §6" . $killer->getName() . " §7is on a §6" . $streak . " kill streak§7! §8(+" . $bonus . " coins)");
			$killer->sendTitle("§6§l" . $streak . " KILL STREAK", "§7+" . $bonus . " bonus coins", 5, 30, 10);
			Ui::fanfare($killer);
		}
		if ($every > 0 && $ended >= $every) {
			$bonus = Settings::int("streak-end-coins", 15);
			$coins += $bonus;
			$server->broadcastMessage("§6§lSTREAK §r§8» §6" . $killer->getName() . " §7ended §f" . $victim->getName() . "§7's §6" . $ended . " kill streak§7! §8(+" . $bonus . " coins)");
		}
		$stats->addCoins($killer, $coins);
		$killer->setLastDamageCause(new EntityDamageEvent($killer, EntityDamageEvent::CAUSE_CUSTOM, 0));
		$arena = Settings::ffaArenaOf($killer->getWorld()->getFolderName());
		if ($arena !== null) {
			Kit::sendFfaKit($killer, $arena);
		}
		$killer->setHealth($killer->getMaxHealth());
	}

	private function spawnLightning(Player $player) : void {
		$pos = $player->getPosition();
		$world = $player->getWorld();
		$id = Entity::nextRuntimeId();
		$bolt = AddActorPacket::create($id, $id, "minecraft:lightning_bolt", $pos->asVector3(), null, 0.0, $player->getLocation()->getYaw(), 0.0, 0.0, [], [], new PropertySyncData([], []), [], null);
		$thunder = PlaySoundPacket::create("ambient.weather.thunder", $pos->x, $pos->y, $pos->z, 1.0, 1.0, 0, false, null, null);
		$world->addParticle($pos, new BlockBreakParticle($world->getBlock($pos->floor()->down())));
		NetworkBroadcastUtils::broadcastPackets($world->getPlayers(), [$bolt, $thunder]);
	}

	public function onPacket(DataPacketReceiveEvent $event) : void {
		$player = $event->getOrigin()->getPlayer();
		if ($player === null) {
			return;
		}
		$pk = $event->getPacket();
		$attack = $pk instanceof InventoryTransactionPacket && $pk->trData instanceof UseItemOnEntityTransactionData
			&& $pk->trData->getActionType() === UseItemOnEntityTransactionData::ACTION_ATTACK;
		if ($attack && $player->isSpectator()) {
			$event->cancel();
			return;
		}
		if ($attack || ($pk instanceof LevelSoundEventPacket && $pk->sound === LevelSoundEvent::ATTACK_NODAMAGE)) {
			PlayerData::addClick($player);
			$player->sendTip("§6" . PlayerData::getCps($player) . " §7CPS");
		}
	}

	public function onSplash(ProjectileHitEvent $event) : void {
		$potion = $event->getEntity();
		if (!$potion instanceof SplashPotion || $potion->willLinger()) {
			return;
		}
		$effects = $potion->getPotionEffects();
		if (count($effects) === 0 || $effects[0]->getType()->isBad()) {
			return;
		}
		$owner = $potion->getOwningEntity();
		if (!$owner instanceof Player || !$owner->isAlive() || $owner->getWorld() !== $potion->getWorld()
			|| $potion->getPosition()->distance($owner->getPosition()) > 6) {
			return;
		}
		$world = $potion->getWorld();
		$op = $owner->getPosition();
		if ($world->getBlockAt((int) round($op->x), (int) round($op->y) - 1, (int) round($op->z)) instanceof Air) {
			$potion->teleport($owner->getLocation());
		}
		$colors = [];
		foreach ($effects as $effect) {
			for ($j = 0; $j < $effect->getEffectLevel(); ++$j) {
				$colors[] = $effect->getColor();
			}
		}
		$at = $potion->getLocation();
		$world->addParticle($at, new PotionSplashParticle(count($colors) > 0 ? Color::mix(...$colors) : PotionSplashParticle::DEFAULT_COLOR()));
		$world->addSound($at, new PotionSplashSound());
		foreach ($world->getNearbyEntities($potion->getBoundingBox()->expandedCopy(4.125, 2.125, 4.125), $potion) as $entity) {
			if (!$entity instanceof Living || !$entity->isAlive()) {
				continue;
			}
			$distanceSquared = $entity->getEyePos()->distanceSquared($at);
			if ($distanceSquared > 16) {
				continue;
			}
			$multiplier = $event instanceof ProjectileHitEntityEvent && $entity === $event->getEntityHit() ? 1.0 : 1.45 - (sqrt($distanceSquared) / 4);
			foreach ($potion->getPotionEffects() as $effect) {
				if ($effect->getType() instanceof InstantEffect) {
					$effect->getType()->applyEffect($entity, $effect, $multiplier, $potion, $owner);
					continue;
				}
				$duration = (int) round($effect->getDuration() * 0.75 * $multiplier);
				if ($duration >= 20) {
					$entity->getEffects()->add($effect->setDuration($duration));
				}
			}
		}

		$potion->teleport(new Vector3($at->x, World::Y_MIN - 64, $at->z));
		$potion->flagForDespawn();
	}
}

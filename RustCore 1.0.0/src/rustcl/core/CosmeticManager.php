<?php

declare(strict_types=1);

namespace rustcl\core;

use dktapps\pmforms\MenuForm;
use dktapps\pmforms\MenuOption;
use pocketmine\color\Color;
use pocketmine\player\GameMode;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;
use pocketmine\world\particle\AngryVillagerParticle;
use pocketmine\world\particle\CriticalParticle;
use pocketmine\world\particle\DustParticle;
use pocketmine\world\particle\EnchantmentTableParticle;
use pocketmine\world\particle\FlameParticle;
use pocketmine\world\particle\HappyVillagerParticle;
use pocketmine\world\particle\HeartParticle;
use pocketmine\world\particle\LavaParticle;
use pocketmine\world\particle\Particle;
use pocketmine\world\particle\PortalParticle;
use pocketmine\world\particle\RedstoneParticle;
use pocketmine\world\particle\SmokeParticle;
use pocketmine\world\particle\SnowballPoofParticle;
use pocketmine\world\particle\WaterDripParticle;

final class CosmeticManager {
	private const TRAIL_INTERVAL = 0.1;

	private array $lastParticle = [];

	public function __construct(private RustCore $plugin) {}

	private static function makeParticle(string $trail) : ?Particle {
		return match ($trail) {
			"Flame" => new FlameParticle(),
			"Hearts" => new HeartParticle(),
			"Emerald" => new HappyVillagerParticle(),
			"Storm" => new AngryVillagerParticle(),
			"Lava" => new LavaParticle(),
			"Portal" => new PortalParticle(),
			"Crit" => new CriticalParticle(),
			"Smoke" => new SmokeParticle(),
			"Snow" => new SnowballPoofParticle(),
			"Magic" => new EnchantmentTableParticle(),
			"Redstone" => new RedstoneParticle(),
			"Rain" => new WaterDripParticle(),
			"RedDust" => new DustParticle(new Color(255, 40, 40)),
			"BlueDust" => new DustParticle(new Color(40, 120, 255)),
			default => null,
		};
	}

	public const TRAILS = ["Flame", "Hearts", "Emerald", "Storm", "Lava", "Portal", "Crit", "Smoke", "Snow", "Magic", "Redstone", "Rain", "RedDust", "BlueDust"];

	public function getPrice(string $trail) : int {
		return Settings::int("trail-price-" . $trail, Settings::int("trail-price-default", 50));
	}

	public function sendMenu(Player $player) : void {
		$player->sendForm(new MenuForm(
			RustCore::THEME . "Cosmetics",
			TF::WHITE . "Buy particle trails and show them off!",
			[new MenuOption(TF::WHITE . "Trail Shop"), new MenuOption(TF::WHITE . "Your Trails")],
			function(Player $player, int $selected) : void {
				AntiCrash::run("cosmetic-menu", fn() => $selected === 0 ? $this->sendShop($player) : $this->sendLocker($player));
			}
		));
	}

	public function sendShop(Player $player) : void {
		$stats = $this->plugin->getStats();
		$owned = $stats->getOwnedTrails($player);
		$options = [];
		foreach (self::TRAILS as $trail) {
			$status = in_array($trail, $owned, true) ? TF::GREEN . "Owned" : TF::YELLOW . $this->getPrice($trail) . " coins";
			$options[] = new MenuOption(TF::GOLD . $trail . "\n" . $status);
		}
		$player->sendForm(new MenuForm(
			TF::BOLD . RustCore::THEME . "Trail Shop",
			TF::WHITE . "Your coins: " . TF::YELLOW . $stats->getCoins($player),
			$options,
			function(Player $player, int $selected) : void {
				AntiCrash::run("trail-buy", fn() => isset(self::TRAILS[$selected]) ? $this->buy($player, self::TRAILS[$selected]) : null);
			}
		));
	}

	private function buy(Player $player, string $trail) : void {
		$stats = $this->plugin->getStats();
		if (in_array($trail, $stats->getOwnedTrails($player), true)) {
			$player->sendMessage(RustCore::prefix() . TF::RED . "You already own this trail!");
			return;
		}
		if (!$stats->takeCoins($player, $this->getPrice($trail))) {
			$player->sendMessage(RustCore::prefix() . TF::RED . "You don't have enough coins for this trail!");
			return;
		}
		$stats->addOwnedTrail($player, $trail);
		$stats->setEquippedTrail($player, $trail);
		$player->sendMessage(RustCore::prefix() . TF::GREEN . "You bought and equipped the " . $trail . " trail!");
	}

	public function sendLocker(Player $player) : void {
		$stats = $this->plugin->getStats();
		$owned = $stats->getOwnedTrails($player);
		$equipped = $stats->getEquippedTrail($player);
		$options = [new MenuOption(TF::RED . "No trail\n" . ($equipped === "" ? TF::GREEN . "Equipped" : TF::GRAY . "Click to remove"))];
		foreach ($owned as $trail) {
			$options[] = new MenuOption(TF::GOLD . $trail . "\n" . ($equipped === $trail ? TF::GREEN . "Equipped" : TF::GRAY . "Click to equip"));
		}
		$player->sendForm(new MenuForm(
			TF::BOLD . RustCore::THEME . "Your Trails",
			TF::WHITE . (count($owned) === 0 ? "You don't own any trails yet." : "Select a trail to equip:"),
			$options,
			function(Player $player, int $selected) use ($owned) : void {
				AntiCrash::run("trail-equip", function() use ($player, $selected, $owned) : void {
					$trail = $selected === 0 ? "" : ($owned[$selected - 1] ?? null);
					if ($trail === null) {
						return;
					}
					$this->plugin->getStats()->setEquippedTrail($player, $trail);
					$player->sendMessage(RustCore::prefix() . ($trail === "" ? TF::YELLOW . "Trail removed." : TF::GREEN . "Equipped the " . $trail . " trail!"));
				});
			}
		));
	}

	public function playTrail(Player $player) : void {
		$name = $player->getName();
		$now = microtime(true);
		if ($now - ($this->lastParticle[$name] ?? 0.0) < self::TRAIL_INTERVAL
			|| $player->getGamemode() === GameMode::SPECTATOR || $player->isInvisible()) {
			return;
		}
		$particle = self::makeParticle($this->plugin->getStats()->getEquippedTrail($player));
		if ($particle === null) {
			return;
		}
		$this->lastParticle[$name] = $now;
		$player->getWorld()->addParticle($player->getPosition()->add(0, 0.1, 0), $particle);
	}

	public function forget(Player $player) : void {
		unset($this->lastParticle[$player->getName()]);
	}
}

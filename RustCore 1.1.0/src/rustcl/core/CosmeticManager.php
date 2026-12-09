<?php

declare(strict_types=1);

namespace rustcl\core;

use dktapps\pmforms\FormIcon;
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
		$stats = $this->plugin->getStats();
		$player->sendForm(new MenuForm(
			Ui::title("Cosmetics"),
			"§7Coins §6" . $stats->getCoins($player) . "\n§7Trail §6" . ($stats->getEquippedTrail($player) === "" ? "None" : $stats->getEquippedTrail($player)),
			[
				new MenuOption(Ui::button("Trail Shop", "§6" . count(self::TRAILS) . " §8trails"), new FormIcon("textures/items/blaze_powder", FormIcon::IMAGE_TYPE_PATH)),
				new MenuOption(Ui::button("Your Trails", "§6" . count($stats->getOwnedTrails($player)) . " §8owned"), new FormIcon("textures/blocks/chest_front", FormIcon::IMAGE_TYPE_PATH)),
			],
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
			$status = in_array($trail, $owned, true) ? "§aOwned" : "§6" . $this->getPrice($trail) . " §8coins";
			$options[] = new MenuOption(Ui::button($trail, $status));
		}
		$player->sendForm(new MenuForm(
			Ui::title("Trail Shop"),
			"§7Your coins §6" . $stats->getCoins($player) . "\n§7Buying a trail equips it right away.",
			$options,
			function(Player $player, int $selected) : void {
				AntiCrash::run("trail-buy", fn() => isset(self::TRAILS[$selected]) ? $this->buy($player, self::TRAILS[$selected]) : null);
			}
		));
	}

	private function buy(Player $player, string $trail) : void {
		$stats = $this->plugin->getStats();
		if (in_array($trail, $stats->getOwnedTrails($player), true)) {
			Ui::error($player, "You already own this trail.");
			return;
		}
		$price = $this->getPrice($trail);
		if (!$stats->takeCoins($player, $price)) {
			Ui::error($player, "You need " . ($price - $stats->getCoins($player)) . " more coins for this trail.");
			return;
		}
		$stats->addOwnedTrail($player, $trail);
		$stats->setEquippedTrail($player, $trail);
		Ui::ok($player, "Bought and equipped the " . Ui::hl($trail) . " trail.");
		Ui::fanfare($player);
	}

	public function sendLocker(Player $player) : void {
		$stats = $this->plugin->getStats();
		$owned = $stats->getOwnedTrails($player);
		$equipped = $stats->getEquippedTrail($player);
		$options = [new MenuOption(Ui::button("No trail", $equipped === "" ? "§aEquipped" : "Tap to remove"))];
		foreach ($owned as $trail) {
			$options[] = new MenuOption(Ui::button($trail, $equipped === $trail ? "§aEquipped" : "Tap to equip"));
		}
		$player->sendForm(new MenuForm(
			Ui::title("Your Trails"),
			count($owned) === 0 ? "§7You don't own any trails yet. Buy one in the §6Trail Shop§7." : "§7Pick a trail to equip.",
			$options,
			function(Player $player, int $selected) use ($owned) : void {
				AntiCrash::run("trail-equip", function() use ($player, $selected, $owned) : void {
					$trail = $selected === 0 ? "" : ($owned[$selected - 1] ?? null);
					if ($trail === null) {
						return;
					}
					$this->plugin->getStats()->setEquippedTrail($player, $trail);
					Ui::ok($player, $trail === "" ? "Trail removed." : "Equipped the " . Ui::hl($trail) . " trail.");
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

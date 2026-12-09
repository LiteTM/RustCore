<?php

declare(strict_types=1);

namespace rustcl\core\party;

use rustcl\core\Kit;
use rustcl\core\PlayerData;
use rustcl\core\RustCore;
use rustcl\core\Settings;
use rustcl\core\Ui;
use pocketmine\player\Player;

final class PartyManager {
	public const REQUEST_SECONDS = 60;

	private array $byPlayer = [];

	private array $requests = [];

	public function __construct(private RustCore $plugin) {}

	public static function maxSize() : int {
		return max(2, Settings::int("party-max-size", 8));
	}

	public function get(Player $player) : ?Party {
		return $this->byPlayer[$player->getName()] ?? null;
	}

	public function all() : array {
		$parties = [];
		foreach ($this->byPlayer as $party) {
			$parties[spl_object_id($party)] = $party;
		}
		return array_values($parties);
	}

	public function openParties() : array {
		return array_values(array_filter($this->all(), fn(Party $p) => $p->isOpen() && $p->size() < self::maxSize()));
	}

	public function invitesFor(Player $player) : array {
		return array_values(array_filter($this->all(), fn(Party $p) => $p->isInvited($player)));
	}

	public function create(Player $player) : void {
		if ($this->get($player) !== null) {
			Ui::error($player, "You are already in a party.");
			return;
		}
		if (!$this->free($player)) {
			return;
		}
		$this->byPlayer[$player->getName()] = new Party($player);
		Ui::ok($player, "Party created. Invite players from the party menu or with " . Ui::hl("/party invite <name>") . ".");
	}

	public function invite(Player $leader, Player $target) : void {
		$party = $this->get($leader);
		if ($party === null || !$party->isLeader($leader)) {
			Ui::error($leader, "Only the party leader can invite players.");
			return;
		}
		if ($target === $leader || $this->get($target) !== null) {
			Ui::error($leader, $target->getName() . " is already in a party.");
			return;
		}
		if ($party->size() >= self::maxSize()) {
			Ui::error($leader, "Your party is full.");
			return;
		}
		$party->invite($target);
		$party->broadcast("§f" . $target->getName() . " §7was invited.");
		Ui::info($target, "§f" . $leader->getName() . " §7invited you to their party. Open the " . Ui::hl("Party") . " menu or type " . Ui::hl("/party accept " . $leader->getName()) . ".");
		Ui::ping($target);
	}

	public function join(Player $player, Party $party) : void {
		if ($this->get($player) !== null) {
			Ui::error($player, "Leave your current party first.");
			return;
		}
		if (!in_array($party, $this->all(), true) || (!$party->isInvited($player) && !$party->isOpen())) {
			Ui::error($player, "That invite expired.");
			return;
		}
		if ($party->size() >= self::maxSize()) {
			Ui::error($player, "That party is full.");
			return;
		}
		if (!$this->free($player)) {
			return;
		}
		$party->add($player);
		$this->byPlayer[$player->getName()] = $party;
		$party->broadcast("§f" . $player->getName() . " §7joined the party. §8(" . $party->size() . "/" . self::maxSize() . ")");
		$party->ping();
	}

	public function joinByLeaderName(Player $player, string $leaderName) : void {
		$leader = $this->plugin->getServer()->getPlayerByPrefix($leaderName);
		$party = $leader !== null ? $this->get($leader) : null;
		if ($party === null) {
			Ui::error($player, "No party found for " . $leaderName . ".");
			return;
		}
		$this->join($player, $party);
	}

	public function leave(Player $player, bool $quiet = false) : void {
		$party = $this->get($player);
		if ($party === null) {
			if (!$quiet) {
				Ui::error($player, "You are not in a party.");
			}
			return;
		}
		$wasLeader = $party->isLeader($player);
		$party->remove($player);
		unset($this->byPlayer[$player->getName()]);
		if (!$quiet) {
			Ui::info($player, "You left the party.");
		}
		if ($party->size() === 0) {
			unset($this->requests[$player->getName()]);
			return;
		}
		if ($wasLeader) {
			unset($this->requests[$player->getName()]);
		}
		$party->broadcast("§f" . $player->getName() . " §7left the party." . ($wasLeader ? " §f" . $party->getLeader()->getName() . " §7is the new leader." : ""));
	}

	private function member(?Party $party, string $name) : ?Player {
		foreach ($party?->getMembers() ?? [] as $memberName => $member) {
			if (strcasecmp($memberName, $name) === 0) {
				return $member;
			}
		}
		return null;
	}

	public function kick(Player $leader, string $targetName) : void {
		$party = $this->get($leader);
		$target = $this->member($party, $targetName);
		if ($party === null || !$party->isLeader($leader) || $target === null || $target === $leader) {
			Ui::error($leader, "You can't kick that player.");
			return;
		}
		$this->leave($target, true);
		Ui::error($target, "You were kicked from the party.");
		$party->broadcast("§f" . $target->getName() . " §7was kicked.");
	}

	public function promote(Player $leader, string $targetName) : void {
		$party = $this->get($leader);
		$target = $this->member($party, $targetName);
		if ($party === null || !$party->isLeader($leader) || $target === null || $target === $leader) {
			Ui::error($leader, "You can't promote that player.");
			return;
		}
		unset($this->requests[$leader->getName()]);
		$party->setLeader($target);
		$party->broadcast("§f" . $target->getName() . " §7is now the party leader.");
	}

	public function disband(Player $leader) : void {
		$party = $this->get($leader);
		if ($party === null || !$party->isLeader($leader)) {
			Ui::error($leader, "Only the party leader can disband the party.");
			return;
		}
		$party->broadcast("The party was disbanded.");
		unset($this->requests[$leader->getName()]);
		foreach ($party->getMembers() as $member) {
			$party->remove($member);
			unset($this->byPlayer[$member->getName()]);
		}
	}

	public function toggleOpen(Player $leader) : void {
		$party = $this->get($leader);
		if ($party === null || !$party->isLeader($leader)) {
			Ui::error($leader, "Only the party leader can change this.");
			return;
		}
		$party->setOpen(!$party->isOpen());
		$party->broadcast($party->isOpen() ? "The party is now §6open§7: anyone can join." : "The party is now §6invite only§7.");
	}

	public function chat(Player $player, string $message) : void {
		$party = $this->get($player);
		if ($party === null) {
			Ui::error($player, "You are not in a party.");
			return;
		}
		foreach ($party->getMembers() as $member) {
			$member->sendMessage("§6§lParty§r §8» §f" . $player->getName() . "§7: §f" . $message);
		}
	}

	public function onQuit(Player $player) : void {
		$this->leave($player, true);
	}

	public function split(Player $leader, string $mode) : void {
		$party = $this->get($leader);
		if ($party === null || !$party->isLeader($leader)) {
			Ui::error($leader, "Only the party leader can start a party fight.");
			return;
		}
		$members = array_values($party->getMembers());
		if (count($members) < 2) {
			Ui::error($leader, "You need at least 2 players in the party.");
			return;
		}
		if (!$this->ready($party)) {
			return;
		}
		shuffle($members);
		$teams = [[], []];
		foreach ($members as $i => $member) {
			$teams[$i % 2][] = $member;
		}
		$party->broadcast("Starting a " . Ui::hl(ucfirst($mode)) . " party split: §cTeam A §7vs §9Team B§7.");
		$this->plugin->getDuelManager()->start($teams[0], $teams[1], $mode, ["Team A", "Team B"], true);
	}

	public function challenge(Player $leader, Party $target, string $mode) : void {
		$party = $this->get($leader);
		if ($party === null || !$party->isLeader($leader) || $party === $target || !in_array($target, $this->all(), true)) {
			Ui::error($leader, "You can't challenge that party.");
			return;
		}
		$this->requests[$target->getLeader()->getName()][$leader->getName()] = ["mode" => $mode, "expires" => time() + self::REQUEST_SECONDS];
		$party->broadcast("Challenged §f" . $target->getName() . " §7to " . Ui::hl(ucfirst($mode)) . ".");
		$target->broadcast("§f" . $party->getName() . " §7challenged you to " . Ui::hl(ucfirst($mode)) . ". The leader can accept in the party menu or with " . Ui::hl("/party fight " . $leader->getName()) . ".");
		$target->ping();
	}

	public function requestsFor(Party $party) : array {
		$list = [];
		foreach ($this->requests[$party->getLeader()->getName()] ?? [] as $from => $request) {
			if ($request["expires"] >= time()) {
				$list[$from] = $request["mode"];
			}
		}
		return $list;
	}

	public function acceptChallenge(Player $leader, string $fromLeader) : void {
		$party = $this->get($leader);
		if ($party === null || !$party->isLeader($leader)) {
			Ui::error($leader, "Only the party leader can accept a party fight.");
			return;
		}
		$mode = null;
		foreach ($this->requestsFor($party) as $name => $requestMode) {
			if (strcasecmp($name, $fromLeader) === 0) {
				[$fromLeader, $mode] = [$name, $requestMode];
			}
		}
		unset($this->requests[$leader->getName()][$fromLeader]);
		$otherLeader = $this->plugin->getServer()->getPlayerExact($fromLeader);
		$other = $otherLeader !== null ? $this->get($otherLeader) : null;
		if ($mode === null || $other === null || $other === $party || !$other->isLeader($otherLeader)) {
			Ui::error($leader, "That challenge expired.");
			return;
		}
		if (!$this->ready($party) || !$this->ready($other)) {
			return;
		}
		$this->plugin->getDuelManager()->start(array_values($other->getMembers()), array_values($party->getMembers()), $mode, [$other->getName(), $party->getName()], true);
	}

	private function free(Player $player) : bool {
		$duels = $this->plugin->getDuelManager();
		if ($duels->isInDuel($player)) {
			Ui::error($player, "You can't do that during a match.");
			return false;
		}
		if ($this->plugin->getQueueManager()->remove($player)) {
			Ui::info($player, "You left the queue.");
			Kit::sendLobbyKit($player);
		}
		return true;
	}

	private function ready(Party $party) : bool {
		$queue = $this->plugin->getQueueManager();
		foreach ($party->getMembers() as $member) {
			if ($this->plugin->getDuelManager()->isInDuel($member) || PlayerData::inCombat($member)) {
				$party->broadcast("§c" . $member->getName() . " is in a match or in combat.");
				return false;
			}
		}
		foreach ($party->getMembers() as $member) {
			$queue->remove($member);
		}
		return true;
	}
}

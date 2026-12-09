<?php

declare(strict_types=1);

namespace rustcl\core\party;

use rustcl\core\Ui;
use pocketmine\player\Player;

final class Party {
	public const INVITE_SECONDS = 60;

	private array $members = [];
	private array $invites = [];
	private bool $open = false;

	public function __construct(private Player $leader) {
		$this->members[$leader->getName()] = $leader;
	}

	public function getName() : string {
		return $this->leader->getName() . "'s Party";
	}

	public function getLeader() : Player { return $this->leader; }

	public function isLeader(Player $player) : bool { return $player === $this->leader; }

	public function isOpen() : bool { return $this->open; }

	public function setOpen(bool $open) : void { $this->open = $open; }

	public function size() : int { return count($this->members); }

	public function getMembers() : array { return $this->members; }

	public function has(Player $player) : bool {
		return isset($this->members[$player->getName()]);
	}

	public function add(Player $player) : void {
		$this->members[$player->getName()] = $player;
		unset($this->invites[$player->getName()]);
	}

	public function remove(Player $player) : void {
		unset($this->members[$player->getName()]);
		if ($player === $this->leader && $this->members !== []) {
			$this->leader = $this->members[array_key_first($this->members)];
		}
	}

	public function setLeader(Player $player) : void {
		if ($this->has($player)) {
			$this->leader = $player;
		}
	}

	public function invite(Player $player) : void {
		$this->invites[$player->getName()] = time() + self::INVITE_SECONDS;
	}

	public function isInvited(Player $player) : bool {
		return ($this->invites[$player->getName()] ?? 0) >= time();
	}

	public function broadcast(string $message) : void {
		foreach ($this->members as $member) {
			$member->sendMessage("§6§lParty§r §8» §7" . $message);
		}
	}

	public function ping() : void {
		foreach ($this->members as $member) {
			Ui::ping($member);
		}
	}
}

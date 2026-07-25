<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\math\Vector3;
use pocketmine\player\Player;
use function count;
use function microtime;
use function str_starts_with;
use function strtolower;

/**
 * Shared flag evaluation + anti-spam messaging, used by every listener so the
 * rules stay identical no matter which listener could be registered on this
 * API build.
 */
final class FlagChecker{

	/** @var array<string, float> "player|key" => last message timestamp */
	private array $lastDeny = [];

	public function __construct(private Main $main){}

	/**
	 * Returns the region that denies $flags at $pos for $player, or null when the
	 * action is allowed.
	 *
	 * Note: membership in ONE region never short-circuits the loop, because a
	 * second, overlapping region may still deny the action.
	 */
	public function blockedBy(Player $player, Vector3 $pos, string $worldName, string ...$flags) : ?Region{
		if($player->hasPermission(Main::PERM_BYPASS)){
			return null;
		}
		$regions = $this->main->regions()->regionsAt($pos, $worldName);
		if(count($regions) === 0){
			return null;
		}
		$name = $player->getName();
		foreach($regions as $region){
			if($region->isMember($name)){
				continue;
			}
			foreach($flags as $flag){
				if($region->getFlag($flag)){
					return $region;
				}
			}
		}
		return null;
	}

	/** Sends a localized "not allowed" message, throttled per player and per key. */
	public function deny(Player $player, string $key) : void{
		$mapKey = strtolower($player->getName()) . "|" . $key;
		$now = microtime(true);
		if(isset($this->lastDeny[$mapKey]) && ($now - $this->lastDeny[$mapKey]) < $this->main->denyCooldown()){
			return;
		}
		$this->lastDeny[$mapKey] = $now;
		$lang = $this->main->lang();
		$player->sendMessage($lang->get("deny_prefix", [], $player) . $lang->get($key, [], $player));
	}

	/** Drops throttling state for a player who left. */
	public function forget(string $playerName) : void{
		$prefix = strtolower($playerName) . "|";
		foreach($this->lastDeny as $key => $_){
			if(str_starts_with($key, $prefix)){
				unset($this->lastDeny[$key]);
			}
		}
	}
}

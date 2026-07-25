<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\entity\Living;
use pocketmine\entity\projectile\EnderPearl;
use pocketmine\event\entity\EntityShootBowEvent;
use pocketmine\event\entity\EntitySpawnEvent;
use pocketmine\event\entity\EntityTeleportEvent;
use pocketmine\event\entity\ProjectileLaunchEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerItemUseEvent;
use pocketmine\event\player\PlayerToggleFlightEvent;
use pocketmine\player\Player;

/**
 * Optional flags (item use, teleport, flight, bow, ender pearls, mob spawning).
 *
 * Main registers this class separately inside a try/catch: if a future API 5
 * build renames or removes one of these events, only the extra flags stop
 * working, while core protection in RegionListener stays online.
 */
final class ExtraListener implements Listener{

	public function __construct(private Main $main, private FlagChecker $checker){}

	public function onItemUse(PlayerItemUseEvent $event) : void{
		$player = $event->getPlayer();
		$pos = $player->getPosition();
		if($this->checker->blockedBy($player, $pos, $pos->getWorld()->getFolderName(), Flags::USE_ITEM) !== null){
			$event->cancel();
			$this->checker->deny($player, "deny_interact");
		}
	}

	public function onTeleport(EntityTeleportEvent $event) : void{
		$entity = $event->getEntity();
		if(!$entity instanceof Player){
			return;
		}
		$to = $event->getTo();
		if($this->checker->blockedBy($entity, $to, $to->getWorld()->getFolderName(), Flags::TP) !== null){
			$event->cancel();
			$this->checker->deny($entity, "deny_tp");
		}
	}

	public function onFlight(PlayerToggleFlightEvent $event) : void{
		if(!$event->isFlying()){
			return;
		}
		$player = $event->getPlayer();
		$pos = $player->getPosition();
		if($this->checker->blockedBy($player, $pos, $pos->getWorld()->getFolderName(), Flags::FLY) !== null){
			$event->cancel();
			$this->checker->deny($player, "deny_fly");
		}
	}

	public function onBow(EntityShootBowEvent $event) : void{
		$shooter = $event->getEntity();
		if(!$shooter instanceof Player){
			return;
		}
		$pos = $shooter->getPosition();
		if($this->checker->blockedBy($shooter, $pos, $pos->getWorld()->getFolderName(), Flags::BOW) !== null){
			$event->cancel();
			$this->checker->deny($shooter, "deny_bow");
		}
	}

	public function onProjectile(ProjectileLaunchEvent $event) : void{
		$projectile = $event->getEntity();
		if(!$projectile instanceof EnderPearl){
			return;
		}
		$shooter = $projectile->getOwningEntity();
		if(!$shooter instanceof Player){
			return;
		}
		$pos = $shooter->getPosition();
		if($this->checker->blockedBy($shooter, $pos, $pos->getWorld()->getFolderName(), Flags::ENDER_PEARL) !== null){
			$event->cancel();
			$this->checker->deny($shooter, "deny_ender_pearl");
		}
	}

	public function onMobSpawn(EntitySpawnEvent $event) : void{
		$entity = $event->getEntity();
		if($entity instanceof Player || !$entity instanceof Living){
			return;
		}
		$pos = $entity->getPosition();
		foreach($this->main->regions()->regionsAt($pos, $pos->getWorld()->getFolderName()) as $region){
			if($region->getFlag(Flags::MOB_SPAWN)){
				$entity->flagForDespawn();
				return;
			}
		}
	}
}

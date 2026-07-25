<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\entity\Living;
use pocketmine\event\block\BlockBreakEvent;
use pocketmine\event\block\BlockPlaceEvent;
use pocketmine\event\entity\EntityDamageByEntityEvent;
use pocketmine\event\Listener;
use pocketmine\event\player\PlayerChatEvent;
use pocketmine\event\player\PlayerDropItemEvent;
use pocketmine\event\player\PlayerInteractEvent;
use pocketmine\event\player\PlayerMoveEvent;
use pocketmine\event\player\PlayerQuitEvent;
use pocketmine\player\Player;
use function method_exists;

/**
 * Core protection. Only events that exist in every PocketMine-MP 5 build live
 * here, so this listener always registers successfully; anything newer or more
 * volatile is handled by ExtraListener / WorldProtectionListener.
 */
final class RegionListener implements Listener{

	public function __construct(private Main $main, private FlagChecker $checker){}

	public function onBreak(BlockBreakEvent $event) : void{
		$pos = $event->getBlock()->getPosition();
		if($this->checker->blockedBy($event->getPlayer(), $pos, $pos->getWorld()->getFolderName(), Flags::BUILD, Flags::BREAK) !== null){
			$event->cancel();
			$this->checker->deny($event->getPlayer(), "deny_break");
		}
	}

	public function onPlace(BlockPlaceEvent $event) : void{
		$player = $event->getPlayer();
		// PM5 changed BlockPlaceEvent from a single block to a transaction; support both.
		$positions = [];
		if(method_exists($event, "getTransaction")){
			foreach($event->getTransaction()->getBlocks() as [$x, $y, $z, $block]){
				$positions[] = $block->getPosition();
			}
		}elseif(method_exists($event, "getBlock")){
			$positions[] = $event->getBlock()->getPosition();
		}
		foreach($positions as $pos){
			if($this->checker->blockedBy($player, $pos, $pos->getWorld()->getFolderName(), Flags::BUILD, Flags::PLACE) !== null){
				$event->cancel();
				$this->checker->deny($player, "deny_place");
				return;
			}
		}
	}

	public function onInteract(PlayerInteractEvent $event) : void{
		$pos = $event->getBlock()->getPosition();
		if($this->checker->blockedBy($event->getPlayer(), $pos, $pos->getWorld()->getFolderName(), Flags::INTERACT) !== null){
			$event->cancel();
			$this->checker->deny($event->getPlayer(), "deny_interact");
		}
	}

	public function onDamage(EntityDamageByEntityEvent $event) : void{
		$attacker = $event->getDamager();
		if(!$attacker instanceof Player){
			return;
		}
		$victim = $event->getEntity();
		$pos = $victim->getPosition();
		$worldName = $pos->getWorld()->getFolderName();
		if($victim instanceof Player){
			if($this->checker->blockedBy($attacker, $pos, $worldName, Flags::PVP) !== null){
				$event->cancel();
				$this->checker->deny($attacker, "deny_pvp");
			}
			return;
		}
		if($victim instanceof Living && $this->checker->blockedBy($attacker, $pos, $worldName, Flags::PVP_MOB) !== null){
			$event->cancel();
			$this->checker->deny($attacker, "deny_pvp_mob");
		}
	}

	public function onChat(PlayerChatEvent $event) : void{
		$player = $event->getPlayer();
		$pos = $player->getPosition();
		if($this->checker->blockedBy($player, $pos, $pos->getWorld()->getFolderName(), Flags::CHAT) !== null){
			$event->cancel();
			$this->checker->deny($player, "deny_chat");
		}
	}

	public function onDrop(PlayerDropItemEvent $event) : void{
		$player = $event->getPlayer();
		$pos = $player->getPosition();
		if($this->checker->blockedBy($player, $pos, $pos->getWorld()->getFolderName(), Flags::ITEM_DROP) !== null){
			$event->cancel();
			$this->checker->deny($player, "deny_item_drop");
		}
	}

	public function onMove(PlayerMoveEvent $event) : void{
		$from = $event->getFrom();
		$to = $event->getTo();
		// Ignore pure head rotation: it fires every tick and would kill performance.
		if($from->getFloorX() === $to->getFloorX() && $from->getFloorY() === $to->getFloorY() && $from->getFloorZ() === $to->getFloorZ()){
			return;
		}
		$player = $event->getPlayer();
		if($this->checker->blockedBy($player, $to, $to->getWorld()->getFolderName(), Flags::ENTER) !== null){
			$event->cancel();
			$this->checker->deny($player, "deny_enter");
		}
	}

	public function onQuit(PlayerQuitEvent $event) : void{
		$this->checker->forget($event->getPlayer()->getName());
		$this->main->regions()->clearSelection($event->getPlayer()->getName());
	}
}

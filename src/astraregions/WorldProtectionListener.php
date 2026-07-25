<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\event\block\BlockBurnEvent;
use pocketmine\event\entity\EntityExplodeEvent;
use pocketmine\event\Listener;
use function count;
use function method_exists;

/**
 * Environmental protection (explosions, fire spread).
 *
 * The most API-volatile part of the plugin, therefore isolated: Main registers
 * it inside a try/catch and every event accessor is probed before use.
 */
final class WorldProtectionListener implements Listener{

	public function __construct(private Main $main){}

	/**
	 * Protected blocks are removed from the explosion list rather than cancelling
	 * the whole explosion, so TNT keeps working outside the region.
	 */
	public function onExplode(EntityExplodeEvent $event) : void{
		if(!method_exists($event, "getBlockList") || !method_exists($event, "setBlockList")){
			return;
		}
		$position = Compat::explosionPosition($event);
		if($position === null){
			return;
		}
		$worldName = $position->getWorld()->getFolderName();
		$regions = $this->main->regions()->inWorld($worldName);
		if(count($regions) === 0){
			return;
		}

		$kept = [];
		foreach($event->getBlockList() as $block){
			$blockPos = $block->getPosition();
			$protected = false;
			foreach($regions as $region){
				if($region->contains($blockPos, $worldName) && ($region->getFlag(Flags::TNT) || $region->getFlag(Flags::BUILD) || $region->getFlag(Flags::BREAK))){
					$protected = true;
					break;
				}
			}
			if(!$protected){
				$kept[] = $block;
			}
		}
		$event->setBlockList($kept);
	}

	/** Fire must not eat protected builds. */
	public function onBurn(BlockBurnEvent $event) : void{
		$pos = $event->getBlock()->getPosition();
		foreach($this->main->regions()->regionsAt($pos, $pos->getWorld()->getFolderName()) as $region){
			if($region->getFlag(Flags::BUILD) || $region->getFlag(Flags::BREAK) || $region->getFlag(Flags::TNT)){
				$event->cancel();
				return;
			}
		}
	}
}

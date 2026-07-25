<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\player\Player;
use function class_exists;
use function is_string;
use function method_exists;

/**
 * Compatibility helpers for the whole PocketMine-MP 5 API line (5.0 → 5.3x,
 * Bedrock 1.20 → 1.21.120+).
 *
 * Every method here probes the runtime instead of assuming a signature, so the
 * plugin never dies with "Call to undefined method" on a newer or older build.
 */
final class Compat{

	private function __construct(){}

	/** True when the event class exists on this build. */
	public static function hasEvent(string $class) : bool{
		return class_exists($class);
	}

	/**
	 * Client language code, e.g. "ru_RU". Returns null when the build does not
	 * expose the locale at all.
	 */
	public static function locale(Player $player) : ?string{
		try{
			if(method_exists($player, "getLocale")){
				$locale = $player->getLocale();
				if(is_string($locale) && $locale !== ""){
					return $locale;
				}
			}
			if(method_exists($player, "getPlayerInfo")){
				$info = $player->getPlayerInfo();
				if($info !== null && method_exists($info, "getLocale")){
					$locale = $info->getLocale();
					if(is_string($locale) && $locale !== ""){
						return $locale;
					}
				}
				if($info !== null && method_exists($info, "getExtraData")){
					$extra = $info->getExtraData();
					$code = $extra["LanguageCode"] ?? null;
					if(is_string($code) && $code !== ""){
						return $code;
					}
				}
			}
		}catch(\Throwable){
			// Any API drift here must never break a message.
		}
		return null;
	}

	/**
	 * Immobilise a player. PocketMine 5 renamed Entity::setImmobile() to
	 * Entity::setNoClientPredictions(); both names are probed and a missing method
	 * is simply ignored.
	 */
	public static function setImmobile(Player $player, bool $value) : bool{
		try{
			if(method_exists($player, "setNoClientPredictions")){
				$player->setNoClientPredictions($value);
				return true;
			}
			if(method_exists($player, "setImmobile")){
				$player->setImmobile($value);
				return true;
			}
		}catch(\Throwable){
		}
		return false;
	}

	/** Explosion centre across builds that expose getPosition() or only getEntity(). */
	public static function explosionPosition(object $event) : ?\pocketmine\world\Position{
		try{
			if(method_exists($event, "getPosition")){
				$pos = $event->getPosition();
				if($pos instanceof \pocketmine\world\Position){
					return $pos;
				}
			}
			if(method_exists($event, "getEntity")){
				$pos = $event->getEntity()->getPosition();
				if($pos instanceof \pocketmine\world\Position){
					return $pos;
				}
			}
		}catch(\Throwable){
		}
		return null;
	}
}

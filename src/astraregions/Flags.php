<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\player\Player;

/**
 * All recognized region flags.
 *
 * Convention: when a flag is TRUE the action is BLOCKED (same as Java WorldGuard "deny").
 * When it is FALSE / unset the action is allowed.
 *
 * Members and the owner always bypass build/interact/use restrictions.
 */
final class Flags{
	public const BUILD          = "build";          // place AND break (legacy combined)
	public const BREAK          = "break";          // break blocks only
	public const PLACE          = "place";          // place blocks only
	public const INTERACT       = "interact";       // right-click on entities/blocks
	public const USE_ITEM       = "use";            // use items (bow, splash potion, etc.)
	public const PVP            = "pvp";            // player-vs-player damage
	public const PVP_MOB        = "pvp-mob";        // player attacks mobs
	public const CHAT           = "chat";           // chat messages
	public const ITEM_DROP      = "item-drop";      // drop items
	public const TP             = "tp";             // teleport in
	public const FLY            = "fly";            // fly mode
	public const BOW            = "bow";            // shoot a bow
	public const ENDER_PEARL    = "ender-pearl";    // throw an ender pearl
	public const TNT            = "tnt";            // tnt explosions damage blocks
	public const FALLING_BLOCKS = "falling-blocks"; // sand/gravel falls into the region
	public const ENTER          = "enter";          // can enter at all
	public const MOB_SPAWN      = "mob-spawn";      // hostile mob spawning

	/** @return string[] All flag identifiers. */
	public static function all() : array{
		return [
			self::BUILD,
			self::BREAK,
			self::PLACE,
			self::INTERACT,
			self::USE_ITEM,
			self::PVP,
			self::PVP_MOB,
			self::CHAT,
			self::ITEM_DROP,
			self::TP,
			self::FLY,
			self::BOW,
			self::ENDER_PEARL,
			self::TNT,
			self::FALLING_BLOCKS,
			self::ENTER,
			self::MOB_SPAWN,
		];
	}

	public static function exists(string $flag) : bool{
		return in_array($flag, self::all(), true);
	}

	/** Localized, human-readable name for the GUI. */
	public static function label(Lang $lang, string $flag, ?Player $player = null) : string{
		return $lang->get("flag." . $flag, [], $player);
	}
}

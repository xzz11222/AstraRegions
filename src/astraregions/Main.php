<?php

declare(strict_types=1);

namespace astraregions;

use astraregions\forms\MainForm;
use pocketmine\command\Command;
use pocketmine\command\CommandSender;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use pocketmine\plugin\PluginBase;
use pocketmine\utils\Config;
use pocketmine\utils\TextFormat as TF;
use function count;
use function implode;
use function is_array;
use function max;
use function preg_match;
use function strtolower;
use function trim;

/**
 * AstraRegions — GUI region protection for PocketMine-MP 5.
 *
 * Ships with a bilingual (ru / en) message catalogue; see Lang.php.
 */
final class Main extends PluginBase{

	public const PERM_COMMAND = "astraregions.command";
	public const PERM_ADMIN = "astraregions.admin";
	public const PERM_BYPASS = "astraregions.bypass";

	private RegionManager $regions;
	private Lang $lang;
	private int $maxRegionsPerPlayer = 5;
	private int $maxVolume = 250000;
	private bool $preventOverlap = true;
	private float $denyCooldown = 1.5;

	protected function onEnable() : void{
		@mkdir($this->getDataFolder(), 0o777, true);
		$this->loadPluginConfig();
		$this->regions = new RegionManager($this->getDataFolder() . "regions.json");

		$manager = $this->getServer()->getPluginManager();
		$checker = new FlagChecker($this);

		// Core protection uses only events present in every API 5 build.
		$manager->registerEvents(new RegionListener($this, $checker), $this);

		// Optional / volatile events are registered separately: on an API 5 build
		// where one of them was renamed or removed, only that feature is lost and
		// the plugin still enables normally.
		$this->registerOptional($manager, fn() => new ExtraListener($this, $checker), "extra flags (item use, tp, fly, bow, pearls, mob spawn)");
		$this->registerOptional($manager, fn() => new WorldProtectionListener($this), "explosion / fire protection");

		$this->getLogger()->info(TF::GREEN . "AstraRegions enabled (" . count($this->regions->all()) . " regions, language: " . $this->lang->configuredLanguage() . ")");
	}

	/**
	 * Registers a listener that may depend on events missing from some API 5
	 * builds. Failures are logged, never fatal.
	 *
	 * @param \Closure() : \pocketmine\event\Listener $factory
	 */
	private function registerOptional(\pocketmine\plugin\PluginManager $manager, \Closure $factory, string $what) : void{
		try{
			$manager->registerEvents($factory(), $this);
		}catch(\Throwable $e){
			$this->getLogger()->warning("Disabled " . $what . " — not supported by this PocketMine-MP build: " . $e->getMessage());
		}
	}

	protected function onDisable() : void{
		if(isset($this->regions)){
			$this->regions->save();
		}
	}

	private function loadPluginConfig() : void{
		$config = new Config($this->getDataFolder() . "config.yml", Config::YAML, [
			// ru | en | auto (auto = follow each player's client language)
			"language" => "auto",
			// Language used for the console and for clients with an unknown locale.
			"fallback_language" => "ru",
			// 0 = unlimited
			"max_regions_per_player" => 5,
			// 0 = unlimited. Blocks inside the box.
			"max_volume" => 250000,
			// Forbid creating a region that intersects an existing one.
			"prevent_overlap" => true,
			// Seconds between two identical "you cannot do that here" messages.
			"deny_message_cooldown" => 1.5,
			// Optional per-key overrides, e.g. messages: { ru: { deny_break: "..." } }
			"messages" => [],
		]);
		$config->save();

		$overrides = $config->get("messages", []);
		$this->lang = new Lang(
			(string) $config->get("language", "auto"),
			is_array($overrides) ? $overrides : [],
			(string) $config->get("fallback_language", "ru"),
		);
		$this->maxRegionsPerPlayer = max(0, (int) $config->get("max_regions_per_player", 5));
		$this->maxVolume = max(0, (int) $config->get("max_volume", 250000));
		$this->preventOverlap = (bool) $config->get("prevent_overlap", true);
		$this->denyCooldown = (float) $config->get("deny_message_cooldown", 1.5);
	}

	public function regions() : RegionManager{
		return $this->regions;
	}

	public function lang() : Lang{
		return $this->lang;
	}

	public function denyCooldown() : float{
		return $this->denyCooldown;
	}

	/** Localized message for a player (or the console when null). */
	public function text(?Player $player, string $key, array $params = []) : string{
		return $this->lang->get($key, $params, $player);
	}

	public function send(CommandSender $sender, string $key, array $params = []) : void{
		$player = $sender instanceof Player ? $sender : null;
		$sender->sendMessage($this->lang->get("prefix", [], $player) . $this->lang->get($key, $params, $player));
	}

	public function isAdmin(CommandSender $sender) : bool{
		return $sender->hasPermission(self::PERM_ADMIN);
	}

	/** Owners and admins may edit a region; everyone else may only look at it. */
	public function canModify(CommandSender $sender, Region $region) : bool{
		if($this->isAdmin($sender)){
			return true;
		}
		return $sender instanceof Player && $region->isOwner($sender->getName());
	}

	/** Regions visible in the GUI lists: everything for admins, own ones otherwise. */
	public function visibleRegions(Player $player) : array{
		if($this->isAdmin($player)){
			return $this->regions->all();
		}
		$out = [];
		foreach($this->regions->all() as $key => $region){
			if($region->isMember($player->getName())){
				$out[$key] = $region;
			}
		}
		return $out;
	}

	/**
	 * Shared create routine used by both the GUI and /rg create.
	 *
	 * @return bool True when the region was created; the player is always notified.
	 */
	public function createRegion(Player $player, string $rawName) : bool{
		$name = trim($rawName);
		if($name === ""){
			$this->send($player, "name_required");
			return false;
		}
		if(preg_match('/^[\p{L}\p{N}_\-]{1,32}$/u', $name) !== 1){
			$this->send($player, "name_invalid");
			return false;
		}
		if($this->regions->get($name) !== null){
			$this->send($player, "name_taken");
			return false;
		}

		$playerName = $player->getName();
		if(!$this->isAdmin($player) && $this->maxRegionsPerPlayer > 0
			&& $this->regions->countOwnedBy($playerName) >= $this->maxRegionsPerPlayer){
			$this->send($player, "limit_reached", ["limit" => $this->maxRegionsPerPlayer]);
			return false;
		}

		$p1 = $this->regions->getPos1($playerName);
		$p2 = $this->regions->getPos2($playerName);
		if($p1 === null || $p2 === null){
			$this->send($player, "need_both_points");
			return false;
		}
		[$pos1, $world1] = $p1;
		[$pos2, $world2] = $p2;
		if(strtolower($world1) !== strtolower($world2)){
			$this->send($player, "points_diff_worlds", ["world1" => $world1, "world2" => $world2]);
			return false;
		}

		$region = new Region($name, $world1, $pos1, $pos2, $playerName);
		$volume = $region->volume();
		if(!$this->isAdmin($player) && $this->maxVolume > 0 && $volume > $this->maxVolume){
			$this->send($player, "too_big", ["volume" => $volume, "max" => $this->maxVolume]);
			return false;
		}
		if($this->preventOverlap){
			$overlap = $this->regions->findOverlap($region);
			if($overlap !== null && !($this->isAdmin($player) && $overlap->isOwner($playerName))){
				$this->send($player, "overlap", ["region" => $overlap->name]);
				return false;
			}
		}

		$this->regions->add($region);
		$this->regions->clearSelection($playerName);
		$this->send($player, "region_created", ["region" => $name, "volume" => $volume]);
		return true;
	}

	public function onCommand(CommandSender $sender, Command $command, string $label, array $args) : bool{
		if($command->getName() !== "rg"){
			return false;
		}

		$sub = strtolower((string) ($args[0] ?? ""));

		// Console can list, inspect and reload; everything else needs a player.
		if(!$sender instanceof Player){
			switch($sub){
				case "list":
					return $this->cmdList($sender);
				case "info":
					return $this->cmdInfo($sender, $args);
				case "reload":
					return $this->cmdReload($sender);
				default:
					$this->send($sender, "only_in_game");
					return true;
			}
		}

		if($sub === ""){
			$sender->sendForm(new MainForm($this, $sender->getName()));
			return true;
		}

		return match($sub){
			"pos1" => $this->cmdPos($sender, 1),
			"pos2" => $this->cmdPos($sender, 2),
			"clear" => $this->cmdClear($sender),
			"create", "claim" => $this->cmdCreate($sender, $args),
			"delete", "remove" => $this->cmdDelete($sender, $args),
			"addmember", "trust" => $this->cmdMember($sender, $args, true),
			"removemember", "untrust" => $this->cmdMember($sender, $args, false),
			"flag" => $this->cmdFlag($sender, $args),
			"flagall" => $this->cmdFlagAll($sender, $args),
			"list" => $this->cmdList($sender),
			"info" => $this->cmdInfo($sender, $args),
			"here" => $this->cmdHere($sender),
			"reload" => $this->cmdReload($sender),
			default => $this->cmdHelp($sender),
		};
	}

	private function cmdPos(Player $player, int $index) : bool{
		$pos = $player->getPosition();
		$world = $pos->getWorld()->getFolderName();
		$vector = new Vector3($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());
		if($index === 1){
			$this->regions->setPos1($player->getName(), $vector, $world);
		}else{
			$this->regions->setPos2($player->getName(), $vector, $world);
		}
		$this->send($player, $index === 1 ? "pos1_set" : "pos2_set", [
			"x" => $vector->getFloorX(),
			"y" => $vector->getFloorY(),
			"z" => $vector->getFloorZ(),
			"world" => $world,
		]);
		return true;
	}

	private function cmdClear(Player $player) : bool{
		$this->regions->clearSelection($player->getName());
		$this->send($player, "selection_cleared");
		return true;
	}

	private function cmdCreate(Player $player, array $args) : bool{
		if(count($args) < 2){
			$this->send($player, "usage_create");
			return true;
		}
		$this->createRegion($player, (string) $args[1]);
		return true;
	}

	private function cmdDelete(Player $player, array $args) : bool{
		if(count($args) < 2){
			$this->send($player, "usage_delete");
			return true;
		}
		$region = $this->regions->get((string) $args[1]);
		if($region === null){
			$this->send($player, "region_not_found", ["region" => (string) $args[1]]);
			return true;
		}
		if(!$this->canModify($player, $region)){
			$this->send($player, "not_owner");
			return true;
		}
		$this->regions->remove($region->name);
		$this->send($player, "region_deleted", ["region" => $region->name]);
		return true;
	}

	private function cmdMember(Player $player, array $args, bool $add) : bool{
		if(count($args) < 3){
			$this->send($player, $add ? "usage_create" : "usage_create");
			return true;
		}
		$region = $this->regions->get((string) $args[1]);
		if($region === null){
			$this->send($player, "region_not_found", ["region" => (string) $args[1]]);
			return true;
		}
		if(!$this->canModify($player, $region)){
			$this->send($player, "not_owner");
			return true;
		}
		$target = (string) $args[2];
		if($add){
			$this->send($player, $region->addMember($target) ? "member_added" : "member_exists", ["player" => $target]);
		}else{
			$this->send($player, $region->removeMember($target) ? "member_removed" : "member_not_found", ["player" => $target]);
		}
		$this->regions->save();
		return true;
	}

	private function parseFlagValue(string $raw) : ?bool{
		return match(strtolower($raw)){
			"on", "true", "deny", "1", "yes" => true,
			"off", "false", "allow", "0", "no" => false,
			default => null,
		};
	}

	private function cmdFlag(Player $player, array $args) : bool{
		if(count($args) < 4){
			$this->send($player, "usage_flag");
			return true;
		}
		$region = $this->regions->get((string) $args[1]);
		if($region === null){
			$this->send($player, "region_not_found", ["region" => (string) $args[1]]);
			return true;
		}
		if(!$this->canModify($player, $region)){
			$this->send($player, "not_owner");
			return true;
		}
		$flag = strtolower((string) $args[2]);
		if(!Flags::exists($flag)){
			$this->send($player, "flag_unknown", ["flags" => implode(", ", Flags::all())]);
			return true;
		}
		$value = $this->parseFlagValue((string) $args[3]);
		if($value === null){
			$this->send($player, "flag_value_invalid");
			return true;
		}
		$region->setFlag($flag, $value);
		$this->regions->save();
		$this->send($player, "flag_set", [
			"flag" => $flag,
			"region" => $region->name,
			"value" => $this->text($player, $value ? "value_on" : "value_off"),
		]);
		return true;
	}

	private function cmdFlagAll(Player $player, array $args) : bool{
		if(count($args) < 3){
			$this->send($player, "usage_flagall");
			return true;
		}
		$flag = strtolower((string) $args[1]);
		if(!Flags::exists($flag)){
			$this->send($player, "flag_unknown", ["flags" => implode(", ", Flags::all())]);
			return true;
		}
		$value = $this->parseFlagValue((string) $args[2]);
		if($value === null){
			$this->send($player, "flag_value_invalid");
			return true;
		}
		// Non-admins only touch their own regions.
		$targets = $this->isAdmin($player) ? $this->regions->all() : $this->regions->ownedBy($player->getName());
		$count = 0;
		foreach($targets as $region){
			$region->setFlag($flag, $value);
			$count++;
		}
		$this->regions->save();
		$this->send($player, "flag_all_set", [
			"flag" => $flag,
			"value" => $this->text($player, $value ? "value_on" : "value_off"),
			"count" => $count,
		]);
		return true;
	}

	private function cmdList(CommandSender $sender) : bool{
		$regions = $sender instanceof Player && !$this->isAdmin($sender)
			? $this->visibleRegions($sender)
			: $this->regions->all();
		if(count($regions) === 0){
			$this->send($sender, "no_regions");
			return true;
		}
		$names = [];
		foreach($regions as $region){
			$names[] = $region->name;
		}
		$this->send($sender, "region_list", ["count" => count($names), "regions" => implode(", ", $names)]);
		return true;
	}

	private function cmdInfo(CommandSender $sender, array $args) : bool{
		if(count($args) < 2){
			$this->send($sender, "usage_info");
			return true;
		}
		$region = $this->regions->get((string) $args[1]);
		if($region === null){
			$this->send($sender, "region_not_found", ["region" => (string) $args[1]]);
			return true;
		}
		$sender->sendMessage($this->describe($sender instanceof Player ? $sender : null, $region));
		return true;
	}

	/** Multi-line, localized region card used by /rg info and the GUI list. */
	public function describe(?Player $viewer, Region $region) : string{
		$none = $this->text($viewer, "value_none");
		$flags = $region->enabledFlags();
		return $this->text($viewer, "info_header", ["region" => $region->name]) . "\n" .
			$this->text($viewer, "info_world", ["world" => $region->world]) . "\n" .
			$this->text($viewer, "info_owner", ["owner" => $region->owner]) . "\n" .
			$this->text($viewer, "info_pos1", ["x" => (int) $region->pos1->x, "y" => (int) $region->pos1->y, "z" => (int) $region->pos1->z]) . "\n" .
			$this->text($viewer, "info_pos2", ["x" => (int) $region->pos2->x, "y" => (int) $region->pos2->y, "z" => (int) $region->pos2->z]) . "\n" .
			$this->text($viewer, "info_volume", ["volume" => $region->volume()]) . "\n" .
			$this->text($viewer, "info_flags", ["flags" => count($flags) === 0 ? $none : implode(", ", $flags)]) . "\n" .
			$this->text($viewer, "info_members", ["members" => count($region->members) === 0 ? $none : implode(", ", $region->members)]);
	}

	private function cmdHere(Player $player) : bool{
		$pos = $player->getPosition();
		$found = $this->regions->regionsAt($pos, $pos->getWorld()->getFolderName());
		if(count($found) === 0){
			$this->send($player, "no_regions_here");
			return true;
		}
		$names = [];
		foreach($found as $region){
			$names[] = $region->name;
		}
		$this->send($player, "regions_here", ["regions" => implode(", ", $names)]);
		return true;
	}

	private function cmdReload(CommandSender $sender) : bool{
		if(!$this->isAdmin($sender)){
			$this->send($sender, "no_permission");
			return true;
		}
		$this->loadPluginConfig();
		$this->regions->load();
		$this->send($sender, "reload_done", ["count" => count($this->regions->all())]);
		return true;
	}

	private function cmdHelp(CommandSender $sender) : bool{
		$player = $sender instanceof Player ? $sender : null;
		$lines = ["help_header", "help_menu", "help_pos", "help_create", "help_delete", "help_here", "help_list", "help_info", "help_flag", "help_flagall", "help_reload"];
		$out = [];
		foreach($lines as $key){
			$out[] = $this->text($player, $key);
		}
		$sender->sendMessage(implode("\n", $out));
		return true;
	}
}

<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\math\Vector3;
use function count;
use function file_exists;
use function file_get_contents;
use function file_put_contents;
use function is_array;
use function json_decode;
use function json_encode;
use function rename;
use function strtolower;
use function unlink;
use const JSON_PRETTY_PRINT;
use const JSON_UNESCAPED_UNICODE;
use const PHP_INT_MAX;

/**
 * In-memory region storage with JSON persistence.
 *
 * Regions are additionally bucketed by world so lookups during hot events
 * (movement, block breaking) only scan the regions of the current world.
 */
final class RegionManager{

	/** @var array<string, Region> region name (lowercase) → Region */
	private array $regions = [];

	/** @var array<string, array<string, Region>> world (lowercase) → regions */
	private array $byWorld = [];

	/** @var array<string, array{Vector3, string}> player name → [position, world] for pos1 */
	private array $pos1 = [];
	/** @var array<string, array{Vector3, string}> */
	private array $pos2 = [];

	public function __construct(private string $file){
		$this->load();
	}

	public function load() : void{
		$this->regions = [];
		$this->byWorld = [];
		if(!file_exists($this->file)){
			return;
		}
		$raw = file_get_contents($this->file);
		if($raw === false || $raw === ""){
			return;
		}
		$data = json_decode($raw, true);
		if(!is_array($data)){
			return;
		}
		foreach($data as $entry){
			if(!is_array($entry)){
				continue;
			}
			$r = Region::fromArray($entry);
			if($r !== null){
				$this->index($r);
			}
		}
	}

	private function index(Region $r) : void{
		$this->regions[strtolower($r->name)] = $r;
		$this->byWorld[strtolower($r->world)][strtolower($r->name)] = $r;
	}

	private function unindex(Region $r) : void{
		unset($this->regions[strtolower($r->name)], $this->byWorld[strtolower($r->world)][strtolower($r->name)]);
	}

	/** Atomic save: write to a temp file first so a crash cannot truncate regions.json. */
	public function save() : void{
		$out = [];
		foreach($this->regions as $r){
			$out[] = $r->toArray();
		}
		$json = json_encode($out, JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE);
		if($json === false){
			return;
		}
		$tmp = $this->file . ".tmp";
		if(file_put_contents($tmp, $json) === false){
			file_put_contents($this->file, $json);
			return;
		}
		if(!@rename($tmp, $this->file)){
			file_put_contents($this->file, $json);
			@unlink($tmp);
		}
	}

	public function get(string $name) : ?Region{
		return $this->regions[strtolower($name)] ?? null;
	}

	public function add(Region $r) : bool{
		$key = strtolower($r->name);
		if(isset($this->regions[$key])){
			return false;
		}
		$this->index($r);
		$this->save();
		return true;
	}

	public function remove(string $name) : bool{
		$r = $this->get($name);
		if($r === null){
			return false;
		}
		$this->unindex($r);
		$this->save();
		return true;
	}

	/** @return array<string, Region> */
	public function all() : array{
		return $this->regions;
	}

	/** @return array<string, Region> Regions of one world only. */
	public function inWorld(string $worldName) : array{
		return $this->byWorld[strtolower($worldName)] ?? [];
	}

	/** @return Region[] Regions owned by the given player. */
	public function ownedBy(string $playerName) : array{
		$out = [];
		foreach($this->regions as $r){
			if($r->isOwner($playerName)){
				$out[] = $r;
			}
		}
		return $out;
	}

	public function countOwnedBy(string $playerName) : int{
		return count($this->ownedBy($playerName));
	}

	/** First existing region that overlaps the candidate box, ignoring itself. */
	public function findOverlap(Region $candidate) : ?Region{
		foreach($this->inWorld($candidate->world) as $key => $r){
			if($key === strtolower($candidate->name)){
				continue;
			}
			if($r->intersects($candidate)){
				return $r;
			}
		}
		return null;
	}

	/**
	 * All regions whose box contains the given position.
	 *
	 * @return Region[]
	 */
	public function regionsAt(Vector3 $pos, string $worldName) : array{
		$found = [];
		foreach($this->inWorld($worldName) as $r){
			if($r->contains($pos, $worldName)){
				$found[] = $r;
			}
		}
		return $found;
	}

	/** True when ANY region at the position has the flag set (members excluded). */
	public function hasFlagAt(Vector3 $pos, string $worldName, string $flag, string $playerName = "") : bool{
		foreach($this->regionsAt($pos, $worldName) as $r){
			if($playerName !== "" && $r->isMember($playerName)){
				continue;
			}
			if($r->getFlag($flag)){
				return true;
			}
		}
		return false;
	}

	/**
	 * The most specific region at the position: the smallest one by volume,
	 * so a tiny region nested inside a big one wins.
	 */
	public function regionAt(Vector3 $pos, string $worldName) : ?Region{
		$best = null;
		$bestVolume = PHP_INT_MAX;
		foreach($this->inWorld($worldName) as $r){
			if(!$r->contains($pos, $worldName)){
				continue;
			}
			$volume = $r->volume();
			if($volume < $bestVolume){
				$best = $r;
				$bestVolume = $volume;
			}
		}
		return $best;
	}

	// ---- selection helpers ----

	public function setPos1(string $player, Vector3 $pos, string $worldName) : void{
		$this->pos1[strtolower($player)] = [$pos, $worldName];
	}

	public function setPos2(string $player, Vector3 $pos, string $worldName) : void{
		$this->pos2[strtolower($player)] = [$pos, $worldName];
	}

	/** @return array{Vector3, string}|null */
	public function getPos1(string $player) : ?array{
		return $this->pos1[strtolower($player)] ?? null;
	}

	/** @return array{Vector3, string}|null */
	public function getPos2(string $player) : ?array{
		return $this->pos2[strtolower($player)] ?? null;
	}

	public function clearSelection(string $player) : void{
		$key = strtolower($player);
		unset($this->pos1[$key], $this->pos2[$key]);
	}
}

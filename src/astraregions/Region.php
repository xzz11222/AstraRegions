<?php

declare(strict_types=1);

namespace astraregions;

use pocketmine\math\Vector3;
use function abs;
use function array_key_exists;
use function array_values;
use function is_array;
use function max;
use function min;
use function strtolower;

/**
 * Single region — axis-aligned box, with flags and members.
 */
final class Region{

	/** @var array<string, bool> */
	public array $flags = [];

	/** @var string[] */
	public array $members = [];

	/** @var int[] BlockTypeIds that are exempted from the build flag. */
	public array $allowedBlocks = [];

	public function __construct(
		public string $name,
		public string $world,
		public Vector3 $pos1,
		public Vector3 $pos2,
		public string $owner,
	){}

	public function minX() : float{ return min($this->pos1->x, $this->pos2->x); }
	public function maxX() : float{ return max($this->pos1->x, $this->pos2->x); }
	public function minY() : float{ return min($this->pos1->y, $this->pos2->y); }
	public function maxY() : float{ return max($this->pos1->y, $this->pos2->y); }
	public function minZ() : float{ return min($this->pos1->z, $this->pos2->z); }
	public function maxZ() : float{ return max($this->pos1->z, $this->pos2->z); }

	/** Number of blocks inside the box. */
	public function volume() : int{
		$dx = (int) abs($this->pos1->x - $this->pos2->x) + 1;
		$dy = (int) abs($this->pos1->y - $this->pos2->y) + 1;
		$dz = (int) abs($this->pos1->z - $this->pos2->z) + 1;
		return $dx * $dy * $dz;
	}

	public function isSameWorld(string $worldName) : bool{
		return strtolower($worldName) === strtolower($this->world);
	}

	public function contains(Vector3 $pos, string $worldName) : bool{
		if(!$this->isSameWorld($worldName)){
			return false;
		}
		return $pos->x >= $this->minX() && $pos->x <= $this->maxX()
			&& $pos->y >= $this->minY() && $pos->y <= $this->maxY()
			&& $pos->z >= $this->minZ() && $pos->z <= $this->maxZ();
	}

	/** True when two boxes share at least one block in the same world. */
	public function intersects(self $other) : bool{
		if(!$this->isSameWorld($other->world)){
			return false;
		}
		return $this->minX() <= $other->maxX() && $this->maxX() >= $other->minX()
			&& $this->minY() <= $other->maxY() && $this->maxY() >= $other->minY()
			&& $this->minZ() <= $other->maxZ() && $this->maxZ() >= $other->minZ();
	}

	public function isOwner(string $playerName) : bool{
		return strtolower($this->owner) === strtolower($playerName);
	}

	public function isMember(string $playerName) : bool{
		$playerName = strtolower($playerName);
		if(strtolower($this->owner) === $playerName){
			return true;
		}
		foreach($this->members as $m){
			if(strtolower($m) === $playerName){
				return true;
			}
		}
		return false;
	}

	public function getFlag(string $flag, bool $default = false) : bool{
		return $this->flags[$flag] ?? $default;
	}

	public function setFlag(string $flag, bool $value) : void{
		$this->flags[$flag] = $value;
	}

	/** @return string[] Only the flags that are actually enabled. */
	public function enabledFlags() : array{
		$out = [];
		foreach($this->flags as $flag => $value){
			if($value){
				$out[] = (string) $flag;
			}
		}
		return $out;
	}

	public function addMember(string $name) : bool{
		if($this->isMember($name)){
			return false;
		}
		$this->members[] = $name;
		return true;
	}

	public function removeMember(string $name) : bool{
		$lower = strtolower($name);
		foreach($this->members as $i => $m){
			if(strtolower($m) === $lower){
				unset($this->members[$i]);
				$this->members = array_values($this->members);
				return true;
			}
		}
		return false;
	}

	public function toArray() : array{
		return [
			"name" => $this->name,
			"world" => $this->world,
			"pos1" => [$this->pos1->x, $this->pos1->y, $this->pos1->z],
			"pos2" => [$this->pos2->x, $this->pos2->y, $this->pos2->z],
			"owner" => $this->owner,
			"flags" => $this->flags,
			"members" => $this->members,
			"allowedBlocks" => $this->allowedBlocks,
		];
	}

	public static function fromArray(array $a) : ?self{
		foreach(["name", "world", "pos1", "pos2", "owner"] as $k){
			if(!array_key_exists($k, $a)){
				return null;
			}
		}
		if(!is_array($a["pos1"]) || !is_array($a["pos2"])){
			return null;
		}
		if(!isset($a["pos1"][0], $a["pos1"][1], $a["pos1"][2], $a["pos2"][0], $a["pos2"][1], $a["pos2"][2])){
			return null;
		}
		$r = new self(
			(string) $a["name"],
			(string) $a["world"],
			new Vector3((float) $a["pos1"][0], (float) $a["pos1"][1], (float) $a["pos1"][2]),
			new Vector3((float) $a["pos2"][0], (float) $a["pos2"][1], (float) $a["pos2"][2]),
			(string) $a["owner"],
		);
		$flags = $a["flags"] ?? [];
		if(is_array($flags)){
			foreach($flags as $flag => $value){
				$r->flags[(string) $flag] = (bool) $value;
			}
		}
		$members = $a["members"] ?? [];
		if(is_array($members)){
			foreach($members as $m){
				$r->members[] = (string) $m;
			}
		}
		$allowed = $a["allowedBlocks"] ?? [];
		if(is_array($allowed)){
			foreach($allowed as $id){
				$r->allowedBlocks[] = (int) $id;
			}
		}
		return $r;
	}
}

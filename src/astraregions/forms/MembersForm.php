<?php

declare(strict_types=1);

namespace astraregions\forms;

use astraregions\Main;
use pocketmine\form\Form;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;
use function count;
use function implode;
use function trim;

/**
 * Lets the owner add or remove members and shows the current list.
 */
final class MembersForm implements Form{

	public function __construct(private Main $main, private string $regionName, private string $playerName = ""){}

	private function player() : ?Player{
		if($this->playerName === ""){
			return null;
		}
		$player = $this->main->getServer()->getPlayerExact($this->playerName);
		return $player instanceof Player ? $player : null;
	}

	public function jsonSerialize() : array{
		$player = $this->player();
		$region = $this->main->regions()->get($this->regionName);
		$members = $region === null || count($region->members) === 0
			? $this->main->text($player, "value_none")
			: implode(", ", $region->members);

		return [
			"type" => "custom_form",
			"title" => $this->main->text($player, "ui_members_title", ["region" => $this->regionName]),
			"content" => [
				[
					"type" => "label",
					"text" => TF::DARK_GRAY . $this->main->text($player, "ui_members_current", ["members" => $members]),
				],
				[
					"type" => "input",
					"text" => $this->main->text($player, "ui_members_add"),
					"placeholder" => $this->main->text($player, "ui_members_placeholder"),
				],
				[
					"type" => "input",
					"text" => $this->main->text($player, "ui_members_remove"),
					"placeholder" => $this->main->text($player, "ui_members_placeholder"),
				],
			],
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data === null){
			return;
		}
		$region = $this->main->regions()->get($this->regionName);
		if($region === null){
			$this->main->send($player, "region_not_found", ["region" => $this->regionName]);
			return;
		}
		if(!$this->main->canModify($player, $region)){
			$this->main->send($player, "not_owner");
			return;
		}
		$add = trim((string) ($data[1] ?? ""));
		$remove = trim((string) ($data[2] ?? ""));
		$changed = false;
		if($add !== ""){
			$added = $region->addMember($add);
			$this->main->send($player, $added ? "member_added" : "member_exists", ["player" => $add]);
			$changed = $changed || $added;
		}
		if($remove !== ""){
			$removed = $region->removeMember($remove);
			$this->main->send($player, $removed ? "member_removed" : "member_not_found", ["player" => $remove]);
			$changed = $changed || $removed;
		}
		if($changed){
			$this->main->regions()->save();
		}
	}
}

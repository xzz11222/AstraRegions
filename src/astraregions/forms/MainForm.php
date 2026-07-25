<?php

declare(strict_types=1);

namespace astraregions\forms;

use astraregions\Main;
use pocketmine\form\Form;
use pocketmine\math\Vector3;
use pocketmine\player\Player;
use function count;

/**
 * Top-level GUI: selection points, create / list / manage / delete.
 */
final class MainForm implements Form{

	public function __construct(private Main $main, private string $playerName = ""){}

	private function player() : ?Player{
		if($this->playerName === ""){
			return null;
		}
		$player = $this->main->getServer()->getPlayerExact($this->playerName);
		return $player instanceof Player ? $player : null;
	}

	public function jsonSerialize() : array{
		$player = $this->player();
		$regions = $this->main->regions();
		$total = count($regions->all());
		$mine = $this->playerName === "" ? 0 : $regions->countOwnedBy($this->playerName);

		return [
			"type" => "form",
			"title" => $this->main->text($player, "ui_main_title"),
			"content" => $this->main->text($player, "ui_main_content", ["mine" => $mine, "total" => $total]),
			"buttons" => [
				["text" => $this->main->text($player, "ui_btn_pos1")],
				["text" => $this->main->text($player, "ui_btn_pos2")],
				["text" => $this->main->text($player, "ui_btn_create")],
				["text" => $this->main->text($player, "ui_btn_list")],
				["text" => $this->main->text($player, "ui_btn_manage")],
				["text" => $this->main->text($player, "ui_btn_delete")],
				["text" => $this->main->text($player, "ui_btn_clear")],
			],
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data === null){
			return;
		}
		$regions = $this->main->regions();
		$name = $player->getName();
		$pos = $player->getPosition();
		$worldName = $pos->getWorld()->getFolderName();
		$vector = new Vector3($pos->getFloorX(), $pos->getFloorY(), $pos->getFloorZ());

		switch((int) $data){
			case 0:
				$regions->setPos1($name, $vector, $worldName);
				$this->main->send($player, "pos1_set", [
					"x" => $vector->getFloorX(),
					"y" => $vector->getFloorY(),
					"z" => $vector->getFloorZ(),
					"world" => $worldName,
				]);
				break;
			case 1:
				$regions->setPos2($name, $vector, $worldName);
				$this->main->send($player, "pos2_set", [
					"x" => $vector->getFloorX(),
					"y" => $vector->getFloorY(),
					"z" => $vector->getFloorZ(),
					"world" => $worldName,
				]);
				break;
			case 2:
				$player->sendForm(new CreateRegionForm($this->main, $name));
				break;
			case 3:
				$player->sendForm(new RegionListForm($this->main, "info", $player));
				break;
			case 4:
				$player->sendForm(new RegionListForm($this->main, "manage", $player));
				break;
			case 5:
				$player->sendForm(new RegionListForm($this->main, "delete", $player));
				break;
			case 6:
				$regions->clearSelection($name);
				$this->main->send($player, "selection_cleared");
				break;
		}
	}
}

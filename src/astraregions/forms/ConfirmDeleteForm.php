<?php

declare(strict_types=1);

namespace astraregions\forms;

use astraregions\Main;
use pocketmine\form\Form;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;

final class ConfirmDeleteForm implements Form{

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
		return [
			"type" => "modal",
			"title" => $this->main->text($player, "ui_delete_title"),
			"content" => TF::BLACK . $this->main->text($player, "ui_delete_content", ["region" => $this->regionName]),
			"button1" => $this->main->text($player, "ui_delete_yes"),
			"button2" => $this->main->text($player, "ui_delete_no"),
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data !== true){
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
		$this->main->regions()->remove($region->name);
		$this->main->send($player, "region_deleted", ["region" => $region->name]);
	}
}

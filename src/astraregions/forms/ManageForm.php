<?php

declare(strict_types=1);

namespace astraregions\forms;

use astraregions\Main;
use pocketmine\form\Form;
use pocketmine\player\Player;

final class ManageForm implements Form{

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
			"type" => "form",
			"title" => $this->main->text($player, "ui_manage_title", ["region" => $this->regionName]),
			"content" => $this->main->text($player, "ui_manage_content"),
			"buttons" => [
				["text" => $this->main->text($player, "ui_btn_flags")],
				["text" => $this->main->text($player, "ui_btn_members")],
				["text" => $this->main->text($player, "ui_btn_back")],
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
		switch((int) $data){
			case 0:
				$player->sendForm(new FlagsForm($this->main, $this->regionName, $player->getName()));
				break;
			case 1:
				$player->sendForm(new MembersForm($this->main, $this->regionName, $player->getName()));
				break;
			case 2:
				$player->sendForm(new MainForm($this->main, $player->getName()));
				break;
		}
	}
}

<?php

declare(strict_types=1);

namespace astraregions\forms;

use astraregions\Flags;
use astraregions\Main;
use pocketmine\form\Form;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;

/**
 * Custom form with one toggle per flag. Saves all of them at once on submit.
 */
final class FlagsForm implements Form{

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
		$lang = $this->main->lang();
		$region = $this->main->regions()->get($this->regionName);
		$content = [
			[
				"type" => "label",
				"text" => TF::DARK_GRAY . $this->main->text($player, "ui_flags_hint", ["region" => $this->regionName]),
			],
		];
		foreach(Flags::all() as $flag){
			$content[] = [
				"type" => "toggle",
				"text" => Flags::label($lang, $flag, $player) . " " . TF::DARK_GRAY . "(" . $flag . ")",
				"default" => $region?->getFlag($flag, false) ?? false,
			];
		}
		return [
			"type" => "custom_form",
			"title" => $this->main->text($player, "ui_flags_title", ["region" => $this->regionName]),
			"content" => $content,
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
		// data[0] is the label; data[1..] are the toggles in the order of Flags::all()
		foreach(Flags::all() as $i => $flag){
			$index = $i + 1;
			if(isset($data[$index])){
				$region->setFlag($flag, (bool) $data[$index]);
			}
		}
		$this->main->regions()->save();
		$this->main->send($player, "flags_saved");
	}
}

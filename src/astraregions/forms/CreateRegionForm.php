<?php

declare(strict_types=1);

namespace astraregions\forms;

use astraregions\Main;
use pocketmine\form\Form;
use pocketmine\player\Player;
use pocketmine\utils\TextFormat as TF;

/**
 * Asks for a name and hands the actual work to Main::createRegion(), so the GUI
 * and /rg create share the exact same validation and limits.
 */
final class CreateRegionForm implements Form{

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
		$hint = $this->main->text($player, "ui_create_no_selection");
		if($this->playerName !== ""){
			$p1 = $regions->getPos1($this->playerName);
			$p2 = $regions->getPos2($this->playerName);
			if($p1 !== null && $p2 !== null){
				[$pos1, $world] = $p1;
				[$pos2] = $p2;
				$hint = $this->main->text($player, "ui_create_selection", [
					"from" => $pos1->getFloorX() . ", " . $pos1->getFloorY() . ", " . $pos1->getFloorZ(),
					"to" => $pos2->getFloorX() . ", " . $pos2->getFloorY() . ", " . $pos2->getFloorZ(),
					"world" => $world,
				]);
			}
		}

		return [
			"type" => "custom_form",
			"title" => $this->main->text($player, "ui_create_title"),
			"content" => [
				[
					"type" => "label",
					"text" => TF::DARK_GRAY . $hint,
				],
				[
					"type" => "input",
					"text" => $this->main->text($player, "ui_create_input"),
					"placeholder" => $this->main->text($player, "ui_create_placeholder"),
				],
			],
		];
	}

	public function handleResponse(Player $player, $data) : void{
		if($data === null){
			return;
		}
		$this->main->createRegion($player, (string) ($data[1] ?? ""));
	}
}
